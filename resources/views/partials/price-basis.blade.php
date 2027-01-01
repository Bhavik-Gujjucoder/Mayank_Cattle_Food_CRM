@php
    $priceBasisItem = null;
    if (isset($orderItem) && $orderItem instanceof \App\Models\OrderItem) {
        $priceBasisItem = $orderItem;
    } elseif (isset($item) && $item instanceof \App\Models\OrderItem) {
        $priceBasisItem = $item;
    } elseif (isset($line)) {
        $priceBasisItem = $line->orderItem ?? null;
    } elseif (isset($item)) {
        $priceBasisItem = $item->orderItem ?? null;
    }
    $priceBasisLabel = \App\Support\SodaOrderPriceBasis::display($priceBasisItem);
@endphp
@if ($priceBasisLabel !== '')
    <small class="text-muted d-block price-basis-label">Price Basis: {{ $priceBasisLabel }}</small>
@endif
