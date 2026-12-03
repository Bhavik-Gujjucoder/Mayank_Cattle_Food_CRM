@php
    $allocation = $allocation ?? null;
@endphp
@if ($allocation && (float) $allocation->amount > 0)
    <div class="border rounded p-2 mt-3">
        <div class="fw-semibold">Credit reserved on this order</div>
        <div class="small text-muted">This is set aside when the order is created. It is used when the order goes on a trip. It is not a bag return.</div>
        <div class="mt-1">Reserved ₹ {{ number_format((float) $allocation->amount, 2) }}</div>
        <div class="small">Used on trips ₹ {{ number_format((float) $allocation->amount_used, 2) }} · Pending ₹ {{ number_format($allocation->pending(), 2) }}</div>
    </div>
@endif
