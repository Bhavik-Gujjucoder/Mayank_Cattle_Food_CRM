@php
    use App\Support\SalesScope;
    $dealers = $dealers ?? collect();
    $showDealerFilter = SalesScope::showDealerFilter();
@endphp
<div class="wr-add-panel" data-block-id="{{ $blockId }}">
    @if (!empty($allowRetail))
        <div class="mb-2">
            <label class="col-form-label d-block">Order Type</label>
            <div class="form-check form-check-inline">
                <input class="form-check-input wr-order-type" type="radio" name="wr_order_type_{{ $blockId }}" value="soda" checked>
                <label class="form-check-label">Soda</label>
            </div>
            <div class="form-check form-check-inline">
                <input class="form-check-input wr-order-type" type="radio" name="wr_order_type_{{ $blockId }}" value="retail">
                <label class="form-check-label">Retail</label>
            </div>
        </div>
    @endif
    <div class="wr-soda-add">
    <div class="wr-section-label">
        <i class="ti ti-square-rounded-plus"></i> Add soda trip
    </div>
    <form class="wr-add-item-form wr-add-trip-form"
        method="POST"
        action="{{ route('weekly-report.trips.store', $report->id) }}"
        data-block-id="{{ $blockId }}">
        @csrf
        <div class="row g-2 wr-add-form-grid">
            @if ($showDealerFilter)
                <div class="col-12 col-sm-6 col-xl-3">
                    <label class="col-form-label">Dealer <span class="text-danger">*</span></label>
                    <div class="bill-to-dealer">
                        <div class="wr-dealer-field">
                            <select name="dealer_id" class="form-select form-select-sm wr-add-dealer" required>
                                <option value="">— Select dealer —</option>
                                @foreach ($dealers as $dealer)
                                    @php
                                        $dealerName = $dealer->user?->name ?? $dealer->firm_shop_name ?? '—';
                                        $cityName = $dealer->city?->city_name;
                                    @endphp
                                    <option value="{{ $dealer->id }}">
                                        {{ $cityName ? $dealerName.' — '.$cityName : $dealerName }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <button type="button" class="btn btn-outline-primary btn-sm bill-to-toggle" data-bill-to="wr-{{ $blockId }}" aria-expanded="false">Bill To</button>
                    </div>
                    @can('add-dealer')
                        <div class="mt-1">
                            <a href="javascript:void(0)" class="text-primary wr-quick-add-link wr-quick-add-dealer">
                                <i class="ti ti-plus me-1"></i>Add Dealer
                            </a>
                        </div>
                    @endcan
                    <span class="text-danger small d-block dealer_id_error"></span>
                </div>
            @else
                <div class="col-12 col-sm-6 col-xl-3 d-flex align-items-end">
                    <button type="button" class="btn btn-outline-primary btn-sm bill-to-toggle" data-bill-to="wr-{{ $blockId }}" aria-expanded="false">Bill To</button>
                </div>
            @endif
            <div class="col-12 col-sm-6 col-xl-3 wr-orders-col">
                <label class="col-form-label d-block">Orders <span class="text-danger">*</span></label>
                <button type="button" class="btn btn-outline-primary btn-sm wr-open-order-picker" onclick="window.openDailyDispatchOrders(this); return false;">
                    <i class="ti ti-list-check me-1"></i>Select orders
                </button>
                <div class="small text-muted wr-trip-summary">No orders selected.</div>
                <div class="wr-trip-lines"></div>
                <div class="trip-credit-box mt-2"></div>
                <span class="text-danger small d-block lines_error"></span>
            </div>
            <div class="col-6 col-xl-2">
                <label class="col-form-label">Less freight / qty</label>
                <input type="number" name="less_freight_per_qty" class="form-control form-control-sm wr-add-less-freight" min="0" step="0.01" placeholder="Optional">
                <span class="text-danger small d-block less_freight_per_qty_error"></span>
                <div class="small wr-add-freight-preview"></div>
            </div>
            <div class="col-6 col-xl-2">
                <label class="col-form-label">Late Fee</label>
                <input type="number" name="accrued_late_fee" class="form-control form-control-sm wr-add-late-fee"
                    min="0" step="0.01" placeholder="Optional">
                <span class="text-danger small d-block accrued_late_fee_error"></span>
            </div>
            <div class="col-12 col-sm-6 col-xl-2">
                <label class="col-form-label">Late fee for dispatch</label>
                <select name="late_fee_dispatch_id" class="form-select form-select-sm wr-add-late-fee-dispatch" data-include-self="1" disabled>
                    <option value="">— Select orders first —</option>
                </select>
                <small class="text-muted">This dispatch, or an older dispatch that was not paid on time. Charged once for this trip.</small>
                <span class="text-danger small d-block late_fee_dispatch_id_error"></span>
            </div>
            @include('dispatch_management.partials.bill-to-fields', [
                'billToSlot' => 'panel',
                'billToKey' => 'wr-'.$blockId,
                'billToSize' => 'form-control-sm',
            ])
            <div class="col-12 col-sm-6 col-xl-4">
                @include('weekly_report.partials.transport-field', [
                    'name' => 'transport_id',
                    'selectClass' => 'wr-add-transport',
                    'transporters' => $transporters,
                ])
            </div>
            <div class="col-12 col-sm-6 col-xl-4">
                @include('weekly_report.partials.truck-field', [
                    'name' => 'truck_number',
                    'selectClass' => 'wr-add-truck',
                    'disabled' => true,
                ])
            </div>
            <div class="col-12 col-sm-6 col-xl-4">
                <label class="col-form-label">Contact</label>
                <input type="text" name="driver_contact" class="form-control form-control-sm wr-add-contact">
            </div>
            <div class="col-12 col-xl-4">
                <label class="col-form-label">Reference</label>
                <textarea name="reference" class="form-control form-control-sm wr-add-note wr-add-reference" rows="1"
                    maxlength="100" placeholder="Optional"></textarea>
            </div>
            <div class="col-12 col-xl-5">
                <label class="col-form-label">Note</label>
                <textarea name="note" class="form-control form-control-sm wr-add-note" rows="1"
                    placeholder="Optional note"></textarea>
            </div>
            <div class="col-12 col-xl-3 d-flex align-items-end wr-add-submit-col">
                <button type="submit" class="btn btn-primary btn-sm wr-add-submit-btn">
                    <i class="ti ti-plus me-1"></i>Add to day
                </button>
            </div>
        </div>
    </form>
    </div>
    @if (!empty($allowRetail))
        @include('weekly_report.partials.add-retail-form', [
            'report' => $report,
            'blockId' => $blockId,
            'brands' => $brands ?? collect(),
            'products' => $products ?? collect(),
            'transporters' => $transporters,
        ])
    @endif
</div>
