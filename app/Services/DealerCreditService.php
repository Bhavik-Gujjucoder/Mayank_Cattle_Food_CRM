<?php

namespace App\Services;

use App\Models\CreditNote;
use App\Models\DealerCreditLedger;
use App\Models\DispatchManagement;
use App\Models\DispatchTrip;
use App\Models\OrderCreditAllocation;
use App\Models\OrderItem;
use App\Models\OrderManagement;
use App\Models\TripCreditUse;
use App\Support\LessFreight;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DealerCreditService
{
    public function __construct(private PaymentReceivableService $receivable) {}

    public function freeBalance(int $dealerId): float
    {
        $in = (float) DealerCreditLedger::query()
            ->where('dealer_id', $dealerId)
            ->whereIn('entry_type', [DealerCreditLedger::EARN, DealerCreditLedger::RELEASE])
            ->sum('amount');
        $reserved = (float) DealerCreditLedger::query()
            ->where('dealer_id', $dealerId)
            ->where('entry_type', DealerCreditLedger::RESERVE)
            ->sum('amount');

        return round(max(0, $in - $reserved), 2);
    }

    public function tripReduction(int $tripId): float
    {
        $used = (float) TripCreditUse::query()->where('dispatch_trip_id', $tripId)->sum('amount');
        $cut = (float) DealerCreditLedger::query()
            ->where('from_trip_id', $tripId)
            ->where('entry_type', DealerCreditLedger::CUT_DUE)
            ->sum('amount');

        return round($used + $cut, 2);
    }

    public function dispatchCut(DispatchManagement $dispatch): float
    {
        // Trip bills subtract the same cuts through tripReduction().
        // Order due charges and a single dispatch bill subtract the cut stored on this line.
        return round((float) DealerCreditLedger::query()
            ->where('from_dispatch_id', $dispatch->id)
            ->where('entry_type', DealerCreditLedger::CUT_DUE)
            ->sum('amount'), 2);
    }

    public function returnedBags(DispatchManagement $dispatch): int
    {
        return (int) CreditNote::query()->where('dispatch_id', $dispatch->id)->sum('bags');
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return list<array<string, mixed>>
     */
    public function previewTripCredits(array $lines): array
    {
        $byOrder = [];
        foreach ($lines as $line) {
            $orderId = (int) ($line['order_id'] ?? 0);
            if ($orderId < 1) {
                continue;
            }
            $qty = (int) ($line['quantity'] ?? 0);
            $price = (float) ($line['unit_price'] ?? 0);
            $dispatchKg = (float) ($line['dispatch_kg'] ?? 0);
            $byOrder[$orderId]['order_no'] = $line['unique_order_id'] ?? ('Order '.$orderId);
            $byOrder[$orderId]['goods'] = ($byOrder[$orderId]['goods'] ?? 0) + ($dispatchKg > 0
                ? round($dispatchKg * $price, 2)
                : LessFreight::gross($qty, $price));
            $itemId = (int) ($line['order_item_id'] ?? 0);
            $byOrder[$orderId]['qty'][$itemId] = ($byOrder[$orderId]['qty'][$itemId] ?? 0) + $qty;
            $byOrder[$orderId]['kg'][$itemId] = ($byOrder[$orderId]['kg'][$itemId] ?? 0) + $dispatchKg;
        }
        $rows = [];
        foreach ($byOrder as $orderId => $info) {
            $allocation = OrderCreditAllocation::query()->where('order_id', $orderId)->first();
            $pending = $allocation ? $allocation->pending() : 0.0;
            if ($pending <= 0) {
                continue;
            }
            $goods = round((float) $info['goods'], 2);
            $last = $this->tripFinishesOrder((int) $orderId, $info['qty'], $info['kg'], 0);
            $required = $last ? min($pending, $goods) : 0.0;
            $rows[] = [
                'order_id' => (int) $orderId,
                'order_no' => $info['order_no'],
                'pending' => $pending,
                'goods' => $goods,
                'last' => $last,
                'amount' => $required,
                'max' => min($pending, $goods),
            ];
        }

        return $rows;
    }

    public function reserveForOrder(OrderManagement $order, float $amount): void
    {
        $amount = round($amount, 2);
        if ($amount <= 0 || $order->isRetail() || ! $order->dealer_id) {
            return;
        }

        $free = $this->freeBalance((int) $order->dealer_id);
        $cap = min($free, (float) $order->grand_total);
        if ($amount > $cap + 0.001) {
            throw ValidationException::withMessages([
                'credit_amount' => 'Credit cannot be more than the free credit or the order amount.',
            ]);
        }

        DB::transaction(function () use ($order, $amount) {
            $allocation = OrderCreditAllocation::create([
                'dealer_id' => $order->dealer_id,
                'order_id' => $order->id,
                'amount' => $amount,
                'amount_used' => 0,
            ]);
            DealerCreditLedger::create([
                'dealer_id' => $order->dealer_id,
                'order_credit_allocation_id' => $allocation->id,
                'entry_type' => DealerCreditLedger::RESERVE,
                'amount' => $amount,
                'to_order_id' => $order->id,
                'note' => 'Reserved '.$this->money($amount).' on '.$order->unique_order_id.' for a later trip.',
                'created_by' => auth()->id(),
            ]);
        });
    }

    /**
     * @param  array<int|string, mixed>  $requestedByOrder
     */
    public function applyTripCredits(DispatchTrip $trip, array $requestedByOrder = []): void
    {
        $trip->loadMissing(['weeklyItems.orderItem', 'dispatches.orderItem']);
        $lines = $trip->dispatches->isNotEmpty() ? $trip->dispatches : $trip->weeklyItems;
        $byOrder = [];
        foreach ($lines as $line) {
            $orderId = (int) $line->order_id;
            $qty = $line instanceof DispatchManagement ? (int) $line->no_of_bags : (int) $line->quantity;
            $byOrder[$orderId]['goods'] = ($byOrder[$orderId]['goods'] ?? 0) + app(\App\Services\KgContract::class)->goodsAmount($line);
            $byOrder[$orderId]['qty'][$line->order_item_id] = ($byOrder[$orderId]['qty'][$line->order_item_id] ?? 0) + $qty;
            $byOrder[$orderId]['kg'][$line->order_item_id] = ($byOrder[$orderId]['kg'][$line->order_item_id] ?? 0) + (float) $line->dispatch_kg;
        }

        DB::transaction(function () use ($trip, $requestedByOrder, $byOrder) {
            foreach ($byOrder as $orderId => $info) {
                if (TripCreditUse::query()->where('dispatch_trip_id', $trip->id)->where('order_id', $orderId)->exists()) {
                    continue;
                }
                $allocation = OrderCreditAllocation::query()->where('order_id', $orderId)->lockForUpdate()->first();
                if (! $allocation || $allocation->pending() <= 0) {
                    continue;
                }
                $goods = round((float) $info['goods'], 2);
                $pending = $allocation->pending();
                $last = $this->tripFinishesOrder((int) $orderId, $info['qty'], $info['kg'], (int) $trip->id);
                $requested = round((float) ($requestedByOrder[$orderId] ?? $requestedByOrder[(string) $orderId] ?? 0), 2);
                if (! $last && $requested > min($pending, $goods) + 0.001) {
                    throw ValidationException::withMessages([
                        'credit_uses' => 'Credit used on an order cannot be more than its reserved credit or the goods on this trip.',
                    ]);
                }
                $use = $last ? min($pending, $goods) : min($requested, $pending, $goods);
                $use = round(max(0, $use), 2);
                if ($last && $pending > $goods) {
                    $release = round($pending - $goods, 2);
                    $allocation->amount = round((float) $allocation->amount - $release, 2);
                    DealerCreditLedger::create([
                        'dealer_id' => $allocation->dealer_id,
                        'order_credit_allocation_id' => $allocation->id,
                        'entry_type' => DealerCreditLedger::RELEASE,
                        'amount' => $release,
                        'from_order_id' => $orderId,
                        'to_trip_id' => $trip->id,
                        'note' => 'Released '.$this->money($release).' because '.$trip->displayLabel().' finishes the order and its goods are smaller than the reserved credit.',
                        'created_by' => auth()->id(),
                    ]);
                }
                if ($use <= 0) {
                    $allocation->save();
                    continue;
                }
                $row = TripCreditUse::create([
                    'dispatch_trip_id' => $trip->id,
                    'order_id' => $orderId,
                    'order_credit_allocation_id' => $allocation->id,
                    'amount' => $use,
                    'forced' => $last,
                ]);
                $allocation->amount_used = round((float) $allocation->amount_used + $use, 2);
                $allocation->save();
                $orderNo = OrderManagement::query()->whereKey($orderId)->value('unique_order_id') ?: ('order '.$orderId);
                DealerCreditLedger::create([
                    'dealer_id' => $allocation->dealer_id,
                    'order_credit_allocation_id' => $allocation->id,
                    'trip_credit_use_id' => $row->id,
                    'entry_type' => DealerCreditLedger::USE,
                    'amount' => $use,
                    'from_order_id' => $orderId,
                    'to_order_id' => $orderId,
                    'to_trip_id' => $trip->id,
                    'note' => 'Used '.$this->money($use).' of credit reserved on '.$orderNo.' on '.$trip->displayLabel().($last ? ' This trip finishes the order, so the pending credit is used.' : ''),
                    'created_by' => auth()->id(),
                ]);
            }
        });
    }

    public function recordReturn(DispatchManagement $dispatch, int $bags, ?string $note = null): CreditNote
    {
        $dispatch->loadMissing(['order', 'orderItem', 'trip']);
        if ($dispatch->order?->isRetail()) {
            throw ValidationException::withMessages([
                'bags' => 'Bag returns are recorded on soda orders.',
            ]);
        }
        $already = (int) CreditNote::query()->where('dispatch_id', $dispatch->id)->sum('bags');
        $left = (int) $dispatch->no_of_bags - $already;
        if ($bags < 1 || $bags > $left) {
            throw ValidationException::withMessages([
                'bags' => 'Return bags must be between 1 and the bags still out on this dispatch ('.$left.').',
            ]);
        }

        $kg = app(\App\Services\KgContract::class);
        $price = $kg->billingUnitPrice($dispatch);
        $amount = $kg->usesListingKg($dispatch) && (float) $dispatch->bag_kg > 0
            ? round($bags * (float) $dispatch->bag_kg * $price, 2)
            : round($bags * $price, 2);
        $summary = ($dispatch->trip && ! $dispatch->order?->isRetail())
            ? $this->receivable->summarizeTrip($dispatch->trip)
            : $this->receivable->summarizeDispatch($dispatch);
        $unpaid = round((float) $summary['balance_due'], 2);
        $cut = round(min($amount, $unpaid), 2);
        $earn = round($amount - $cut, 2);
        $apply = $earn > 0 && $cut > 0 ? CreditNote::SPLIT : ($earn > 0 ? CreditNote::TO_WALLET : CreditNote::CUT_DUE);
        $bill = $dispatch->trip?->displayLabel() ?: ($dispatch->order?->unique_order_id ?: 'this dispatch');

        return DB::transaction(function () use ($dispatch, $bags, $price, $amount, $cut, $earn, $apply, $note, $bill, $unpaid) {
            $creditNote = CreditNote::create([
                'dealer_id' => $dispatch->order->dealer_id,
                'order_id' => $dispatch->order_id,
                'dispatch_trip_id' => $dispatch->dispatch_trip_id,
                'dispatch_id' => $dispatch->id,
                'order_item_id' => $dispatch->order_item_id,
                'product_id' => $dispatch->product_id,
                'bags' => $bags,
                'unit_price' => $price,
                'amount' => $amount,
                'apply_as' => $apply,
                'note' => $note,
                'created_by' => auth()->id(),
            ]);
            $base = [
                'dealer_id' => $creditNote->dealer_id,
                'credit_note_id' => $creditNote->id,
                'from_order_id' => $dispatch->order_id,
                'from_trip_id' => $dispatch->dispatch_trip_id,
                'from_dispatch_id' => $dispatch->id,
                'created_by' => auth()->id(),
            ];
            if ($cut > 0) {
                DealerCreditLedger::create($base + [
                    'entry_type' => DealerCreditLedger::CUT_DUE,
                    'amount' => $cut,
                    'note' => 'Return of '.$bags.' bags ('.$this->money($amount).') from '.$bill.'. '.$this->money($cut).' is within the unpaid amount of '.$this->money($unpaid).', so it is cut from the bill.',
                ]);
            }
            if ($earn > 0) {
                DealerCreditLedger::create($base + [
                    'entry_type' => DealerCreditLedger::EARN,
                    'amount' => $earn,
                    'note' => 'Return of '.$bags.' bags from '.$bill.'. '.$this->money($earn).' is more than the unpaid amount of '.$this->money($unpaid).', so that part is credited to the dealer.',
                ]);
            }

            return $creditNote;
        });
    }

    /**
     * Contract KG lines are finished by KG, every other line by bags.
     *
     * @param  array<int, int>  $qtyOnTrip
     * @param  array<int, float>  $kgOnTrip
     */
    private function tripFinishesOrder(int $orderId, array $qtyOnTrip, array $kgOnTrip, int $tripId): bool
    {
        $items = OrderItem::query()->where('order_id', $orderId)->get();
        if ($items->isEmpty()) {
            return false;
        }
        foreach ($items as $item) {
            $otherDispatches = DispatchManagement::query()
                ->where('order_item_id', $item->id)
                ->where(function ($query) use ($tripId) {
                    $query->whereNull('dispatch_trip_id')->orWhere('dispatch_trip_id', '!=', $tripId);
                })
                ->get(['id', 'no_of_bags', 'bag_kg', 'dispatch_kg']);
            $returns = app(DispatchReturn::class);
            $plannedElsewhere = \App\Models\WeeklyReportItem::query()
                ->where('order_item_id', $item->id)
                ->where('dispatch_trip_id', '!=', $tripId)
                ->where('status', '!=', \App\Models\WeeklyReportItem::STATUS_CONFIRMED);

            if (app(KgContract::class)->usesKg($item)) {
                $dispatchedKg = $otherDispatches->sum(
                    fn ($dispatch) => max(0, (float) $dispatch->dispatch_kg - $returns->kgForDispatch($dispatch))
                );
                $leftKg = (float) $item->contract_qty_kg
                    - $dispatchedKg
                    - (float) $plannedElsewhere->sum('dispatch_kg')
                    - (float) ($kgOnTrip[$item->id] ?? 0);
                if ($leftKg > 0.009) {
                    return false;
                }

                continue;
            }

            $dispatched = (int) $otherDispatches->sum(function ($dispatch) use ($returns) {
                return max(0, (int) $dispatch->no_of_bags - $returns->bagsForDispatch((int) $dispatch->id));
            });
            $here = (int) ($qtyOnTrip[$item->id] ?? 0);
            $leftAfter = (int) $item->qty - $dispatched - (int) $plannedElsewhere->sum('quantity') - $here;
            if ($leftAfter > 0) {
                return false;
            }
        }

        return true;
    }

    private function money(float $amount): string
    {
        return '₹ '.number_format($amount, 2);
    }
}
