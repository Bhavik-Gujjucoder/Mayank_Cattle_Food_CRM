@php
    $kgPickerProducts = \App\Models\Product::query()->where('status', 1)->orderBy('name')->get(['id', 'name', 'unit', 'brand_id', 'price']);
@endphp
<script>
    window.kgContractProducts = @json($kgPickerProducts);
</script>
<div class="modal fade" id="sodaOrderPickerModal" tabindex="-1" aria-hidden="true" style="z-index: 1065;">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title mb-0">Select orders</h5>
                    <div class="small text-muted" id="sodaOrderPickerHint">Tick each order for this truck and type the quantity to send.</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="sodaOrderPickerEmpty" class="text-muted" hidden>No open soda orders for this dealer.</div>
                <div id="sodaOrderPickerList"></div>
                <div class="text-danger small mt-2" id="sodaOrderPickerError"></div>
            </div>
            <div class="modal-footer">
                <div class="me-auto small text-muted" id="sodaOrderPickerTotal">No orders ticked yet.</div>
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="sodaOrderPickerApply">Add selected</button>
            </div>
        </div>
    </div>
</div>
<style>
    .modal.soda-picker-covered { visibility: hidden; }
    .soda-order-card { background: #fff; }
    .soda-order-card.is-picked { border-color: #0d6efd !important; background: #f4f8ff; }
    #sodaOrderPickerModal .soda-order-qty {
        pointer-events: auto;
        position: relative;
        z-index: 1;
    }
    #sodaOrderPickerModal .soda-kg-fields [hidden] {
        display: none !important;
    }
</style>
