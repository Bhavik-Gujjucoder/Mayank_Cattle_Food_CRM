<?php

namespace App\Services;

use App\Models\DispatchLateFeeLog;
use App\Models\DispatchManagement;
use App\Models\DispatchTrip;
use App\Models\OrderManagement;
use App\Models\WeeklyReportItem;
use App\Support\LessFreight;
use App\Support\DispatchEmailDelivery;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class PaymentReceivableService
{
    public const PAYMENT_TYPE_CASH = 'cash';

    public const PAYMENT_TYPE_CREDIT = 'credit';

    public const LATE_FEE_SOURCE_AUTO = 'auto';

    public const LATE_FEE_SOURCE_MANUAL = 'manual';

    public const LATE_FEE_SOURCE_MIXED = 'mixed';

    public const LATE_FEE_SELF = 'self';

    public function normalizePaymentType(?string $type): string
    {
        return $type === self::PAYMENT_TYPE_CREDIT
            ? self::PAYMENT_TYPE_CREDIT
            : self::PAYMENT_TYPE_CASH;
    }

    public function paymentTypeFor(DispatchManagement|OrderManagement|string|null $context = null): string
    {
        if (is_string($context)) {
            return $this->normalizePaymentType($context);
        }

        if ($context instanceof OrderManagement) {
            return $this->normalizePaymentType($context->payment_type ?? null);
        }

        if ($context instanceof DispatchManagement) {
            $context->loadMissing('order:id,payment_type,order_type');

            return $this->normalizePaymentType($context->order?->payment_type ?? null);
        }

        return self::PAYMENT_TYPE_CASH;
    }

    /**
     * @return array{days_key: string, amount_key: string}
     */
    public function settingKeysFor(DispatchManagement|OrderManagement|string|null $context = null): array
    {
        if ($this->isRetailContext($context)) {
            return ['days_key' => 'retail_credit_due_days', 'amount_key' => 'retail_credit_due_amount'];
        }

        $type = $this->paymentTypeFor($context);

        return $type === self::PAYMENT_TYPE_CREDIT
            ? ['days_key' => 'credit_due_days', 'amount_key' => 'credit_due_amount']
            : ['days_key' => 'cash_due_days', 'amount_key' => 'cash_due_amount'];
    }

    public function paymentDueDays(DispatchManagement|OrderManagement|string|null $context = null): int
    {
        $keys = $this->settingKeysFor($context);

        return max(0, (int) getSetting($keys['days_key']));
    }

    public function paymentDueAmountRate(DispatchManagement|OrderManagement|string|null $context = null): float
    {
        $keys = $this->settingKeysFor($context);

        return max(0, (float) getSetting($keys['amount_key']));
    }

    /**
     * Setting is kept for older rows. Nightly charging no longer uses it.
     */
    public function isAutoLateFeeEnabled(): bool
    {
        return getSetting('late_fee_auto') !== '0';
    }

    public function isLateFeeEnabled(DispatchManagement|OrderManagement|string|null $context = null): bool
    {
        if ($this->isRetailContext($context) && $this->paymentTypeFor($context) !== self::PAYMENT_TYPE_CREDIT) {
            return false;
        }

        return $this->paymentDueDays($context) > 0 && $this->paymentDueAmountRate($context) > 0;
    }

    private function isRetailContext(DispatchManagement|OrderManagement|string|null $context): bool
    {
        if ($context instanceof OrderManagement) {
            return $context->isRetail();
        }

        if ($context instanceof DispatchManagement) {
            $context->loadMissing('order:id,payment_type,order_type');

            return (bool) $context->order?->isRetail();
        }

        return false;
    }

    /**
     * Late fee typed on a dispatch while automatic accrual is off.
     * While automatic accrual is on, the stored amount is left unchanged.
     */
    public function resolveManualLateFee(mixed $input, float $existing = 0): float
    {
        if ($input === null) {
            return round($existing, 2);
        }

        if ($input === '') {
            return 0.0;
        }

        return round(max(0, (float) $input), 2);
    }

    /**
     * This dispatch, older unpaid or partial dispatches that are past due,
     * and paid dispatches of this dealer.
     *
     * @return list<array{id: int|string, label: string}>
     */
    public function lateFeeDispatchOptions(int $dealerId, ?int $excludeDispatchId = null, ?int $keepLateFeeDispatchId = null, ?int $currentDispatchId = null): array
    {
        $paymentStatuses = [
            DispatchManagement::STATUS_UNPAID,
            DispatchManagement::STATUS_PARTIAL,
            DispatchManagement::STATUS_PAID,
        ];

        $query = DispatchManagement::query()
            ->forUser()
            ->where(function ($rows) use ($paymentStatuses) {
                $rows->where(function ($standalone) use ($paymentStatuses) {
                    $standalone->whereNull('dispatch_trip_id')
                        ->whereIn('status', $paymentStatuses);
                })->orWhere(function ($tripLead) use ($paymentStatuses) {
                    $tripLead->whereIn('id', function ($lead) {
                        $lead->selectRaw('MIN(id)')
                            ->from('dispatch_management')
                            ->whereNull('deleted_at')
                            ->whereNotNull('dispatch_trip_id')
                            ->groupBy('dispatch_trip_id');
                    })->whereHas('trip', fn ($trip) => $trip->whereIn('status', $paymentStatuses));
                });
            })
            ->whereNotNull('dispatch_date')
            ->whereHas('order', fn ($q) => $q->where('dealer_id', $dealerId)->whereNull('deleted_at'))
            ->with([
                'order:id,unique_order_id,dealer_id,payment_type,order_type',
                'product:id,name',
                'orderItem:id,unit_price',
                'trip:id,dispatch_date,status,less_freight_per_qty,accrued_late_fee,partial_paid_amount',
                'trip.dispatches:id,dispatch_trip_id,order_id,product_id,no_of_bags,order_item_id,dispatch_kg,bag_kg,line_role,unit_price',
                'trip.dispatches.order:id,unique_order_id',
                'trip.dispatches.product:id,name,price',
                'trip.dispatches.orderItem:id,unit_price,product_id',
            ])
            ->orderByDesc('dispatch_date')
            ->orderByDesc('id');

        if ($excludeDispatchId) {
            $exclude = DispatchManagement::query()->find($excludeDispatchId);
            if ($exclude?->dispatch_trip_id) {
                $query->where(function ($rows) use ($exclude) {
                    $rows->whereNull('dispatch_trip_id')
                        ->orWhere('dispatch_trip_id', '!=', $exclude->dispatch_trip_id);
                });
            } else {
                $query->whereKeyNot($excludeDispatchId);
            }
        }
        $this->hideTakenLateFeeDispatches($query, $keepLateFeeDispatchId);

        $currentTripId = $currentDispatchId
            ? DispatchManagement::query()->whereKey($currentDispatchId)->value('dispatch_trip_id')
            : null;

        return $query->get()
            ->filter(function (DispatchManagement $dispatch) use ($currentDispatchId, $currentTripId) {
                $isCurrent = $currentDispatchId && (
                    (int) $dispatch->id === (int) $currentDispatchId
                    || ($currentTripId && (int) $dispatch->dispatch_trip_id === (int) $currentTripId)
                );
                if ($isCurrent) {
                    return true;
                }

                $status = $dispatch->dispatch_trip_id
                    ? (int) ($dispatch->trip?->status ?? $dispatch->status)
                    : (int) $dispatch->status;
                if ($status === DispatchManagement::STATUS_PAID) {
                    return true;
                }
                if (! in_array($status, DispatchManagement::pendingPaymentStatuses(), true)) {
                    return false;
                }

                if ($dispatch->dispatch_trip_id && $dispatch->trip) {
                    return (int) $this->summarizeTrip($dispatch->trip)['overdue_days'] > 0;
                }

                return $this->overdueDays($dispatch) > 0;
            })
            ->map(function (DispatchManagement $dispatch) use ($currentDispatchId, $currentTripId) {
                $isCurrent = $currentDispatchId && (
                    (int) $dispatch->id === (int) $currentDispatchId
                    || ($currentTripId && (int) $dispatch->dispatch_trip_id === (int) $currentTripId)
                );
                $trip = $dispatch->dispatch_trip_id ? $dispatch->trip : null;
                if ($trip) {
                    $orders = $trip->dispatches
                        ->map(fn (DispatchManagement $line) => $line->order?->unique_order_id)
                        ->filter()
                        ->unique()
                        ->implode(', ');
                    $date = $trip->dispatch_date?->format('d M Y') ?? $dispatch->dispatch_date?->format('d M Y');

                    return [
                        'id' => (int) $dispatch->id,
                        'label' => trim(implode(' · ', array_filter([
                            $isCurrent ? 'This dispatch' : null,
                            $trip->displayLabel(),
                            $date,
                            $orders !== '' ? $orders : null,
                            $this->lateFeeStatusLabel((int) ($trip->status ?? $dispatch->status)),
                        ]))),
                    ];
                }

                return [
                    'id'    => (int) $dispatch->id,
                    'label' => trim(implode(' · ', array_filter([
                        $isCurrent ? 'This dispatch' : null,
                        $dispatch->order?->unique_order_id ?? '—',
                        $dispatch->dispatch_date?->format('d M Y'),
                        $dispatch->product?->name,
                        (string) (int) $dispatch->no_of_bags,
                        $this->lateFeeStatusLabel((int) $dispatch->status),
                    ]))),
                ];
            })
            ->values()
            ->all();
    }

    public function lateFeeDispatchError(mixed $dispatchId, int $dealerId, float $fee, ?int $excludeDispatchId = null, ?int $keepLateFeeDispatchId = null, ?int $currentDispatchId = null, bool $allowSelf = false): ?string
    {
        if ($fee <= 0) {
            return null;
        }

        if ($allowSelf && $this->isSelfLateFeeDispatch($dispatchId)) {
            return null;
        }

        $id = (int) $dispatchId;
        if ($id <= 0) {
            return 'Please select the dispatch this late fee is for.';
        }

        if ($allowSelf && $currentDispatchId && $id === (int) $currentDispatchId) {
            return null;
        }

        $allowed = collect($this->lateFeeDispatchOptions($dealerId, $excludeDispatchId, $keepLateFeeDispatchId, $currentDispatchId))->pluck('id');
        if (! $allowed->contains($id)) {
            return 'Select this dispatch, or an older dispatch that was not paid on time.';
        }

        return null;
    }

    public function isSelfLateFeeDispatch(mixed $dispatchId): bool
    {
        return $dispatchId === self::LATE_FEE_SELF;
    }

    public function storedLateFeeDispatchId(mixed $dispatchId, float $fee, ?int $selfId = null): ?int
    {
        if ($fee <= 0) {
            return null;
        }
        if ($this->isSelfLateFeeDispatch($dispatchId)) {
            return $selfId;
        }

        $id = (int) $dispatchId;

        return $id > 0 ? $id : null;
    }

    /** @return list<string|\Closure> */
    public function lateFeeDispatchIdRules(): array
    {
        return [
            'nullable',
            function (string $attribute, mixed $value, \Closure $fail): void {
                if ($value === null || $value === '') {
                    return;
                }
                if ($this->isSelfLateFeeDispatch($value)) {
                    return;
                }
                if (! is_numeric($value) || ! DispatchManagement::query()->whereKey((int) $value)->exists()) {
                    $fail('Select this dispatch, or an older dispatch that was not paid on time.');
                }
            },
        ];
    }

    /**
     * Unpaid or partial dispatches of one retail order. The new row is not included.
     *
     * @return list<array{id: int, label: string}>
     */
    public function lateFeeDispatchOptionsForOrder(int $orderId, ?int $excludeDispatchId = null, ?int $keepLateFeeDispatchId = null): array
    {
        $query = DispatchManagement::query()
            ->forUser()
            ->where('order_id', $orderId)
            ->whereIn('status', DispatchManagement::pendingPaymentStatuses())
            ->whereNotNull('dispatch_date')
            ->with([
                'order:id,unique_order_id,dealer_id,order_type,party_name',
                'product:id,name',
                'orderItem:id,unit_price',
            ])
            ->orderByDesc('dispatch_date')
            ->orderByDesc('id');

        if ($excludeDispatchId) {
            $query->whereKeyNot($excludeDispatchId);
        }
        $this->hideTakenLateFeeDispatches($query, $keepLateFeeDispatchId);

        return $query->get()->map(fn (DispatchManagement $dispatch) => $this->lateFeeOption($dispatch))->all();
    }

    /**
     * A typed retail late fee may stand on this dispatch. A selected dispatch must belong to the same order.
     */
    public function lateFeeDispatchErrorForOrder(mixed $dispatchId, int $orderId, float $fee, ?int $excludeDispatchId = null, ?int $keepLateFeeDispatchId = null): ?string
    {
        if ($fee <= 0) {
            return null;
        }

        $id = (int) $dispatchId;
        if ($id <= 0) {
            return null;
        }

        $allowed = collect($this->lateFeeDispatchOptionsForOrder($orderId, $excludeDispatchId, $keepLateFeeDispatchId))->pluck('id');
        if (! $allowed->contains($id)) {
            return 'Select an unpaid or partial dispatch of this retail order.';
        }

        return null;
    }

    /**
     * A dispatch already named as a late fee stays out of every other dropdown.
     * The row being edited keeps its own current choice.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<DispatchManagement>  $query
     */
    private function hideTakenLateFeeDispatches($query, ?int $keepLateFeeDispatchId): void
    {
        $taken = DispatchManagement::query()
            ->whereNotNull('late_fee_dispatch_id')
            ->where('accrued_late_fee', '>', 0)
            ->pluck('late_fee_dispatch_id')
            ->merge(
                WeeklyReportItem::query()
                    ->where('status', WeeklyReportItem::STATUS_PENDING)
                    ->whereNotNull('late_fee_dispatch_id')
                    ->where('accrued_late_fee', '>', 0)
                    ->pluck('late_fee_dispatch_id')
            )
            ->merge(
                DispatchTrip::query()
                    ->whereNotNull('late_fee_dispatch_id')
                    ->where('accrued_late_fee', '>', 0)
                    ->pluck('late_fee_dispatch_id')
            )
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        if ($keepLateFeeDispatchId) {
            $taken = $taken->reject(fn (int $id) => $id === $keepLateFeeDispatchId)->values();
        }

        if ($taken->isNotEmpty()) {
            $query->whereNotIn('id', $taken->all());
        }
    }

    private function lateFeeStatusLabel(int $status): string
    {
        return match ($status) {
            DispatchManagement::STATUS_PAID => 'Paid',
            DispatchManagement::STATUS_PARTIAL => 'Partial',
            default => 'Unpaid',
        };
    }

    /** @return array{id: int, label: string} */
    private function lateFeeOption(DispatchManagement $dispatch): array
    {
        $summary = $this->summarizeDispatch($dispatch);

        return [
            'id'    => (int) $dispatch->id,
            'label' => trim(implode(' · ', array_filter([
                $dispatch->order?->unique_order_id ?? '—',
                $dispatch->dispatch_date?->format('d M Y'),
                $dispatch->product?->name,
                (string) (int) $dispatch->no_of_bags,
                'Due ' . self::formatMoney($summary['balance_due']),
            ]))),
        ];
    }

    public static function lateFeeBehalfLabel(?DispatchManagement $dispatch): string
    {
        if ($dispatch === null) {
            return '';
        }

        $dispatch->loadMissing('order:id,unique_order_id');

        return trim(implode(' · ', array_filter([
            $dispatch->order?->unique_order_id,
            $dispatch->dispatch_date?->format('d M Y'),
        ])));
    }

    /**
     * Remember whether this dispatch's late fee came from the nightly job, a typed amount, or both.
     * An unchanged amount keeps the existing source, so saving a form does not relabel an automatic fee.
     */
    public function nextLateFeeSource(?string $current, string $incoming, float $previousAmount, float $newAmount): ?string
    {
        if ($newAmount <= 0) {
            return null;
        }

        $current = $current !== null && $current !== '' ? $current : null;

        if ($current === null || $current === $incoming) {
            return $incoming;
        }

        if (abs($previousAmount - $newAmount) < 0.005) {
            return $current;
        }

        return self::LATE_FEE_SOURCE_MIXED;
    }

    /**
     * @param  iterable<int, string|null>  $sources
     */
    public function combineLateFeeSources(iterable $sources): ?string
    {
        $unique = collect($sources)
            ->filter(fn ($source) => $source !== null && $source !== '')
            ->unique()
            ->values();

        if ($unique->isEmpty()) {
            return null;
        }

        if ($unique->count() === 1 && $unique->first() !== self::LATE_FEE_SOURCE_MIXED) {
            return $unique->first();
        }

        return self::LATE_FEE_SOURCE_MIXED;
    }

    public static function lateFeeSourceLabel(?string $source): string
    {
        return match ($source) {
            self::LATE_FEE_SOURCE_AUTO   => 'Auto',
            self::LATE_FEE_SOURCE_MANUAL => 'Manual',
            self::LATE_FEE_SOURCE_MIXED  => 'Auto + manual',
            default                      => '',
        };
    }

    public static function formatLateFeeText(float $amount, ?string $source, ?string $behalf = null): string
    {
        $money = self::formatMoney($amount);
        $parts = array_values(array_filter([
            self::lateFeeSourceLabel($source),
            $behalf ? 'for ' . $behalf : '',
        ]));

        return $parts !== [] && $amount > 0 ? $money . ' (' . implode(' · ', $parts) . ')' : $money;
    }

    public static function formatLateFeeHtml(float $amount, ?string $source, ?string $behalf = null): string
    {
        $html = e(self::formatMoney($amount));
        $parts = array_values(array_filter([
            self::lateFeeSourceLabel($source),
            $behalf ? 'for ' . $behalf : '',
        ]));

        if ($parts === [] || $amount <= 0) {
            return $html;
        }

        return $html . '<div class="small text-muted">' . e(implode(' · ', $parts)) . '</div>';
    }

    /**
     * Whether any payment type currently has late fees configured.
     */
    public function isAnyLateFeeEnabled(): bool
    {
        return $this->isLateFeeEnabled(self::PAYMENT_TYPE_CASH)
            || $this->isLateFeeEnabled(self::PAYMENT_TYPE_CREDIT);
    }

    /**
     * First calendar date on which a daily late fee may be posted.
     */
    public function firstChargeDate(DispatchManagement $dispatch): ?Carbon
    {
        if ($dispatch->dispatch_date === null) {
            return null;
        }

        return $dispatch->dispatch_date
            ->copy()
            ->startOfDay()
            ->addDays($this->paymentDueDays($dispatch));
    }

    public function daysSinceDispatch(DispatchManagement $dispatch, ?Carbon $asOf = null): int
    {
        if ($dispatch->dispatch_date === null) {
            return 0;
        }

        $asOf = ($asOf ?? now())->copy()->startOfDay();
        $dispatchDay = $dispatch->dispatch_date->copy()->startOfDay();

        if ($asOf->lt($dispatchDay)) {
            return 0;
        }

        // The dispatch date itself is day 1.
        return (int) $dispatchDay->diffInDays($asOf) + 1;
    }

    public function overdueDays(DispatchManagement $dispatch, ?Carbon $asOf = null): int
    {
        return max(0, $this->daysSinceDispatch($dispatch, $asOf) - $this->paymentDueDays($dispatch));
    }

    public function isPastGracePeriod(DispatchManagement $dispatch, ?Carbon $asOf = null): bool
    {
        return $this->overdueDays($dispatch, $asOf) > 0;
    }

    public function dailyChargeAmount(DispatchManagement $dispatch): float
    {
        if (! $this->isLateFeeEnabled($dispatch)) {
            return 0.0;
        }

        $qty = max(0, (int) $dispatch->no_of_bags);

        return round($this->paymentDueAmountRate($dispatch) * $qty, 2);
    }

    public function baseAmount(DispatchManagement $dispatch): float
    {
        $dispatch->loadMissing(['orderItem:id,unit_price,product_id', 'product:id,price']);

        $kg = app(KgContract::class);
        $gross = $kg->goodsAmount($dispatch);
        $less = LessFreight::deduction(max(0, (int) $dispatch->no_of_bags), $dispatch->less_freight_per_qty);

        return round(max(0, $gross - $less), 2);
    }

    public function grossAmount(DispatchManagement $dispatch): float
    {
        $dispatch->loadMissing(['orderItem:id,unit_price,product_id', 'product:id,price']);

        return app(KgContract::class)->goodsAmount($dispatch);
    }

    public function lessFreightTotal(DispatchManagement $dispatch): float
    {
        return LessFreight::deduction(
            max(0, (int) $dispatch->no_of_bags),
            $dispatch->less_freight_per_qty
        );
    }

    public function accruedLateFee(DispatchManagement $dispatch): float
    {
        return round((float) ($dispatch->accrued_late_fee ?? 0), 2);
    }

    public function totalReceivable(DispatchManagement $dispatch): float
    {
        $cut = app(\App\Services\DealerCreditService::class)->dispatchCut($dispatch);

        return round(max(0, $this->baseAmount($dispatch) + $this->accruedLateFee($dispatch) - $cut), 2);
    }

    public function amountPaid(DispatchManagement $dispatch): float
    {
        return match ((int) $dispatch->status) {
            DispatchManagement::STATUS_PAID    => $this->totalReceivable($dispatch),
            DispatchManagement::STATUS_PARTIAL => (float) ($dispatch->partial_paid_amount ?? 0),
            default                            => 0.0,
        };
    }

    public function balanceDue(DispatchManagement $dispatch): float
    {
        if ((int) $dispatch->status === DispatchManagement::STATUS_PAID) {
            return 0.0;
        }

        return max(0, round($this->totalReceivable($dispatch) - $this->amountPaid($dispatch), 2));
    }

    public function formatBalanceDueDisplay(DispatchManagement $dispatch): string
    {
        if ((int) $dispatch->status === DispatchManagement::STATUS_PAID) {
            return '—';
        }

        $balance = $this->balanceDue($dispatch);

        return $balance > 0 ? self::formatMoney($balance) : '—';
    }

    /**
     * @return array{
     *     gross_amount: float,
     *     less_freight: float,
     *     base_amount: float,
     *     accrued_late_fee: float,
     *     total_receivable: float,
     *     amount_paid: float,
     *     balance_due: float,
     *     overdue_days: int,
     *     days_since_dispatch: int,
     *     payment_type: string
     * }
     */
    public function summarizeDispatch(DispatchManagement $dispatch, ?Carbon $asOf = null): array
    {
        return [
            'gross_amount'          => $this->grossAmount($dispatch),
            'less_freight'          => $this->lessFreightTotal($dispatch),
            'base_amount'           => $this->baseAmount($dispatch),
            'accrued_late_fee'      => $this->accruedLateFee($dispatch),
            'credit_off'            => app(\App\Services\DealerCreditService::class)->dispatchCut($dispatch),
            'total_receivable'      => $this->totalReceivable($dispatch),
            'amount_paid'           => $this->amountPaid($dispatch),
            'balance_due'           => $this->balanceDue($dispatch),
            'overdue_days'          => $this->overdueDays($dispatch, $asOf),
            'days_since_dispatch'   => $this->daysSinceDispatch($dispatch, $asOf),
            'payment_type'          => $this->paymentTypeFor($dispatch),
        ];
    }

    /**
     * One bill for the truck. Freight and the late fee are added once, not on each order.
     *
     * @return array{
     *     gross_amount: float,
     *     less_freight: float,
     *     base_amount: float,
     *     accrued_late_fee: float,
     *     total_receivable: float,
     *     amount_paid: float,
     *     balance_due: float,
     *     quantity: int,
     *     overdue_days: int,
     *     days_since_dispatch: int
     * }
     */
    public function summarizeTrip(DispatchTrip $trip, ?Carbon $asOf = null): array
    {
        $trip->loadMissing([
            'dispatches.orderItem:id,unit_price,product_id',
            'dispatches.product:id,price',
            'weeklyItems.orderItem:id,unit_price,product_id',
            'weeklyItems.product:id,price',
        ]);

        $lines = $trip->dispatches->isNotEmpty() ? $trip->dispatches : $trip->weeklyItems;
        $gross = 0.0;
        $quantity = 0;

        foreach ($lines as $line) {
            $qty = $line instanceof DispatchManagement
                ? (int) $line->no_of_bags
                : (int) $line->quantity;
            $quantity += $qty;
            $gross += app(KgContract::class)->goodsAmount($line);
        }

        $gross = round($gross, 2);
        $freight = LessFreight::deduction($quantity, $trip->less_freight_per_qty);
        $creditOff = app(\App\Services\DealerCreditService::class)->tripReduction((int) $trip->id);
        $base = round(max(0, $gross - $freight - $creditOff), 2);
        $lateFee = round((float) ($trip->accrued_late_fee ?? 0), 2);
        $total = round($base + $lateFee, 2);
        $status = (int) ($trip->status ?? DispatchManagement::STATUS_UNPAID);
        $paid = match ($status) {
            DispatchManagement::STATUS_PAID => $total,
            DispatchManagement::STATUS_PARTIAL => round((float) ($trip->partial_paid_amount ?? 0), 2),
            default => 0.0,
        };
        $asOf = ($asOf ?? now())->copy()->startOfDay();
        $dispatchDay = $trip->dispatch_date?->copy()->startOfDay();
        $days = ($dispatchDay && ! $asOf->lt($dispatchDay))
            ? (int) $dispatchDay->diffInDays($asOf) + 1
            : 0;
        $dueDays = $this->paymentDueDays(null);

        return [
            'gross_amount' => $gross,
            'less_freight' => $freight,
            'base_amount' => $base,
            'accrued_late_fee' => $lateFee,
            'total_receivable' => $total,
            'amount_paid' => $paid,
            'balance_due' => $status === DispatchManagement::STATUS_PAID ? 0.0 : max(0, round($total - $paid, 2)),
            'credit_off' => $creditOff,
            'quantity' => $quantity,
            'overdue_days' => max(0, $days - $dueDays),
            'days_since_dispatch' => $days,
        ];
    }

    /**
     * @return 'low'|'mid'|'high'
     */
    public function dayAgingLevel(
        int $daysSinceDispatch,
        DispatchManagement|OrderManagement|string|null $context = null
    ): string {
        $dueDays = $this->paymentDueDays($context);

        if ($daysSinceDispatch <= $dueDays) {
            return 'low';
        }

        if ($daysSinceDispatch <= $dueDays + 7) {
            return 'mid';
        }

        return 'high';
    }

    /**
     * @return array{total_late_fee: float, total_balance_due: float, has_pending: bool, late_fee_source: string|null}
     */
    public function summarizeOrderPendingDispatches(iterable $dispatches): array
    {
        $totalLateFee = 0.0;
        $totalBalance = 0.0;
        $hasPending = false;
        $sources = [];

        foreach ($dispatches as $dispatch) {
            if (! in_array((int) $dispatch->status, DispatchManagement::pendingPaymentStatuses(), true)) {
                continue;
            }

            $hasPending = true;
            $summary = $this->summarizeDispatch($dispatch);
            $totalLateFee += $summary['accrued_late_fee'];
            $totalBalance += $summary['balance_due'];
            if ($summary['accrued_late_fee'] > 0) {
                $sources[] = $dispatch->late_fee_source;
            }
        }

        return [
            'total_late_fee'     => round($totalLateFee, 2),
            'total_balance_due'  => round($totalBalance, 2),
            'has_pending'        => $hasPending,
            'late_fee_source'    => $this->combineLateFeeSources($sources),
        ];
    }

    public function formatReceivableCell(float $lateFee, float $balanceDue, ?string $lateFeeSource = null): string
    {
        if ($lateFee <= 0 && $balanceDue <= 0) {
            return '<span class="text-muted">—</span>';
        }

        $html = '<div class="dispatch-receivable-cell text-end text-nowrap">';
        if ($lateFee > 0) {
            $html .= '<div class="small text-warning">Late: ' . e(self::formatMoney($lateFee));
            $label = self::lateFeeSourceLabel($lateFeeSource);
            if ($label !== '') {
                $html .= ' <span class="text-muted">(' . e($label) . ')</span>';
            }
            $html .= '</div>';
        }
        if ($balanceDue > 0) {
            $html .= '<div class="fw-medium">Due: ' . e(self::formatMoney($balanceDue)) . '</div>';
        }
        $html .= '</div>';

        return $html;
    }

    public static function formatMoney(float $amount): string
    {
        return '₹ ' . number_format($amount, 2);
    }

    public static function paymentTypeLabel(?string $type): string
    {
        return $type === self::PAYMENT_TYPE_CREDIT ? 'Credit' : 'Cash';
    }

    public function isAccrualEligible(DispatchManagement $dispatch, Carbon $asOf): bool
    {
        if (! $this->isAutoLateFeeEnabled()) {
            return false;
        }

        if (! in_array((int) $dispatch->status, DispatchManagement::pendingPaymentStatuses(), true)) {
            return false;
        }

        if ($dispatch->dispatch_date === null) {
            return false;
        }

        if (! $this->isLateFeeEnabled($dispatch)) {
            return false;
        }

        $firstCharge = $this->firstChargeDate($dispatch);
        if ($firstCharge === null || $asOf->lt($firstCharge)) {
            return false;
        }

        if ($dispatch->late_fee_last_accrued_on !== null) {
            $lastAccrued = Carbon::parse($dispatch->late_fee_last_accrued_on)->startOfDay();
            if ($lastAccrued->gte($asOf)) {
                return false;
            }
        }

        return $this->dailyChargeAmount($dispatch) > 0;
    }

    /**
     * @return array{days_accrued: int, amount_added: float}
     */
    public function accrueDispatch(DispatchManagement $dispatch, ?Carbon $asOf = null): array
    {
        $asOf = ($asOf ?? now())->copy()->startOfDay();

        if (! $this->isAccrualEligible($dispatch, $asOf)) {
            return ['days_accrued' => 0, 'amount_added' => 0.0];
        }

        $dailyAmount = $this->dailyChargeAmount($dispatch);
        $firstCharge = $this->firstChargeDate($dispatch);
        if ($firstCharge === null) {
            return ['days_accrued' => 0, 'amount_added' => 0.0];
        }

        $lastAccrued = $dispatch->late_fee_last_accrued_on !== null
            ? Carbon::parse($dispatch->late_fee_last_accrued_on)->startOfDay()
            : null;

        $start = $lastAccrued ? $lastAccrued->copy()->addDay() : $firstCharge->copy();

        if ($start->gt($asOf)) {
            return ['days_accrued' => 0, 'amount_added' => 0.0];
        }

        $daysAccrued = 0;
        $amountAdded = 0.0;
        $rate = $this->paymentDueAmountRate($dispatch);
        $qty = max(0, (int) $dispatch->no_of_bags);

        DB::transaction(function () use ($dispatch, $asOf, $start, $dailyAmount, $rate, $qty, &$daysAccrued, &$amountAdded) {
            $existingDates = DispatchLateFeeLog::query()
                ->where('dispatch_management_id', $dispatch->id)
                ->whereDate('charge_date', '>=', $start->toDateString())
                ->whereDate('charge_date', '<=', $asOf->toDateString())
                ->pluck('charge_date')
                ->map(fn ($date) => Carbon::parse($date)->toDateString())
                ->flip();

            $rows = [];
            $now = now();
            $current = $start->copy();

            while ($current->lte($asOf)) {
                $dateStr = $current->toDateString();

                if (! isset($existingDates[$dateStr])) {
                    $rows[] = [
                        'dispatch_management_id' => $dispatch->id,
                        'charge_date'            => $dateStr,
                        'daily_amount'           => $dailyAmount,
                        'rate_per_unit'          => $rate,
                        'quantity'               => $qty,
                        'created_at'             => $now,
                        'updated_at'             => $now,
                    ];

                    $daysAccrued++;
                    $amountAdded += $dailyAmount;
                }

                $current->addDay();
            }

            if ($rows !== []) {
                foreach (array_chunk($rows, 100) as $chunk) {
                    DispatchLateFeeLog::insert($chunk);
                }

                $previousFee = $this->accruedLateFee($dispatch);
                $newFee = round($previousFee + $amountAdded, 2);

                $dispatch->update([
                    'accrued_late_fee'         => $newFee,
                    'late_fee_last_accrued_on' => $asOf->toDateString(),
                    'late_fee_source'          => $this->nextLateFeeSource(
                        $dispatch->late_fee_source,
                        self::LATE_FEE_SOURCE_AUTO,
                        $previousFee,
                        $newFee
                    ),
                ]);
            }
        });

        $result = [
            'days_accrued'  => $daysAccrued,
            'amount_added'  => round($amountAdded, 2),
        ];

        if ($result['days_accrued'] > 0) {
            $dispatch->refresh();
            DispatchEmailDelivery::queuePaymentPendingReminder($dispatch, $result['amount_added']);
        }

        return $result;
    }

    /**
     * @return array{processed: int, accrued: int, amount: float}
     */
    public function accrueAll(?Carbon $asOf = null): array
    {
        $asOf = ($asOf ?? now())->copy()->startOfDay();

        $stats = [
            'processed' => 0,
            'accrued'   => 0,
            'amount'    => 0.0,
        ];

        DispatchManagement::query()
            ->whereIn('status', DispatchManagement::pendingPaymentStatuses())
            ->whereNotNull('dispatch_date')
            ->whereHas('order', fn ($q) => $q->whereNull('deleted_at'))
            ->with('order:id,payment_type')
            ->orderBy('id')
            ->chunkById(100, function ($dispatches) use ($asOf, &$stats) {
                foreach ($dispatches as $dispatch) {
                    $result = $this->accrueDispatch($dispatch, $asOf);
                    $stats['processed']++;

                    if ($result['days_accrued'] > 0) {
                        $stats['accrued']++;
                        $stats['amount'] += $result['amount_added'];
                    }
                }
            });

        $stats['amount'] = round($stats['amount'], 2);

        return $stats;
    }

    /**
     * Keep parent order payment status aligned with dispatch payment rows.
     */
    public function syncOrderPaymentStatus(OrderManagement $order): void
    {
        $order->loadMissing(['items.dispatches']);

        $dispatches = $order->dispatches()->with('trip:id,status,partial_paid_amount')->get();

        if ($dispatches->isEmpty()) {
            return;
        }

        $states = [];
        $paidAmount = 0.0;
        $seenTrips = [];

        foreach ($dispatches as $dispatch) {
            if ($dispatch->dispatch_trip_id) {
                if (isset($seenTrips[$dispatch->dispatch_trip_id])) {
                    continue;
                }
                $seenTrips[$dispatch->dispatch_trip_id] = true;
                $states[] = (int) ($dispatch->trip?->status ?? DispatchManagement::STATUS_UNPAID);

                continue;
            }

            $states[] = (int) $dispatch->status;
            $paidAmount += $this->amountPaid($dispatch);
        }

        $allPaid = $states !== [] && collect($states)->every(
            fn (int $status) => $status === DispatchManagement::STATUS_PAID
        );
        $allUnpaid = $states !== [] && collect($states)->every(
            fn (int $status) => $status === DispatchManagement::STATUS_UNPAID
        );

        if ($allPaid && $order->isFullyDispatched()) {
            $newStatus = 'paid';
            $newPartial = null;
        } elseif ($allUnpaid) {
            $newStatus = 'unpaid';
            $newPartial = null;
        } else {
            $newStatus = 'partial';
            $newPartial = round($paidAmount, 2);
        }

        $currentPartial = $order->partial_paid_amount !== null
            ? round((float) $order->partial_paid_amount, 2)
            : null;

        if ($order->payment_status === $newStatus
            && ($currentPartial === $newPartial
                || ($currentPartial !== null && $newPartial !== null && abs($currentPartial - $newPartial) < 0.005))) {
            return;
        }

        $order->update([
            'payment_status'      => $newStatus,
            'partial_paid_amount' => $newPartial,
        ]);
    }
}
