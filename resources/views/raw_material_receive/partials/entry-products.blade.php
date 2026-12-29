{{-- Products of one received entry, opened below its row in the Received list. --}}
<div class="table-responsive p-2">
    <table class="table table-sm table-bordered mb-0">
        <thead class="thead-light">
            <tr>
                <th>Order ID</th>
                <th>Order Date</th>
                <th>Material</th>
                <th>Qty (tons)</th>
                <th>Price / Amount</th>
                <th>Freight</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($lines as $line)
                @php
                    $linePrice = (float) ($line->orderItem?->price ?? 0);
                @endphp
                <tr>
                    <td>{{ $line->order?->order_unique_id ?? '—' }}</td>
                    <td>{{ $line->order?->order_date?->format('d M Y') ?? '—' }}</td>
                    <td>{{ $line->rawMaterial?->name ?? '—' }}</td>
                    <td>{{ rmQtyFormat($line->qty) }}</td>
                    <td>
                        ₹ {{ number_format($linePrice, 3) }}/kg<br>
                        <small class="text-muted">Total: ₹ {{ number_format(\App\Services\RawMaterialCacheService::qtyMaterialAmount((float) $line->qty, $linePrice), 2) }}</small>
                    </td>
                    <td>@include('raw_material.partials.receive-freight-display', ['receive' => $line])</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
