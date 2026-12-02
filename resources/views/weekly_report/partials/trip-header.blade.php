@php
    $trip = $tripRows->first()?->trip;
    $lead = $tripRows->first();
    $pending = $tripRows->filter(fn ($row) => ! $row->isLocked())->values();
    $canEditTrip = ! empty($canEdit) && $pending->isNotEmpty() && $trip;
    $behalf = \App\Services\PaymentReceivableService::lateFeeBehalfLabel($trip?->lateFeeDispatch);
    $confirmLines = $pending->map(function ($row) {
        $price = (float) ($row->orderItem?->unit_price ?? 0);

        return [
            'id' => $row->id,
            'order' => $row->order?->unique_order_id ?? '—',
            'product' => $row->product?->name ?? '—',
            'qty' => (int) $row->quantity,
            'goods' => round($price * (int) $row->quantity, 2),
        ];
    })->values();
    $tripQty = (int) $tripRows->sum(fn ($row) => (int) $row->quantity);
    $tripGoods = round((float) $tripRows->sum(function ($row) {
        return \App\Support\LessFreight::gross(
            (int) $row->quantity,
            (float) ($row->orderItem?->unit_price ?? 0)
        );
    }), 2);
    $tripFreight = $trip
        ? \App\Support\LessFreight::deduction($tripQty, $trip->less_freight_per_qty)
        : 0.0;
    $tripLate = round((float) ($trip->accrued_late_fee ?? 0), 2);
    $tripTotal = round(max(0, $tripGoods - $tripFreight) + $tripLate, 2);
    $qtyUnits = $tripRows->map(fn ($row) => $row->product?->unit)->filter()->unique()->values();
    $tripQtyLabel = $qtyUnits->count() === 1
        ? \App\Support\ProductUnit::formatWithUnit($tripQty, $qtyUnits->first())
        : (string) $tripQty;
@endphp
<tr class="table-light wr-trip-header" data-trip-header="{{ $trip?->id }}">
    <td colspan="3">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <button type="button" class="btn btn-sm btn-light border wr-trip-expand"
                data-trip-id="{{ $trip?->id }}" aria-expanded="false" title="Show trip orders">
                <i class="ti ti-chevron-down"></i>
            </button>
            <strong>{{ $trip ? $trip->label() : 'Trip' }}</strong>
        </div>
        @if ($trip)
            <div class="d-flex flex-wrap align-items-end gap-2 mt-2 wr-trip-charges"
                data-update-url="{{ $canEditTrip ? route('weekly-report.trips.update', [$report->id, $trip->id]) : '' }}"
                data-qty="{{ $tripQty }}"
                data-gross="{{ $tripGoods }}">
                <div>
                    <label class="small text-muted d-block mb-1">Less freight / qty</label>
                    @if ($canEditTrip)
                        <input type="number" class="form-control form-control-sm trip-less-freight" min="0" step="0.01"
                            value="{{ $trip->less_freight_per_qty }}" placeholder="Optional">
                    @else
                        <div>{{ $trip->less_freight_per_qty !== null ? '₹ '.number_format((float) $trip->less_freight_per_qty, 2) : '—' }}</div>
                    @endif
                </div>
                <div>
                    <label class="small text-muted d-block mb-1">Late fee</label>
                    @if ($canEditTrip)
                        <input type="number" class="form-control form-control-sm trip-late-fee" min="0" step="0.01"
                            value="{{ (float) $trip->accrued_late_fee > 0 ? $trip->accrued_late_fee : '' }}" placeholder="Optional">
                    @else
                        <div>
                            {{ (float) $trip->accrued_late_fee > 0 ? '₹ '.number_format((float) $trip->accrued_late_fee, 2) : '—' }}
                            @if ($behalf !== '')
                                <div class="small text-muted">for {{ $behalf }}</div>
                            @endif
                        </div>
                    @endif
                </div>
                @if ($canEditTrip)
                    <div style="min-width: 220px;">
                        <label class="small text-muted d-block mb-1">Late fee for dispatch</label>
                        <select class="form-select form-select-sm trip-late-fee-dispatch"
                            data-order-id="{{ $lead?->order_id }}"
                            data-selected="{{ $trip->late_fee_dispatch_id }}">
                            <option value="">— Late fee for dispatch —</option>
                            @if ($trip->late_fee_dispatch_id)
                                <option value="{{ $trip->late_fee_dispatch_id }}" selected>
                                    {{ $behalf !== '' ? $behalf : 'Selected dispatch' }}
                                </option>
                            @endif
                        </select>
                    </div>
                @endif
                <div class="d-flex flex-wrap align-items-center gap-2 wr-row-actions">
                    @if ($canEditTrip && $trip)
                        <button type="button" class="btn btn-outline-primary add-trip-orders-btn"
                            data-dealer-id="{{ $trip->dealer_id }}"
                            data-dealer-name="{{ $lead?->order?->partyLabel() }}"
                            data-exclude-ids='@json($tripRows->pluck('order_item_id')->map(fn ($id) => (int) $id)->values())'
                            data-url="{{ route('weekly-report.trips.lines.store', [$report->id, $trip->id]) }}">
                            <i class="ti ti-plus"></i><span>Add orders</span>
                        </button>
                        <button type="button" class="btn btn-primary save-trip-btn"
                            data-trip-id="{{ $trip->id }}"
                            data-save-url="{{ route('weekly-report.trips.save', [$report->id, $trip->id]) }}">
                            <i class="ti ti-device-floppy"></i><span>Save</span>
                        </button>
                    @endif
                    @if ($pending->isNotEmpty() && $canConfirm && $trip)
                        <button type="button"
                            class="btn btn-success confirm-trip-btn"
                            data-confirm-url="{{ route('weekly-report.trips.confirm', [$report->id, $trip->id]) }}"
                            data-total="{{ $tripTotal }}"
                            data-lines="{{ json_encode($confirmLines) }}">
                            <i class="ti ti-check"></i><span>Confirm</span>
                        </button>
                    @endif
                    @if ($pending->isNotEmpty() && ! empty($canDelete) && $trip)
                        <form action="{{ route('weekly-report.trips.destroy', [$report->id, $trip->id]) }}"
                            method="POST" class="delete-trip-form">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-outline-danger" title="Remove trip">
                                <i class="ti ti-trash"></i>
                            </button>
                        </form>
                    @endif
                    @if ($trip && $trip->dispatches->isNotEmpty() && (int) $trip->status !== \App\Models\DispatchManagement::STATUS_PAID && auth()->user()->can('edit-dispatch'))
                        <form method="POST" action="{{ route('weekly-report.trips.mark-paid', [$report->id, $trip->id]) }}" class="mark-trip-paid-form">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-outline-success">
                                <i class="ti ti-cash me-1"></i>Mark as paid
                            </button>
                        </form>
                    @endif
                </div>
            </div>
            <div class="text-danger small trip-charge-error"></div>
        @endif
    </td>
    <td>
        <div class="wr-readonly-value">{{ $lead?->order?->partyLabel() ?? '—' }}</div>
        @if ($canEditTrip)
                @include('dispatch_management.partials.bill-to-fields', [
                    'billToSlot' => 'stack',
                    'billToKey' => 'trip-'.$trip->id,
                    'billToClass' => 'mt-1',
                    'billToSize' => 'form-control-sm',
                    'billToPrefix' => 'trip-',
                    'billToName' => $trip->bill_to_name,
                    'billToCity' => $trip->bill_to_city,
                    'billToAddress' => $trip->bill_to_address,
                ])
        @elseif ($trip && $trip->billToText() !== '')
            <div class="bill-to-mark">Bill to {{ $trip->billToText() }}</div>
        @endif
    </td>
    <td>
        <div class="wr-readonly-value">{{ $lead?->order?->dealer?->city?->city_name ?? '—' }}</div>
    </td>
    <td>
        <div class="wr-readonly-value trip-qty-figure">{{ $tripQtyLabel }}</div>
    </td>
    <td class="wr-cell-final">
        <div class="fw-semibold trip-total-figure">₹ {{ number_format($tripTotal, 2) }}</div>
        <div class="small text-muted trip-total-breakdown">
            Goods ₹{{ number_format($tripGoods, 2) }}
            @if ($tripFreight > 0)
                − freight ₹{{ number_format($tripFreight, 2) }}
            @endif
            @if ($tripLate > 0)
                + late fee ₹{{ number_format($tripLate, 2) }}
            @endif
        </div>
    </td>
    <td class="wr-cell-transport">
        @if ($canEditTrip)
            @include('weekly_report.partials.transport-field', [
                'name' => 'transport_id',
                'selectClass' => 'item-transport',
                'transporters' => $transporters,
                'selected' => $trip?->transport_id ?: $lead?->transport_id,
                'label' => '',
            ])
        @else
            <div class="wr-readonly-value">{{ $lead?->transporter?->name ?? '—' }}</div>
        @endif
    </td>
    <td class="wr-cell-truck">
        @if ($canEditTrip)
            @include('weekly_report.partials.truck-field', [
                'name' => 'truck_number',
                'selectClass' => 'item-truck',
                'selected' => $trip?->truck_number ?: $lead?->truck_number,
                'disabled' => ! ($trip?->transport_id ?: $lead?->transport_id),
                'label' => '',
            ])
        @else
            <div class="wr-readonly-value">{{ $trip?->truck_number ?: ($lead?->truck_number ?: '—') }}</div>
        @endif
    </td>
    <td>
        @if ($canEditTrip)
            <input type="text" class="form-control form-control-sm item-contact trip-driver-contact"
                value="{{ $trip?->driver_contact ?: $lead?->driver_contact }}">
        @else
            <div class="wr-readonly-value">{{ $trip?->driver_contact ?: ($lead?->driver_contact ?: '—') }}</div>
        @endif
    </td>
    <td>—</td>
    <td>
        @if ($trip)
            {!! $trip->statusBadge() !!}
            @if ((int) $trip->status === \App\Models\DispatchManagement::STATUS_PARTIAL && $trip->partial_paid_amount !== null)
                <small class="d-block text-muted mt-1">Paid ₹ {{ number_format((float) $trip->partial_paid_amount, 2) }}</small>
            @endif
        @endif
    </td>
</tr>
