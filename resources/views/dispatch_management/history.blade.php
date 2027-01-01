@extends('layouts.main')
@section('title')
    {{ $page_title }}
@endsection
@section('content')

    <style>
        .dh-order-summary {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 12px 16px;
        }
        .dh-order-fact {
            min-width: 0;
        }
        .dh-order-fact-wide {
            grid-column: span 2;
        }
        .dh-order-fact-label {
            display: block;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            color: #8a9bc0;
            margin-bottom: 2px;
        }
        .dh-order-fact-value {
            font-size: 13px;
            font-weight: 600;
            color: #262A2A;
        }
        .dh-order-progress {
            height: 6px;
            margin: 6px 0 4px;
            background: #e8eef6;
        }
        .pd-item-money {
            font-size: 12px;
            color: #64748b;
            margin-top: 2px;
        }
        @media (max-width: 991px) {
            .dh-order-summary { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        @media (max-width: 575px) {
            .dh-order-summary { grid-template-columns: 1fr; }
            .dh-order-fact-wide { grid-column: span 1; }
        }
    </style>

    <div class="card">

        {{-- ══════════════════════════════════════════════════════════════
         HEADER — order reference + Add New Dispatch button
    ══════════════════════════════════════════════════════════════ --}}
        <div class="card-header dh-header">

            {{-- Left: icon + two parallel info columns --}}
            <div class="dh-header-left">

                {{-- Truck icon box --}}
                <div class="dh-icon-box">
                    <i class="ti ti-truck"></i>
                </div>

                {{-- Two info columns with a vertical rule between them --}}
                <div class="dh-meta">

                    {{-- Column 1 : Order ID --}}
                    <div class="dh-meta-col">
                        <span class="dh-meta-label">
                            <i class="ti ti-file-invoice"></i> Dispatch History For
                        </span>
                        <span class="dh-order-id">{{ $order->unique_order_id }}</span>
                        <span class="d-block mt-1">{!! $order->orderTypeBadge() !!}</span>
                    </div>

                    <div class="dh-meta-divider"></div>

                    {{-- Column 2 : Dealer --}}
                    <div class="dh-meta-col">
                        <span class="dh-meta-label">
                            <i class="ti ti-building-store"></i> {{ $order->isRetail() ? 'Party' : 'Dealer' }}
                        </span>
                        <div class="dh-dealer-row">
                            <div class="dh-dealer-avatar">
                                <i class="ti ti-user"></i>
                            </div>
                            <span class="dh-dealer-name">
                                {{ $order->partyLabel() }}
                            </span>
                        </div>
                    </div>

                </div>
            </div>

            {{-- Right: action button --}}
            @canany(['add-dispatch'])
                @if ($dispatchBlocked)
                    {{-- Disabled state — prior order must be completed first --}}
                    <button type="button" class="btn dh-add-btn dh-add-btn-blocked" disabled>
                        <i class="ti ti-lock me-1"></i>Dispatch Blocked
                    </button>
                @else
                    <button type="button" class="btn dh-add-btn" data-bs-toggle="modal" data-bs-target="#addDispatchModal">
                        <i class="ti ti-circle-plus me-1"></i>Add New Dispatch
                    </button>
                @endif
            @endcanany

        </div>

        {{-- ══════════════════════════════════════════════════════════════
         SEQUENTIAL DISPATCH BLOCKED SECTION
         Shown when a prior order for the same dealer is not yet done.
    ══════════════════════════════════════════════════════════════ --}}
        @if ($dispatchBlocked)
        @php
            /* Pre-compute pending items for the blocking order */
            $blockingPendingItems = $blockingOrder->items
                ->map(function ($item) {
                    $dispatched = $item->usesKgContract()
                        ? app(\App\Services\KgContract::class)->dispatchedKg($item)
                        : $item->dispatchedQty();
                    $total      = $item->usesKgContract()
                        ? app(\App\Services\KgContract::class)->contractKg($item)
                        : (int) $item->qty;
                    $pending    = $item->usesKgContract()
                        ? app(\App\Services\KgContract::class)->pendingKg($item)
                        : $item->pendingQty();
                    $pct        = $total > 0 ? round(($dispatched / $total) * 100) : 0;
                    return [
                        'name'       => $item->product?->name ?? '—',
                        'ordered'    => $total,
                        'dispatched' => $dispatched,
                        'pending'    => $pending,
                        'pct'        => $pct,
                    ];
                })
                ->filter(fn($i) => $i['pending'] > 0)
                ->values();
        @endphp
        <div class="dh-blocked-section">

            {{-- ── Alert bar: icon + message + CTA button ─────────────── --}}
            <div class="dh-blocked-alert-bar">

                <div class="dh-blocked-alert-left">
                    <div class="dh-blocked-alert-icon">
                        <i class="ti ti-alert-triangle"></i>
                    </div>
                    <div class="dh-blocked-alert-body">
                        <div class="dh-blocked-alert-title">
                            Dispatch Blocked
                        </div>
                        <div class="dh-blocked-alert-msg">
                            Complete the pending dispatch for&nbsp;
                            <a href="{{ route('dispatch.orderHistory', $blockingOrder->id) }}"
                               class="dh-blocked-order-chip">
                                <i class="ti ti-file-invoice"></i>
                                {{ $blockingOrder->unique_order_id }}
                            </a>
                            &nbsp;before adding dispatches to this order.
                        </div>
                    </div>
                </div>

                <a href="{{ route('dispatch.orderHistory', $blockingOrder->id) }}"
                   class="dh-blocked-cta-btn">
                    <i class="ti ti-arrow-right"></i> Go to Pending Order
                </a>

            </div>

            {{-- ── Pending items cards ─────────────────────────────────── --}}
            @if ($blockingPendingItems->isNotEmpty())
            <div class="dh-blocked-items-section">

                <div class="dh-blocked-items-label">
                    <i class="ti ti-packages me-1"></i>
                    Pending Items in {{ $blockingOrder->unique_order_id }}
                    <span class="dh-blocked-items-count">{{ $blockingPendingItems->count() }} product{{ $blockingPendingItems->count() > 1 ? 's' : '' }}</span>
                </div>

                <div class="dh-blocked-items-grid">
                    @foreach ($blockingPendingItems as $bi)
                    <div class="dh-blocked-item-card">

                        {{-- Product name --}}
                        <div class="dh-blocked-item-name">
                            <i class="ti ti-package"></i>
                            {{ $bi['name'] }}
                        </div>

                        {{-- Three stat counters --}}
                        <div class="dh-blocked-item-stats">
                            <div class="dh-blocked-stat">
                                <span class="dh-blocked-stat-val dh-bsv-pending">{{ $bi['pending'] }}</span>
                                <span class="dh-blocked-stat-lbl">Pending</span>
                            </div>
                            <div class="dh-blocked-stat-div"></div>
                            <div class="dh-blocked-stat">
                                <span class="dh-blocked-stat-val dh-bsv-dispatched">{{ $bi['dispatched'] }}</span>
                                <span class="dh-blocked-stat-lbl">Dispatched</span>
                            </div>
                            <div class="dh-blocked-stat-div"></div>
                            <div class="dh-blocked-stat">
                                <span class="dh-blocked-stat-val dh-bsv-total">{{ $bi['ordered'] }}</span>
                                <span class="dh-blocked-stat-lbl">Total</span>
                            </div>
                        </div>

                        {{-- Progress bar --}}
                        <div class="dh-blocked-item-prog">
                            <div class="dh-blocked-prog-bar">
                                <div class="dh-blocked-prog-fill"
                                     style="width: {{ $bi['pct'] }}%"></div>
                            </div>
                            <span class="dh-blocked-prog-lbl">{{ $bi['pct'] }}% done</span>
                        </div>

                    </div>
                    @endforeach
                </div>

            </div>
            @endif

        </div>
        @endif

        {{-- ══════════════════════════════════════════════════════════════
         ORDER SUMMARY — same figures as the order list
    ══════════════════════════════════════════════════════════════ --}}
        @php
            $orderPct = $order->dispatchPercent();
            $pendingLines = $order->pendingLineItemCount();
            $productCount = $order->items->count();
            $lessFreight = $order->lessFreightTotal();
            $orderReceivable = app(\App\Services\PaymentReceivableService::class)
                ->summarizeOrderPendingDispatches($order->items->flatMap(fn ($item) => $item->dispatches));
        @endphp
        <div class="card-body py-3 border-bottom">
            <div class="dh-order-summary">
                <div class="dh-order-fact">
                    <span class="dh-order-fact-label">Order date</span>
                    <span class="dh-order-fact-value">{{ $order->order_date?->format('d M Y') ?? '—' }}</span>
                </div>
                <div class="dh-order-fact">
                    <span class="dh-order-fact-label">Broker</span>
                    <span class="dh-order-fact-value">{{ $order->broker?->name ?? '—' }}</span>
                </div>
                <div class="dh-order-fact">
                    <span class="dh-order-fact-label">Brand</span>
                    <span class="dh-order-fact-value">{{ $order->brand?->name ?? '—' }}</span>
                </div>
                <div class="dh-order-fact">
                    <span class="dh-order-fact-label">Payment</span>
                    <span class="dh-order-fact-value">{!! $order->paymentBadge() !!} {!! $order->paymentTypeBadge() !!}</span>
                </div>
                <div class="dh-order-fact">
                    <span class="dh-order-fact-label">Order amount</span>
                    <span class="dh-order-fact-value">₹ {{ number_format((float) $order->grand_total, 2) }}</span>
                </div>
                <div class="dh-order-fact">
                    <span class="dh-order-fact-label">Less freight</span>
                    <span class="dh-order-fact-value">₹ {{ number_format($lessFreight, 2) }}</span>
                </div>
                <div class="dh-order-fact">
                    <span class="dh-order-fact-label">Net amount</span>
                    <span class="dh-order-fact-value">₹ {{ number_format($order->netAmount(), 2) }}</span>
                </div>
                <div class="dh-order-fact">
                    <span class="dh-order-fact-label">Average</span>
                    <span class="dh-order-fact-value">
                        @if ($order->averageUnitLabel() && ($order->bookingMode() === 'kg' || $order->totalOrderedQty() > 0))
                            ₹ {{ number_format($order->weightedAvgUnitPrice(), 2) }} / {{ $order->averageUnitLabel() === 'KG' ? 'KG' : strtolower($order->averageUnitLabel()) }}
                        @else
                            —
                        @endif
                    </span>
                </div>
                <div class="dh-order-fact dh-order-fact-wide">
                    <span class="dh-order-fact-label">Dispatch progress</span>
                    <div class="progress dh-order-progress">
                        <div class="progress-bar {{ $orderPct >= 100 ? 'bg-success' : 'bg-primary' }}"
                            style="width:{{ $orderPct }}%"></div>
                    </div>
                    <span class="dh-order-fact-value">
                        {{ $orderPct }}% · {{ $productCount }} product{{ $productCount === 1 ? '' : 's' }}
                        · {{ $pendingLines > 0 ? $pendingLines . ' pending' : 'All done' }}
                    </span>
                </div>
                <div class="dh-order-fact">
                    <span class="dh-order-fact-label">Due charges</span>
                    <span class="dh-order-fact-value">
                        @if ($orderReceivable['total_late_fee'] > 0)
                            <span class="d-block small text-warning">
                                Late {{ \App\Services\PaymentReceivableService::formatLateFeeText($orderReceivable['total_late_fee'], $orderReceivable['late_fee_source'] ?? null) }}
                            </span>
                        @endif
                        @if ($orderReceivable['total_balance_due'] > 0)
                            ₹ {{ number_format($orderReceivable['total_balance_due'], 2) }}
                        @elseif ($orderReceivable['total_late_fee'] <= 0)
                            —
                        @endif
                    </span>
                </div>
            </div>
        </div>

        {{-- ══════════════════════════════════════════════════════════════
         PENDING DISPATCH SUMMARY
    ══════════════════════════════════════════════════════════════ --}}
        <div class="card-body py-3 border-bottom">
            @php $pdCols = min($order->items->count(), 3); @endphp
            <div class="pd-summary-grid pd-cols-{{ $pdCols }}">
                @foreach ($order->items as $item)
                    @php
                        $kg = app(\App\Services\KgContract::class);
                        $usesKg = $kg->usesKg($item);
                        $totalQty = $usesKg ? $kg->contractKg($item) : (int) $item->qty;
                        $pendingQty = $usesKg ? $kg->pendingKg($item) : $item->pendingQty();
                        $dispatchedQty = $usesKg ? $kg->dispatchedKg($item) : max(0, $totalQty - $pendingQty);
                        $pct = $totalQty > 0 ? round(($dispatchedQty / $totalQty) * 100) : 0;
                        $qtyText = fn ($qty) => $usesKg
                            ? rtrim(rtrim(number_format((float) $qty, 2, '.', ''), '0'), '.')
                            : (string) (int) $qty;
                        $lineAmount = $usesKg
                            ? round($totalQty * (float) $item->unit_price, 2)
                            : (float) $item->total_price;
                        $priceUnit = $usesKg ? 'KG' : 'bag';
                    @endphp
                    <div class="pd-item-card">

                        {{-- Product Name --}}
                        <div class="pd-item-product">
                            <i class="ti ti-package me-1"></i>
                            {{ $item->product?->name ?? '—' }}
                            @include('partials.price-basis', ['item' => $item])
                        </div>
                        <div class="pd-item-money">
                            ₹ {{ number_format((float) $item->unit_price, 2) }} / {{ $priceUnit }}
                            · Line ₹ {{ number_format($lineAmount, 2) }}
                            @if ($pendingQty > 0)
                                · Pending ₹ {{ number_format($pendingQty * (float) $item->unit_price, 2) }}
                            @endif
                        </div>

                        {{-- Three stat counters --}}
                        <div class="pd-item-stats">
                            <div class="pd-stat">
                                <span class="pd-stat-value {{ $pendingQty > 0 ? 'pd-val-pending' : 'pd-val-done' }}">
                                    {{ $qtyText($pendingQty) }}{{ $usesKg ? ' KG' : '' }}
                                </span>
                                <span class="pd-stat-label">Pending</span>
                            </div>
                            <div class="pd-stat-divider"></div>
                            <div class="pd-stat">
                                <span class="pd-stat-value pd-val-dispatched">{{ $qtyText($dispatchedQty) }}{{ $usesKg ? ' KG' : '' }}</span>
                                <span class="pd-stat-label">Dispatched</span>
                            </div>
                            <div class="pd-stat-divider"></div>
                            <div class="pd-stat">
                                <span class="pd-stat-value pd-val-total">{{ $qtyText($totalQty) }}{{ $usesKg ? ' KG' : '' }}</span>
                                <span class="pd-stat-label">Total Order</span>
                            </div>
                        </div>

                        {{-- Progress bar --}}
                        <div class="pd-item-progress">
                            <div class="progress pd-progress-bar">
                                <div class="progress-bar {{ $pct >= 100 ? 'bg-success' : 'bg-primary' }}"
                                    role="progressbar" style="width:{{ $pct }}%"
                                    aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100">
                                </div>
                            </div>
                            <span class="pd-progress-label">{{ $pct }}% Dispatched</span>
                        </div>

                    </div>
                @endforeach
            </div>
        </div>

        {{-- ══════════════════════════════════════════════════════════════
         COMPLETION BANNER — shown only when every item is 100% done
    ══════════════════════════════════════════════════════════════ --}}
        @php
            $allFullyDispatched = $order->items->isNotEmpty() && $order->items->every(function ($item) {
                if ($item->usesKgContract()) {
                    return app(\App\Services\KgContract::class)->pendingKg($item) <= 0;
                }

                return $item->pendingQty() === 0;
            });
        @endphp
        @if ($allFullyDispatched)
            <div class="px-4 pt-3">
                <div class="dh-complete-banner">
                    <div class="dh-complete-icon">
                        <i class="ti ti-circle-check"></i>
                    </div>
                    <div class="dh-complete-text">
                        <div class="dh-complete-title">Order Fully Dispatched!</div>
                        <div class="dh-complete-sub">Every item in this order has been completely dispatched.</div>
                    </div>
                    <div class="ms-auto">
                        <span class="dh-complete-badge">
                            <i class="ti ti-check"></i> 100% Complete
                        </span>
                    </div>
                </div>
            </div>
        @endif

        {{-- ══════════════════════════════════════════════════════════════
         FLASH MESSAGES
    ══════════════════════════════════════════════════════════════ --}}
        {{-- @if (session('success'))
    <div class="card-body pb-0">
        <div class="alert alert-success alert-dismissible fade show mb-0">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    </div>
    @endif

    @if ($errors->any())
    <div class="card-body pb-0">
        <div class="alert alert-danger alert-dismissible fade show mb-0">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    </div>
    @endif --}}

        <div class="card-body">
@php
    use App\Services\PaymentReceivableService;

    $receivableService = app(PaymentReceivableService::class);
@endphp
            <div class="table-responsive">
                <table class="table table-bordered table-hover">
                    <thead class="thead-light">
                        <tr>
                            <th class="dh-col-sr">Sr no</th>
                            @unless ($order->isRetail())
                                <th>Trip</th>
                            @endunless
                            <th>Product</th>
                            <th class="dh-col-bags">{{ \App\Support\ProductUnit::genericLabel() }}</th>
                            <th class="text-end">Amount</th>
                            <th class="text-end">Final amount</th>
                            <th class="dh-col-date">Dispatch date</th>
                            <th>Transport</th>
                            <th>Truck number</th>
                            <th>Driver contact</th>
                            <th class="dh-col-status">Status</th>
                            <th class="text-end">Balance Due</th>
                            <th class="text-center dh-col-action">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @php
                            $hasRows = false;
                            $tripDispatchCounts = $tripDispatchCounts ?? collect();
                            $tripWeeklyCounts = $tripWeeklyCounts ?? collect();
                        @endphp
                        @foreach ($order->items as $itemIndex => $item)
                            @foreach ($item->dispatches as $dispatch)
                                @php
                                    $hasRows = true;
                                    $showTrip = $dispatch->trip && ! $order->isRetail();
                                    $recv = $showTrip
                                        ? ['gross_amount' => $receivableService->grossAmount($dispatch), 'base_amount' => $receivableService->grossAmount($dispatch)]
                                        : $receivableService->summarizeDispatch($dispatch);
                                    $tripCount = (int) ($tripDispatchCounts[$dispatch->dispatch_trip_id] ?? 0);
                                    $tripWeeklyCount = (int) ($tripWeeklyCounts[$dispatch->dispatch_trip_id] ?? 0);
                                    $tripStays = $tripCount > 1 || $tripWeeklyCount > 0 || (bool) $dispatch->weekly_report_item_id;
                                    $dailyTrip = (bool) ($dispatch->trip?->weekly_report_id || $tripWeeklyCount > 0 || $dispatch->weekly_report_item_id);
                                    $rowProductName = $dispatch->product?->name ?? $item->product?->name ?? '';
                                    $rowQtyLabel = app(\App\Services\KgContract::class)->qtyLabel((int) $dispatch->no_of_bags, $dispatch->product?->unit ?? $item->product?->unit, $dispatch->bag_kg, $dispatch->dispatch_kg, $dispatch->line_role);
                                    $rowReturnedBags = (int) ($creditNotes ?? collect())->where('dispatch_id', $dispatch->id)->sum('bags');
                                    $rowReturnCut = (float) ($creditNotes ?? collect())->where('dispatch_id', $dispatch->id)->sum('cut_amount');
                                    $rowAmountAfterReturn = max(0, round((float) $recv['gross_amount'] - $rowReturnCut, 2));
                                @endphp
                                <tr class="{{ $rowReturnedBags > 0 ? 'sales-return-row' : '' }}">
                                    <td class="text-center">{{ $itemIndex + 1 }}</td>
                                    @unless ($order->isRetail())
                                        <td>
                                            @if ($showTrip)
                                                <a href="{{ route('dispatch.index', ['trip_id' => $dispatch->trip->id]) }}"
                                                    class="badge bg-light text-dark text-decoration-none"
                                                    title="Open this trip in Dispatch Management">{!! $dispatch->trip->displayLabelHtml() !!}</a>
                                            @else
                                                —
                                            @endif
                                        </td>
                                    @endunless
                                    <td>{{ ($dispatch->line_role === 'sub' ? 'Sub · ' : '').($dispatch->product?->name ?? $item->product?->name ?? '—') }}@include('partials.main-product-reference', ['line' => $dispatch])@include('partials.price-basis', ['item' => $item])</td>
                                    <td>
                                        {{ $rowQtyLabel }}
                                        @if ($rowReturnedBags > 0)
                                            @php
                                                $historyReturnKg = ((float) ($dispatch->bag_kg ?? 0) > 0 && (float) ($dispatch->dispatch_kg ?? 0) > 0)
                                                    ? round($rowReturnedBags * (float) $dispatch->bag_kg, 2)
                                                    : 0;
                                                $historyReturnQty = $historyReturnKg > 0
                                                    ? app(\App\Services\KgContract::class)->qtyLabel($rowReturnedBags, $dispatch->product?->unit ?? $item->product?->unit, $dispatch->bag_kg, $historyReturnKg, $dispatch->line_role)
                                                    : $rowReturnedBags.' Bag';
                                            @endphp
                                            <div class="small">Returned {{ $historyReturnQty }}</div>
                                        @endif
                                    </td>
                                    <td class="text-end text-nowrap">
                                        {{ PaymentReceivableService::formatMoney($recv['gross_amount']) }}
                                        @if ($rowReturnCut > 0)
                                            <div class="small text-muted">− {{ PaymentReceivableService::formatMoney($rowReturnCut) }} return</div>
                                            <div class="small fw-medium">{{ PaymentReceivableService::formatMoney($rowAmountAfterReturn) }}</div>
                                        @endif
                                    </td>
                                    <td class="text-end text-nowrap fw-medium">{{ $showTrip ? '—' : PaymentReceivableService::formatMoney($recv['base_amount']) }}</td>
                                    <td>{{ $dispatch->dispatch_date?->format('d M Y') ?? '—' }}</td>
                                    <td>{{ $dispatch->transporter?->name ?? '—' }}</td>
                                    <td>{{ $dispatch->truck_number }}</td>
                                    <td>{{ $dispatch->driver_contact }}</td>
                                    <td>
                                        @if ($showTrip)
                                            {!! $dispatch->trip->statusBadge() !!}
                                        @else
                                            {!! $dispatch->statusBadge() !!}
                                            @if ((int) $dispatch->status === \App\Models\DispatchManagement::STATUS_PARTIAL && $dispatch->partial_paid_amount !== null)
                                                <small class="d-block text-muted mt-1">₹{{ number_format((float) $dispatch->partial_paid_amount, 2) }}</small>
                                            @endif
                                        @endif
                                        @php $historyReturnBadge = app(\App\Services\DispatchReturn::class)->badge($rowReturnedBags, (int) $dispatch->no_of_bags); @endphp
                                        @if ($historyReturnBadge !== '')
                                            <div class="mt-1">{!! $historyReturnBadge !!}</div>
                                        @endif
                                    </td>
                                    <td class="text-end text-nowrap fw-medium">
                                        {{ $showTrip ? '—' : $receivableService->formatBalanceDueDisplay($dispatch) }}
                                    </td>
                                    <td class="text-center">
                                        <div class="dh-action-btns">

                                            @can('edit-dispatch')
                                                <button type="button" class="btn btn-sm btn-outline-warning edit-dispatch-btn"
                                                    title="Edit" data-id="{{ $dispatch->id }}"
                                                    data-no-of-bags="{{ $dispatch->no_of_bags }}"
                                                    data-less-freight="{{ $dispatch->less_freight_per_qty }}"
                                                    data-unit-price="{{ app(\App\Services\KgContract::class)->billingUnitPrice($dispatch) }}"
                                                    data-dispatch-date="{{ $dispatch->dispatch_date?->format('Y-m-d') }}"
                                                    data-transport-id="{{ $dispatch->transport_id }}"
                                                    data-truck-number="{{ $dispatch->truck_number }}"
                                                    data-driver-contact="{{ $dispatch->driver_contact }}"
                                                    data-status="{{ $dispatch->status }}"
                                                    data-partial-paid-amount="{{ $dispatch->partial_paid_amount }}"
                                                    data-accrued-late-fee="{{ $dispatch->accrued_late_fee }}"
                                                    data-late-fee-dispatch-id="{{ $dispatch->late_fee_dispatch_id }}"
                                                    data-late-fee-source-label="{{ PaymentReceivableService::lateFeeSourceLabel($dispatch->late_fee_source) }}"
                                                    data-product-name="{{ $rowProductName }}"
                                                    data-product-unit="{{ $dispatch->product?->unit ?? $item->product?->unit ?? '' }}"
                                                    data-uses-kg="{{ $item->usesKgContract() ? 1 : 0 }}"
                                                    data-line-role="{{ $dispatch->line_role ?: 'main' }}"
                                                    data-bag-kg="{{ $dispatch->bag_kg }}"
                                                    data-dispatch-kg="{{ $dispatch->dispatch_kg }}"
                                                    data-product-id="{{ $dispatch->product_id }}"
                                                    data-main-product-id="{{ $item->product_id }}"
                                                    data-main-unit-price="{{ $item->unit_price }}"
                                                    data-effective-pending="{{ $item->usesKgContract() ? app(\App\Services\KgContract::class)->remainingKg($item, null, null) + (float) $dispatch->dispatch_kg : $item->maxBagsWhenEditing($dispatch) }}"
                                                    data-update-url="{{ route('dispatch.update', $dispatch->id) }}">
                                                    <i class="ti ti-edit"></i>
                                                </button>
                                            @endcan

                                            @can('edit-dispatch')
                                            @if (! $order->isRetail())
                                                @php
                                                    $returnedBags = (int) ($creditNotes ?? collect())->where('dispatch_id', $dispatch->id)->sum('bags');
                                                    $returnable = max(0, (int) $dispatch->no_of_bags - $returnedBags);
                                                @endphp
                                                @if ($returnable > 0)
                                                    <button type="button" class="btn btn-sm btn-outline-primary return-bags-btn"
                                                        title="Return bags"
                                                        data-bs-toggle="modal" data-bs-target="#returnBagsModal"
                                                        data-action="{{ route('dispatch.returns.store', $dispatch->id) }}"
                                                        data-max="{{ $returnable }}"
                                                        data-label="{{ $rowProductName }} · {{ $rowQtyLabel }} · {{ $showTrip ? $dispatch->trip?->displayLabel() : $order->unique_order_id }}">
                                                        <i class="ti ti-arrow-back-up"></i>
                                                    </button>
                                                @endif
                                            @endif
                                            @endcan

                                            @can('delete-dispatch')
                                                <form action="{{ route('dispatch.destroy', $dispatch->id) }}"
                                                    method="POST" class="delete-dispatch-form d-inline">
                                                    @csrf
                                                    @method('DELETE')
                                                    <input type="hidden" name="delete_mode" value="line">
                                                    <button type="button"
                                                        class="btn btn-sm btn-outline-danger delete-dispatch-btn"
                                                        title="{{ $showTrip ? 'Remove from trip' : 'Delete' }}"
                                                        data-line-delete="1"
                                                        data-trip-count="{{ $showTrip ? $tripCount : 0 }}"
                                                        data-trip-stays="{{ $showTrip && $tripStays ? '1' : '0' }}"
                                                        data-daily-trip="{{ $showTrip && $dailyTrip ? '1' : '0' }}"
                                                        data-product-name="{{ $rowProductName }}"
                                                        data-dispatch-date="{{ $dispatch->dispatch_date?->format('d M Y') ?? '' }}"
                                                        data-no-of-bags="{{ $dispatch->no_of_bags }}"
                                                        data-qty-label="{{ $rowQtyLabel }}"
                                                        data-product-unit="{{ $dispatch->product?->unit ?? $item->product?->unit ?? '' }}"
                                                        data-trip-label="{{ $showTrip ? $dispatch->trip?->displayLabel() : '' }}">
                                                        <i class="ti ti-trash"></i>
                                                    </button>
                                                </form>
                                            @endcan

                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        @endforeach

                        @if (!$hasRows)
                            <tr>
                                <td colspan="{{ $order->isRetail() ? 12 : 13 }}" class="text-center text-muted py-4">
                                    No dispatch entries found for this order.
                                </td>
                            </tr>
                        @endif
                    </tbody>
                </table>
            </div>

            @include('sales.partials.reserved-credit', ['allocation' => $order->creditAllocation])
            @include('sales.partials.return-lines', ['returns' => $creditNotes ?? collect()])

            <div class="mt-3">
                <a href="{{ route('order.index') }}" class="btn btn-light">
                    <i class="ti ti-arrow-left me-1"></i>Back to Orders
                </a>
            </div>
        </div>
    </div>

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
    <script>
        document.addEventListener('click', function (event) {
            var button = event.target.closest ? event.target.closest('.return-bags-btn') : null;
            if (!button) return;
            var form = document.getElementById('returnBagsForm');
            form.action = button.getAttribute('data-action');
            form.querySelector('[name="bags"]').max = button.getAttribute('data-max');
            form.querySelector('[name="bags"]').value = button.getAttribute('data-max');
            document.getElementById('returnBagsLabel').textContent = button.getAttribute('data-label') + ' · up to ' + button.getAttribute('data-max') + ' bags';
        });
    </script>

    {{-- ══════════════════════════════════════════════════════════════
     ADD NEW DISPATCH — MODAL
══════════════════════════════════════════════════════════════ --}}
    @can('add-dispatch')
        <div class="modal fade" id="addDispatchModal" tabindex="-1" aria-labelledby="addDispatchModalLabel"
            aria-hidden="true">
            <div class="modal-dialog modal-lg">
                <div class="modal-content">

                    <div class="modal-header">
                        <h5 class="modal-title" id="addDispatchModalLabel">
                            <i class="ti ti-truck me-2"></i>Add New Dispatch
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>

                    {{-- novalidate disables browser native popups; jQuery Validate handles everything --}}
                    <form action="{{ route('dispatch.store') }}" method="POST" id="dispatchForm" novalidate>
                        @csrf
                        <input type="hidden" name="order_id" value="{{ $order->id }}">
                        <input type="hidden" name="product_id" id="dispatchProductId">

                        <div class="modal-body">
                            <div class="row">

                                {{-- ── Product / Order Item ──────────────────────── --}}
                                <div class="col-md-12 mb-3">
                                    <label class="col-form-label">
                                        Product <span class="text-danger">*</span>
                                    </label>
                                    <select name="order_item_id" id="dispatchOrderItemId" class="form-select">
                                        <option value="">-- Select Product --</option>
                                        @foreach ($order->items as $item)
                                            @php
                                                $kg = app(\App\Services\KgContract::class);
                                                $usesKg = $kg->usesKg($item);
                                                $pending = $usesKg ? $kg->remainingKg($item) : $item->pendingQty();
                                            @endphp
                                            <option value="{{ $item->id }}" data-product-id="{{ $item->product_id }}"
                                                data-product-unit="{{ $item->product?->unit ?? '' }}"
                                                data-unit-price="{{ $item->unit_price }}"
                                                data-uses-kg="{{ $usesKg ? 1 : 0 }}"
                                                data-pending="{{ $pending }}" {{ $pending <= 0 ? 'disabled' : '' }}>
                                                {{ $item->product?->name }}{{ \App\Support\SodaOrderPriceBasis::suffix($item) }}
                                                — {{ $usesKg ? 'Contract: '.$kg->formatKg($kg->contractKg($item)).', Remaining: '.$kg->formatKg($pending) : 'Ordered: '.$item->qty.', Pending: '.$pending }}
                                            </option>
                                        @endforeach
                                    </select>
                                    {{-- jQuery Validate error target --}}
                                    <span class="field-error" id="order_item_id-error"></span>
                                    <small class="text-info fw-semibold d-block mt-1" id="dispatchPendingHint"></small>
                                </div>

                                <div class="col-md-6 mb-3 d-none" id="dispatchRoleWrap">
                                    <label class="col-form-label">Main / Sub</label>
                                    <select name="line_role" id="dispatchLineRole" class="form-select">
                                        <option value="main">Main product</option>
                                        <option value="sub">Sub product</option>
                                    </select>
                                </div>
                                <div class="col-md-6 mb-3 d-none" id="dispatchSubProductWrap">
                                    <label class="col-form-label">Sub product</label>
                                    <select id="dispatchSubProduct" class="form-select">
                                        <option value="">— Select sub product —</option>
                                    </select>
                                    <small class="text-muted d-block mt-1" id="dispatchMainReference"></small>
                                    <span class="field-error" id="product_id-error"></span>
                                </div>
                                <div class="col-md-6 mb-3 d-none" id="dispatchSubPriceWrap">
                                    <label class="col-form-label">Price</label>
                                    <input type="number" name="unit_price" id="dispatchSubPrice" class="form-control" min="0.01" step="0.01" placeholder="0">
                                    <span class="field-error" id="unit_price-error"></span>
                                </div>
                                <div class="col-md-6 mb-3 d-none" id="dispatchBagKgWrap">
                                    <label class="col-form-label">Per bag KG</label>
                                    <input type="number" name="bag_kg" id="dispatchBagKg" class="form-control" min="0.01" step="0.01" placeholder="Any number">
                                    <span class="field-error" id="bag_kg-error"></span>
                                </div>
                                <div class="col-md-6 mb-3 d-none" id="dispatchKgWrap">
                                    <label class="col-form-label">Qty in KG</label>
                                    <input type="number" name="dispatch_kg" id="dispatchKg" class="form-control" min="0.01" step="0.01" placeholder="0">
                                    <span class="field-error" id="dispatch_kg-error"></span>
                                </div>

                                {{-- ── No of Bags ────────────────────────────────── --}}
                                <div class="col-md-6 mb-3">
                                    <label class="col-form-label">
                                        <span id="dispatchQtyLabel">{{ \App\Support\ProductUnit::quantityFieldLabel() }}</span> <span class="text-danger">*</span>
                                    </label>
                                    <input type="number" name="no_of_bags" id="dispatchNoBags" class="form-control"
                                        placeholder="0" min="1">
                                    <span class="field-error" id="no_of_bags-error"></span>
                                </div>
                                @unless ($order->isRetail())
                                    @include('dispatch_management.partials.extra-sub-products', ['boxId' => 'dispatchExtraSubs'])
                                @endunless

                                @unless ($order->isRetail())
                                    <div class="col-md-6 mb-3">
                                        <label class="col-form-label">Less freight / qty</label>
                                        <input type="number" name="less_freight_per_qty" id="dispatchLessFreight" class="form-control"
                                            placeholder="Optional" min="0" step="0.01" value="{{ old('less_freight_per_qty') }}">
                                        <small class="text-muted">Optional. Deducted for each qty on this dispatch.</small>
                                        <span class="field-error" id="less_freight_per_qty-error"></span>
                                        <div class="small mt-1" id="dispatchLessFreightPreview"></div>
                                    </div>
                                @endunless

                                {{-- ── Dispatch Date ─────────────────────────────── --}}
                                <div class="col-md-6 mb-3">
                                    <label class="col-form-label">
                                        Dispatch Date <span class="text-danger">*</span>
                                    </label>
                                    <div class="icon-form">
                                        <span class="form-icon"><i class="ti ti-calendar-check"></i></span>
                                        <input type="text" name="dispatch_date" id="dispatchDate"
                                            class="form-control flatpickr" placeholder="DD-MM-YYYY" autocomplete="off">
                                    </div>
                                    <span class="field-error" id="dispatch_date-error"></span>
                                </div>

                                {{-- ── Transport (transporter dropdown) ─────────── --}}
                                @unless ($order->isRetail())
                                <div class="col-md-4 mb-3">
                                    <label class="col-form-label">
                                        Transport <span class="text-danger">*</span>
                                    </label>
                                    <select name="transport_id" id="dispatchTransport" class="form-select">
                                        <option value="">-- Select Transporter --</option>
                                        @forelse ($transporters as $transporter)
                                            <option value="{{ $transporter->id }}"
                                                {{ old('transport_id') == $transporter->id ? 'selected' : '' }}>
                                                {{ $transporter->name }}
                                            </option>
                                        @empty
                                            <option value="" disabled>No transporters found</option>
                                        @endforelse
                                    </select>
                                    <span class="field-error" id="transport_id-error"></span>
                                    @can('add-transporter')
                                        <a href="javascript:void(0)" id="dispatchAddTransporterLink"
                                            class="text-primary fw-semibold small d-inline-block mt-1">
                                            <i class="ti ti-plus me-1"></i>Add Transporter
                                        </a>
                                    @endcan
                                </div>

                                {{-- ── Truck Number (dynamic dropdown) ─────────── --}}
                                <div class="col-md-4 mb-3">
                                    <label class="col-form-label">
                                        Truck Number <span class="text-danger">*</span>
                                    </label>
                                    <select name="truck_number" id="dispatchTruckNumber" class="form-select" disabled>
                                        <option value="">-- Select Transporter First --</option>
                                    </select>
                                    <span class="field-error" id="truck_number-error"></span>
                                    @can('add-truck')
                                        <a href="javascript:void(0)" id="dispatchAddTruckLink"
                                            class="text-primary fw-semibold small d-inline-block mt-1"
                                            style="display: none;">
                                            <i class="ti ti-plus me-1"></i>Add Truck
                                        </a>
                                    @endcan
                                </div>
                                @endunless

                                {{-- ── Driver Contact (auto-filled from transporter) --}}
                                <div class="col-md-4 mb-3">
                                    <label class="col-form-label">
                                        Driver Contact <span class="text-danger">*</span>
                                    </label>
                                    <input type="text" name="driver_contact" id="dispatchDriverContact"
                                        class="form-control" placeholder="Auto-filled from transporter"
                                        value="{{ old('driver_contact') }}">
                                    <span class="field-error" id="driver_contact-error"></span>
                                </div>

                                @include('dispatch_management.partials.status-field', [
                                    'idPrefix' => 'dispatch',
                                    'value'    => old('status', '0'),
                                    'hidePartial' => $order->isRetail(),
                                ])

                                @include('dispatch_management.partials.manual-late-fee-field', [
                                    'idPrefix' => 'dispatch',
                                    'errorId' => 'accrued_late_fee',
                                    'showDispatchLink' => ! $order->isRetail(),
                                ])

                            </div>
                        </div>

                        <div class="modal-footer">
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">
                                Cancel
                            </button>
                            <button type="submit" class="btn btn-primary" id="saveDispatchBtn">
                                <i class="ti ti-check me-1"></i>Save Dispatch
                            </button>
                        </div>
                    </form>

                </div>
            </div>
        </div>
    @endcan

    {{-- ══════════════════════════════════════════════════════════════
     EDIT DISPATCH — MODAL
══════════════════════════════════════════════════════════════ --}}
    @can('edit-dispatch')
        <div class="modal fade" id="editDispatchModal" tabindex="-1" aria-labelledby="editDispatchModalLabel"
            aria-hidden="true">
            <div class="modal-dialog modal-lg">
                <div class="modal-content">

                    <div class="modal-header">
                        <h5 class="modal-title" id="editDispatchModalLabel">
                            <i class="ti ti-edit me-2"></i>Edit Dispatch
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>

                    <form id="editDispatchForm" method="POST" action="" novalidate>
                        @csrf
                        @method('PUT')

                        <div class="modal-body">
                            <div class="row">

                                {{-- ── Product (read-only display) ──────────────── --}}
                                <div class="col-md-12 mb-3">
                                    <label class="col-form-label">Product</label>
                                    <div class="edit-product-display">
                                        <i class="ti ti-package"></i>
                                        <span id="editProductName">—</span>
                                    </div>
                                    <small class="text-info fw-semibold d-block mt-1" id="editPendingHint"></small>
                                </div>

                                <input type="hidden" name="product_id" id="editProductId">
                                <div class="col-md-6 mb-3 d-none" id="editRoleWrap">
                                    <label class="col-form-label">Main / Sub</label>
                                    <select name="line_role" id="editLineRole" class="form-select">
                                        <option value="main">Main product</option>
                                        <option value="sub">Sub product</option>
                                    </select>
                                </div>
                                <div class="col-md-6 mb-3 d-none" id="editSubProductWrap">
                                    <label class="col-form-label">Sub product</label>
                                    <select id="editSubProduct" class="form-select">
                                        <option value="">— Select sub product —</option>
                                    </select>
                                    <small class="text-muted d-block mt-1" id="editMainReference"></small>
                                    <span class="field-error" id="edit_product_id-error"></span>
                                </div>
                                <div class="col-md-6 mb-3 d-none" id="editSubPriceWrap">
                                    <label class="col-form-label">Price</label>
                                    <input type="number" name="unit_price" id="editSubPrice" class="form-control" min="0.01" step="0.01" placeholder="0">
                                    <span class="field-error" id="edit_unit_price-error"></span>
                                </div>
                                <div class="col-md-6 mb-3 d-none" id="editBagKgWrap">
                                    <label class="col-form-label">Per bag KG</label>
                                    <input type="number" name="bag_kg" id="editBagKg" class="form-control" min="0.01" step="0.01" placeholder="Any number">
                                    <span class="field-error" id="edit_bag_kg-error"></span>
                                </div>
                                <div class="col-md-6 mb-3 d-none" id="editKgWrap">
                                    <label class="col-form-label">Qty in KG</label>
                                    <input type="number" name="dispatch_kg" id="editDispatchKg" class="form-control" min="0.01" step="0.01" placeholder="0">
                                    <span class="field-error" id="edit_dispatch_kg-error"></span>
                                </div>

                                {{-- ── No of Bags ────────────────────────────────── --}}
                                <div class="col-md-6 mb-3">
                                    <label class="col-form-label">
                                        <span id="editDispatchQtyLabel">{{ \App\Support\ProductUnit::quantityFieldLabel() }}</span> <span class="text-danger">*</span>
                                    </label>
                                    <input type="number" name="no_of_bags" id="editNoBags" class="form-control"
                                        placeholder="0" min="1">
                                    <span class="field-error" id="edit_no_of_bags-error"></span>
                                </div>

                                @unless ($order->isRetail())
                                    <div class="col-md-6 mb-3">
                                        <label class="col-form-label">Less freight / qty</label>
                                        <input type="number" name="less_freight_per_qty" id="editLessFreight" class="form-control"
                                            placeholder="Optional" min="0" step="0.01">
                                        <small class="text-muted">Optional. Deducted for each qty on this dispatch.</small>
                                        <span class="field-error" id="edit_less_freight_per_qty-error"></span>
                                        <div class="small mt-1" id="editLessFreightPreview"></div>
                                    </div>
                                @endunless

                                {{-- ── Dispatch Date ─────────────────────────────── --}}
                                <div class="col-md-6 mb-3">
                                    <label class="col-form-label">
                                        Dispatch Date <span class="text-danger">*</span>
                                    </label>
                                    <div class="icon-form">
                                        <span class="form-icon"><i class="ti ti-calendar-check"></i></span>
                                        <input type="text" name="dispatch_date" id="editDispatchDate"
                                            class="form-control flatpickr" placeholder="DD-MM-YYYY" autocomplete="off">
                                    </div>
                                    <span class="field-error" id="edit_dispatch_date-error"></span>
                                </div>

                                {{-- ── Transport ─────────────────────────────────── --}}
                                @unless ($order->isRetail())
                                <div class="col-md-4 mb-3">
                                    <label class="col-form-label">
                                        Transport <span class="text-danger">*</span>
                                    </label>
                                    <select name="transport_id" id="editTransport" class="form-select">
                                        <option value="">-- Select Transporter --</option>
                                        @forelse ($transporters as $transporter)
                                            <option value="{{ $transporter->id }}">
                                                {{ $transporter->name }}
                                            </option>
                                        @empty
                                            <option value="" disabled>No transporters found</option>
                                        @endforelse
                                    </select>
                                    <span class="field-error" id="edit_transport_id-error"></span>
                                    @can('add-transporter')
                                        <a href="javascript:void(0)" id="editAddTransporterLink"
                                            class="text-primary fw-semibold small d-inline-block mt-1">
                                            <i class="ti ti-plus me-1"></i>Add Transporter
                                        </a>
                                    @endcan
                                </div>

                                {{-- ── Truck Number (dynamic dropdown) ─────────── --}}
                                <div class="col-md-4 mb-3">
                                    <label class="col-form-label">
                                        Truck Number <span class="text-danger">*</span>
                                    </label>
                                    <select name="truck_number" id="editTruckNumber" class="form-select" disabled>
                                        <option value="">-- Loading trucks... --</option>
                                    </select>
                                    <span class="field-error" id="edit_truck_number-error"></span>
                                    @can('add-truck')
                                        <a href="javascript:void(0)" id="editAddTruckLink"
                                            class="text-primary fw-semibold small d-inline-block mt-1"
                                            style="display: none;">
                                            <i class="ti ti-plus me-1"></i>Add Truck
                                        </a>
                                    @endcan
                                </div>
                                @endunless

                                {{-- ── Driver Contact ────────────────────────────── --}}
                                <div class="col-md-4 mb-3">
                                    <label class="col-form-label">
                                        Driver Contact <span class="text-danger">*</span>
                                    </label>
                                    <input type="text" name="driver_contact" id="editDriverContact" class="form-control"
                                        placeholder="Mobile number">
                                    <span class="field-error" id="edit_driver_contact-error"></span>
                                </div>

                                @include('dispatch_management.partials.status-field', [
                                    'idPrefix' => 'edit',
                                    'errorId'  => 'edit_status',
                                    'value'    => '0',
                                    'hidePartial' => $order->isRetail(),
                                ])

                                @include('dispatch_management.partials.manual-late-fee-field', [
                                    'idPrefix' => 'edit',
                                    'useOld' => false,
                                    'showDispatchLink' => ! $order->isRetail(),
                                ])

                                <div class="col-12">
                                    <hr class="my-2">
                                </div>

                                @include('dispatch_management.partials.receivable-summary-fields', [
                                    'idPrefix' => 'edit_recv',
                                ])

                            </div>
                        </div>

                        <div class="modal-footer">
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">
                                Cancel
                            </button>
                            <button type="submit" class="btn btn-warning" id="updateDispatchBtn">
                                <i class="ti ti-check me-1"></i>Update Dispatch
                            </button>
                        </div>
                    </form>

                </div>
            </div>
        </div>
    @endcan

    {{-- Quick-add modals for transporter & truck --}}
    @can('add-transporter')
        <div class="modal fade" id="quickTransporterModal" tabindex="-1" aria-labelledby="quickTransporterModalLabel"
            aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="quickTransporterModalLabel">
                            <i class="ti ti-user-plus me-2"></i>Add Transporter
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body" id="quickTransporterModalBody">
                        <div class="text-center text-muted py-5">
                            <i class="ti ti-loader-2 ti-spin fs-3"></i>
                            <p class="mb-0 mt-2">Loading form…</p>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="button" class="btn btn-primary" id="quickTransporterSubmitBtn">
                            <i class="ti ti-check me-1"></i>Save Transporter
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endcan

    @can('add-truck')
        <div class="modal fade" id="quickTruckModal" tabindex="-1" aria-labelledby="quickTruckModalLabel"
            aria-hidden="true">
            <div class="modal-dialog modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="quickTruckModalLabel">
                            <i class="ti ti-truck me-2"></i>Add Truck
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body" id="quickTruckModalBody">
                        <div class="text-center text-muted py-5">
                            <i class="ti ti-loader-2 ti-spin fs-3"></i>
                            <p class="mb-0 mt-2">Loading form…</p>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="button" class="btn btn-primary" id="quickTruckSubmitBtn">
                            <i class="ti ti-check me-1"></i>Save Truck
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endcan

    @if (!empty($editModalReopenPayload))
        <script type="application/json" id="dispatchEditReopenPayload">@json($editModalReopenPayload)</script>
    @endif

    @if (!empty($addDispatchOldInput))
        <script type="application/json" id="dispatchAddOldInput">@json($addDispatchOldInput)</script>
    @endif

@endsection
@section('script')
    @include('dispatch_management.partials.late-fee-dispatch-script')
    @include('dispatch_management.partials.status-field-script')
    @include('dispatch_management.partials.receivable-summary-script')

    <script>
        $(document).ready(function() {

            window.loadLateFeeDispatches($('#dispatch_late_fee_dispatch_id'), @json($order->id), $('#dispatch_late_fee_dispatch_id').attr('data-selected'), '', true);

            var qtyRequiredMsg = @json(\App\Support\ProductUnit::requiredMessage());
            var qtyGenericLabel = @json(\App\Support\ProductUnit::quantityFieldLabel());

            function quantityFieldLabel(unit) {
                return unit ? ('No of ' + unit) : qtyGenericLabel;
            }

            function maxAllowedHint(qty, unit) {
                return unit
                    ? ('Maximum allowed: ' + qty + ' ' + unit)
                    : ('Maximum allowed: ' + qty + ' bag / ton / kg');
            }

            /* ════════════════════════════════════════════════════════════
               SHARED HELPER — load trucks for a transporter via AJAX
               ---------------------------------------------------------
               transporterId  : the selected transporter's User ID
               $truckSelect   : the <select> to populate
               $contactInput  : the driver_contact <input> to update
               opts           : {
                   setTruckNumber  : pre-select this truck_number string,
                   setDriverContact: set contact to this value (overrides phone),
                   autoFillContact : if true, fill contact from transporter phone
               }
            ════════════════════════════════════════════════════════════ */
            var TRUCKS_URL = @json(route('dispatch.transporterTrucks', ':id'));

            function toggleAddTruckLink($transportSelect, $addTruckLink) {
                if (!$addTruckLink.length) {
                    return;
                }

                if ($transportSelect.val()) {
                    $addTruckLink.show();
                } else {
                    $addTruckLink.hide();
                }
            }

            function appendTransporterOption(id, name) {
                ['#dispatchTransport', '#editTransport'].forEach(function (selector) {
                    var $select = $(selector);
                    if (!$select.length) {
                        return;
                    }

                    if (!$select.find('option[value="' + id + '"]').length) {
                        $select.append($('<option>', { value: id, text: name }));
                    }
                });
            }

            function appendTruckOption($truckSelect, truckNumber) {
                if (!$truckSelect.length || !truckNumber) {
                    return;
                }

                if ($truckSelect.find('option[value="' + truckNumber + '"]').length === 0) {
                    $truckSelect.append(
                        $('<option>', { value: truckNumber, text: truckNumber })
                    );
                }

                $truckSelect.prop('disabled', false).val(truckNumber);
            }

            function loadTrucksForTransporter(transporterId, $truckSelect, $contactInput, opts) {
                opts = opts || {};
                var $transportSelect = opts.transportSelect || null;
                var $addTruckLink = opts.addTruckLink || null;

                if (!transporterId) {
                    $truckSelect
                        .html('<option value="">-- Select Transporter First --</option>')
                        .prop('disabled', true);
                    if ($transportSelect && $addTruckLink) {
                        toggleAddTruckLink($transportSelect, $addTruckLink);
                    }
                    return;
                }

                if ($transportSelect && $addTruckLink) {
                    toggleAddTruckLink($transportSelect, $addTruckLink);
                }

                /* Show loading state */
                $truckSelect
                    .html('<option value="">Loading trucks…</option>')
                    .prop('disabled', true);

                var url = TRUCKS_URL.replace(':id', transporterId);

                $.get(url)
                    .done(function(data) {
                        var opts_html = '<option value="">-- Select Truck Number --</option>';

                        if (data.trucks && data.trucks.length > 0) {
                            $.each(data.trucks, function(i, truck) {
                                opts_html += '<option value="' + $('<span>').text(truck.truck_number).html() + '">'
                                           + $('<span>').text(truck.truck_number).html()
                                           + '</option>';
                            });
                        } else {
                            opts_html += '<option value="" disabled>No trucks found for this transporter</option>';
                        }

                        $truckSelect.html(opts_html).prop('disabled', false);

                        /* Pre-select a specific truck number if requested */
                        if (opts.setTruckNumber) {
                            /* If the saved truck_number is not in the list (e.g. was deleted
                               from trucks table), add it as a fallback option */
                            if ($truckSelect.find('option[value="' + opts.setTruckNumber + '"]').length === 0) {
                                $truckSelect.append(
                                    '<option value="' + $('<span>').text(opts.setTruckNumber).html() + '">'
                                    + $('<span>').text(opts.setTruckNumber).html()
                                    + '</option>'
                                );
                            }
                            $truckSelect.val(opts.setTruckNumber);
                        }

                        /* Driver contact: use supplied value or auto-fill from transporter phone */
                        if (opts.setDriverContact !== undefined && opts.setDriverContact !== null) {
                            $contactInput.val(opts.setDriverContact);
                        } else if (opts.autoFillContact && data.phone) {
                            $contactInput.val(data.phone);
                        }
                    })
                    .fail(function() {
                        $truckSelect
                            .html('<option value="">-- Select Truck Number --</option>')
                            .prop('disabled', false);
                    });
            }


            /* ════════════════════════════════════════════════════════════
               ADD DISPATCH — flatpickr, product select, transporter, validate
            ════════════════════════════════════════════════════════════ */

            /* ── Flatpickr — Add form ──────────────────────────────────── */
            flatpickr('#dispatchDate', {
                dateFormat: 'Y-m-d',
                altInput: true,
                altFormat: 'd-m-Y',
                allowInput: true,
                onChange: function() {
                    $('#dispatch_date-error').text('');
                    $('#dispatchDate').next('.flatpickr-input').removeClass('is-invalid');
                }
            });

            var dispatchSubProducts = @json($subProducts);
            var mainProductNames = @json($order->items->mapWithKeys(fn ($orderItem) => [$orderItem->product_id => $orderItem->product?->name])->all());

            /* Read-only text under the Sub product box. */
            function showMainReference(selector, mainProductId) {
                var name = mainProductNames[mainProductId];
                $(selector).text(name ? 'Main: ' + name : '');
            }

            /* The main product of the order line is never offered as its own sub product. */
            function subProductsFor(mainProductId) {
                return dispatchSubProducts.filter(function (product) {
                    return String(product.id) !== String(mainProductId || '');
                });
            }

            function fillSubProducts(selector, mainProductId) {
                var $select = $(selector).empty().append($('<option>', { value: '', text: '— Select sub product —' }));
                subProductsFor(mainProductId).forEach(function (product) {
                    $('<option>', { value: product.id, text: product.name + ' (' + product.unit + ')' })
                        .attr('data-price', product.price || 0)
                        .appendTo($select);
                });
            }
            var extraSubs = $('#dispatchExtraSubs').length ? window.extraSubProducts('#dispatchExtraSubs', {
                products: function () { return subProductsFor($('#dispatchOrderItemId option:selected').data('product-id')); },
                first: function () { return { productId: $('#dispatchSubProduct').val(), kg: $('#dispatchKg').val() }; },
                remaining: function () { return $('#dispatchOrderItemId option:selected').data('pending'); },
                onChange: function () { refreshAddFreightPreview(); }
            }) : null;

            /* ── Product select: populate product_id + pending hint ─────── */
            function toggleDispatchKg() {
                var usesKg = String($('#dispatchOrderItemId option:selected').data('uses-kg')) === '1';
                var sub = $('#dispatchLineRole').val() === 'sub';
                $('#dispatchRoleWrap, #dispatchBagKgWrap, #dispatchKgWrap').toggleClass('d-none', !usesKg);
                $('#dispatchSubProductWrap, #dispatchSubPriceWrap').toggleClass('d-none', !usesKg || !sub);
                if (extraSubs) extraSubs.toggle(usesKg && sub);
                $('#dispatchNoBags').prop('readonly', usesKg);
                if (usesKg && sub) {
                    var productId = $('#dispatchSubProduct').val();
                    if (productId) $('#dispatchProductId').val(productId);
                    if (!(parseFloat($('#dispatchSubPrice').val()) > 0)) {
                        $('#dispatchSubPrice').val(selectedSubPrice('#dispatchSubProduct'));
                    }
                }
                if (usesKg) {
                    var bagKg = parseFloat($('#dispatchBagKg').val()) || 0;
                    var qtyKg = parseFloat($('#dispatchKg').val()) || 0;
                    if (bagKg > 0 && qtyKg > 0) {
                        var bags = qtyKg / bagKg;
                        if (Math.abs(bags - Math.round(bags)) < 0.001) {
                            $('#dispatchNoBags').val(Math.round(bags));
                        } else {
                            $('#dispatchNoBags').val('');
                        }
                    } else {
                        $('#dispatchNoBags').val('');
                    }
                }
            }

            function selectedSubPrice(selector) {
                var price = parseFloat($(selector).find('option:selected').data('price')) || 0;
                return price > 0 ? price : '';
            }

            $('#dispatchSubProduct').on('change', function () {
                $('#dispatchSubPrice').val(selectedSubPrice(this));
            });
            $('#editSubProduct').on('change', function () {
                $('#editSubPrice').val(selectedSubPrice(this));
            });
            $('#dispatchOrderItemId').on('change', function () {
                fillSubProducts('#dispatchSubProduct', $(this).find(':selected').data('product-id'));
                showMainReference('#dispatchMainReference', $(this).find(':selected').data('product-id'));
                $('#dispatchSubPrice').val('');
                if (extraSubs) extraSubs.reset();
            });
            $('#dispatchOrderItemId, #dispatchLineRole, #dispatchSubProduct, #dispatchBagKg, #dispatchKg').on('change input', function() {
                var $opt = $('#dispatchOrderItemId').find(':selected');
                var pending = $opt.data('pending');
                var prodId = $opt.data('product-id') || '';
                var unit = $opt.data('product-unit') || '';
                var usesKg = String($opt.data('uses-kg')) === '1';
                if (!usesKg || $('#dispatchLineRole').val() !== 'sub') {
                    $('#dispatchProductId').val(prodId);
                }
                $('#dispatchQtyLabel').text(usesKg ? 'Calculated bags' : quantityFieldLabel(unit));
                $('#dispatchPendingHint').text($opt.val()
                    ? (usesKg ? 'Remaining contract: ' + pending + ' KG' : 'Available pending qty: ' + pending + (unit ? ' ' + unit : ''))
                    : '');
                toggleDispatchKg();
            });

            /* ── Transporter change — load trucks + auto-fill driver contact */
            $('#dispatchTransport').on('change', function() {
                var transporterId = $(this).val();
                loadTrucksForTransporter(
                    transporterId,
                    $('#dispatchTruckNumber'),
                    $('#dispatchDriverContact'),
                    {
                        autoFillContact: true,
                        transportSelect: $('#dispatchTransport'),
                        addTruckLink: $('#dispatchAddTruckLink'),
                    }
                );
            });

            /* ── Reset Add modal on open ────────────────────────────────── */
            function refreshAddFreightPreview() {
                var usesKg = String($('#dispatchOrderItemId option:selected').data('uses-kg')) === '1';
                var sub = usesKg && $('#dispatchLineRole').val() === 'sub';
                var price = sub ? $('#dispatchSubPrice').val() : ($('#dispatchOrderItemId').find(':selected').data('unit-price') || 0);
                refreshDispatchFreightPreview('#dispatchNoBags', '#dispatchLessFreight', price, '#dispatchLessFreightPreview',
                    usesKg ? $('#dispatchKg').val() : null, sub && extraSubs ? extraSubs.totals() : null);
            }
            $('#dispatchForm').on('input change', '#dispatchNoBags, #dispatchLessFreight, #dispatchOrderItemId, #dispatchLineRole, #dispatchSubProduct, #dispatchSubPrice, #dispatchBagKg, #dispatchKg', refreshAddFreightPreview);

            function refreshEditFreightPreview() {
                var usesKg = String($('#editDispatchForm').attr('data-uses-kg')) === '1';
                var sub = usesKg && $('#editLineRole').val() === 'sub';
                refreshDispatchFreightPreview('#editNoBags', '#editLessFreight',
                    sub ? $('#editSubPrice').val() : (usesKg ? $('#editDispatchForm').data('mainUnitPrice') : $('#editDispatchForm').data('unitPrice')),
                    '#editLessFreightPreview', usesKg ? $('#editDispatchKg').val() : null);
            }
            $('#editLineRole, #editSubProduct, #editBagKg, #editDispatchKg').on('change input', toggleEditKg);
            $('#editDispatchForm').on('input change', '#editNoBags, #editLessFreight, #editLineRole, #editSubProduct, #editSubPrice, #editBagKg, #editDispatchKg', refreshEditFreightPreview);

            $('#addDispatchModal').on('show.bs.modal', function() {
                /* Reset truck dropdown to initial disabled state */
                $('#dispatchTruckNumber')
                    .html('<option value="">-- Select Transporter First --</option>')
                    .prop('disabled', true);
                $('#dispatchAddTruckLink').hide();
            });

            /* ── Custom rule: bags ≤ pending (Add form) ─────────────────── */
            $.validator.addMethod('maxPending', function(value) {
                var $opt = $('#dispatchOrderItemId').find(':selected');
                if (!$opt.val()) return true;
                return parseInt(value) <= (parseInt($opt.data('pending')) || 0);
            }, 'The entered quantity cannot exceed the pending quantity.');

            /* ── Custom rule: a typed late fee must name an earlier dispatch ─ */
            $.validator.addMethod('lateFeeDispatchRequired', function (value, element) {
                var fee = parseFloat($(element).closest('form').find('[name="accrued_late_fee"]').val());
                if (isNaN(fee) || fee <= 0) {
                    return true;
                }

                return $.trim(value || '') !== '';
            }, 'Please select the dispatch this late fee is for.');

            /* ── Validate — Add form ───────────────────────────────────── */
            $('#dispatchForm').validate({
                ignore: function (element) {
                    if ($(element).attr('id') === 'dispatchDate') {
                        return false;
                    }

                    if ($(element).hasClass('dispatch-partial-paid-field')) {
                        return !$('#dispatch_partial_amount_wrap').is(':visible');
                    }

                    return $(element).is(':hidden');
                },
                rules: {
                    order_item_id:  { required: true },
                    no_of_bags:     { required: true, number: true, min: 1, maxPending: true },
                    less_freight_per_qty: { number: true, min: 0 },
                    dispatch_date:  { required: true },
                    transport_id:   { required: true },
                    truck_number:   { required: true },
                    driver_contact:      { required: true },
                    status:              { required: true },
                    partial_paid_amount: { dispatchPartialAmount: true },
                    accrued_late_fee: { number: true, min: 0 },
                    late_fee_dispatch_id: { lateFeeDispatchRequired: true },
                },
                messages: {
                    order_item_id:  { required: 'Please select a product.' },
                    no_of_bags:     { required: qtyRequiredMsg, number: 'Please enter a valid number.', min: 'Must be at least 1.' },
                    dispatch_date:  { required: 'Please select a dispatch date.' },
                    transport_id:   { required: 'Please select a transporter.' },
                    truck_number:   { required: 'Please select a truck number.' },
                    driver_contact: { required: 'Driver contact is required.' },
                    status:         { required: 'Please select a payment status.' },
                },
                errorElement: 'span',
                errorClass: 'text-danger small d-block mt-1',
                errorPlacement: function(error, element) {
                    if (element.attr('name') === 'partial_paid_amount') {
                        error.appendTo('#dispatch_partial_paid_amount-error');
                        return;
                    }
                    if (element.attr('name') === 'late_fee_dispatch_id') {
                        error.appendTo('#dispatch_late_fee_dispatch_id-error');
                        return;
                    }
                    var $target = $('#' + element.attr('name') + '-error');
                    if ($target.length) {
                        $target.html(error);
                    } else if (element.attr('id') === 'dispatchDate') {
                        error.appendTo('#dispatch_date-error');
                    } else {
                        error.insertAfter(element);
                    }
                },
                highlight:   function(el) { var $e = $(el); $e.attr('id') === 'dispatchDate' ? $e.next('.flatpickr-input').addClass('is-invalid') : $e.addClass('is-invalid'); },
                unhighlight: function(el) { var $e = $(el); $e.attr('id') === 'dispatchDate' ? $e.next('.flatpickr-input').removeClass('is-invalid') : $e.removeClass('is-invalid'); },
                submitHandler: function (form) {
                    var $form = $(form);
                    $form.find('select:disabled, input:disabled, textarea:disabled').prop('disabled', false);
                    $form.find('.field-error').empty();
                    if (extraSubs && extraSubs.error()) {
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
                                    var $target = $('#' + key + '-error');
                                    if (!$target.length) {
                                        $target = $('#dispatch_' + key + '-error');
                                    }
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

            /* ── Re-open Add modal on server validation failure ─────────── */
            (function () {
                var addOldNode = document.getElementById('dispatchAddOldInput');
                if (!addOldNode) {
                    return;
                }

                try {
                    var addOld = JSON.parse(addOldNode.textContent);
                    if (addOld.transport_id) {
                        $('#dispatchTransport').val(addOld.transport_id);
                        loadTrucksForTransporter(
                            addOld.transport_id,
                            $('#dispatchTruckNumber'),
                            $('#dispatchDriverContact'),
                            {
                                setTruckNumber: addOld.truck_number || null,
                                setDriverContact: addOld.driver_contact || null,
                                transportSelect: $('#dispatchTransport'),
                                addTruckLink: $('#dispatchAddTruckLink'),
                            }
                        );
                    }
                    (new bootstrap.Modal(document.getElementById('addDispatchModal'))).show();
                } catch (e) {
                    console.error('Failed to restore add dispatch modal', e);
                }
            })();


            /* ════════════════════════════════════════════════════════════
               EDIT DISPATCH — flatpickr, transporter/truck, validate
            ════════════════════════════════════════════════════════════ */

            /* ── Flatpickr — Edit form ─────────────────────────────────── */
            var editDatePicker = flatpickr('#editDispatchDate', {
                dateFormat: 'Y-m-d',
                altInput: true,
                altFormat: 'd-m-Y',
                allowInput: true,
                onChange: function() {
                    $('#edit_dispatch_date-error').text('');
                    $('#editDispatchDate').next('.flatpickr-input').removeClass('is-invalid');
                }
            });

            /* Maximum bags allowed for the dispatch being edited */
            var editEffectivePending = 0;
            var editOriginalNoOfBags = 0;
            var editMaxAllowedBags = 0;

            /* ── Custom rule: bags ≤ effective pending (Edit form) ──────── */
            $.validator.addMethod('maxEditPending', function(value) {
                if (String($('#editDispatchForm').attr('data-uses-kg')) === '1') {
                    return true;
                }

                var qty = parseInt(value, 10);
                if (isNaN(qty)) {
                    return false;
                }

                /* Payment-only updates keep the same bag qty — always allow */
                if (qty === editOriginalNoOfBags) {
                    return true;
                }

                return qty <= editMaxAllowedBags;
            }, 'The entered quantity cannot exceed the pending quantity.');

            /* ── Validate — Edit form ──────────────────────────────────── */
            $('#editDispatchForm').validate({
                ignore: function (element) {
                    if ($(element).attr('id') === 'editDispatchDate') {
                        return false;
                    }

                    if ($(element).hasClass('dispatch-partial-paid-field')) {
                        return !$('#edit_partial_amount_wrap').is(':visible');
                    }

                    return $(element).is(':hidden');
                },
                rules: {
                    no_of_bags:     { required: true, number: true, min: 1, maxEditPending: true },
                    less_freight_per_qty: { number: true, min: 0 },
                    dispatch_date:  { required: true },
                    transport_id:   { required: true },
                    truck_number:   { required: true },
                    driver_contact:      { required: true },
                    status:              { required: true },
                    partial_paid_amount: { dispatchPartialAmount: true },
                    accrued_late_fee: { number: true, min: 0 },
                    late_fee_dispatch_id: { lateFeeDispatchRequired: true },
                },
                messages: {
                    no_of_bags:     { required: qtyRequiredMsg, number: 'Please enter a valid number.', min: 'Must be at least 1.' },
                    dispatch_date:  { required: 'Please select a dispatch date.' },
                    transport_id:   { required: 'Please select a transporter.' },
                    truck_number:   { required: 'Please select a truck number.' },
                    driver_contact: { required: 'Driver contact is required.' },
                    status:         { required: 'Please select a payment status.' },
                },
                errorElement: 'span',
                errorClass: 'text-danger small d-block mt-1',
                errorPlacement: function(error, element) {
                    if (element.attr('name') === 'partial_paid_amount') {
                        error.appendTo('#edit_partial_paid_amount-error');
                        return;
                    }
                    var $target = $('#edit_' + element.attr('name') + '-error');
                    if ($target.length) {
                        $target.html(error);
                    } else if (element.attr('id') === 'editDispatchDate') {
                        error.appendTo('#edit_dispatch_date-error');
                    } else {
                        error.insertAfter(element);
                    }
                },
                highlight:   function(el) { var $e = $(el); $e.attr('id') === 'editDispatchDate' ? $e.next('.flatpickr-input').addClass('is-invalid') : $e.addClass('is-invalid'); },
                unhighlight: function(el) { var $e = $(el); $e.attr('id') === 'editDispatchDate' ? $e.next('.flatpickr-input').removeClass('is-invalid') : $e.removeClass('is-invalid'); },
                invalidHandler: function (_event, validator) {
                    var firstError = validator.errorList[0];
                    if (firstError && firstError.message) {
                        if (typeof Swal !== 'undefined') {
                            Swal.fire({
                                icon: 'warning',
                                title: 'Please fix the form',
                                text: firstError.message,
                                confirmButtonText: 'OK',
                            });
                        }
                    }
                },
                submitHandler: function (form) {
                    var $form = $(form);
                    var action = $form.attr('action');

                    if (!action) {
                        if (typeof Swal !== 'undefined') {
                            Swal.fire({
                                icon: 'error',
                                title: 'Update failed',
                                text: 'Dispatch update URL is missing. Please close and reopen the edit dialog.',
                            });
                        }
                        return;
                    }

                    /* Disabled fields (e.g. truck dropdown while loading) are omitted from POST */
                    $form.find('select:disabled, input:disabled, textarea:disabled').prop('disabled', false);
                    HTMLFormElement.prototype.submit.call(form);
                },
            });

            /* ── Transporter change in Edit form — reload trucks ─────────── */
            $('#editTransport').on('change', function() {
                var transporterId = $(this).val();
                /* User manually changed transporter: load trucks + auto-fill contact */
                loadTrucksForTransporter(
                    transporterId,
                    $('#editTruckNumber'),
                    $('#editDriverContact'),
                    {
                        autoFillContact: true,
                        transportSelect: $('#editTransport'),
                        addTruckLink: $('#editAddTruckLink'),
                    }
                );
            });

            /* ── Clear stale server/client errors while editing ─────────── */
            $('#editDispatchForm').on('input change', 'input, select, textarea', function () {
                var $field = $(this);
                var name = $field.attr('name');

                $field.removeClass('is-invalid');
                if ($field.attr('id') === 'editDispatchDate') {
                    $field.next('.flatpickr-input').removeClass('is-invalid');
                }

                if (name === 'partial_paid_amount') {
                    $('#edit_partial_paid_amount-error').empty();
                    return;
                }

                if (name) {
                    $('#edit_' + name + '-error').empty();
                }
            });

            /* ── Helper: clear validation UI without resetting field values ── */
            function clearDispatchFormValidation($form) {
                var validator = $form.data('validator');
                if (validator) {
                    validator.hideErrors();
                }
                $form.find('.is-invalid').removeClass('is-invalid');
                $form.find('.field-error').empty();
                $form.find('#editDispatchDate').next('.flatpickr-input').removeClass('is-invalid');
            }

            /* ── Helper: populate edit modal fields ─────────────────────── */
            function refreshDispatchFreightPreview(qtySelector, rateSelector, price, previewSelector, kg, extra) {
                var qty = parseFloat($(qtySelector).val()) || 0;
                var rate = parseFloat($(rateSelector).val()) || 0;
                var unitPrice = parseFloat(price) || 0;
                if (qty <= 0 || unitPrice <= 0) {
                    $(previewSelector).text('');
                    return;
                }
                /* Contract KG is billed by KG. Less freight stays on the bag count. */
                var goodsQty = parseFloat(kg) || 0;
                var gross = (goodsQty > 0 ? goodsQty : qty) * unitPrice + (extra ? extra.gross : 0);
                var less = (qty + (extra ? extra.bags : 0)) * rate;
                var finalAmt = Math.max(0, gross - less);
                var fmt = function (n) {
                    return '₹ ' + n.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                };
                var text = extra && extra.count
                    ? (extra.count + 1) + ' sub products = ' + fmt(gross)
                    : (goodsQty > 0 ? goodsQty + ' KG' : qty) + ' × ' + fmt(unitPrice) + ' = ' + fmt(gross);
                if (rate > 0) {
                    text += ' − less freight ' + fmt(less);
                }
                text += ' = ' + fmt(finalAmt);
                $(previewSelector).text(text);
            }

            function toggleEditKg() {
                var usesKg = String($('#editDispatchForm').attr('data-uses-kg')) === '1';
                var sub = $('#editLineRole').val() === 'sub';
                $('#editRoleWrap, #editBagKgWrap, #editKgWrap').toggleClass('d-none', !usesKg);
                $('#editSubProductWrap, #editSubPriceWrap').toggleClass('d-none', !usesKg || !sub);
                $('#editNoBags').prop('readonly', usesKg);
                if (usesKg && sub) {
                    var productId = $('#editSubProduct').val();
                    if (productId) $('#editProductId').val(productId);
                } else if (usesKg) {
                    $('#editProductId').val($('#editDispatchForm').attr('data-main-product-id') || '');
                }
                if (usesKg) {
                    var bagKg = parseFloat($('#editBagKg').val()) || 0;
                    var qtyKg = parseFloat($('#editDispatchKg').val()) || 0;
                    if (bagKg > 0 && qtyKg > 0) {
                        var bags = qtyKg / bagKg;
                        if (Math.abs(bags - Math.round(bags)) < 0.001) {
                            $('#editNoBags').val(Math.round(bags));
                        } else {
                            $('#editNoBags').val('');
                        }
                    } else {
                        $('#editNoBags').val('');
                    }
                }
            }

            function populateEditModal(dispatchId, transportId, truckNumber, driverContact, status, partialPaidAmount, noBags, dispatchDate, productName, effectivePending, updateUrl, productUnit, validationErrors, lessFreight, unitPrice, accruedLateFee, lateFeeSourceLabel, lateFeeDispatchId, kg) {
                kg = kg || {};
                var usesKg = String(kg.usesKg || '0') === '1';
                editOriginalNoOfBags = parseInt(noBags, 10) || 0;
                editEffectivePending = parseInt(effectivePending, 10) || 0;
                editMaxAllowedBags = Math.max(editEffectivePending, editOriginalNoOfBags);
                clearDispatchFormValidation($('#editDispatchForm'));
                $('#editDispatchForm').attr('action', updateUrl || '');
                $('#editDispatchForm').attr('data-uses-kg', usesKg ? '1' : '0');
                $('#editDispatchForm').attr('data-main-product-id', kg.mainProductId || '');
                $('#editProductName').text(productName || '—');
                $('#editLineRole').val(kg.lineRole || 'main');
                fillSubProducts('#editSubProduct', kg.mainProductId);
                showMainReference('#editMainReference', kg.mainProductId);
                $('#editSubProduct').val(kg.lineRole === 'sub' ? (kg.productId || '') : '');
                $('#editSubPrice').val(kg.lineRole === 'sub' ? (unitPrice || '') : '');
                $('#editProductId').val(kg.productId || kg.mainProductId || '');
                $('#editBagKg').val(kg.bagKg || '');
                $('#editDispatchKg').val(kg.dispatchKg || '');
                toggleEditKg();
                $('#editNoBags').val(noBags);
                $('#editLessFreight').val(lessFreight || '');
                $('#editDispatchForm').data('unitPrice', unitPrice || 0);
                $('#editDispatchForm').data('mainUnitPrice', kg.mainUnitPrice || unitPrice || 0);
                refreshEditFreightPreview();
                $('#editDriverContact').val(driverContact);
                window.dispatchPaymentStatusHelpers.setFormStatus($('#editDispatchForm'), status, partialPaidAmount);
                $('#edit_accrued_late_fee').val(accruedLateFee === undefined || accruedLateFee === null ? '' : accruedLateFee);
                $('#edit_late_fee_source_label').text(lateFeeSourceLabel ? 'Saved as ' + lateFeeSourceLabel : '');
                $('#edit_late_fee_dispatch_id').attr('data-selected', lateFeeDispatchId || '');
                window.loadLateFeeDispatches($('#edit_late_fee_dispatch_id'), @json($order->id), lateFeeDispatchId || '', '', true, dispatchId);
                editDatePicker.setDate(dispatchDate, false);
                $('#editDispatchQtyLabel').text(usesKg ? 'Calculated bags' : quantityFieldLabel(productUnit || ''));
                $('#editPendingHint').text(usesKg
                    ? ('Remaining contract: ' + (kg.remainingKg || effectivePending || 0) + ' KG')
                    : maxAllowedHint(effectivePending, productUnit || ''));

                window.dispatchReceivableHelpers.loadForDispatch(
                    'edit_recv',
                    dispatchId,
                    @json(route('dispatch.paymentPopupData', ':id'))
                );

                /* Set transporter — then load its trucks and pre-select the saved truck */
                $('#editTransport').val(transportId);
                loadTrucksForTransporter(
                    transportId,
                    $('#editTruckNumber'),
                    $('#editDriverContact'),
                    {
                        setTruckNumber:  truckNumber,
                        setDriverContact: driverContact,
                        transportSelect: $('#editTransport'),
                        addTruckLink: $('#editAddTruckLink'),
                    }
                );

                if (validationErrors && typeof validationErrors === 'object') {
                    Object.keys(validationErrors).forEach(function (field) {
                        var messages = validationErrors[field];
                        if (!messages || !messages.length) {
                            return;
                        }

                        var message = messages[0];
                        if (field === 'partial_paid_amount') {
                            $('#edit_partial_paid_amount-error').text(message);
                            $('#edit_partial_paid_amount').addClass('is-invalid');
                            return;
                        }

                        var $target = $('#edit_' + field + '-error');
                        if ($target.length) {
                            $target.text(message);
                        }

                        var $input = $('#editDispatchForm').find('[name="' + field + '"]');
                        if ($input.length) {
                            $input.addClass('is-invalid');
                        }
                    });
                }

                (new bootstrap.Modal(document.getElementById('editDispatchModal'))).show();
            }

            /* ── Edit button click ───────────────────────────────────────── */
            $(document).on('click', '.edit-dispatch-btn', function() {
                var $btn = $(this);
                populateEditModal(
                    $btn.data('id'),
                    $btn.data('transport-id'),
                    $btn.attr('data-truck-number'),
                    $btn.attr('data-driver-contact'),
                    $btn.attr('data-status'),
                    $btn.attr('data-partial-paid-amount') || '',
                    $btn.data('no-of-bags'),
                    $btn.attr('data-dispatch-date'),
                    $btn.attr('data-product-name'),
                    parseInt($btn.attr('data-effective-pending'), 10) || 0,
                    $btn.attr('data-update-url'),
                    $btn.attr('data-product-unit'),
                    null,
                    $btn.attr('data-less-freight') || '',
                    $btn.attr('data-unit-price') || 0,
                    $btn.attr('data-accrued-late-fee') || '',
                    $btn.attr('data-late-fee-source-label') || '',
                    $btn.attr('data-late-fee-dispatch-id') || '',
                    {
                        usesKg: $btn.attr('data-uses-kg') || '0',
                        lineRole: $btn.attr('data-line-role') || 'main',
                        productId: $btn.attr('data-product-id') || '',
                        mainProductId: $btn.attr('data-main-product-id') || '',
                        bagKg: $btn.attr('data-bag-kg') || '',
                        dispatchKg: $btn.attr('data-dispatch-kg') || '',
                        mainUnitPrice: $btn.attr('data-main-unit-price') || 0,
                        remainingKg: $btn.attr('data-effective-pending') || ''
                    }
                );
            });

            (function () {
                var reopenNode = document.getElementById('dispatchEditReopenPayload');
                if (!reopenNode) {
                    return;
                }

                try {
                    var payload = JSON.parse(reopenNode.textContent);
                    populateEditModal(
                        payload.dispatchId,
                        payload.transportId,
                        payload.truckNumber,
                        payload.driverContact,
                        payload.status,
                        payload.partialPaidAmount || '',
                        payload.noOfBags,
                        payload.dispatchDate,
                        payload.productName,
                        payload.effectivePending,
                        payload.updateUrl,
                        payload.productUnit,
                        payload.validationErrors || null,
                        payload.lessFreight || '',
                        payload.unitPrice || 0,
                        payload.accruedLateFee || '',
                        payload.lateFeeSourceLabel || '',
                        payload.lateFeeDispatchId || '',
                        {
                            usesKg: payload.usesKg || '0',
                            lineRole: payload.lineRole || 'main',
                            productId: payload.productId || '',
                            mainProductId: payload.mainProductId || '',
                            bagKg: payload.bagKg || '',
                            dispatchKg: payload.dispatchKg || '',
                            mainUnitPrice: payload.mainUnitPrice || 0,
                            remainingKg: payload.remainingKg || payload.effectivePending || ''
                        }
                    );
                } catch (e) {
                    console.error('Failed to reopen edit dispatch modal', e);
                }
            })();


            /* ════════════════════════════════════════════════════════════
               QUICK ADD — Transporter & Truck
            ════════════════════════════════════════════════════════════ */

            var quickTruckContext = {
                transportSelect: '#dispatchTransport',
                truckSelect: '#dispatchTruckNumber',
            };

            function initQuickTransporterForm() {
                var $form = $('#quickTransporterForm');
                if (!$form.length) {
                    return;
                }

                $form.find('.qt-profile-input').off('change.qt').on('change.qt', function (event) {
                    var file = event.target.files[0];
                    if (!file) {
                        return;
                    }

                    var reader = new FileReader();
                    reader.onload = function (e) {
                        $('#qt_profilePreview').attr('src', e.target.result);
                    };
                    reader.readAsDataURL(file);
                });

                $('#quickTransporterModal').off('click.qt', '.qt-toggle-pw').on('click.qt', '.qt-toggle-pw', function () {
                    var $input = $(this).siblings('input');
                    var $icon = $(this).find('i');
                    if ($input.attr('type') === 'password') {
                        $input.attr('type', 'text');
                        $icon.removeClass('ti-eye-off').addClass('ti-eye');
                    } else {
                        $input.attr('type', 'password');
                        $icon.removeClass('ti-eye').addClass('ti-eye-off');
                    }
                });
            }

            function clearQuickTransporterErrors() {
                $('#quickTransporterForm .is-invalid').removeClass('is-invalid');
                $('#quickTransporterForm .qt-field-error').text('');
            }

            function showQuickTransporterErrors(errors) {
                clearQuickTransporterErrors();
                $.each(errors, function (field, messages) {
                    $('#quickTransporterForm [name="' + field + '"]').addClass('is-invalid');
                    $('#quickTransporterForm .qt-field-error[data-field="' + field + '"]').text(messages[0]);
                });
            }

            function clearQuickTruckErrors() {
                $('#quickTruckForm .is-invalid').removeClass('is-invalid');
                $('#quickTruckForm .qt-truck-field-error').text('');
            }

            function showQuickTruckErrors(errors) {
                clearQuickTruckErrors();
                $.each(errors, function (field, messages) {
                    $('#quickTruckForm [name="' + field + '"]').addClass('is-invalid');
                    $('#quickTruckForm .qt-truck-field-error[data-field="' + field + '"]').text(messages[0]);
                });
            }

            var quickTransporterTargetSelect = '#dispatchTransport';

            var quickTransporterModalEl = document.getElementById('quickTransporterModal');
            if (quickTransporterModalEl) {
                var quickTransporterModal = new bootstrap.Modal(quickTransporterModalEl);

                function openQuickTransporterModal(targetSelect) {
                    quickTransporterTargetSelect = targetSelect;
                    $('#quickTransporterModalBody').html(
                        '<div class="text-center text-muted py-5">' +
                        '<i class="ti ti-loader-2 ti-spin fs-3"></i>' +
                        '<p class="mb-0 mt-2">Loading form…</p></div>'
                    );
                    quickTransporterModal.show();

                    $.get(@json(route('users.transporter.quickCreateForm')))
                        .done(function (html) {
                            $('#quickTransporterModalBody').html(html);
                            initQuickTransporterForm();
                        })
                        .fail(function () {
                            $('#quickTransporterModalBody').html(
                                '<div class="alert alert-danger mb-0">Failed to load transporter form. Please try again.</div>'
                            );
                        });
                }

                $('#dispatchAddTransporterLink, #editAddTransporterLink').on('click', function () {
                    openQuickTransporterModal(
                        $(this).attr('id') === 'editAddTransporterLink' ? '#editTransport' : '#dispatchTransport'
                    );
                });

                $('#quickTransporterSubmitBtn').on('click', function () {
                    var $form = $('#quickTransporterForm');
                    if (!$form.length) {
                        return;
                    }

                    var $btn = $(this);
                    var formData = new FormData($form[0]);
                    $btn.prop('disabled', true);

                    $.ajax({
                        url: $form.attr('action'),
                        method: 'POST',
                        data: formData,
                        processData: false,
                        contentType: false,
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json',
                        },
                        success: function (res) {
                            quickTransporterModal.hide();
                            show_success(res.message || 'Transporter created successfully.');

                            var transporter = res.transporter;
                            if (!transporter) {
                                return;
                            }

                            appendTransporterOption(String(transporter.id), transporter.name);

                            var $target = $(quickTransporterTargetSelect);
                            $target.val(String(transporter.id)).trigger('change');

                            if (transporter.phone_no && $target.attr('id') === 'dispatchTransport') {
                                $('#dispatchDriverContact').val(transporter.phone_no);
                            } else if (transporter.phone_no && $target.attr('id') === 'editTransport') {
                                $('#editDriverContact').val(transporter.phone_no);
                            }
                        },
                        error: function (xhr) {
                            if (xhr.status === 422 && xhr.responseJSON && xhr.responseJSON.errors) {
                                showQuickTransporterErrors(xhr.responseJSON.errors);
                                show_error('Please correct the highlighted fields.');
                            } else {
                                show_error('Failed to create transporter. Please try again.');
                            }
                        },
                        complete: function () {
                            $btn.prop('disabled', false);
                        },
                    });
                });
            }

            var quickTruckModalEl = document.getElementById('quickTruckModal');
            if (quickTruckModalEl) {
                var quickTruckModal = new bootstrap.Modal(quickTruckModalEl);

                function openQuickTruckModal(context) {
                    quickTruckContext = context;
                    var transporterId = $(context.transportSelect).val();

                    if (!transporterId) {
                        show_error('Please select a transporter first.');
                        return;
                    }

                    $('#quickTruckModalBody').html(
                        '<div class="text-center text-muted py-5">' +
                        '<i class="ti ti-loader-2 ti-spin fs-3"></i>' +
                        '<p class="mb-0 mt-2">Loading form…</p></div>'
                    );
                    quickTruckModal.show();

                    $.get(@json(route('truck.quickCreateForm')), { transporter_id: transporterId })
                        .done(function (html) {
                            $('#quickTruckModalBody').html(html);
                        })
                        .fail(function (xhr) {
                            var message = 'Failed to load truck form. Please try again.';
                            if (xhr.status === 422 && xhr.responseJSON && xhr.responseJSON.message) {
                                message = xhr.responseJSON.message;
                            }
                            $('#quickTruckModalBody').html(
                                '<div class="alert alert-danger mb-0">' + $('<span>').text(message).html() + '</div>'
                            );
                        });
                }

                $('#dispatchAddTruckLink').on('click', function () {
                    openQuickTruckModal({
                        transportSelect: '#dispatchTransport',
                        truckSelect: '#dispatchTruckNumber',
                    });
                });

                $('#editAddTruckLink').on('click', function () {
                    openQuickTruckModal({
                        transportSelect: '#editTransport',
                        truckSelect: '#editTruckNumber',
                    });
                });

                $('#quickTruckSubmitBtn').on('click', function () {
                    var $form = $('#quickTruckForm');
                    if (!$form.length) {
                        return;
                    }

                    var $btn = $(this);
                    $btn.prop('disabled', true);

                    $.ajax({
                        url: $form.attr('action'),
                        method: 'POST',
                        data: $form.serialize(),
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json',
                        },
                        success: function (res) {
                            quickTruckModal.hide();
                            show_success(res.message || 'Truck added successfully.');

                            var truck = res.truck;
                            if (!truck || !truck.truck_number) {
                                return;
                            }

                            appendTruckOption($(quickTruckContext.truckSelect), truck.truck_number);
                        },
                        error: function (xhr) {
                            if (xhr.status === 422 && xhr.responseJSON && xhr.responseJSON.errors) {
                                showQuickTruckErrors(xhr.responseJSON.errors);
                                show_error('Please correct the highlighted fields.');
                            } else {
                                show_error('Failed to create truck. Please try again.');
                            }
                        },
                        complete: function () {
                            $btn.prop('disabled', false);
                        },
                    });
                });
            }


            /* ════════════════════════════════════════════════════════════
               DELETE DISPATCH — SweetAlert confirmation
            ════════════════════════════════════════════════════════════ */

            $(document).on('click', '.delete-dispatch-btn', function() {
                var $btn = $(this);
                var $form = $btn.closest('.delete-dispatch-form');
                var productName = $btn.data('product-name') || 'this product';
                var dispatchDate = $btn.data('dispatch-date') || '';
                var noOfBags = $btn.data('no-of-bags') || '';
                var productUnit = $btn.data('product-unit') || '';
                var tripLabel = $btn.data('trip-label') || '';
                var tripCount = parseInt($btn.data('trip-count') || '0', 10);
                var qtyLabel = $btn.attr('data-qty-label') || (productUnit ? (noOfBags + ' ' + productUnit) : noOfBags);
                var detailParts = [productName];

                if (tripLabel) {
                    detailParts.unshift(tripLabel);
                }
                if (qtyLabel) {
                    detailParts.push(qtyLabel);
                }
                if (dispatchDate) {
                    detailParts.push(dispatchDate);
                }

                var tripStays = String($btn.data('trip-stays')) === '1';
                var dailyTrip = String($btn.data('daily-trip')) === '1';
                var warning = 'Once deleted, it cannot be recovered.';
                if (tripLabel && dailyTrip) {
                    warning = tripLabel + ' will leave Dispatch Management and open again on Daily Dispatch.';
                } else if (tripLabel && tripStays) {
                    warning = 'This dispatch will be removed from ' + tripLabel + '. The other orders on this trip stay.';
                } else if (tripLabel) {
                    warning = 'This is the only dispatch on ' + tripLabel + ', so the trip will be deleted.';
                }
                Swal.fire({
                    title: 'Are you sure?',
                    html: 'You want to remove this dispatch entry?<br><strong>' +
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
                }).then(function(result) {
                    if (result.isConfirmed) {
                        $form.submit();
                    }
                });
            });

        });
    </script>
@endsection
