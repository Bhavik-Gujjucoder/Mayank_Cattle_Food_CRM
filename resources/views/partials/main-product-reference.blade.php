{{-- Small reference to the order's main product under a sub product. Shows nothing for main product lines. --}}
@php
    $mainReferenceName = app(\App\Services\KgContract::class)->mainProductName($line);
@endphp
@if ($mainReferenceName !== '')
    <small class="text-muted d-block main-product-reference">Main: {{ $mainReferenceName }}</small>
@endif
