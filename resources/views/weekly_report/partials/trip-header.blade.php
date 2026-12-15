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
    $tripCreditOff = $trip ? app(\App\Services\DealerCreditService::class)->tripReduction((int) $trip->id) : 0.0;
    $tripTotal = round(max(0, $tripGoods - $tripFreight - $tripCreditOff) + $tripLate, 2);
    $qtyUnits = $tripRows->map(fn ($row) => $row->product?->unit)->filter()->unique()->values();
    $tripQtyLabel = $qtyUnits->count() === 1
        ? \App\Support\ProductUnit::formatWithUnit($tripQty, $qtyUnits->first())
        : (string) $tripQty;
    $tripStatusLabel = match ((int) ($trip->status ?? 0)) {
        \App\Models\DispatchManagement::STATUS_PAID => 'Paid',
        \App\Models\DispatchManagement::STATUS_PARTIAL => 'Partial',
        default => 'Unpaid',
    };
@endphp
<tr class="table-light wr-trip-header" data-trip-header="{{ $trip?->id }}" data-credit-off="{{ number_format($tripCreditOff, 2, '.', '') }}">
    <td data-sort="{{ $trip ? $trip->label() : '' }}">
        <div class="d-flex flex-wrap align-items-center gap-2">
            @if (! empty($canEdit))
                <button type="button" class="wr-drag-handle" draggable="true" title="Drag to change order" aria-label="Drag to change order">
                    <i class="ti ti-grip-vertical"></i>
                </button>
            @endif
            <button type="button" class="btn btn-sm btn-light border wr-trip-expand"
                data-trip-id="{{ $trip?->id }}" aria-expanded="false" title="Show trip orders">
                <i class="ti ti-chevron-down"></i>
            </button>
            <strong>{{ $trip ? $trip->label() : 'Trip' }}</strong>
        </div>
        @if ($canEditTrip)
            <textarea class="form-control form-control-sm trip-reference" rows="2" maxlength="100"
                placeholder="Reference">{{ $trip->reference }}</textarea>
        @elseif ($trip?->reference)
            <div class="trip-reference-text">{{ $trip->reference }}</div>
        @endif
    </td>
    <td data-label="Type" data-sort="Soda">
        <span class="order-type-badge order-type-badge--soda">Soda</span>
    </td>
    <td data-sort="{{ $lead?->order?->partyLabel() ?? '' }}">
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
    <td data-sort="{{ $lead?->order?->dealer?->city?->city_name ?? '' }}">
        <div class="wr-readonly-value">{{ $lead?->order?->dealer?->city?->city_name ?? '—' }}</div>
    </td>
    <td data-sort="{{ $tripQty }}" data-sort-kind="number">
        <div class="wr-readonly-value trip-qty-figure">{{ $tripQtyLabel }}</div>
    </td>
    <td class="wr-cell-final" data-sort="{{ number_format($tripTotal, 2, '.', '') }}" data-sort-kind="number">
        <div class="fw-semibold trip-total-figure">₹ {{ number_format($tripTotal, 2) }}</div>
        <div class="small text-muted trip-total-breakdown">
            Goods ₹{{ number_format($tripGoods, 2) }}
            @if ($tripFreight > 0)
                − freight ₹{{ number_format($tripFreight, 2) }}
            @endif
            @if ($tripCreditOff > 0)
                − credit ₹{{ number_format($tripCreditOff, 2) }}
            @endif
            @if ($tripLate > 0)
                + late fee ₹{{ number_format($tripLate, 2) }}
            @endif
        </div>
    </td>
    <td class="wr-cell-transport" data-sort="{{ $lead?->transporter?->name ?? '' }}">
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
    <td class="wr-cell-truck" data-sort="{{ $trip?->truck_number ?: ($lead?->truck_number ?? '') }}">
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
    <td data-sort="{{ $trip?->driver_contact ?: ($lead?->driver_contact ?? '') }}">
        @if ($canEditTrip)
            <input type="text" class="form-control form-control-sm item-contact trip-driver-contact"
                value="{{ $trip?->driver_contact ?: $lead?->driver_contact }}">
        @else
            <div class="wr-readonly-value">{{ $trip?->driver_contact ?: ($lead?->driver_contact ?: '—') }}</div>
        @endif
    </td>
    <td data-label="Note" data-sort="{{ $trip?->note ?? '' }}">
        @if ($canEditTrip)
            <textarea class="form-control form-control-sm trip-note" rows="2">{{ $trip?->note }}</textarea>
        @else
            <div class="wr-readonly-value wr-readonly-value--note">{{ $trip?->note ?: '—' }}</div>
        @endif
    </td>
    <td data-sort="{{ $tripStatusLabel }}">
        @if ($trip)
            {!! $trip->statusBadge() !!}
            @if ((int) $trip->status === \App\Models\DispatchManagement::STATUS_PARTIAL && $trip->partial_paid_amount !== null)
                <small class="d-block text-muted mt-1">Paid ₹ {{ number_format((float) $trip->partial_paid_amount, 2) }}</small>
            @endif
        @endif
    </td>
    <td class="wr-cell-action">
        <div class="wr-row-actions">
            @if ($canEditTrip && $trip)
                <button type="button" class="btn btn-outline-primary add-trip-orders-btn"
                    data-dealer-id="{{ $trip->dealer_id }}"
                    data-dealer-name="{{ $lead?->order?->partyLabel() }}"
                    data-exclude-ids='@json($tripRows->pluck('order_item_id')->map(fn ($id) => (int) $id)->values())'
                    data-url="{{ route('weekly-report.trips.lines.store', [$report->id, $trip->id]) }}">
                    <i class="ti ti-plus"></i><span>Add orders</span>
                </button>
                <button type="button" class="btn btn-outline-secondary change-dispatch-date-btn"
                    data-url="{{ route('weekly-report.trips.date', [$report->id, $trip->id]) }}"
                    data-label="{{ $trip->label() }}"
                    data-current="{{ $report->report_date?->toDateString() }}">
                    <i class="ti ti-calendar"></i><span>Change date</span>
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
                        <i class="ti ti-trash"></i><span>Remove</span>
                    </button>
                </form>
            @endif
            @if ($trip && $trip->dispatches->isNotEmpty() && (int) $trip->status !== \App\Models\DispatchManagement::STATUS_PAID && auth()->user()->can('edit-dispatch'))
                <form method="POST" action="{{ route('weekly-report.trips.mark-paid', [$report->id, $trip->id]) }}" class="mark-trip-paid-form">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline-success">
                        <i class="ti ti-cash"></i><span>Mark as paid</span>
                    </button>
                </form>
            @endif
        </div>
    </td>
</tr>
