@php
    $items = $row['pending_days_items'] ?? [];
@endphp
<span class="dpp-days-value fw-medium">
    {{-- Screen: day counts with hover tooltip, color per aging band --}}
    <span class="dpp-days-screen">
        @foreach ($items as $index => $item)
            @php
                $level = \App\Services\DeliveryPendingPaymentsReportService::dayAgingLevelFor(
                    (int) $item['days'],
                    (string) ($item['payment_type'] ?? $row['payment_type'] ?? 'cash')
                );
            @endphp
            @if ($index > 0)<span class="dpp-days-sep"> - </span>@endif
            <span class="dpp-day-pill dpp-day-pill--{{ $level }}"
                @if (!empty($canUpdateDispatchPayment) && !empty($item['trip_id'])) data-trip-id="{{ $item['trip_id'] }}"
                @elseif (!empty($canUpdateDispatchPayment)) data-dispatch-id="{{ $item['dispatch_id'] ?? '' }}" @endif
                data-bs-toggle="tooltip"
                data-bs-placement="top"
                data-bs-title="{{ !empty($item['order_code']) ? $item['order_code'] . ' · ' : '' }}{{ !empty($item['bill_to']) ? 'Bill to '.$item['bill_to'].' · ' : '' }}Dispatch date: {{ $item['dispatch_date'] }}"
                tabindex="0">
                <span class="dpp-day-pill-num">{{ $item['days'] }}</span>
                @if (!empty($item['partial_paid']))
                    <span class="dpp-day-pill-due">{{ \App\Services\PaymentReceivableService::formatMoney((float) ($item['balance_due'] ?? 0)) }}</span>
                @endif
                @if (!empty($item['product_marks']))
                    <span class="dpp-day-pill-mark">{{ $item['product_marks'] }}</span>
                @endif
            </span>
        @endforeach
    </span>
    {{-- Print / PDF: chip badges (same design as mobile, print-only styles) --}}
    <span class="dpp-days-print">
        @include('delivery_pending_payments.partials.pending-days-chips', [
            'items' => $items,
            'modifier' => 'dpp-day-chips--print',
        ])
    </span>
</span>
