@php
    use App\Models\DispatchManagement;
    use App\Support\ProductUnit;

    $lineCount = $order->items->count();
    $showTrips = ! $order->isRetail();
    $tripGroups = $showTrips
        ? $order->items
            ->flatMap(fn ($item) => $item->dispatches)
            ->filter(fn ($dispatch) => $dispatch->trip)
            ->groupBy('dispatch_trip_id')
        : collect();
@endphp
<div class="ol-detail-panel">
    <div class="ol-detail-head">
        <span class="ol-detail-title">
            <i class="ti ti-packages me-1"></i>Product line items
            <span class="ol-detail-order-tag">{{ $order->unique_order_id }}</span>
        </span>
        <span class="ol-detail-meta">
            {{ $lineCount }} product{{ $lineCount !== 1 ? 's' : '' }}
            @php
                $reservedCredit = (float) ($order->creditAllocation->amount ?? 0);
                $orderFinal = max(0, round((float) $order->grand_total - $order->lessFreightTotal() - $reservedCredit, 2));
            @endphp
            · Order total <strong>₹ {{ number_format($reservedCredit > 0 ? $orderFinal : $order->grand_total, 2) }}</strong>
            @if ($reservedCredit > 0)
                · ₹ {{ number_format($order->grand_total, 2) }} − reserved <strong>₹ {{ number_format($reservedCredit, 2) }}</strong>
            @endif
            @if ($order->lessFreightTotal() > 0)
                · Less freight <strong>₹ {{ number_format($order->lessFreightTotal(), 2) }}</strong>
                · Net <strong>₹ {{ number_format($order->netAmount(), 2) }}</strong>
            @endif
            @if ($order->averageUnitLabel())
                · Avg <strong>₹ {{ number_format($order->weightedAvgUnitPrice(), 2) }}</strong> / {{ $order->averageUnitLabel() === 'KG' ? 'KG' : strtolower($order->averageUnitLabel()) }}
            @endif
        </span>
    </div>

    @if ($order->items->isEmpty())
        <p class="text-muted small mb-0">No products on this order.</p>
    @else
        <div class="table-responsive ol-detail-table-wrap">
            <table class="table table-sm table-bordered ol-detail-table mb-0">
                <thead class="thead-light">
                    <tr>
                        <th>Product</th>
                        <th class="text-end">Unit price</th>
                        <th>Price Basis</th>
                        <th class="text-center">Ordered</th>
                        <th class="text-center">Dispatched</th>
                        <th class="text-center">Pending</th>
                        <th class="text-end">Line total</th>
                        <th style="min-width:120px;">Progress</th>
                        @if ($showTrips)
                            <th>Trips</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($order->items as $item)
                        @php
                            $kg = app(\App\Services\KgContract::class);
                            $usesKg = $kg->usesKg($item);
                            $ordered    = $usesKg ? $kg->contractKg($item) : (int) $item->qty;
                            $dispatched = $usesKg ? $kg->dispatchedKg($item) : $item->dispatchedQty();
                            $pending    = $usesKg ? $kg->pendingKg($item) : $item->pendingQty();
                            $pct        = $ordered > 0 ? (int) round(($dispatched / $ordered) * 100) : 0;
                            $orderedLabel = $usesKg ? $kg->formatKg($ordered) : (string) $ordered;
                            $dispatchedLabel = $usesKg ? $kg->formatKg($dispatched) : (string) $dispatched;
                            $pendingLabel = $usesKg ? $kg->formatKg($pending) : (string) $pending;
                            $lineTrips  = $item->dispatches
                                ->filter(fn ($dispatch) => $dispatch->trip)
                                ->groupBy('dispatch_trip_id');
                        @endphp
                        <tr>
                            <td>
                                <i class="ti ti-package me-1 text-primary"></i>
                                {{ $item->product?->name ?? '—' }}
                            </td>
                            <td class="text-end">₹ {{ number_format($item->unit_price, 2) }}</td>
                            <td>{{ \App\Support\SodaOrderPriceBasis::exportValue($item) }}</td>
                            <td class="text-center">{{ $orderedLabel }}</td>
                            <td class="text-center">
                                <span class="ol-badge-dispatched">{{ $dispatchedLabel }}</span>
                            </td>
                            <td class="text-center">
                                <span class="{{ $pending > 0 ? 'ol-badge-pending' : 'ol-badge-done' }}">
                                    {{ $pendingLabel }}
                                </span>
                            </td>
                            <td class="text-end fw-semibold">₹ {{ number_format($kg->itemAmount($item), 2) }}</td>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <div class="progress ol-detail-prog flex-grow-1">
                                        <div class="progress-bar {{ $pct >= 100 ? 'bg-success' : 'bg-primary' }}"
                                            role="progressbar" style="width:{{ $pct }}%"></div>
                                    </div>
                                    <span class="small text-muted">{{ $pct }}%</span>
                                </div>
                            </td>
                            @if ($showTrips)
                                <td class="text-nowrap">
                                    @forelse ($lineTrips as $group)
                                        @php $trip = $group->first()->trip; @endphp
                                        <div class="mb-1">
                                            <a href="{{ route('dispatch.index', ['trip_id' => $trip->id]) }}"
                                                class="badge bg-light text-dark text-decoration-none"
                                                title="Open this trip in Dispatch Management">{!! $trip->displayLabelHtml() !!}</a>
                                            <span class="small text-muted">{{ ProductUnit::formatWithUnit((int) $group->sum('no_of_bags'), $item->product?->unit) }}</span>
                                        </div>
                                    @empty
                                        —
                                    @endforelse
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if ($showTrips && $tripGroups->isNotEmpty())
            <div class="mt-3">
                <div class="small text-muted mb-2">Trips on this order</div>
                <div class="table-responsive ol-detail-table-wrap">
                    <table class="table table-sm table-bordered ol-detail-table mb-0">
                        <thead class="thead-light">
                            <tr>
                                <th>Trip</th>
                                <th>Date</th>
                                <th>Truck</th>
                                <th>Contact</th>
                                <th>Bill to</th>
                                <th class="text-center">Bags on this order</th>
                                <th>Payment</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($tripGroups as $group)
                                @php
                                    $lead = $group->first();
                                    $trip = $lead->trip;
                                @endphp
                                <tr>
                                    <td>
                                        <a href="{{ route('dispatch.index', ['trip_id' => $trip->id]) }}"
                                            class="badge bg-light text-dark text-decoration-none"
                                            title="Open this trip in Dispatch Management">{!! $trip->displayLabelHtml() !!}</a>
                                    </td>
                                    <td>{{ $trip->dispatch_date?->format('d M Y') ?? $lead->dispatch_date?->format('d M Y') ?? '—' }}</td>
                                    <td>{{ $trip->truck_number ?: ($lead->truck_number ?: '—') }}</td>
                                    <td>{{ $trip->driver_contact ?: ($lead->driver_contact ?: '—') }}</td>
                                    <td>@if ($trip->billToText() !== '')<span class="bill-to-mark">{{ $trip->billToText() }}</span>@else — @endif</td>
                                    <td class="text-center">{{ (int) $group->sum('no_of_bags') }}</td>
                                    <td>
                                        {!! $trip->statusBadge() !!}
                                        @if ((int) $trip->status === DispatchManagement::STATUS_PARTIAL && $trip->partial_paid_amount !== null)
                                            <small class="d-block text-muted mt-1">Paid ₹ {{ number_format((float) $trip->partial_paid_amount, 2) }}</small>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
        @include('sales.partials.reserved-credit', ['allocation' => $order->creditAllocation])
        @include('sales.partials.return-lines', [
            'returns' => $returns ?? \App\Models\CreditNote::query()->forDisplay()->where('order_id', $order->id)->get(),
        ])
    @endif
</div>
