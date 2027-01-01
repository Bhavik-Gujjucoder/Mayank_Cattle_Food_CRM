@php
    use App\Support\LessFreight;
    use App\Support\ProductUnit;
@endphp
<div class="dispatch-detail-panel">
    <div class="dispatch-detail-head">
        <span>
            <i class="ti ti-packages me-1"></i>Trip orders
            <span class="dispatch-detail-tag">{!! $trip->displayLabelHtml() !!}</span>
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
                            $price = app(\App\Services\KgContract::class)->billingUnitPrice($line);
                            $returned = (int) (($returnedBags ?? collect())->get($line->id) ?? 0);
                            $lineCut = app(\App\Services\DealerCreditService::class)->dispatchCut($line);
                            $lineGoods = app(\App\Services\KgContract::class)->goodsAmount($line);
                        @endphp
                        <tr class="{{ $returned > 0 ? 'sales-return-row' : '' }}">
                            <td>
                                <a href="{{ route('dispatch.orderHistory', $line->order_id) }}" class="fw-semibold text-primary">
                                    {{ $line->order?->unique_order_id ?? '—' }}
                                </a>
                            </td>
                            <td>{{ ($line->line_role === 'sub' ? 'Sub · ' : '').($line->product?->name ?? $line->orderItem?->product?->name ?? '—') }}@include('partials.main-product-reference', ['line' => $line])@include('partials.price-basis', ['line' => $line])</td>
                            <td class="text-center">
                                {{ app(\App\Services\KgContract::class)->qtyLabel($qty, $line->product?->unit ?? $line->orderItem?->product?->unit, $line->bag_kg, $line->dispatch_kg, $line->line_role) }}
                                @if ($returned > 0)
                                    @php
                                        $returnKg = ((float) ($line->bag_kg ?? 0) > 0 && (float) ($line->dispatch_kg ?? 0) > 0)
                                            ? round($returned * (float) $line->bag_kg, 2)
                                            : 0;
                                        $returnQty = $returnKg > 0
                                            ? app(\App\Services\KgContract::class)->qtyLabel($returned, $line->product?->unit ?? $line->orderItem?->product?->unit, $line->bag_kg, $returnKg, $line->line_role)
                                            : $returned.' Bag';
                                    @endphp
                                    <div class="small">Returned {{ $returnQty }}</div>
                                @endif
                            </td>
                            <td class="text-end">
                                ₹ {{ number_format($lineGoods, 2) }}
                                @if ($lineCut > 0)
                                    <div class="small text-muted">− ₹ {{ number_format($lineCut, 2) }} return</div>
                                    <div class="small fw-medium">₹ {{ number_format(max(0, $lineGoods - $lineCut), 2) }}</div>
                                @endif
                            </td>
                            <td>
                                {!! $line->statusBadge() !!}
                                @php $lineReturnBadge = app(\App\Services\DispatchReturn::class)->badge($returned, $qty); @endphp
                                @if ($lineReturnBadge !== '')
                                    <div class="mt-1">{!! $lineReturnBadge !!}</div>
                                @endif
                            </td>
                            <td class="text-center text-nowrap">
                                @can('edit-dispatch')
                                    @php
                                        $returnable = max(0, $qty - $returned);
                                    @endphp
                                    @if (! $line->order?->isRetail() && $returnable > 0)
                                        <button type="button" class="btn btn-sm btn-outline-primary return-bags-btn"
                                            title="Return bags"
                                            data-bs-toggle="modal" data-bs-target="#returnBagsModal"
                                            data-action="{{ route('dispatch.returns.store', $line->id) }}"
                                            data-max="{{ $returnable }}"
                                            data-label="{{ app(\App\Services\KgContract::class)->productLabel($line) }} · {{ $trip->displayLabel() }}">
                                            <i class="ti ti-arrow-back-up"></i>
                                        </button>
                                    @endif
                                @endcan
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
