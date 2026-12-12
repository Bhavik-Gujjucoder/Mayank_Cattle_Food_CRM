@php
    use App\Models\CreditNote;
    use App\Models\OrderCreditAllocation;
    use App\Models\TripCreditUse;
    use App\Models\WeeklyReportItem;
    use App\Support\LessFreight;
    use App\Support\ProductUnit;

    $isRange = ($filters['mode'] ?? 'single') === 'range';
    $allItems = collect($days)->flatMap(fn ($day) => $day['report']?->items ?? collect());
    $tripIds = $allItems->pluck('dispatch_trip_id')->filter()->unique()->values();
    $orderIds = $allItems->pluck('order_id')->filter()->unique()->values();
    $dispatchIds = $allItems->pluck('dispatch_id')->filter()->unique()->values();

    $allocations = $orderIds->isEmpty()
        ? collect()
        : OrderCreditAllocation::query()
            ->with('order:id,unique_order_id,grand_total,order_type')
            ->whereIn('order_id', $orderIds)
            ->where('amount', '>', 0)
            ->get()
            ->keyBy('order_id');

    $notes = collect();
    if ($tripIds->isNotEmpty() || $dispatchIds->isNotEmpty()) {
        $notes = CreditNote::query()->forDisplay()->where(function ($query) use ($tripIds, $dispatchIds) {
            if ($tripIds->isNotEmpty()) {
                $query->whereIn('dispatch_trip_id', $tripIds);
            }
            if ($dispatchIds->isNotEmpty()) {
                $method = $tripIds->isNotEmpty() ? 'orWhereIn' : 'whereIn';
                $query->{$method}('dispatch_id', $dispatchIds);
            }
        })->get();
    }
    $notesByTrip = $notes->whereNotNull('dispatch_trip_id')->groupBy('dispatch_trip_id');
    $notesByDispatch = $notes->whereNull('dispatch_trip_id')->groupBy('dispatch_id');
    $creditUsesByTrip = $tripIds->isEmpty()
        ? collect()
        : TripCreditUse::query()->whereIn('dispatch_trip_id', $tripIds)->get()->groupBy('dispatch_trip_id');

    $bucketsFor = function ($items) {
        $groups = [];
        $order = [];
        foreach ($items as $item) {
            $key = ($item->dispatch_trip_id && ! $item->order?->isRetail())
                ? 'trip-'.$item->dispatch_trip_id
                : 'item-'.$item->id;
            if (! isset($groups[$key])) {
                $groups[$key] = collect();
                $order[] = $key;
            }
            $groups[$key]->push($item);
        }

        return collect($order)->map(fn ($key) => [
            'trip' => str_starts_with($key, 'trip-'),
            'rows' => $groups[$key],
        ]);
    };
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $page_title ?? 'Daily Dispatch' }}</title>
    <link rel="stylesheet" href="{{ asset('assets/css/bootstrap.min.css') }}">
    <style>
        @page { size: A4 landscape; margin: 8mm; }
        body { font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif; font-size: 11px; color: #262A2A; background: #fff; padding: 1rem; }
        .wr-print-header { margin-bottom: 0.8rem; padding-bottom: 0.5rem; border-bottom: 2px solid #3e6eaf; }
        .wr-print-title { font-size: 1.25rem; font-weight: 700; margin: 0 0 0.2rem; }
        .wr-print-meta { font-size: 0.8rem; color: #64748b; margin: 0; }
        .wr-print-toolbar { margin-bottom: 0.75rem; }
        .wr-print-day { margin-bottom: 1.25rem; }
        .wr-print-day-title { font-size: 0.95rem; font-weight: 700; color: #3e6eaf; background: #f0f4fa; border: 1px solid #E8E8E8; padding: 0.45rem 0.7rem; margin: 0 0 0.45rem; }
        .wr-print-section { font-size: 11px; font-weight: 700; padding: 0.35rem 0.6rem; margin: 0.45rem 0 0; }
        .wr-print-section--soda { background: #dbeafe; color: #1e3a5f; }
        .wr-print-section--retail { background: #ffedd5; color: #9a3412; }
        .wr-print-table { width: 100%; border-collapse: collapse; margin-bottom: 0.35rem; }
        .wr-print-table th { font-size: 9px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.03em; color: #3e6eaf; background: #f0f4fa; border: 1px solid #E8E8E8; padding: 4px 5px; }
        .wr-print-table td { border: 1px solid #E8E8E8; padding: 4px 5px; vertical-align: top; }
        .wr-print-trip td { background: #e8f1fb; font-weight: 600; color: #1e3a5f; }
        .wr-print-line td { background: #f8fafc; color: #475569; }
        .wr-print-retail td { background: #fff7ed; color: #9a3412; }
        .wr-print-confirmed td { background: #ecfdf5; color: #166534; }
        .wr-print-order-id { color: #3e6eaf; font-weight: 600; }
        .wr-print-muted { display: block; font-size: 10px; font-weight: 500; color: #64748b; }
        .wr-print-bill { display: inline-block; margin-top: 2px; padding: 0 4px; background: #fff4e0; color: #8a5a00; border: 1px solid #f0c36a; border-radius: 3px; font-size: 10px; font-weight: 600; }
        .wr-print-badge { display: inline-block; font-size: 10px; font-weight: 600; border-radius: 999px; padding: 0.1rem 0.4rem; }
        .wr-print-badge--pending { background: #FFEECD; color: #B45309; }
        .wr-print-badge--confirmed { background: #D1FAE5; color: #047857; }
        .wr-print-badge--mixed { background: #dbeafe; color: #1d4ed8; }
        .wr-print-extra { margin: 0 0 0.55rem; border: 1px solid #e7ddd4; border-left-width: 3px; }
        .wr-print-extra--credit { border-left-color: #1d4ed8; }
        .wr-print-extra--return { border-left-color: #c2410c; }
        .wr-print-extra-title { font-size: 10px; font-weight: 700; padding: 4px 6px; }
        .wr-print-extra--credit .wr-print-extra-title { background: #e8f1fb; color: #1e3a5f; }
        .wr-print-extra--return .wr-print-extra-title { background: #fff7ed; color: #9a3412; }
        .wr-print-extra table { width: 100%; border-collapse: collapse; }
        .wr-print-extra th, .wr-print-extra td { border-top: 1px solid #efe7df; padding: 3px 6px; font-size: 10px; text-align: left; }
        .wr-print-summary { border: 1px solid #E8E8E8; border-radius: 6px; padding: 0.6rem; background: #f8fafc; margin-top: 0.4rem; }
        .wr-print-summary-title { font-size: 11px; font-weight: 700; text-transform: uppercase; color: #3e6eaf; margin-bottom: 0.4rem; }
        .wr-print-summary-grid { display: grid; grid-template-columns: repeat(5, 1fr); gap: 0.4rem; }
        .wr-print-summary-item label { display: block; font-size: 10px; color: #64748b; }
        .wr-print-summary-item span { font-weight: 600; }
        .wr-print-empty { padding: 0.6rem; border: 1px dashed #cbd5e1; color: #64748b; font-style: italic; background: #f8fafc; }
        .wr-print-footnote { margin-top: 1rem; padding-top: 0.5rem; border-top: 1px solid #E8E8E8; font-size: 10px; color: #64748b; }
        .trip-reference-text { color: #DC2626; font-size: 14px; font-weight: 700; display: inline-block; padding: 0 4px; border: 1px solid #DC2626; border-radius: 3px; background: #fff; }
        @media print {
            body { padding: 0; }
            .wr-print-toolbar, .no-print { display: none !important; }
            .wr-print-day { page-break-inside: auto; }
            .wr-print-trip { page-break-after: avoid; }
        }
    </style>
</head>
<body>
    <div class="wr-print-toolbar no-print d-flex gap-2">
        <button type="button" class="btn btn-outline-secondary btn-sm" onclick="window.print();">Print</button>
        <button type="button" class="btn btn-light btn-sm" onclick="window.close();">Close</button>
    </div>

    <div class="wr-print-header">
        <h1 class="wr-print-title">Daily Dispatch — Dispatch Prediction</h1>
        <p class="wr-print-meta">
            @if ($isRange)
                {{ count($days) }} day(s):
                {{ \Illuminate\Support\Carbon::parse($filters['date_from'])->format('d M Y') }}
                – {{ \Illuminate\Support\Carbon::parse($filters['date_to'])->format('d M Y') }}
            @else
                {{ \Illuminate\Support\Carbon::parse($filters['date'] ?? now())->format('d M Y') }}
                ({{ strtoupper(\Illuminate\Support\Carbon::parse($filters['date'] ?? now())->format('l')) }})
            @endif
            @if (($filters['order_type'] ?? null) === 'retail')
                · Retail
            @elseif (($filters['order_type'] ?? null) === 'soda')
                · Soda
            @endif
            · Printed {{ now()->format('d M Y, h:i A') }}
        </p>
    </div>

    @forelse ($days as $day)
        @php
            $report = $day['report'] ?? null;
            $dayDate = $day['date'];
            $plannedItems = $report ? $report->itemsForOrderType($filters['order_type'] ?? null) : collect();
            $soda = collect();
            $retail = collect();
            if ($report) {
                foreach ($bucketsFor($plannedItems) as $bucket) {
                    $first = $bucket['rows']->first();
                    if ($first?->order?->isRetail()) {
                        $retail->push($bucket);
                    } else {
                        $soda->push($bucket);
                    }
                }
            }
        @endphp
        <div class="wr-print-day">
            <h2 class="wr-print-day-title">{{ $dayDate->format('d M Y') }} — {{ strtoupper($dayDate->format('l')) }}</h2>

            @if (! $report)
                <div class="wr-print-empty">No report exists for this date.</div>
            @elseif ($plannedItems->isEmpty())
                <div class="wr-print-empty">No planned orders for this date.</div>
            @else
                @if ($soda->isNotEmpty())
                    <div class="wr-print-section wr-print-section--soda">Soda — each blue row is one truck. The rows under it are that truck's orders.</div>
                    <table class="wr-print-table">
                        <thead>
                            <tr>
                                <th>Trip / Order</th>
                                <th>Type</th>
                                <th>Product</th>
                                <th>Dealer / Party</th>
                                <th>Bill To</th>
                                <th>City</th>
                                <th>Qty</th>
                                <th>Amount</th>
                                <th>Less freight</th>
                                <th>Late fee</th>
                                <th>Final</th>
                                <th>Transport</th>
                                <th>Truck</th>
                                <th>Contact</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($soda as $bucket)
                                @php
                                    $rows = $bucket['rows'];
                                    $lead = $rows->first();
                                    $trip = $bucket['trip'] ? $lead->trip : null;
                                @endphp
                                @if ($trip)
                                    @php
                                        $qty = (int) $rows->sum(fn (WeeklyReportItem $row) => (int) $row->quantity);
                                        $goods = round((float) $rows->sum(fn (WeeklyReportItem $row) => LessFreight::gross((int) $row->quantity, (float) ($row->orderItem?->unit_price ?? 0))), 2);
                                        $freight = LessFreight::deduction($qty, $trip->less_freight_per_qty);
                                        $late = round((float) ($trip->accrued_late_fee ?? 0), 2);
                                        $creditOff = round((float) $creditUsesByTrip->get($trip->id, collect())->sum('amount') + (float) $notesByTrip->get($trip->id, collect())->sum('cut_amount'), 2);
                                        $final = round(max(0, $goods - $freight - $creditOff) + $late, 2);
                                        $units = $rows->map(fn (WeeklyReportItem $row) => $row->product?->unit)->filter()->unique()->values();
                                        $confirmed = $rows->every(fn (WeeklyReportItem $row) => $row->isConfirmed());
                                        $pending = $rows->every(fn (WeeklyReportItem $row) => ! $row->isConfirmed());
                                        $status = $confirmed ? 'Confirmed' : ($pending ? 'Pending' : 'Mixed');
                                        $tripOrders = $rows->pluck('order')->filter()->unique('id');
                                        $tripAllocations = $allocations->only($tripOrders->pluck('id')->all())->filter(fn ($allocation) => $allocation->order && ! $allocation->order->isRetail());
                                        $tripNotes = $notesByTrip->get($trip->id, collect());
                                    @endphp
                                    <tr class="wr-print-trip">
                                        <td>{!! $trip->displayLabelHtml() !!}<span class="wr-print-muted">{{ $rows->count() }} order{{ $rows->count() === 1 ? '' : 's' }}</span></td>
                                        <td>Soda trip</td>
                                        <td>—</td>
                                        <td>{{ $lead->order?->partyLabel() ?? '—' }}</td>
                                        <td>@if ($trip->billToText() !== '')<span class="wr-print-bill">{{ $trip->billToText() }}</span>@else — @endif</td>
                                        <td>{{ $lead->order?->dealer?->city?->city_name ?? '—' }}</td>
                                        <td>{{ $units->count() === 1 ? ProductUnit::formatWithUnit($qty, $units->first()) : $qty }}</td>
                                        <td>{{ number_format($goods, 2) }}</td>
                                        <td>{{ $freight > 0 ? number_format($freight, 2) : '—' }}@if ($trip->less_freight_per_qty !== null)<span class="wr-print-muted">{{ number_format((float) $trip->less_freight_per_qty, 2) }} / qty</span>@endif</td>
                                        <td>{{ $late > 0 ? number_format($late, 2) : '—' }}</td>
                                        <td>{{ number_format($final, 2) }}@if ($creditOff > 0)<span class="wr-print-muted">after credit {{ number_format($creditOff, 2) }}</span>@endif</td>
                                        <td>{{ $trip->transporter?->name ?: ($lead->transporter?->name ?? '—') }}</td>
                                        <td>{{ $trip->truck_number ?: ($lead->truck_number ?: '—') }}</td>
                                        <td>{{ $trip->driver_contact ?: ($lead->driver_contact ?: '—') }}</td>
                                        <td><span class="wr-print-badge wr-print-badge--{{ strtolower($status) }}">{{ $status }}</span></td>
                                    </tr>
                                    @foreach ($rows as $item)
                                        @php
                                            $lineQty = (int) $item->quantity;
                                            $linePrice = (float) ($item->orderItem?->unit_price ?? 0);
                                        @endphp
                                        <tr class="wr-print-line">
                                            <td class="wr-print-order-id">{{ $item->order?->unique_order_id ?? '—' }}</td>
                                            <td>On this trip</td>
                                            <td>{{ $item->product?->name ?? '—' }}@if ($item->note)<span class="wr-print-muted">{{ $item->note }}</span>@endif</td>
                                            <td></td><td></td><td></td>
                                            <td>{{ ProductUnit::formatWithUnit($lineQty, $item->product?->unit) }}</td>
                                            <td>{{ number_format(LessFreight::gross($lineQty, $linePrice), 2) }}</td>
                                            <td>—</td><td>—</td><td>—</td><td></td><td></td><td></td>
                                            <td><span class="wr-print-badge {{ $item->isConfirmed() ? 'wr-print-badge--confirmed' : 'wr-print-badge--pending' }}">{{ $item->isConfirmed() ? 'Confirmed' : 'Pending' }}</span></td>
                                        </tr>
                                    @endforeach
                                    @if ($trip->note)
                                        <tr class="wr-print-line"><td colspan="15">Note: {{ $trip->note }}</td></tr>
                                    @endif
                                    @include('weekly_report.partials.print-credit', ['allocations' => $tripAllocations, 'notes' => $tripNotes])
                                @else
                                    @php
                                        $item = $lead;
                                        $retailRow = false;
                                        $qty = (int) $item->quantity;
                                        $price = (float) ($item->orderItem?->unit_price ?? 0);
                                        $less = LessFreight::deduction($qty, $item->less_freight_per_qty);
                                        $base = LessFreight::finalAmount($qty, $price, $item->less_freight_per_qty);
                                        $feeRow = $item->isConfirmed() && $item->dispatch ? $item->dispatch : $item;
                                        $late = round((float) ($feeRow->accrued_late_fee ?? 0), 2);
                                        $soloNotes = $notesByDispatch->get($item->dispatch_id, collect());
                                        $cut = round((float) $soloNotes->sum('cut_amount'), 2);
                                        $final = round(max(0, $base + $late - $cut), 2);
                                        $soloAllocations = $allocations->only([$item->order_id])->filter();
                                    @endphp
                                    <tr class="{{ $item->isConfirmed() ? 'wr-print-confirmed' : '' }}">
                                        <td class="wr-print-order-id">{{ $item->order?->unique_order_id ?? '—' }}</td>
                                        <td>Soda order</td>
                                        <td>{{ $item->product?->name ?? '—' }}@if ($item->note)<span class="wr-print-muted">{{ $item->note }}</span>@endif</td>
                                        <td>{{ $item->order?->partyLabel() ?? '—' }}</td>
                                        <td>—</td>
                                        <td>{{ $item->order?->dealer?->city?->city_name ?? '—' }}</td>
                                        <td>{{ ProductUnit::formatWithUnit($qty, $item->product?->unit) }}</td>
                                        <td>{{ number_format(LessFreight::gross($qty, $price), 2) }}</td>
                                        <td>{{ $less > 0 ? number_format($less, 2) : '—' }}</td>
                                        <td>{{ $late > 0 ? number_format($late, 2) : '—' }}</td>
                                        <td>{{ number_format($final, 2) }}@if ($cut > 0)<span class="wr-print-muted">after return {{ number_format($cut, 2) }}</span>@endif</td>
                                        <td>{{ $item->transporter?->name ?? '—' }}</td>
                                        <td>{{ $item->truck_number ?: '—' }}</td>
                                        <td>{{ $item->driver_contact ?: '—' }}</td>
                                        <td><span class="wr-print-badge {{ $item->isConfirmed() ? 'wr-print-badge--confirmed' : 'wr-print-badge--pending' }}">{{ $item->isConfirmed() ? 'Confirmed' : 'Pending' }}</span></td>
                                    </tr>
                                    @include('weekly_report.partials.print-credit', ['allocations' => $soloAllocations, 'notes' => $soloNotes])
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                @endif

                @if ($retail->isNotEmpty())
                    <div class="wr-print-section wr-print-section--retail">Retail — each row is its own order. Retail has no trip, freight, transporter, or Bill To.</div>
                    <table class="wr-print-table">
                        <thead>
                            <tr>
                                <th>Order</th>
                                <th>Type</th>
                                <th>Product</th>
                                <th>Party</th>
                                <th>Qty</th>
                                <th>Amount</th>
                                <th>Note</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($retail as $bucket)
                                @php $item = $bucket['rows']->first(); @endphp
                                <tr class="wr-print-retail {{ $item->isConfirmed() ? 'wr-print-confirmed' : '' }}">
                                    <td class="wr-print-order-id">{{ $item->order?->unique_order_id ?? '—' }}</td>
                                    <td>Retail</td>
                                    <td>{{ $item->product?->name ?? '—' }}</td>
                                    <td>{{ $item->order?->partyLabel() ?? '—' }}</td>
                                    <td>{{ ProductUnit::formatWithUnit((int) $item->quantity, $item->product?->unit) }}</td>
                                    <td>{{ number_format(LessFreight::gross((int) $item->quantity, (float) ($item->orderItem?->unit_price ?? 0)), 2) }}</td>
                                    <td>{{ $item->note ?: '—' }}</td>
                                    <td><span class="wr-print-badge {{ $item->isConfirmed() ? 'wr-print-badge--confirmed' : 'wr-print-badge--pending' }}">{{ $item->isConfirmed() ? 'Confirmed' : 'Pending' }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif

                <div class="wr-print-summary">
                    <div class="wr-print-summary-title">Production summary</div>
                    <div class="wr-print-summary-grid">
                        <div class="wr-print-summary-item"><label>Total quantity (bags)</label><span>{{ number_format($report->totalQuantityInBags(), 2) }}</span></div>
                        <div class="wr-print-summary-item"><label>Already produced / ready stock</label><span>{{ number_format((float) $report->already_produced, 2) }}</span></div>
                        <div class="wr-print-summary-item"><label>Difference</label><span>{{ number_format($report->differenceInBags(), 2) }}</span></div>
                        <div class="wr-print-summary-item"><label>Bags per hour</label><span>{{ number_format($report->bagsPerHour(), 2) }}</span></div>
                        <div class="wr-print-summary-item"><label>Production hours</label><span>{{ number_format($report->productionHours(), 2) }}</span></div>
                    </div>
                </div>
            @endif
        </div>
    @empty
        <div class="wr-print-empty">No dates to display for the selected filter.</div>
    @endforelse

    <div class="wr-print-footnote">
        A trip row is the truck. Freight, late fee, credit, and the final amount are on that row. Order lines show the goods only.
        Bill To is the name on the truck's bill. The payment stays with the trip. Retail has no trip or Bill To.
    </div>

    @if ($autoPrint ?? false)
        <script>window.onload = function () { window.print(); };</script>
    @endif
</body>
</html>
