@php
    use App\Services\DeliveryPendingPaymentsReportService;

    $items = $items ?? [];
    $modifier = $modifier ?? '';
@endphp
<span class="dpp-day-chips {{ $modifier }}">
    @foreach ($items as $item)
        @php
            $level = DeliveryPendingPaymentsReportService::dayAgingLevelFor(
                (int) $item['days'],
                (string) ($item['payment_type'] ?? 'cash')
            );
        @endphp
        <span class="dpp-day-chip dpp-day-chip--{{ $level }}">
            <span class="dpp-day-chip-num">{{ $item['days'] }}</span>
            <span class="dpp-day-chip-date">{{ $item['dispatch_date'] }}</span>
            @if (!empty($item['partial_paid']))
                <span class="dpp-day-chip-due">{{ \App\Services\PaymentReceivableService::formatMoney((float) ($item['balance_due'] ?? 0)) }}</span>
            @endif
            @if (!empty($item['product_marks']))
                <span class="dpp-day-chip-mark">{{ $item['product_marks'] }}</span>
            @endif
        </span>
    @endforeach
</span>
