@php
    $groups = [
        ['Order ID', 'Order Type', 'Broker', 'Brand', 'Dealer', 'City', 'Order Date', 'Payment Status', 'Payment Type'],
        ['Order Amount', 'Less Freight', 'Net Amount', 'Due Charges', 'Note'],
        ['Trip', 'Reference', 'Product', 'Unit Price', 'Ordered Bags', 'Dispatched Bags', 'Pending Bags', 'Line Total'],
        ['Dispatch Date', 'Dispatch Bags', 'Dispatch Amount', 'Dispatch Less Freight', 'Final Amount', 'Late Fee', 'Balance Due', 'Dispatch Payment'],
        ['Transporter', 'Truck Number', 'Driver Contact'],
    ];
    $index = array_flip($headings);
    $referenceIndex = $index['Reference'] ?? null;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #1a1a1a; }
        h1 { font-size: 16px; margin: 0 0 4px; }
        h2 { font-size: 12px; margin: 14px 0 6px; color: #1e3a5f; }
        .muted { color: #64748b; font-size: 9px; margin-bottom: 10px; }
        table.block { width: 100%; border-collapse: collapse; margin: 0 0 8px; page-break-inside: avoid; }
        table.block th { background: #e8f1fb; color: #1e3a5f; font-weight: bold; text-align: left; padding: 3px 4px; border: 1px solid #d6e4f5; font-size: 7px; }
        table.block td { padding: 3px 4px; border: 1px solid #e2e8f0; font-size: 8px; vertical-align: top; }
        table.summary { width: 280px; border-collapse: collapse; }
        table.summary td { padding: 3px 6px; border: 1px solid #d6e4f5; font-size: 9px; }
        table.summary td:first-child { width: 200px; }
        table.summary td:last-child { font-weight: bold; }
        .ref { color: #DC2626; font-weight: bold; font-size: 10px; border: 1px solid #DC2626; padding: 0 3px; white-space: nowrap; }
        .label { font-weight: bold; color: #1e3a5f; margin: 6px 0 2px; }
    </style>
</head>
<body>
    <h1>{{ $title }}</h1>
    <div class="muted">Mayank Cattle Food — Exported {{ now()->format('d M Y') }} ({{ $orderCount }} orders)</div>

    @forelse ($lines as $line)
        <table class="block">
            @foreach ($groups as $group)
                <tr>
                    @foreach ($group as $heading)
                        <th>{{ $heading }}</th>
                    @endforeach
                </tr>
                <tr>
                    @foreach ($group as $heading)
                        @php $cell = $line[$index[$heading]] ?? '—'; @endphp
                        <td>
                            @if ($referenceIndex !== null && $heading === 'Reference' && $cell !== '—')
                                <span class="ref">{{ $cell }}</span>
                            @else
                                {{ $cell }}
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </table>
    @empty
        <p>No orders</p>
    @endforelse

    <h2>Summary</h2>
    <table class="summary">
        @foreach ($summary as $row)
            <tr>
                <td>{{ $row[0] }}</td>
                <td>{{ $row[1] }}</td>
            </tr>
        @endforeach
    </table>

    <h2>Dispatch quantities</h2>
    <div class="label">Retail</div>
    @forelse ($retail as $figure)
        <div>{{ $figure }}</div>
    @empty
        <div>No retail orders.</div>
    @endforelse
    <div class="label">Soda</div>
    @if ($soda === [])
        <div>No soda orders.</div>
    @else
        <table class="summary">
            @foreach ($soda as $product)
                <tr>
                    <td>{{ $product['name'] }}</td>
                    <td>{{ $product['qty'] }}</td>
                </tr>
            @endforeach
        </table>
    @endif
</body>
</html>
