<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Raw Material Received</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1a1a1a; }
        h1 { font-size: 16px; margin: 0 0 4px; }
        .muted { color: #64748b; font-size: 10px; margin-bottom: 14px; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #e2e8f0; font-weight: bold; text-align: left; padding: 7px 6px; border: 1px solid #cbd5e1; font-size: 10px; }
        td { padding: 6px; border: 1px solid #e2e8f0; font-size: 10px; }
        .text-right { text-align: right; }
        .freight-sub { color: #64748b; font-size: 9px; }
    </style>
</head>
<body>
    <h1>Raw Material Received</h1>
    <div class="muted">Mayank Cattle Food — Exported {{ now()->format('d M Y') }} ({{ $receives->count() }} records)</div>

    <table>
        <thead>
            <tr>
                <th>Sr No</th>
                <th>Supplier</th>
                <th>Order Date</th>
                <th>Material</th>
                <th class="text-right">Qty (tons)</th>
                <th>Price / Amount</th>
                <th>Freight</th>
                <th>Transport</th>
                <th>Vehicle No</th>
                <th>Bill No</th>
                <th>On Road Date</th>
                <th>Received Date</th>
                <th>Status</th>
                <th>Payment</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($receives as $index => $receive)
                <tr>
                    @php
                        $price = (float) ($receive->orderItem?->price ?? 0);
                        $total = \App\Services\RawMaterialCacheService::qtyMaterialAmount((float) $receive->qty, $price);
                    @endphp
                    <td>{{ $index + 1 }}</td>
                    <td>{{ $receive->order?->supplier?->name ?? '—' }}</td>
                    <td>{{ $receive->order?->order_date?->format('d M Y') ?? '—' }}</td>
                    <td>{{ $receive->rawMaterial?->name ?? '—' }}</td>
                    <td class="text-right">{{ rmQtyFormat($receive->qty) }}</td>
                    <td>₹ {{ number_format($price, 3) }}/kg<br><span class="freight-sub">Total: ₹ {{ number_format($total, 2) }}</span></td>
                    <td>{!! \App\Services\RawMaterialCacheService::receiveFreightPdfHtml($receive) !!}</td>
                    <td>{{ $receive->transport ?: '—' }}</td>
                    <td>{{ $receive->vehicle_number ?: '—' }}</td>
                    <td>{{ $receive->bill_no ?: '—' }}</td>
                    <td>{{ $receive->on_road_date?->format('d M Y') ?? '—' }}</td>
                    <td>{{ $receive->received_date?->format('d M Y') ?? '—' }}</td>
                    <td>{{ \App\Services\RawMaterial\RawMaterialFilterService::receiveStatusLabel((int) $receive->status) }}</td>
                    <td>{{ (int) $receive->payment_status === 1 ? 'Paid' : 'Unpaid' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
