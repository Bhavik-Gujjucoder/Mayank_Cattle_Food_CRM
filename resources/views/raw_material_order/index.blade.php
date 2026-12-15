@extends('layouts.main')
@section('title')
    {{ $page_title }}
@endsection
@section('styles')
    @include('raw_material.partials.module-responsive')
    <style>
        #orderWriteOffModal .modal-dialog { max-width: 560px; }
        #orderWriteOffModal .write-off-line { background: #fff; }
        #orderWriteOffModal .write-off-stat-label {
            display: block;
            color: #6c757d;
            font-size: 0.75rem;
            margin-bottom: 0.15rem;
        }
        #orderWriteOffModal .write-off-stat-value { font-weight: 600; }
        #orderWriteOffModal .write-off-row {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            max-width: 16rem;
        }
        #orderWriteOffModal .write-off-input {
            width: 8rem;
            min-width: 8rem;
            -moz-appearance: textfield;
            appearance: textfield;
        }
        #orderWriteOffModal .write-off-input::-webkit-outer-spin-button,
        #orderWriteOffModal .write-off-input::-webkit-inner-spin-button {
            -webkit-appearance: none;
            margin: 0;
        }
        #orderWriteOffModal .write-off-meta {
            margin-top: 0.35rem;
            color: #6c757d;
            font-size: 0.8125rem;
        }
        #orderWriteOffModal .write-off-feedback {
            margin-top: 0.5rem;
            color: #dc3545;
            font-size: 0.8125rem;
            line-height: 1.45;
            white-space: normal;
        }
    </style>
@endsection
@section('content')

<div class="row detials-gc-user">
    <div class="col-lg-4 col-sm-6 d-flex">
        <div class="card flex-fill total-dealers">
            <div class="card-body">
                <div class="d-flex align-items-center justify-content-between">
                    <span class="avatar avatar-md rounded bg-dark mb-3">
                        <i class="ti ti-package fs-16"></i>
                    </span>
                </div>
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <h2 class="mb-1" id="orderTotalQtyCard">0</h2>
                        <p class="fs-13">Total Qty</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-4 col-sm-6 d-flex">
        <div class="card flex-fill total-dispatch-request">
            <div class="card-body">
                <div class="d-flex align-items-center justify-content-between">
                    <span class="avatar avatar-md rounded bg-dark mb-3">
                        <i class="ti ti-clock-hour-4 fs-16"></i>
                    </span>
                </div>
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <h2 class="mb-1" id="orderPendingQtyCard">0</h2>
                        <p class="fs-13">Pending Qty</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-4 col-sm-6 d-flex">
        <div class="card flex-fill total-raw-materials">
            <div class="card-body">
                <div class="d-flex align-items-center justify-content-between">
                    <span class="avatar avatar-md rounded bg-dark mb-3">
                        <i class="ti ti-circle-check fs-16"></i>
                    </span>
                </div>
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <h2 class="mb-1" id="orderReceivedQtyCard">0</h2>
                        <p class="fs-13">Received Qty</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="card raw-material-module">
    <div class="card-header">
        <div class="cls-cardhed-part">
            <div class="cls-form-left">
                <div class="common-hed-form cls-form-serc">
                    <div class="icon-form">
                        <span class="form-icon"><i class="ti ti-search"></i></span>
                        <input type="text" class="form-control" id="customSearch" placeholder="Search Orders">
                    </div>
                </div>
                <div class="common-hed-form cls-form-select-input">
                    <label class="col-form-label">Status</label>
                    <select class="form-select select search-dropdown" id="statusFilter">
                        <option value="all">All</option>
                        <option value="0">Pending</option>
                        <option value="1">Partially Received</option>
                        <option value="2">Received</option>
                        <option value="3">Cancelled</option>
                        <option value="4">Written Off</option>
                    </select>
                </div>
                <div class="common-hed-form cls-form-select-input">
                    <label class="col-form-label">Supplier</label>
                    <select class="form-select select search-dropdown" id="supplierFilter">
                        <option value="all">All Suppliers</option>
                        @foreach ($suppliers as $supplier)
                            <option value="{{ $supplier->id }}">{{ $supplier->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="common-hed-form cls-form-select-input">
                    <label class="col-form-label">Material</label>
                    <select class="form-select select search-dropdown" id="materialFilter">
                        <option value="all">All Materials</option>
                        @foreach ($materials as $material)
                            <option value="{{ $material->id }}">{{ $material->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="common-hed-form cls-form-select-input">
                    <label class="col-form-label">From Date</label>
                    <div class="icon-form">
                        <span class="form-icon"><i class="ti ti-calendar-check"></i></span>
                        <input type="text" id="dateFrom" class="form-control flatpickr" placeholder="DD-MM-YYYY" autocomplete="off">
                    </div>
                </div>
                <div class="common-hed-form cls-form-select-input">
                    <label class="col-form-label">To Date</label>
                    <div class="icon-form">
                        <span class="form-icon"><i class="ti ti-calendar-check"></i></span>
                        <input type="text" id="dateTo" class="form-control flatpickr" placeholder="DD-MM-YYYY" autocomplete="off">
                    </div>
                </div>
                <div class="common-hed-form cls-form-select-input d-flex align-items-end">
                    <button type="button" class="btn btn-danger" id="resetOrderFilters">
                        <i class="ti ti-refresh me-1"></i>Reset
                    </button>
                </div>
            </div>
            <div class="cls-form-right">
                <div class="comm-header-right-btn">
                    @can('export-raw-material-purchas-order')
                        <div class="btn-group me-2">
                            <button type="button" class="btn btn-outline-primary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" id="exportOrdersBtn">
                                <i class="ti ti-file-export me-2"></i>Export Orders (0)
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end">
                                <li>
                                    <a class="dropdown-item export-filtered-link" href="#" data-export-url="{{ route('raw-material.order.export') }}">
                                        <i class="ti ti-file-spreadsheet me-2"></i>Export Excel
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item export-filtered-link" href="#" data-export-url="{{ route('raw-material.order.export-list-pdf') }}">
                                        <i class="ti ti-file-type-pdf me-2"></i>Export PDF
                                    </a>
                                </li>
                            </ul>
                        </div>
                        <div class="btn-group me-2">
                            <button type="button" class="btn btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="ti ti-database-export me-2"></i>Full Export
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end">
                                <li>
                                    <a class="dropdown-item" href="{{ route('raw-material.order.export-full') }}">
                                        <i class="ti ti-file-spreadsheet me-2"></i>Export Excel
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item" href="{{ route('raw-material.order.export-full-pdf') }}">
                                        <i class="ti ti-file-type-pdf me-2"></i>Export PDF
                                    </a>
                                </li>
                            </ul>
                        </div>
                    @endcan
                    @can('add-raw-material-purchas-order')
                        <a href="{{ route('raw-material.order.import-sample') }}" class="btn btn-outline-primary">
                            <i class="ti ti-download me-1"></i>Sample Excel
                        </a>
                        <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#rawMaterialOrderImportModal">
                            <i class="ti ti-upload me-1"></i>Import
                        </button>
                        <a href="{{ route('raw-material.order.create') }}" class="btn btn-primary">
                            <i class="ti ti-square-rounded-plus me-2"></i>Add Purchase Order
                        </a>
                    @endcan
                </div>
            </div>
        </div>
    </div>
    <div class="card-body">
        <div class="table-responsive custom-table">
            <table class="table dataTable no-footer" id="raw_material_order_table">
                @can('delete-raw-material-purchas-order')
                    <button class="btn btn-danger me-2" id="bulk_delete_button" style="display:none;">
                        <i class="ti ti-trash me-2"></i>Delete Selected
                    </button>
                @endcan
                <thead class="thead-light">
                    <tr>
                        <th hidden>ID</th>
                        @can('delete-raw-material-purchas-order')
                            <th class="no-sort" scope="col">
                                <label class="checkboxs">
                                    <input type="checkbox" id="select-all" class="rmo_checkbox">
                                    <span class="checkmarks"></span>
                                </label>
                            </th>
                        @endcan
                        <th class="no-sort" scope="col">Sr No</th>
                        <th scope="col">Supplier Broker</th>
                        <th scope="col">Supplier</th>
                        <th class="no-sort" scope="col">Materials</th>
                        <th scope="col">Price Basis</th>
                        <th scope="col">Order Date</th>
                        <th scope="col">Total Qty</th>
                        <th scope="col">Received Qty</th>
                        <th scope="col">Pending Qty</th>
                        <th scope="col">Write Off</th>
                        <th scope="col">Price/kg</th>
                        <th scope="col">Advance Payment</th>
                        <th scope="col">Total Freight</th>
                        <th scope="col">Status</th>
                        @canany(['edit-raw-material-purchas-order', 'delete-raw-material-purchas-order'])
                            <th scope="col">Action</th>
                        @endcanany
                    </tr>
                </thead>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="orderWriteOffModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="orderWriteOffTitle">Write Off</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="orderWriteOffBody">
                <p class="text-muted mb-0">Loading order lines…</p>
            </div>
        </div>
    </div>
</div>
<input type="hidden" id="orderWriteOffSaveUrl" value="">

@endsection

@push('datatable-scripts')
    @include('partials.datatable-scripts')
@endpush

@section('script')
<script>
withDataTable(function () {
    $('.search-dropdown').select2({ placeholder: 'Select', width: '100%' });

    const filterParams = { status: '#statusFilter', supplier_id: '#supplierFilter', raw_material_id: '#materialFilter', date_from: '#dateFrom', date_to: '#dateTo' };
    const urlParams = new URLSearchParams(window.location.search);
    Object.entries(filterParams).forEach(function ([key, selector]) {
        if (urlParams.has(key)) $(selector).val(urlParams.get(key));
    });
    function syncFilterUrl() {
        const p = new URLSearchParams();
        Object.entries(filterParams).forEach(function ([key, selector]) {
            const v = $(selector).val();
            if (v && v !== 'all') p.set(key, v);
        });
        const qs = p.toString();
        window.history.replaceState({}, '', qs ? ('?' + qs) : window.location.pathname);
    }

    const isShowAction = {{ auth()->user()->canAny(['add-raw-material-purchas-order', 'edit-raw-material-purchas-order', 'delete-raw-material-purchas-order']) ? 'true' : 'false' }};
    const isShowCheckbox = {{ auth()->user()->can('delete-raw-material-purchas-order') ? 'true' : 'false' }};

    var rawMaterialOrderAjax = buildDataTableAjax("{{ route('raw-material.order.index') }}", {
        data: function (d) {
            d.status = $('#statusFilter').val();
            d.supplier_id = $('#supplierFilter').val();
            d.raw_material_id = $('#materialFilter').val();
            d.date_from = $('#dateFrom').val();
            d.date_to = $('#dateTo').val();
        }
    });
    function formatCardQty(value) {
        return Number(value || 0).toLocaleString('en-IN', { maximumFractionDigits: 3 }) + ' tons';
    }
    $('#raw_material_order_table').on('xhr.dt', function (_e, _settings, json) {
        var summary = (json && json.qty_summary) || {};
        $('#orderTotalQtyCard').text(formatCardQty(summary.total));
        $('#orderPendingQtyCard').text(formatCardQty(summary.pending));
        $('#orderReceivedQtyCard').text(formatCardQty(summary.received));
    });

    var raw_material_order_table = $('#raw_material_order_table').DataTable($.extend({}, dataTablePageMemory('#raw_material_order_table', [
        { selector: '#statusFilter', key: 'status', select2: true },
        { selector: '#supplierFilter', key: 'supplier_id', select2: true },
        { selector: '#materialFilter', key: 'raw_material_id', select2: true },
        { selector: '#dateFrom', key: 'date_from' },
        { selector: '#dateTo', key: 'date_to' }
    ], '#customSearch'), {
        pageLength: 10,
        deferRender: true,
        processing: true,
        serverSide: true,
        responsive: true,
        dom: 'lrtip',
        order: [[0, 'desc']],
        ajax: rawMaterialOrderAjax,
        columns: [
            { data: 'id', name: 'id', visible: false, searchable: false },
            ...(isShowCheckbox ? [{ data: 'checkbox', name: 'checkbox', orderable: false, searchable: false }] : []),
            { data: 'DT_RowIndex', name: 'DT_RowIndex', orderable: false, searchable: false },
            { data: 'supplier_broker_name', name: 'supplier_broker_name', searchable: false },
            { data: 'supplier_name', name: 'supplier_name', searchable: false },
            { data: 'material_names', name: 'material_names', orderable: false, searchable: false },
            { data: 'price_basis', name: 'price_basis', searchable: false },
            { data: 'order_date', name: 'order_date', searchable: false },
            { data: 'total_qty', name: 'total_qty', searchable: false },
            { data: 'received_qty', name: 'received_qty', searchable: false },
            { data: 'pending_qty', name: 'pending_qty', searchable: false },
            { data: 'write_off_qty', name: 'write_off_qty', searchable: false },
            { data: 'price_per_kg', name: 'price_per_kg', searchable: false },
            { data: 'advance_payment', name: 'advance_payment', searchable: false },
            { data: 'total_freight', name: 'total_freight', searchable: false },
            { data: 'status', name: 'status', searchable: false },
            { data: 'action', name: 'action', orderable: false, searchable: false, visible: isShowAction },
        ],
        drawCallback: function () {
            var n = raw_material_order_table.page.info().recordsDisplay;
            if ($('#exportOrdersBtn').length) {
                $('#exportOrdersBtn').html('<i class="ti ti-file-export me-2"></i>Export Orders (' + n + ')');
            }
        }
    }));
    rawMaterialOrderAjax._bindTable(raw_material_order_table);
    keepDataTablePage(raw_material_order_table);

    $('#statusFilter, #supplierFilter, #materialFilter').on('change', function () {
        syncFilterUrl();
        raw_material_order_table.draw();
    });

    bindDebouncedDataTableSearch('#customSearch', raw_material_order_table);

    function buildFilterQueryString() {
        const params = new URLSearchParams();
        Object.entries(filterParams).forEach(function ([key, selector]) {
            const v = $(selector).val();
            if (v && v !== 'all') params.set(key, v);
        });
        const search = raw_material_order_table.search();
        if (search) params.set('search', search);
        return params.toString();
    }

    $(document).on('click', '.export-filtered-link', function (e) {
        e.preventDefault();
        const qs = buildFilterQueryString();
        window.location.href = $(this).data('export-url') + (qs ? ('?' + qs) : '');
    });

    var dateFromPicker = flatpickr('#dateFrom', {
        dateFormat: 'Y-m-d',
        altInput: true,
        altFormat: 'd-m-Y',
        allowInput: true,
        onChange: function () {
            syncFilterUrl();
            raw_material_order_table.draw();
        }
    });

    var dateToPicker = flatpickr('#dateTo', {
        dateFormat: 'Y-m-d',
        altInput: true,
        altFormat: 'd-m-Y',
        allowInput: true,
        onChange: function () {
            syncFilterUrl();
            raw_material_order_table.draw();
        }
    });

    $('#resetOrderFilters').on('click', function () {
        $('#customSearch').val('');
        raw_material_order_table.search('');
        dateFromPicker.clear();
        dateToPicker.clear();
        $('#statusFilter, #supplierFilter, #materialFilter').val('all');
        $('.search-dropdown').trigger('change.select2');
        syncFilterUrl();
        raw_material_order_table.draw();
    });

    $(document).on('click', '.delete-btn', function (e) {
        e.preventDefault();
        var id = $(this).data('id');
        confirmDeletion(function () {
            $('#delete-form-' + id).submit();
        });
    });

    $('#select-all').on('change', function () {
        $('.rmo_checkbox').prop('checked', this.checked);
        toggleBulkBtn();
    });

    $(document).on('change', '.rmo_checkbox', function () {
        if (!this.checked) {
            $('#select-all').prop('checked', false);
        }
        toggleBulkBtn();
    });

    function toggleBulkBtn() {
        var count = $('.rmo_checkbox:checked').not('#select-all').length;
        count > 0 ? $('#bulk_delete_button').show() : $('#bulk_delete_button').hide();
    }

    $('#bulk_delete_button').on('click', function () {
        var selectedIds = $('.rmo_checkbox:checked').not('#select-all').map(function () {
            return $(this).data('id');
        }).get();

        if (!selectedIds.length) {
            return;
        }

        confirmDeletion(function () {
            $.ajax({
                url: "{{ route('raw-material.order.bulk-delete') }}",
                method: 'POST',
                data: {
                    ids: selectedIds,
                    _token: '{{ csrf_token() }}'
                },
                success: function (response) {
                    show_success(response.message);
                    raw_material_order_table.ajax.reload(null, false);
                    $('#bulk_delete_button').hide();
                    $('#select-all').prop('checked', false);
                },
                error: function (xhr) {
                    var res = xhr.responseJSON;
                    show_error((res && res.message) ? res.message : 'An error occurred while deleting.');
                }
            });
        }, 'You want to remove the selected purchase orders? Once deleted, they cannot be recovered.');
    });

    $(document).on('click', '.cancel-order-btn', function (e) {
        e.preventDefault();
        var url = $(this).data('url');
        Swal.fire({
            title: 'Cancel Order?',
            text: 'This purchase order will be marked as cancelled.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Yes, cancel it',
            cancelButtonText: 'No',
            customClass: {
                confirmButton: 'btn btn-primary',
                cancelButton: 'btn btn-secondary',
            }
        }).then(function (result) {
            if (result.isConfirmed) submitPatchForm(url);
        });
    });

    function submitPatchForm(url) {
        var $form = $('<form>', { method: 'POST', action: url });
        $form.append($('<input>', { type: 'hidden', name: '_token', value: '{{ csrf_token() }}' }));
        $form.append($('<input>', { type: 'hidden', name: '_method', value: 'PATCH' }));
        $('body').append($form);
        $form.submit();
    }

    function writeOffClientMessage(input) {
        var raw = String(input.value).trim();
        var value = raw === '' ? NaN : Number(raw);
        var max = parseFloat(input.getAttribute('data-max'));
        if (raw === '' || Number.isNaN(value) || value < 0) {
            return 'Enter a quantity of 0 or more, with at most 3 decimal places.';
        }
        if ((raw.split('.')[1] || '').length > 3) {
            return 'Use at most 3 decimal places.';
        }
        if (value > max + 0.0000001) {
            return 'Cannot exceed ' + input.getAttribute('data-max') + ' tons. Receive, cancel, or delete On Road quantity first.';
        }
        return '';
    }

    function writeOffStat(label, value, valueClass) {
        return $('<div>', { class: 'col-6 col-sm-3' }).append(
            $('<span>', { class: 'write-off-stat-label', text: label }),
            $('<span>', { class: 'write-off-stat-value ' + (valueClass || ''), text: value })
        );
    }

    function listingWriteOffForm(line) {
        var $form = $('<form>', { class: 'listing-write-off-form' }).attr('data-item-id', line.id);
        var $input = $('<input>', {
            type: 'number',
            name: 'write_off_qty',
            class: 'form-control form-control-sm write-off-input',
            min: '0',
            step: '0.001',
            value: line.write_off_qty,
            'aria-label': 'Write off quantity'
        }).attr('data-max', line.max);
        $form.append(
            $('<div>', { class: 'write-off-row' }).append(
                $input,
                $('<button>', { type: 'submit', class: 'btn btn-sm btn-primary write-off-save', text: 'Save' })
            ),
            $('<div>', { class: 'write-off-meta', text: 'Maximum ' + line.max_label + ' tons' }),
            $('<div>', { class: 'write-off-feedback d-none' })
        );
        return $form;
    }

    function renderWriteOffLines(lines) {
        var $body = $('#orderWriteOffBody').empty();
        if (!lines.length) {
            $body.append($('<p>', { class: 'text-muted mb-0', text: 'This order has no lines to write off.' }));
            return;
        }
        lines.forEach(function (line) {
            var $card = $('<div>', { class: 'write-off-line border rounded p-3 mb-3' }).attr('data-item-id', line.id);
            $card.append($('<div>', { class: 'fw-semibold mb-2', text: line.material }));
            $card.append($('<div>', { class: 'row g-2 mb-3' }).append(
                writeOffStat('Ordered', line.total_qty),
                writeOffStat('Received', line.received_qty),
                writeOffStat('On Road', line.on_road_qty),
                writeOffStat('Pending', line.pending_qty, 'write-off-pending')
            ));
            if (line.editable) {
                $card.append(listingWriteOffForm(line));
            } else {
                $card.append($('<div>', {
                    class: 'text-muted',
                    text: 'Write off ' + line.write_off_qty + ' tons' + (line.cancelled ? ' (cancelled)' : '')
                }));
            }
            $body.append($card);
        });
        $body.append($('<p>', {
            class: 'text-muted small mb-0',
            text: 'Write off covers tons that are not received and not On Road. Stock and received quantity stay unchanged.'
        }));
    }

    function applyWriteOffLine(line) {
        var $card = $('#orderWriteOffBody .write-off-line[data-item-id="' + line.id + '"]');
        if (!$card.length) {
            return;
        }
        $card.find('.write-off-pending').text(line.pending_qty);
        var $form = $card.find('.listing-write-off-form');
        if ($form.length && line.editable) {
            $form.replaceWith(listingWriteOffForm(line));
        }
    }

    $(document).on('click', '.write-off-btn', function (e) {
        e.preventDefault();
        var $btn = $(this);
        $('#orderWriteOffTitle').text('Write Off — ' + ($btn.data('label') || ''));
        $('#orderWriteOffSaveUrl').val($btn.data('save-url'));
        $('#orderWriteOffBody').html('<p class="text-muted mb-0">Loading order lines…</p>');
        bootstrap.Modal.getOrCreateInstance(document.getElementById('orderWriteOffModal')).show();
        $.get($btn.data('url'))
            .done(function (res) {
                renderWriteOffLines(res.lines || []);
            })
            .fail(function (xhr) {
                var res = xhr.responseJSON || {};
                $('#orderWriteOffBody').empty().append($('<p>', {
                    class: 'text-danger mb-0',
                    text: res.message || 'Could not load order lines.'
                }));
            });
    });

    $(document).on('submit', '.listing-write-off-form', function (e) {
        e.preventDefault();
        var $form = $(this);
        var input = $form.find('[name="write_off_qty"]').get(0);
        var $feedback = $form.find('.write-off-feedback');
        var message = writeOffClientMessage(input);
        $(input).removeClass('is-invalid');
        if (message) {
            $(input).addClass('is-invalid');
            $feedback.text(message).removeClass('d-none');
            return;
        }
        $feedback.addClass('d-none').text('');
        var $button = $form.find('button[type="submit"]').prop('disabled', true);
        $.ajax({
            url: $('#orderWriteOffSaveUrl').val(),
            method: 'PATCH',
            dataType: 'json',
            headers: { 'Accept': 'application/json' },
            data: {
                _token: $('meta[name="csrf-token"]').attr('content'),
                raw_material_order_item_id: $form.data('item-id'),
                write_off_qty: input.value
            }
        }).done(function (res) {
            show_success(res.message || 'Write off updated.');
            if (res.line) {
                applyWriteOffLine(res.line);
            }
            raw_material_order_table.ajax.reload(null, false);
        }).fail(function (xhr) {
            var res = xhr.responseJSON || {};
            var err = (res.errors && res.errors.write_off_qty && res.errors.write_off_qty[0]) || res.message || 'Could not save write off.';
            $(input).addClass('is-invalid');
            $feedback.text(err).removeClass('d-none');
            $button.prop('disabled', false);
        });
    });

    function confirmDeletion(callback, text) {
        Swal.fire({
            title: 'Are you sure?',
            text: text || 'You want to remove this purchase order? Once deleted, it cannot be recovered.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Yes, delete it!',
            cancelButtonText: 'Cancel',
            customClass: {
                popup: 'my-custom-popup',
                confirmButton: 'btn btn-primary',
                cancelButton: 'btn btn-secondary',
            }
        }).then(function (result) {
            if (result.isConfirmed) callback();
        });
    }
});
</script>
@include('partials.excel-import-modal', [
    'modalId' => 'rawMaterialOrderImportModal',
    'title' => 'Import Raw Material Orders',
    'action' => route('raw-material.order.import'),
    'sampleUrl' => route('raw-material.order.import-sample'),
])
@endsection
