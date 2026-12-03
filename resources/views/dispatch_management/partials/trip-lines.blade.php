@php
    use App\Support\LessFreight;
    use App\Support\ProductUnit;
@endphp
<div class="dispatch-detail-panel">
    <div class="dispatch-detail-head">
        <span>
            <i class="ti ti-packages me-1"></i>Trip orders
            <span class="dispatch-detail-tag">{{ $trip->label() }}</span>
        </span>
        <span class="text-muted">
            {{ $lines->count() }} order{{ $lines->count() === 1 ? '' : 's' }}
            · Freight, late fee, and payment stay on this trip
        </span>
    </div>
    @if ($lines->isEmpty())
        <p class="text-muted small mb-0">No orders on this trip.</p>
    @else
        <div class="table-responsive">
            <table class="table table-sm table-bordered mb-0 dispatch-detail-table">
                <thead>
                    <tr>
                        <th>Order ID</th>
                        <th>Product</th>
                        <th class="text-center">Qty</th>
                        <th class="text-end">Amount</th>
                        <th>Status</th>
                        <th class="text-center">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($lines as $line)
                        @php
                            $qty = (int) $line->no_of_bags;
                            $price = (float) ($line->orderItem?->unit_price ?? 0);
                        @endphp
                        <tr>
                            <td>
                                <a href="{{ route('dispatch.orderHistory', $line->order_id) }}" class="fw-semibold text-primary">
                                    {{ $line->order?->unique_order_id ?? '—' }}
                                </a>
                            </td>
                            <td>{{ $line->orderItem?->product?->name ?? '—' }}</td>
                            <td class="text-center">{{ ProductUnit::formatWithUnit($qty, $line->orderItem?->product?->unit) }}</td>
                            <td class="text-end">₹ {{ number_format(LessFreight::gross($qty, $price), 2) }}</td>
                            <td>{!! $line->statusBadge() !!}</td>
                            <td class="text-center text-nowrap">
                                <a href="{{ route('dispatch.orderHistory', $line->order_id) }}"
                                    class="btn btn-sm btn-outline-success">
                                    <i class="ti ti-external-link me-1"></i>View dispatch
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
    @include('sales.partials.return-lines', [
        'returns' => \App\Models\CreditNote::query()->forDisplay()->where('dispatch_trip_id', $trip->id)->get(),
    ])
</div>
