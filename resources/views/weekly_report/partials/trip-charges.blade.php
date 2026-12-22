@php
    $trip = $tripRows->first()?->trip;
    $lead = $tripRows->first();
    $canEditTrip = ! empty($canEdit) && $trip && $tripRows->contains(fn ($row) => ! $row->isLocked());
    $behalf = \App\Services\PaymentReceivableService::lateFeeBehalfLabel($trip?->lateFeeDispatch);
    $tripQty = (int) $tripRows->sum(fn ($row) => (int) $row->quantity);
    $kgListing = app(\App\Services\KgContract::class);
    $tripGoods = round((float) $tripRows->sum(fn ($row) => $kgListing->goodsAmount($row)), 2);
@endphp
@if ($trip)
    <div class="wr-trip-charges-bar">
        <div class="row g-2 align-items-end wr-trip-charges"
            data-update-url="{{ $canEditTrip ? route('weekly-report.trips.update', [$report->id, $trip->id]) : '' }}"
            data-qty="{{ $tripQty }}"
            data-gross="{{ $tripGoods }}">
            <div class="col-12 col-md-4">
                <label class="col-form-label">Less freight / qty</label>
                @if ($canEditTrip)
                    <input type="number" class="form-control form-control-sm trip-less-freight" min="0" step="0.01"
                        value="{{ $trip->less_freight_per_qty }}" placeholder="Optional">
                @else
                    <div class="wr-readonly-value">{{ $trip->less_freight_per_qty !== null ? '₹ '.number_format((float) $trip->less_freight_per_qty, 2) : '—' }}</div>
                @endif
            </div>
            <div class="col-12 col-md-4">
                <label class="col-form-label">Late fee</label>
                @if ($canEditTrip)
                    <input type="number" class="form-control form-control-sm trip-late-fee" min="0" step="0.01"
                        value="{{ (float) $trip->accrued_late_fee > 0 ? $trip->accrued_late_fee : '' }}" placeholder="Optional">
                @else
                    <div class="wr-readonly-value">
                        {{ (float) $trip->accrued_late_fee > 0 ? '₹ '.number_format((float) $trip->accrued_late_fee, 2) : '—' }}
                        @if ($behalf !== '')
                            <div class="small text-muted">for {{ $behalf }}</div>
                        @endif
                    </div>
                @endif
            </div>
            <div class="col-12 col-md-4">
                <label class="col-form-label">Late fee for dispatch</label>
                @if ($canEditTrip)
                    <select class="form-select form-select-sm trip-late-fee-dispatch"
                        data-order-id="{{ $lead?->order_id }}"
                        data-current-id="{{ $lead?->dispatch_id }}"
                        data-include-self="1"
                        data-selected="{{ $trip->late_fee_dispatch_id ?: ((float) $trip->accrued_late_fee > 0 ? 'self' : '') }}">
                        <option value="">— Select a dispatch —</option>
                        @if ($trip->late_fee_dispatch_id)
                            <option value="{{ $trip->late_fee_dispatch_id }}" selected>
                                {{ $behalf !== '' ? $behalf : 'Selected dispatch' }}
                            </option>
                        @endif
                    </select>
                @else
                    <div class="wr-readonly-value">{{ $behalf !== '' ? $behalf : '—' }}</div>
                @endif
            </div>
        </div>
        <div class="text-danger small trip-charge-error"></div>
    </div>
@endif
