@php
    use App\Models\WeeklyReportItem;
    use App\Support\LessFreight;
    use App\Support\ProductUnit;

    $isRange = ($filters['mode'] ?? 'single') === 'range';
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
        body { font-family: Arial, Helvetica, sans-serif; color: #262A2A; font-size: 11px; margin: 0; padding: 12px; }
        .wr-print-header { margin-bottom: 0.8rem; padding-bottom: 0.5rem; border-bottom: 2px solid #3e6eaf; }
        .wr-print-title { font-size: 1.25rem; font-weight: 700; margin: 0 0 0.2rem; }
        .wr-print-meta { font-size: 0.8rem; color: #64748b; margin: 0; }
        .wr-print-toolbar { margin-bottom: 0.75rem; }
        .wr-print-day { margin-bottom: 1.25rem; }
        .wr-print-day-title { font-size: 0.95rem; font-weight: 700; color: #3e6eaf; background: #f0f4fa; border: 1px solid #E8E8E8; padding: 0.45rem 0.7rem; margin: 0 0 0.45rem; }
        .wr-print-table { width: 100%; border-collapse: collapse; margin-bottom: 0.35rem; }
        .wr-print-table th { font-size: 9px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.03em; color: #3e6eaf; background: #f0f4fa; border: 1px solid #E8E8E8; padding: 4px 5px; }
        .wr-print-table td { border: 1px solid #E8E8E8; padding: 4px 5px; vertical-align: top; }
        .wr-print-retail td { background: #fff7ed; }
        .wr-print-badge { display: inline-block; font-size: 10px; font-weight: 600; border-radius: 999px; padding: 0.1rem 0.4rem; }
        .wr-print-badge--pending { background: #FFEECD; color: #B45309; }
        .wr-print-badge--confirmed { background: #D1FAE5; color: #047857; }
        .wr-print-empty { padding: 0.6rem; border: 1px dashed #cbd5e1; color: #64748b; font-style: italic; background: #f8fafc; }
        .wr-print-section { font-size: 0.85rem; font-weight: 700; color: #1E3A5F; margin: 0.7rem 0 0.3rem; }
        .wr-print-summary { width: auto; min-width: 280px; }
        .wr-print-summary td:first-child { min-width: 220px; }
        .wr-print-summary td:last-child, .wr-print-summary th { font-weight: 700; }
        .trip-reference-text { color: #DC2626; font-size: 14px; font-weight: 700; display: inline-block; padding: 0 4px; border: 1px solid #DC2626; border-radius: 3px; background: #fff; }
        @media print {
            body { padding: 0; }
            .wr-print-toolbar, .no-print { display: none !important; }
            .wr-print-day { page-break-inside: auto; }
        }
    </style>
</head>
<body>
    <div class="wr-print-toolbar no-print d-flex gap-2">
        <button type="button" class="btn btn-outline-secondary btn-sm" onclick="window.print();">Print</button>
        <button type="button" class="btn btn-light btn-sm" onclick="window.close();">Close</button>
    </div>

    <div class="wr-print-header">
        <h1 class="wr-print-title">Daily Dispatch</h1>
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
        @endphp
        <div class="wr-print-day">
            <h2 class="wr-print-day-title">{{ $dayDate->format('d M Y') }} — {{ strtoupper($dayDate->format('l')) }}</h2>
            @if (! $report || $plannedItems->isEmpty())
                <div class="wr-print-empty">No planned orders for this date.</div>
            @else
                <table class="wr-print-table">
                    <thead>
                        <tr>
                            <th>Trip</th>
                            <th>Reference</th>
                            <th>Order</th>
                            <th>Dealer</th>
                            <th>City</th>
                            <th>Product</th>
                            <th>Qty</th>
                            <th>Amount</th>
                            <th>Transport</th>
                            <th>Truck</th>
                            <th>Contact</th>
                            <th>Note</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($plannedItems as $item)
                            @php
                                /** @var WeeklyReportItem $item */
                                $retail = (bool) $item->order?->isRetail();
                                $trip = (! $retail && $item->dispatch_trip_id) ? $item->trip : null;
                                $qty = (int) $item->quantity;
                                $amount = LessFreight::gross($qty, (float) ($item->orderItem?->unit_price ?? 0));
                                $reference = trim((string) ($trip?->reference ?? ''));
                            @endphp
                            <tr class="{{ $retail ? 'wr-print-retail' : '' }}">
                                <td>{{ $trip?->label() ?? '—' }}</td>
                                <td>@if ($reference !== '')<span class="trip-reference-text">{{ $reference }}</span>@else — @endif</td>
                                <td>{{ $item->order?->unique_order_id ?? '—' }}</td>
                                <td>{{ $item->order?->partyLabel() ?? '—' }}</td>
                                <td>{{ $item->order?->dealer?->city?->city_name ?? '—' }}</td>
                                <td>{{ $item->product?->name ?? '—' }}</td>
                                <td>{{ ProductUnit::formatWithUnit($qty, $item->product?->unit) }}</td>
                                <td>{{ number_format($amount, 2) }}</td>
                                <td>{{ $retail ? '—' : ($trip?->transporter?->name ?: ($item->transporter?->name ?? '—')) }}</td>
                                <td>{{ $retail ? '—' : ($trip?->truck_number ?: ($item->truck_number ?: '—')) }}</td>
                                <td>{{ $retail ? '—' : ($trip?->driver_contact ?: ($item->driver_contact ?: '—')) }}</td>
                                <td>{{ ($trip?->note ?: $item->note) ?: '—' }}</td>
                                <td><span class="wr-print-badge {{ $item->isConfirmed() ? 'wr-print-badge--confirmed' : 'wr-print-badge--pending' }}">{{ $item->isConfirmed() ? 'Confirmed' : 'Pending' }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
            @if ($report)
                @php
                    $counts = $report->dispatchQuantityBreakdown();
                    $formatCount = function (float $qty, string $unit): string {
                        $text = fmod($qty, 1.0) === 0.0 ? (string) (int) $qty : number_format($qty, 2, '.', '');

                        return trim($text.' '.$unit);
                    };
                @endphp
                <h3 class="wr-print-section">Production summary</h3>
                <table class="wr-print-table wr-print-summary">
                    <tbody>
                        <tr><td>Total quantity (bags)</td><td>{{ number_format($report->totalQuantityInBags(), 2) }}</td></tr>
                        <tr><td>Already produced / ready stock</td><td>{{ number_format((float) $report->already_produced, 2) }}</td></tr>
                        <tr><td>Difference</td><td>{{ number_format($report->differenceInBags(), 2) }}</td></tr>
                        <tr><td>Bags per hour (divisor)</td><td>{{ number_format($report->bagsPerHour(), 2) }}</td></tr>
                        <tr><td>Production hours (÷ {{ number_format($report->bagsPerHour(), 0) }})</td><td>{{ number_format($report->productionHours(), 2) }}</td></tr>
                    </tbody>
                </table>
                <h3 class="wr-print-section">Dispatch quantities</h3>
                <table class="wr-print-table wr-print-summary">
                    <tbody>
                        <tr><th colspan="2">Retail</th></tr>
                        @forelse ($counts['retail'] as $retail)
                            <tr><td colspan="2">{{ $formatCount($retail['qty'], $retail['unit']) }}</td></tr>
                        @empty
                            <tr><td colspan="2">No retail orders on this date.</td></tr>
                        @endforelse
                        <tr><th colspan="2">Soda</th></tr>
                        @forelse ($counts['soda'] as $product)
                            <tr>
                                <td>{{ $product['name'] }}</td>
                                <td>{{ $formatCount($product['qty'], $product['unit']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="2">No soda orders on this date.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            @endif
        </div>
    @empty
        <div class="wr-print-empty">No dates to display for the selected filter.</div>
    @endforelse

    @if ($autoPrint ?? false)
        <script>window.onload = function () { window.print(); };</script>
    @endif
</body>
</html>
