@php
    use App\Services\PaymentReceivableService;
    use App\Support\LessFreight;
    use App\Support\ProductUnit;

    $money = fn ($amount) => PaymentReceivableService::formatMoney((float) $amount);
    $isTrip = ($mode ?? 'line') === 'trip' && $trip;
    $party = $dispatch->order?->partyLabel() ?? '—';
    $city = $dispatch->order?->dealer?->city?->city_name;
    $date = ($isTrip ? $trip->dispatch_date : $dispatch->dispatch_date)?->format('d M Y') ?? '—';
    $transport = ($isTrip ? $trip->transporter?->name : null) ?: ($dispatch->transporter?->name ?? '—');
    $truck = ($isTrip ? $trip->truck_number : null) ?: ($dispatch->truck_number ?: '—');
    $contact = ($isTrip ? $trip->driver_contact : null) ?: ($dispatch->driver_contact ?: '—');
    $note = trim((string) (($isTrip ? $trip->note : null) ?: $dispatch->note));
    $units = $lines->map(fn ($line) => $line->orderItem?->product?->unit)->filter()->unique()->values();
    $qty = $isTrip ? (int) $summary['quantity'] : (int) $dispatch->no_of_bags;
    $qtyLabel = $units->count() === 1
        ? ProductUnit::formatWithUnit($qty, $units->first())
        : (string) $qty;
    $behalf = PaymentReceivableService::lateFeeBehalfLabel(
        $isTrip ? $trip->lateFeeDispatch : $dispatch->lateFeeDispatch
    );
    $freightRate = $isTrip ? $trip->less_freight_per_qty : $dispatch->less_freight_per_qty;
    $title = $isTrip ? $trip->displayLabelHtml() : e($dispatch->order?->unique_order_id ?? 'Dispatch');
    $badge = $isTrip ? $trip->statusBadge(true) : $dispatch->statusBadge();
    $returnBadge = $isTrip
        ? app(\App\Services\DispatchReturn::class)->badgeForTrip((int) $trip->id)
        : app(\App\Services\DispatchReturn::class)->badgeForDispatch($dispatch);
    if ($returnBadge !== '') {
        $badge .= '<div class="mt-1">'.$returnBadge.'</div>';
    }
@endphp

<div class="dm-row-detail">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <div class="text-muted small">{{ $isTrip ? 'Trip' : 'Dispatch' }}</div>
            <h5 class="mb-1">{!! $title !!}</h5>
            @if ($dispatch->order)
                <div>{!! $dispatch->order->orderTypeBadge() !!}</div>
            @endif
        </div>
        <div>{!! $badge !!}</div>
    </div>

    <div class="row g-2 mb-3">
        @foreach ([
            'Dealer / Party' => e($party).($city ? '<div class="small text-muted">'.e($city).'</div>' : '')
                .($isTrip && $trip->billToText() !== '' ? '<div class="bill-to-mark">Bill to '.e($trip->billToText()).'</div>' : ''),
            'Dispatch date' => e($date),
            'Transport' => e($transport),
            'Truck number' => e($truck),
            'Driver contact' => e($contact),
            'Reference' => ($isTrip && trim((string) $trip->reference) !== '')
                ? '<span class="trip-reference-text">'.e($trip->reference).'</span>'
                : '—',
            'Quantity' => e($qtyLabel),
        ] as $label => $value)
            <div class="col-6 col-md-4">
                <div class="border rounded p-2 h-100 bg-light">
                    <div class="text-muted small">{{ $label }}</div>
                    <div class="fw-medium">{!! $value !!}</div>
                </div>
            </div>
        @endforeach
        <div class="col-12">
            <div class="border rounded p-2 bg-light">
                <div class="text-muted small">Note</div>
                <div>{{ $note !== '' ? $note : '—' }}</div>
            </div>
        </div>
    </div>

    <div class="border rounded p-3 mb-3">
        <div class="d-flex justify-content-between gap-3 py-1">
            <span class="text-muted">Goods</span>
            <span>{{ $money($summary['gross_amount']) }}</span>
        </div>
        <div class="d-flex justify-content-between gap-3 py-1">
            <span class="text-muted">Less freight</span>
            <span>
                @if ((float) $summary['less_freight'] > 0)
                    @if ($freightRate !== null && $freightRate !== '')
                        {{ $money($freightRate) }} × {{ $qty }} =
                    @endif
                    {{ $money($summary['less_freight']) }}
                @else
                    —
                @endif
            </span>
        </div>
        <div class="d-flex justify-content-between gap-3 py-1">
            <span class="text-muted">Late fee</span>
            <span>
                @if ((float) $summary['accrued_late_fee'] > 0)
                    {{ $money($summary['accrued_late_fee']) }}
                    @if ($behalf !== '')
                        <span class="small text-muted">for {{ $behalf }}</span>
                    @endif
                @else
                    —
                @endif
            </span>
        </div>
        @if ((float) ($summary['credit_off'] ?? 0) > 0)
            <div class="d-flex justify-content-between gap-3 py-1">
                <span class="text-muted">Credit / return</span>
                <span>{{ $money($summary['credit_off']) }}</span>
            </div>
        @endif
        <div class="d-flex justify-content-between gap-3 py-1 border-top mt-1 pt-2">
            <span class="fw-semibold">Final amount</span>
            <span class="fw-semibold">{{ $money($summary['total_receivable']) }}</span>
        </div>
        <div class="d-flex justify-content-between gap-3 py-1">
            <span class="text-muted">Paid</span>
            <span>{{ (float) $summary['amount_paid'] > 0 ? $money($summary['amount_paid']) : '—' }}</span>
        </div>
        <div class="d-flex justify-content-between gap-3 py-1">
            <span class="text-muted">Balance due</span>
            <span>{{ (float) $summary['balance_due'] > 0 ? $money($summary['balance_due']) : '—' }}</span>
        </div>
    </div>

    <div class="fw-semibold mb-2">{{ $isTrip ? 'Orders on this trip' : 'This dispatch' }}</div>
    <div class="table-responsive">
        <table class="table table-sm table-bordered align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Order</th>
                    <th>Product</th>
                    <th>Qty</th>
                    <th class="text-end">Amount</th>
                    @unless ($isTrip)
                        <th>Status</th>
                    @endunless
                </tr>
            </thead>
            <tbody>
                @foreach ($lines as $line)
                    @php
                        $qty = (int) $line->no_of_bags;
                        $kgLine = app(\App\Services\KgContract::class);
                        $price = $kgLine->billingUnitPrice($line);
                        $unit = $line->orderItem?->product?->unit;
                        $usesKg = $kgLine->usesListingKg($line);
                        $listQty = $kgLine->listingQty($line);
                        $lineReturned = app(\App\Services\DispatchReturn::class)->bagsForDispatch((int) $line->id);
                    @endphp
                    <tr class="{{ $lineReturned > 0 ? 'sales-return-row' : '' }}">
                        <td>
                            @if ($line->order)
                                <a href="{{ route('dispatch.orderHistory', $line->order_id) }}" class="fw-medium">
                                    {{ $line->order->unique_order_id }}
                                </a>
                            @else
                                —
                            @endif
                        </td>
                        <td>{{ $line->line_role === 'sub' && $line->product ? 'Sub · '.$line->product->name : ($line->orderItem?->product?->name ?? '—') }}@include('partials.main-product-reference', ['line' => $line])@include('partials.price-basis', ['line' => $line])</td>
                        <td>
                            {{ $kgLine->qtyLabel($qty, $line->product?->unit ?? $unit, $line->bag_kg, $line->dispatch_kg, $line->line_role) }}
                            @if ($lineReturned > 0)
                                @php
                                    $detailReturnKg = ((float) ($line->bag_kg ?? 0) > 0 && (float) ($line->dispatch_kg ?? 0) > 0)
                                        ? round($lineReturned * (float) $line->bag_kg, 2)
                                        : 0;
                                    $detailReturnQty = $detailReturnKg > 0
                                        ? $kgLine->qtyLabel($lineReturned, $line->product?->unit ?? $unit, $line->bag_kg, $detailReturnKg, $line->line_role)
                                        : $lineReturned.' Bag';
                                @endphp
                                <div class="small">Returned {{ $detailReturnQty }}</div>
                            @endif
                        </td>
                        <td class="text-end">
                            <div class="small text-muted">{{ $usesKg ? rtrim(rtrim(number_format($listQty, 2, '.', ''), '0'), '.').' KG' : $qty }} × {{ $money($price) }}</div>
                            <div>{{ $money($kgLine->goodsAmount($line)) }}</div>
                        </td>
                        @unless ($isTrip)
                            <td>{!! $line->statusBadge() !!}</td>
                        @endunless
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @include('sales.partials.return-lines', [
        'returns' => \App\Models\CreditNote::query()->forDisplay()
            ->when($isTrip, fn ($query) => $query->where('dispatch_trip_id', $trip->id))
            ->when(! $isTrip, fn ($query) => $query->where('dispatch_id', $dispatch->id))
            ->get(),
    ])
</div>
