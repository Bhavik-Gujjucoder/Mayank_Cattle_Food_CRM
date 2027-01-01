@extends('layouts.main')

@section('styles')
<style>
    .recent-cards .custom-table .dataTables_wrapper {
        padding: 0;
    }

    .recent-cards .custom-table table.dashboard-recent-table,
    .recent-cards .custom-table table.dashboard-recent-table.dataTable {
        width: 100% !important;
        margin-bottom: 0;
        border: none !important;
        border-collapse: separate !important;
        border-spacing: 0;
    }

    .recent-cards .custom-table table.dashboard-recent-table thead {
        display: table-header-group !important;
    }

    .recent-cards .custom-table table.dashboard-recent-table thead th {
        font-size: 13px;
        font-weight: 500;
        color: #262A2A;
        background-color: #f8f9fa;
        border-bottom: 1px solid #E8E8E8;
        padding: 10px 28px 10px 15px;
        white-space: nowrap;
        vertical-align: middle;
        position: relative;
        overflow: visible;
    }

    .recent-cards .custom-table table.dashboard-recent-table tbody td {
        display: table-cell !important;
        font-size: 13px;
        color: #6F6F6F;
        border-bottom: 1px solid #E8E8E8;
        padding: 10px 15px;
        vertical-align: middle;
        white-space: nowrap;
    }

    .recent-cards .custom-table table.dashboard-recent-table tbody tr:last-child td {
        border-bottom: none;
    }

    .recent-cards .custom-table table.dashboard-recent-table tbody tr:hover td {
        background-color: rgba(0, 0, 0, 0.02);
    }

    .recent-cards .custom-table .dataTables_empty {
        padding: 12px 15px;
        text-align: center;
        border-bottom: none;
    }

    .rm-daily-summary-module #rm_daily_summary_table,
    .rm-daily-summary-module #rm_daily_summary_table.dataTable,
    .rm-daily-summary-module table.dashboard-rm-summary-table {
        width: 100% !important;
        margin-bottom: 0;
        border: none !important;
        border-collapse: separate !important;
        border-spacing: 0;
    }

    .rm-daily-summary-module .rm-summary-body {
        padding: 1rem 1.25rem 1.25rem;
    }

    .rm-daily-summary-module .rm-kpi-pill {
        border: 1px solid #e2e8f0;
        border-radius: 0.5rem;
        padding: 0.85rem 1rem;
        height: 100%;
        background: #fff;
    }

    .rm-daily-summary-module .rm-kpi-label {
        display: block;
        font-size: 12px;
        color: #64748b;
        margin-bottom: 0.35rem;
    }

    .rm-daily-summary-module .rm-kpi-pill strong {
        font-size: 1.25rem;
        font-weight: 700;
        color: #262A2A;
    }

    .rm-daily-summary-module .custom-table .dataTables_wrapper {
        padding: 0;
    }

    .rm-daily-summary-module table.dashboard-rm-summary-table thead th {
        font-size: 13px;
        font-weight: 500;
        color: #262A2A;
        background-color: #f8f9fa;
        border-bottom: 1px solid #E8E8E8;
        border-top: none;
        border-left: none;
        border-right: none;
        padding: 10px 28px 10px 15px;
        white-space: nowrap;
        vertical-align: middle;
        position: relative;
        overflow: visible;
    }

    .rm-daily-summary-module table.dashboard-rm-summary-table tbody td {
        font-size: 13px;
        color: #6F6F6F;
        border-bottom: 1px solid #E8E8E8;
        border-left: none;
        border-right: none;
        border-top: none;
        padding: 10px 15px;
        vertical-align: middle;
    }

    .rm-daily-summary-module table.dashboard-rm-summary-table tbody tr:last-child td {
        border-bottom: none;
    }

    .rm-daily-summary-module table.dashboard-rm-summary-table tbody tr:hover td {
        background-color: rgba(0, 0, 0, 0.02);
    }

    .rm-daily-summary-module table.dashboard-rm-summary-table tfoot td {
        background: #f8fafc;
        border-top: 1px solid #E8E8E8;
        border-bottom: none !important;
        border-left: none !important;
        border-right: none !important;
        padding: 10px 15px;
        font-size: 13px;
        color: #262A2A;
        vertical-align: middle;
    }

    .rm-daily-summary-module table.dashboard-rm-summary-table tfoot tr.rm-summary-footer--pending td:first-child {
        box-shadow: inset 3px 0 0 #f59e0b;
    }

    .rm-daily-summary-module table.dashboard-rm-summary-table tfoot tr.rm-summary-footer--received td:first-child {
        box-shadow: inset 3px 0 0 #10b981;
    }

    .rm-daily-summary-module table.dashboard-rm-summary-table tfoot tr.rm-summary-footer--total td:first-child {
        box-shadow: inset 3px 0 0 #3b82f6;
    }

    .rm-daily-summary-module table.dashboard-rm-summary-table tfoot tr:last-child td {
        border-bottom: none !important;
    }

    .rm-daily-summary-module .rm-summary-table-wrap {
        max-height: 28rem;
        overflow: auto;
        border-radius: 0;
    }

    .rm-daily-summary-module #rmSummarySearchSlot .dataTables_filter {
        margin: 0;
        float: none;
        text-align: right;
    }

    .rm-daily-summary-module #rmSummarySearchSlot .dataTables_filter label {
        margin: 0;
        display: flex;
        align-items: center;
        gap: 0.5rem;
        font-size: 0;
    }

    .rm-daily-summary-module #rmSummarySearchSlot .dataTables_filter input {
        margin: 0 !important;
        width: 220px;
        font-size: 13px;
        padding: 0.4rem 0.75rem;
        border: 1px solid #E8E8E8;
        border-radius: 0.375rem;
    }

    .rm-daily-summary-module .rm-summary-dt-footer {
        margin-top: 0.75rem;
    }

    .rm-daily-summary-module .rm-summary-dt-footer .dataTables_info,
    .rm-daily-summary-module .rm-summary-dt-footer .dataTables_paginate {
        margin: 0;
        padding: 0;
        font-size: 13px;
        color: #6F6F6F;
    }

    .rm-daily-summary-module .rm-summary-dt-footer .dataTables_paginate .pagination {
        margin-bottom: 0;
        justify-content: flex-end;
    }

    .rm-daily-summary-module .dataTables_empty {
        padding: 12px 15px;
        text-align: center;
        border-bottom: none;
    }
</style>
@include('weekly_report.partials.confirmed-row-styles')
@endsection

@section('content')
@section('title')
    <h3>{{ $page_title }}</h3>
@endsection
<!-- Welcome + quick actions -->
<div class="mb-4">
    <div class="welcome-wrap">
        <div class="d-flex align-items-center justify-content-between flex-wrap">
            <div class="mb-3">
                <h2 class="mb-1 text-white">Welcome Back, {{ $user_name }}</h2>
                <p class="text-light"></p>
            </div>
            @php
                $sheetText = trim(getSetting('drive_sheet_text'));
                $sheetLink = trim(getSetting('drive_sheet_link'));
                $sheetScheme = parse_url($sheetLink, PHP_URL_SCHEME);
                $sheetLinkOk = $sheetText !== ''
                    && filter_var($sheetLink, FILTER_VALIDATE_URL)
                    && in_array($sheetScheme, ['http', 'https'], true);
            @endphp
            @if ($sheetLinkOk)
                <a href="{{ $sheetLink }}" target="_blank" rel="noopener noreferrer"
                    class="btn btn-white btn-md mb-3" id="dashboardDriveSheetBtn">
                    <i class="ti ti-file-spreadsheet me-1"></i>{{ $sheetText }}
                </a>
            @endif
        </div>
    </div>
    @canany(['view-order', 'export-raw-material-purchas-order', 'raw-material-daily-summary', 'add-order'])
        <div class="d-flex justify-content-end align-items-center flex-wrap gap-2 mt-3">
            @canany(['view-order', 'export-raw-material-purchas-order', 'raw-material-daily-summary'])
                <a href="{{ route('dashboard.daily-report.export') }}"
                    class="btn btn-outline-primary btn-md" id="dailyExportExcelBtn">
                    <i class="ti ti-file-spreadsheet me-1"></i>Daily Report Excel
                </a>
                <a href="{{ route('dashboard.daily-report.export-pdf') }}"
                    class="btn btn-outline-secondary btn-md" id="dailyReportPdfBtn">
                    <i class="ti ti-file-type-pdf me-1"></i>Daily Report PDF
                </a>
            @endcanany
            @can('add-order')
                <a href="javascript:void(0)" class="btn btn-primary btn-md" data-bs-toggle="modal"
                    data-bs-target="#dashboardDispatchModal">
                    <i class="ti ti-truck me-1"></i>Soda/Order Dispatch
                </a>
            @endcan
        </div>
    @endcanany
</div>
<div class="row detials-gc-user">

    @can('total-dealers')
        <div class="col-xl-3 col-sm-6 d-flex">
            <div class="card flex-fill total-dealers">
                <div class="card-body">
                    <div class="d-flex align-items-center justify-content-between">
                        <span class="avatar avatar-md rounded bg-dark mb-3">
                            <i class="ti ti-medal fs-16"></i>
                        </span>
                    </div>
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <h2 class="mb-1">{{ $total_dealers }}</h2>
                            <p class="fs-13">Total Dealers</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endcan

    @can('total-sales-brokers')
        <div class="col-xl-3 col-sm-6 d-flex">
            <div class="card flex-fill total-broker">
                <div class="card-body">
                    <div class="d-flex align-items-center justify-content-between">
                        <span class="avatar avatar-md rounded bg-dark mb-3">
                            <i class="ti ti-user-up fs-16"></i>
                        </span>
                    </div>
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <h2 class="mb-1">{{ $total_broker }}</h2>
                            <p class="fs-13">Total Sales Broker</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endcan

    @can('total-soda-order')
        <div class="col-xl-3 col-sm-6 d-flex">
            <div class="card flex-fill total-soda-order">
                <div class="card-body">
                    <div class="d-flex align-items-center justify-content-between">
                        <span class="avatar avatar-md rounded bg-dark mb-3">
                            <i class="ti ti-user-star fs-16"></i>
                        </span>
                    </div>
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <h2 class="mb-1">{{ $total_soda_order }}</h2>
                            <p class="fs-13">Total Soda/Order</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endcan

    @can('total-dispatch-request')
        <div class="col-xl-3 col-sm-6 d-flex">
            <div class="card flex-fill total-dispatch-request">
                <div class="card-body">
                    <div class="d-flex align-items-center justify-content-between">
                        <span class="avatar avatar-md rounded bg-dark mb-3">
                            <i class="ti ti-businessplan fs-16"></i>
                        </span>
                    </div>
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <h2 class="mb-1">{{ $total_dispatch_order }}</h2>
                            <p class="fs-13">Total Dispatch request</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endcan

    <!------------ Total Raw Materials ---------------->
    @can('total-raw-materials')
        <div class="col-xl-3 col-sm-6 d-flex">
            <div class="card flex-fill total-raw-materials">
                <div class="card-body">
                    <div class="d-flex align-items-center justify-content-between">
                        <span class="avatar avatar-md rounded bg-dark mb-3">
                            <i class="ti ti-package fs-16"></i>
                        </span>
                    </div>
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <h2 class="mb-1">{{ $total_raw_materials }}</h2>
                            <p class="fs-13">Total Raw Materials</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endcan

    <!------------ Total Raw Material Orders ---------------->
    @can('total-raw-material-orders')
        <div class="col-xl-3 col-sm-6 d-flex">
            <div class="card flex-fill total-raw-material-orders">
                <div class="card-body">
                    <div class="d-flex align-items-center justify-content-between">
                        <span class="avatar avatar-md rounded bg-dark mb-3">
                            <i class="ti ti-clipboard-list fs-16"></i>
                        </span>
                    </div>
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <h2 class="mb-1">{{ $total_raw_material_orders }}</h2>
                            <p class="fs-13">Total Raw Material Orders</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endcan
</div>
{{-- {{dd(Auth::user()->getPermissionsViaRoles())}} --}}
@can('view-weekly-report')
    @include('dashboard.partials.current_day_report_widget')
    @include('weekly_report.partials.change-date-modal')
@endcan

@can('raw-material-daily-summary')
    @if ($rm_daily_summary)
        @include('dashboard.partials.rm_daily_summary_widget')
    @endif
@endcan

@push('datatable-scripts')
    @include('partials.datatable-scripts')
@endpush

<div class="row">
    @can('recent-dealers')
        <div class="col-xxl-4 col-xl-6 d-flex">
            <div class="card flex-fill recent-cards w-100">
                <div class="card-header pb-2 d-flex align-items-center justify-content-between flex-wrap">
                    <h5 class="mb-2">Recent Dealers</h5>
                    <a href="{{ route('dealer.index') }}" class="btn btn-light btn-md mb-2">View All</a>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive custom-table">
                        <table class="table table-hover table-nowrap mb-0 dataTable no-footer dashboard-recent-table w-100" id="dashboard_dealers_table">
                            <thead class="table-light">
                                <tr>
                                    <th>Sr</th>
                                    <th>Dealer</th>
                                    <th>City</th>
                                </tr>
                            </thead>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    @endcan

    @can('recent-soda-orders')
        <div class="col-xxl-4 col-xl-6 d-flex">
            <div class="card flex-fill recent-cards w-100">
                <div class="card-header pb-2 d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <h5 class="mb-2">Recent Soda/Orders</h5>
                    <a href="{{ route('order.index') }}" class="btn btn-light btn-md mb-2">View All</a>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive custom-table">
                        <table class="table table-hover table-nowrap mb-0 dataTable no-footer dashboard-recent-table w-100" id="dashboard_soda_orders_table">
                            <thead class="table-light">
                                <tr>
                                    <th>Sr</th>
                                    <th>Order ID</th>
                                    <th>Dealer</th>
                                    <th>Date</th>
                                </tr>
                            </thead>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    @endcan

    @can('recent-dispatch-request')
        <div class="col-xxl-4 col-xl-6 d-flex">
            <div class="card flex-fill recent-cards w-100">
                <div class="card-header pb-2 d-flex align-items-center justify-content-between flex-wrap">
                    <h5 class="mb-2">Recent Dispatch Request</h5>
                    <a href="{{ route('dispatch.index') }}" class="btn btn-light btn-md mb-2">View All</a>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive custom-table">
                        <table class="table table-hover table-nowrap mb-0 dataTable no-footer dashboard-recent-table w-100" id="dashboard_dispatches_table">
                            <thead class="table-light">
                                <tr>
                                    <th>Sr</th>
                                    <th>Product</th>
                                    <th>Order ID</th>
                                    <th>Date</th>
                                </tr>
                            </thead>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    @endcan
</div>

<div class="row">
    @can('raw-material-orders')
        <div class="col-xxl-12 col-xl-12 d-flex">
            <div class="card flex-fill recent-cards w-100">
                <div class="card-header pb-2 d-flex align-items-center justify-content-between flex-wrap">
                    <h5 class="mb-8">Raw Material Orders</h5>
                    <a href="{{ route('raw-material.order.index') }}" class="btn btn-light btn-md mb-2">View All</a>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive custom-table">
                        <table class="table table-hover table-nowrap mb-0 dataTable no-footer dashboard-recent-table w-100" id="dashboard_rm_orders_table">
                            <thead class="table-light">
                                <tr>
                                    <th>Sr</th>
                                    <th>Order ID</th>
                                    <th>Supplier Broker</th>
                                    <th>Supplier</th>
                                    <th>Order Date</th>
                                    <th class="text-end">Total Qty</th>
                                </tr>
                            </thead>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    @endcan

    @can('raw-material-received-onroad')
        <div class="col-xxl-12 col-xl-12 d-flex">
            <div class="card flex-fill recent-cards w-100">
                <div class="card-header pb-2 d-flex align-items-center justify-content-between flex-wrap">
                    <h5 class="mb-8">Raw Material Received OnRoad</h5>
                    <a href="{{ route('raw-material.receive.index') }}" class="btn btn-light btn-md mb-2">View All</a>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive custom-table">
                        <table class="table table-hover table-nowrap mb-0 dataTable no-footer dashboard-recent-table w-100" id="dashboard_rm_receives_table">
                            <thead class="table-light">
                                <tr>
                                    <th>Sr</th>
                                    <th>Order ID</th>
                                    <th>Supplier Order ID</th>
                                    <th>Category</th>
                                    <th>Material</th>
                                    <th class="text-end">Qty (tons)</th>
                                    <th>Freight</th>
                                    <th>Received Date</th>
                                </tr>
                            </thead>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    @endcan
</div>

@can('add-dispatch')
    @include('dispatch_management.partials.dashboard_dispatch_modal')
@endcan

@endsection
@section('script')
    @include('dispatch_management.partials.late-fee-dispatch-script')
<script>
withDataTable(function($) {
    var dashboardRecentDtDefaults = {
        pageLength: 10,
        deferRender: true,
        processing: true,
        serverSide: false,
        paging: false,
        info: false,
        lengthChange: false,
        searching: false,
        ordering: true,
        responsive: false,
        autoWidth: false,
        order: [],
        dom: 'rt',
        language: {
            emptyTable: 'No records found.',
            loadingRecords: '',
            processing: ''
        }
    };

    function dashboardTextSort(data, type) {
        if (type === 'sort' || type === 'type') {
            return $('<div>').html(data || '').text().trim().toLowerCase();
        }
        return data;
    }

    function dashboardKeySort(data, type, row, key) {
        if (type === 'sort' || type === 'type') {
            return row && row[key] != null ? row[key] : '';
        }
        return data;
    }

    function initDashboardRecentTable(selector, url, columns) {
        if (!$(selector).length) {
            return null;
        }

        var ajaxConfig = buildDataTableAjax(url);
        var table = $(selector).DataTable($.extend(true, {}, dashboardRecentDtDefaults, {
            ajax: ajaxConfig,
            columns: columns,
            drawCallback: function() {
                $(selector).addClass('dashboard-recent-table w-100');
            }
        }));
        ajaxConfig._bindTable(table);

        return table;
    }

    @can('recent-dealers')
    initDashboardRecentTable('#dashboard_dealers_table', @json(route('dashboard.data.dealers')), [
        { data: 'DT_RowIndex', title: 'Sr', name: 'DT_RowIndex', orderable: false, searchable: false },
        { data: 'dealer_name', title: 'Dealer', name: 'dealer_name', render: dashboardTextSort },
        { data: 'city_name', title: 'City', name: 'city_name', render: dashboardTextSort }
    ]);
    @endcan

    @can('recent-soda-orders')
    initDashboardRecentTable('#dashboard_soda_orders_table', @json(route('dashboard.data.soda-orders')), [
        { data: 'DT_RowIndex', title: 'Sr', name: 'DT_RowIndex', orderable: false, searchable: false },
        { data: 'order_ref', title: 'Order ID', name: 'unique_order_id', render: dashboardTextSort },
        { data: 'dealer_name', title: 'Dealer', name: 'dealer_name', render: dashboardTextSort },
        { data: 'order_date', title: 'Date', name: 'order_date', render: function (data, type, row) {
            return dashboardKeySort(data, type, row, 'order_date_sort');
        } }
    ]);
    @endcan

    @can('recent-dispatch-request')
    initDashboardRecentTable('#dashboard_dispatches_table', @json(route('dashboard.data.dispatches')), [
        { data: 'DT_RowIndex', title: 'Sr', name: 'DT_RowIndex', orderable: false, searchable: false },
        { data: 'product_info', title: 'Product', name: 'product_info', render: dashboardTextSort },
        { data: 'order_ref', title: 'Order ID', name: 'order_ref', render: dashboardTextSort },
        { data: 'dispatch_date', title: 'Date', name: 'dispatch_date', render: function (data, type, row) {
            return dashboardKeySort(data, type, row, 'dispatch_date_sort');
        } }
    ]);
    @endcan

    @can('raw-material-orders')
    initDashboardRecentTable('#dashboard_rm_orders_table', @json(route('dashboard.data.raw-material-orders')), [
        { data: 'DT_RowIndex', title: 'Sr', name: 'DT_RowIndex', orderable: false, searchable: false },
        { data: 'order_ref', title: 'Order ID', name: 'order_unique_id', render: dashboardTextSort },
        { data: 'supplier_broker_name', title: 'Supplier Broker', name: 'supplier_broker_name', render: dashboardTextSort },
        { data: 'supplier_name', title: 'Supplier', name: 'supplier_name', render: dashboardTextSort },
        { data: 'order_date', title: 'Order Date', name: 'order_date', render: function (data, type, row) {
            return dashboardKeySort(data, type, row, 'order_date_sort');
        } },
        { data: 'total_qty', title: 'Total Qty', name: 'total_qty', className: 'text-end', render: function (data, type, row) {
            return dashboardKeySort(data, type, row, 'total_qty_sort');
        } }
    ]);
    @endcan

    @can('raw-material-received-onroad')
    initDashboardRecentTable('#dashboard_rm_receives_table', @json(route('dashboard.data.raw-material-receives')), [
        { data: 'DT_RowIndex', title: 'Sr', name: 'DT_RowIndex', orderable: false, searchable: false },
        { data: 'order_ref', title: 'Order ID', name: 'order_ref', render: dashboardTextSort },
        { data: 'supplier_order_id', title: 'Supplier Order ID', name: 'supplier_order_id', render: dashboardTextSort },
        { data: 'category_name', title: 'Category', name: 'category_name', render: dashboardTextSort },
        { data: 'material_name', title: 'Material', name: 'material_name', render: dashboardTextSort },
        { data: 'qty', title: 'Qty (tons)', name: 'qty', className: 'text-end', render: function (data, type, row) {
            return dashboardKeySort(data, type, row, 'qty_sort');
        } },
        { data: 'freight_html', title: 'Freight', name: 'freight_html', render: function (data, type, row) {
            return dashboardKeySort(data, type, row, 'freight_sort');
        } },
        { data: 'received_date', title: 'Received Date', name: 'received_date', render: function (data, type, row) {
            return dashboardKeySort(data, type, row, 'received_date_sort');
        } }
    ]);
    @endcan

    @can('raw-material-daily-summary')
    @if ($rm_daily_summary)
    function formatRmQty(value) {
        var n = Number(value || 0);
        if (!isFinite(n)) n = 0;
        return n.toLocaleString(undefined, { maximumFractionDigits: 3 });
    }

    function updateRmSummaryTotals(totals) {
        totals = totals || {};
        var top = totals || {};
        $('#rmKpiOrderedQty').text(formatRmQty(top.ordered_qty));
        $('#rmKpiOnRoadQty').text(formatRmQty(top.on_road_qty));
        $('#rmKpiUnloadingQty').text(formatRmQty(top.unloading_qty));
        $('#rmKpiPendingQty').text(formatRmQty(top.pending_not_on_road));

        var pending = top.pending || {};
        var received = top.received || {};
        var grand = top.grand || {};

        $('#rmFootPendingQty').text(formatRmQty(pending.qty));
        $('#rmFootPendingAvg').text(Number(pending.average || 0).toFixed(3));
        $('#rmFootPendingAmt').text(Number(pending.amount || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }));

        $('#rmFootReceivedQty').text(formatRmQty(received.qty));
        $('#rmFootReceivedAvg').text(Number(received.average || 0).toFixed(3));
        $('#rmFootReceivedAmt').text(Number(received.amount || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }));

        $('#rmFootGrandQty').text(formatRmQty(grand.qty));
        $('#rmFootExtraQty').text(formatRmQty(top.extra_qty));
        $('#rmFootGrandAvg').text(Number(grand.average || 0).toFixed(3));
        $('#rmFootGrandPendingAmt').text(Number(pending.amount || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
        $('#rmFootGrandReceivedAmt').text(Number(received.amount || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
    }

    var rmSummaryAjax = buildDataTableAjax(@json(route('dashboard.data.rm-daily-summary')), {
        data: function(d) {
            d.rm_material_id = $('#rmMaterialFilter').val() || 'all';
            d.rm_date_from = $('#rmDateFrom').val() || '';
            d.rm_date_to = $('#rmDateTo').val() || '';
        }
    });

    var dashboardSummaryDtDefaults = {
        pageLength: 25,
        deferRender: true,
        processing: true,
        serverSide: true,
        lengthChange: false,
        searching: true,
        ordering: true,
        responsive: false,
        autoWidth: false,
        order: [],
        dom: 'rt<"rm-summary-dt-footer row align-items-center g-2"<"col-sm-6"i><"col-sm-6"p>>',
        language: {
            emptyTable: 'No records found.',
            loadingRecords: '',
            processing: '',
            info: 'Showing _START_ to _END_ of _TOTAL_ entries',
            infoEmpty: 'No entries to show',
            paginate: {
                previous: 'Previous',
                next: 'Next'
            }
        }
    };

    var rmSummaryTable = $('#rm_daily_summary_table').DataTable($.extend(true, {}, dashboardSummaryDtDefaults, {
        ajax: $.extend(true, {}, rmSummaryAjax, {
            dataSrc: function(json) {
                if (json.totals) {
                    updateRmSummaryTotals(json.totals);
                }
                return json.data;
            }
        }),
        initComplete: function() {
            var $filter = $('#rm_daily_summary_table_filter');
            if ($filter.length) {
                $filter.appendTo('#rmSummarySearchSlot');
                $filter.find('input').attr('placeholder', 'Search summary...');
            }

            var $footer = $('#rm_daily_summary_table_wrapper .rm-summary-dt-footer');
            if ($footer.length) {
                $footer.appendTo('#rmSummaryDtFooter');
            }

            $('#rm_daily_summary_table').addClass('dashboard-rm-summary-table w-100');
        },
        columns: [
            { data: 'DT_RowIndex', title: 'Sr', name: 'DT_RowIndex', orderable: false, searchable: false },
            { data: 'order_date', title: 'Date', name: 'order_date_sort' },
            { data: 'supplier_broker_name', title: 'Supplier Broker', name: 'supplier_broker_name' },
            { data: 'party_name', title: 'Party Name', name: 'party_name' },
            { data: 'material_name', title: 'Material', name: 'material_name' },
            { data: 'total_qty_fmt', title: 'Total Qty', name: 'total_qty', className: 'text-end' },
            { data: 'extra_qty_fmt', title: 'Extra Qty', name: 'extra_qty', className: 'text-end' },
            { data: 'on_road_qty_fmt', title: 'On Road', name: 'on_road_qty', className: 'text-end' },
            { data: 'unloading_qty_fmt', title: 'Unloading', name: 'unloading_qty', className: 'text-end' },
            { data: 'pending_qty_fmt', title: 'Pending', name: 'pending_qty', className: 'text-end' },
            { data: 'rate_fmt', title: 'Rate', name: 'rate', className: 'text-end' },
            { data: 'average_fmt', title: 'Avg', name: 'average', className: 'text-end' },
            { data: 'pending_amount_fmt', title: 'Pending Amt', name: 'pending_amount', className: 'text-end' },
            { data: 'received_amount_fmt', title: 'Received Amt', name: 'received_amount', className: 'text-end' },
            { data: 'freight_fmt', title: 'Freight', name: 'freight', className: 'text-end' }
        ]
    }));
    rmSummaryAjax._bindTable(rmSummaryTable);

    var $form = $('#rmDailySummaryFilterForm');
    $('#rmMaterialFilter').on('change', function() {
        rmSummaryTable.ajax.reload();
    });

    if (typeof flatpickr !== 'undefined') {
        flatpickr('#rmDateFrom', {
            dateFormat: 'Y-m-d',
            altInput: true,
            altFormat: 'd-m-Y',
            allowInput: true,
            defaultDate: @json($rm_date_from),
            onChange: function() {
                rmSummaryTable.ajax.reload();
            },
        });

        flatpickr('#rmDateTo', {
            dateFormat: 'Y-m-d',
            altInput: true,
            altFormat: 'd-m-Y',
            allowInput: true,
            defaultDate: @json($rm_date_to),
            onChange: function() {
                rmSummaryTable.ajax.reload();
            },
        });
    }
    @endif
    @endcan
});
</script>

@can('add-dispatch')
    @include('dispatch_management.partials.status-field-script')
    <script>
        $(document).ready(function() {
            var TRUCKS_URL = '{{ route('dispatch.transporterTrucks', ':id') }}';
            var ORDERS_URL = @json(route('dashboard.data.dispatch-form-orders'));
            var dashboardDispatchEligible = true;
            var dispatchOrdersLoaded = false;

            function loadDispatchOrders(callback) {
                var $sel = $('#dashboardDispatchOrderId');
                if (dispatchOrdersLoaded) {
                    if (typeof callback === 'function') {
                        callback();
                    }
                    return;
                }

                $sel.prop('disabled', true).html('<option value="">Loading orders…</option>');

                $.get(ORDERS_URL)
                    .done(function(data) {
                        var html = '<option value="">-- Select Order --</option>';
                        var savedOrder = @json(old('order_id'));
                        $.each(data.orders || [], function(i, order) {
                            var selected = String(savedOrder) === String(order.id) ? ' selected' : '';
                            html += '<option value="' + order.id + '" data-form-url="' + order.form_url + '" data-order-type="' + (order.order_type || 'soda') + '"' + selected + '>' +
                                $('<span>').text(order.label).html() + '</option>';
                        });
                        $sel.html(html).prop('disabled', false);
                        dispatchOrdersLoaded = true;
                        if (typeof callback === 'function') {
                            callback();
                        }
                    })
                    .fail(function() {
                        $sel.html('<option value="">Could not load orders</option>').prop('disabled', false);
                    });
            }

            function loadTrucksForTransporter(transporterId, $truckSelect, $contactInput, opts) {
                opts = opts || {};
                if (!transporterId) {
                    $truckSelect.html('<option value="">-- Select Transporter First --</option>').prop('disabled',
                        true);
                    return;
                }
                $truckSelect.html('<option value="">Loading trucks…</option>').prop('disabled', true);
                $.get(TRUCKS_URL.replace(':id', transporterId))
                    .done(function(data) {
                        var html = '<option value="">-- Select Truck Number --</option>';
                        if (data.trucks && data.trucks.length) {
                            $.each(data.trucks, function(i, truck) {
                                html += '<option value="' + $('<span>').text(truck.truck_number)
                                    .html() + '">' +
                                    $('<span>').text(truck.truck_number).html() + '</option>';
                            });
                        } else {
                            html += '<option value="" disabled>No trucks found for this transporter</option>';
                        }
                        $truckSelect.html(html).prop('disabled', false);
                        if (opts.setTruckNumber) {
                            if ($truckSelect.find('option[value="' + opts.setTruckNumber + '"]').length === 0) {
                                $truckSelect.append('<option value="' + $('<span>').text(opts.setTruckNumber)
                                    .html() + '">' + $('<span>').text(opts.setTruckNumber).html() +
                                    '</option>');
                            }
                            $truckSelect.val(opts.setTruckNumber);
                        }
                        if (opts.setDriverContact !== undefined && opts.setDriverContact !== null) {
                            $contactInput.val(opts.setDriverContact);
                        } else if (opts.autoFillContact && data.phone) {
                            $contactInput.val(data.phone);
                        }
                    })
                    .fail(function() {
                        $truckSelect.html('<option value="">-- Select Truck Number --</option>').prop(
                            'disabled', false);
                    });
            }

            var dashboardSubProducts = [];
            var dashboardMainNames = {};

            /* The main product of the order line is never offered as its own sub product. */
            function subProductsForLine() {
                var mainId = String($('#dashboardDispatchOrderItemId option:selected').data('product-id') || '');
                return dashboardSubProducts.filter(function (product) { return String(product.id) !== mainId; });
            }

            function fillSubProducts() {
                var $select = $('#dashboardDispatchSubProduct').empty()
                    .append($('<option>', { value: '', text: '— Select sub product —' }));
                subProductsForLine().forEach(function (product) {
                    $('<option>', { value: product.id, text: product.name + (product.unit ? ' (' + product.unit + ')' : '') })
                        .attr('data-price', product.price || 0)
                        .appendTo($select);
                });
                $('#dashboardDispatchSubPrice').val('');
                var mainName = dashboardMainNames[$('#dashboardDispatchOrderItemId option:selected').data('product-id')];
                $('#dashboardMainReference').text(mainName ? 'Main: ' + mainName : '');
            }

            var extraSubs = window.extraSubProducts('#dashboardExtraSubs', {
                products: subProductsForLine,
                first: function () { return { productId: $('#dashboardDispatchSubProduct').val(), kg: $('#dashboardDispatchKg').val() }; },
                remaining: function () { return $('#dashboardDispatchOrderItemId option:selected').data('pending'); },
                onChange: function () { refreshDashboardFreightPreview(); }
            });

            function resetProductSelect(message) {
                extraSubs.toggle(false);
                $('#dashboardDispatchOrderItemId')
                    .html('<option value="">' + (message || '-- Select Order First --') + '</option>')
                    .prop('disabled', true)
                    .val('');
                $('#dashboardDispatchProductId').val('');
                $('#dashboardDispatchPendingHint').text('');
            }

            function updateDashboardQtyLabel(unit) {
                var label = unit ? ('No of ' + unit) : @json(\App\Support\ProductUnit::quantityFieldLabel());
                $('#dashboardDispatchQtyLabel').text(label);
            }

            function populateProductSelect(items) {
                var $sel = $('#dashboardDispatchOrderItemId');
                var html = '<option value="">-- Select Product --</option>';
                $.each(items, function(i, item) {
                    dashboardMainNames[item.product_id] = item.product_name;
                    var disabled = item.disabled ? ' disabled' : '';
                    html += '<option value="' + item.id + '" data-product-id="' + item.product_id +
                        '" data-product-unit="' + (item.product_unit || '') +
                        '" data-unit-price="' + (item.unit_price || 0) +
                        '" data-pending="' + item.pending + '" data-uses-kg="' + (item.uses_kg ? '1' : '0') + '"' + disabled + '>' +
                        item.product_name + (item.price_basis ? (' · ' + item.price_basis) : '') + (item.uses_kg
                            ? (' — Remaining: ' + item.pending + ' KG')
                            : (' — Ordered: ' + item.qty + ', Pending: ' + item.pending)) +
                        '</option>';
                });
                $sel.html(html).prop('disabled', false);
                updateDashboardQtyLabel('');
            }

            function showBlockedAlert(blocking) {
                var msg = 'Order <strong>' + blocking.unique_order_id + '</strong> (' + blocking.order_date +
                    ') must be fully dispatched first. ' +
                    '<a href="' + blocking.history_url + '" class="alert-link">Go to pending order</a>';
                $('#dashboardDispatchBlockedAlert').html(msg).removeClass('d-none');
                dashboardDispatchEligible = false;
                resetProductSelect('Dispatch blocked for this order');
                $('#dashboardSaveDispatchBtn').prop('disabled', true);
            }

            function hideBlockedAlert() {
                $('#dashboardDispatchBlockedAlert').addClass('d-none').empty();
                dashboardDispatchEligible = true;
                $('#dashboardSaveDispatchBtn').prop('disabled', false);
            }

            function loadOrderItems(orderId) {
                hideBlockedAlert();
                resetProductSelect(orderId ? 'Loading products…' : '-- Select Order First --');
                if (!orderId) {
                    return;
                }
                var formUrl = $('#dashboardDispatchOrderId option:selected').data('form-url');
                $.get(formUrl)
                    .done(function(data) {
                        if (!data.eligible) {
                            showBlockedAlert(data.blocking_order);
                            return;
                        }
                        populateProductSelect(data.items || []);
                        dashboardSubProducts = data.products || [];
                        fillSubProducts();
                        var savedItem = '{{ old('order_item_id') }}';
                        if (savedItem) {
                            $('#dashboardDispatchOrderItemId').val(savedItem).trigger('change');
                        }
                    })
                    .fail(function() {
                        resetProductSelect('Could not load products');
                    });
            }

            flatpickr('#dashboardDispatchDate', {
                dateFormat: 'Y-m-d',
                altInput: true,
                altFormat: 'd-m-Y',
                allowInput: true,
                defaultDate: '{{ old('dispatch_date') }}' || 'today',
                onChange: function() {
                    $('#dispatch_date-error').text('');
                    $('#dashboardDispatchDate').next('.flatpickr-input').removeClass('is-invalid');
                }
            });

            function syncDashboardLateFeeDispatch() {
                var retail = $('#dashboardDispatchOrderId option:selected').data('order-type') === 'retail';
                var $link = $('#dashboard_late_fee_dispatch_id').closest('.late-fee-dispatch-link');
                $link.toggle(!retail);
                if (retail) {
                    $('#dashboard_late_fee_dispatch_id').val('');
                }
            }

            $('#dashboardDispatchOrderId').on('change', function() {
                loadOrderItems($(this).val());
                syncDashboardLateFeeDispatch();
                if ($('#dashboardDispatchOrderId option:selected').data('order-type') === 'retail') {
                    return;
                }
                window.loadLateFeeDispatches(
                    $('#dashboard_late_fee_dispatch_id'),
                    $(this).val(),
                    $('#dashboard_late_fee_dispatch_id').attr('data-selected'),
                    '',
                    true
                );
            });

            function refreshDashboardFreightPreview() {
                var qty = parseFloat($('#dashboardDispatchNoBags').val()) || 0;
                var rate = parseFloat($('#dashboardDispatchLessFreight').val()) || 0;
                var usesKg = String($('#dashboardDispatchOrderItemId option:selected').data('uses-kg')) === '1';
                var sub = usesKg && $('#dashboardDispatchLineRole').val() === 'sub';
                var unitPrice = sub
                    ? (parseFloat($('#dashboardDispatchSubPrice').val()) || 0)
                    : (parseFloat($('#dashboardDispatchOrderItemId').find(':selected').data('unit-price')) || 0);
                var qtyKg = usesKg ? (parseFloat($('#dashboardDispatchKg').val()) || 0) : 0;
                var goodsQty = qtyKg > 0 ? qtyKg : qty;
                var $preview = $('#dashboardLessFreightPreview');
                if (qty <= 0 || unitPrice <= 0) {
                    $preview.text('');
                    return;
                }
                var extra = sub ? extraSubs.totals() : { count: 0, bags: 0, gross: 0 };
                var gross = goodsQty * unitPrice + extra.gross;
                var less = (qty + extra.bags) * rate;
                var finalAmt = Math.max(0, gross - less);
                var fmt = function (n) {
                    return '₹ ' + n.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                };
                var text = extra.count
                    ? (extra.count + 1) + ' sub products = ' + fmt(gross)
                    : goodsQty + (qtyKg > 0 ? ' KG' : '') + ' × ' + fmt(unitPrice) + ' = ' + fmt(gross);
                if (rate > 0) text += ' − less freight ' + fmt(less);
                text += ' = ' + fmt(finalAmt);
                if (less - gross > 0.009) {
                    text += ' · Less freight cannot be more than the goods amount ' + fmt(gross);
                }
                $preview.text(text);
            }

            function toggleDashboardKg() {
                var usesKg = String($('#dashboardDispatchOrderItemId option:selected').data('uses-kg')) === '1';
                var sub = $('#dashboardDispatchLineRole').val() === 'sub';
                $('#dashboardRoleWrap, #dashboardBagKgWrap, #dashboardKgWrap').toggleClass('d-none', !usesKg);
                $('#dashboardSubWrap, #dashboardSubPriceWrap').toggleClass('d-none', !usesKg || !sub);
                extraSubs.toggle(usesKg && sub);
                $('#dashboardDispatchNoBags').prop('readonly', usesKg);
                if (usesKg && sub && $('#dashboardDispatchSubProduct').val()) {
                    $('#dashboardDispatchProductId').val($('#dashboardDispatchSubProduct').val());
                    if (!(parseFloat($('#dashboardDispatchSubPrice').val()) > 0)) {
                        var selectedPrice = parseFloat($('#dashboardDispatchSubProduct option:selected').data('price')) || 0;
                        if (selectedPrice > 0) $('#dashboardDispatchSubPrice').val(selectedPrice);
                    }
                }
                if (usesKg) {
                    var bagKg = parseFloat($('#dashboardDispatchBagKg').val()) || 0;
                    var qtyKg = parseFloat($('#dashboardDispatchKg').val()) || 0;
                    if (bagKg > 0 && qtyKg > 0) {
                        var bags = qtyKg / bagKg;
                        if (Math.abs(bags - Math.round(bags)) < 0.001) {
                            $('#dashboardDispatchNoBags').val(Math.round(bags));
                        } else {
                            $('#dashboardDispatchNoBags').val('');
                        }
                    } else {
                        $('#dashboardDispatchNoBags').val('');
                    }
                }
            }

            $('#dashboardDispatchOrderItemId').on('change', function () {
                fillSubProducts();
                extraSubs.reset();
            });
            $('#dashboardDispatchSubProduct').on('change', function () {
                var selectedPrice = parseFloat($(this).find('option:selected').data('price')) || 0;
                $('#dashboardDispatchSubPrice').val(selectedPrice > 0 ? selectedPrice : '');
            });
            $('#dashboardDispatchOrderItemId, #dashboardDispatchLineRole, #dashboardDispatchSubProduct, #dashboardDispatchBagKg, #dashboardDispatchKg, #dashboardDispatchSubPrice').on('change input', function() {
                var $opt = $('#dashboardDispatchOrderItemId').find(':selected');
                var pending = $opt.data('pending');
                var unit = $opt.data('product-unit') || '';
                var usesKg = String($opt.data('uses-kg')) === '1';
                if (!usesKg || $('#dashboardDispatchLineRole').val() !== 'sub') {
                    $('#dashboardDispatchProductId').val($opt.data('product-id') || '');
                }
                $('#dashboardDispatchQtyLabel').text(usesKg ? 'Calculated bags' : (unit ? ('No of ' + unit) : @json(\App\Support\ProductUnit::quantityFieldLabel())));
                $('#dashboardDispatchPendingHint').text($opt.val()
                    ? (usesKg ? 'Remaining contract: ' + pending + ' KG' : 'Available pending qty: ' + pending + (unit ? ' ' + unit : ''))
                    : '');
                toggleDashboardKg();
                refreshDashboardFreightPreview();
            });
            $('#dashboardDispatchNoBags, #dashboardDispatchLessFreight, #dashboardDispatchSubPrice, #dashboardDispatchKg').on('input change', refreshDashboardFreightPreview);

            $('#dashboardDispatchTransport').on('change', function() {
                loadTrucksForTransporter($(this).val(), $('#dashboardDispatchTruckNumber'),
                    $('#dashboardDispatchDriverContact'), {
                        autoFillContact: true
                    });
            });

            $('#dashboardDispatchModal').on('show.bs.modal', function() {
                $('#dashboardDispatchTruckNumber')
                    .html('<option value="">-- Select Transporter First --</option>')
                    .prop('disabled', true);
                loadDispatchOrders();
            });

            $.validator.addMethod('lateFeeDispatchRequired', function (value, element) {
                var fee = parseFloat($(element).closest('form').find('[name="accrued_late_fee"]').val());
                if (isNaN(fee) || fee <= 0) {
                    return true;
                }

                return $.trim(value || '') !== '';
            }, 'Please select the dispatch this late fee is for.');

            $.validator.addMethod('maxDashboardPending', function(value) {
                if (!dashboardDispatchEligible) return false;
                var $opt = $('#dashboardDispatchOrderItemId').find(':selected');
                if (!$opt.val()) return true;
                return parseInt(value) <= (parseInt($opt.data('pending')) || 0);
            }, 'The entered quantity cannot exceed the pending quantity.');

            $('#dashboardDispatchForm').validate({
                ignore: ':hidden:not(#dashboardDispatchDate)',
                rules: {
                    order_id: {
                        required: true
                    },
                    order_item_id: {
                        required: true
                    },
                    no_of_bags: {
                        required: true,
                        number: true,
                        min: 1,
                        maxDashboardPending: true
                    },
                    less_freight_per_qty: {
                        number: true,
                        min: 0
                    },
                    dispatch_date: {
                        required: true
                    },
                    transport_id: {
                        required: true
                    },
                    truck_number: {
                        required: true
                    },
                    driver_contact: {
                        required: true
                    },
                    status: {
                        required: true
                    },
                    partial_paid_amount: {
                        dispatchPartialAmount: true
                    },
                    accrued_late_fee: {
                        number: true,
                        min: 0
                    },
                    late_fee_dispatch_id: {
                        lateFeeDispatchRequired: true
                    },
                },
                messages: {
                    order_id: {
                        required: 'Please select an order.'
                    },
                    order_item_id: {
                        required: 'Please select a product.'
                    },
                    no_of_bags: {
                        required: @json(\App\Support\ProductUnit::requiredMessage())
                    },
                    dispatch_date: {
                        required: 'Please select a dispatch date.'
                    },
                    transport_id: {
                        required: 'Please select a transporter.'
                    },
                    truck_number: {
                        required: 'Please select a truck number.'
                    },
                    driver_contact: {
                        required: 'Driver contact is required.'
                    },
                    status: {
                        required: 'Please select a payment status.'
                    },
                    partial_paid_amount: {
                        dispatchPartialAmount: 'Please enter the paid amount.'
                    },
                    accrued_late_fee: {
                        number: 'Please enter a valid late fee.',
                        min: 'Late fee cannot be negative.'
                    },
                },
                errorElement: 'span',
                errorClass: 'text-danger small d-block mt-1',
                errorPlacement: function(error, element) {
                    if (element.attr('name') === 'partial_paid_amount') {
                        error.appendTo('#dashboard_partial_paid_amount-error');
                        return;
                    }
                    if (element.attr('name') === 'late_fee_dispatch_id') {
                        error.appendTo('#dashboard_late_fee_dispatch_id-error');
                        return;
                    }
                    var $target = $('#' + element.attr('name') + '-error');
                    if ($target.length) {
                        $target.html(error);
                    } else if (element.attr('name') === 'status') {
                        error.appendTo('#status-error');
                    } else if (element.attr('id') === 'dashboardDispatchDate') {
                        error.appendTo('#dispatch_date-error');
                    } else {
                        error.insertAfter(element);
                    }
                },
                highlight: function(el) {
                    var $e = $(el);
                    $e.attr('id') === 'dashboardDispatchDate' ? $e.next('.flatpickr-input').addClass(
                        'is-invalid') : $e.addClass('is-invalid');
                },
                unhighlight: function(el) {
                    var $e = $(el);
                    $e.attr('id') === 'dashboardDispatchDate' ? $e.next('.flatpickr-input').removeClass(
                        'is-invalid') : $e.removeClass('is-invalid');
                },
                submitHandler: function(form) {
                    if (!dashboardDispatchEligible) {
                        return false;
                    }
                    var $form = $(form);
                    $form.find('select:disabled, input:disabled, textarea:disabled').prop('disabled', false);
                    $form.find('.field-error').empty();
                    if (extraSubs.error()) {
                        return false;
                    }
                    var $btn = $form.find('[type="submit"]').prop('disabled', true);
                    $.ajax({
                        url: $form.attr('action'),
                        method: 'POST',
                        data: $form.serialize(),
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                        },
                        success: function (res) {
                            window.location.href = (res && res.redirect) ? res.redirect : window.location.href;
                        },
                        error: function (xhr) {
                            $btn.prop('disabled', false);
                            var errors = xhr.responseJSON && xhr.responseJSON.errors;
                            if (xhr.status === 422 && errors) {
                                $.each(errors, function (key, msgs) {
                                    key = key.split('.')[0];
                                    var $target = $('#' + key + '-error, #dashboard_' + key + '-error').first();
                                    if ($target.length) {
                                        $target.text(msgs[0]);
                                    }
                                });
                                return;
                            }
                            if (typeof show_error === 'function') {
                                show_error((xhr.responseJSON && xhr.responseJSON.message) || 'Could not save dispatch.');
                            }
                        }
                    });
                },
            });

            @if (session('open_dashboard_dispatch_modal') || ($errors->any() && old('from_dashboard')))
                (function() {
                    var savedTransporter = '{{ old('transport_id') }}';
                    var savedTruck = '{{ old('truck_number') }}';
                    var savedContact = '{{ old('driver_contact') }}';
                    var savedOrder = '{{ old('order_id') }}';

                    loadDispatchOrders(function() {
                        if (savedOrder) {
                            $('#dashboardDispatchOrderId').val(savedOrder);
                            loadOrderItems(savedOrder);
                            syncDashboardLateFeeDispatch();
                            if ($('#dashboardDispatchOrderId option:selected').data('order-type') !== 'retail') {
                                window.loadLateFeeDispatches(
                                    $('#dashboard_late_fee_dispatch_id'),
                                    savedOrder,
                                    $('#dashboard_late_fee_dispatch_id').attr('data-selected'),
                                    '',
                                    true
                                );
                            }
                        }

                        if (savedTransporter) {
                            $('#dashboardDispatchTransport').val(savedTransporter);
                            loadTrucksForTransporter(savedTransporter, $('#dashboardDispatchTruckNumber'),
                                $('#dashboardDispatchDriverContact'), {
                                    setTruckNumber: savedTruck,
                                    setDriverContact: savedContact || null
                                });
                        }

                        (new bootstrap.Modal(document.getElementById('dashboardDispatchModal'))).show();
                    });
                })();
            @endif
        });
    </script>
@endcan

@can('view-weekly-report')
    @include('weekly_report.partials.order-picker-script')
    @include('weekly_report.partials.workspace-scripts')
    @include('weekly_report.partials.quick-add-scripts')
    <script>
    $(function () {
        if ($('.wr-dash-flatpickr').length && typeof flatpickr !== 'undefined') {
            flatpickr('.wr-dash-flatpickr', {
                dateFormat: 'Y-m-d',
                altInput: true,
                altFormat: 'd-m-Y',
                allowInput: true,
            });
        }

        if ($('#wrDashSingleDate').length && typeof flatpickr !== 'undefined') {
            flatpickr('#wrDashSingleDate', {
                dateFormat: 'Y-m-d',
                altInput: true,
                altFormat: 'd-m-Y',
                allowInput: true,
            });

            $('#wrDashSingleDate').on('change', function () {
                var val = $(this).val();
                if (val) {
                    window.location.href = "{{ route('dashboard') }}?wr_date=" + encodeURIComponent(val);
                }
            });
        }
    });
    </script>
@endcan
@endsection
