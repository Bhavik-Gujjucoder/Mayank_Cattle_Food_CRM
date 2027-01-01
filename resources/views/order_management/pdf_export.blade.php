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
        table.list { width: 100%; border-collapse: collapse; }
        table.list th { background: #e8f1fb; color: #1e3a5f; font-weight: bold; text-align: left; padding: 3px; border: 1px solid #d6e4f5; border-bottom-color: #4f81bd; font-size: 7px; }
        table.list td { padding: 3px; border: 1px solid #e2e8f0; border-bottom-color: #4f81bd; font-size: 7px; vertical-align: top; }
        table.list .num { text-align: right; }
        table.list .date { white-space: nowrap; }
        table.summary { width: 280px; border-collapse: collapse; }
        table.summary td { padding: 3px 6px; border: 1px solid #d6e4f5; font-size: 9px; }
        table.summary td:first-child { width: 200px; }
        table.summary td:last-child { font-weight: bold; }
        .label { font-weight: bold; color: #1e3a5f; margin: 6px 0 2px; }
    </style>
</head>
<body>
    <h1>{{ $title }}</h1>
    <div class="muted">Mayank Cattle Food — Exported {{ now()->format('d M Y') }} ({{ $orderCount }} orders)</div>

    <table class="list">
        <thead>
            <tr>
                @foreach ($headings as $heading)
                    <th @class(['num' => $loop->index >= 6 && $loop->index !== 8])>{{ $heading }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($lines as $line)
                <tr>
                    @foreach ($line as $cell)
                        <td @class(['num' => $loop->index >= 6 && $loop->index !== 8, 'date' => in_array($loop->index, [4, 15], true)])>{{ $cell }}</td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ count($headings) }}">No orders</td>
                </tr>
            @endforelse
        </tbody>
    </table>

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
