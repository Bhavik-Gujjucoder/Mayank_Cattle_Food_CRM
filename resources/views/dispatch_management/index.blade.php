@extends('layouts.main')
@section('title')
    {{-- {{ $page_title }} --}}
@endsection
@section('content')

<style>
    #dispatch_table tbody tr.dispatch-group-row > td {
        background: #fff;
        border-top: 2px solid #e4e7ec;
        vertical-align: middle;
    }
    #dispatch_table tbody tr.dispatch-group-row.sales-return-row > td,
    #dispatch_table tbody tr.dispatch-group-row.sales-return-row:hover > td,
    #dispatch_table tbody tr.dispatch-row-expanded.sales-return-row > td {
        background: #fff7ed !important;
        background-color: #fff7ed !important;
    }
    #dispatch_table tbody tr.dispatch-row-expanded > td {
        background: #f8fafc;
        border-top: 2px solid #3554d1;
    }
    #dispatch_table tbody tr.dispatch-detail-row > td {
        background: #f8fafc;
        border-bottom: 2px solid #e4e7ec;
        padding: 0 12px 12px;
    }
    .dispatch-detail-panel {
        background: #fff;
        border: 1px solid #e4e7ec;
        border-left: 3px solid #3554d1;
        border-radius: 8px;
        padding: 10px 12px;
    }
    .dispatch-detail-head {
        display: flex;
        flex-wrap: wrap;
        gap: 8px 16px;
        align-items: center;
        font-weight: 600;
        margin-bottom: 8px;
    }
    .dispatch-detail-tag {
        display: inline-block;
        margin-left: 6px;
        padding: 1px 8px;
        border-radius: 999px;
        background: #eef2ff;
        color: #3554d1;
        font-size: 12px;
    }
    .dispatch-detail-table th {
        background: #f4f6f8;
        font-size: 12px;
        white-space: nowrap;
    }
    #dispatch_table td.dm-party-col {
        white-space: normal;
        min-width: 180px;
        max-width: 240px;
        vertical-align: top;
    }
    #dispatch_table .dm-party-cell {
        white-space: normal;
        line-height: 1.35;
    }
    #dispatch_table .dm-party-name {
        white-space: normal;
    }
    #dispatch_table .dm-party-cell .bill-to-mark {
        display: block;
        width: 100%;
        margin-top: 4px;
        white-space: normal;
    }
    .dispatch-expand-btn {
        width: 32px;
        height: 32px;
    }
    @media (max-width: 991.98px) {
        .cls-cardhed-part .cls-form-left {
            width: 100%;
        }
        .cls-cardhed-part .common-hed-form.cls-form-select-input {
            flex: 1 1 180px;
            min-width: 0;
            max-width: 100%;
        }
        .cls-cardhed-part .common-hed-form .select2-container {
            width: 100% !important;
            max-width: 100%;
        }
    }
    @media (max-width: 767.98px) {
        .cls-cardhed-part .common-hed-form.cls-form-select-input {
            flex: 1 1 100%;
            width: 100%;
        }
    }
    @media (max-width: 575.98px) {
        .card-header .btn[data-bs-target="#sodaDispatchTripModal"] {
            width: 100%;
        }
    }
</style>

<div class="card">

    <div class="card-header">
        <div class="row align-items-center g-3 mb-0">
            <div class="col-12 col-sm-auto me-auto">
                <div class="d-flex align-items-center gap-2">
                    <div class="dispatch-index-icon">
                        <i class="ti ti-truck"></i>
                    </div>
                    <div>
                        <div class="dispatch-index-eyebrow">Records</div>
                        <div class="dispatch-index-title">Dispatch Management</div>
                    </div>
                </div>
            </div>
            <div class="col-12 col-sm-auto d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-outline-primary" id="exportDispatch">
                    <i class="ti ti-file-export me-1"></i>Export Excel
                </button>
                @can('add-dispatch')
                    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#sodaDispatchTripModal">
                        <i class="ti ti-plus me-1"></i>New soda dispatch
                    </button>
                @endcan
            </div>
        </div>

        <div class="cls-cardhed-part mt-3 pt-3 border-top">
            <div class="cls-form-left">
                <div class="common-hed-form cls-form-select-input">
                    <label class="col-form-label">From Date</label>
                    <div class="icon-form">
                        <span class="form-icon"><i class="ti ti-calendar-check"></i></span>
                        <input type="text" id="dateFrom" class="form-control flatpickr" placeholder="DD-MM-YYYY"
                            autocomplete="off">
                    </div>
                </div>
                <div class="common-hed-form cls-form-select-input">
                    <label class="col-form-label">To Date</label>
                    <div class="icon-form">
                        <span class="form-icon"><i class="ti ti-calendar-check"></i></span>
                        <input type="text" id="dateTo" class="form-control flatpickr" placeholder="DD-MM-YYYY"
                            autocomplete="off">
                    </div>
                </div>
                @if (\App\Support\SalesScope::hasGlobalAccess())
                    <div class="common-hed-form cls-form-select-input">
                        <label class="col-form-label">Order Type</label>
                        <select class="form-select select search-dropdown" id="orderTypeFilter" name="order_type">
                            <option value="all">All Types</option>
                            <option value="soda">Soda</option>
                            <option value="retail">Retail</option>
                        </select>
                    </div>
                @endif
                @if (\App\Support\SalesScope::showDealerFilter())
                    <div class="common-hed-form cls-form-select-input" id="dispatchDealerFilterWrap">
                        <label class="col-form-label">Dealer</label>
                        <select class="form-select select search-dropdown" id="dealerFilter" name="dealer_id">
                            <option value="all">All Dealers</option>
                            @foreach ($dealers as $dealer)
                                <option value="{{ $dealer->id }}">
                                    {{ $dealer->user?->name ?? $dealer->firm_shop_name ?? '—' }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="common-hed-form cls-form-select-input" id="dispatchBillToFilterWrap">
                        <label class="col-form-label">Bill To</label>
                        <select class="form-select select search-dropdown" id="billToFilter" name="bill_to_dealer_id">
                            <option value="all">All Bill To</option>
                            @foreach ($dealers as $dealer)
                                <option value="{{ $dealer->id }}">
                                    {{ $dealer->user?->name ?? $dealer->firm_shop_name ?? '—' }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div class="common-hed-form cls-form-select-input" id="dispatchOrderFilterWrap">
                    <label class="col-form-label">Order</label>
                    <select class="form-select select search-dropdown" id="orderFilter" name="order_id">
                        <option value="all">All Orders</option>
                        @foreach ($orders as $order)
                            <option value="{{ $order->id }}" data-dealer-id="{{ $order->dealer_id }}" data-order-type="{{ $order->order_type ?: 'soda' }}">
                                {{ $order->unique_order_id }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="common-hed-form cls-form-select-input">
                    <label class="col-form-label">Trip</label>
                    <select class="form-select select search-dropdown" id="tripFilter" name="trip_id">
                        <option value="all">All trips</option>
                        @foreach ($trips as $trip)
                            <option value="{{ $trip->id }}">{{ $trip->displayLabel() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="common-hed-form cls-form-select-input">
                    <label class="col-form-label">Product</label>
                    <select class="form-select select search-dropdown" id="productFilter" name="product_id">
                        <option value="all">All Products</option>
                        @foreach ($products as $product)
                            <option value="{{ $product->id }}">{{ $product->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="common-hed-form cls-form-select-input d-flex align-items-end">
                    <button type="button" class="btn btn-danger" id="resetDispatchFilters">
                        <i class="ti ti-refresh me-1"></i>Reset
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="card-body">
        <div class="table-responsive custom-table">
            <table class="table dataTable no-footer" id="dispatch_table">
                <thead class="thead-light">
                    <tr>
                        <th hidden>ID</th>
                        <th class="no-sort" style="width:60px;">Sr No</th>
                        <th class="no-sort" style="width:42px;"></th>
                        <th>Order / Trip</th>
                        <th>Type</th>
                        <th>Product</th>
                        <th style="width:130px;">Bag / Ton / KG</th>
                        <th class="text-end">Amount</th>
                        <th class="text-end">Final amount</th>
                        <th>Dealer / Party</th>
                        <th>Bill To</th>
                        <th style="width:130px;">Dispatch Date</th>
                        <th>Transport</th>
                        <th>Truck Number</th>
                        <th>Driver Contact</th>
                        <th class="text-end" style="width:120px;">Balance Due</th>
                        <th style="width:100px;">Status</th>
                        <th class="text-center no-sort" style="width:80px;">Action</th>
                    </tr>
                </thead>
            </table>
        </div>
    </div>

</div>

@can('edit-dispatch')
    <div class="modal fade" id="returnBagsModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST" id="returnBagsForm">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title">Return bags</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <p class="small text-muted" id="returnBagsLabel"></p>
                        <label class="col-form-label">Bags</label>
                        <input type="number" name="bags" class="form-control" min="1" required>
                        <label class="col-form-label">Note</label>
                        <textarea name="note" class="form-control" rows="2" maxlength="500" placeholder="Optional explanation"></textarea>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Save return</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <div class="modal fade" id="dispatchTripPaymentModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form id="dispatchTripPaymentForm">
                    <div class="modal-header">
                        <h5 class="modal-title">Trip payment</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p class="text-muted small mb-3">One payment status for the whole trip. A partial amount is against the trip total.</p>
                        <input type="hidden" id="dm_trip_id" value="">
                        <div class="row g-2 mb-2">
                            <div class="col-6">
                                <label class="col-form-label">Trip</label>
                                <input type="text" class="form-control" id="dm_trip_label" readonly>
                            </div>
                            <div class="col-6">
                                <label class="col-form-label">Party</label>
                                <input type="text" class="form-control" id="dm_trip_party" readonly>
                            </div>
                            <div class="col-6">
                                <label class="col-form-label">Quantity</label>
                                <input type="text" class="form-control" id="dm_trip_qty" readonly>
                            </div>
                            <div class="col-6">
                                <label class="col-form-label">Trip total</label>
                                <input type="text" class="form-control" id="dm_trip_total" readonly>
                            </div>
                            <div class="col-12">
                                <label class="col-form-label">Balance due</label>
                                <input type="text" class="form-control fw-medium" id="dm_trip_due" readonly>
                            </div>
                            <div class="col-12" id="dm_trip_late_fee_wrap" hidden>
                                <label class="col-form-label" for="dm_trip_late_fee">Late fee for this trip</label>
                                <input type="number" class="form-control" id="dm_trip_late_fee" min="0" step="0.01" placeholder="Optional">
                                <small class="text-muted">Payment is late. This fee is charged once on this same trip.</small>
                            </div>
                        </div>
                        <div class="row">
                            @include('dispatch_management.partials.status-field', [
                                'idPrefix' => 'dmTrip',
                                'name' => 'status',
                                'value' => 0,
                                'errorId' => 'dm_trip_status',
                            ])
                        </div>
                        <div class="text-danger small" id="dm_trip_payment_error" hidden></div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary" id="dmTripPaymentSave">Update payment</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endcan

@can('add-dispatch')
    @include('dispatch_management.partials.soda-trip-modal')
    @include('weekly_report.partials.order-picker-modal')
@endcan

<div class="modal fade" id="dispatchRowDetailModal" tabindex="-1" aria-hidden="true" style="z-index: 20000;">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Dispatch detail</h5>
                <button type="button" class="btn-close" data-dm-close="1" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="dispatchRowDetailBody">
                <div class="text-muted">Loading…</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-dm-close="1">Close</button>
            </div>
        </div>
    </div>
</div>
<style>
    #dispatchRowDetailModal .modal-dialog {
        width: min(920px, calc(100% - 1rem));
        max-width: 920px;
        margin: 0.5rem auto;
    }
    #dispatchRowDetailModal .modal-content {
        max-height: calc(100vh - 1rem);
        max-height: calc(100dvh - 1rem);
        overflow: auto;
    }
    #dispatchRowDetailModal .dm-row-detail .table {
        min-width: 520px;
    }
</style>

@endsection

@push('datatable-scripts')
    @include('partials.datatable-scripts')
@endpush

@section('script')
@can('edit-dispatch')
<script>
    document.addEventListener('click', function (event) {
        var button = event.target.closest ? event.target.closest('.return-bags-btn') : null;
        if (!button) return;
        var form = document.getElementById('returnBagsForm');
        if (!form) return;
        form.action = button.getAttribute('data-action');
        form.querySelector('[name="bags"]').max = button.getAttribute('data-max');
        form.querySelector('[name="bags"]').value = button.getAttribute('data-max');
        document.getElementById('returnBagsLabel').textContent = button.getAttribute('data-label') + ' · up to ' + button.getAttribute('data-max') + ' bags';
    });
</script>
@endcan
@can('add-dispatch')
    @include('dispatch_management.partials.late-fee-dispatch-script')
    @include('weekly_report.partials.order-picker-script')
@endcan
<script>
withDataTable(function () {

    $('.search-dropdown').select2({ width: '100%' });

    const filterParams = {
        date_from:  '#dateFrom',
        date_to:    '#dateTo',
        dealer_id:  '#dealerFilter',
        bill_to_dealer_id: '#billToFilter',
        order_type: '#orderTypeFilter',
        order_id:   '#orderFilter',
        product_id: '#productFilter',
        trip_id:    '#tripFilter',
    };

    const urlParams = new URLSearchParams(window.location.search);

    function applyUrlFilters() {
        Object.entries(filterParams).forEach(function ([key, selector]) {
            if ($(selector).length && urlParams.has(key)) {
                $(selector).val(urlParams.get(key)).trigger('change.select2');
            }
        });
    }

    function clearFiltersMissingFromUrl() {
        if (!urlParams.has('trip_id')) {
            return;
        }
        Object.entries(filterParams).forEach(function ([key, selector]) {
            if (!$(selector).length || urlParams.has(key)) {
                return;
            }
            $(selector).val(key === 'date_from' || key === 'date_to' ? '' : 'all');
            if ($(selector).hasClass('select2-hidden-accessible')) {
                $(selector).trigger('change.select2');
            }
        });
    }

    applyUrlFilters();

    function syncFilterUrl() {
        const params = new URLSearchParams();
        Object.entries(filterParams).forEach(function ([key, selector]) {
            if (!$(selector).length) return;
            const value = $(selector).val();
            if (value && value !== 'all') {
                params.set(key, value);
            }
        });
        const qs = params.toString();
        window.history.replaceState({}, '', qs ? ('?' + qs) : window.location.pathname);
    }

    function syncOrderTypeFilters() {
        var retail = ($('#orderTypeFilter').val() || 'all') === 'retail';
        $('#dispatchDealerFilterWrap, #dispatchBillToFilterWrap, #dispatchOrderFilterWrap').toggle(!retail);
        if (!retail) {
            return;
        }
        if ($('#dealerFilter').length) {
            $('#dealerFilter').val('all').trigger('change.select2');
        }
        if ($('#billToFilter').length) {
            $('#billToFilter').val('all').trigger('change.select2');
        }
        $('#orderFilter').val('all').trigger('change.select2');
    }

    function filterOrderOptions() {
        var $orderFilter = $('#orderFilter');
        if (!$orderFilter.length) return;

        var dealerId = $('#dealerFilter').val() || 'all';
        var orderType = $('#orderTypeFilter').val() || 'all';
        var current = $orderFilter.val();

        $orderFilter.find('option').each(function () {
            var $opt = $(this);
            if (!$opt.val() || $opt.val() === 'all') {
                $opt.prop('disabled', false);
                return;
            }
            var dealerOk = dealerId === 'all' || String($opt.data('dealer-id')) === String(dealerId);
            var typeOk = orderType === 'all' || String($opt.data('order-type') || 'soda') === String(orderType);
            $opt.prop('disabled', !(dealerOk && typeOk));
        });

        if (current && current !== 'all') {
            var $selected = $orderFilter.find('option[value="' + current + '"]');
            if ($selected.length && $selected.prop('disabled')) {
                $orderFilter.val('all');
            }
        }

        $orderFilter.trigger('change.select2');
    }

    syncOrderTypeFilters();
    filterOrderOptions();
    syncFilterUrl();

    var expandedDispatchTrips = new Set();
    var dispatchDetailCache = new Map();
    var dispatchTripLinesUrl = @json(route('dispatch.trips.lines', ['dispatchTrip' => '__TRIP__']));

    function applyDispatchExpanded(row) {
        var tr = $(row.node());
        tr.addClass('dispatch-row-expanded');
        tr.next('tr.child').addClass('dispatch-detail-row');
        tr.find('.dispatch-expand-btn')
            .attr('title', 'Hide trip orders')
            .attr('aria-expanded', 'true')
            .find('i').removeClass('ti-chevron-down').addClass('ti-chevron-up');
    }

    function showDispatchDetails(row) {
        var id = row.data().soda_trip ? row.data().dispatch_trip_id : null;
        if (!id) {
            return;
        }
        expandedDispatchTrips.add(id);
        if (dispatchDetailCache.has(id)) {
            row.child(dispatchDetailCache.get(id)).show();
            applyDispatchExpanded(row);
            return;
        }
        $.getJSON(dispatchTripLinesUrl.replace('__TRIP__', id))
            .done(function (res) {
                if (!res.html || !expandedDispatchTrips.has(id)) {
                    return;
                }
                dispatchDetailCache.set(id, res.html);
                row.child(res.html).show();
                applyDispatchExpanded(row);
            })
            .fail(function () {
                expandedDispatchTrips.delete(id);
                if (typeof show_error === 'function') {
                    show_error('Could not load trip orders. Please try again.');
                }
            });
    }

    function hideDispatchDetails(row) {
        var id = row.data().dispatch_trip_id;
        expandedDispatchTrips.delete(id);
        if (!row.child.isShown()) {
            return;
        }
        row.child.hide();
        var tr = $(row.node());
        tr.removeClass('dispatch-row-expanded');
        tr.find('.dispatch-expand-btn')
            .attr('title', 'Show trip orders')
            .attr('aria-expanded', 'false')
            .find('i').removeClass('ti-chevron-up').addClass('ti-chevron-down');
    }

    var dispatchAjax = buildDataTableAjax("{{ route('dispatch.index') }}", {
        data: function (d) {
            d.date_from  = $('#dateFrom').val() || '';
            d.date_to    = $('#dateTo').val() || '';
            var orderType = $('#orderTypeFilter').val() || 'all';
            d.order_type = orderType;
            d.dealer_id  = orderType === 'retail' ? 'all' : ($('#dealerFilter').val() || 'all');
            d.bill_to_dealer_id = orderType === 'retail' ? 'all' : ($('#billToFilter').val() || 'all');
            d.order_id   = orderType === 'retail' ? 'all' : ($('#orderFilter').val() || 'all');
            d.product_id = $('#productFilter').val() || 'all';
            d.trip_id    = $('#tripFilter').val() || 'all';
        }
    });
    var dispatchPageMemory = dataTablePageMemory('#dispatch_table', [
        { selector: '#dateFrom', key: 'date_from' },
        { selector: '#dateTo', key: 'date_to' },
        { selector: '#dealerFilter', key: 'dealer_id', select2: true },
        { selector: '#billToFilter', key: 'bill_to_dealer_id', select2: true },
        { selector: '#orderTypeFilter', key: 'order_type', select2: true },
        { selector: '#orderFilter', key: 'order_id', select2: true },
        { selector: '#productFilter', key: 'product_id', select2: true },
        { selector: '#tripFilter', key: 'trip_id', select2: true }
    ]);
    clearFiltersMissingFromUrl();
    applyUrlFilters();

    var dispatch_table = $('#dispatch_table').DataTable($.extend({}, dispatchPageMemory, {
        pageLength  : 10,
        deferRender : true,
        processing  : true,
        serverSide  : true,
        responsive  : true,
        dom         : 'lrtip',
        order       : [[0, 'desc']],

        ajax: dispatchAjax,

        columns: [
            { data: 'id',              name: 'dispatch_management.id', visible: false, searchable: false },
            { data: 'DT_RowIndex',     name: 'DT_RowIndex',                      orderable: false, searchable: false },
            { data: 'expand_control',  name: 'expand_control',                   orderable: false, searchable: false },
            { data: 'unique_order_id', name: 'unique_order_id',                  searchable: false },
            { data: 'order_type',      name: 'order_type',                       searchable: false },
            { data: 'product_name',    name: 'product_name',                     searchable: false },
            { data: 'no_of_bags',      name: 'no_of_bags',                       searchable: false },
            { data: 'dispatch_amount', name: 'dispatch_amount', className: 'text-end', searchable: false },
            { data: 'final_amount',    name: 'final_amount',    className: 'text-end', searchable: false },
            { data: 'dealer_name',     name: 'dealer_name',     className: 'dm-party-col', searchable: false },
            { data: 'bill_to',         name: 'bill_to',                          searchable: false },
            { data: 'dispatch_date',   name: 'dispatch_date',                    searchable: false },
            { data: 'transporter_name',name: 'transporter_name',                 searchable: false },
            { data: 'truck_number',    name: 'truck_number',                     searchable: false },
            { data: 'driver_contact',  name: 'driver_contact',                   searchable: false },
            { data: 'balance_due',     name: 'balance_due',     className: 'text-end', searchable: false },
            { data: 'status',          name: 'status',                           searchable: false },
            { data: 'action',          name: 'action',          className: 'text-center',
                                                                                 orderable: false, searchable: false },
        ],

        createdRow: function (row, data) {
            if (data.soda_trip) {
                $(row).addClass('dispatch-group-row');
            }
            if (data.has_return) {
                $(row).addClass('sales-return-row');
            }
            if (data.is_complete) {
                $(row).addClass('dispatch-row-complete');
            }
        },

        drawCallback: function () {
            var api = this.api();
            api.rows({ page: 'current' }).every(function () {
                var id = this.data().soda_trip ? this.data().dispatch_trip_id : null;
                if (id && expandedDispatchTrips.has(id) && dispatchDetailCache.has(id) && !this.child.isShown()) {
                    this.child(dispatchDetailCache.get(id)).show();
                    applyDispatchExpanded(this);
                }
            });
        },

        language: {
            processing: '<div class="text-primary">Loading…</div>',
            emptyTable: 'No dispatch records found.',
            zeroRecords: 'No matching records found.',
        },
    }));
    dispatchAjax._bindTable(dispatch_table);
    syncOrderTypeFilters();

    $(document).on('click', '.dispatch-expand-btn', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var tr = $(this).closest('tr');
        var row = dispatch_table.row(tr);
        if (!row.length || !row.data().dispatch_trip_id) {
            return;
        }
        if (tr.hasClass('dispatch-row-expanded')) {
            hideDispatchDetails(row);
        } else {
            showDispatchDetails(row);
        }
    });
    keepDataTablePage(dispatch_table);

    $('#dealerFilter, #billToFilter, #orderTypeFilter, #orderFilter, #productFilter, #tripFilter').on('change', function () {
        if (this.id === 'orderTypeFilter') {
            syncOrderTypeFilters();
        }
        if (this.id === 'dealerFilter' || this.id === 'orderTypeFilter') {
            filterOrderOptions();
        }
        syncFilterUrl();
        dispatch_table.draw();
    });

    var dateFromPicker = flatpickr('#dateFrom', {
        dateFormat: 'Y-m-d',
        altInput: true,
        altFormat: 'd-m-Y',
        allowInput: true,
        onChange: function () {
            syncFilterUrl();
            dispatch_table.draw();
        },
    });

    var dateToPicker = flatpickr('#dateTo', {
        dateFormat: 'Y-m-d',
        altInput: true,
        altFormat: 'd-m-Y',
        allowInput: true,
        onChange: function () {
            syncFilterUrl();
            dispatch_table.draw();
        },
    });

    $('#exportDispatch').on('click', function () {
        var params = new URLSearchParams();
        var orderType = $('#orderTypeFilter').val() || 'all';
        var values = {
            date_from: $('#dateFrom').val() || '',
            date_to: $('#dateTo').val() || '',
            order_type: orderType,
            dealer_id: orderType === 'retail' ? 'all' : ($('#dealerFilter').val() || 'all'),
            bill_to_dealer_id: orderType === 'retail' ? 'all' : ($('#billToFilter').val() || 'all'),
            order_id: orderType === 'retail' ? 'all' : ($('#orderFilter').val() || 'all'),
            product_id: $('#productFilter').val() || 'all',
            trip_id: $('#tripFilter').val() || 'all'
        };
        Object.keys(values).forEach(function (key) {
            if (values[key] && values[key] !== 'all') {
                params.set(key, values[key]);
            }
        });
        var qs = params.toString();
        window.location = "{{ route('dispatch.export') }}" + (qs ? ('?' + qs) : '');
    });

    $('#resetDispatchFilters').on('click', function () {
        dateFromPicker.clear();
        dateToPicker.clear();

        if ($('#dealerFilter').length) {
            $('#dealerFilter').val('all');
        }
        if ($('#billToFilter').length) {
            $('#billToFilter').val('all');
        }
        $('#orderTypeFilter, #orderFilter, #productFilter, #tripFilter').val('all');
        $('.search-dropdown').trigger('change.select2');

        syncOrderTypeFilters();
        filterOrderOptions();
        syncFilterUrl();
        dispatch_table.draw();
    });

    @can('edit-dispatch')
    var tripPaymentModalEl = document.getElementById('dispatchTripPaymentModal');
    var tripPaymentModal = null;
    if (tripPaymentModalEl && window.bootstrap && typeof bootstrap.Modal.getOrCreateInstance === 'function') {
        try {
            tripPaymentModal = bootstrap.Modal.getOrCreateInstance(tripPaymentModalEl);
        } catch (err) {
            tripPaymentModal = null;
        }
    }

    function dmMoney(amount) {
        var n = parseFloat(amount);
        if (isNaN(n)) n = 0;
        return '₹ ' + n.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function dmSetTripStatus(status, partial) {
        var value = String(status);
        $('#dmTrip_status_unpaid, #dmTrip_status_paid, #dmTrip_status_partial').prop('checked', false);
        if (value === '1') $('#dmTrip_status_paid').prop('checked', true);
        else if (value === '2') $('#dmTrip_status_partial').prop('checked', true);
        else $('#dmTrip_status_unpaid').prop('checked', true);
        $('#dmTrip_partial_amount_wrap').toggle(value === '2');
        $('#dmTrip_partial_paid_amount').val(value === '2' ? (partial || '') : '');
    }

    $(document).on('click', '.dispatch-trip-payment-btn', function (e) {
        e.preventDefault();
        var tripId = $(this).data('trip-id');
        if (!tripId || !tripPaymentModal) return;
        $('#dm_trip_payment_error').prop('hidden', true).text('');
        $('#dm_trip_id').val(tripId);
        $('#dm_trip_label, #dm_trip_party, #dm_trip_qty, #dm_trip_total, #dm_trip_due').val('Loading…');
        dmSetTripStatus(0, '');
        tripPaymentModal.show();
        $.get(@json(route('dispatch.trips.paymentPopupData', ['dispatchTrip' => '__TRIP__'])).replace('__TRIP__', tripId))
            .done(function (res) {
                if (!res || !res.success) {
                    $('#dm_trip_payment_error').prop('hidden', false).text('Could not load this trip.');
                    return;
                }
                $('#dm_trip_label').val(res.order.unique_order_id || '—');
                $('#dm_trip_party').val(res.order.dealer_name || '—');
                $('#dm_trip_qty').val(res.dispatch.no_of_bags || '—');
                $('#dm_trip_total').val(dmMoney(res.receivable.total_receivable));
                $('#dm_trip_due').val(dmMoney(res.receivable.balance_due));
                var ownFee = res.receivable.own_late_fee || {};
                $('#dm_trip_late_fee_wrap').prop('hidden', !ownFee.allowed);
                $('#dm_trip_late_fee').val(ownFee.allowed && ownFee.amount > 0 ? ownFee.amount : '');
                dmSetTripStatus(res.dispatch.status, res.dispatch.partial_paid_amount);
            })
            .fail(function () {
                $('#dm_trip_payment_error').prop('hidden', false).text('Could not load this trip.');
            });
    });

    $('#dispatchTripPaymentForm').on('change', 'input[name="status"]', function () {
        dmSetTripStatus($(this).val(), $('#dmTrip_partial_paid_amount').val());
    });

    $('#dispatchTripPaymentForm').on('submit', function (e) {
        e.preventDefault();
        var tripId = $('#dm_trip_id').val();
        var status = $('#dispatchTripPaymentForm input[name="status"]:checked').val();
        var partial = $('#dmTrip_partial_paid_amount').val();
        $('#dm_trip_payment_error').prop('hidden', true).text('');
        $('#dmTrip_partial_paid_amount-error').text('');
        if (String(status) === '2' && $.trim(partial) === '') {
            $('#dmTrip_partial_paid_amount-error').text('Please enter the paid amount.');
            return;
        }
        var $btn = $('#dmTripPaymentSave');
        $btn.prop('disabled', true);
        var payload = {
            _token: $('meta[name="csrf-token"]').attr('content'),
            status: status,
            partial_paid_amount: partial
        };
        if (!$('#dm_trip_late_fee_wrap').prop('hidden')) {
            payload.accrued_late_fee = $('#dm_trip_late_fee').val();
        }
        $.ajax({
            url: @json(route('dispatch.trips.updatePaymentStatus', ['dispatchTrip' => '__TRIP__'])).replace('__TRIP__', tripId),
            method: 'PATCH',
            data: payload,
            headers: { 'Accept': 'application/json' },
            success: function () {
                tripPaymentModal.hide();
                dispatch_table.ajax.reload(null, false);
            },
            error: function (xhr) {
                var errors = xhr.responseJSON && xhr.responseJSON.errors;
                $('#dm_trip_payment_error').prop('hidden', false).text(errors ? Object.values(errors)[0][0] : 'Could not update this trip.');
            },
            complete: function () {
                $btn.prop('disabled', false);
            }
        });
    });
    @endcan

    $(document).on('click', '.delete-dispatch-index-btn', function () {
        var $btn = $(this);
        var id = $btn.data('id');
        var tripLabel = $btn.data('trip-label') || '';
        var detailParts = [
            tripLabel,
            $btn.data('product-name') || 'this product',
            $btn.data('qty-label') || '',
            $btn.data('dispatch-date') || '',
        ].filter(Boolean);
        var warning = tripLabel
            ? 'Every order on ' + tripLabel + ' will be removed.'
            : 'Once deleted, it cannot be recovered.';

        Swal.fire({
            title: 'Are you sure?',
            html: 'You want to remove this ' + (tripLabel ? 'trip' : 'dispatch entry') + '?<br><strong>' +
                $('<span>').text(detailParts.join(' · ')).html() +
                '</strong><br><span class="text-muted">' + $('<span>').text(warning).html() + '</span>',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Yes, delete it!',
            cancelButtonText: 'Cancel',
            customClass: {
                popup: 'my-custom-popup',
                title: 'my-custom-title',
                confirmButton: 'btn btn-primary',
                cancelButton: 'btn btn-secondary',
                icon: 'my-custom-icon swal2-warning',
            },
        }).then(function (result) {
            if (result.isConfirmed) {
                $('#delete-dispatch-form-' + id).submit();
            }
        });
    });

});
</script>
@can('add-dispatch')
<script>
$(function () {
    var trucksUrl = @json(url('dispatch/transporter-trucks'));
    var lines = [];

    function renderLines() {
        var html = '';
        html = window.formatSodaTripLines ? window.formatSodaTripLines(lines, true) : '';
        $('#sodaDispatchTripLines').html(html);
        if (window.renderTripCredit) {
            window.renderTripCredit($('#sodaDispatchTripForm .trip-credit-box'), lines);
        }
        var total = lines.reduce(function (sum, line) { return sum + (parseInt(line.quantity, 10) || 0); }, 0);
        $('#sodaDispatchTripSummary').text(lines.length ? (lines.length + ' orders · ' + total + ' qty') : 'No orders selected.');
        refreshSodaTripTotal();
    }

    function refreshSodaTripTotal() {
        if (!window.sodaTripTotals) {
            return;
        }
        var rate = parseFloat($('#sodaDispatchTripForm [name="less_freight_per_qty"]').val()) || 0;
        var late = parseFloat($('#sodaDispatchTripForm [name="accrued_late_fee"]').val()) || 0;
        var credit = 0;
        $('#sodaDispatchTripForm .trip-credit-box input').each(function () {
            credit += parseFloat($(this).val()) || 0;
        });
        var totals = window.sodaTripTotals(lines, rate, late, credit);
        $('#sodaDispatchTripTotal').html(totals.qty ? window.sodaTripTotalHtml(totals) : '');
    }

    $('#sodaDispatchTripForm').on('input change', '[name="less_freight_per_qty"], [name="accrued_late_fee"], .trip-credit-box input', refreshSodaTripTotal);

    var sodaPickerOpenedAt = 0;
    $('#sodaDispatchPickOrders').on('mouseup click', function () {
        var now = Date.now();
        if (now - sodaPickerOpenedAt < 500) {
            return;
        }
        var $dealer = $('.soda-trip-dealer');
        $('#sodaDispatchTripForm .dealer_id_error').text('');
        if ($dealer.length && !$dealer.val()) {
            $('#sodaDispatchTripForm .dealer_id_error').text('Please select a dealer.');
            return;
        }
        sodaPickerOpenedAt = now;
        window.openSodaOrderPicker({
            dealerId: $dealer.val() || '',
            dealerName: $dealer.length ? $.trim($dealer.find('option:selected').text()) : '',
            lines: lines,
            onApply: function (selected) {
                lines = selected;
                renderLines();
                if (window.loadLateFeeDispatches) {
                    window.loadLateFeeDispatches($('.soda-trip-late-fee'), selected[0] ? selected[0].order_id : null, '', '', true);
                }
            }
        });
    });

    $('.soda-trip-dealer').on('change', function () {
        lines = [];
        renderLines();
        if (window.loadLateFeeDispatches) {
            window.loadLateFeeDispatches($('.soda-trip-late-fee'), null);
        }
    });

    $('.soda-trip-transport').on('change', function () {
        var id = $(this).val();
        var phone = $(this).find(':selected').data('phone') || '';
        var $truck = $('.soda-trip-truck');
        if (phone && !$('.soda-trip-contact').val()) {
            $('.soda-trip-contact').val(phone);
        }
        $truck.prop('disabled', true).html('<option value="">Loading…</option>');
        if (!id) {
            $truck.html('<option value="">Select transporter first</option>');
            return;
        }
        $.get(trucksUrl + '/' + id, function (res) {
            var html = '<option value="">— Select —</option>';
            (res.trucks || []).forEach(function (truck) {
                html += '<option value="' + $('<div>').text(truck.truck_number).html() + '">' + $('<div>').text(truck.truck_number).html() + '</option>';
            });
            $truck.html(html).prop('disabled', false);
        });
    });

    function toggleSodaTripPartial() {
        var partial = $('#sodaDispatchTripForm input[name="status"]:checked').val() === '2';
        $('#sodaTripPartialWrap').toggle(partial);
        if (!partial) {
            $('#soda_trip_partial_paid_amount').val('');
        }
    }

    $('#sodaDispatchTripForm').on('change', 'input[name="status"]', function () {
        $('#sodaDispatchTripForm [name="mark_paid"]').val('0');
        $('#sodaDispatchMarkPaid').text('Mark as paid');
        toggleSodaTripPartial();
    });

    $('#sodaDispatchMarkPaid').on('click', function () {
        $('#soda_trip_status_paid').prop('checked', true);
        $('#sodaDispatchTripForm [name="mark_paid"]').val('1');
        $(this).text('Trip set to Paid');
        toggleSodaTripPartial();
    });

    $('#sodaDispatchTripForm').on('submit', function (e) {
        e.preventDefault();
        var $form = $(this);
        $form.find('.text-danger.small').text('');
        if (!lines.length) {
            $form.find('.lines_error').text('Select at least one order and enter a quantity.');
            return;
        }
        $.ajax({
            url: $form.attr('action'),
            method: 'POST',
            data: $form.serialize(),
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
            success: function () {
                window.location.reload();
            },
            error: function (xhr) {
                var errors = (xhr.responseJSON && xhr.responseJSON.errors) || {};
                $.each(errors, function (key, msgs) {
                    var field = String(key).replace(/\./g, '_');
                    var $slot = $form.find('.' + field + '_error');
                    if (!$slot.length) {
                        $slot = $form.find('.lines_error');
                    }
                    $slot.first().text(msgs[0]);
                });
                if (!Object.keys(errors).length && typeof show_error === 'function') {
                    show_error((xhr.responseJSON && xhr.responseJSON.message) || 'Could not save the dispatch.');
                }
            }
        });
    });
});
</script>
@endcan
<script>
(function () {
    var detailModal = document.getElementById('dispatchRowDetailModal');
    var detailBody = document.getElementById('dispatchRowDetailBody');
    var detailBackdrop = null;
    var detailOpenedAt = 0;

    function showDetailModal() {
        if (!detailModal) return;
        if (detailModal.parentNode !== document.body) {
            document.body.appendChild(detailModal);
        }
        detailModal.style.display = 'block';
        detailModal.classList.add('show');
        detailModal.removeAttribute('aria-hidden');
        detailModal.setAttribute('aria-modal', 'true');
        detailModal.style.setProperty('position', 'fixed');
        detailModal.style.setProperty('inset', '0');
        detailModal.style.setProperty('z-index', '20000', 'important');
        detailModal.style.setProperty('opacity', '1', 'important');
        detailModal.style.setProperty('overflow', 'auto');
        document.body.classList.add('modal-open');
        if (!detailBackdrop) {
            detailBackdrop = document.createElement('div');
            detailBackdrop.className = 'modal-backdrop fade show';
            detailBackdrop.style.setProperty('z-index', '19990', 'important');
            detailBackdrop.addEventListener('click', hideDetailModal);
            document.body.appendChild(detailBackdrop);
        }
    }

    function hideDetailModal() {
        if (!detailModal) return;
        detailModal.classList.remove('show');
        detailModal.style.display = 'none';
        detailModal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('modal-open');
        if (detailBackdrop) {
            detailBackdrop.remove();
            detailBackdrop = null;
        }
    }

    function openDispatchDetail(button) {
        var now = Date.now();
        if (now - detailOpenedAt < 400) return;
        detailOpenedAt = now;
        var url = button.getAttribute('data-detail-url');
        if (!url || !detailBody) return;
        detailBody.innerHTML = '<div class="text-muted">Loading…</div>';
        showDetailModal();
        fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (response) {
                if (!response.ok) throw new Error('load failed');
                return response.json();
            })
            .then(function (data) {
                detailBody.innerHTML = (data && data.html) ? data.html : '<div class="text-danger">Could not load this dispatch.</div>';
            })
            .catch(function () {
                detailBody.innerHTML = '<div class="text-danger">Could not load this dispatch.</div>';
            });
    }

    function detailButtonFrom(event) {
        var el = event.target;
        if (el && el.nodeType === 3) el = el.parentElement;
        return el && el.closest ? el.closest('.dispatch-row-detail-btn') : null;
    }

    document.addEventListener('pointerup', function (event) {
        var button = detailButtonFrom(event);
        if (!button) return;
        event.preventDefault();
        openDispatchDetail(button);
    }, true);
    document.addEventListener('click', function (event) {
        var button = detailButtonFrom(event);
        if (button) {
            event.preventDefault();
            openDispatchDetail(button);
            return;
        }
        if (event.target && event.target.closest && event.target.closest('#dispatchRowDetailModal [data-dm-close]')) {
            event.preventDefault();
            hideDetailModal();
        }
    }, true);
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') hideDetailModal();
    });
})();
</script>
@endsection
