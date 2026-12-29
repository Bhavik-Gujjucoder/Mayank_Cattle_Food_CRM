{{-- Products of one received entry. Rows are built by cascade-scripts from the template below. --}}
<div class="col-12">
    <div id="receiveLines"></div>
    <span class="text-danger small d-block">@error('lines'){{ $message }}@enderror</span>
    <button type="button" class="btn btn-sm btn-outline-primary mb-3" id="addReceiveLine" disabled>
        <i class="ti ti-plus me-1"></i>Add more
    </button>
    @foreach ((array) old('removed_lines', []) as $removedLine)
        @if (is_scalar($removedLine))
            <input type="hidden" name="removed_lines[]" value="{{ $removedLine }}">
        @endif
    @endforeach
</div>
<template id="receiveLineTemplate">
    <div class="receive-line border rounded p-3 pb-0 mb-3">
        <div class="d-flex justify-content-between align-items-center">
            <span class="fw-semibold receive-line-title"></span>
            <button type="button" class="btn btn-sm btn-link text-danger p-0 receive-line-remove">
                <i class="ti ti-trash me-1"></i>Remove
            </button>
        </div>
        <input type="hidden" name="lines[__INDEX__][id]" class="receive-line-id">
        <input type="hidden" name="lines[__INDEX__][raw_material_order_id]" class="receive-order-id">
        <input type="hidden" name="lines[__INDEX__][raw_material_order_item_id]" class="receive-item-id">
        <div class="row">
            <div class="col-12 col-md-6 mb-3">
                <label class="col-form-label">Order Item <span class="text-danger">*</span></label>
                <select class="form-select receive-material"></select>
                <span class="text-danger small raw_material_order_item_id_error"></span>
            </div>
            <div class="col-12 col-md-6 mb-3">
                <label class="col-form-label">Purchase Order <span class="text-danger">*</span></label>
                <select class="form-select receive-order"></select>
                <span class="text-danger small raw_material_order_id_error"></span>
            </div>
            <div class="col-12 col-md-6 mb-3">
                <label class="col-form-label">Quantity (tons) <span class="text-danger">*</span></label>
                <input type="number" name="lines[__INDEX__][qty]" class="form-control receive-qty" min="0.001" step="0.001" placeholder="0.000">
                <small class="text-muted pending-qty-hint">
                    Pending: <span class="pending-qty-val">—</span> tons
                    <span class="text-muted">(after On Road + Received)</span>
                </small>
                <small class="text-warning d-none d-block extra-qty-hint">Extra qty this entry: <span class="extra-qty-val">0</span> tons</small>
                <span class="text-danger small d-block qty_error"></span>
            </div>
            <div class="col-12 col-md-6 mb-3">
                <label class="col-form-label">Freight per ton (₹)</label>
                <input type="number" name="lines[__INDEX__][freight]" class="form-control receive-freight" min="0" step="0.001" placeholder="0.00">
                <small class="text-muted">Applied to item freight as: freight × qty (tons)</small>
                <span class="text-danger small d-block freight_error"></span>
            </div>
        </div>
    </div>
</template>
