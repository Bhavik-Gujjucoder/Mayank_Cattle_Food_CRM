@php
    $allocation = $allocation ?? null;
@endphp
@if ($allocation && (float) $allocation->amount > 0)
    <div class="sales-credit-panel">
        <div class="sales-credit-head">
            <span class="sales-credit-title"><i class="ti ti-wallet"></i>Credit reserved on this order</span>
            <span class="sales-credit-note">Set aside when the order is created and used on a trip. This is not a bag return.</span>
        </div>
        <div class="sales-credit-metrics">
            <div class="sales-credit-metric"><span>Reserved</span><strong>₹ {{ number_format((float) $allocation->amount, 2) }}</strong></div>
            <div class="sales-credit-metric"><span>Used on trips</span><strong>₹ {{ number_format((float) $allocation->amount_used, 2) }}</strong></div>
            <div class="sales-credit-metric"><span>Pending</span><strong>₹ {{ number_format($allocation->pending(), 2) }}</strong></div>
        </div>
    </div>
@endif
