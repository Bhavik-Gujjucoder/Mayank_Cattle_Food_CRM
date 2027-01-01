<?php

namespace App\Services;

use App\Models\DispatchManagement;
use App\Models\DispatchTrip;
use App\Models\OrderItem;
use App\Models\OrderManagement;
use App\Models\WeeklyReport;
use App\Models\WeeklyReportItem;
use App\Support\ProductUnit;
use App\Support\SalesScope;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WeeklyReportService
{
    public function __construct(
        private SequentialDispatchService $sequentialDispatch,
        private PaymentReceivableService $receivableService,
        private KgContract $kgContract,
    ) {}

    /**
     * Thursday-start week dates (Thu → Wed) containing or starting from $anchor.
     *
     * @return list<Carbon>
     */
    public function weekDatesFromThursday(Carbon|string $anchor): array
    {
        $date = Carbon::parse($anchor)->startOfDay();

        // Carbon: Sunday=0 … Saturday=6. Thursday=4.
        $daysSinceThursday = ($date->dayOfWeek - Carbon::THURSDAY + 7) % 7;
        $thursday = $date->copy()->subDays($daysSinceThursday);

        $dates = [];
        for ($i = 0; $i < 7; $i++) {
            $dates[] = $thursday->copy()->addDays($i);
        }

        return $dates;
    }

    public const MAX_WORKSPACE_DAYS = 31;

    public const MAX_DASHBOARD_DAYS = 7;

    /**
     * @return array{mode: string, date: string|null, date_from: string|null, date_to: string|null, order_type: string|null}
     */
    public function resolveWorkspaceFilters(
        ?string $date = null,
        ?string $dateFrom = null,
        ?string $dateTo = null,
        ?string $orderType = null,
    ): array {
        $today = now()->toDateString();
        $orderType = in_array($orderType, [OrderManagement::TYPE_SODA, OrderManagement::TYPE_RETAIL], true)
            ? $orderType
            : null;

        if ($dateFrom || $dateTo) {
            $from = $dateFrom ?: $dateTo ?: $today;
            $to = $dateTo ?: $dateFrom ?: $today;

            return [
                'mode'       => 'range',
                'date'       => null,
                'date_from'  => Carbon::parse($from)->toDateString(),
                'date_to'    => Carbon::parse($to)->toDateString(),
                'order_type' => $orderType,
            ];
        }

        return [
            'mode'       => 'single',
            'date'       => Carbon::parse($date ?: $today)->toDateString(),
            'date_from'  => null,
            'date_to'    => null,
            'order_type' => $orderType,
        ];
    }

    /**
     * @return list<string> Y-m-d dates in order
     */
    public function datesForWorkspace(array $filters, int $maxDays = self::MAX_WORKSPACE_DAYS): array
    {
        if ($filters['mode'] === 'range') {
            $from = Carbon::parse($filters['date_from'])->startOfDay();
            $to = Carbon::parse($filters['date_to'])->startOfDay();

            if ($to->lt($from)) {
                [$from, $to] = [$to, $from];
            }

            $dayCount = $from->diffInDays($to) + 1;
            if ($dayCount > $maxDays) {
                throw ValidationException::withMessages([
                    'date_to' => 'Maximum ' . $maxDays . ' days allowed in one view.',
                ]);
            }

            $dates = [];
            for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
                $dates[] = $d->toDateString();
            }

            return $dates;
        }

        return [Carbon::parse($filters['date'])->toDateString()];
    }

    public function findOrCreateDayReport(string $reportDate, ?int $createdBy = null): WeeklyReport
    {
        $date = Carbon::parse($reportDate)->toDateString();

        $existing = WeeklyReport::whereDate('report_date', $date)->first();
        if ($existing) {
            return $existing;
        }

        return WeeklyReport::create([
            'report_date'      => $date,
            'already_produced' => 0,
            'bags_per_hour'    => WeeklyReport::BAGS_PER_HOUR,
            'created_by'       => $createdBy ?? auth()->id(),
        ]);
    }

    /**
     * @return list<array{date: Carbon, report: WeeklyReport|null}>
     */
    public function workspaceDays(array $filters, bool $autoCreate = false, int $maxDays = self::MAX_WORKSPACE_DAYS): array
    {
        $dates = $this->datesForWorkspace($filters, $maxDays);

        if ($autoCreate) {
            foreach ($dates as $dateStr) {
                $this->findOrCreateDayReport($dateStr);
            }
        }

        $query = WeeklyReport::query()
            ->with($this->reportRelations());

        if (count($dates) === 1) {
            $query->whereDate('report_date', $dates[0]);
        } else {
            $query->whereDate('report_date', '>=', $dates[0])
                ->whereDate('report_date', '<=', $dates[array_key_last($dates)]);
        }

        $reports = $query
            ->orderBy('report_date')
            ->get();

        foreach ($reports as $report) {
            foreach ($report->items as $item) {
                $this->restoreMissingKg($item);
            }
        }

        $reports = $reports->keyBy(fn (WeeklyReport $report) => $report->report_date->toDateString());

        return collect($dates)->map(function (string $dateStr) use ($reports) {
            return [
                'date'   => Carbon::parse($dateStr)->startOfDay(),
                'report' => $reports->get($dateStr),
            ];
        })->all();
    }

    /**
     * @return list<string>
     */
    public function reportRelations(): array
    {
        return [
            'items.trip.dispatches:id,dispatch_trip_id,order_item_id,no_of_bags,status',
            'items.product:id,name,unit,price,include_in_production_summary',
            'items.orderItem:id,product_id,unit_price,contract_qty_kg,price_basis',
            'items.orderItem.product:id,name,unit',
            'items.order:id,unique_order_id,dealer_id,order_type,party_name,payment_type',
            'items.order.dealer:id,user_id,firm_shop_name,city_id',
            'items.order.dealer.user:id,name',
            'items.order.dealer.city:id,city_name',
            'items.transporter:id,name,phone_no',
            'items.dispatch:id,accrued_late_fee,late_fee_source,late_fee_dispatch_id',
            'items.dispatch.lateFeeDispatch:id,order_id,dispatch_date',
            'items.dispatch.lateFeeDispatch.order:id,unique_order_id',
            'items.lateFeeDispatch:id,order_id,dispatch_date',
            'items.lateFeeDispatch.order:id,unique_order_id',
        ];
    }

    /**
     * Create a single-day report. Throws if date already exists.
     */
    public function createDayReport(string $reportDate, ?int $createdBy = null): WeeklyReport
    {
        $date = Carbon::parse($reportDate)->toDateString();

        if (WeeklyReport::whereDate('report_date', $date)->exists()) {
            throw ValidationException::withMessages([
                'report_date' => 'A Daily Dispatch already exists for this date.',
            ]);
        }

        return WeeklyReport::create([
            'report_date'      => $date,
            'already_produced' => 0,
            'bags_per_hour'    => WeeklyReport::BAGS_PER_HOUR,
            'created_by'       => $createdBy ?? auth()->id(),
        ]);
    }

    /**
     * Create day shells for Thu–Wed week. Skips dates that already have a report.
     *
     * @return array{created: Collection<int, WeeklyReport>, skipped: list<string>}
     */
    public function createWeekReports(string $weekStartDate, ?int $createdBy = null): array
    {
        $dates = $this->weekDatesFromThursday($weekStartDate);
        $created = collect();
        $skipped = [];

        foreach ($dates as $date) {
            $dateStr = $date->toDateString();
            if (WeeklyReport::whereDate('report_date', $dateStr)->exists()) {
                $skipped[] = $dateStr;
                continue;
            }

            $created->push(WeeklyReport::create([
                'report_date'      => $dateStr,
                'already_produced' => 0,
                'bags_per_hour'    => WeeklyReport::BAGS_PER_HOUR,
                'created_by'       => $createdBy ?? auth()->id(),
            ]));
        }

        if ($created->isEmpty()) {
            throw ValidationException::withMessages([
                'week_start' => 'Reports already exist for all days in this week.',
            ]);
        }

        return ['created' => $created, 'skipped' => $skipped];
    }

    /**
     * Qty already reserved on pending weekly-report rows (any date).
     * Confirmed rows are excluded — those are already counted via dispatch pendingQty().
     */
    public function reservedPendingWeeklyQty(int $orderItemId, ?int $exceptItemId = null): int
    {
        $query = WeeklyReportItem::query()
            ->where('order_item_id', $orderItemId)
            ->where('status', WeeklyReportItem::STATUS_PENDING);

        if ($exceptItemId) {
            $query->where('id', '!=', $exceptItemId);
        }

        return (int) $query->sum('quantity');
    }

    public function reservedPendingWeeklyKg(int $orderItemId, ?int $exceptItemId = null): float
    {
        $item = OrderItem::query()->find($orderItemId);
        if (! $item) {
            return 0.0;
        }

        return $this->kgContract->reservedKg($item, $exceptItemId);
    }

    public function orderHasConfirmedItems(int $orderId): bool
    {
        return WeeklyReportItem::query()
            ->where('order_id', $orderId)
            ->where('status', WeeklyReportItem::STATUS_CONFIRMED)
            ->exists();
    }

    /** Live Daily Dispatch rows only. Soft-deleted rows are excluded. */
    public function orderHasLiveItems(int $orderId): bool
    {
        return WeeklyReportItem::query()
            ->where('order_id', $orderId)
            ->exists();
    }

    public function tripLinkedToDailyDispatch(DispatchTrip $trip): bool
    {
        if ($trip->weekly_report_id) {
            return true;
        }

        if ($trip->weeklyItems()->exists()) {
            return true;
        }

        return $trip->dispatches()->whereNotNull('weekly_report_item_id')->exists();
    }

    /**
     * Remove every confirmed row of a Daily Dispatch trip and open those orders again as pending.
     */
    public function reopenConfirmedTrip(DispatchTrip $trip): void
    {
        $dispatches = $trip->dispatches()->get();
        $reportId = $trip->weekly_report_id
            ?: $trip->weeklyItems()->value('weekly_report_id');

        if (! $reportId) {
            $sourceIds = $dispatches->pluck('weekly_report_item_id')->filter()->all();
            $reportId = $sourceIds === []
                ? null
                : WeeklyReportItem::withTrashed()->whereIn('id', $sourceIds)->value('weekly_report_id');
        }

        foreach ($dispatches as $dispatch) {
            if ($dispatch->weekly_report_item_id) {
                $this->recreatePendingFromDeletedDispatch($dispatch, true);
            } elseif ($reportId) {
                $this->createPendingFromDispatch($trip, $dispatch, (int) $reportId);
            }
            $dispatch->delete();
        }
    }

    private function createPendingFromDispatch(DispatchTrip $trip, DispatchManagement $dispatch, int $reportId): void
    {
        $maxSort = (int) WeeklyReportItem::query()->where('weekly_report_id', $reportId)->max('sort_order');

        WeeklyReportItem::create([
            'weekly_report_id' => $reportId,
            'sort_order' => $maxSort + 1,
            'order_id' => $dispatch->order_id,
            'order_item_id' => $dispatch->order_item_id,
            'product_id' => $dispatch->product_id,
            'quantity' => (int) $dispatch->no_of_bags,
            ...$this->kgFields($dispatch),
            'less_freight_per_qty' => null,
            'dispatch_trip_id' => $trip->id,
            'transport_id' => $dispatch->transport_id,
            'truck_number' => $dispatch->truck_number,
            'driver_contact' => $dispatch->driver_contact,
            'note' => null,
            'status' => WeeklyReportItem::STATUS_PENDING,
            'dispatch_id' => null,
        ]);
    }

    /**
     * Soft-delete the confirmed Daily Dispatch row that created this dispatch,
     * then insert the same row again as pending (no new dispatch).
     */
    public function recreatePendingFromDeletedDispatch(DispatchManagement $dispatch, bool $keepTrip = true): void
    {
        if (! $dispatch->weekly_report_item_id) {
            return;
        }

        $source = WeeklyReportItem::withTrashed()->find($dispatch->weekly_report_item_id);
        if (! $source) {
            return;
        }

        $reportExists = WeeklyReport::withTrashed()->whereKey($source->weekly_report_id)->exists();
        if (! $reportExists) {
            return;
        }

        WeeklyReportItem::create([
            'weekly_report_id' => $source->weekly_report_id,
            'sort_order'       => $source->sort_order,
            'order_id'         => $source->order_id,
            'order_item_id'    => $source->order_item_id,
            'product_id'       => $source->product_id,
            'quantity'         => $source->quantity,
            ...$this->kgFields($source, $dispatch),
            'less_freight_per_qty' => $dispatch->less_freight_per_qty,
            'dispatch_trip_id' => $keepTrip ? $source->dispatch_trip_id : null,
            'transport_id'     => $source->transport_id,
            'truck_number'     => $source->truck_number,
            'driver_contact'   => $source->driver_contact,
            'note'             => $source->note,
            'status'           => WeeklyReportItem::STATUS_PENDING,
            'dispatch_id'      => null,
        ]);

        if (! $source->trashed()) {
            $source->delete();
        }
    }

    public function syncLessFreightFromDispatch(DispatchManagement $dispatch): void
    {
        if ($dispatch->dispatch_trip_id) {
            $siblings = DispatchManagement::query()
                ->where('dispatch_trip_id', $dispatch->dispatch_trip_id)
                ->count();
            if ($siblings <= 1) {
                DispatchTrip::query()->whereKey($dispatch->dispatch_trip_id)->update([
                    'dispatch_date' => $dispatch->dispatch_date,
                    'transport_id' => $dispatch->transport_id,
                    'truck_number' => $dispatch->truck_number,
                    'driver_contact' => $dispatch->driver_contact,
                    'less_freight_per_qty' => $dispatch->less_freight_per_qty,
                    'accrued_late_fee' => $dispatch->accrued_late_fee,
                    'late_fee_dispatch_id' => $dispatch->late_fee_dispatch_id,
                    'late_fee_source' => $dispatch->late_fee_source,
                    'status' => $dispatch->status,
                    'partial_paid_amount' => $dispatch->partial_paid_amount,
                ]);

                return;
            }

            $this->syncTripFromDispatch($dispatch);

            return;
        }

        if (! $dispatch->weekly_report_item_id) {
            return;
        }

        WeeklyReportItem::query()
            ->whereKey($dispatch->weekly_report_item_id)
            ->update(['less_freight_per_qty' => $dispatch->less_freight_per_qty]);
    }

    public function orderItemHasConfirmedItems(int $orderItemId): bool
    {
        return WeeklyReportItem::query()
            ->where('order_item_id', $orderItemId)
            ->where('status', WeeklyReportItem::STATUS_CONFIRMED)
            ->exists();
    }

    /** @param  list<int>  $orderItemIds */
    public function deleteItemsForOrderItems(array $orderItemIds): void
    {
        if ($orderItemIds === []) {
            return;
        }

        WeeklyReportItem::query()
            ->whereIn('order_item_id', $orderItemIds)
            ->delete();
    }

    public function deleteItemsForOrder(int $orderId): void
    {
        WeeklyReportItem::query()
            ->where('order_id', $orderId)
            ->delete();
    }

    /**
     * Remaining qty that can still be planned on weekly reports for this order line.
     * = order pending (after dispatches) − other pending weekly-report reservations.
     */
    public function availableWeeklyQty(OrderItem $orderItem, ?int $exceptItemId = null): int
    {
        if ($this->kgContract->usesKg($orderItem)) {
            $remaining = $this->kgContract->remainingKg($orderItem, null, $exceptItemId);

            return $remaining > 0 ? max(1, (int) floor($remaining)) : 0;
        }

        return max(0, $orderItem->pendingQty() - $this->reservedPendingWeeklyQty((int) $orderItem->id, $exceptItemId));
    }

    public function availableWeeklyKg(OrderItem $orderItem, ?int $exceptItemId = null): float
    {
        return $this->kgContract->remainingKg($orderItem, null, $exceptItemId);
    }

    /**
     * @param  array{already_produced: float|int|string, production_hours?: float|int|string|null, bags_per_hour?: float|int|string|null}  $data
     */
    public function updateFooter(WeeklyReport $report, array $data): WeeklyReport
    {
        $report->loadMissing([
            'items.product:id,unit,include_in_production_summary',
            'items.order:id,order_type',
        ]);
        $oldAutoHours = $report->calculatedProductionHours();
        $produced = max(0, (float) $data['already_produced']);

        $hasHoursInput = array_key_exists('production_hours', $data)
            && $data['production_hours'] !== null
            && $data['production_hours'] !== '';

        $hasBagsPerHourInput = array_key_exists('bags_per_hour', $data)
            && $data['bags_per_hour'] !== null
            && $data['bags_per_hour'] !== '';

        if ($hasBagsPerHourInput) {
            $bagsPerHour = (float) $data['bags_per_hour'];
            if ($bagsPerHour <= 0) {
                throw ValidationException::withMessages([
                    'bags_per_hour' => 'Bags per hour must be greater than zero.',
                ]);
            }
            $report->bags_per_hour = $bagsPerHour;
        }

        $payload = ['already_produced' => $produced];

        if ($hasBagsPerHourInput) {
            $payload['bags_per_hour'] = $report->bags_per_hour;
        }

        $report->already_produced = $produced;
        $autoHours = $report->calculatedProductionHours();
        $postedHours = $hasHoursInput ? (float) $data['production_hours'] : null;
        $hoursMatchNewAuto = $postedHours !== null && abs($postedHours - $autoHours) <= 0.009;
        $hoursAreStaleAuto = $postedHours !== null && abs($postedHours - $oldAutoHours) <= 0.009;
        if ($hasHoursInput && ! $hoursMatchNewAuto && ! $hoursAreStaleAuto) {
            $payload['production_hours'] = $postedHours;
        } else {
            $payload['production_hours'] = null;
        }

        $report->update($payload);

        return $report->refresh();
    }

    /** @deprecated Use updateFooter */
    public function updateAlreadyProduced(WeeklyReport $report, float $value): WeeklyReport
    {
        return $this->updateFooter($report, ['already_produced' => $value]);
    }

    /**
     * Create one or more pending planned rows for the same order line.
     *
     * @param  array<string, mixed>  $data
     * @return Collection<int, WeeklyReportItem>
     */
    public function addItem(WeeklyReport $report, array $data): Collection
    {
        $orderItem = OrderItem::with(['product', 'order', 'dispatches'])->findOrFail($data['order_item_id']);
        SalesScope::authorizeOrderAccess($orderItem->order);

        $available = $this->availableWeeklyQty($orderItem);
        $qty = (int) $data['quantity'];
        $entries = max(1, (int) ($data['no_of_entries'] ?? 1));

        if ($qty < 1) {
            throw ValidationException::withMessages([
                'quantity' => ProductUnit::minMessage(),
            ]);
        }

        if ($entries < 1) {
            throw ValidationException::withMessages([
                'no_of_entries' => 'No. of Entries must be at least 1.',
            ]);
        }

        if ($entries > 100) {
            throw ValidationException::withMessages([
                'no_of_entries' => 'No. of Entries cannot exceed 100.',
            ]);
        }

        if ($available < 1) {
            throw ValidationException::withMessages([
                'quantity' => 'No remaining pending quantity for this order line (already planned on Daily Dispatch).',
            ]);
        }

        $totalQty = $qty * $entries;

        $freightMessage = \App\Support\LessFreight::goodsMessage(
            $data['less_freight_per_qty'] ?? null,
            \App\Support\LessFreight::gross($qty, (float) $orderItem->unit_price),
            $qty
        );
        if ($freightMessage) {
            throw ValidationException::withMessages([
                'less_freight_per_qty' => $freightMessage,
            ]);
        }

        $lessFreight = \App\Support\LessFreight::normalize($data['less_freight_per_qty'] ?? null);
        $lateFee = $this->receivableService->resolveManualLateFee(
            array_key_exists('accrued_late_fee', $data) ? ($data['accrued_late_fee'] ?? '') : null,
            0
        );
        $parentOrder = $orderItem->order;
        if ($parentOrder && $parentOrder->isRetail() && ($parentOrder->payment_type ?? 'cash') !== PaymentReceivableService::PAYMENT_TYPE_CREDIT) {
            $lateFee = 0.0;
            $lateFeeDispatchId = null;
        } elseif ($parentOrder && $parentOrder->isRetail()) {
            $lateFeeError = $this->receivableService->lateFeeDispatchErrorForOrder(
                $data['late_fee_dispatch_id'] ?? null,
                (int) $parentOrder->id,
                $lateFee
            );
            if ($lateFeeError) {
                throw ValidationException::withMessages([
                    'late_fee_dispatch_id' => $lateFeeError,
                ]);
            }
            $lateFeeDispatchId = $lateFee > 0 && ! empty($data['late_fee_dispatch_id'])
                ? (int) $data['late_fee_dispatch_id']
                : null;
        } else {
            $lateFeeError = $this->receivableService->lateFeeDispatchError(
                $data['late_fee_dispatch_id'] ?? null,
                (int) ($parentOrder?->dealer_id ?? 0),
                $lateFee,
                null,
                null,
                null,
                true
            );
            if ($lateFeeError) {
                throw ValidationException::withMessages([
                    'late_fee_dispatch_id' => $lateFeeError,
                ]);
            }
            $lateFeeDispatchId = $this->receivableService->storedLateFeeDispatchId(
                $data['late_fee_dispatch_id'] ?? null,
                $lateFee
            );
        }

        if ($totalQty > $available) {
            if ($entries > 1) {
                throw ValidationException::withMessages([
                    'no_of_entries' => 'Qty × No. of Entries (' . $qty . ' × ' . $entries . ' = ' . $totalQty
                        . ') cannot exceed the remaining pending quantity (' . $available . ').',
                ]);
            }

            throw ValidationException::withMessages([
                'quantity' => 'The entered quantity cannot exceed the remaining pending quantity (' . $available . ').',
            ]);
        }

        return DB::transaction(function () use ($report, $orderItem, $data, $qty, $entries, $lessFreight, $lateFee, $lateFeeDispatchId) {
            $maxSort = (int) $report->items()->max('sort_order');
            $created = collect();

            for ($i = 1; $i <= $entries; $i++) {
                $created->push($report->items()->create([
                    'sort_order'     => $maxSort + $i,
                    'order_id'       => $orderItem->order_id,
                    'order_item_id'  => $orderItem->id,
                    'product_id'     => $orderItem->product_id,
                    'quantity'       => $qty,
                    'less_freight_per_qty' => $lessFreight,
                    'accrued_late_fee' => $i === 1 ? $lateFee : 0,
                    'late_fee_dispatch_id' => $i === 1 ? $lateFeeDispatchId : null,
                    'transport_id'   => $data['transport_id'] ?? null,
                    'truck_number'   => $data['truck_number'] ?? null,
                    'driver_contact' => $data['driver_contact'] ?? null,
                    'note'           => $data['note'] ?? null,
                    'status'         => WeeklyReportItem::STATUS_PENDING,
                ]));
            }

            return $created;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateItem(WeeklyReportItem $item, array $data): WeeklyReportItem
    {
        if ($item->isLocked()) {
            if (array_key_exists('sort_order', $data)) {
                $item->update(['sort_order' => (int) $data['sort_order']]);

                return $item->refresh();
            }

            throw ValidationException::withMessages([
                'item' => 'Confirmed rows cannot be edited.',
            ]);
        }

        $item->loadMissing('product:id,price');
        $orderItem = OrderItem::with('dispatches')->findOrFail($item->order_item_id);
        $available = $this->availableWeeklyQty($orderItem, (int) $item->id);
        $qty = (int) ($data['quantity'] ?? $item->quantity);
        $dispatchKg = $item->dispatch_kg;
        $bagKg = $item->bag_kg;

        if ($qty < 1) {
            throw ValidationException::withMessages([
                'quantity' => ProductUnit::minMessage(),
            ]);
        }

        if ($this->kgContract->usesKg($orderItem)) {
            $this->restoreMissingKg($item);
            $item->refresh();
            $bagKg = $this->positiveNumber($data['bag_kg'] ?? null)
                ?? $this->positiveNumber($item->bag_kg);
            $storedDispatchKg = $this->positiveNumber($item->dispatch_kg);
            if ($bagKg === null && $storedDispatchKg !== null && $qty > 0) {
                $derived = $storedDispatchKg / $qty;
                if (abs(($derived * $qty) - $storedDispatchKg) < 0.05) {
                    $bagKg = round($derived, 2);
                }
            }
            if ($bagKg === null) {
                throw ValidationException::withMessages([
                    'bag_kg' => 'Enter kg per bag.',
                ]);
            }
            $dispatchKg = $this->kgContract->dispatchKg($qty, $bagKg);
            $this->kgContract->assertFits($orderItem, $dispatchKg, null, (int) $item->id, 'quantity');
        } elseif ($qty > $available) {
            throw ValidationException::withMessages([
                'quantity' => 'The entered quantity cannot exceed the remaining pending quantity (' . $available . ').',
            ]);
        }

        $item->loadMissing('order:id,order_type,dealer_id,payment_type');
        $isRetail = (bool) $item->order?->isRetail();

        $linePrice = $this->resolveListingUnitPrice($item, $orderItem, $data);
        $lessFreight = $item->less_freight_per_qty;
        if ($isRetail) {
            $lessFreight = null;
        } elseif (array_key_exists('less_freight_per_qty', $data) && ! $item->dispatch_trip_id) {
            $preview = $item->replicate();
            $preview->quantity = $qty;
            $preview->dispatch_kg = $this->kgContract->usesKg($orderItem) ? $dispatchKg : $item->dispatch_kg;
            $preview->unit_price = $linePrice;
            $preview->setRelation('orderItem', $orderItem);
            $preview->setRelation('product', $item->product);
            $freightMessage = \App\Support\LessFreight::goodsMessage(
                $data['less_freight_per_qty'],
                $this->kgContract->goodsAmount($preview),
                $qty
            );
            if ($freightMessage) {
                throw ValidationException::withMessages([
                    'less_freight_per_qty' => $freightMessage,
                ]);
            }
            $lessFreight = \App\Support\LessFreight::normalize($data['less_freight_per_qty']);
        }

        $lateFee = round((float) ($item->accrued_late_fee ?? 0), 2);
        $lateFeeDispatchId = $item->late_fee_dispatch_id;
        if (array_key_exists('accrued_late_fee', $data) || array_key_exists('late_fee_dispatch_id', $data)) {
            $lateFee = $this->receivableService->resolveManualLateFee(
                array_key_exists('accrued_late_fee', $data) ? ($data['accrued_late_fee'] ?? '') : $lateFee,
                $lateFee
            );
            $parentOrder = $item->order;
            if ($parentOrder && $parentOrder->isRetail() && ($parentOrder->payment_type ?? 'cash') !== PaymentReceivableService::PAYMENT_TYPE_CREDIT) {
                $lateFee = 0.0;
                $lateFeeDispatchId = null;
            } elseif ($parentOrder && $parentOrder->isRetail()) {
                $lateFeeError = $this->receivableService->lateFeeDispatchErrorForOrder(
                    $data['late_fee_dispatch_id'] ?? $lateFeeDispatchId,
                    (int) $parentOrder->id,
                    $lateFee,
                    null,
                    $item->late_fee_dispatch_id ? (int) $item->late_fee_dispatch_id : null
                );
                if ($lateFeeError) {
                    throw ValidationException::withMessages([
                        'late_fee_dispatch_id' => $lateFeeError,
                    ]);
                }
                $linked = $data['late_fee_dispatch_id'] ?? $lateFeeDispatchId;
                $lateFeeDispatchId = $lateFee > 0 && ! empty($linked) ? (int) $linked : null;
            } else {
            $lateFeeError = $this->receivableService->lateFeeDispatchError(
                $data['late_fee_dispatch_id'] ?? $lateFeeDispatchId,
                (int) ($item->order?->dealer_id ?? 0),
                $lateFee,
                null,
                $item->late_fee_dispatch_id ? (int) $item->late_fee_dispatch_id : null,
                $item->dispatch_id ? (int) $item->dispatch_id : null,
                true
            );
            if ($lateFeeError) {
                throw ValidationException::withMessages([
                    'late_fee_dispatch_id' => $lateFeeError,
                ]);
            }
            $lateFeeDispatchId = $this->receivableService->storedLateFeeDispatchId(
                $data['late_fee_dispatch_id'] ?? $lateFeeDispatchId,
                $lateFee,
                $item->dispatch_id ? (int) $item->dispatch_id : null
            );
            }
        }

        if ($item->dispatch_trip_id) {
            $lessFreight = null;
            $lateFee = 0.0;
            $lateFeeDispatchId = null;
        }

        $item->update([
            'quantity'       => $qty,
            'bag_kg'         => $this->kgContract->usesKg($orderItem) ? $bagKg : $item->bag_kg,
            'dispatch_kg'    => $this->kgContract->usesKg($orderItem) ? $dispatchKg : $item->dispatch_kg,
            'unit_price'     => $linePrice,
            'less_freight_per_qty' => $lessFreight,
            'accrued_late_fee' => $lateFee,
            'late_fee_dispatch_id' => $lateFeeDispatchId,
            'transport_id'   => $isRetail ? null : ($data['transport_id'] ?? $item->transport_id),
            'truck_number'   => $isRetail ? null : ($data['truck_number'] ?? $item->truck_number),
            'driver_contact' => $data['driver_contact'] ?? $item->driver_contact,
            'note'           => array_key_exists('note', $data) ? $data['note'] : $item->note,
            'sort_order'     => isset($data['sort_order']) ? (int) $data['sort_order'] : $item->sort_order,
        ]);

        $item->refresh();
        if ($item->dispatch_trip_id && ! $isRetail && empty($data['skip_trip_sync'])) {
            $this->syncSharedTripFields($item);
        }

        return $item;
    }

    /**
     * @param  list<array{id: int, sort_order: int}>  $orders
     */
    public function reorderItems(WeeklyReport $report, array $orders): void
    {
        DB::transaction(function () use ($report, $orders) {
            foreach ($orders as $row) {
                WeeklyReportItem::where('weekly_report_id', $report->id)
                    ->where('id', $row['id'])
                    ->update(['sort_order' => (int) $row['sort_order']]);
            }
        });
    }

    public function deleteItem(WeeklyReportItem $item): void
    {
        if ($item->isLocked()) {
            throw ValidationException::withMessages([
                'item' => 'Confirmed rows cannot be deleted. Delete the dispatch entry first if needed.',
            ]);
        }

        $tripId = $item->dispatch_trip_id;
        $item->delete();

        if (! $tripId) {
            return;
        }

        $hasItems = WeeklyReportItem::query()->where('dispatch_trip_id', $tripId)->exists();
        $hasDispatches = DispatchManagement::query()->where('dispatch_trip_id', $tripId)->exists();
        if (! $hasItems && ! $hasDispatches) {
            DispatchTrip::query()->whereKey($tripId)->delete();
        }
    }

    public function deleteReport(WeeklyReport $report): void
    {
        if ($report->hasConfirmedItems()) {
            throw ValidationException::withMessages([
                'report' => 'Cannot delete a report that has confirmed dispatch rows.',
            ]);
        }

        $report->items()->delete();
        $report->delete();
    }

    /**
     * Confirm a planned row → create real dispatch (same guards as DispatchManagementController::store).
     *
     * @param  array{status: int|string, partial_paid_amount?: mixed, accrued_late_fee?: mixed}  $payment
     */
    public function confirmItem(WeeklyReportItem $item, array $payment): DispatchManagement
    {
        if ($item->isConfirmed()) {
            throw ValidationException::withMessages([
                'item' => 'This row is already confirmed.',
            ]);
        }

        $item->loadMissing(['order.items.dispatches', 'orderItem.dispatches', 'product', 'report']);

        $isRetail = (bool) $item->order?->isRetail();
        $missing = [];
        if (! $isRetail && ! $item->transport_id) {
            $missing['transport_id'] = 'Please select a transporter before confirming.';
        }
        if (! $isRetail && ! $item->truck_number) {
            $missing['truck_number'] = 'Truck number is required before confirming.';
        }
        if (! $item->driver_contact) {
            $missing['driver_contact'] = 'Driver contact is required before confirming.';
        }
        if ($missing) {
            throw ValidationException::withMessages($missing);
        }

        $orderItem = $item->orderItem;
        if ($this->kgContract->usesKg($orderItem)) {
            $this->kgContract->assertFits($orderItem, (float) $item->dispatch_kg, null, (int) $item->id, 'quantity');
        } else {
            $pending = $orderItem->pendingQty();

            if ((int) $item->quantity > $pending) {
                throw ValidationException::withMessages([
                    'quantity' => 'The entered quantity cannot exceed the pending quantity (' . $pending . ').',
                ]);
            }
        }

        $parentOrder = $item->order;
        SalesScope::authorizeOrderAccess($parentOrder);

        // Sequential dispatch is disabled. Uncomment to require an older order
        // for the same dealer to be fully dispatched before this one.
        // $blockingPrior = $this->sequentialDispatch->findBlockingOrderFor($parentOrder, ['items.dispatches']);
        // if ($blockingPrior) {
        //     throw ValidationException::withMessages([
        //         'order_id' => 'Order ' . $blockingPrior->unique_order_id
        //             . ' must be fully dispatched before dispatching this order.',
        //     ]);
        // }

        $freightMessage = \App\Support\LessFreight::goodsMessage(
            $item->less_freight_per_qty,
            $this->kgContract->goodsAmount($item),
            (int) $item->quantity
        );
        if ($freightMessage) {
            throw ValidationException::withMessages([
                'less_freight_per_qty' => $freightMessage,
            ]);
        }

        $status = (int) $payment['status'];
        $partial = $status === DispatchManagement::STATUS_PARTIAL
            ? $payment['partial_paid_amount']
            : null;
        $lateFee = round((float) ($item->accrued_late_fee ?? 0), 2);
        $lateFeeDispatchId = $lateFee > 0 ? $item->late_fee_dispatch_id : null;

        if ($status === DispatchManagement::STATUS_PARTIAL) {
            $finalAmount = round(max(0, $this->kgContract->goodsAmount($item) - \App\Support\LessFreight::deduction(
                (int) $item->quantity,
                $item->less_freight_per_qty
            )) + $lateFee, 2);
            if ((float) $partial > $finalAmount) {
                throw ValidationException::withMessages([
                    'partial_paid_amount' => 'Paid amount cannot exceed total receivable of '
                        . PaymentReceivableService::formatMoney($finalAmount) . '.',
                ]);
            }
        }

        return DB::transaction(function () use ($item, $status, $partial, $lateFee, $lateFeeDispatchId) {
            if (! $item->dispatch_trip_id) {
                $order = $item->order;
                $trip = DispatchTrip::create([
                    'dealer_id' => $order?->dealer_id,
                    'dispatch_date' => $item->report->report_date->toDateString(),
                    'weekly_report_id' => $item->weekly_report_id,
                    'transport_id' => $item->transport_id,
                    'truck_number' => $item->truck_number,
                    'driver_contact' => $item->driver_contact,
                    'less_freight_per_qty' => $item->less_freight_per_qty,
                    'accrued_late_fee' => $lateFee,
                    'late_fee_dispatch_id' => $lateFeeDispatchId,
                    'late_fee_source' => $lateFee > 0
                        ? PaymentReceivableService::LATE_FEE_SOURCE_MANUAL
                        : null,
                    'status' => $status,
                    'partial_paid_amount' => $partial,
                ]);
                $item->dispatch_trip_id = $trip->id;
            }

            $dispatch = DispatchManagement::create([
                'order_id'            => $item->order_id,
                'order_item_id'       => $item->order_item_id,
                'product_id'          => $item->product_id,
                'line_role'           => $item->line_role,
                'no_of_bags'          => (int) $item->quantity,
                'bag_kg'              => $item->bag_kg,
                'dispatch_kg'         => $item->dispatch_kg,
                'unit_price'          => $item->unit_price,
                'less_freight_per_qty' => $item->less_freight_per_qty,
                'dispatch_date'       => $item->report->report_date->toDateString(),
                'transport_id'        => $item->transport_id,
                'truck_number'        => $item->truck_number,
                'driver_contact'        => $item->driver_contact,
                'status'                => $status,
                'partial_paid_amount'   => $partial,
                'accrued_late_fee'      => $lateFee,
                'late_fee_dispatch_id'  => $lateFeeDispatchId,
                'late_fee_source'       => $this->receivableService->nextLateFeeSource(
                    null,
                    PaymentReceivableService::LATE_FEE_SOURCE_MANUAL,
                    0,
                    $lateFee
                ),
                'weekly_report_item_id' => $item->id,
                'dispatch_trip_id'      => $item->dispatch_trip_id,
            ]);

            if ($lateFee > 0 && ! $lateFeeDispatchId) {
                $dispatch->updateQuietly(['late_fee_dispatch_id' => $dispatch->id]);
                DispatchTrip::query()->whereKey($item->dispatch_trip_id)->update([
                    'late_fee_dispatch_id' => $dispatch->id,
                ]);
            }

            $item->update([
                'status'           => WeeklyReportItem::STATUS_CONFIRMED,
                'dispatch_id'      => $dispatch->id,
                'dispatch_trip_id' => $item->dispatch_trip_id,
            ]);

            $order = OrderManagement::with(['items.dispatches'])->find($item->order_id);
            if ($order) {
                $order->syncPaymentStatusFromDispatches();
            }

            return $dispatch;
        });
    }

    /**
     * Create a retail order when this is a new party sale, then add one Daily Dispatch row.
     * An existing pending retail line is reused so a smaller dispatch does not open a second order.
     *
     * @param  array<string, mixed>  $data
     * @return Collection<int, WeeklyReportItem>
     */
    public function addRetailLine(WeeklyReport $report, array $data): Collection
    {
        if (! SalesScope::hasGlobalAccess()) {
            abort(403, 'Retail orders are available to admin and staff only.');
        }

        return DB::transaction(function () use ($report, $data) {
            if (! empty($data['order_item_id'])) {
                $orderItem = OrderItem::with('order')->findOrFail($data['order_item_id']);
                if (! $orderItem->order?->isRetail()) {
                    throw ValidationException::withMessages([
                        'order_item_id' => 'Select a pending retail order.',
                    ]);
                }
                SalesScope::authorizeOrderAccess($orderItem->order);
                $paymentType = $orderItem->order->payment_type ?? 'cash';
            } else {
                $qty = (int) $data['order_qty'];
                $price = (float) $data['unit_price'];
                $total = round($qty * $price, 2);
                $paymentType = $data['payment_type'];
                $order = OrderManagement::create([
                    'unique_order_id' => $this->nextOrderNumber($data['order_date']),
                    'order_type' => OrderManagement::TYPE_RETAIL,
                    'broker_id' => null,
                    'brand_id' => $data['brand_id'],
                    'dealer_id' => null,
                    'party_name' => $data['party_name'],
                    'order_date' => $data['order_date'],
                    'delivery_address' => null,
                    'note' => $data['note'] ?? null,
                    'payment_status' => $data['payment_status'],
                    'payment_type' => $paymentType,
                    'partial_paid_amount' => null,
                    'total_order_amount' => $total,
                    'grand_total' => $total,
                    'status' => 1,
                ]);
                $orderItem = $order->items()->create([
                    'product_id' => $data['product_id'],
                    'qty' => $qty,
                    'unit_price' => $price,
                    'total_price' => $total,
                ]);
                $orderItem->setRelation('order', $order);
            }

            return $this->addItem($report, [
                'order_item_id' => $orderItem->id,
                'quantity' => $data['quantity'],
                'less_freight_per_qty' => $data['less_freight_per_qty'] ?? null,
                'accrued_late_fee' => $paymentType === PaymentReceivableService::PAYMENT_TYPE_CREDIT
                    ? ($data['accrued_late_fee'] ?? null)
                    : null,
                'late_fee_dispatch_id' => $data['late_fee_dispatch_id'] ?? null,
                'no_of_entries' => 1,
                'transport_id' => $data['transport_id'] ?? null,
                'truck_number' => $data['truck_number'] ?? null,
                'driver_contact' => $data['driver_contact'] ?? null,
                'note' => $data['dispatch_note'] ?? null,
            ]);
        });
    }

    private function nextOrderNumber(string $orderDate): string
    {
        $date = Carbon::parse($orderDate);
        $startYear = $date->month >= 4 ? $date->year : $date->year - 1;
        $prefix = 'ORD/' . $startYear . '-' . substr((string) ($startYear + 1), -2) . '/';
        $max = 0;

        foreach (OrderManagement::withTrashed()->where('unique_order_id', 'like', $prefix . '%')->pluck('unique_order_id') as $id) {
            if (preg_match('/(\d+)$/', (string) $id, $matches)) {
                $max = max($max, (int) $matches[1]);
            }
        }

        return $prefix . str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * Pending order line items for manual pick (AJAX search).
     * When dealer_id is provided, only that dealer's unpaid/partial orders are returned.
     *
     * @return list<array<string, mixed>>
     */
    public function searchPendingOrderItems(?string $term = null, int $limit = 30, ?int $dealerId = null, string $orderType = OrderManagement::TYPE_SODA): array
    {
        $orderType = $orderType === OrderManagement::TYPE_RETAIL
            ? OrderManagement::TYPE_RETAIL
            : OrderManagement::TYPE_SODA;

        $query = OrderItem::query()
            ->with([
                'product:id,name,unit',
                'order:id,unique_order_id,order_date,dealer_id,brand_id,payment_status,order_type,party_name,payment_type',
                'order.dealer:id,user_id,firm_shop_name,city_id',
                'order.dealer.user:id,name',
                'order.dealer.city:id,city_name',
                'dispatches',
            ])
            ->whereHas('order', function ($q) use ($dealerId, $orderType) {
                SalesScope::scopeOrders($q);
                $q->where('order_type', $orderType);
                $q->whereIn('payment_status', OrderManagement::pendingPaymentStatuses());

                if ($orderType === OrderManagement::TYPE_SODA && $dealerId) {
                    $q->where('dealer_id', $dealerId);
                }
            })
            ->where(function ($pending) {
                $pending->where(function ($bags) {
                    $bags->where(function ($kg) {
                        $kg->whereNull('order_items.contract_qty_kg')
                            ->orWhere('order_items.contract_qty_kg', '<=', 0);
                    })->whereRaw(
                        'order_items.qty > (
                            COALESCE((
                                SELECT SUM(dm.no_of_bags)
                                FROM dispatch_management dm
                                WHERE dm.order_item_id = order_items.id
                                  AND dm.deleted_at IS NULL
                            ), 0)
                            + COALESCE((
                                SELECT SUM(wri.quantity)
                                FROM weekly_report_items wri
                                WHERE wri.order_item_id = order_items.id
                                  AND wri.status = ?
                                  AND wri.deleted_at IS NULL
                            ), 0)
                        )',
                        [WeeklyReportItem::STATUS_PENDING]
                    );
                })->orWhere('order_items.contract_qty_kg', '>', 0);
            });

        if ($term) {
            $like = '%' . $term . '%';
            $query->where(function ($q) use ($like) {
                $q->whereHas('order', fn ($oq) => $oq->where('unique_order_id', 'like', $like)->orWhere('party_name', 'like', $like))
                    ->orWhereHas('product', fn ($pq) => $pq->where('name', 'like', $like))
                    ->orWhereHas('order.dealer.user', fn ($dq) => $dq->where('name', 'like', $like))
                    ->orWhereHas('order.dealer', fn ($dq) => $dq->where('firm_shop_name', 'like', $like));
            });
        }

        return $query->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(function (OrderItem $item) {
                $dealer = $item->order?->dealer;
                $usesKg = $this->kgContract->usesKg($item);
                $availableKg = $usesKg ? $this->availableWeeklyKg($item) : 0.0;
                $available = $usesKg
                    ? ($availableKg > 0 ? max(1, (int) floor($availableKg)) : 0)
                    : $this->availableWeeklyQty($item);

                $orderDate = $item->order?->order_date?->format('d-m-Y') ?? '—';
                $party = $item->order?->partyLabel() ?? '—';

                return [
                    'order_item_id'  => $item->id,
                    'order_id'       => $item->order_id,
                    'unique_order_id'=> $item->order?->unique_order_id,
                    'order_type'     => $item->order?->order_type ?? OrderManagement::TYPE_SODA,
                    'payment_type'   => $item->order?->payment_type ?? 'cash',
                    'product_id'     => $item->product_id,
                    'product_name'   => $item->product?->name ?? '—',
                    'product_unit'   => $item->product?->unit,
                    'unit_price'     => (string) $item->unit_price,
                    'price_basis'    => \App\Support\SodaOrderPriceBasis::display($item),
                    'order_date'     => $orderDate,
                    'pending_qty'    => $usesKg ? $availableKg : $available,
                    'uses_kg'        => $usesKg,
                    'contract_qty_kg'=> $usesKg ? $this->kgContract->contractKg($item) : null,
                    'remaining_kg'   => $usesKg ? $availableKg : null,
                    'brand_id'       => $item->order?->brand_id,
                    'dealer_name'    => $party,
                    'party_name'     => $party,
                    'city_name'      => $dealer?->city?->city_name ?? '—',
                    'label'          => ($item->order?->orderTypeLabel() ?? 'Soda')
                        . ' · ' . ($item->order?->unique_order_id ?? '')
                        . ' - ' . $party
                        . ' - ' . $orderDate
                        . ' — ' . ($item->product?->name ?? '')
                        . ' (remaining: ' . ($usesKg ? $this->kgContract->formatKg($availableKg) : ($available . ' '
                        . ProductUnit::dispatchedSuffix($item->product?->unit))) . ')',
                ];
            })
            ->filter(fn (array $row) => $row['pending_qty'] > 0)
            ->values()
            ->all();
    }

    /**
     * Plan one soda truck on a Daily Dispatch day. Each line keeps its own order and quantity.
     * Less freight and the late fee belong to the trip.
     *
     * @param  array<string, mixed>  $data
     */
    public function addSodaTrip(WeeklyReport $report, array $data): DispatchTrip
    {
        $prepared = $this->prepareSodaTripLines($data);

        return DB::transaction(function () use ($report, $data, $prepared) {
            $trip = $this->makeSodaTrip($data, $prepared, $report->report_date->toDateString(), $report->id);
            $maxSort = (int) $report->items()->max('sort_order');

            foreach ($prepared['lines'] as $index => $line) {
                /** @var OrderItem $orderItem */
                $orderItem = $line['item'];
                $report->items()->create([
                    'sort_order'           => $maxSort + $index + 1,
                    'dispatch_trip_id'     => $trip->id,
                    'order_id'             => $orderItem->order_id,
                    'order_item_id'        => $orderItem->id,
                    'product_id'           => $line['product_id'] ?? $orderItem->product_id,
                    'line_role'            => $line['line_role'] ?? null,
                    'quantity'             => $line['quantity'],
                    'bag_kg'               => $line['bag_kg'] ?? null,
                    'dispatch_kg'          => $line['dispatch_kg'] ?? null,
                    'unit_price'           => $this->kgContract->storedSubPrice($line['line_role'] ?? null, $line['unit_price'] ?? null),
                    'less_freight_per_qty' => null,
                    'accrued_late_fee'     => 0,
                    'late_fee_dispatch_id' => null,
                    'transport_id'         => $data['transport_id'] ?? null,
                    'truck_number'         => $data['truck_number'] ?? null,
                    'driver_contact'       => $data['driver_contact'] ?? null,
                    'note'                 => self::blankToNull($data['note'] ?? null),
                    'status'               => WeeklyReportItem::STATUS_PENDING,
                ]);
            }

            app(\App\Services\DealerCreditService::class)->applyTripCredits($trip, $data['credit_uses'] ?? []);

            return $trip->refresh();
        });
    }

    /**
     * Add open soda orders to a trip that still has a pending line.
     *
     * @param  list<array<string, mixed>>  $lines
     */
    public function addTripLines(DispatchTrip $trip, array $lines): void
    {
        if ($trip->weeklyItems()->where('status', WeeklyReportItem::STATUS_PENDING)->doesntExist()) {
            throw ValidationException::withMessages([
                'trip' => 'Orders can be added only before the trip is confirmed.',
            ]);
        }

        $existingKeys = $trip->weeklyItems()->get()->map(
            fn ($item) => self::tripLineKey($item->order_item_id, $item->line_role, $item->product_id)
        );
        foreach ($lines as $index => $line) {
            $role = $line['line_role'] ?? null;
            $key = self::tripLineKey($line['order_item_id'] ?? 0, $role, $line['product_id'] ?? 0);
            if ($existingKeys->contains($key)) {
                throw ValidationException::withMessages([
                    'lines.'.$index.'.order_item_id' => strtolower((string) $role) === 'sub'
                        ? 'That sub product is already on this trip. Change its quantity on the trip instead.'
                        : 'That order is already on this trip.',
                ]);
            }
        }

        $prepared = $this->prepareSodaTripLines([
            'dealer_id' => $trip->dealer_id,
            'lines' => $lines,
            'less_freight_per_qty' => $trip->less_freight_per_qty,
        ], $trip);
        $report = $trip->report;
        if (! $report) {
            throw ValidationException::withMessages([
                'trip' => 'This trip is not on a Daily Dispatch day.',
            ]);
        }

        $lead = $trip->weeklyItems()->orderBy('id')->first();

        DB::transaction(function () use ($report, $trip, $prepared, $lead) {
            $maxSort = (int) $report->items()->max('sort_order');

            foreach ($prepared['lines'] as $index => $line) {
                /** @var OrderItem $orderItem */
                $orderItem = $line['item'];
                $report->items()->create([
                    'sort_order' => $maxSort + $index + 1,
                    'dispatch_trip_id' => $trip->id,
                    'order_id' => $orderItem->order_id,
                    'order_item_id' => $orderItem->id,
                    'product_id' => $line['product_id'] ?? $orderItem->product_id,
                    'line_role' => $line['line_role'] ?? null,
                    'quantity' => $line['quantity'],
                    'bag_kg' => $line['bag_kg'] ?? null,
                    'dispatch_kg' => $line['dispatch_kg'] ?? null,
                    'unit_price' => $this->kgContract->storedSubPrice($line['line_role'] ?? null, $line['unit_price'] ?? null),
                    'less_freight_per_qty' => null,
                    'accrued_late_fee' => 0,
                    'late_fee_dispatch_id' => null,
                    'transport_id' => $lead?->transport_id,
                    'truck_number' => $lead?->truck_number,
                    'driver_contact' => $lead?->driver_contact,
                    'note' => null,
                    'status' => WeeklyReportItem::STATUS_PENDING,
                ]);
            }

            app(\App\Services\DealerCreditService::class)->applyTripCredits($trip, []);
        });
    }

    /**
     * Save a soda truck straight to Dispatch. Payment stays on each line.
     *
     * @param  array<string, mixed>  $data
     */
    public function dispatchSodaTrip(array $data): DispatchTrip
    {
        $prepared = $this->prepareSodaTripLines($data);
        $markPaid = (bool) ($data['mark_paid'] ?? false);

        $status = $markPaid
            ? DispatchManagement::STATUS_PAID
            : (int) ($data['status'] ?? DispatchManagement::STATUS_UNPAID);
        $partial = $status === DispatchManagement::STATUS_PARTIAL
            ? ($data['partial_paid_amount'] ?? null)
            : null;
        $this->assertTripPartial($prepared, $partial, $status);

        return DB::transaction(function () use ($data, $prepared, $status, $partial) {
            $trip = $this->makeSodaTrip($data, $prepared, (string) $data['dispatch_date'], null);
            $trip->update([
                'status' => $status,
                'partial_paid_amount' => $partial,
                'late_fee_source' => $prepared['late_fee'] > 0
                    ? PaymentReceivableService::LATE_FEE_SOURCE_MANUAL
                    : null,
            ]);
            $syncedOrders = [];

            foreach ($prepared['lines'] as $line) {
                /** @var OrderItem $orderItem */
                $orderItem = $line['item'];

                DispatchManagement::create([
                    'dispatch_trip_id'      => $trip->id,
                    'order_id'              => $orderItem->order_id,
                    'order_item_id'         => $orderItem->id,
                    'product_id'            => $line['product_id'] ?? $orderItem->product_id,
                    'line_role'             => $line['line_role'] ?? null,
                    'no_of_bags'            => (int) $line['quantity'],
                    'bag_kg'                => $line['bag_kg'] ?? null,
                    'dispatch_kg'           => $line['dispatch_kg'] ?? null,
                    'unit_price'            => $this->kgContract->storedSubPrice($line['line_role'] ?? null, $line['unit_price'] ?? null),
                    'less_freight_per_qty'  => null,
                    'dispatch_date'         => $trip->dispatch_date->toDateString(),
                    'transport_id'          => $data['transport_id'] ?? null,
                    'truck_number'          => $data['truck_number'] ?? null,
                    'driver_contact'        => $data['driver_contact'] ?? null,
                    'status'                => $status,
                    'partial_paid_amount'   => null,
                    'accrued_late_fee'      => 0,
                    'late_fee_dispatch_id'  => null,
                    'late_fee_source'       => null,
                ]);

                $syncedOrders[(int) $orderItem->order_id] = true;
            }

            foreach (array_keys($syncedOrders) as $orderId) {
                $order = OrderManagement::with(['items.dispatches'])->find($orderId);
                $order?->syncPaymentStatusFromDispatches();
            }

            $trip->refresh();
            if ((float) $trip->accrued_late_fee > 0 && ! $trip->late_fee_dispatch_id) {
                $leadId = (int) $trip->dispatches()->min('id');
                if ($leadId > 0) {
                    $trip->update(['late_fee_dispatch_id' => $leadId]);
                }
            }

            app(\App\Services\DealerCreditService::class)->applyTripCredits($trip->fresh(), $data['credit_uses'] ?? []);

            return $trip->refresh();
        });
    }

    /**
     * Confirm every pending line. Payment, freight, and the late fee stay on the trip.
     *
     * @param  array{status?: int|string, partial_paid_amount?: mixed}  $payment
     */
    public function confirmTrip(DispatchTrip $trip, array $payment, bool $markPaid = false): void
    {
        $pending = $trip->weeklyItems()
            ->where('status', WeeklyReportItem::STATUS_PENDING)
            ->orderBy('id')
            ->get();

        if ($pending->isEmpty()) {
            throw ValidationException::withMessages([
                'trip' => 'This trip has no pending orders to confirm.',
            ]);
        }

        $status = $markPaid
            ? DispatchManagement::STATUS_PAID
            : (int) ($payment['status'] ?? DispatchManagement::STATUS_UNPAID);
        $partial = $status === DispatchManagement::STATUS_PARTIAL
            ? ($payment['partial_paid_amount'] ?? null)
            : null;

        $summary = $this->receivableService->summarizeTrip($trip->load('weeklyItems.orderItem'));
        if ($status === DispatchManagement::STATUS_PARTIAL) {
            if ($partial === null || $partial === '') {
                throw ValidationException::withMessages([
                    'partial_paid_amount' => 'Please enter the paid amount.',
                ]);
            }
            if ((float) $partial > $summary['total_receivable']) {
                throw ValidationException::withMessages([
                    'partial_paid_amount' => 'Paid amount cannot exceed total receivable of '
                        .PaymentReceivableService::formatMoney($summary['total_receivable']).'.',
                ]);
            }
        }

        DB::transaction(function () use ($trip, $pending, $status, $partial) {
            $trip->update([
                'status' => $status,
                'partial_paid_amount' => $partial,
                'late_fee_source' => (float) $trip->accrued_late_fee > 0
                    ? PaymentReceivableService::LATE_FEE_SOURCE_MANUAL
                    : null,
            ]);

            foreach ($pending as $item) {
                $item->update([
                    'less_freight_per_qty' => null,
                    'accrued_late_fee' => 0,
                    'late_fee_dispatch_id' => null,
                ]);
                $dispatch = $this->confirmItem($item->refresh(), [
                    'status' => $status,
                    'partial_paid_amount' => null,
                ]);
                $dispatch->updateQuietly([
                    'less_freight_per_qty' => null,
                    'accrued_late_fee' => 0,
                    'late_fee_dispatch_id' => null,
                    'late_fee_source' => null,
                    'partial_paid_amount' => null,
                ]);
            }

            $trip->refresh();
            if ((float) $trip->accrued_late_fee > 0 && ! $trip->late_fee_dispatch_id) {
                $leadId = (int) $trip->dispatches()->min('id');
                if ($leadId > 0) {
                    $trip->update(['late_fee_dispatch_id' => $leadId]);
                }
            }
        });
    }

    public function markTripPaid(DispatchTrip $trip): int
    {
        $dispatches = $trip->dispatches()->get();

        if ($dispatches->isEmpty()) {
            throw ValidationException::withMessages([
                'trip' => 'Confirm the trip before marking it paid.',
            ]);
        }

        DB::transaction(function () use ($trip, $dispatches) {
            $orderIds = [];
            foreach ($dispatches as $dispatch) {
                SalesScope::authorizeDispatchAccess($dispatch);
                $dispatch->update([
                    'status' => DispatchManagement::STATUS_PAID,
                    'partial_paid_amount' => null,
                    'less_freight_per_qty' => null,
                    'accrued_late_fee' => 0,
                    'late_fee_dispatch_id' => null,
                ]);
                $orderIds[(int) $dispatch->order_id] = true;
            }

            $trip->update([
                'status' => DispatchManagement::STATUS_PAID,
                'partial_paid_amount' => null,
            ]);

            foreach (array_keys($orderIds) as $orderId) {
                $order = OrderManagement::with(['items.dispatches.trip'])->find($orderId);
                $order?->syncPaymentStatusFromDispatches();
            }
        });

        return $dispatches->count();
    }

    /**
     * @param  array{status: int|string, partial_paid_amount?: mixed}  $payment
     */
    public function updateTripPayment(DispatchTrip $trip, array $payment): void
    {
        $dispatches = $trip->dispatches()->get();
        if ($dispatches->isEmpty()) {
            throw ValidationException::withMessages([
                'trip' => 'Confirm the trip before updating its payment.',
            ]);
        }

        foreach ($dispatches as $dispatch) {
            SalesScope::authorizeDispatchAccess($dispatch);
        }

        $status = (int) $payment['status'];
        $partial = $status === DispatchManagement::STATUS_PARTIAL
            ? ($payment['partial_paid_amount'] ?? null)
            : null;
        $summary = $this->receivableService->summarizeTrip($trip);
        if ($status === DispatchManagement::STATUS_PARTIAL) {
            if ($partial === null || $partial === '') {
                throw ValidationException::withMessages([
                    'partial_paid_amount' => 'Please enter the paid amount.',
                ]);
            }
            if ((float) $partial > $summary['total_receivable']) {
                throw ValidationException::withMessages([
                    'partial_paid_amount' => 'Paid amount cannot exceed total receivable of '
                        .PaymentReceivableService::formatMoney($summary['total_receivable']).'.',
                ]);
            }
        }

        DB::transaction(function () use ($trip, $dispatches, $status, $partial) {
            $trip->update([
                'status' => $status,
                'partial_paid_amount' => $partial,
            ]);

            $orderIds = [];
            foreach ($dispatches as $dispatch) {
                $dispatch->update([
                    'status' => $status,
                    'partial_paid_amount' => null,
                    'less_freight_per_qty' => null,
                    'accrued_late_fee' => 0,
                    'late_fee_dispatch_id' => null,
                ]);
                $orderIds[(int) $dispatch->order_id] = true;
            }

            foreach (array_keys($orderIds) as $orderId) {
                $order = OrderManagement::with(['items.dispatches.trip'])->find($orderId);
                $order?->syncPaymentStatusFromDispatches();
            }
        });
    }

    /**
     * Save every pending order on the trip, then the trip freight and late fee.
     *
     * @param  list<array<string, mixed>>  $lines
     * @param  array<string, mixed>  $charges
     */
    public function saveTrip(DispatchTrip $trip, array $lines, array $charges): void
    {
        DB::transaction(function () use ($trip, $lines, $charges) {
            $items = $trip->weeklyItems()->get()->keyBy('id');
            // Save the lines that shrink first, so KG moved from one sub product
            // to another is checked against the total of the whole trip.
            $lines = collect($lines)->sortBy(function (array $line) use ($items) {
                $item = $items->get((int) ($line['id'] ?? 0));
                if (! $item || (float) $item->dispatch_kg <= 0) {
                    return 0;
                }
                $bagKg = (float) ($line['bag_kg'] ?? 0) ?: (float) $item->bag_kg;

                return (int) ($line['quantity'] ?? $item->quantity) * $bagKg - (float) $item->dispatch_kg;
            });

            foreach ($lines as $line) {
                $item = $items->get((int) ($line['id'] ?? 0));

                if (! $item || $item->isLocked()) {
                    continue;
                }

                $this->updateItem($item, $line + ['skip_trip_sync' => true]);
            }

            if ($trip->weeklyItems()->where('status', WeeklyReportItem::STATUS_PENDING)->exists()) {
                $this->updateTripCharges($trip->refresh(), $charges);
            }
        });
    }

    /**
     * Move a trip that is still pending onto another Daily Dispatch day.
     */
    public function changeTripDate(DispatchTrip $trip, string $reportDate): WeeklyReport
    {
        $date = Carbon::parse($reportDate)->toDateString();
        $items = $trip->weeklyItems()->orderBy('id')->get();

        if ($items->isEmpty() || $items->contains(fn (WeeklyReportItem $item) => $item->isLocked()) || $trip->dispatches()->exists()) {
            throw ValidationException::withMessages([
                'report_date' => 'The date can be changed only while this trip is still pending.',
            ]);
        }

        $currentDate = $trip->report?->report_date?->toDateString() ?? $trip->dispatch_date?->toDateString();
        if ($currentDate === $date) {
            throw ValidationException::withMessages([
                'report_date' => 'This trip is already on that date.',
            ]);
        }

        return DB::transaction(function () use ($trip, $items, $date) {
            $target = $this->findOrCreateDayReport($date);
            $maxSort = (int) $target->items()->max('sort_order');

            $trip->update([
                'weekly_report_id' => $target->id,
                'dispatch_date' => $date,
            ]);

            foreach ($items as $index => $item) {
                $item->update([
                    'weekly_report_id' => $target->id,
                    'sort_order' => $maxSort + $index + 1,
                ]);
            }

            return $target;
        });
    }

    /**
     * Move one pending Daily Dispatch row onto another day.
     * A row that still belongs to an open trip moves the whole trip.
     */
    public function changeItemDate(WeeklyReportItem $item, string $reportDate): WeeklyReport
    {
        if ($item->isLocked() || $item->dispatch_id) {
            throw ValidationException::withMessages([
                'report_date' => 'The date can be changed only while this order is still pending.',
            ]);
        }

        $trip = $item->dispatch_trip_id ? $item->trip : null;
        if ($trip && ! $trip->dispatches()->exists() && $trip->weeklyItems()->where('status', WeeklyReportItem::STATUS_CONFIRMED)->doesntExist()) {
            return $this->changeTripDate($trip, $reportDate);
        }

        $date = Carbon::parse($reportDate)->toDateString();
        $currentDate = $item->report?->report_date?->toDateString();
        if ($currentDate === $date) {
            throw ValidationException::withMessages([
                'report_date' => 'This order is already on that date.',
            ]);
        }

        return DB::transaction(function () use ($item, $date) {
            $target = $this->findOrCreateDayReport($date);
            $maxSort = (int) $target->items()->max('sort_order');
            $item->update([
                'weekly_report_id' => $target->id,
                'sort_order' => $maxSort + 1,
            ]);

            return $target;
        });
    }

    public function deleteTrip(DispatchTrip $trip): void
    {
        $items = $trip->weeklyItems()
            ->where('status', WeeklyReportItem::STATUS_PENDING)
            ->orderByDesc('id')
            ->get();

        if ($items->isEmpty()) {
            throw ValidationException::withMessages([
                'trip' => 'This trip has no pending orders to remove.',
            ]);
        }

        DB::transaction(function () use ($items) {
            foreach ($items as $item) {
                $this->deleteItem($item);
            }
        });
    }

    public function updateTripCharges(DispatchTrip $trip, array $data): DispatchTrip
    {
        if ($trip->dispatches()->exists() && $trip->weeklyItems()->where('status', WeeklyReportItem::STATUS_PENDING)->doesntExist()) {
            throw ValidationException::withMessages([
                'trip' => 'Confirmed trip charges are kept on the trip payment.',
            ]);
        }

        $tripItems = $trip->weeklyItems()->with(['orderItem:id,product_id,unit_price', 'product:id,price'])->get();
        $tripGoods = 0.0;
        $tripQty = 0;
        foreach ($tripItems as $tripItem) {
            $tripQty += (int) $tripItem->quantity;
            $tripGoods += $this->kgContract->goodsAmount($tripItem);
        }
        $freightMessage = \App\Support\LessFreight::goodsMessage(
            $data['less_freight_per_qty'] ?? null,
            round($tripGoods, 2),
            $tripQty
        );
        if ($freightMessage) {
            throw ValidationException::withMessages([
                'less_freight_per_qty' => $freightMessage,
            ]);
        }

        $lateFee = $this->receivableService->resolveManualLateFee(
            array_key_exists('accrued_late_fee', $data) ? ($data['accrued_late_fee'] ?? '') : (float) $trip->accrued_late_fee,
            (float) $trip->accrued_late_fee
        );
        $tripLeadId = $trip->dispatches()->min('id');
        $chosenLateFeeDispatch = array_key_exists('late_fee_dispatch_id', $data)
            ? $data['late_fee_dispatch_id']
            : $trip->late_fee_dispatch_id;
        if ($lateFee > 0 && ($chosenLateFeeDispatch === null || $chosenLateFeeDispatch === '') && ! $trip->late_fee_dispatch_id) {
            $chosenLateFeeDispatch = PaymentReceivableService::LATE_FEE_SELF;
        }
        $lateFeeError = $this->receivableService->lateFeeDispatchError(
            $chosenLateFeeDispatch,
            (int) $trip->dealer_id,
            $lateFee,
            null,
            $trip->late_fee_dispatch_id ? (int) $trip->late_fee_dispatch_id : null,
            $tripLeadId ? (int) $tripLeadId : null,
            true
        );
        if ($lateFeeError) {
            throw ValidationException::withMessages([
                'late_fee_dispatch_id' => $lateFeeError,
            ]);
        }

        $tripFields = [
            'less_freight_per_qty' => \App\Support\LessFreight::normalize($data['less_freight_per_qty'] ?? null),
            'accrued_late_fee' => $lateFee,
            'late_fee_dispatch_id' => $this->receivableService->storedLateFeeDispatchId(
                $chosenLateFeeDispatch,
                $lateFee,
                $tripLeadId ? (int) $tripLeadId : null
            ),
            'late_fee_source' => $lateFee > 0 ? PaymentReceivableService::LATE_FEE_SOURCE_MANUAL : null,
        ];
        if (array_key_exists('transport_id', $data)) {
            $tripFields['transport_id'] = $data['transport_id'] ?: null;
        }
        if (array_key_exists('truck_number', $data)) {
            $tripFields['truck_number'] = $data['truck_number'] ?: null;
        }
        if (array_key_exists('driver_contact', $data)) {
            $tripFields['driver_contact'] = $data['driver_contact'] ?: null;
        }
        if (array_key_exists('note', $data)) {
            $tripFields['note'] = self::blankToNull($data['note'] ?? null);
        }
        if (array_key_exists('reference', $data)) {
            $tripFields['reference'] = self::blankToNull($data['reference'] ?? null);
        }
        if (array_key_exists('bill_to_dealer_id', $data)) {
            $tripFields = array_merge($tripFields, self::billToSnapshot($data['bill_to_dealer_id'] ?? null));
        }
        $trip->update($tripFields);
        if (array_key_exists('transport_id', $tripFields) || array_key_exists('truck_number', $tripFields) || array_key_exists('driver_contact', $tripFields)) {
            $shared = array_intersect_key($tripFields, array_flip(['transport_id', 'truck_number', 'driver_contact']));
            WeeklyReportItem::query()->where('dispatch_trip_id', $trip->id)->update($shared);
            DispatchManagement::query()->where('dispatch_trip_id', $trip->id)->update($shared);
        }
        if (array_key_exists('note', $tripFields)) {
            WeeklyReportItem::query()->where('dispatch_trip_id', $trip->id)->update(['note' => $tripFields['note']]);
        }

        WeeklyReportItem::query()->where('dispatch_trip_id', $trip->id)->update([
            'less_freight_per_qty' => null,
            'accrued_late_fee' => 0,
            'late_fee_dispatch_id' => null,
        ]);

        return $trip->refresh();
    }

    public function tripFreightError(int $tripId, mixed $rate): ?string
    {
        $items = WeeklyReportItem::query()
            ->where('dispatch_trip_id', $tripId)
            ->with(['orderItem:id,product_id,unit_price', 'product:id,price'])
            ->get();
        $goods = 0.0;
        $qty = 0;
        foreach ($items as $item) {
            $qty += (int) $item->quantity;
            $goods += $this->kgContract->goodsAmount($item);
        }

        return \App\Support\LessFreight::goodsMessage($rate, round($goods, 2), $qty);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{dealer_id: int, freight: ?string, late_fee: float, late_fee_dispatch_id: ?int, lines: Collection<int, array{item: OrderItem, quantity: int, status?: int, partial_paid_amount?: mixed}>}
     */
    private function prepareSodaTripLines(array $data, ?DispatchTrip $existingTrip = null): array
    {
        $rawLines = collect($data['lines'] ?? [])
            ->filter(fn ($line) => is_array($line))
            ->values();

        if ($rawLines->isEmpty()) {
            throw ValidationException::withMessages([
                'lines' => 'Select at least one order and enter a quantity.',
            ]);
        }

        $ids = $rawLines->map(fn (array $line) => (int) ($line['order_item_id'] ?? 0));
        if ($ids->contains(0)) {
            throw ValidationException::withMessages([
                'lines' => 'Select an open soda order.',
            ]);
        }
        $lineKeys = $rawLines->map(
            fn (array $line) => self::tripLineKey($line['order_item_id'] ?? 0, $line['line_role'] ?? null, $line['product_id'] ?? 0)
        );
        if ($lineKeys->unique()->count() !== $lineKeys->count()) {
            throw ValidationException::withMessages([
                'lines' => 'Each order product can be selected only once for the same main or sub product.',
            ]);
        }

        $orderItems = OrderItem::with(['product', 'order', 'dispatches'])
            ->whereIn('id', $ids->all())
            ->get()
            ->keyBy('id');

        $dealerId = null;
        $lines = collect();

        foreach ($rawLines as $index => $line) {
            $orderItem = $orderItems->get((int) $line['order_item_id']);
            if (! $orderItem || ! $orderItem->order || $orderItem->order->isRetail()) {
                throw ValidationException::withMessages([
                    'lines.'.$index.'.order_item_id' => 'Select an open soda order.',
                ]);
            }

            SalesScope::authorizeOrderAccess($orderItem->order);
            $lineDealerId = (int) $orderItem->order->dealer_id;
            $dealerId ??= $lineDealerId;

            if ($dealerId !== $lineDealerId) {
                throw ValidationException::withMessages([
                    'lines' => 'All orders on a trip must belong to the same dealer.',
                ]);
            }

            if (! empty($data['dealer_id']) && (int) $data['dealer_id'] !== $lineDealerId) {
                throw ValidationException::withMessages([
                    'dealer_id' => 'The selected orders do not belong to this dealer.',
                ]);
            }

            $kgLine = null;
            if ($this->kgContract->usesKg($orderItem)) {
                $kgLine = $this->kgContract->normalizeDispatchLine($orderItem, $line, 'lines.'.$index.'.');
                $quantity = $kgLine['quantity'];
                $already = (float) $lines->where(fn ($prepared) => (int) $prepared['item']->id === (int) $orderItem->id)
                    ->sum('dispatch_kg');
                $remaining = $this->availableWeeklyKg($orderItem) - $already;
                if ($kgLine['dispatch_kg'] - $remaining > 0.009) {
                    throw ValidationException::withMessages([
                        'lines.'.$index.'.dispatch_kg' => 'Dispatch KG cannot exceed the remaining contract KG ('.$this->kgContract->formatKg(max(0, $remaining)).').',
                    ]);
                }
                $price = $kgLine['unit_price'];
            } else {
                $quantity = (int) ($line['quantity'] ?? 0);
                $available = $this->availableWeeklyQty($orderItem);
                if ($quantity < 1) {
                    throw ValidationException::withMessages([
                        'lines.'.$index.'.quantity' => ProductUnit::minMessage(),
                    ]);
                }
                if ($quantity > $available) {
                    throw ValidationException::withMessages([
                        'lines.'.$index.'.quantity' => 'The quantity cannot exceed the remaining quantity ('.$available.').',
                    ]);
                }
                $price = (float) $orderItem->unit_price;
            }

            $lines->push([
                'item' => $orderItem,
                'quantity' => $quantity,
                'line_role' => $kgLine['line_role'] ?? null,
                'product_id' => $kgLine['product_id'] ?? $orderItem->product_id,
                'bag_kg' => $kgLine['bag_kg'] ?? null,
                'dispatch_kg' => $kgLine['dispatch_kg'] ?? null,
                'unit_price' => $price,
                'status' => isset($line['status']) ? (int) $line['status'] : null,
                'partial_paid_amount' => $line['partial_paid_amount'] ?? null,
            ]);
        }

        $goods = 0.0;
        $tripQty = 0;
        foreach ($lines as $preparedLine) {
            $tripQty += (int) $preparedLine['quantity'];
            $goods += ! empty($preparedLine['dispatch_kg'])
                ? round((float) $preparedLine['dispatch_kg'] * (float) $preparedLine['unit_price'], 2)
                : \App\Support\LessFreight::gross((int) $preparedLine['quantity'], (float) $preparedLine['unit_price']);
        }
        if ($existingTrip) {
            $existingTrip->loadMissing(['weeklyItems.orderItem:id,product_id,unit_price', 'weeklyItems.product:id,price']);
            foreach ($existingTrip->weeklyItems as $existingItem) {
                $tripQty += (int) $existingItem->quantity;
                $goods += $this->kgContract->goodsAmount($existingItem);
            }
        }
        $freightMessage = \App\Support\LessFreight::goodsMessage(
            $data['less_freight_per_qty'] ?? null,
            round($goods, 2),
            $tripQty
        );
        if ($freightMessage) {
            throw ValidationException::withMessages([
                'less_freight_per_qty' => $freightMessage,
            ]);
        }

        $lateFee = $this->receivableService->resolveManualLateFee(
            array_key_exists('accrued_late_fee', $data) ? ($data['accrued_late_fee'] ?? '') : null,
            0
        );
        $lateFeeError = $this->receivableService->lateFeeDispatchError(
            $data['late_fee_dispatch_id'] ?? null,
            (int) $dealerId,
            $lateFee,
            null,
            null,
            null,
            true
        );
        if ($lateFeeError) {
            throw ValidationException::withMessages([
                'late_fee_dispatch_id' => $lateFeeError,
            ]);
        }

        return [
            'dealer_id' => (int) $dealerId,
            'freight' => \App\Support\LessFreight::normalize($data['less_freight_per_qty'] ?? null),
            'late_fee' => $lateFee,
            'late_fee_dispatch_id' => $this->receivableService->storedLateFeeDispatchId(
                $data['late_fee_dispatch_id'] ?? null,
                $lateFee
            ),
            'lines' => $lines,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array{dealer_id: int, freight: ?string, late_fee: float, late_fee_dispatch_id: ?int, lines: Collection}  $prepared
     */
    private function makeSodaTrip(array $data, array $prepared, string $dispatchDate, ?int $reportId): DispatchTrip
    {
        return DispatchTrip::create([
            'dealer_id' => $prepared['dealer_id'],
            'dispatch_date' => $dispatchDate,
            'weekly_report_id' => $reportId,
            'transport_id' => $data['transport_id'] ?? null,
            'truck_number' => $data['truck_number'] ?? null,
            'driver_contact' => $data['driver_contact'] ?? null,
            'reference' => self::blankToNull($data['reference'] ?? null),
            'note' => self::blankToNull($data['note'] ?? null),
            ...self::billToSnapshot($data['bill_to_dealer_id'] ?? null),
            'less_freight_per_qty' => $prepared['freight'],
            'accrued_late_fee' => $prepared['late_fee'],
            'late_fee_dispatch_id' => $prepared['late_fee_dispatch_id'],
        ]);
    }

    /** Copy the active dealer's name, city, and shop address onto the trip bill. */
    private static function billToSnapshot(mixed $dealerId): array
    {
        $empty = [
            'bill_to_name' => null,
            'bill_to_city' => null,
            'bill_to_address' => null,
        ];
        if ($dealerId === null || $dealerId === '') {
            return $empty;
        }

        $dealer = \App\Models\DealerManagement::query()
            ->with(['user:id,name,status', 'city:id,city_name'])
            ->find((int) $dealerId);
        if (! $dealer || (int) ($dealer->user?->status ?? 0) !== 1) {
            throw ValidationException::withMessages([
                'bill_to_dealer_id' => 'Choose an active dealer for Bill To.',
            ]);
        }

        $name = trim((string) ($dealer->user?->name ?: $dealer->firm_shop_name ?: $dealer->applicant_name));
        $address = trim((string) $dealer->firm_shop_address);

        return [
            'bill_to_name' => self::blankToNull($name),
            'bill_to_city' => self::blankToNull($dealer->city?->city_name),
            'bill_to_address' => self::blankToNull(mb_substr($address, 0, 500)),
        ];
    }

    /**
     * Contract KG details copied back when a confirmed dispatch is opened again.
     * A bag-only row keeps these empty.
     *
     * @return array{line_role: ?string, bag_kg: mixed, dispatch_kg: mixed}
     */
    private function kgFields(WeeklyReportItem|DispatchManagement $primary, WeeklyReportItem|DispatchManagement|null $fallback = null): array
    {
        $lineRole = $primary->line_role ?: $fallback?->line_role;
        $bagKg = $this->positiveNumber($primary->bag_kg) ?? $this->positiveNumber($fallback?->bag_kg);
        $dispatchKg = $this->positiveNumber($primary->dispatch_kg) ?? $this->positiveNumber($fallback?->dispatch_kg);
        $unitPrice = $this->positiveNumber($primary->unit_price) ?? $this->positiveNumber($fallback?->unit_price);

        return [
            'line_role' => $lineRole ?: null,
            'bag_kg' => $bagKg,
            'dispatch_kg' => $dispatchKg,
            'unit_price' => $unitPrice,
        ];
    }

    /**
     * A pending row opened from an older delete can have lost its Contract KG.
     * Restore it from the deleted Daily Dispatch row or dispatch, and leave bag orders alone.
     */
    private function restoreMissingKg(WeeklyReportItem $item): void
    {
        if ($item->isLocked() || $this->positiveNumber($item->dispatch_kg) !== null) {
            return;
        }

        $contractKg = OrderItem::query()->whereKey($item->order_item_id)->value('contract_qty_kg');
        if ($contractKg === null || (float) $contractKg <= 0) {
            return;
        }

        $source = WeeklyReportItem::onlyTrashed()
            ->where('order_item_id', $item->order_item_id)
            ->where('product_id', $item->product_id)
            ->when($item->dispatch_trip_id, fn ($query) => $query->where('dispatch_trip_id', $item->dispatch_trip_id))
            ->where('quantity', $item->quantity)
            ->whereNotNull('dispatch_kg')
            ->where('dispatch_kg', '>', 0)
            ->orderByDesc('id')
            ->first();

        $dispatch = DispatchManagement::onlyTrashed()
            ->where('order_item_id', $item->order_item_id)
            ->where('product_id', $item->product_id)
            ->when($item->dispatch_trip_id, fn ($query) => $query->where('dispatch_trip_id', $item->dispatch_trip_id))
            ->where('no_of_bags', $item->quantity)
            ->whereNotNull('dispatch_kg')
            ->where('dispatch_kg', '>', 0)
            ->orderByDesc('id')
            ->first();

        $fields = $source
            ? $this->kgFields($source, $dispatch)
            : ($dispatch ? $this->kgFields($dispatch) : null);
        if ($fields === null || $this->positiveNumber($fields['dispatch_kg']) === null) {
            return;
        }

        $item->update($fields);
        $item->refresh();
    }

    private function positiveNumber(mixed $value): ?float
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }

        $number = round((float) $value, 2);

        return $number > 0 ? $number : null;
    }

    /** One main line, or one line per sub product, for each order product on a trip. */
    private static function tripLineKey(mixed $orderItemId, mixed $role, mixed $productId): string
    {
        return (int) $orderItemId.'|'.(strtolower((string) $role) === 'sub' ? 'sub|'.(int) $productId : 'main');
    }

    private static function blankToNull(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));

        return $value === '' ? null : $value;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveListingUnitPrice(WeeklyReportItem $item, OrderItem $orderItem, array $data): ?float
    {
        if (($item->line_role ?: '') !== 'sub') {
            return null;
        }

        $item->loadMissing('product:id,price');
        $posted = array_key_exists('unit_price', $data) ? (float) $data['unit_price'] : 0.0;
        $stored = (float) ($item->unit_price ?? 0);
        $productPrice = (float) ($item->product?->price ?? 0);
        $price = $posted > 0
            ? $posted
            : ($stored > 0 ? $stored : ($productPrice > 0 ? $productPrice : (float) $orderItem->unit_price));

        if ($price <= 0) {
            throw ValidationException::withMessages([
                'unit_price' => 'Enter a price for the sub product.',
            ]);
        }

        return round($price, 2);
    }

    private function syncSharedTripFields(WeeklyReportItem $item): void
    {
        $trip = DispatchTrip::query()->find($item->dispatch_trip_id);
        if (! $trip) {
            return;
        }

        $shared = [
            'transport_id' => $item->transport_id,
            'truck_number' => $item->truck_number,
            'driver_contact' => $item->driver_contact,
            'note' => $item->note,
        ];

        $trip->update($shared);

        WeeklyReportItem::query()
            ->where('dispatch_trip_id', $trip->id)
            ->where('id', '!=', $item->id)
            ->update($shared);

        DispatchManagement::query()
            ->where('dispatch_trip_id', $trip->id)
            ->update([
                'less_freight_per_qty' => null,
                'accrued_late_fee' => 0,
                'late_fee_dispatch_id' => null,
                'transport_id' => $item->transport_id,
                'truck_number' => $item->truck_number,
                'driver_contact' => $item->driver_contact,
            ]);
    }

    private function syncTripFromDispatch(DispatchManagement $dispatch): void
    {
        $shared = [
            'transport_id' => $dispatch->transport_id,
            'truck_number' => $dispatch->truck_number,
            'driver_contact' => $dispatch->driver_contact,
        ];

        DispatchTrip::query()->whereKey($dispatch->dispatch_trip_id)->update($shared);
        DispatchManagement::query()
            ->where('dispatch_trip_id', $dispatch->dispatch_trip_id)
            ->update([
                'less_freight_per_qty' => null,
                'accrued_late_fee' => 0,
                'late_fee_dispatch_id' => null,
                'partial_paid_amount' => null,
            ]);

        DispatchManagement::query()
            ->where('dispatch_trip_id', $dispatch->dispatch_trip_id)
            ->where('id', '!=', $dispatch->id)
            ->update($shared);

        WeeklyReportItem::query()
            ->where('dispatch_trip_id', $dispatch->dispatch_trip_id)
            ->update($shared + [
                'less_freight_per_qty' => null,
                'accrued_late_fee' => 0,
                'late_fee_dispatch_id' => null,
            ]);
    }

    /**
     * @param  array{freight: ?string, late_fee: float, lines: Collection<int, array{item: OrderItem, quantity: int}>}  $prepared
     */
    private function assertTripPartial(array $prepared, mixed $partial, int $status): void
    {
        if ($status !== DispatchManagement::STATUS_PARTIAL) {
            return;
        }

        if ($partial === null || $partial === '') {
            throw ValidationException::withMessages([
                'partial_paid_amount' => 'Please enter the paid amount.',
            ]);
        }

        $gross = 0.0;
        $quantity = 0;
        foreach ($prepared['lines'] as $line) {
            $quantity += (int) $line['quantity'];
            $gross += ! empty($line['dispatch_kg'])
                ? round((float) $line['dispatch_kg'] * (float) $line['unit_price'], 2)
                : \App\Support\LessFreight::gross((int) $line['quantity'], (float) $line['unit_price']);
        }
        $total = round(max(0, $gross - \App\Support\LessFreight::deduction($quantity, $prepared['freight'])) + $prepared['late_fee'], 2);
        if ((float) $partial > $total) {
            throw ValidationException::withMessages([
                'partial_paid_amount' => 'Paid amount cannot exceed total receivable of '
                    .PaymentReceivableService::formatMoney($total).'.',
            ]);
        }
    }

    /**
     * A confirmed trip can take a late fee for itself after payment is late.
     * A fee already charged for an earlier dispatch stays on that earlier choice.
     *
     * @return array{allowed: bool, amount: float}
     */
    public function ownTripLateFeeState(DispatchTrip $trip): array
    {
        $trip->loadMissing('dispatches');
        $summary = $this->receivableService->summarizeTrip($trip);
        $ownIds = $trip->dispatches->pluck('id')->map(fn ($id) => (int) $id);
        $linked = $trip->late_fee_dispatch_id ? (int) $trip->late_fee_dispatch_id : null;
        $allowed = $trip->dispatches->isNotEmpty()
            && (int) $trip->status !== DispatchManagement::STATUS_PAID
            && (int) $summary['overdue_days'] > 0
            && ($linked === null || $ownIds->contains($linked));

        return [
            'allowed' => $allowed,
            'amount' => round((float) ($trip->accrued_late_fee ?? 0), 2),
        ];
    }

    public function saveOwnTripLateFee(DispatchTrip $trip, mixed $amount): void
    {
        $state = $this->ownTripLateFeeState($trip);
        if (! $state['allowed']) {
            throw ValidationException::withMessages([
                'accrued_late_fee' => 'A late fee for this same trip can be added only after payment is late, and only while the trip is unpaid or partial.',
            ]);
        }

        $fee = $this->receivableService->resolveManualLateFee($amount, (float) ($trip->accrued_late_fee ?? 0));
        $summary = $this->receivableService->summarizeTrip($trip);
        $newTotal = round(max(0, (float) $summary['base_amount']) + $fee, 2);
        if ((int) $trip->status === DispatchManagement::STATUS_PARTIAL
            && (float) ($trip->partial_paid_amount ?? 0) > $newTotal) {
            throw ValidationException::withMessages([
                'accrued_late_fee' => 'Late fee cannot make the trip total lower than the amount already paid.',
            ]);
        }

        $leadId = (int) $trip->dispatches->min('id');
        $trip->update([
            'accrued_late_fee' => $fee,
            'late_fee_dispatch_id' => $fee > 0 ? $leadId : null,
            'late_fee_source' => $fee > 0 ? PaymentReceivableService::LATE_FEE_SOURCE_MANUAL : null,
        ]);
    }

    /**
     * Older dispatches and retail rows keep their own late fee.
     * A soda trip line is excluded because the trip owns the fee.
     *
     * @return array{allowed: bool, amount: float}
     */
    public function ownDispatchLateFeeState(DispatchManagement $dispatch): array
    {
        $dispatch->loadMissing('order:id,order_type,payment_type');
        $retail = (bool) $dispatch->order?->isRetail();
        if ($dispatch->dispatch_trip_id && ! $retail) {
            return ['allowed' => false, 'amount' => 0.0];
        }
        if ($retail && ($dispatch->order->payment_type ?? 'cash') !== PaymentReceivableService::PAYMENT_TYPE_CREDIT) {
            return ['allowed' => false, 'amount' => round((float) ($dispatch->accrued_late_fee ?? 0), 2)];
        }

        $linked = $dispatch->late_fee_dispatch_id ? (int) $dispatch->late_fee_dispatch_id : null;
        $allowed = (int) $dispatch->status !== DispatchManagement::STATUS_PAID
            && $this->receivableService->overdueDays($dispatch) > 0
            && ($linked === null || $linked === (int) $dispatch->id);

        return [
            'allowed' => $allowed,
            'amount' => round((float) ($dispatch->accrued_late_fee ?? 0), 2),
        ];
    }

    public function saveOwnDispatchLateFee(DispatchManagement $dispatch, mixed $amount): void
    {
        $state = $this->ownDispatchLateFeeState($dispatch);
        if (! $state['allowed']) {
            throw ValidationException::withMessages([
                'accrued_late_fee' => 'A late fee for this same dispatch can be added only after payment is late, and only while it is unpaid or partial.',
            ]);
        }

        $fee = $this->receivableService->resolveManualLateFee($amount, (float) ($dispatch->accrued_late_fee ?? 0));
        $dispatch->accrued_late_fee = $fee;
        $total = $this->receivableService->totalReceivable($dispatch);
        if ((int) $dispatch->status === DispatchManagement::STATUS_PARTIAL
            && (float) ($dispatch->partial_paid_amount ?? 0) > $total) {
            throw ValidationException::withMessages([
                'accrued_late_fee' => 'Late fee cannot make the total lower than the amount already paid.',
            ]);
        }

        $dispatch->update([
            'accrued_late_fee' => $fee,
            'late_fee_dispatch_id' => $fee > 0 ? (int) $dispatch->id : null,
            'late_fee_source' => $fee > 0 ? PaymentReceivableService::LATE_FEE_SOURCE_MANUAL : null,
        ]);
    }
}
