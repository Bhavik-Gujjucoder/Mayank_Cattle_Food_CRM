@php
    use App\Models\WeeklyReportItem;
    use App\Support\ProductUnit;

    $plannedItems = $plannedItems ?? $report->items;
    $orderTypeFilter = $orderTypeFilter ?? null;
    $returnsByTrip = collect();
    $returnsByDispatch = collect();
    $tripIds = $plannedItems->pluck('dispatch_trip_id')->filter()->unique()->values();
    $dispatchIds = $plannedItems->pluck('dispatch_id')->filter()->unique()->values();
    if ($tripIds->isNotEmpty() || $dispatchIds->isNotEmpty()) {
        $dayReturns = \App\Models\CreditNote::query()->forDisplay()
            ->where(function ($query) use ($tripIds, $dispatchIds) {
                if ($tripIds->isNotEmpty()) {
                    $query->whereIn('dispatch_trip_id', $tripIds);
                }
                if ($dispatchIds->isNotEmpty()) {
                    $query->{$tripIds->isNotEmpty() ? 'orWhereIn' : 'whereIn'}('dispatch_id', $dispatchIds);
                }
            })
            ->get();
        $returnsByTrip = $dayReturns->whereNotNull('dispatch_trip_id')->groupBy('dispatch_trip_id');
        $returnsByDispatch = $dayReturns->groupBy('dispatch_id');
    }
@endphp

<div class="wr-listing-wrap">
    <div class="wr-scroll-hint d-flex">
        <i class="ti ti-arrows-horizontal me-1"></i> Swipe or scroll horizontally for all columns
    </div>

    <div class="wr-table-scroll">
        <div class="table-responsive wr-table-wrap custom-table">
            <table class="table table-hover align-middle weekly-report-items-table mb-0">
                <colgroup>
                    <col class="wr-col-order-no">
                    <col class="wr-col-type">
                    <col class="wr-col-dealer">
                    <col class="wr-col-city">
                    <col class="wr-col-qty">
                    <col class="wr-col-final">
                    <col class="wr-col-transport">
                    <col class="wr-col-truck">
                    <col class="wr-col-contact">
                    <col class="wr-col-note">
                    <col class="wr-col-status">
                    <col class="wr-col-action">
                </colgroup>
                <thead>
                    <tr>
                        <th class="wr-col-sort">Order No</th>
                        <th class="wr-col-sort">Type</th>
                        <th class="wr-col-sort">Dealer / Party</th>
                        <th class="wr-col-sort">City</th>
                        <th class="wr-col-sort" data-sort-kind="number">Qty</th>
                        <th class="wr-th-final wr-col-sort" data-sort-kind="number">Final amount</th>
                        <th class="wr-col-sort">Transport</th>
                        <th class="wr-col-sort">Truck No</th>
                        <th class="wr-col-sort">Contact</th>
                        <th class="wr-col-sort">Note</th>
                        <th class="wr-col-sort">Status</th>
                        <th class="text-center">Action</th>
                    </tr>
                </thead>
                <tbody class="weekly-report-items-body">
                    @php
                        $tripBuckets = [];
                        $orderedKeys = [];
                        foreach ($plannedItems as $plannedItem) {
                            $bucketKey = ($plannedItem->dispatch_trip_id && ! $plannedItem->order?->isRetail())
                                ? 'trip-'.$plannedItem->dispatch_trip_id
                                : 'item-'.$plannedItem->id;
                            if (! array_key_exists($bucketKey, $tripBuckets)) {
                                $tripBuckets[$bucketKey] = collect();
                                $orderedKeys[] = $bucketKey;
                            }
                            $tripBuckets[$bucketKey]->push($plannedItem);
                        }
                    @endphp
                    @forelse ($orderedKeys as $bucketKey)
                        @php
                            $bucket = $tripBuckets[$bucketKey];
                            $isTrip = \Illuminate\Support\Str::startsWith($bucketKey, 'trip-');
                        @endphp
                        @if ($isTrip)
                            @include('weekly_report.partials.trip-header', [
                                'tripRows' => $bucket,
                                'report' => $report,
                                'canConfirm' => $canConfirm,
                            ])
                            <tr class="wr-trip-detail" data-trip-detail="{{ $bucket->first()->dispatch_trip_id }}">
                                <td colspan="12">
                                    <div class="wr-detail-panel">
                                        @include('weekly_report.partials.trip-charges', [
                                            'tripRows' => $bucket,
                                            'report' => $report,
                                        ])
                                        <div class="wr-detail-head">
                                            <i class="ti ti-packages me-1"></i>Trip orders
                                            <span class="text-muted fw-normal">· {{ $bucket->count() }} order{{ $bucket->count() === 1 ? '' : 's' }}</span>
                                        </div>
                                        <div class="table-responsive">
                                            <table class="table table-sm table-bordered align-middle mb-0 wr-detail-table">
                                                <thead>
                                                    <tr>
                                                        <th class="wr-detail-col-sort">Order ID</th>
                                                        <th class="wr-detail-col-sort">Product</th>
                                                        <th class="wr-detail-col-sort" data-sort-kind="number">Qty</th>
                                                        <th class="wr-detail-col-sort" data-sort-kind="number">Amount</th>
                                                        <th class="wr-detail-col-sort">Status</th>
                                                        <th>Action</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                        @endif
                        @foreach ($bucket as $item)
                        @php
                            $dealer = $item->order?->dealer;
                            $locked = $item->isLocked();
                            $sodaTrip = $item->dispatch_trip_id && ! $item->order?->isRetail();
                            $feeOwner = ! $sodaTrip
                                || (int) $item->id === (int) $bucket->sortBy('id')->first()->id;
                        @endphp
                        <tr data-item-id="{{ $item->id }}"
                            data-trip-id="{{ $sodaTrip ? $item->dispatch_trip_id : '' }}"
                            data-locked="{{ $locked ? '1' : '0' }}"
                            data-production="{{ $report->itemCountsTowardProduction($item) ? '1' : '0' }}"
                            data-unit="{{ $item->product?->unit }}"
                            data-qty="{{ $item->quantity }}"
                            data-uses-kg="{{ app(\App\Services\KgContract::class)->usesListingKg($item) ? 1 : 0 }}"
                            data-bag-kg="{{ $item->bag_kg }}"
                            data-dispatch-kg="{{ $item->dispatch_kg }}"
                            data-order-type="{{ $item->order?->order_type ?: 'soda' }}"
                            data-product-id="{{ $item->product_id }}"
                            data-line-role="{{ $item->line_role ?: 'main' }}"
                            data-product-name="{{ $item->product?->name }}"
                            data-order-id="{{ $item->order_id }}"
                            data-unit-price="{{ app(\App\Services\KgContract::class)->billingUnitPrice($item) }}"
                            data-late-fee="{{ $locked && $item->dispatch ? $item->dispatch->accrued_late_fee : $item->accrued_late_fee }}"
                            @php
                                $wrReturnedBags = $item->dispatch_id
                                    ? (int) ($returnsByDispatch->get($item->dispatch_id, collect())->sum('bags'))
                                    : 0;
                            @endphp
                            class="{{ $locked ? 'wr-row-confirmed' : 'wr-row-pending' }}{{ $wrReturnedBags > 0 ? ' sales-return-row' : '' }}">
                            @if ($isTrip)
                                <input type="hidden" class="item-sort-order" value="{{ $item->sort_order }}">
                            @else
                                <td data-label="Order No" data-sort="{{ $item->order?->unique_order_id ?? '' }}">
                                    <div class="d-flex align-items-center gap-1">
                                        @if (! empty($canEdit))
                                            <button type="button" class="wr-drag-handle" draggable="true" title="Drag to change order" aria-label="Drag to change order">
                                                <i class="ti ti-grip-vertical"></i>
                                            </button>
                                        @endif
                                        <div class="wr-readonly-value wr-cell-order">{{ $item->order?->unique_order_id ?? '—' }}</div>
                                    </div>
                                    <input type="hidden" class="item-sort-order" value="{{ $item->sort_order }}">
                                </td>
                            @endif
                            @if ($isTrip)
                                <td data-label="Order ID" data-sort="{{ $item->order?->unique_order_id ?? '' }}">
                                    <div class="wr-readonly-value wr-cell-order">{{ $item->order?->unique_order_id ?? '—' }}</div>
                                    @if ($item->order)
                                        <div class="mt-1">{!! $item->order->orderTypeBadge() !!}</div>
                                    @endif
                                </td>
                                <td data-label="Product" data-sort="{{ $item->product?->name ?? '' }}">
                                    <div class="wr-readonly-value">{{ ($item->line_role === 'sub' ? 'Sub · ' : '').($item->product?->name ?? '—') }}</div>
                                    @include('partials.main-product-reference', ['line' => $item])
                                    @include('partials.price-basis', ['line' => $item])
                                </td>
                            @else
                                <td data-label="Type" data-sort="{{ $item->order?->orderTypeLabel() ?? '' }}">
                                    @if ($item->order)
                                        {!! $item->order->orderTypeBadge() !!}
                                    @else
                                        —
                                    @endif
                                </td>
                                <td data-label="Dealer" data-sort="{{ $item->order?->partyLabel() ?? '' }}">
                                    <div class="wr-readonly-value">{{ $item->order?->partyLabel() ?? '—' }}</div>
                                </td>
                                <td data-label="City" data-sort="{{ $dealer?->city?->city_name ?? '' }}">
                                    <div class="wr-readonly-value">{{ $dealer?->city?->city_name ?? '—' }}</div>
                                </td>
                            @endif
                            @php
                                $kgListing = app(\App\Services\KgContract::class);
                                $wrUsesKg = $kgListing->usesListingKg($item);
                                $wrListQty = $kgListing->listingQty($item);
                                $wrListUnit = $kgListing->listingUnit($item);
                            @endphp
                            <td data-label="Qty" data-sort="{{ $wrListQty }}" data-sort-kind="number">
                                @if ($canEdit && ! $locked)
                                    <input type="number" class="form-control form-control-sm item-qty"
                                        value="{{ $wrUsesKg ? rtrim(rtrim(number_format($wrListQty, 2, '.', ''), '0'), '.') : (int) $item->quantity }}"
                                        min="{{ $wrUsesKg ? '0.01' : '1' }}"
                                        step="{{ $wrUsesKg ? '0.01' : '1' }}">
                                    <small class="text-muted wr-unit-hint">{{ $wrListUnit }}</small>
                                    @if ($wrUsesKg)
                                        <label class="small text-muted d-block mt-1 mb-0">Per bag KG</label>
                                        <input type="number" class="form-control form-control-sm item-bag-kg"
                                            value="{{ rtrim(rtrim(number_format((float) $item->bag_kg, 2, '.', ''), '0'), '.') }}"
                                            min="0.01" step="0.01" placeholder="Any number">
                                        <small class="text-muted wr-unit-hint d-block wr-calc-bags">{{ (int) $item->quantity }} Bag</small>
                                        <small class="text-danger d-block wr-kg-bag-error"></small>
                                        @if ($item->line_role === 'sub')
                                            <label class="small text-muted d-block mt-1 mb-0">Price</label>
                                            <input type="number" class="form-control form-control-sm item-unit-price"
                                                value="{{ rtrim(rtrim(number_format($kgListing->billingUnitPrice($item), 2, '.', ''), '0'), '.') }}"
                                                min="0.01" step="0.01">
                                        @endif
                                    @endif
                                @else
                                    <div class="wr-readonly-value">{{ $kgListing->qtyLabel((int) $item->quantity, $item->product?->unit, $item->bag_kg, $item->dispatch_kg, $item->line_role) }}</div>
                                    @if ($wrReturnedBags > 0)
                                        @php
                                            $wrReturnKg = ((float) ($item->bag_kg ?? 0) > 0 && (float) ($item->dispatch_kg ?? 0) > 0)
                                                ? round($wrReturnedBags * (float) $item->bag_kg, 2)
                                                : 0;
                                            $wrReturnQty = $wrReturnKg > 0
                                                ? $kgListing->qtyLabel($wrReturnedBags, $item->product?->unit, $item->bag_kg, $wrReturnKg, $item->line_role)
                                                : $wrReturnedBags.' Bag';
                                        @endphp
                                        <div class="small">Returned {{ $wrReturnQty }}</div>
                                    @endif
                                    @if ($wrUsesKg && (float) $item->bag_kg > 0)
                                        <small class="text-muted wr-unit-hint d-block">Per bag KG {{ rtrim(rtrim(number_format((float) $item->bag_kg, 2, '.', ''), '0'), '.') }}</small>
                                    @endif
                                @endif
                            </td>
                            @php
                                $wrQty = (int) $item->quantity;
                                $wrPrice = $kgListing->billingUnitPrice($item);
                                $wrCalcQty = $wrUsesKg ? $wrListQty : $wrQty;
                                $wrCalcPrice = $wrPrice;
                                $wrOnTrip = (bool) $sodaTrip;
                                $wrGross = $kgListing->goodsAmount($item);
                                $wrLess = $wrOnTrip ? 0 : \App\Support\LessFreight::deduction($wrQty, $item->less_freight_per_qty);
                                $wrFinal = $wrOnTrip ? $wrGross : round(max(0, $wrGross - $wrLess), 2);
                                $wrFeeRow = $locked && $item->dispatch ? $item->dispatch : $item;
                                $wrLate = $wrOnTrip ? 0 : round((float) ($wrFeeRow->accrued_late_fee ?? 0), 2);
                                $wrLateLabel = $locked
                                    ? \App\Services\PaymentReceivableService::lateFeeSourceLabel($item->dispatch?->late_fee_source)
                                    : ($wrLate > 0 ? 'Manual' : '');
                                $wrBehalf = \App\Services\PaymentReceivableService::lateFeeBehalfLabel($wrFeeRow->lateFeeDispatch);
                                $wrCut = $item->dispatch_id
                                    ? (float) ($returnsByDispatch->get($item->dispatch_id, collect())->sum('cut_amount'))
                                    : 0.0;
                                $wrPayable = round(max(0, $wrFinal + $wrLate - $wrCut), 2);
                                $rowLateFee = $locked && $item->dispatch ? $item->dispatch : $item;
                                $rowLateAmount = round((float) ($rowLateFee->accrued_late_fee ?? 0), 2);
                                $rowLateBehalf = \App\Services\PaymentReceivableService::lateFeeBehalfLabel($rowLateFee->lateFeeDispatch);
                            @endphp
                            <td data-label="Final amount" class="wr-cell-final" data-sort="{{ number_format($wrPayable, 2, '.', '') }}" data-sort-kind="number">
                                @if (! $wrOnTrip && $canEdit && ! $locked)
                                    @unless ($item->order?->isRetail())
                                        <input type="number" class="form-control form-control-sm item-less-freight mb-1"
                                            value="{{ $item->less_freight_per_qty }}" min="0" step="0.01" placeholder="Less freight / qty">
                                    @endunless
                                    @if ($feeOwner)
                                        <input type="number" class="form-control form-control-sm item-late-fee mb-1"
                                            value="{{ $rowLateAmount > 0 ? $rowLateAmount : '' }}"
                                            min="0" step="0.01" placeholder="Late fee">
                                        @unless ($item->order?->isRetail())
                                            <select class="form-select form-select-sm item-late-fee-dispatch mb-1"
                                                data-current-id="{{ $item->dispatch_id }}"
                                                data-include-self="1"
                                                data-selected="{{ $item->late_fee_dispatch_id ?: ($rowLateAmount > 0 ? 'self' : '') }}">
                                                <option value="">— Late fee for dispatch —</option>
                                                @if ($item->late_fee_dispatch_id)
                                                    <option value="{{ $item->late_fee_dispatch_id }}" selected>
                                                        {{ $rowLateBehalf !== '' ? $rowLateBehalf : 'Selected dispatch' }}
                                                    </option>
                                                @endif
                                            </select>
                                        @endunless
                                    @endif
                                @endif
                                <div class="wr-final-amount small">
                                    <div>{{ $wrUsesKg ? rtrim(rtrim(number_format($wrCalcQty, 2, '.', ''), '0'), '.').' KG' : $wrQty }} × ₹{{ number_format($wrPrice, 2) }}</div>
                                    <div>= ₹{{ number_format($wrGross, 2) }}</div>
                                    @if ($wrLess > 0)
                                        <div>− ₹{{ number_format($wrLess, 2) }}</div>
                                    @endif
                                    @if ($wrLate > 0)
                                        <div>+ ₹{{ number_format($wrLate, 2) }} late{{ $wrLateLabel !== '' ? ' (' . $wrLateLabel . ')' : '' }}{{ $wrBehalf !== '' ? ' for ' . $wrBehalf : '' }}</div>
                                    @endif
                                    @if ($wrCut > 0)
                                        <div>− ₹{{ number_format($wrCut, 2) }} return</div>
                                    @endif
                                    <div class="wr-final-figure">₹{{ number_format($wrPayable, 2) }}</div>
                                    @foreach ($returnsByDispatch->get($item->dispatch_id, collect()) as $note)
                                        <div class="sales-return-inline">
                                            <span class="sales-return-inline-label">Return</span>
                                            @if ($note->order_id)
                                                <a href="{{ route('dispatch.orderHistory', $note->order_id) }}">{{ $note->order?->unique_order_id }}</a>
                                                ·
                                            @endif
                                            {{ $note->product?->name ?? 'Product' }}
                                            · {{ (int) $note->bags }} bags
                                            <div>₹ {{ number_format((float) $note->amount, 2) }}
                                                · Cut ₹ {{ number_format((float) ($note->cut_amount ?? 0), 2) }}
                                                · Credit ₹ {{ number_format((float) ($note->earn_amount ?? 0), 2) }}</div>
                                        </div>
                                    @endforeach
                                </div>
                            </td>
                            @if ($isTrip)
                                <input type="hidden" class="item-transport-id" value="{{ $item->transport_id }}">
                                <input type="hidden" class="item-truck-number" value="{{ $item->truck_number }}">
                            @else
                                <td data-label="Transport" class="wr-cell-transport" data-sort="{{ $item->order?->isRetail() ? '' : ($item->transporter?->name ?? '') }}">
                                    @if ($item->order?->isRetail())
                                        <div class="wr-readonly-value">—</div>
                                    @elseif ($canEdit && ! $locked)
                                        @include('weekly_report.partials.transport-field', [
                                            'name' => 'transport_id',
                                            'selectClass' => 'item-transport',
                                            'transporters' => $transporters,
                                            'selected' => $item->transport_id,
                                            'label' => '',
                                        ])
                                    @else
                                        <div class="wr-readonly-value">{{ $item->transporter?->name ?? '—' }}</div>
                                    @endif
                                </td>
                                <td data-label="Truck No" class="wr-cell-truck" data-sort="{{ $item->order?->isRetail() ? '' : ($item->truck_number ?? '') }}">
                                    @if ($item->order?->isRetail())
                                        <div class="wr-readonly-value">—</div>
                                    @elseif ($canEdit && ! $locked)
                                        @include('weekly_report.partials.truck-field', [
                                            'name' => 'truck_number',
                                            'selectClass' => 'item-truck',
                                            'selected' => $item->truck_number,
                                            'disabled' => ! $item->transport_id,
                                            'label' => '',
                                        ])
                                    @else
                                        <div class="wr-readonly-value">{{ $item->truck_number ?? '—' }}</div>
                                    @endif
                                </td>
                            @endif
                            @unless ($isTrip)
                                <td data-label="Contact" data-sort="{{ $item->driver_contact ?? '' }}">
                                    @if ($canEdit && ! $locked)
                                        <input type="text" class="form-control form-control-sm item-contact"
                                            value="{{ $item->driver_contact }}">
                                    @else
                                        <div class="wr-readonly-value">{{ $item->driver_contact ?? '—' }}</div>
                                    @endif
                                </td>
                            @endunless
                            @unless ($isTrip)
                            <td data-label="Note" data-sort="{{ $item->note ?? '' }}">
                                @if ($canEdit && ! $locked)
                                    <textarea class="form-control form-control-sm item-note" rows="2">{{ $item->note }}</textarea>
                                @else
                                    <div class="wr-readonly-value wr-readonly-value--note">{{ $item->note ?: '—' }}</div>
                                @endif
                            </td>
                            @endunless
                            <td data-label="Status" class="wr-cell-status" data-sort="{{ $locked ? 'Confirmed' : 'Pending' }}">
                                <div class="wr-readonly-value">
                                    {!! $item->statusBadge() !!}
                                    @php
                                        $wrReturned = $item->dispatch_id
                                            ? (int) ($returnsByDispatch->get($item->dispatch_id, collect())->sum('bags'))
                                            : 0;
                                        $wrReturnBadge = app(\App\Services\DispatchReturn::class)->badge($wrReturned, (int) $item->quantity);
                                    @endphp
                                    @if ($wrReturnBadge !== '')
                                        <div class="mt-1">{!! $wrReturnBadge !!}</div>
                                    @endif
                                </div>
                            </td>
                            <td data-label="Action" class="wr-cell-action">
                                @if ($sodaTrip && ! $locked)
                                    @if ($canDelete)
                                        <div class="wr-row-actions">
                                            <form action="{{ route('weekly-report.items.destroy', [$report->id, $item->id]) }}"
                                                method="POST" class="delete-item-form">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-outline-danger" title="Remove this order from the trip"
                                                    data-from-trip="1">
                                                    <i class="ti ti-trash"></i><span>Remove</span>
                                                </button>
                                            </form>
                                        </div>
                                    @endif
                                @elseif ($locked)
                                    @if ($item->dispatch_id)
                                        <div class="wr-row-actions">
                                            <a href="{{ route('dispatch.orderHistory', $item->order_id) }}"
                                                class="btn btn-sm btn-outline-success wr-dispatch-btn">
                                                <i class="ti ti-external-link"></i><span>View dispatch</span>
                                            </a>
                                        </div>
                                    @endif
                                @else
                                    <div class="wr-row-actions">
                                        @if ($canEdit)
                                            <button type="button" class="btn btn-outline-secondary change-dispatch-date-btn"
                                                data-url="{{ route('weekly-report.items.date', [$report->id, $item->id]) }}"
                                                data-label="{{ $item->order?->unique_order_id ?? 'Order' }}"
                                                data-current="{{ $report->report_date?->toDateString() }}">
                                                <i class="ti ti-calendar"></i><span>Change date</span>
                                            </button>
                                            <button type="button" class="btn btn-primary save-item-btn">
                                                <i class="ti ti-device-floppy"></i><span>Save</span>
                                            </button>
                                        @endif
                                        @if ($canConfirm)
                                            <button type="button" class="btn btn-success confirm-item-btn"
                                                data-item-id="{{ $item->id }}"
                                                data-order-type="{{ $item->order?->isRetail() ? 'retail' : 'soda' }}">
                                                <i class="ti ti-check"></i><span>Confirm</span>
                                            </button>
                                        @endif
                                        @if ($canDelete)
                                            <form action="{{ route('weekly-report.items.destroy', [$report->id, $item->id]) }}"
                                                method="POST" class="delete-item-form">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-outline-danger" title="Remove">
                                                    <i class="ti ti-trash"></i><span>Remove</span>
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                @endif
                            </td>
                        </tr>
                        @endforeach
                        @if ($isTrip)
                                                </tbody>
                                            </table>
                                        </div>
                                        @include('sales.partials.return-lines', [
                                            'returns' => $returnsByTrip->get($bucket->first()->dispatch_trip_id, collect()),
                                        ])
                                    </div>
                                </td>
                            </tr>
                        @endif
                    @empty
                        <tr class="wr-empty-rows-message">
                            <td colspan="12">
                                <div class="wr-empty-state py-3">
                                    <i class="ti ti-inbox"></i>
                                    @if ($orderTypeFilter === 'retail')
                                        No retail orders for this day.
                                    @elseif ($orderTypeFilter === 'soda')
                                        No soda orders for this day.
                                    @else
                                        No orders yet — use the form above.
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
