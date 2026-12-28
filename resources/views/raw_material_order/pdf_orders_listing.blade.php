<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #1a1a1a; }
        h1 { font-size: 14px; margin: 0; padding: 5px; text-align: center; color: #1e3a5f; background: #e8f1fb; border: 1px solid #d6e4f5; border-bottom: 0; }
        h2 { font-size: 12px; margin: 14px 0 6px; color: #1e3a5f; }
        table.list { width: 100%; border-collapse: collapse; }
        table.list th { background: #e8f1fb; color: #1e3a5f; font-weight: bold; text-align: left; padding: 4px; border: 1px solid #d6e4f5; font-size: 8px; }
        table.list .num { text-align: right; }
        table.list td { padding: 4px; border: 1px solid #e2e8f0; font-size: 8px; vertical-align: top; }
        table.summary { width: 280px; border-collapse: collapse; }
        table.summary td { padding: 3px 6px; border: 1px solid #d6e4f5; font-size: 9px; }
        table.summary td:first-child { width: 200px; }
        table.summary td:last-child { font-weight: bold; }
    </style>
</head>
<body>
    <h1>{{ $title }}</h1>

    <table class="list">
        <thead>
            <tr>
                @foreach ($headings as $heading)
                    <th @class(['num' => $loop->index >= 5])>{{ $heading }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($lines as $line)
                <tr>
                    @foreach ($line as $cell)
                        <td @class(['num' => $loop->index >= 5])>{{ $cell }}</td>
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
</body>
</html>
