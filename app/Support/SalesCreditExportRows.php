<?php

namespace App\Support;

use App\Models\CreditNote;
use App\Models\OrderCreditAllocation;
use App\Models\OrderManagement;
use App\Services\PaymentReceivableService;
use Illuminate\Support\Collection;

/** Shared credit-reserved and return-history rows for the sales Excel and PDF exports. */
class SalesCreditExportRows
{
    /** @return list<string> */
    public static function creditHeadings(): array
    {
        return ['Order', 'Reserved', 'Used on trips', 'Pending', 'Order amount', 'Final after credit'];
    }

    /** @return list<string> */
    public static function returnHeadings(): array
    {
        return ['Order', 'Trip', 'Product', 'Bags', 'Return amount', 'Cut from bill', 'Credited', 'To pay now'];
    }

    /**
     * @param  Collection<int, OrderCreditAllocation|OrderManagement>  $orders
     * @return list<list<int|string>>
     */
    public static function creditRows(Collection $orders): array
    {
        $rows = [];
        $seen = [];

        foreach ($orders as $order) {
            if ($order instanceof OrderCreditAllocation) {
                $order = $order->order;
            }
            if (! $order instanceof OrderManagement || $order->isRetail()) {
                continue;
            }
            if (isset($seen[$order->id])) {
                continue;
            }
            $seen[$order->id] = true;
            $row = self::creditRow($order);
            if ($row !== null) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * @param  Collection<int, CreditNote>  $notes
     * @return list<list<int|string>>
     */
    public static function returnRows(Collection $notes): array
    {
        $balances = [];
        $rows = [];
        $receivable = app(PaymentReceivableService::class);

        foreach ($notes as $note) {
            $balanceKey = $note->dispatch_trip_id ? 'trip-'.$note->dispatch_trip_id : 'dispatch-'.$note->dispatch_id;
            if (! array_key_exists($balanceKey, $balances)) {
                if ($note->trip) {
                    $balances[$balanceKey] = $receivable->summarizeTrip($note->trip)['balance_due'];
                } elseif ($note->dispatch) {
                    $balances[$balanceKey] = $receivable->balanceDue($note->dispatch);
                } else {
                    $balances[$balanceKey] = null;
                }
            }
            $toPay = $balances[$balanceKey];
            $rows[] = [
                $note->order?->unique_order_id ?? '—',
                $note->trip?->displayLabel() ?? ($note->dispatch_trip_id ? 'DD-'.$note->dispatch_trip_id : '—'),
                $note->product?->name ?? '—',
                (int) $note->bags,
                self::money((float) $note->amount),
                self::money((float) ($note->cut_amount ?? 0)),
                self::money((float) ($note->earn_amount ?? 0)),
                $toPay === null ? '—' : self::money((float) $toPay),
            ];
        }

        return $rows;
    }

    /**
     * @param  callable(array, string): void  $push
     * @param  Collection<int, OrderManagement>  $orders
     * @param  Collection<int, CreditNote>  $notes
     */
    public static function pushBlocks(callable $push, Collection $orders, Collection $notes): void
    {
        $credit = self::creditRows($orders);
        if ($credit !== []) {
            $push(['Credit reserved — set aside on the order and used on a trip. This is not a bag return.'], 'credit-section');
            $push(self::creditHeadings(), 'credit-head');
            foreach ($credit as $row) {
                $push($row, 'credit-row');
            }
        }

        $returns = self::returnRows($notes);
        if ($returns !== []) {
            $push(['Return history — dispatched bags stay on the trip. These lines are what changed the bill.'], 'return-section');
            $push(self::returnHeadings(), 'return-head');
            foreach ($returns as $row) {
                $push($row, 'return-row');
            }
        }
    }

    /** @return list<int|string>|null */
    private static function creditRow(OrderManagement $order): ?array
    {
        $allocation = $order->creditAllocation;
        if (! $allocation || (float) $allocation->amount <= 0) {
            return null;
        }

        $goods = (float) $order->grand_total;
        $reserved = (float) $allocation->amount;

        return [
            (string) $order->unique_order_id,
            self::money($reserved),
            self::money((float) $allocation->amount_used),
            self::money($allocation->pending()),
            self::money($goods),
            self::money(max(0, round($goods - $reserved, 2))),
        ];
    }

    private static function money(float $amount): string
    {
        return '₹ '.number_format($amount, 2);
    }
}
