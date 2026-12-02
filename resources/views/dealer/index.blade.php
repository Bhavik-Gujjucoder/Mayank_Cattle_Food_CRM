@extends('layouts.main')
@section('title')
    {{ $page_title }}
@endsection
@section('content')
    <div class="card">
        <div class="card-header">

            <div class="cls-cardhed-part">
                <div class="cls-form-left">
                    <div class="common-hed-form cls-form-serc">
                        <div class="icon-form">
                            <span class="form-icon"><i class="ti ti-search"></i></span>
                            <input type="text" class="form-control" id="customSearch" placeholder="Search">
                        </div>
                    </div>
                    <div class="common-hed-form cls-form-select-input">
                        <label class="col-form-label">Brand </label>
                        <select class="form-select select search-dropdown" name="brand_id" id="BrandId">
                            <option value="all">All Brand</option>
                            @foreach ($brands as $brand)
                                <option value="{{ $brand->id }}">{{ $brand->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    @if (!auth()->user()->hasRole('broker'))
                        <div class="common-hed-form cls-form-select-input">
                            <label class="col-form-label">Broker Person</label>
                            <select class="form-select select search-dropdown" name="broker_id" id="broker_id">
                                <option value="all">All Brokers</option>
                                @foreach ($brokers as $broker)
                                    <option value="{{ $broker->id }}">{{ $broker->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="common-hed-form cls-form-select-input">
                            <label class="col-form-label">Start Date</label>
                            <div class="icon-form">
                                <span class="form-icon"><i class="ti ti-calendar-check"></i></span>
                                <input type="text" name="start_date" value="{{ old('start_date') }}" id="startDate"
                                    class="form-control flatpickr" placeholder="DD-MM-YYYY" autocomplete="off">
                            </div>
                        </div>

                        <div class="common-hed-form cls-form-select-input">
                            <label class="col-form-label">End Date</label>
                            <div class="icon-form">
                                <span class="form-icon"><i class="ti ti-calendar-check"></i></span>
                                <input type="text" name="end_date" value="{{ old('end_date') }}" id="endDate"
                                    class="form-control flatpickr" placeholder="DD-MM-YYYY" autocomplete="off">
                            </div>
                        </div>
                    @else
                        <div class="col-sm-12 col-lg-2 col-md-12"></div>
                        <div class="col-sm-12 col-lg-2 col-md-12"></div>
                        <div class="col-sm-12 col-lg-2 col-md-12"></div>
                    @endif

                </div>
                <div class="cls-form-right">
                    <div class="comm-header-right-btn">
                        @can('delete-dealer')
                            <button type="button" class="btn btn-danger" id="bulk_delete_button" style="display: none;">
                                <i class="ti ti-trash me-1"></i>Delete Selected
                            </button>
                        @endcan
                        @can('export-dealer')
                            <button type="button" class="btn btn-primary" id="exportDealer">
                                <i class="ti ti-file-export me-2"></i>Export Dealer
                            </button>
                        @endcan
                        @can('add-dealer')
                            <a href="{{ route('dealer.create') }}" class="btn btn-primary">
                                <i class="ti ti-square-rounded-plus me-2"></i>Add Dealer
                            </a>
                        @endcan
                    </div>
                </div>
            </div>

            {{-- <div class="row align-items-center sale-sec">
                <div class="col-sm-12 col-lg-2 col-md-12 mb-3">
                    <div class="icon-form mb-4 mb-sm-0 mt-4">
                        <span class="form-icon"><i class="ti ti-search"></i></span>
                        <input type="text" class="form-control" id="customSearch" placeholder="Search">
                    </div>
                </div>

                <div class="col-sm-12 col-lg-2 col-md-12">
                    <div class="mb-3">
                        <label class="col-form-label">Brand </label>
                        <select class="form-select select search-dropdown" name="brand_id" id="BrandId">
                            <option value="all">All Brand</option>
                            @foreach ($brands as $brand)
                                <option value="{{ $brand->id }}">{{ $brand->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                @if (!auth()->user()->hasRole('broker'))
                    <div class="col-sm-12 col-lg-2 col-md-12">
                        <div class="mb-3">
                            <label class="col-form-label">Broker Person</label>
                            <select class="form-select select search-dropdown" name="broker_id" id="broker_id">
                                <option value="all">All Brokers</option>
                                @foreach ($brokers as $broker)
                                    <option value="{{ $broker->id }}">{{ $broker->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="col-sm-12 col-lg-2 col-md-12">
                        <div class="mb-3">
                            <label class="col-form-label">Start Date</label>
                            <div class="icon-form">
                                <span class="form-icon"><i class="ti ti-calendar-check"></i></span>
                                <input type="text" name="start_date" value="{{ old('start_date') }}" id="startDate"
                                    class="form-control flatpickr" placeholder="DD-MM-YYYY" autocomplete="off">
                            </div>
                        </div>
                    </div>

                    <div class="col-sm-12 col-lg-2 col-md-12">
                        <div class="mb-3">
                            <label class="col-form-label">End Date</label>
                            <div class="icon-form">
                                <span class="form-icon"><i class="ti ti-calendar-check"></i></span>
                                <input type="text" name="end_date" value="{{ old('end_date') }}" id="endDate"
                                    class="form-control flatpickr" placeholder="DD-MM-YYYY" autocomplete="off">
                            </div>
                        </div>
                    </div>
                @else
                    <div class="col-sm-12 col-lg-2 col-md-12"></div>
                    <div class="col-sm-12 col-lg-2 col-md-12"></div>
                    <div class="col-sm-12 col-lg-2 col-md-12"></div>
                @endif

                <div class="col-sm-12 col-lg-2 col-md-12">
                    <div class="d-flex align-items-center flex-wrap row-gap-2 column-gap-1 justify-content-sm-end btn-cls">
                        @can('export-dealer')
                            <button type="button" class="btn btn-primary" id="exportDealer">
                                <i class="ti ti-file-export me-2"></i>Export Dealer
                            </button>
                        @endcan
                        @can('add-dealer')
                            <a href="{{ route('dealer.create') }}" class="btn btn-primary">
                                <i class="ti ti-square-rounded-plus me-2"></i>Add Dealer
                            </a>
                        @endcan
                    </div>
                </div>

            </div> --}}

        </div>

        <div class="card-body">
            <div class="table-responsive custom-table">
                <table class="table dataTable no-footer" id="dealerTable">
                    <thead class="thead-light">
                        <tr>
                            <th hidden>ID</th>
                            <th class="no-sort">
                                <label class="checkboxs">
                                    <input type="checkbox" id="select-all">
                                    <span class="checkmarks"></span>
                                </label>
                            </th>
                            <th class="no-sort">Sr No</th>
                            <th>Firm / Shop Name</th>
                            <th>Dealer Name</th>
                            <th>Broker</th>
                            <th>Brands</th>
                            <th>Mobile</th>
                            <th>City</th>
                            <th>Code No</th>
                            <th>Date</th>
                            @canany(['edit-dealer', 'delete-dealer'])
                                <th>Action</th>
                            @endcanany
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>
@endsection

@push('datatable-scripts')
    @include('partials.datatable-scripts')
    @can('export-dealer')
        <script src="{{ asset('assets/js/dataTables.buttons.min.js') }}"></script>
        <script src="{{ asset('assets/js/jszip.min.js') }}"></script>
        <script src="{{ asset('assets/js/buttons.html5.min.js') }}"></script>
    @endcan
@endpush

@section('script')
    <script>
    withDataTable(function () {
        $('.search-dropdown').select2({
            placeholder: 'Select'
        });

        const isShowAction = {{ auth()->user()->canAny(['edit-dealer', 'delete-dealer'])? 'true': 'false' }};
        const isShowCheckbox = {{ auth()->user()->can('delete-dealer') ? 'true' : 'false' }};

        var dealerAjax = buildDataTableAjax("{{ route('dealer.index') }}", {
            data: function(d) {
                d.broker_id = $('#broker_id').val();
                d.start_date = $('#startDate').val();
                d.end_date = $('#endDate').val();
                d.brand_id = $('#BrandId').val();
            }
        });
        var dealerTable = $('#dealerTable').DataTable($.extend({}, dataTablePageMemory('#dealerTable', [
            { selector: '#broker_id', key: 'broker_id', select2: true },
            { selector: '#startDate', key: 'start_date' },
            { selector: '#endDate', key: 'end_date' },
            { selector: '#BrandId', key: 'brand_id', select2: true }
        ], '#customSearch'), {
            pageLength: 10,
            deferRender: true,
            processing: true,
            serverSide: true,
            responsive: true,
            dom: 'lrtip',
            order: [
                [0, 'desc']
            ],
            ajax: dealerAjax,
            columns: [                {
                    data: 'id',
                    name: 'id',
                    visible: false,
                    searchable: false
                },
                {
                    data: 'checkbox',
                    name: 'checkbox',
                    orderable: false,
                    searchable: false,
                    visible: isShowCheckbox
                },
                {
                    data: 'DT_RowIndex',
                    name: 'DT_RowIndex',
                    orderable: false,
                    searchable: false
                },
                {
                    data: 'firm_shop_name',
                    name: 'firm_shop_name',
                    searchable: true
                },
                {
                    data: 'applicant_name',
                    name: 'applicant_name',
                    searchable: true
                },
                {
                    data: 'broker_id',
                    name: 'broker_id',
                    searchable: true
                },
                {
                    data: 'brand_id',
                    name: 'brand_id',
                    searchable: false,
                    orderable: false
                },
                {
                    data: 'mobile_no',
                    name: 'mobile_no',
                    searchable: true
                },
                {
                    data: 'city_id',
                    name: 'city_id',
                    searchable: true
                },
                {
                    data: 'code_no',
                    name: 'code_no',
                    searchable: true
                },
                {
                    data: 'created_at',
                    name: 'created_at',
                    searchable: false
                },
                {
                    data: 'action',
                    name: 'action',
                    orderable: false,
                    searchable: false,
                    visible: isShowAction
                }
            ],
        }));
        dealerAjax._bindTable(dealerTable);
        keepDataTablePage(dealerTable);

        /* Custom search */
        bindDebouncedDataTableSearch('#customSearch', dealerTable);

        /* Broker / date filters */
        $('#broker_id, #startDate, #endDate, #BrandId').on('change', function() {
            dealerTable.draw();
        });

        /* Export filtered dealer list */
        /* Export filtered dealer list */
        // $('#exportDealer').on('click', function() {

        //     var rowCount = dealerTable.rows({
        //         filter: 'applied'
        //     }).data().length;

        //     if (rowCount === 0) {
        //         Swal.fire({
        //             title: 'Alert!',
        //             text: 'No data available to download.',
        //             icon: 'warning',
        //             confirmButtonText: 'OK'
        //         });
        //         return;
        //     }

        //     $('#screenLoader').show();

        //     const params = dealerTable.ajax.params();
        //     params.length = -1;
        //     params.start = 0;

        //     $.ajax({
        //         url: dealerTable.ajax.url(),
        //         data: params,
        //         type: 'GET',
        //         success: function(res) {
        //             $('#screenLoader').hide();

        //             if (!res.data || res.data.length === 0) {
        //                 Swal.fire('Alert!', 'No data available to download.', 'warning');
        //                 return;
        //             }

        //             // Build CSV manually — no temp DataTable, no blob URL
        //             var headers = ['Firm / Shop Name', 'Dealer Name', 'Mobile', 'Broker', 'City',
        //                 'Code No', 'Date'
        //             ];

        //             var csvRows = [headers];
        //             res.data.forEach(function(row) {
        //                 console.log(row);
        //                 csvRows.push([
        //                     stripHtml(row.firm_shop_name_export),
        //                     stripHtml(row.applicant_name_export),
        //                     stripHtml(row.mobile_no),
        //                     stripHtml(row.broker_id),
        //                     stripHtml(row.city_id),
        //                     stripHtml(row.code_no),
        //                     stripHtml(row.created_at),
        //                 ]);

        //             });

        //             var csvContent = csvRows.map(function(row) {
        //                 return row.map(function(cell) {
        //                     return '"' + String(cell || '').replace(/"/g, '""') + '"';
        //                 }).join(',');
        //             }).join('\n');

        //             // data: URI avoids blob:http:// warning entirely
        //             var dataUri = 'data:text/csv;charset=utf-8,\uFEFF' + encodeURIComponent(csvContent);
        //             var filename = 'Dealer List - ' + new Date().toISOString().slice(0, 10) + '.csv';

        //             var link = document.createElement('a');
        //             link.setAttribute('href', dataUri);
        //             link.setAttribute('download', filename);
        //             document.body.appendChild(link);
        //             link.click();
        //             document.body.removeChild(link);
        //         },
        //         error: function() {
        //             $('#screenLoader').hide();
        //             Swal.fire('Error', 'Unable to export dealer list. Please try again.', 'error');
        //         }
        //     });
        // });


        // Bind Export Button Click for download excel data
        $('#exportDealer').on('click', function() {
            var rowCount = dealerTable.rows({
                filter: 'applied'
            }).data().length;


            $("#screenLoader").show();
            const params = dealerTable.ajax.params();
            params.length = -1; // or large number
            params.start = 0;

            $.ajax({
                url: dealerTable.ajax.url(),
                data: params,
                type: 'GET',
                success: function(res) {
                    const $tempTable = $('<table id="temp-export-table" style="display:none;"></table>')
                        .appendTo('body');
                    const tempDT = $tempTable.DataTable({
                        data: res.data,
                        columns: [{
                            data: 'firm_shop_name_export',
                            title: 'Firm / Shop Name',
                        }, {
                            data: 'applicant_name_export',
                            title: 'Dealer Name',
                        }, {
                            data: 'broker_id',
                            title: 'Broker',
                        }, {
                            data: 'brand_id',
                            title: 'Brands',
                        }, {
                            data: 'mobile_no',
                            title: 'Mobile',
                        }, {
                            data: 'city_id',
                            title: 'City',
                        }, {
                            data: 'code_no',
                            title: 'Code No.',
                        }, {
                            data: 'created_at',
                            title: 'Created At',
                        }],
                        dom: 'Bfrtip',
                        buttons: [{
                            extend: 'excelHtml5',
                            title: 'Dealers',
                            filename: 'Dealers -' + new Date().toISOString().slice(
                                0, 10),
                            exportOptions: {
                                format: {
                                    body: function(data) {
                                        if (typeof data === 'string') {
                                            return data.replace(/<[^>]*>/g,
                                                ''); // strip HTML
                                        }
                                        return data;
                                    }
                                }
                            }
                        }],
                        paging: false,
                        searching: false,
                        ordering: false,
                        info: false,
                        destroy: true
                    });

                    setTimeout(() => {
                        $("#screenLoader").hide();
                        tempDT.button('.buttons-excel').trigger();

                        // Cleanup after short delay
                        setTimeout(() => {
                            tempDT.destroy();
                            $tempTable.remove();
                        }, 2000);
                    }, 500);
                },
                error: function(xhr, status, error) {
                    console.error('Failed to fetch data for export.', status, error);
                }
            });

        });

        function stripHtml(html) {
            return $('<div>').html(html).text();
        }
        dealerTable.on('draw', function() {
            $('#select-all').prop('checked', false);
            $('#bulk_delete_button').hide();
        });

        $('#select-all').on('change', function() {
            $('.dealer_checkbox').prop('checked', this.checked);
            $('#bulk_delete_button').toggle($('.dealer_checkbox:checked').length > 0);
        });

        $(document).on('change', '.dealer_checkbox', function() {
            let total = $('.dealer_checkbox').length;
            let count = $('.dealer_checkbox:checked').length;
            $('#select-all').prop('checked', total > 0 && count === total);
            $('#bulk_delete_button').toggle(count > 0);
        });

        $('#bulk_delete_button').on('click', function() {
            let selectedIds = $('.dealer_checkbox:checked').map(function() {
                return $(this).data('id');
            }).get();

            if (selectedIds.length === 0) {
                return;
            }

            Swal.fire({
                title: 'Are you sure?',
                text: 'you want to delete the selected dealers? Once deleted, they cannot be recovered.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Yes, delete it!',
                cancelButtonText: 'Cancel',
                customClass: {
                    confirmButton: 'btn btn-primary',
                    cancelButton: 'btn btn-secondary',
                }
            }).then((result) => {
                if (!result.isConfirmed) {
                    return;
                }

                $.ajax({
                    url: "{{ route('dealer.bulkDelete') }}",
                    method: 'POST',
                    data: {
                        ids: selectedIds,
                        _token: '{{ csrf_token() }}'
                    },
                    success: function(response) {
                        show_success(response.message);
                        dealerTable.ajax.reload(null, false);
                        $('#bulk_delete_button').hide();
                        $('#select-all').prop('checked', false);
                    },
                    error: function(xhr) {
                        let message = xhr.responseJSON && xhr.responseJSON.message
                            ? xhr.responseJSON.message
                            : 'An error occurred while deleting.';
                        show_error(message);
                    }
                });
            });
        });

        /* Delete confirmation */
        $(document).on('click', '.delete-dealer-btn', function(e) {
            e.preventDefault();
            let id = $(this).data('id');
            let form = $('#delete-dealer-form-' + id);

            Swal.fire({
                title: 'Are you sure?',
                text: 'you want to delete this dealer? Once deleted, it cannot be recovered.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Yes, delete it!',
                cancelButtonText: 'Cancel',
                customClass: {
                    confirmButton: 'btn btn-primary',
                    cancelButton: 'btn btn-secondary',
                }
            }).then((result) => {
                if (result.isConfirmed) form.submit();
            });
        });

        /* Show popup dealer detail */
        $(document).on('click', '.open-popup-model', function(e) {
            e.preventDefault();
            let id = $(this).data('id');
            let url = '{{ route('dealer.show', ':id') }}'.replace(':id', id);

            Swal.fire({
                title: 'Loading...',
                showConfirmButton: false,
                didOpen: () => Swal.showLoading()
            });

            $.ajax({
                url: url,
                type: 'GET',
                success: function(response) {
                    if (response.html) {
                        Swal.fire({
                            html: response.html,
                            showCloseButton: true,
                            showConfirmButton: false,
                            padding: '0',
                            width: 700,
                            customClass: {
                                popup: 'ddp-popup',
                                htmlContainer: 'ddp-html-container',
                                closeButton: 'ddp-close-btn',
                            },
                        });
                    }
                },
                error: function() {
                    Swal.fire('Error', 'Could not load details.', 'error');
                }
            });
        });


        /*** datepicker ***/
        $(document).ready(function() {
            function removeTodayHighlight(selectedDates, dateStr, instance) {
                const todayElem = instance.calendarContainer.querySelector(".flatpickr-day.today");
                if (todayElem && !todayElem.classList.contains("selected")) {
                    todayElem.classList.remove("today");
                }
            }

            const endPicker = flatpickr('#endDate', {
                dateFormat: 'Y-m-d',
                altInput: true,
                altFormat: 'd-m-Y',
                allowInput: true,
                disableMobile: true,
                onChange: function () {
                    dealerTable.draw();
                },
                onReady: removeTodayHighlight,
                onMonthChange: removeTodayHighlight,
                onYearChange: removeTodayHighlight,
                onOpen: removeTodayHighlight
            });

            flatpickr('#startDate', {
                dateFormat: 'Y-m-d',
                altInput: true,
                altFormat: 'd-m-Y',
                allowInput: true,
                disableMobile: true,
                onChange: function (selectedDates, dateStr, instance) {
                    endPicker.set('minDate', dateStr || null);
                    removeTodayHighlight(selectedDates, dateStr, instance);
                    dealerTable.draw();
                },
                onReady: removeTodayHighlight,
                onMonthChange: removeTodayHighlight,
                onYearChange: removeTodayHighlight,
                onOpen: removeTodayHighlight
            });
        });
        /*** END ***/
    });
    </script>
@endsection
