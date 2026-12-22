@php
    $showDealerFilter = \App\Support\SalesScope::showDealerFilter();
@endphp
<div class="modal fade" id="sodaDispatchTripModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">New soda dispatch</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="sodaDispatchTripForm" method="POST" action="{{ route('dispatch.trips.store') }}">
                @csrf
                <input type="hidden" name="mark_paid" value="0">
                <div class="modal-body">
                    <p class="text-muted small">One truck can take quantities from several open soda orders. Less freight, the late fee, and the payment status are once for the truck.</p>
                    <div class="row g-2">
                        @if ($showDealerFilter)
                            <div class="col-12 col-md-6">
                                <label class="col-form-label">Dealer <span class="text-danger">*</span></label>
                                <div class="bill-to-dealer">
                                    <select name="dealer_id" class="form-select soda-trip-dealer">
                                        <option value="">— Select dealer —</option>
                                        @foreach ($dealers as $dealer)
                                            <option value="{{ $dealer->id }}">{{ $dealer->user?->name ?? $dealer->firm_shop_name ?? '—' }}</option>
                                        @endforeach
                                    </select>
                                    <button type="button" class="btn btn-outline-primary btn-sm bill-to-toggle" data-bill-to="soda-dispatch" aria-expanded="false">Bill To</button>
                                </div>
                                <span class="text-danger small d-block dealer_id_error"></span>
                            </div>
                        @else
                            <div class="col-12 col-md-6 d-flex align-items-end">
                                <button type="button" class="btn btn-outline-primary btn-sm bill-to-toggle" data-bill-to="soda-dispatch" aria-expanded="false">Bill To</button>
                            </div>
                        @endif
                        <div class="col-12 col-md-6">
                            <label class="col-form-label">Dispatch date <span class="text-danger">*</span></label>
                            <input type="date" name="dispatch_date" class="form-control" value="{{ now()->toDateString() }}" required>
                            <span class="text-danger small d-block dispatch_date_error"></span>
                        </div>
                        @include('dispatch_management.partials.bill-to-fields', [
                            'billToSlot' => 'panel',
                            'billToKey' => 'soda-dispatch',
                        ])
                        <div class="col-12 col-md-4">
                            <label class="col-form-label">Transporter <span class="text-danger">*</span></label>
                            <select name="transport_id" class="form-select soda-trip-transport">
                                <option value="">— Select —</option>
                                @foreach ($transporters as $transporter)
                                    <option value="{{ $transporter->id }}" data-phone="{{ $transporter->phone_no }}">{{ $transporter->name }}</option>
                                @endforeach
                            </select>
                            <span class="text-danger small d-block transport_id_error"></span>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="col-form-label">Truck no <span class="text-danger">*</span></label>
                            <select name="truck_number" class="form-select soda-trip-truck" disabled>
                                <option value="">Select transporter first</option>
                            </select>
                            <span class="text-danger small d-block truck_number_error"></span>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="col-form-label">Contact <span class="text-danger">*</span></label>
                            <input type="text" name="driver_contact" class="form-control soda-trip-contact" maxlength="20">
                            <span class="text-danger small d-block driver_contact_error"></span>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="col-form-label">Reference</label>
                            <textarea name="reference" class="form-control trip-reference" rows="1" maxlength="100" placeholder="Optional"></textarea>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="col-form-label">Less freight / qty</label>
                            <input type="number" name="less_freight_per_qty" class="form-control" min="0" step="0.01" placeholder="Optional">
                            <span class="text-danger small d-block less_freight_per_qty_error"></span>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="col-form-label">Late fee</label>
                            <input type="number" name="accrued_late_fee" class="form-control" min="0" step="0.01" placeholder="Optional">
                            <span class="text-danger small d-block accrued_late_fee_error"></span>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="col-form-label">Late fee for dispatch</label>
                            <select name="late_fee_dispatch_id" class="form-select soda-trip-late-fee" data-include-self="1" disabled>
                                <option value="">— Select orders first —</option>
                            </select>
                            <span class="text-danger small d-block late_fee_dispatch_id_error"></span>
                        </div>
                        <div class="col-12">
                            <label class="col-form-label">Payment <span class="text-danger">*</span></label>
                            <div class="payment-status-group">
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="status" id="soda_trip_status_unpaid" value="0" checked>
                                    <label class="form-check-label" for="soda_trip_status_unpaid">Unpaid</label>
                                </div>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="status" id="soda_trip_status_partial" value="2">
                                    <label class="form-check-label" for="soda_trip_status_partial">Partial</label>
                                </div>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="status" id="soda_trip_status_paid" value="1">
                                    <label class="form-check-label" for="soda_trip_status_paid">Paid</label>
                                </div>
                            </div>
                            <span class="text-danger small d-block status_error"></span>
                            <div id="sodaTripPartialWrap" class="mt-2" style="display:none;">
                                <label class="col-form-label" for="soda_trip_partial_paid_amount">Paid amount <span class="text-danger">*</span></label>
                                <div class="input-group" style="max-width:280px;">
                                    <span class="input-group-text">₹</span>
                                    <input type="number" name="partial_paid_amount" id="soda_trip_partial_paid_amount"
                                        class="form-control" min="0" step="0.01" placeholder="0.00">
                                </div>
                                <span class="text-danger small d-block partial_paid_amount_error"></span>
                            </div>
                        </div>
                        <div class="col-12">
                            <label class="col-form-label d-block">Orders <span class="text-danger">*</span></label>
                            <button type="button" class="btn btn-outline-primary btn-sm" id="sodaDispatchPickOrders">Select orders</button>
                            <div class="small text-muted mt-1" id="sodaDispatchTripSummary">No orders selected.</div>
                            <div class="small mt-1" id="sodaDispatchTripTotal"></div>
                            <div id="sodaDispatchTripLines" class="mt-2"></div>
                            <div class="trip-credit-box mt-2"></div>
                            <span class="text-danger small d-block lines_error"></span>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-success" id="sodaDispatchMarkPaid">Mark as paid</button>
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save dispatch</button>
                </div>
            </form>
        </div>
    </div>
</div>
