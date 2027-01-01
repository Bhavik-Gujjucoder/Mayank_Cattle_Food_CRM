@extends('layouts.main')
@section('title')
    {{ $page_title }}
@endsection
@section('content')
    @php
        /* True if ANY item in this order has been (partially or fully) dispatched.
 items.dispatches is already eager-loaded by edit() in the controller.   */
        $orderHasDispatches = $order->items->some(fn($item) => $item->dispatches->sum('no_of_bags') > 0);
        $bookingMode = $order->isRetail() ? 'qty' : $order->bookingMode();
        $lockBookingMode = $orderHasDispatches || $bookingMode === 'mixed';
    @endphp
<style>
    #productTable.order-mode-qty .kg-col { display: none !important; }
    #productTable.order-mode-kg .qty-col { display: none !important; }
    select#dealer_id + .select2-container,
    .product-select + .select2-container,
    .product-select-locked + .select2-container {
        width: 100% !important;
    }
    select#dealer_id.is-invalid + .select2-container .select2-selection,
    .product-select.is-invalid + .select2-container .select2-selection {
        border-color: #dc3545;
    }
</style>
    <form action="{{ route('order.update', $order->id) }}" id="orderForm" method="POST" enctype="multipart/form-data">
        @csrf
        @method('PUT')

        {{-- ══════════════════════════════════════════════════════════════
     CARD 1 — ORDER DETAILS
═══════════════════════════════════════════════════════════════ --}}
        <div class="card mb-3">
            <div class="card-body">

                <p class="form-section-title"><i class="ti ti-file-description me-1"></i>Order Information</p>
                <input type="hidden" name="order_type" value="{{ $order->order_type ?: 'soda' }}">
                <div class="mb-3">
                    <label class="col-form-label d-block">Order Type</label>
                    <span class="fw-semibold">{{ $order->orderTypeLabel() }}</span>
                </div>

                {{-- Dispatch-lock panel — shown only when at least one item is dispatched --}}
                @if ($orderHasDispatches)
                    <div class="oln-panel">
                        <div class="oln-panel-inner">

                            {{-- Icon --}}
                            <div class="oln-icon mt-1">
                                <i class="ti ti-lock-access"></i>
                            </div>

                            {{-- Content: eyebrow → restricted chips → description --}}
                            <div class="oln-content">
                                {{-- <span class="oln-eyebrow">Dispatch Lock Active</span> --}}
                                <p class="oln-desc">
                                    These fields cannot be edited while dispatch history exists for this order.
                                </p>
                                {{-- <span class="oln-eyebrow">These fields cannot be edited while dispatch history exists for
                                    this order.</span> --}}

                                {{-- Restricted field chips — prime position, directly below title --}}
                                <div class="oln-chips-row mt-2">
                                    <span class="oln-chip">
                                        <i class="ti ti-user-x"></i> Broker
                                    </span>
                                    <span class="oln-chip">
                                        <i class="ti ti-rosette-discount-off"></i> Brand
                                    </span>
                                    <span class="oln-chip">
                                        <i class="ti ti-building-off"></i> Dealer
                                    </span>
                                    <span class="oln-chip">
                                        <i class="ti ti-building-off"></i> Product Name
                                    </span>
                                </div>


                            </div>

                        </div>
                    </div>
                @endif

                <div class="row">

                    {{-- Order ID --}}
                    <div class="col-md-4 mb-3">
                        <label class="col-form-label">Order ID</label>
                        <input type="text" name="unique_order_id" id="unique_order_id"
                            value="{{ $order->unique_order_id }}" class="form-control fw-semibold" readonly>
                    </div>

                    {{-- Broker --}}
                    <div class="col-md-4 mb-3 soda-only">
                        <label class="col-form-label">Broker <span class="text-danger">*</span></label>
                        @if ($orderHasDispatches)
                            {{-- Locked: hidden input submits the value; visual select is disabled --}}
                            <input type="hidden" name="broker_id" value="{{ $order->broker_id }}">
                            <select id="broker_id" class="form-select search-select field-dispatch-locked" disabled
                                title="This order has dispatched items — Broker cannot be changed.">
                                @foreach ($brokers as $broker)
                                    @if ($broker->id == $order->broker_id)
                                        <option value="{{ $broker->id }}" selected>{{ $broker->name }}</option>
                                    @endif
                                @endforeach
                            </select>
                        @else
                            <select name="broker_id" id="broker_id" class="form-select search-select"
                                {{ auth()->user()->hasRole('broker') ? 'disabled' : '' }}>
                                <option value="">-- Select Broker --</option>
                                @foreach ($brokers as $broker)
                                    <option value="{{ $broker->id }}"
                                        {{ auth()->user()->hasRole('broker')
                                            ? (auth()->id() == $broker->id
                                                ? 'selected'
                                                : '')
                                            : ($order->broker_id == $broker->id
                                                ? 'selected'
                                                : '') }}>
                                        {{ $broker->name }}
                                    </option>
                                @endforeach
                            </select>
                        @endif
                        <span class="text-danger small broker_id_error">
                            @error('broker_id')
                                {{ $message }}
                            @enderror
                        </span>
                    </div>

                    <div class="col-md-4 mb-3 retail-only" style="display:none;">
                        <label class="col-form-label">Party Name <span class="text-danger">*</span></label>
                        @if ($orderHasDispatches)
                            <input type="hidden" name="party_name" value="{{ $order->party_name }}">
                            <input type="text" class="form-control" value="{{ $order->party_name }}" readonly>
                        @else
                            <input type="text" name="party_name" id="party_name" value="{{ old('party_name', $order->party_name) }}" class="form-control" maxlength="255">
                        @endif
                        <span class="text-danger small party_name_error">@error('party_name'){{ $message }}@enderror</span>
                    </div>

                    {{-- Brand --}}
                    <div class="col-md-4 mb-3">
                        <label class="col-form-label">Brand <span class="text-danger">*</span></label>
                        @if ($orderHasDispatches)
                            <input type="hidden" name="brand_id" value="{{ $order->brand_id }}">
                            <select id="brand_id" class="form-select search-select field-dispatch-locked" disabled
                                title="This order has dispatched items — Brand cannot be changed.">
                                @foreach ($brands as $brand)
                                    @if ($brand->id == $order->brand_id)
                                        <option value="{{ $brand->id }}" selected>{{ $brand->name }}</option>
                                    @endif
                                @endforeach
                            </select>
                        @else
                            <select name="brand_id" id="brand_id" class="form-select search-select">
                                <option value="">-- Select Brand --</option>
                                @foreach ($brands as $brand)
                                    <option value="{{ $brand->id }}"
                                        {{ $order->brand_id == $brand->id ? 'selected' : '' }}>
                                        {{ $brand->name }}
                                    </option>
                                @endforeach
                            </select>
                        @endif
                        <span class="text-danger small brand_id_error">
                            @error('brand_id')
                                {{ $message }}
                            @enderror
                        </span>
                    </div>

                    {{-- Dealer (pre-loaded for current broker + brand) --}}
                    <div class="col-md-4 mb-3 soda-only">
                        <label class="col-form-label">Dealer <span class="text-danger">*</span></label>
                        @if ($orderHasDispatches)
                            <input type="hidden" name="dealer_id" value="{{ $order->dealer_id }}">
                            <select id="dealer_id" class="form-select search-select field-dispatch-locked" disabled
                                title="This order has dispatched items — Dealer cannot be changed.">
                                @foreach ($dealers as $dealer)
                                    @if ($dealer->id == $order->dealer_id)
                                        <option value="{{ $dealer->id }}" selected>
                                            {{ $dealer->user?->name ?? $dealer->firm_shop_name }}
                                            @if ($dealer->city?->city_name)
                                                — {{ $dealer->city->city_name }}
                                            @endif
                                        </option>
                                    @endif
                                @endforeach
                            </select>
                        @else
                            <select name="dealer_id" id="dealer_id" class="form-select search-select">
                                <option value="">-- Select Dealer --</option>
                                @foreach ($dealers as $dealer)
                                    <option value="{{ $dealer->id }}" data-address="{{ $dealer->firm_shop_address }}"
                                        {{ $order->dealer_id == $dealer->id ? 'selected' : '' }}>
                                        {{ $dealer->user?->name ?? $dealer->firm_shop_name }}
                                        @if ($dealer->city?->city_name)
                                            — {{ $dealer->city->city_name }}
                                        @endif
                                    </option>
                                @endforeach
                            </select>
                            <small class="dealer-address-hint text-muted">
                                Change broker &amp; brand to reload dealers.
                            </small>
                        @endif
                        <span class="text-danger small dealer_id_error">
                            @error('dealer_id')
                                {{ $message }}
                            @enderror
                        </span>
                    </div>

                    {{-- Order Date --}}
                    <div class="col-md-4 mb-3">
                        <label class="col-form-label">Order Date <span class="text-danger">*</span></label>
                        <div class="icon-form">
                            <span class="form-icon"><i class="ti ti-calendar-check"></i></span>
                            <input type="text" name="order_date" id="order_date"
                                value="{{ $order->order_date?->format('Y-m-d') }}" class="form-control flatpickr"
                                placeholder="DD-MM-YYYY" autocomplete="off">
                        </div>
                        <span class="text-danger small order_date_error">
                            @error('order_date')
                                {{ $message }}
                            @enderror
                        </span>
                    </div>

                    {{-- Delivery Address --}}
                    <div class="col-md-4 mb-3 soda-only">
                        <label class="col-form-label">
                            Delivery Address <span class="text-danger">*</span>
                            <small class="text-muted fw-normal ms-1">(auto-fills on dealer selection)</small>
                        </label>
                        <textarea name="delivery_address" id="delivery_address" rows="2" class="form-control"
                            placeholder="Select a dealer to auto-populate delivery address">{{ $order->delivery_address }}</textarea>
                        <span class="text-danger small delivery_address_error">
                            @error('delivery_address')
                                {{ $message }}
                            @enderror
                        </span>
                    </div>

                    <div class="col-md-4 mb-3 retail-only" style="display:none;">
                        <label class="col-form-label">Note</label>
                        <textarea name="note" id="order_note" rows="2" class="form-control" maxlength="2000">{{ old('note', $order->note) }}</textarea>
                    </div>

                </div>{{-- /row --}}
            </div>
        </div>

        {{-- ══════════════════════════════════════════════════════════════
     CARD 2 — PRODUCT ITEMS
═══════════════════════════════════════════════════════════════ --}}
        <div class="card mb-3">
            <div class="card-body">

                <p class="form-section-title"><i class="ti ti-packages me-1"></i>Product Items</p>

                @unless ($order->isRetail())
                    <div class="mb-3" id="productItemModeWrap">
                        <label class="col-form-label d-block">Product Item <span class="text-danger">*</span></label>
                        @if ($bookingMode === 'mixed')
                            <input type="hidden" name="product_item_mode" value="">
                            <div class="fw-semibold">Mixed QTY and Contract KG</div>
                            <small class="text-muted d-block">This older order keeps both columns so its existing lines can still be edited.</small>
                        @else
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" name="product_item_mode" id="productItemQty" value="qty"
                                    {{ old('product_item_mode', $bookingMode) !== 'kg' ? 'checked' : '' }}
                                    {{ $lockBookingMode ? 'disabled' : '' }}>
                                <label class="form-check-label" for="productItemQty">QTY</label>
                            </div>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" name="product_item_mode" id="productItemKg" value="kg"
                                    {{ old('product_item_mode', $bookingMode) === 'kg' ? 'checked' : '' }}
                                    {{ $lockBookingMode ? 'disabled' : '' }}>
                                <label class="form-check-label" for="productItemKg">Contract KG</label>
                            </div>
                            @if ($lockBookingMode)
                                <input type="hidden" name="product_item_mode" value="{{ $bookingMode }}">
                                <small class="text-muted d-block">Product Item cannot be changed after dispatch.</small>
                            @else
                                <small class="text-muted d-block">Every product on this order uses the same option.</small>
                            @endif
                        @endif
                        <span class="text-danger small product_item_mode_error">@error('product_item_mode'){{ $message }}@enderror</span>
                    </div>
                @endunless

                {{-- Server-side dispatch validation errors (safety-net, normally caught by JS) --}}
                @if ($errors->has('product_id') || $errors->has('qty'))
                    <div class="alert alert-danger alert-dismissible fade show mb-3 py-2">
                        <i class="ti ti-alert-circle me-1"></i>
                        @error('product_id')
                            <span>{{ $message }}</span>
                        @enderror
                        @error('qty')
                            <span>{{ $message }}</span>
                        @enderror
                        <button type="button" class="btn-close py-2" data-bs-dismiss="alert"></button>
                    </div>
                @endif

                <div class="table-responsive">
                    <table class="table table-bordered order-product-table order-mode-{{ $bookingMode === 'kg' ? 'kg' : ($bookingMode === 'mixed' ? 'mixed' : 'qty') }}" id="productTable">
                        <thead>
                            <tr>
                                <th style="width:50px;">S.No</th>
                                <th style="min-width:200px;">Product Name <span class="text-danger">*</span></th>
                                <th style="width:100px;" class="qty-col">QTY <span class="text-danger">*</span></th>
                                @unless ($order->isRetail())
                                    <th style="width:130px;" class="kg-col">Contract KG</th>
                                @endunless
                                <th style="width:160px;">Unit Price <span class="text-danger">*</span></th>
                                @unless ($order->isRetail())
                                    <th style="width:140px;" class="kg-col">Price Basis <span class="text-danger">*</span></th>
                                @endunless
                                <th style="width:140px;" class="d-none">Total Price</th>
                                <th style="width:130px;" class="text-center">Action</th>
                            </tr>
                        </thead>
                        <tbody id="productTableBody">

                            @foreach ($order->items as $index => $item)
                                @php $itemDispatchedQty = (int) $item->dispatches->sum('no_of_bags'); @endphp
                                <tr class="product-row" data-dispatched-qty="{{ $itemDispatchedQty }}"
                                    data-ordered-qty="{{ (int) $item->qty }}"
                                    data-product-name="{{ e($item->product?->name ?? '') }}"
                                    data-product-unit="{{ e($item->product?->unit ?? 'Bag') }}">
                                    <td class="row-index text-center fw-semibold">
                                        {{ $index + 1 }}
                                        {{-- Carries the existing order_item ID so the controller
                                 can update this record instead of deleting it --}}
                                        <input type="hidden" name="item_id[]" value="{{ $item->id }}">
                                    </td>

                                    <td>
                                        @if ($itemDispatchedQty > 0)
                                            {{-- Product is locked — hidden input carries the value; visual select is disabled --}}
                                            <input type="hidden" name="product_id[]" value="{{ $item->product_id }}">
                                            <select class="form-select product-select-locked" style="min-width:180px;"
                                                disabled tabindex="-1"
                                                title="This product item is already dispatched, so the product cannot be changed.">
                                                @foreach ($products as $product)
                                                    @if ($product->id == $item->product_id)
                                                        <option value="{{ $product->id }}" selected>
                                                            {{ $product->name }} ({{ $product->unit }})
                                                        </option>
                                                    @endif
                                                @endforeach
                                            </select>
                                            <small class="d-block mt-1" style="color:#888; font-size:0.78rem;">
                                                <i class="ti ti-lock me-1" style="color:#e6a817;"></i>Product locked —
                                                already dispatched.
                                            </small>
                                        @else
                                            <select name="product_id[]" class="form-select product-select"
                                                style="min-width:180px;">
                                                <option value="">-- Select Product --</option>
                                                @foreach ($products as $product)
                                                    <option value="{{ $product->id }}" data-unit="{{ $product->unit }}"
                                                        data-brand="{{ $product->brand_id }}"
                                                        data-price="{{ $product->price }}"
                                                        {{ $item->product_id == $product->id ? 'selected' : '' }}>
                                                        {{ $product->name }} ({{ $product->unit }})
                                                    </option>
                                                @endforeach
                                            </select>
                                        @endif
                                    </td>

                                    <td class="qty-col">
                                        <input type="number" name="qty[]" class="form-control qty-field"
                                            value="{{ $item->qty }}" placeholder="0" min="0" step="1">
                                        @if ($itemDispatchedQty > 0)
                                            <small class="dispatched-qty-hint text-muted d-block mt-1">
                                                <i class="ti ti-truck me-1" style="color:#3d5dd4;"></i>Dispatched:
                                                <strong>{{ \App\Support\ProductUnit::formatWithUnit($itemDispatchedQty, $item->product?->unit) }}</strong> — min qty allowed.
                                            </small>
                                        @endif
                                        <span class="qty-min-error text-danger small d-block mt-1"
                                            style="display:none;"></span>
                                    </td>

                                    @unless ($order->isRetail())
                                        <td class="kg-col">
                                            <input type="number" name="contract_qty_kg[]" class="form-control kg-field"
                                                value="{{ $item->contract_qty_kg }}" placeholder="0" min="0" step="0.01">
                                        </td>
                                    @endunless

                                    <td>
                                        <input type="number" name="price[]" class="form-control price-field"
                                            value="{{ $item->unit_price }}" placeholder="0.00" min="0"
                                            step="0.01">
                                        <small class="last-price-hint">
                                            Last unit price: <span class="last-price-val">—</span>
                                        </small>
                                    </td>

                                    @unless ($order->isRetail())
                                        <td class="kg-col">
                                            @include('order_management.partials.price-basis-select', ['selected' => old('price_basis.'.$index, $item->price_basis)])
                                        </td>
                                    @endunless

                                    <td class="d-none">
                                        <input type="number" name="total[]" class="form-control total-field"
                                            value="{{ $item->total_price }}" placeholder="0.00" readonly>
                                    </td>

                                    <td class="text-center row-actions">
                                        <button type="button" class="btn btn-primary btn-sm" id="addRowBtn">
                                            <i class="ti ti-plus me-1"></i>Add New
                                        </button>
                                        <button type="button" class="btn-remove-row remove-row-btn" title="Remove row"
                                            style="display:none;">
                                            <i class="ti ti-trash"></i>
                                        </button>
                                    </td>
                                </tr>
                                <tr class="product-row-error" style="display:none;">
                                    <td colspan="{{ $order->isRetail() ? 6 : 8 }}" class="pt-0 pb-2 border-top-0">
                                        <small class="text-danger">
                                            <i class="ti ti-alert-circle me-1"></i>All fields are required.
                                        </small>
                                    </td>
                                </tr>
                            @endforeach

                        </tbody>
                    </table>
                </div>

                <div id="productRowError" class="text-danger small mt-1" style="display:none;">
                    Please fill all required fields in each product row.
                </div>

            </div>
        </div>

        {{-- ── Product row template (for JS-added rows) ── --}}
        <template id="productRowTpl">
            <tr class="product-row" data-dispatched-qty="0" data-ordered-qty="0" data-product-name="">
                <td class="row-index text-center fw-semibold">
                    {{-- Empty item_id = new row, will be inserted not updated --}}
                    <input type="hidden" name="item_id[]" value="">
                </td>
                <td>
                    <select name="product_id[]" class="form-select product-select" style="min-width:180px;">
                        <option value="">-- Select Product --</option>
                        @foreach ($products as $product)
                            <option value="{{ $product->id }}" data-unit="{{ $product->unit }}"
                                data-brand="{{ $product->brand_id }}" data-price="{{ $product->price }}">
                                {{ $product->name }} ({{ $product->unit }})
                            </option>
                        @endforeach
                    </select>
                </td>
                <td class="qty-col">
                    <input type="number" name="qty[]" class="form-control qty-field" placeholder="0" min="0"
                        step="1">
                    {{-- error span present in template so JS can find it consistently --}}
                    <span class="qty-min-error text-danger small d-block mt-1" style="display:none;"></span>
                </td>
                @unless ($order->isRetail())
                    <td class="kg-col">
                        <input type="number" name="contract_qty_kg[]" class="form-control kg-field"
                            placeholder="0" min="0" step="0.01">
                    </td>
                @endunless
                <td>
                    <input type="number" name="price[]" class="form-control price-field" placeholder="0.00"
                        min="0" step="0.01">
                    <small class="last-price-hint">
                        Last unit price: <span class="last-price-val">—</span>
                    </small>
                </td>
                @unless ($order->isRetail())
                    <td class="kg-col">
                        @include('order_management.partials.price-basis-select')
                    </td>
                @endunless
                <td class="d-none">
                    <input type="number" name="total[]" class="form-control total-field" placeholder="0.00" readonly>
                </td>
                <td class="text-center row-actions">
                    <button type="button" class="btn btn-primary btn-sm" id="addRowBtn">
                        <i class="ti ti-plus me-1"></i>Add New
                    </button>
                    <button type="button" class="btn-remove-row remove-row-btn" title="Remove row"
                        style="display:none;">
                        <i class="ti ti-trash"></i>
                    </button>
                </td>
            </tr>
            <tr class="product-row-error" style="display:none;">
                <td colspan="{{ $order->isRetail() ? 6 : 8 }}" class="pt-0 pb-2 border-top-0">
                    <small class="text-danger">
                        <i class="ti ti-alert-circle me-1"></i>All fields are required.
                    </small>
                </td>
            </tr>
        </template>

        {{-- ══════════════════════════════════════════════════════════════
     CARD 3 — TOTALS + PAYMENT STATUS
═══════════════════════════════════════════════════════════════ --}}
        <div class="card mb-3">
            <div class="card-body">
                <div class="row align-items-start">

                    {{-- Payment Status --}}
                    <div class="col-md-6">
                        <p class="form-section-title"><i class="ti ti-credit-card me-1"></i>Payment Status</p>

                        <div class="mb-3" style="max-width:260px;">
                            <label class="col-form-label">Payment Type <span class="text-danger">*</span></label>
                            @if ($orderHasDispatches)
                                <input type="hidden" name="payment_type" value="{{ $order->payment_type }}">
                                <select id="payment_type" class="form-select field-dispatch-locked" disabled
                                    title="This order has dispatched items — Payment Type cannot be changed.">
                                    <option value="cash" {{ $order->payment_type === 'cash' ? 'selected' : '' }}>Cash</option>
                                    <option value="credit" {{ $order->payment_type === 'credit' ? 'selected' : '' }}>Credit</option>
                                </select>
                            @else
                                <select name="payment_type" id="payment_type"
                                    class="form-select @error('payment_type') is-invalid @enderror">
                                    <option value="cash" {{ old('payment_type', $order->payment_type) === 'cash' ? 'selected' : '' }}>Cash</option>
                                    <option value="credit" {{ old('payment_type', $order->payment_type) === 'credit' ? 'selected' : '' }}>Credit</option>
                                </select>
                            @endif
                            <span class="text-danger small payment_type_error">
                                @error('payment_type'){{ $message }}@enderror
                            </span>
                        </div>

                        <div class="payment-status-group mb-3">
                            <div class="form-check">
                                <input class="form-check-input payment-status-radio" type="radio" name="payment_status"
                                    id="ps_unpaid" value="unpaid"
                                    {{ $order->payment_status === 'unpaid' ? 'checked' : '' }}>
                                <label class="form-check-label" for="ps_unpaid">Unpaid</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input payment-status-radio" type="radio" name="payment_status"
                                    id="ps_paid" value="paid"
                                    {{ $order->payment_status === 'paid' ? 'checked' : '' }}>
                                <label class="form-check-label" for="ps_paid">Paid</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input payment-status-radio" type="radio" name="payment_status"
                                    id="ps_partial" value="partial"
                                    {{ $order->payment_status === 'partial' ? 'checked' : '' }}>
                                <label class="form-check-label" for="ps_partial">Partial Payment</label>
                            </div>
                        </div>

                        <div class="partial-amount-wrap"
                            style="{{ $order->payment_status === 'partial' ? '' : 'display:none;' }}">
                            <label class="col-form-label">Paid Amount <span class="text-danger">*</span></label>
                            <div class="input-group" style="max-width:260px;">
                                <span class="input-group-text">₹</span>
                                <input type="number" name="partial_paid_amount" id="partial_paid_amount"
                                    value="{{ $order->partial_paid_amount }}" class="form-control" placeholder="0.00"
                                    min="0" step="0.01">
                            </div>
                            <span class="text-danger small partial_paid_amount_error">
                                @error('partial_paid_amount')
                                    {{ $message }}
                                @enderror
                            </span>
                        </div>
                    </div>

                    {{-- Order Totals — display hidden, calculations still run via JS --}}
                    <div class="col-md-6">
                        {{-- Section title hidden --}}
                        <p class="form-section-title text-end d-none"><i class="ti ti-calculator me-1"></i>Order Summary
                        </p>

                        {{-- Totals display hidden — spans still updated by calculateTotals() --}}
                        <div class="totals-box ms-auto d-none" style="max-width:360px;">
                            <div class="totals-row">
                                <span class="totals-label">Sub Total</span>
                                <span class="totals-value">
                                    ₹ <span id="display_subtotal">0.00</span>
                                </span>
                            </div>
                            <div class="totals-row totals-grand d-flex justify-content-between align-items-center">
                                <span class="totals-label-grand">Grand Total</span>
                                <span class="totals-value-grand">
                                    ₹ <span id="display_grand_total">0.00</span>
                                </span>
                            </div>
                        </div>

                        {{-- Hidden fields for submission — always submitted regardless of visibility --}}
                        <input type="hidden" name="total_order_amount" id="total_order_amount">
                        <input type="hidden" name="grand_total" id="grand_total">
                    </div>

                </div>{{-- /row --}}
            </div>
        </div>

        {{-- ── Action Buttons ───────────────────────────────────────── --}}
        <div class="d-flex align-items-center justify-content-end gap-2 mb-4">
            <a href="{{ route('order.index') }}" class="btn btn-light px-4">Cancel</a>
            <button type="button" class="btn btn-primary px-5" id="submitOrderBtn">
                {{-- <i class="ti ti-check me-1"></i> --}}
                Update Order
            </button>
        </div>

    </form>
@endsection
@section('script')
    <script>
        $(document).ready(function() {

            /* ── Flatpickr on date fields ────────────────────────────── */
            flatpickr('.flatpickr', {
                dateFormat: 'Y-m-d',
                altInput: true,
                altFormat: 'd-m-Y',
                allowInput: true
            });

            /* ── Select2 on dropdowns ────────────────────────────────── */
            $('#broker_id, #brand_id').select2({
                width: '100%'
            });

            function productSearchMatcher(params, data) {
                if (data.element && data.element.disabled) {
                    return null;
                }
                if ($.trim(params.term || '') === '') {
                    return data;
                }
                if (typeof data.text === 'undefined') {
                    return null;
                }
                if (data.text.toUpperCase().indexOf(params.term.toUpperCase()) > -1) {
                    return data;
                }
                return null;
            }

            function initOrderSearchSelect($el, matcher) {
                if (!$el || !$el.length || typeof $.fn.select2 !== 'function') {
                    return;
                }
                $el.filter('select').each(function() {
                    var $select = $(this);
                    if ($select.hasClass('select2-hidden-accessible')) {
                        return;
                    }
                    var options = {
                        width: '100%',
                        dropdownParent: $(document.body),
                        minimumResultsForSearch: 0
                    };
                    if (matcher) {
                        options.matcher = matcher;
                    }
                    $select.select2(options);
                });
            }

            function refreshOrderSearchSelect($el) {
                if ($el && $el.length && $el.hasClass('select2-hidden-accessible')) {
                    $el.trigger('change.select2');
                }
            }

            function destroyOrderSearchSelect($el) {
                if (!$el || !$el.length) {
                    return;
                }
                $el.filter('select').each(function() {
                    var $select = $(this);
                    if ($select.hasClass('select2-hidden-accessible')) {
                        $select.select2('destroy');
                    }
                });
            }

            initOrderSearchSelect($('select#dealer_id'));
            initOrderSearchSelect($('#productTableBody .product-select, #productTableBody .product-select-locked'), productSearchMatcher);

            /* ── Dealer dropdown: reload via AJAX when broker/brand change ─ */
            function loadDealers() {
                var brokerId = $('#broker_id').val();
                var brandId = $('#brand_id').val();

                $('#dealer_id').val('').prop('disabled', true);
                refreshOrderSearchSelect($('select#dealer_id'));
                $('#delivery_address').val('');

                if (!brokerId || !brandId) {
                    $('.dealer-address-hint').text('Select broker & brand first to load dealers.');
                    return;
                }

                $('.dealer-address-hint').text('Loading dealers…');

                $.get('{{ route('get.dealers') }}', {
                    broker_id: brokerId,
                    brand_id: brandId
                }, function(dealers) {
                    var $select = $('#dealer_id');
                    $select.find('option:not(:first)').remove();

                    if (dealers.length === 0) {
                        refreshOrderSearchSelect($('select#dealer_id'));
                        $('.dealer-address-hint').text('No dealers found for the selected broker & brand.');
                        return;
                    }

                    $.each(dealers, function(i, dealer) {
                        $select.append(
                            $('<option>', {
                                value: dealer.id,
                                text: dealer.name + (dealer.city_name ? ' — ' + dealer.city_name : ''),
                            }).data('address', dealer.firm_shop_address)
                        );
                    });

                    $select.prop('disabled', false);
                    refreshOrderSearchSelect($('select#dealer_id'));
                    $('.dealer-address-hint').text('Select a dealer to auto-fill delivery address.');
                }).fail(function() {
                    $('.dealer-address-hint').text('Failed to load dealers. Please try again.');
                });
            }

            $('#broker_id, #brand_id').on('change', function() {
                loadDealers();
                filterProductsByBrand(null, false); // non-silent: reset invalid selections
            });

            /* ── Auto-fill delivery address when dealer is selected ──── */
            $(document).on('change', '#dealer_id', function() {
                var address = $('option:selected', this).data('address') || '';
                if (address) $('#delivery_address').val(address);

                /* Refresh last unit price hint for every product row */
                var dealerId = $(this).val();
                $('#productTableBody .product-row').each(function() {
                    var $row = $(this);
                    var productId = $row.find('.product-select').val();
                    fetchLastPrice($row, productId, dealerId);
                });
            });

            /* ── Fetch and display the dealer's last unit price for a product ─
               Hits the AJAX endpoint and updates the hint span in the row.   */
            function fetchLastPrice($row, productId, dealerId) {
                var $hint = $row.find('.last-price-val');
                if (!productId || !dealerId) {
                    $hint.text('—');
                    return;
                }
                $.get('{{ route('order.lastItemPrice') }}', {
                    product_id: productId,
                    dealer_id: dealerId
                }, function(res) {
                    $hint.text(res.price ? '₹ ' + res.price : '—');
                }).fail(function() {
                    $hint.text('—');
                });
            }

            /* ── Filter product options by selected brand ─────────────────
               silent = true  → only show/hide options, never reset the value
                                (used on initial page load to preserve pre-filled data)
               silent = false → also reset + trigger change when selected option
                                is now hidden (used when user changes brand)        */
            function filterProductsByBrand($target, silent) {
                var brandId = $('#brand_id').val();
                var $selects = $target ? $target : $('#productTableBody .product-select');

                $selects.each(function() {
                    var $select = $(this);
                    var currentVal = $select.val();

                    $select.find('option').each(function() {
                        var optBrand = $(this).data('brand');
                        if (!$(this).val()) return;
                        var allowed = !brandId || String(optBrand) === String(brandId);
                        $(this).prop('disabled', !allowed);
                        if (allowed) {
                            $(this).show();
                        } else {
                            $(this).hide();
                        }
                    });

                    /* Only reset the selection when not in silent (initial-load) mode */
                    if (!silent && currentVal &&
                        $select.find('option[value="' + currentVal + '"]:not(:disabled)').length === 0) {
                        $select.val('').trigger('change');
                    } else {
                        refreshOrderSearchSelect($select);
                    }
                });
            }

            /* ── Sync Add New / Remove button visibility ─────────────── */
            function updateRowButtons() {
                var $rows = $('#productTableBody .product-row');
                var count = $rows.length;

                $rows.find('#addRowBtn').hide();
                $rows.last().find('#addRowBtn').show();

                if (count > 1) {
                    $rows.find('.remove-row-btn').show();
                } else {
                    $rows.find('.remove-row-btn').hide();
                }
            }

            /* ── Add new product row ─────────────────────────────────── */
            $(document).on('click', '#addRowBtn', function() {
                var tplNode = document.getElementById('productRowTpl');
                var $nodes = $(tplNode.content.cloneNode(true).children);

                $('#productTableBody').append($nodes);
                updateRowButtons();
                reindexRows();

                var $newRow = $('#productTableBody .product-row:last');
                initOrderSearchSelect($newRow.find('.product-select'), productSearchMatcher);
                filterProductsByBrand($newRow.find('.product-select'), false);
                applyProductItemMode(false);
                $newRow[0].scrollIntoView({
                    behavior: 'smooth',
                    block: 'nearest'
                });
            });

            /* ── Remove product row ──────────────────────────────────── */
            $(document).on('click', '.remove-row-btn', function() {
                var $row = $(this).closest('tr.product-row');
                var dispatchedQty = parseInt($row.data('dispatched-qty')) || 0;

                /* Block removal of any item that has been dispatched */
                if (dispatchedQty > 0) {
                    var productName = $row.data('product-name') || '—';
                    var productUnit = $row.data('product-unit') || 'Bag';
                    var orderedQty = parseInt($row.data('ordered-qty')) || 0;
                    var remainingQty = Math.max(0, orderedQty - dispatchedQty);

                    var dispatchPct = orderedQty > 0 ? Math.round((dispatchedQty / orderedQty) * 100) : 100;
                    var remainColor = remainingQty > 0 ? '#e6a817' : '#28a745';
                    var remainLabel = remainingQty > 0 ? 'Pending' : 'Fully Dispatched';

                    var popupHtml =
                        /* ── Alert bar ── */
                        '<div class="cr-alert-bar">' +
                        '<span class="cr-alert-icon"><i class="ti ti-ban"></i></span>' +
                        '<div>' +
                        '<div class="cr-alert-title">Cannot Remove Product Item</div>' +
                        '<div class="cr-alert-sub">This item has dispatch history and is protected from removal.</div>' +
                        '</div>' +
                        '</div>' +

                        /* ── Product name chip ── */
                        '<div class="cr-product-chip">' +
                        '<i class="ti ti-box me-2" style="color:#3d5dd4;font-size:1rem;"></i>' +
                        '<span class="cr-product-name">' + productName + ' (' + productUnit + ')</span>' +
                        '</div>' +

                        /* ── Stat cards ── */
                        '<div class="cr-stat-row">' +
                        '<div class="cr-stat-card">' +
                        '<div class="cr-stat-value">' + orderedQty + '</div>' +
                        '<div class="cr-stat-label">Ordered</div>' +
                        '</div>' +
                        '<div class="cr-stat-card cr-stat-dispatched">' +
                        '<div class="cr-stat-value" style="color:#3d5dd4;">' + dispatchedQty + '</div>' +
                        '<div class="cr-stat-label">Dispatched</div>' +
                        '</div>' +
                        '<div class="cr-stat-card">' +
                        '<div class="cr-stat-value" style="color:' + remainColor + ';">' + remainingQty +
                        '</div>' +
                        '<div class="cr-stat-label">' + remainLabel + '</div>' +
                        '</div>' +
                        '</div>' +

                        /* ── Progress bar ── */
                        '<div class="cr-prog-wrap">' +
                        '<div class="cr-prog-bar">' +
                        '<div class="cr-prog-fill" style="width:' + dispatchPct + '%;"></div>' +
                        '</div>' +
                        '<div class="cr-prog-label">' +
                        '<span>' + dispatchPct + '% dispatched</span>' +
                        '<span>' + productUnit + ': ' + dispatchedQty + ' / ' + orderedQty + '</span>' +
                        '</div>' +
                        '</div>' +

                        /* ── Footer note ── */
                        '<p class="cr-footer-note">' +
                        '<i class="ti ti-info-circle me-1"></i>' +
                        'To remove this item, first reverse or cancel all associated dispatches.' +
                        '</p>';

                    Swal.fire({
                        html: popupHtml,
                        showConfirmButton: true,
                        confirmButtonText: '<i class="ti ti-check me-1"></i> Got it',
                        width: 480,
                        padding: '0',
                        customClass: {
                            popup: 'my-custom-popup cr-popup',
                            htmlContainer: 'cr-html-container',
                            confirmButton: 'btn cr-confirm-btn px-4',
                            actions: 'cr-actions',
                        },
                        buttonsStyling: false,
                    });
                    return; /* stop — do not remove the row */
                }

                /* No dispatch — safe to remove */
                destroyOrderSearchSelect($row.find('.product-select'));
                $row.next('.product-row-error').remove();
                $row.remove();
                reindexRows();
                updateRowButtons();
                calculateTotals();
            });

            function reindexRows() {
                $('#productTableBody .product-row').each(function(i) {
                    var $cell = $(this).find('.row-index');
                    /*
                     * jQuery .text() sets element.textContent, which destroys ALL
                     * child nodes — including the hidden item_id input inside this
                     * cell. Detach it first, update the label, then re-attach so
                     * the item_id[] array is never lost on add/remove operations.
                     */
                    var $hidden = $cell.find('input[type="hidden"]').detach();
                    $cell.text(i + 1);
                    if ($hidden.length) {
                        $cell.append($hidden);
                    }
                });
            }

            /* ── Auto-fill Unit Price when product is selected ──────── */
            $(document).on('change', '.product-select', function() {
                var $row = $(this).closest('tr');
                var $selected = $(this).find(':selected');
                var price = parseFloat($selected.data('price')) || 0;
                var unit = $selected.data('unit') || '';

                if (unit) {
                    $row.data('product-unit', unit);
                }

                $(this).removeClass('is-invalid');
                if (!$row.find('.is-invalid').length) {
                    $row.next('.product-row-error').hide();
                }

                $row.find('.price-field').val(price > 0 ? price.toFixed(2) : '');

                $row.find('.total-field').val(rowLineAmount($row, price).toFixed(2));

                calculateTotals();

                /* Show the dealer's last unit price for this product */
                fetchLastPrice($row, $(this).val(), $('#dealer_id').val());
            });

            /* ── Recalculate row total on qty / price change ─────────── */
            $(document).on('input', '.qty-field, .price-field, .kg-field', function() {
                var $row = $(this).closest('tr.product-row');
                var qty = parseFloat($row.find('.qty-field').val()) || 0;
                var price = parseFloat($row.find('.price-field').val()) || 0;
                $row.find('.total-field').val(rowLineAmount($row, price).toFixed(2));
                calculateTotals();

                $(this).removeClass('is-invalid');
                if (!$row.find('.is-invalid').length) {
                    $row.next('.product-row-error').hide();
                }

                /* ── Dispatched-qty minimum check (qty field only) ──────── */
                if ($(this).hasClass('qty-field')) {
                    var dispatchedQty = parseInt($row.data('dispatched-qty')) || 0;
                    var $err = $row.find('.qty-min-error');
                    if (dispatchedQty > 0 && qty < dispatchedQty) {
                        $(this).addClass('is-invalid');
                        $err.text(
                            'Quantity cannot be less than already dispatched qty (' + dispatchedQty +
                            ').'
                        ).show();
                    } else {
                        $err.hide().text('');
                    }
                }
            });

            /* ── Total calculation ───────────────────────────────────── */
            function currentProductItemMode() {
                if ($('input[name="order_type"]').val() === 'retail') {
                    return 'qty';
                }
                if ($('#productTable').hasClass('order-mode-mixed') && !$('input[name="product_item_mode"]:checked').length) {
                    return 'mixed';
                }

                return $('input[name="product_item_mode"]:checked').val() === 'kg' ? 'kg' : 'qty';
            }

            function applyProductItemMode(resetFields) {
                var retail = $('input[name="order_type"]').val() === 'retail';
                var mode = currentProductItemMode();
                $('#productTable')
                    .toggleClass('order-mode-kg', mode === 'kg')
                    .toggleClass('order-mode-qty', mode === 'qty')
                    .toggleClass('order-mode-mixed', mode === 'mixed');
                if (retail || mode === 'qty') {
                    $('#productTable .qty-col').show();
                    $('#productTable .kg-col').hide();
                } else if (mode === 'kg') {
                    $('#productTable .qty-col').hide();
                    $('#productTable .kg-col').show();
                } else {
                    $('#productTable .qty-col').show();
                    $('#productTable .kg-col').show();
                }
                if (resetFields && mode === 'kg') {
                    $('#productTableBody .qty-field').val(0);
                }
                if (resetFields && mode === 'qty') {
                    $('#productTableBody .kg-field').val('');
                }
                calculateTotals();
            }

            function rowBillQty($row) {
                var mode = currentProductItemMode();
                if (mode === 'kg') {
                    return parseFloat($row.find('.kg-field').val()) || 0;
                }
                if (mode === 'mixed') {
                    var kg = parseFloat($row.find('.kg-field').val());
                    if (!isNaN(kg) && kg > 0) {
                        return kg;
                    }
                }

                return parseFloat($row.find('.qty-field').val()) || 0;
            }

            function rowLineAmount($row, price) {
                return rowBillQty($row) * (parseFloat(price) || 0);
            }

            function calculateTotals() {
                var subtotal = 0;
                $('#productTableBody .product-row').each(function() {
                    var price = parseFloat($(this).find('.price-field').val()) || 0;
                    subtotal += rowLineAmount($(this), price);
                });

                $('#display_subtotal').text(subtotal.toFixed(2));
                $('#display_grand_total').text(subtotal.toFixed(2));
                $('#total_order_amount').val(subtotal.toFixed(2));
                $('#grand_total').val(subtotal.toFixed(2));
            }

            /* ── Payment status: show / hide partial amount field ─────── */
            $(document).on('change', '.payment-status-radio', function() {
                if ($(this).val() === 'partial') {
                    $('.partial-amount-wrap').show();
                } else {
                    $('.partial-amount-wrap').hide();
                    $('#partial_paid_amount').val('');
                }
            });

            /* ════════════════════════════════════════════════════════════
               FORM VALIDATION
            ════════════════════════════════════════════════════════════ */

            function clearValidationErrors() {
                $('[class$="_error"]').text('');
                $('.is-invalid').removeClass('is-invalid');
                $('.product-row-error').hide();
                $('.qty-min-error').hide().text('');
            }

            function showFieldError(fieldName, message) {
                $('.' + fieldName + '_error').text(message);
                $('[name="' + fieldName + '"]').addClass('is-invalid');
            }

            function validateForm() {
                clearValidationErrors();
                var isValid = true;

                var retailOrder = $('input[name="order_type"]').val() === 'retail';

                if (!retailOrder && !$('#broker_id').val()) {
                    showFieldError('broker_id', 'Please select a broker.');
                    isValid = false;
                }
                if (retailOrder && !$.trim($('#party_name').val() || $('input[name="party_name"]').val())) {
                    showFieldError('party_name', 'Party name is required.');
                    isValid = false;
                }
                if (!$('#brand_id').val()) {
                    showFieldError('brand_id', 'Please select a brand.');
                    isValid = false;
                }
                if (!retailOrder && !$('#dealer_id').val()) {
                    showFieldError('dealer_id', 'Please select a dealer.');
                    isValid = false;
                }
                if (!$.trim($('#order_date').val())) {
                    showFieldError('order_date', 'Please select an order date.');
                    isValid = false;
                }
                if (!retailOrder && !$.trim($('#delivery_address').val())) {
                    showFieldError('delivery_address', 'Delivery address is required.');
                    isValid = false;
                }

                $('#productTableBody .product-row').each(function() {
                    var $row = $(this);
                    /* For dispatched rows the product <select> is disabled and uses class
                       'product-select-locked'; the actual value lives in a hidden input.
                       Check both so locked rows don't trigger a false "required" error. */
                    var pid = $row.find('.product-select').val()
                           || $row.find('input[name="product_id[]"]').val();
                    var qty = $.trim($row.find('.qty-field').val());
                    var kg = $.trim($row.find('.kg-field').val());
                    var price = $.trim($row.find('.price-field').val());
                    var mode = currentProductItemMode();
                    var kgOk = kg !== '' && parseFloat(kg) > 0;
                    var qtyOk = mode === 'kg'
                        ? kgOk
                        : (mode === 'mixed' ? (kgOk || (qty !== '' && parseInt(qty, 10) >= 1)) : (qty !== '' && parseInt(qty, 10) >= 1));
                    var needsBasis = !retailOrder && (mode === 'kg' || (mode === 'mixed' && kgOk));
                    var basisOk = !needsBasis || $.trim($row.find('.price-basis-field').val()) !== '';

                    if (!pid || !qtyOk || !price || !basisOk) {
                        if (!pid) {
                            /* Only mark the visible (unlocked) select as invalid */
                            var $sel = $row.find('.product-select');
                            if ($sel.length) $sel.addClass('is-invalid');
                        }
                        if (!qtyOk) (mode === 'kg' ? $row.find('.kg-field') : $row.find('.qty-field')).addClass('is-invalid');
                        if (!price) $row.find('.price-field').addClass('is-invalid');
                        if (!basisOk) $row.find('.price-basis-field').addClass('is-invalid');
                        $row.next('.product-row-error').show();
                        isValid = false;
                    }

                    /* ── Dispatched-qty minimum constraint ───────────────── */
                    var dispatchedQty = parseInt($row.data('dispatched-qty')) || 0;
                    if (dispatchedQty > 0 && currentProductItemMode() !== 'kg') {
                        var qtyVal = parseFloat(qty) || 0;
                        if (qtyVal < dispatchedQty) {
                            $row.find('.qty-field').addClass('is-invalid');
                            $row.find('.qty-min-error')
                                .text('Minimum ' + dispatchedQty +
                                    ' (already dispatched). Cannot set lower.')
                                .show();
                            isValid = false;
                        }
                    }
                });

                if ($('input[name="payment_status"]:checked').val() === 'partial') {
                    if (!$.trim($('#partial_paid_amount').val())) {
                        showFieldError('partial_paid_amount', 'Please enter the paid amount.');
                        isValid = false;
                    }
                }

                return isValid;
            }

            $(document).on('change', '#broker_id, #brand_id, #dealer_id', function() {
                var name = $(this).attr('name') || $(this).attr('id');
                $('.' + name + '_error').text('');
                $(this).removeClass('is-invalid');
            });
            $(document).on('input change', '#order_date, #delivery_address, #partial_paid_amount', function() {
                var name = $(this).attr('name') || $(this).attr('id');
                $('.' + name + '_error').text('');
                $(this).removeClass('is-invalid');
            });

            $('#submitOrderBtn').on('click', function() {
                if (validateForm()) {
                    $('#orderForm').submit();
                }
            });

            /* ── Initial render ─────────────────────────────────────────
               Order matters:
               1. Buttons  — no side-effects
               2. Filter   — silent=true so pre-filled selections & prices are
                              never reset or overwritten by the change handler
               3. Totals   — reads the now-stable qty/price fields and populates
                              Sub Total + Grand Total from existing order data
               4. Last prices — fetch hint for every pre-loaded product row    */
            var retailOrder = $('input[name="order_type"]').val() === 'retail';
            $('.soda-only').toggle(!retailOrder);
            $('.retail-only').toggle(retailOrder);
            if (retailOrder) {
                $('#addRowBtn').hide();
            }

            updateRowButtons();
            filterProductsByBrand(null, true);
            applyProductItemMode(false);
            $(document).on('change', 'input[name="product_item_mode"]', function() {
                applyProductItemMode(true);
            });

            /* Fetch last unit price hints for all existing product rows */
            var initDealerId = $('#dealer_id').val();
            if (initDealerId) {
                $('#productTableBody .product-row').each(function() {
                    var $row = $(this);
                    var productId = $row.find('.product-select').val();
                    fetchLastPrice($row, productId, initDealerId);
                });
            }

        });
    </script>
@endsection
