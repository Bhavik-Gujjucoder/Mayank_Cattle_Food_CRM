<?php

namespace App\Http\Controllers;

use App\Exports\DispatchManagementExport;
use App\Models\DealerManagement;
use App\Models\DispatchManagement;
use App\Models\DispatchTrip;
use App\Models\OrderItem;
use App\Models\OrderManagement;
use App\Models\Product;
use App\Models\Truck;
use App\Models\User;
use App\Models\WeeklyReportItem;
use App\Support\FinancialYear;
use App\Support\LessFreight;
use App\Support\ProductUnit;
use App\Support\SalesScope;
use App\Services\PaymentReceivableService;
use App\Services\SequentialDispatchService;
use App\Services\WeeklyReportService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Yajra\DataTables\DataTables;

class DispatchManagementController extends Controller
{
    public function __construct(
        protected SequentialDispatchService $sequentialDispatch,
        protected WeeklyReportService $weeklyReports,
    ) {
        $this->middleware('permission:view-dispatch')->only(['index', 'show', 'tripLines', 'rowDetail', 'export']);
        $this->middleware('permission:add-dispatch')->only(['create']);
        $this->middleware('permission:edit-dispatch')->only(['edit']);
    }

    /* ------------------------------------------------------------------ */
    /*  INDEX  — all dispatch records, with optional order filter         */
    /* ------------------------------------------------------------------ */
    public function index(Request $request)
    {
        $data['page_title'] = 'Dispatch Management';

        $scopedOrdersQuery = SalesScope::scopeOrders(
            OrderManagement::has('dispatches')->orderBy('unique_order_id')
        );

        $data['orders'] = (clone $scopedOrdersQuery)->get(['id', 'unique_order_id', 'dealer_id', 'order_type']);

        $productIds = SalesScope::scopeDispatches(DispatchManagement::query())
            ->distinct()
            ->pluck('product_id');

        $data['products'] = Product::query()
            ->whereIn('id', $productIds)
            ->orderBy('name')
            ->get(['id', 'name']);

        $tripIds = SalesScope::scopeDispatches(DispatchManagement::query())
            ->whereNotNull('dispatch_trip_id')
            ->whereHas('order', fn ($order) => $order->where('order_type', OrderManagement::TYPE_SODA))
            ->distinct()
            ->pluck('dispatch_trip_id');
        $data['trips'] = DispatchTrip::query()
            ->whereIn('id', $tripIds)
            ->orderByDesc('id')
            ->get(['id', 'reference']);

        if ($request->filled('trip_id') && $request->trip_id !== 'all' && ! $data['trips']->contains('id', (int) $request->trip_id)) {
            $requestedTrip = DispatchTrip::query()->find($request->trip_id, ['id', 'reference']);
            if ($requestedTrip) {
                $data['trips']->prepend($requestedTrip);
            }
        }

        $data['dealers'] = SalesScope::filterableDealers();
        $data['transporters'] = User::whereHas('roles', fn ($q) => $q->where('name', 'transporter'))
            ->where('status', 1)
            ->orderBy('name')
            ->get(['id', 'name', 'phone_no']);

        if ($request->ajax()) {
            $canViewDispatch = auth()->user()->can('view-dispatch');

            $query = SalesScope::scopeDispatches(
                DispatchManagement::with([
                    'order.items.dispatches',   /* needed for is_complete check */
                    'product:id,name,unit,price',
                    'orderItem.product',
                    'orderItem.order.dealer.user',
                    'transporter',
                    'trip.lateFeeDispatch.order:id,unique_order_id',
                    'trip.dispatches.order:id,unique_order_id',
                    'trip.dispatches.orderItem.product:id,name,unit',
                    'trip.dispatches.product:id,name,unit,price',
                    'lateFeeDispatch.order:id,unique_order_id',
                ])
            );

            $query = $this->applyDispatchIndexFilters($query, $request);
            $query = $this->groupDispatchIndexByTrip($query);

            $receivableService = app(PaymentReceivableService::class);
            $tripSummaries = [];
            $summaryFor = function ($row) use (&$tripSummaries, $receivableService) {
                if (! $row->dispatch_trip_id || ! $row->trip || $row->order?->isRetail()) {
                    return null;
                }
                $id = (int) $row->dispatch_trip_id;
                if (! array_key_exists($id, $tripSummaries)) {
                    $tripSummaries[$id] = $receivableService->summarizeTrip($row->trip);
                }

                return $tripSummaries[$id];
            };

            return DataTables::of($query)
                ->addIndexColumn()
                ->addColumn('expand_control', function ($row) {
                    if (! $row->dispatch_trip_id || $row->order?->isRetail()) {
                        return '';
                    }

                    return '<button type="button" class="btn btn-sm btn-light border-0 dispatch-expand-btn" '
                        . 'data-trip-id="' . (int) $row->dispatch_trip_id . '" '
                        . 'title="Show trip orders" aria-expanded="false">'
                        . '<i class="ti ti-chevron-down"></i></button>';
                })

                ->orderColumn('unique_order_id', function ($query, $order) {
                    $query->reorder()->orderByRaw($this->dispatchListingOrder('unique_order_id', $order));
                })
                ->orderColumn('order_type', function ($query, $order) {
                    $query->reorder()->orderByRaw($this->dispatchListingOrder('order_type', $order));
                })
                ->orderColumn('product_name', function ($query, $order) {
                    $query->reorder()->orderByRaw($this->dispatchListingOrder('product_name', $order));
                })
                ->orderColumn('no_of_bags', function ($query, $order) {
                    $query->reorder()->orderByRaw($this->dispatchListingOrder('no_of_bags', $order));
                })
                ->orderColumn('dispatch_amount', function ($query, $order) {
                    $query->reorder()->orderByRaw($this->dispatchListingOrder('dispatch_amount', $order));
                })
                ->orderColumn('final_amount', function ($query, $order) {
                    $query->reorder()->orderByRaw($this->dispatchListingOrder('final_amount', $order));
                })
                ->orderColumn('dealer_name', function ($query, $order) {
                    $query->reorder()->orderByRaw($this->dispatchListingOrder('dealer_name', $order));
                })
                ->orderColumn('bill_to', function ($query, $order) {
                    $query->reorder()->orderByRaw($this->dispatchListingOrder('bill_to', $order));
                })
                ->orderColumn('dispatch_date', function ($query, $order) {
                    $direction = strtolower((string) $order) === 'asc' ? 'asc' : 'desc';
                    $query->reorder()->orderBy('dispatch_management.dispatch_date', $direction);
                })
                ->orderColumn('transporter_name', function ($query, $order) {
                    $query->reorder()->orderByRaw($this->dispatchListingOrder('transporter_name', $order));
                })
                ->orderColumn('truck_number', function ($query, $order) {
                    $direction = strtolower((string) $order) === 'asc' ? 'asc' : 'desc';
                    $query->reorder()->orderBy('dispatch_management.truck_number', $direction);
                })
                ->orderColumn('driver_contact', function ($query, $order) {
                    $direction = strtolower((string) $order) === 'asc' ? 'asc' : 'desc';
                    $query->reorder()->orderBy('dispatch_management.driver_contact', $direction);
                })
                ->orderColumn('balance_due', function ($query, $order) {
                    $query->reorder()->orderByRaw($this->dispatchListingOrder('balance_due', $order));
                })
                ->orderColumn('status', function ($query, $order) {
                    $query->reorder()->orderByRaw($this->dispatchListingOrder('status', $order));
                })

                /* Order ID — clickable link to the history page */
                ->addColumn('unique_order_id', function ($row) use ($summaryFor) {
                    if ($summary = $summaryFor($row)) {
                        $count = $row->trip->dispatches->count();

                        return '<span class="fw-semibold">' . $row->trip->displayLabelHtml() . '</span>'
                            . '<div class="small text-muted">' . $count . ' order' . ($count === 1 ? '' : 's') . '</div>';
                    }
                    $url = route('dispatch.orderHistory', $row->order_id);
                    $id  = $row->order?->unique_order_id ?? '—';

                    /* Is every item in this order fully dispatched? */
                    $isComplete = $row->order
                        && $row->order->items->isNotEmpty()
                        && $row->order->items->every(fn($item) =>
                            $item->usesKgContract()
                                ? app(\App\Services\KgContract::class)->pendingKg($item) <= 0
                                : $item->dispatchedQty() >= (int) $item->qty
                        );

                    $chip = $isComplete
                        ? ' <span class="dispatch-complete-chip"><i class="ti ti-circle-check"></i> Complete</span>'
                        : '';

                    $trip = ($row->dispatch_trip_id && ! $row->order?->isRetail())
                        ? ' <span class="badge bg-light text-dark">'.($row->trip ? $row->trip->displayLabelHtml() : e('DD-'.$row->dispatch_trip_id)).'</span>'
                        : '';

                    return '<a href="' . $url . '" class="fw-semibold text-primary">' . e($id) . '</a>' . $chip . $trip;
                })

                ->addColumn('order_type', fn ($row) => $row->order?->orderTypeBadge()
                    ?? '<span class="order-type-badge order-type-badge--soda">Soda</span>')

                ->addColumn('product_name', function ($row) use ($summaryFor) {
                    if ($summaryFor($row)) {
                        return self::listingProductNames($row->trip->dispatches);
                    }

                    return self::listingProductNames(collect([$row]));
                })
                ->editColumn('no_of_bags', function ($row) use ($summaryFor) {
                    if ($summary = $summaryFor($row)) {
                        $unit = $row->trip->dispatches->first()?->orderItem?->product?->unit;

                        return ProductUnit::formatWithUnit((int) $summary['quantity'], $unit);
                    }
                    return app(\App\Services\KgContract::class)->qtyLabel(
                        (int) $row->no_of_bags,
                        $row->product?->unit ?? $row->orderItem?->product?->unit,
                        $row->bag_kg,
                        $row->dispatch_kg,
                        $row->line_role
                    );
                })
                ->addColumn('dispatch_amount', function ($row) use ($receivableService, $summaryFor) {
                    if ($summary = $summaryFor($row)) {
                        return PaymentReceivableService::formatMoney($summary['gross_amount']);
                    }

                    return PaymentReceivableService::formatMoney($receivableService->grossAmount($row));
                })
                ->addColumn('less_freight', function ($row) use ($receivableService) {
                    if ($row->dispatch_trip_id && ! $row->order?->isRetail()) {
                        return '—';
                    }
                    $less = $receivableService->lessFreightTotal($row);

                    return $less > 0 ? PaymentReceivableService::formatMoney($less) : '—';
                })
                ->addColumn('final_amount', function ($row) use ($receivableService, $summaryFor) {
                    if ($summary = $summaryFor($row)) {
                        $html = PaymentReceivableService::formatMoney($summary['total_receivable']);
                        if ((float) ($summary['credit_off'] ?? 0) > 0) {
                            $html .= '<div class="small text-muted">after credit/return '.e(PaymentReceivableService::formatMoney($summary['credit_off'])).'</div>';
                        }

                        return $html;
                    }

                    $cut = app(\App\Services\DealerCreditService::class)->dispatchCut($row);
                    $amount = max(0, round($receivableService->baseAmount($row) - $cut, 2));
                    $html = PaymentReceivableService::formatMoney($amount);
                    if ($cut > 0) {
                        $html .= '<div class="small text-muted">after return '.e(PaymentReceivableService::formatMoney($cut)).'</div>';
                    }

                    return $html;
                })
                ->addColumn('transporter_name',fn($row) => $row->transporter?->name ?? '—')
                ->editColumn('dispatch_date',  fn($row) => $row->dispatch_date?->format('d M Y') ?? '—')
                ->addColumn('dealer_name', function ($row) {
                    return e($row->order?->partyLabel() ?? $row->orderItem?->order?->partyLabel() ?? '—');
                })
                ->addColumn('bill_to', function ($row) {
                    $billTo = ($row->dispatch_trip_id && ! $row->order?->isRetail()) ? $row->trip?->billToText() : '';
                    if ($billTo === '') {
                        return '—';
                    }

                    return '<div class="bill-to-mark">'.e($billTo).'</div>';
                })
                ->addColumn('late_fee', function ($row) use ($receivableService) {
                    if ($row->dispatch_trip_id && ! $row->order?->isRetail()) {
                        return '—';
                    }
                    $summary = $receivableService->summarizeDispatch($row);

                    return PaymentReceivableService::formatLateFeeHtml(
                        $summary['accrued_late_fee'],
                        $row->late_fee_source,
                        PaymentReceivableService::lateFeeBehalfLabel($row->lateFeeDispatch)
                    );
                })
                ->addColumn('balance_due', function ($row) use ($receivableService, $summaryFor) {
                    if ($summary = $summaryFor($row)) {
                        if ((int) $row->trip->status === DispatchManagement::STATUS_PAID || $summary['balance_due'] <= 0) {
                            return '—';
                        }

                        return PaymentReceivableService::formatMoney($summary['balance_due']);
                    }

                    return $receivableService->formatBalanceDueDisplay($row);
                })
                ->addColumn('status', function ($row) {
                    $returns = app(\App\Services\DispatchReturn::class);
                    $payment = ($row->trip && ! $row->order?->isRetail()) ? $row->trip->statusBadge(true) : $row->statusBadge();
                    $returned = ($row->trip && ! $row->order?->isRetail())
                        ? $returns->badgeForTrip((int) $row->trip->id)
                        : $returns->badgeForDispatch($row);

                    return $payment.($returned !== '' ? '<div class="mt-1">'.$returned.'</div>' : '');
                })
                ->addColumn('soda_trip', fn ($row) => ($row->dispatch_trip_id && ! $row->order?->isRetail()) ? 1 : 0)
                ->addColumn('has_return', function ($row) {
                    $returns = app(\App\Services\DispatchReturn::class);
                    if ($row->trip && ! $row->order?->isRetail()) {
                        return $returns->badgeForTrip((int) $row->trip->id) !== '' ? 1 : 0;
                    }

                    return $returns->bagsForDispatch((int) $row->id) > 0 ? 1 : 0;
                })

                /* 1/0 flag — used by DataTables createdRow to highlight complete rows */
                ->addColumn('is_complete', function ($row) {
                    if (!$row->order || $row->order->items->isEmpty()) return 0;
                    return $row->order->items->every(fn($item) =>
                        $item->usesKgContract()
                            ? app(\App\Services\KgContract::class)->pendingKg($item) <= 0
                            : $item->dispatchedQty() >= (int) $item->qty
                    ) ? 1 : 0;
                })

                /* Action dropdown */
                ->addColumn('action', function ($row) use ($canViewDispatch) {
                    $canDelete = auth()->user()->can('delete-dispatch');
                    $canEdit = auth()->user()->can('edit-dispatch');
                    $tripLead = true;

                    if (! $canViewDispatch && ! $canDelete && ! $canEdit) {
                        return '—';
                    }

                    $productName   = $row->orderItem?->product?->name ?? '—';
                    $unit          = $row->orderItem?->product?->unit;
                    $qtyLabel      = ProductUnit::formatWithUnit((int) $row->no_of_bags, $unit);
                    $dispatchDate  = $row->dispatch_date?->format('d M Y') ?? '—';

                    $btn  = '<div class="dropdown table-action">
                                 <a href="#" class="action-icon" data-bs-toggle="dropdown" aria-expanded="false">
                                     <i class="fa fa-ellipsis-v"></i>
                                 </a>
                                 <div class="dropdown-menu dropdown-menu-right">';

                    if ($canViewDispatch) {
                        $btn .= '<a href="javascript:void(0)" class="dropdown-item dispatch-row-detail-btn"
                                     data-detail-url="' . e(route('dispatch.rowDetail', $row->id)) . '">
                                     <i class="ti ti-history text-info me-1"></i> View History
                                 </a>';
                    }

                    if ($canEdit && $row->dispatch_trip_id && $row->trip && ! $row->order?->isRetail()) {
                        $btn .= '<a href="javascript:void(0)" class="dropdown-item dispatch-trip-payment-btn"
                                     data-trip-id="' . (int) $row->dispatch_trip_id . '"
                                     data-trip-label="' . e($row->trip->displayLabel()) . '">
                                     <i class="ti ti-cash text-success me-1"></i> Payment status
                                 </a>';
                    }

                    if ($canDelete && $tripLead) {
                        $deleteLabel = ($row->dispatch_trip_id && ! $row->order?->isRetail()) ? 'Delete trip' : 'Delete';
                        $btn .= '<a href="javascript:void(0)" class="dropdown-item delete-dispatch-index-btn"
                                     data-id="' . $row->id . '"
                                     data-product-name="' . e($productName) . '"
                                     data-qty-label="' . e($qtyLabel) . '"
                                     data-dispatch-date="' . e($dispatchDate) . '"
                                     data-trip-label="' . e($row->trip?->displayLabel() ?? '') . '">
                                     <i class="ti ti-trash text-danger me-1"></i> ' . $deleteLabel . '
                                 </a>';
                        $btn .= '<form action="' . route('dispatch.destroy', $row->id) . '" method="POST"
                                      id="delete-dispatch-form-' . $row->id . '" class="d-none">'
                              . csrf_field() . method_field('DELETE') .
                              '</form>';
                    }

                    $btn .= '</div></div>';

                    return $btn;
                })

                ->rawColumns(['expand_control', 'unique_order_id', 'order_type', 'dealer_name', 'bill_to', 'action', 'is_complete', 'status', 'late_fee', 'final_amount'])
                ->make(true);
        }

        return view('dispatch_management.index', $data);
    }

    public function storeReturn(Request $request, DispatchManagement $dispatch, \App\Services\DealerCreditService $credits)
    {
        SalesScope::authorizeDispatchAccess($dispatch);
        $validated = $request->validate([
            'bags' => 'required|integer|min:1',
            'note' => 'nullable|string|max:500',
        ]);
        $credits->recordReturn($dispatch, (int) $validated['bags'], $validated['note'] ?? null);

        return back()->with('success', 'Bag return recorded on the dealer ledger.');
    }

    public function tripCreditPreview(Request $request, \App\Services\DealerCreditService $credits)
    {
        $lines = $request->validate([
            'lines' => 'required|array|min:1',
            'lines.*.order_id' => 'required|integer',
            'lines.*.order_item_id' => 'required|integer',
            'lines.*.quantity' => 'required|integer|min:1',
            'lines.*.unit_price' => 'nullable|numeric|min:0',
            'lines.*.dispatch_kg' => 'nullable|numeric|min:0',
            'lines.*.unique_order_id' => 'nullable|string',
        ])['lines'];

        return response()->json(['rows' => $credits->previewTripCredits($lines)]);
    }

    public function export(Request $request)
    {
        $query = SalesScope::scopeDispatches(DispatchManagement::query());
        $query = $this->applyDispatchIndexFilters($query, $request);
        $query = $this->groupDispatchIndexByTrip($query);

        $records = $query->with([
            'order.dealer.user',
            'order.dealer.city',
            'orderItem.product',
            'transporter',
            'lateFeeDispatch.order:id,unique_order_id',
            'trip.transporter',
            'trip.lateFeeDispatch.order:id,unique_order_id',
            'trip.dispatches.order',
            'trip.dispatches.orderItem.product',
            'trip.dispatches.product:id,name,unit,price',
        ])->reorder()->orderByDesc('dispatch_management.id')->get();

        if ($records->isEmpty()) {
            return redirect()
                ->route('dispatch.index', $request->only(['date_from', 'date_to', 'dealer_id', 'bill_to_dealer_id', 'order_type', 'order_id', 'product_id', 'trip_id']))
                ->with('error', 'No records found to export for the current filters.');
        }

        return Excel::download(
            new DispatchManagementExport($records, $this->dispatchExportFilterLabel($request), app(PaymentReceivableService::class)),
            'dispatch-management-'.now()->format('Y-m-d').'.xlsx'
        );
    }

    private function dispatchExportFilterLabel(Request $request): string
    {
        $parts = [];
        if ($request->filled('date_from') || $request->filled('date_to')) {
            $from = $request->filled('date_from') ? \Carbon\Carbon::parse($request->date_from)->format('d M Y') : '…';
            $to = $request->filled('date_to') ? \Carbon\Carbon::parse($request->date_to)->format('d M Y') : '…';
            $parts[] = 'Date '.$from.' to '.$to;
        } else {
            $parts[] = 'Current financial year, unpaid and partial';
        }
        if ($request->filled('order_type') && $request->order_type !== 'all') {
            $parts[] = ucfirst($request->order_type);
        }
        if ($request->filled('dealer_id') && $request->dealer_id !== 'all') {
            $dealer = DealerManagement::query()->with('user:id,name')->find($request->dealer_id);
            $parts[] = 'Dealer '.($dealer?->user?->name ?? $dealer?->firm_shop_name ?? $request->dealer_id);
        }
        if ($request->filled('bill_to_dealer_id') && $request->bill_to_dealer_id !== 'all') {
            $dealer = DealerManagement::query()->with('user:id,name')->find($request->bill_to_dealer_id);
            $parts[] = 'Bill To '.($dealer?->user?->name ?? $dealer?->firm_shop_name ?? $request->bill_to_dealer_id);
        }
        if ($request->filled('order_id') && $request->order_id !== 'all') {
            $parts[] = 'Order '.(OrderManagement::query()->whereKey($request->order_id)->value('unique_order_id') ?? $request->order_id);
        }
        if ($request->filled('trip_id') && $request->trip_id !== 'all') {
            $filterTrip = \App\Models\DispatchTrip::query()->find($request->trip_id);
            $parts[] = 'Trip '.($filterTrip?->displayLabel() ?? ('DD-'.$request->trip_id));
        }
        if ($request->filled('product_id') && $request->product_id !== 'all') {
            $parts[] = 'Product '.(Product::query()->whereKey($request->product_id)->value('name') ?? $request->product_id);
        }

        return implode(' · ', $parts);
    }

    /* ------------------------------------------------------------------ */
    /*  ORDER HISTORY  — dispatch history for one specific order          */
    /* ------------------------------------------------------------------ */
    public function orderHistory(Request $request, OrderManagement $order)
    {
        SalesScope::authorizeOrderAccess($order);

        $data['page_title']   = 'Dispatch History';
        $data['subProducts']  = Product::query()
            ->where('status', 1)
            ->where('brand_id', $order->brand_id)
            ->orderBy('name')
            ->get(['id', 'name', 'unit', 'price']);
        $data['creditNotes'] = \App\Models\CreditNote::query()
            ->forDisplay()
            ->where('order_id', $order->id)
            ->get();
        $data['order']        = $order->load([
            'broker',
            'brand',
            'dealer.user',
            'items.product',
            'items.dispatches.orderItem',
            'items.dispatches.product',
            'items.dispatches.transporter',
            'items.dispatches.trip',
            'items.dispatches.lateFeeDispatch.order:id,unique_order_id',
            'creditAllocation',
        ]);
        $tripIds = $data['order']->items
            ->flatMap(fn ($item) => $item->dispatches->pluck('dispatch_trip_id'))
            ->filter()
            ->unique()
            ->values();
        $data['tripDispatchCounts'] = $tripIds->isEmpty()
            ? collect()
            : DispatchManagement::query()
                ->whereIn('dispatch_trip_id', $tripIds)
                ->selectRaw('dispatch_trip_id, COUNT(*) as aggregate')
                ->groupBy('dispatch_trip_id')
                ->pluck('aggregate', 'dispatch_trip_id');
        $data['tripWeeklyCounts'] = $tripIds->isEmpty()
            ? collect()
            : WeeklyReportItem::query()
                ->whereIn('dispatch_trip_id', $tripIds)
                ->selectRaw('dispatch_trip_id, COUNT(*) as aggregate')
                ->groupBy('dispatch_trip_id')
                ->pluck('aggregate', 'dispatch_trip_id');
        $data['transporters'] = User::whereHas('roles', fn($q) => $q->where('name', 'transporter'))
                                    ->orderBy('name')
                                    ->get();

        /* ── Sequential dispatch eligibility ──────────────────────────
           Disabled. Uncomment the lookup to block the Add form while an
           older order for the same dealer is not fully dispatched.
        ──────────────────────────────────────────────────────────────── */
        // $blockingOrder = $this->sequentialDispatch->findBlockingOrderFor($order);
        $blockingOrder = null;

        $data['dispatchBlocked'] = $blockingOrder !== null;
        $data['blockingOrder']   = $blockingOrder;

        $reopenDispatchId = session('edit_dispatch_id');
        if ($reopenDispatchId) {
            $data['editModalReopenPayload'] = $this->buildEditModalPayload($order, (int) $reopenDispatchId, true);
            if ($data['editModalReopenPayload'] && $request->session()->has('errors')) {
                $data['editModalReopenPayload']['validationErrors'] = $request->session()
                    ->get('errors')
                    ->getBag('default')
                    ->toArray();
            }
        } elseif (request()->filled('edit')) {
            $data['editModalReopenPayload'] = $this->buildEditModalPayload($order, (int) request()->query('edit'), false);
        } else {
            $data['editModalReopenPayload'] = null;
        }

        $data['addDispatchOldInput'] = (! $reopenDispatchId && $request->session()->has('errors'))
            ? [
                'transport_id'   => old('transport_id'),
                'truck_number'   => old('truck_number'),
                'driver_contact' => old('driver_contact'),
            ]
            : null;

        return view('dispatch_management.history', $data);
    }

    /* ------------------------------------------------------------------ */
    /*  STORE                                                             */
    /* ------------------------------------------------------------------ */
    public function store(Request $request)
    {
        $receivableService = app(PaymentReceivableService::class);
        $parentOrder = OrderManagement::find($request->input('order_id'));
        $isRetail = (bool) $parentOrder?->isRetail();
        $rules = [
            'order_id'       => 'required|exists:order_management,id',
            'order_item_id'  => ['required', Rule::exists('order_items', 'id')->whereNull('deleted_at')],
            'product_id'     => 'required|exists:products,id',
            'no_of_bags'     => 'required|integer|min:1',
            'line_role'      => 'nullable|in:main,sub',
            'bag_kg'         => 'nullable|numeric|min:0.01',
            'dispatch_kg'    => 'nullable|numeric|min:0.01',
            'unit_price'     => 'nullable|numeric|min:0',
            'less_freight_per_qty' => 'nullable|numeric|min:0',
            'dispatch_date'  => 'required|date',
            'transport_id'   => ($isRetail ? 'nullable' : 'required').'|exists:users,id',
            'truck_number'   => ($isRetail ? 'nullable' : 'required').'|string|max:100',
            'driver_contact' => 'required|string|max:20',
            'status'              => $isRetail ? 'required|in:0,1' : 'required|in:0,1,2',
            'partial_paid_amount' => 'nullable|numeric|min:0|required_if:status,2',
            'extra_lines'               => 'nullable|array',
            'extra_lines.*.product_id'  => 'required|integer|exists:products,id',
            'extra_lines.*.unit_price'  => 'nullable|numeric|min:0',
            'extra_lines.*.bag_kg'      => 'required|numeric|min:0.01',
            'extra_lines.*.dispatch_kg' => 'required|numeric|min:0.01',
        ];
        $messages = [
            'extra_lines.*.product_id.required'  => 'Select a product for every added sub product.',
            'extra_lines.*.bag_kg.required'      => 'Enter kg per bag for every added sub product.',
            'extra_lines.*.dispatch_kg.required' => 'Enter qty in KG for every added sub product.',
            'order_item_id.required'  => 'Please select a product.',
            'less_freight_per_qty.numeric' => 'Please enter a valid less freight amount.',
            'less_freight_per_qty.min'     => 'Less freight cannot be negative.',
            'no_of_bags.required'     => ProductUnit::requiredMessage(),
            'no_of_bags.min'          => ProductUnit::minMessage(),
            // 'no_of_bags.max'          => 'The entered quantity cannot exceed the pending quantity.',
            'dispatch_date.required'   => 'Dispatch date is required.',
            'transport_id.required'   => 'Please select a transporter.',
            'transport_id.exists'     => 'Selected transporter is invalid.',
            'truck_number.required'   => 'Truck number is required.',
            'driver_contact.required' => 'Driver contact is required.',
            'status.required'                 => 'Please select a payment status.',
            'status.in'                       => 'Invalid payment status selected.',
            'partial_paid_amount.required_if' => 'Please enter the paid amount.',
            'partial_paid_amount.numeric'     => 'Please enter a valid paid amount.',
            'partial_paid_amount.min'         => 'Paid amount cannot be negative.',
            'accrued_late_fee.numeric'        => 'Please enter a valid late fee.',
            'accrued_late_fee.min'            => 'Late fee cannot be negative.',
            'late_fee_dispatch_id.exists'     => 'Select a dispatch for this dealer.',
        ];
        $rules['accrued_late_fee'] = 'nullable|numeric|min:0';
        $rules['late_fee_dispatch_id'] = $receivableService->lateFeeDispatchIdRules();

        $validated = $request->validate($rules, $messages);
        $validated = $this->normalizeDispatchPayment($validated);
        $validated['accrued_late_fee'] = $receivableService->resolveManualLateFee(
            $request->exists('accrued_late_fee') ? ($request->input('accrued_late_fee') ?? '') : null,
            0
        );
        $validated['late_fee_source'] = $receivableService->nextLateFeeSource(
            null,
            PaymentReceivableService::LATE_FEE_SOURCE_MANUAL,
            0,
            (float) $validated['accrued_late_fee']
        );
        $validated['late_fee_dispatch_id'] = null;

        /* Guard against over-dispatch */
        $orderItem  = OrderItem::findOrFail($validated['order_item_id']);
        if ($isRetail) {
            $validated['less_freight_per_qty'] = null;
            $validated['transport_id'] = null;
            $validated['truck_number'] = null;
        }
        $validated['less_freight_per_qty'] = LessFreight::normalize($validated['less_freight_per_qty'] ?? null);
        $kgContract = app(\App\Services\KgContract::class);
        $extraLines = $validated['extra_lines'] ?? [];
        unset($validated['extra_lines']);
        if ($extraLines !== [] && ! $isRetail && $kgContract->usesKg($orderItem) && ($validated['line_role'] ?? null) === 'sub') {
            return $this->storeSubProducts($request, $parentOrder, $validated, array_values($extraLines));
        }
        $validated['unit_price'] = null;
        if ($kgContract->usesKg($orderItem)) {
            try {
                $kgLine = $kgContract->normalizeDispatchLine($orderItem, array_merge($validated, $request->all()));
                $kgContract->assertFits($orderItem, $kgLine['dispatch_kg'], null, null, 'dispatch_kg');
            } catch (\Illuminate\Validation\ValidationException $e) {
                return $this->dispatchStoreErrorResponse($request, $e->errors());
            }
            $validated['no_of_bags'] = $kgLine['quantity'];
            $validated['product_id'] = $kgLine['product_id'];
            $validated['line_role'] = $kgLine['line_role'];
            $validated['bag_kg'] = $kgLine['bag_kg'];
            $validated['dispatch_kg'] = $kgLine['dispatch_kg'];
            $validated['unit_price'] = $kgContract->storedSubPrice($kgLine['line_role'], $kgLine['unit_price']);
        } else {
            $dispatched = (int) $orderItem->dispatches()->sum('no_of_bags');
            $pending    = max(0, (int) $orderItem->qty - $dispatched);

            if ((int) $validated['no_of_bags'] > $pending) {
                return $this->dispatchStoreErrorResponse($request, [
                    'no_of_bags' => 'The entered quantity cannot exceed the pending quantity.',
                ]);
            }
        }

        $storeGoods = $kgContract->usesKg($orderItem)
            ? round((float) $validated['dispatch_kg'] * (float) ($validated['unit_price'] ?: $orderItem->unit_price), 2)
            : LessFreight::gross((int) $validated['no_of_bags'], (float) $orderItem->unit_price);
        $freightError = LessFreight::goodsMessage(
            $validated['less_freight_per_qty'] ?? null,
            $storeGoods,
            (int) $validated['no_of_bags']
        );
        if ($freightError) {
            return $this->dispatchStoreErrorResponse($request, [
                'less_freight_per_qty' => $freightError,
            ]);
        }

        /* ── Sequential dispatch guard ────────────────────────────────
           Prevent saving a dispatch entry if any earlier order for the
           same dealer has not yet been fully dispatched.
           This catches direct-URL / API attempts that bypass the JS popup.
        ──────────────────────────────────────────────────────────────── */
        $parentOrder   = $parentOrder ?? OrderManagement::findOrFail($validated['order_id']);
        SalesScope::authorizeOrderAccess($parentOrder);

        // Sequential dispatch is disabled. Uncomment to block this save while an
        // older order for the same dealer is not fully dispatched.
        // $blockingPrior = $this->sequentialDispatch->findBlockingOrderFor($parentOrder, ['items.dispatches']);
        //
        // if ($blockingPrior) {
        //     return $this->dispatchStoreErrorResponse($request, [
        //         'order_item_id' => 'Order ' . $blockingPrior->unique_order_id
        //             . ' must be fully dispatched before dispatching this order.',
        //     ]);
        // }

        if ($parentOrder->isRetail() && ($parentOrder->payment_type ?? 'cash') !== PaymentReceivableService::PAYMENT_TYPE_CREDIT) {
            $validated['accrued_late_fee'] = 0;
            $validated['late_fee_dispatch_id'] = null;
            $lateFeeError = null;
        } elseif ($parentOrder->isRetail()) {
            $lateFeeError = $receivableService->lateFeeDispatchErrorForOrder(
                $request->input('late_fee_dispatch_id'),
                (int) $parentOrder->id,
                (float) $validated['accrued_late_fee']
            );
        } else {
            $lateFeeError = $receivableService->lateFeeDispatchError(
                $request->input('late_fee_dispatch_id'),
                (int) $parentOrder->dealer_id,
                (float) $validated['accrued_late_fee'],
                null,
                null,
                null,
                true
            );
        }
        if ($lateFeeError) {
            return $this->dispatchStoreErrorResponse($request, [
                'late_fee_dispatch_id' => $lateFeeError,
            ]);
        }
        $validated['late_fee_dispatch_id'] = $receivableService->storedLateFeeDispatchId(
            $request->input('late_fee_dispatch_id'),
            (float) $validated['accrued_late_fee']
        );
        $lateFeeForSelf = (float) $validated['accrued_late_fee'] > 0
            && $receivableService->isSelfLateFeeDispatch($request->input('late_fee_dispatch_id'));

        if ((int) $validated['status'] === DispatchManagement::STATUS_PARTIAL) {
            $preview = new DispatchManagement([
                'no_of_bags'           => (int) $validated['no_of_bags'],
                'product_id'           => $validated['product_id'] ?? $orderItem->product_id,
                'line_role'            => $validated['line_role'] ?? null,
                'dispatch_kg'          => $validated['dispatch_kg'] ?? null,
                'unit_price'           => $validated['unit_price'] ?? null,
                'less_freight_per_qty' => $validated['less_freight_per_qty'],
                'accrued_late_fee'     => $validated['accrued_late_fee'],
            ]);
            $preview->setRelation('orderItem', $orderItem);
            $preview->setRelation('product', $orderItem->product);
            $totalReceivable = $receivableService->totalReceivable($preview);
            if ((float) $validated['partial_paid_amount'] > $totalReceivable) {
                return $this->dispatchStoreErrorResponse($request, [
                    'partial_paid_amount' => 'Paid amount cannot exceed total receivable of '
                        . PaymentReceivableService::formatMoney($totalReceivable) . '.',
                ]);
            }
        }

        $trip = DispatchTrip::create([
            'dealer_id' => $parentOrder->dealer_id,
            'dispatch_date' => $validated['dispatch_date'],
            'transport_id' => $validated['transport_id'] ?? null,
            'truck_number' => $validated['truck_number'] ?? null,
            'driver_contact' => $validated['driver_contact'] ?? null,
            'less_freight_per_qty' => $validated['less_freight_per_qty'] ?? null,
            'accrued_late_fee' => $validated['accrued_late_fee'] ?? 0,
            'late_fee_dispatch_id' => $validated['late_fee_dispatch_id'] ?? null,
            'late_fee_source' => $validated['late_fee_source'] ?? null,
            'status' => (int) $validated['status'],
            'partial_paid_amount' => $validated['partial_paid_amount'] ?? null,
        ]);
        $validated['dispatch_trip_id'] = $trip->id;

        $dispatch = DispatchManagement::create($validated);

        if (! empty($lateFeeForSelf)) {
            $dispatch->update(['late_fee_dispatch_id' => $dispatch->id]);
            $trip->update(['late_fee_dispatch_id' => $dispatch->id]);
        }

        $dispatch->refresh();
        $this->syncOrderPaymentFromDispatches($dispatch);

        $message = 'Dispatch entry added successfully.';
        if ($request->expectsJson()) {
            session()->flash('success', $message);

            return response()->json([
                'success'  => true,
                'message'  => $message,
                'redirect' => route('dispatch.orderHistory', $validated['order_id']),
            ]);
        }

        return redirect()
            ->route('dispatch.orderHistory', $validated['order_id'])
            ->with('success', $message);
    }

    /**
     * Add Dispatch with more than one sub product. They are saved together as one trip.
     *
     * @param  array<string, mixed>  $validated
     * @param  list<array<string, mixed>>  $extraLines
     */
    private function storeSubProducts(Request $request, OrderManagement $order, array $validated, array $extraLines)
    {
        $lines = collect([$validated, ...$extraLines])->map(fn (array $line) => [
            'order_item_id' => $validated['order_item_id'],
            'line_role' => 'sub',
            'product_id' => $line['product_id'],
            'unit_price' => $line['unit_price'] ?? null,
            'bag_kg' => $line['bag_kg'] ?? null,
            'dispatch_kg' => $line['dispatch_kg'] ?? null,
        ])->all();

        try {
            $trip = $this->weeklyReports->dispatchSodaTrip([
                'dealer_id' => $order->dealer_id,
                'lines' => $lines,
                'late_fee_dispatch_id' => $request->input('late_fee_dispatch_id'),
            ] + $validated);
        } catch (\Illuminate\Validation\ValidationException $e) {
            // The first sub product uses the main form fields, the others share one message.
            $errors = [];
            foreach ($e->errors() as $key => $messages) {
                $key = preg_replace('/^lines\.0\./', '', $key);
                $errors[str_starts_with($key, 'lines') ? 'extra_lines' : $key] ??= $messages;
            }

            return $this->dispatchStoreErrorResponse($request, $errors);
        }

        $message = 'Trip '.$trip->displayLabel().' dispatched with '.count($lines).' sub products.';
        $redirect = route('dispatch.orderHistory', $order->id);
        if ($request->expectsJson()) {
            session()->flash('success', $message);

            return response()->json(['success' => true, 'message' => $message, 'redirect' => $redirect]);
        }

        return redirect($redirect)->with('success', $message);
    }

    public function storeTrip(Request $request)
    {
        $dealerRule = SalesScope::showDealerFilter()
            ? ['required', 'integer', 'exists:dealer_management,id']
            : ['nullable', 'integer', 'exists:dealer_management,id'];

        $validated = $request->validate([
            'dealer_id' => $dealerRule,
            'dispatch_date' => 'required|date',
            'less_freight_per_qty' => 'nullable|numeric|min:0',
            'accrued_late_fee' => 'nullable|numeric|min:0',
            'late_fee_dispatch_id' => app(PaymentReceivableService::class)->lateFeeDispatchIdRules(),
            'transport_id' => 'required|exists:users,id',
            'truck_number' => 'required|string|max:100',
            'driver_contact' => 'required|string|max:20',
            'reference' => 'nullable|string|max:100',
            'note' => 'nullable|string|max:2000',
            'bill_to_dealer_id' => 'nullable|integer|exists:dealer_management,id',
            'credit_uses' => 'nullable|array',
            'credit_uses.*' => 'nullable|numeric|min:0',
            'mark_paid' => 'nullable|boolean',
            'status' => 'nullable|in:0,1,2',
            'partial_paid_amount' => 'nullable|numeric|min:0|required_if:status,2',
            'lines' => 'required|array|min:1',
            'lines.*.order_item_id' => ['required', Rule::exists('order_items', 'id')->whereNull('deleted_at')],
            'lines.*.quantity' => 'required|integer|min:1',
            'lines.*.line_role' => 'nullable|in:main,sub',
            'lines.*.product_id' => 'nullable|integer|exists:products,id',
            'lines.*.bag_kg' => 'nullable|numeric|min:0.01',
            'lines.*.dispatch_kg' => 'nullable|numeric|min:0.01',
            'lines.*.unit_price' => 'nullable|numeric|min:0',
        ], [
            'dealer_id.required' => 'Please select a dealer.',
            'lines.required' => 'Select at least one order and enter a quantity.',
            'transport_id.required' => 'Please select a transporter.',
            'truck_number.required' => 'Truck number is required.',
            'driver_contact.required' => 'Driver contact is required.',
            'bill_to_dealer_id.exists' => 'Choose an active dealer for Bill To.',
            'status.required' => 'Choose a payment status for this trip.',
            'partial_paid_amount.required_if' => 'Please enter the paid amount.',
        ]);

        if (! empty($validated['dealer_id']) && ! SalesScope::userCanFilterByDealer((int) $validated['dealer_id'])) {
            abort(403);
        }

        $validated['mark_paid'] = $request->boolean('mark_paid');

        try {
            $trip = $this->weeklyReports->dispatchSodaTrip($validated);
        } catch (\Illuminate\Validation\ValidationException $e) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'The given data was invalid.',
                    'errors' => $e->errors(),
                ], 422);
            }
            throw $e;
        }

        $message = 'Trip '.$trip->displayLabel().' dispatched.';

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'trip_id' => $trip->id,
            ]);
        }

        return redirect()->route('dispatch.index')->with('success', $message);
    }

    public function markTripPaid(DispatchTrip $dispatchTrip)
    {
        try {
            $this->weeklyReports->markTripPaid($dispatchTrip);
        } catch (\Illuminate\Validation\ValidationException $e) {
            if (request()->expectsJson()) {
                return response()->json([
                    'message' => collect($e->errors())->flatten()->first(),
                    'errors' => $e->errors(),
                ], 422);
            }

            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        $message = 'Every order on trip '.$dispatchTrip->displayLabel().' is marked paid.';

        if (request()->expectsJson()) {
            return response()->json(['success' => true, 'message' => $message]);
        }

        return back()->with('success', $message);
    }

    public function tripPaymentPopupData(DispatchTrip $dispatchTrip, PaymentReceivableService $receivableService)
    {
        $dispatchTrip->loadMissing([
            'dealer.user:id,name',
            'dispatches.order:id,unique_order_id,brand_id,dealer_id,payment_type',
            'dispatches.order.brand:id,name',
            'dispatches.order.dealer.user:id,name',
            'lateFeeDispatch.order:id,unique_order_id',
        ]);

        $dispatch = $dispatchTrip->dispatches->first();
        if (! $dispatch) {
            abort(404);
        }
        SalesScope::authorizeDispatchAccess($dispatch);

        $summary = $receivableService->summarizeTrip($dispatchTrip);
        $order = $dispatch->order;

        return response()->json([
            'success' => true,
            'dispatch' => [
                'id' => (int) $dispatchTrip->id,
                'no_of_bags' => $summary['quantity'],
                'dispatch_date' => $dispatchTrip->dispatch_date?->format('d M Y') ?? '—',
                'truck_number' => $dispatchTrip->truck_number ?? '—',
                'status' => (int) $dispatchTrip->status,
                'partial_paid_amount' => (string) ($dispatchTrip->partial_paid_amount ?? ''),
            ],
            'receivable' => [
                'gross_amount' => $summary['gross_amount'],
                'less_freight' => $summary['less_freight'],
                'base_amount' => $summary['base_amount'],
                'accrued_late_fee' => $summary['accrued_late_fee'],
                'late_fee_source_label' => trim(implode(' · ', array_filter([
                    PaymentReceivableService::lateFeeSourceLabel($dispatchTrip->late_fee_source),
                    ($behalf = PaymentReceivableService::lateFeeBehalfLabel($dispatchTrip->lateFeeDispatch)) !== ''
                        ? 'for '.$behalf
                        : '',
                ]))),
                'credit_off' => $summary['credit_off'] ?? 0,
                'total_receivable' => $summary['total_receivable'],
                'amount_paid' => $summary['amount_paid'],
                'balance_due' => $summary['balance_due'],
                'overdue_days' => $summary['overdue_days'],
                'payment_due_days' => $receivableService->paymentDueDays($order),
                'payment_type' => $summary['payment_type'] ?? $receivableService->paymentTypeFor($order),
                'own_late_fee' => $this->weeklyReports->ownTripLateFeeState($dispatchTrip),
            ],
            'order' => [
                'id' => (int) ($order?->id ?? 0),
                'unique_order_id' => $dispatchTrip->displayLabel(),
                'brand_name' => $order?->brand?->name ?? '—',
                'dealer_name' => $order?->dealer?->user?->name ?? $dispatchTrip->dealer?->user?->name ?? $dispatchTrip->dealer?->firm_shop_name ?? '—',
                'bill_to' => $dispatchTrip->billToText() !== '' ? $dispatchTrip->billToText() : null,
                'payment_type' => $receivableService->paymentTypeFor($order),
            ],
            'product' => [
                'name' => 'Trip '.$dispatchTrip->displayLabel(),
                'unit' => '',
            ],
        ]);
    }

    public function updateTripPayment(Request $request, DispatchTrip $dispatchTrip, PaymentReceivableService $receivableService)
    {
        $validated = $request->validate([
            'status' => 'required|in:0,1,2',
            'partial_paid_amount' => 'nullable|numeric|min:0|required_if:status,2',
            'accrued_late_fee' => 'nullable|numeric|min:0',
        ], [
            'status.required' => 'Please select a payment status.',
            'partial_paid_amount.required_if' => 'Please enter the paid amount.',
            'partial_paid_amount.numeric' => 'Please enter a valid paid amount.',
            'partial_paid_amount.min' => 'Paid amount cannot be negative.',
            'accrued_late_fee.numeric' => 'Please enter a valid late fee.',
            'accrued_late_fee.min' => 'Late fee cannot be negative.',
        ]);

        try {
            if ($request->exists('accrued_late_fee')) {
                $this->weeklyReports->saveOwnTripLateFee($dispatchTrip, $request->input('accrued_late_fee'));
                $dispatchTrip->refresh();
            }
            $this->weeklyReports->updateTripPayment($dispatchTrip, $validated);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'message' => 'The given data was invalid.',
                'errors' => $e->errors(),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Trip payment updated.',
        ]);
    }

    public function updateTripOwnLateFee(Request $request, DispatchTrip $dispatchTrip)
    {
        $dispatch = $dispatchTrip->dispatches()->first();
        if (! $dispatch) {
            abort(404);
        }
        SalesScope::authorizeDispatchAccess($dispatch);

        $validated = $request->validate([
            'accrued_late_fee' => 'nullable|numeric|min:0',
        ], [
            'accrued_late_fee.numeric' => 'Please enter a valid late fee.',
            'accrued_late_fee.min' => 'Late fee cannot be negative.',
        ]);

        try {
            $this->weeklyReports->saveOwnTripLateFee($dispatchTrip, $validated['accrued_late_fee'] ?? null);
        } catch (\Illuminate\Validation\ValidationException $e) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => collect($e->errors())->flatten()->first(),
                    'errors' => $e->errors(),
                ], 422);
            }

            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Late fee saved for this trip.',
            ]);
        }

        return back()->with('success', 'Late fee saved for this trip.');
    }

    /* ------------------------------------------------------------------ */
    /*  DESTROY                                                           */
    /* ------------------------------------------------------------------ */
    public function destroy(Request $request, DispatchManagement $dispatch)
    {
        SalesScope::authorizeDispatchAccess($dispatch);

        $orderId = $dispatch->order_id;
        $trip = $dispatch->dispatch_trip_id
            ? $dispatch->trip()->first()
            : null;
        $removeLineOnly = $request->input('delete_mode') === 'line';
        $reopenDailyTrip = $removeLineOnly && $trip && $this->weeklyReports->tripLinkedToDailyDispatch($trip);

        if ($reopenDailyTrip) {
            $trip->load('dispatches');
            foreach ($trip->dispatches as $row) {
                SalesScope::authorizeDispatchAccess($row);
            }
            $orderIds = $trip->dispatches->pluck('order_id')->unique();

            DB::transaction(function () use ($trip, $orderIds) {
                $this->weeklyReports->reopenConfirmedTrip($trip);
                foreach ($orderIds as $syncedOrderId) {
                    $this->syncOrderPaymentFromDispatches(new DispatchManagement([
                        'order_id' => $syncedOrderId,
                    ]));
                }
            });

            return redirect()
                ->route('dispatch.orderHistory', $orderId)
                ->with('success', 'Trip '.$trip->displayLabel().' was removed from Dispatch Management and opened again on Daily Dispatch.');
        }

        $targets = ($trip && ! $removeLineOnly)
            ? $trip->dispatches()->get()
            : collect([$dispatch]);
        $restoredDailyDispatch = $targets->contains(fn ($row) => (bool) $row->weekly_report_item_id);
        $tripDeleted = false;

        DB::transaction(function () use ($targets, $trip, &$tripDeleted) {
            $orderIds = [];
            foreach ($targets as $row) {
                SalesScope::authorizeDispatchAccess($row);
                $this->weeklyReports->recreatePendingFromDeletedDispatch($row, true);
                $orderIds[(int) $row->order_id] = $row;
                $row->delete();
            }
            foreach ($orderIds as $row) {
                $this->syncOrderPaymentFromDispatches($row);
            }
            if ($trip && ! $trip->dispatches()->exists() && ! $trip->weeklyItems()->exists()) {
                $trip->delete();
                $tripDeleted = true;
            }
        });

        $message = $removeLineOnly && $trip
            ? ($tripDeleted
                ? 'Dispatch removed. Trip '.$trip->displayLabel().' was deleted because it had no orders left.'
                : 'Dispatch removed from trip '.$trip->displayLabel().'. Daily Dispatch orders on this trip keep the same trip.')
            : ($trip
                ? ($restoredDailyDispatch
                    ? 'Trip '.$trip->displayLabel().' deleted. Its orders were added back to Daily Dispatch as pending.'
                    : 'Trip '.$trip->displayLabel().' deleted.')
                : ($restoredDailyDispatch
                    ? 'Dispatch entry deleted. The same row was added back to Daily Dispatch as pending.'
                    : 'Dispatch entry deleted successfully.'));

        return redirect()
            ->route('dispatch.orderHistory', $orderId)
            ->with('success', $message);
    }

    /* ------------------------------------------------------------------ */
    /*  AJAX — payment popup data (Dispatch Pending Payments report)      */
    /* ------------------------------------------------------------------ */
    public function paymentPopupData(DispatchManagement $dispatch, PaymentReceivableService $receivableService)
    {
        SalesScope::authorizeDispatchAccess($dispatch);

        $dispatch->loadMissing([
            'order:id,unique_order_id,brand_id,dealer_id,payment_type',
            'order.brand:id,name',
            'order.dealer:id,user_id,firm_shop_name',
            'order.dealer.user:id,name',
            'trip:id,bill_to_name,bill_to_city,bill_to_address',
            'product:id,name,unit',
            'orderItem:id,unit_price,product_id,contract_qty_kg,price_basis',
            'transporter:id,name,phone_no',
        ]);

        $summary = $receivableService->summarizeDispatch($dispatch);

        return response()->json([
            'success' => true,
            'dispatch' => [
                'id'                 => (int) $dispatch->id,
                'no_of_bags'          => (int) $dispatch->no_of_bags,
                'dispatch_date'       => $dispatch->dispatch_date?->format('d M Y') ?? '—',
                'transport_id'        => (int) $dispatch->transport_id,
                'transporter_name'    => $dispatch->transporter?->name ?? '—',
                'truck_number'        => $dispatch->truck_number ?? '—',
                'driver_contact'      => $dispatch->driver_contact ?? '—',
                'status'              => (int) $dispatch->status,
                'partial_paid_amount' => (string) ($dispatch->partial_paid_amount ?? ''),
            ],
            'receivable' => [
                'gross_amount'     => $summary['gross_amount'],
                'less_freight'     => $summary['less_freight'],
                'base_amount'      => $summary['base_amount'],
                'accrued_late_fee' => $summary['accrued_late_fee'],
                'late_fee_source_label' => trim(implode(' · ', array_filter([
                    PaymentReceivableService::lateFeeSourceLabel($dispatch->late_fee_source),
                    ($behalf = PaymentReceivableService::lateFeeBehalfLabel($dispatch->lateFeeDispatch)) !== ''
                        ? 'for ' . $behalf
                        : '',
                ]))),
                'credit_off' => app(\App\Services\DealerCreditService::class)->dispatchCut($dispatch),
                'total_receivable' => $summary['total_receivable'],
                'amount_paid'      => $summary['amount_paid'],
                'balance_due'      => $summary['balance_due'],
                'overdue_days'     => $summary['overdue_days'],
                'payment_due_days' => $receivableService->paymentDueDays($dispatch),
                'payment_type'     => $summary['payment_type'],
                'own_late_fee'     => $this->weeklyReports->ownDispatchLateFeeState($dispatch),
            ],
            'order' => [
                'id'            => (int) ($dispatch->order?->id ?? 0),
                'unique_order_id' => $dispatch->order?->unique_order_id ?? '—',
                'brand_name'    => $dispatch->order?->brand?->name ?? '—',
                'dealer_name'   => $dispatch->order?->dealer?->user?->name ?? $dispatch->order?->dealer?->firm_shop_name ?? '—',
                'bill_to'       => ($dispatch->trip && $dispatch->trip->billToText() !== '') ? $dispatch->trip->billToText() : '',
                'payment_type'  => $receivableService->paymentTypeFor($dispatch),
            ],
            'product' => [
                'name' => $dispatch->product?->name ?? '—',
                'unit' => $dispatch->product?->unit ?? '',
                'price_basis' => \App\Support\SodaOrderPriceBasis::display($dispatch->orderItem),
            ],
        ]);
    }

    /* ------------------------------------------------------------------ */
    /*  AJAX — update payment status only                                 */
    /* ------------------------------------------------------------------ */
    public function updatePaymentStatus(Request $request, DispatchManagement $dispatch, PaymentReceivableService $receivableService)
    {
        SalesScope::authorizeDispatchAccess($dispatch);

        $validated = $request->validate([
            'status'              => 'required|in:0,1,2',
            'partial_paid_amount' => 'nullable|numeric|min:0|required_if:status,2',
            'accrued_late_fee'    => 'nullable|numeric|min:0',
        ], [
            'status.required'                 => 'Please select a payment status.',
            'status.in'                       => 'Invalid payment status selected.',
            'partial_paid_amount.required_if' => 'Please enter the paid amount.',
            'partial_paid_amount.numeric'     => 'Please enter a valid paid amount.',
            'partial_paid_amount.min'         => 'Paid amount cannot be negative.',
            'accrued_late_fee.numeric'        => 'Please enter a valid late fee.',
            'accrued_late_fee.min'            => 'Late fee cannot be negative.',
        ]);

        if ($request->exists('accrued_late_fee')) {
            try {
                $this->weeklyReports->saveOwnDispatchLateFee($dispatch, $request->input('accrued_late_fee'));
                $dispatch->refresh();
            } catch (\Illuminate\Validation\ValidationException $e) {
                return response()->json([
                    'message' => 'The given data was invalid.',
                    'errors' => $e->errors(),
                ], 422);
            }
        }

        $validated = $this->normalizeDispatchPayment($validated);

        if ((int) $validated['status'] === DispatchManagement::STATUS_PARTIAL) {
            $totalReceivable = $receivableService->totalReceivable($dispatch);
            $partialPaid = (float) $validated['partial_paid_amount'];

            if ($partialPaid > $totalReceivable) {
                return response()->json([
                    'message' => 'The given data was invalid.',
                    'errors'  => [
                        'partial_paid_amount' => [
                            'Paid amount cannot exceed total receivable of '
                            . PaymentReceivableService::formatMoney($totalReceivable) . '.',
                        ],
                    ],
                ], 422);
            }
        }

        $dispatch->update([
            'status'              => (int) $validated['status'],
            'partial_paid_amount' => $validated['partial_paid_amount'] ?? null,
        ]);

        $dispatch->refresh();
        $this->syncOrderPaymentFromDispatches($dispatch);

        return response()->json([
            'success' => true,
            'message' => 'Dispatch payment status updated successfully.',
        ]);
    }

    /* ------------------------------------------------------------------ */
    /*  UPDATE                                                            */
    /* ------------------------------------------------------------------ */
    public function update(Request $request, DispatchManagement $dispatch, PaymentReceivableService $receivableService)
    {
        SalesScope::authorizeDispatchAccess($dispatch);

        $dispatch->loadMissing('order:id,dealer_id,order_type,payment_type');
        $isRetail = (bool) $dispatch->order?->isRetail();

        $rules = [
            'no_of_bags'     => 'required|integer|min:1',
            'line_role'      => 'nullable|in:main,sub',
            'bag_kg'         => 'nullable|numeric|min:0.01',
            'dispatch_kg'    => 'nullable|numeric|min:0.01',
            'unit_price'     => 'nullable|numeric|min:0',
            'product_id'     => 'nullable|exists:products,id',
            'less_freight_per_qty' => 'nullable|numeric|min:0',
            'dispatch_date'  => 'required|date',
            'transport_id'   => ($isRetail ? 'nullable' : 'required').'|exists:users,id',
            'truck_number'   => ($isRetail ? 'nullable' : 'required').'|string|max:100',
            'driver_contact' => 'required|string|max:20',
            'status'              => $isRetail ? 'required|in:0,1' : 'required|in:0,1,2',
            'partial_paid_amount' => 'nullable|numeric|min:0|required_if:status,2',
            'accrued_late_fee' => 'nullable|numeric|min:0',
            'late_fee_dispatch_id' => app(PaymentReceivableService::class)->lateFeeDispatchIdRules(),
        ];

        $validator = Validator::make($request->all(), $rules, [
            'no_of_bags.required'     => ProductUnit::requiredMessage(),
            'less_freight_per_qty.numeric' => 'Please enter a valid less freight amount.',
            'less_freight_per_qty.min'     => 'Less freight cannot be negative.',
            'no_of_bags.min'          => ProductUnit::minMessage(),
            'dispatch_date.required'  => 'Dispatch date is required.',
            'transport_id.required'   => 'Please select a transporter.',
            'transport_id.exists'     => 'Selected transporter is invalid.',
            'truck_number.required'   => 'Truck number is required.',
            'driver_contact.required' => 'Driver contact is required.',
            'status.required'                 => 'Please select a payment status.',
            'status.in'                       => 'Invalid payment status selected.',
            'partial_paid_amount.required_if' => 'Please enter the paid amount.',
            'partial_paid_amount.numeric'     => 'Please enter a valid paid amount.',
            'partial_paid_amount.min'         => 'Paid amount cannot be negative.',
            'accrued_late_fee.numeric'        => 'Please enter a valid late fee.',
            'accrued_late_fee.min'            => 'Late fee cannot be negative.',
            'late_fee_dispatch_id.exists'     => 'Select a dispatch for this dealer.',
        ]);

        if ($validator->fails()) {
            return redirect()
                ->route('dispatch.orderHistory', $dispatch->order_id)
                ->withInput()
                ->withErrors($validator)
                ->with('edit_dispatch_id', $dispatch->id);
        }

        $validated = $this->normalizeDispatchPayment($validator->validated());
        $previousLateFee = (float) ($dispatch->accrued_late_fee ?? 0);
        $validated['accrued_late_fee'] = $receivableService->resolveManualLateFee(
            $request->exists('accrued_late_fee') ? ($request->input('accrued_late_fee') ?? '') : null,
            $previousLateFee
        );
        $validated['late_fee_source'] = $receivableService->nextLateFeeSource(
            $dispatch->late_fee_source,
            PaymentReceivableService::LATE_FEE_SOURCE_MANUAL,
            $previousLateFee,
            (float) $validated['accrued_late_fee']
        );
        if ($isRetail) {
            $validated['less_freight_per_qty'] = null;
            $validated['transport_id'] = null;
            $validated['truck_number'] = null;
        }

        $isTripLine = (bool) $dispatch->dispatch_trip_id;
        $soloTrip = $isTripLine
            && DispatchManagement::query()->where('dispatch_trip_id', $dispatch->dispatch_trip_id)->count() <= 1;
        if ($isTripLine && ! $soloTrip) {
            $dispatch->loadMissing('trip');
            $validated['less_freight_per_qty'] = null;
            $validated['accrued_late_fee'] = 0;
            $validated['late_fee_source'] = null;
            $validated['late_fee_dispatch_id'] = null;
            $validated['partial_paid_amount'] = null;
            $validated['status'] = (int) ($dispatch->trip->status ?? DispatchManagement::STATUS_UNPAID);
        }

        $lateFeeError = null;
        if ($isTripLine && ! $soloTrip) {
            // Freight, late fee, and payment live on the shared trip.
        } elseif ($dispatch->order?->isRetail() && ($dispatch->order->payment_type ?? 'cash') !== PaymentReceivableService::PAYMENT_TYPE_CREDIT) {
            $validated['accrued_late_fee'] = 0;
            $validated['late_fee_dispatch_id'] = null;
            $lateFeeError = null;
        } elseif ($dispatch->order?->isRetail()) {
            $lateFeeError = $receivableService->lateFeeDispatchErrorForOrder(
                $validated['late_fee_dispatch_id'] ?? $dispatch->late_fee_dispatch_id,
                (int) $dispatch->order_id,
                (float) $validated['accrued_late_fee'],
                (int) $dispatch->id,
                $dispatch->late_fee_dispatch_id ? (int) $dispatch->late_fee_dispatch_id : null
            );
        } else {
            $lateFeeError = $receivableService->lateFeeDispatchError(
                $validated['late_fee_dispatch_id'] ?? $dispatch->late_fee_dispatch_id,
                (int) ($dispatch->order?->dealer_id ?? 0),
                (float) $validated['accrued_late_fee'],
                null,
                $dispatch->late_fee_dispatch_id ? (int) $dispatch->late_fee_dispatch_id : null,
                (int) $dispatch->id,
                true
            );
        }
        if ($lateFeeError) {
            return redirect()
                ->route('dispatch.orderHistory', $dispatch->order_id)
                ->withInput()
                ->withErrors(['late_fee_dispatch_id' => $lateFeeError])
                ->with('edit_dispatch_id', $dispatch->id);
        }
        $linkedLateFeeDispatch = $validated['late_fee_dispatch_id'] ?? $dispatch->late_fee_dispatch_id;
        $validated['late_fee_dispatch_id'] = $receivableService->storedLateFeeDispatchId(
            $linkedLateFeeDispatch,
            (float) $validated['accrued_late_fee'],
            (int) $dispatch->id
        );
        $orderItem = null;
        if (! $isTripLine || $soloTrip) {
            $orderItem = $dispatch->orderItem;
            $validated['less_freight_per_qty'] = LessFreight::normalize($validated['less_freight_per_qty'] ?? null);
        }

        if ((int) $validated['status'] === DispatchManagement::STATUS_PARTIAL) {
            $preview = clone $dispatch;
            $preview->no_of_bags = (int) $validated['no_of_bags'];
            $preview->less_freight_per_qty = $validated['less_freight_per_qty'];
            $preview->accrued_late_fee = $validated['accrued_late_fee'];
            $totalReceivable = $receivableService->totalReceivable($preview);
            $partialPaid = (float) $validated['partial_paid_amount'];

            if ($partialPaid > $totalReceivable) {
                return redirect()
                    ->route('dispatch.orderHistory', $dispatch->order_id)
                    ->withInput()
                    ->withErrors([
                        'partial_paid_amount' => 'Paid amount cannot exceed total receivable of '
                            . PaymentReceivableService::formatMoney($totalReceivable) . '.',
                    ])
                    ->with('edit_dispatch_id', $dispatch->id);
            }
        }

        /*
         * Over-dispatch guard — only when bag count is being changed.
         * Payment-only updates (same bag qty) must not be blocked.
         */
        $orderItem = $orderItem ?? $dispatch->orderItem;
        $kgContract = app(\App\Services\KgContract::class);
        $kgUpdate = [];
        if ($orderItem && $kgContract->usesKg($orderItem)) {
            try {
                $kgLine = $kgContract->normalizeDispatchLine($orderItem, array_merge($validated, [
                    'line_role' => $request->input('line_role', $dispatch->line_role ?: 'main'),
                    'product_id' => $request->input('product_id', $dispatch->product_id),
                    // Without a posted price, the same sub product keeps the price it was saved with.
                    'unit_price' => (float) ($validated['unit_price'] ?? 0) > 0
                        ? $validated['unit_price']
                        : ((int) $request->input('product_id', $dispatch->product_id) === (int) $dispatch->product_id ? $dispatch->unit_price : null),
                    'quantity' => $validated['no_of_bags'],
                    'no_of_bags' => $validated['no_of_bags'],
                ]));
                $kgContract->assertFits($orderItem, $kgLine['dispatch_kg'], (int) $dispatch->id, null, 'dispatch_kg');
            } catch (\Illuminate\Validation\ValidationException $e) {
                return redirect()
                    ->route('dispatch.orderHistory', $dispatch->order_id)
                    ->withInput()
                    ->withErrors($e->errors())
                    ->with('edit_dispatch_id', $dispatch->id);
            }
            $validated['no_of_bags'] = $kgLine['quantity'];
            $kgUpdate = [
                'product_id' => $kgLine['product_id'],
                'line_role' => $kgLine['line_role'],
                'bag_kg' => $kgLine['bag_kg'],
                'dispatch_kg' => $kgLine['dispatch_kg'],
                'unit_price' => $kgContract->storedSubPrice($kgLine['line_role'], $kgLine['unit_price']),
            ];
        } else {
            $kgUpdate = ['unit_price' => null];
            $maxAllowedBags = $orderItem->maxBagsWhenEditing($dispatch);

            if ((int) $validated['no_of_bags'] !== (int) $dispatch->no_of_bags
                && (int) $validated['no_of_bags'] > $maxAllowedBags) {
                return redirect()
                    ->route('dispatch.orderHistory', $dispatch->order_id)
                    ->withInput()
                    ->withErrors(['no_of_bags' => 'The entered quantity cannot exceed the pending quantity.'])
                    ->with('edit_dispatch_id', $dispatch->id);
            }
        }

        if (! $isTripLine || $soloTrip) {
            $updateGoods = ! empty($kgUpdate['dispatch_kg'])
                ? round((float) $kgUpdate['dispatch_kg'] * (float) (($kgUpdate['unit_price'] ?? null) ?: ($orderItem?->unit_price ?? 0)), 2)
                : LessFreight::gross((int) $validated['no_of_bags'], (float) ($orderItem?->unit_price ?? 0));
            $freightError = LessFreight::goodsMessage(
                $validated['less_freight_per_qty'] ?? null,
                $updateGoods,
                (int) $validated['no_of_bags']
            );
            if ($freightError) {
                return redirect()
                    ->route('dispatch.orderHistory', $dispatch->order_id)
                    ->withInput()
                    ->withErrors(['less_freight_per_qty' => $freightError])
                    ->with('edit_dispatch_id', $dispatch->id);
            }
        }

        $dispatch->update(array_merge([
            'no_of_bags'          => (int) $validated['no_of_bags'],
            'less_freight_per_qty' => $validated['less_freight_per_qty'],
            'dispatch_date'       => $validated['dispatch_date'],
            'transport_id'        => $validated['transport_id'] !== null && $validated['transport_id'] !== ''
                ? (int) $validated['transport_id']
                : null,
            'truck_number'        => $validated['truck_number'] ?: null,
            'driver_contact'      => $validated['driver_contact'],
            'status'              => (int) $validated['status'],
            'partial_paid_amount' => $validated['partial_paid_amount'],
            'accrued_late_fee'    => $validated['accrued_late_fee'],
            'late_fee_source'     => $validated['late_fee_source'],
            'late_fee_dispatch_id' => $validated['late_fee_dispatch_id'],
        ], $kgUpdate));

        $dispatch->refresh();
        if ($soloTrip && $dispatch->trip) {
            $dispatch->trip->update([
                'dispatch_date' => $dispatch->dispatch_date,
                'transport_id' => $dispatch->transport_id,
                'truck_number' => $dispatch->truck_number,
                'driver_contact' => $dispatch->driver_contact,
                'less_freight_per_qty' => $dispatch->less_freight_per_qty,
                'accrued_late_fee' => $dispatch->accrued_late_fee,
                'late_fee_dispatch_id' => $dispatch->late_fee_dispatch_id,
                'late_fee_source' => $dispatch->late_fee_source,
                'status' => $dispatch->status,
                'partial_paid_amount' => $dispatch->partial_paid_amount,
            ]);
        }
        $this->weeklyReports->syncLessFreightFromDispatch($dispatch);
        $this->syncOrderPaymentFromDispatches($dispatch);

        return redirect()
            ->route('dispatch.orderHistory', $dispatch->order_id)
            ->with('success', 'Dispatch entry updated successfully.');
    }

    /* ------------------------------------------------------------------ */
    /*  AJAX — unpaid/partial dispatches a late fee can be charged for   */
    /* ------------------------------------------------------------------ */
    public function lateFeeDispatches(Request $request, PaymentReceivableService $receivableService)
    {
        $order = OrderManagement::query()->findOrFail($request->integer('order_id'));
        SalesScope::authorizeOrderAccess($order);

        $retail = $order->isRetail();
        $excludeId = $request->integer('exclude_id') ?: null;
        $keepId = $request->integer('selected_id') ?: null;
        $currentId = $request->integer('current_id') ?: null;
        $results = $retail
            ? $receivableService->lateFeeDispatchOptionsForOrder((int) $order->id, $excludeId, $keepId)
            : $receivableService->lateFeeDispatchOptions((int) $order->dealer_id, $excludeId, $keepId, $currentId);

        if (! $retail && $request->boolean('include_self') && ! $currentId) {
            array_unshift($results, [
                'id' => PaymentReceivableService::LATE_FEE_SELF,
                'label' => 'This dispatch',
            ]);
        }

        return response()->json([
            'placeholder' => $retail
                ? '— Select an unpaid or partial dispatch —'
                : '— Select this dispatch or an older one —',
            'results' => $results,
        ]);
    }

    /* ------------------------------------------------------------------ */
    /*  AJAX — order items for dashboard dispatch modal                   */
    /* ------------------------------------------------------------------ */
    public function getOrderDispatchFormData(OrderManagement $order)
    {
        SalesScope::authorizeOrderAccess($order);

        $order->load(['items.product', 'items.dispatches']);

        // Sequential dispatch is disabled. Uncomment to return eligible=false
        // while an older order for the same dealer is not fully dispatched.
        // $blockingOrder = $this->sequentialDispatch->findBlockingOrderFor($order);
        $blockingOrder = null;

        $items = $order->items->map(function ($item) {
            $kg = app(\App\Services\KgContract::class);
            $usesKg = $kg->usesKg($item);
            $pending = $item->pendingQty();
            $remainingKg = $usesKg ? $kg->remainingKg($item) : null;

            return [
                'id'           => $item->id,
                'product_id'   => $item->product_id,
                'product_name' => $item->product?->name ?? '—',
                'product_unit' => $item->product?->unit,
                'qty'          => (int) $item->qty,
                'unit_price'   => (string) $item->unit_price,
                'pending'      => $usesKg ? $remainingKg : $pending,
                'remaining_kg' => $remainingKg,
                'uses_kg'      => $usesKg,
                'price_basis'  => \App\Support\SodaOrderPriceBasis::display($item),
                'disabled'     => $usesKg ? $remainingKg <= 0 : $pending <= 0,
            ];
        })->values();

        $brandProducts = Product::query()
            ->where('status', 1)
            ->where('brand_id', $order->brand_id)
            ->orderBy('name')
            ->get(['id', 'name', 'unit', 'price']);

        if ($blockingOrder) {
            $pendingItems = $blockingOrder->items
                ->map(function ($item) {
                    $dispatched = (int) $item->dispatches->sum('no_of_bags');
                    $pending    = max(0, (int) $item->qty - $dispatched);

                    return [
                        'product_name'   => ($item->product?->name ?? '—').\App\Support\SodaOrderPriceBasis::suffix($item),
                        'ordered_qty'    => (int) $item->qty,
                        'dispatched_qty' => $dispatched,
                        'pending_qty'    => $pending,
                    ];
                })
                ->filter(fn ($i) => $i['pending_qty'] > 0)
                ->values();

            return response()->json([
                'eligible'       => false,
                'items'          => [],
                'blocking_order' => [
                    'unique_order_id' => $blockingOrder->unique_order_id,
                    'order_date'      => $blockingOrder->order_date?->format('d M Y') ?? '—',
                    'history_url'     => route('dispatch.orderHistory', $blockingOrder->id),
                    'pending_items'   => $pendingItems,
                ],
            ]);
        }

        return response()->json([
            'eligible' => true,
            'items'    => $items,
            'products' => $brandProducts,
        ]);
    }

    /* ------------------------------------------------------------------ */
    /*  AJAX — trucks for a transporter (used by truck dropdown)          */
    /* ------------------------------------------------------------------ */
    public function getTrucksByTransporter(User $transporter)
    {
        $trucks = Truck::where('transporter_id', $transporter->id)
            ->where('status', 1)
            ->orderBy('truck_number')
            ->get(['id', 'truck_number']);

        return response()->json([
            'trucks' => $trucks,
            'phone'  => $transporter->phone_no ?? '',
        ]);
    }

    /* ------------------------------------------------------------------ */
    /*  HELPERS                                                           */
    /* ------------------------------------------------------------------ */
    private function dispatchStoreErrorResponse(Request $request, array $errors)
    {
        if ($request->expectsJson()) {
            throw \Illuminate\Validation\ValidationException::withMessages($errors);
        }

        $redirect = back()->withInput()->withErrors($errors);

        if ($request->input('from_dashboard')) {
            $redirect->with('open_dashboard_dispatch_modal', true);
        }

        return $redirect;
    }

    /**
     * Main product names, each with the sub products sent against it: "Cotton Cake (Sub: Lamin, Feed)".
     *
     * @param  \Illuminate\Support\Collection<int, DispatchManagement>  $lines
     */
    private static function listingProductNames($lines): string
    {
        $names = $lines
            ->groupBy(fn ($line) => $line->orderItem?->product?->name ?? '')
            ->map(function ($group, $main) {
                $subs = $group->where('line_role', 'sub')->map(fn ($line) => $line->product?->name)->filter()->unique();

                $basis = \App\Support\SodaOrderPriceBasis::suffix($group->first()?->orderItem);

                return trim($main.($subs->isEmpty() ? '' : ' (Sub: '.$subs->implode(', ').')').$basis);
            })
            ->filter();

        return $names->isEmpty() ? '—' : $names->implode(', ');
    }

    private function normalizeDispatchPayment(array $validated): array
    {
        $validated['partial_paid_amount'] = (int) $validated['status'] === DispatchManagement::STATUS_PARTIAL
            ? $validated['partial_paid_amount']
            : null;

        return $validated;
    }

    private function syncOrderPaymentFromDispatches(DispatchManagement $dispatch): void
    {
        $order = OrderManagement::with(['items.dispatches'])->find($dispatch->order_id);

        if ($order) {
            $order->syncPaymentStatusFromDispatches();
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function buildEditModalPayload(OrderManagement $order, int $dispatchId, bool $useOldInput): ?array
    {
        $order->loadMissing(['items.dispatches.product', 'items.product']);

        foreach ($order->items as $item) {
            foreach ($item->dispatches as $dispatch) {
                if ((int) $dispatch->id !== $dispatchId) {
                    continue;
                }

                $kg = app(\App\Services\KgContract::class);
                $usesKg = $kg->usesKg($item);
                $effectivePending = $usesKg
                    ? $kg->remainingKg($item, null, null) + (float) $dispatch->dispatch_kg
                    : $item->maxBagsWhenEditing($dispatch);

                return [
                    'dispatchId'        => (int) $dispatch->id,
                    'transportId'       => (string) ($useOldInput ? old('transport_id', (string) $dispatch->transport_id) : $dispatch->transport_id),
                    'truckNumber'       => (string) ($useOldInput ? old('truck_number', $dispatch->truck_number) : $dispatch->truck_number),
                    'driverContact'     => (string) ($useOldInput ? old('driver_contact', $dispatch->driver_contact) : $dispatch->driver_contact),
                    'status'            => (string) ($useOldInput ? old('status', (string) $dispatch->status) : $dispatch->status),
                    'partialPaidAmount' => (string) ($useOldInput ? old('partial_paid_amount', $dispatch->partial_paid_amount ?? '') : ($dispatch->partial_paid_amount ?? '')),
                    'accruedLateFee'    => (string) ($useOldInput ? old('accrued_late_fee', $dispatch->accrued_late_fee ?? '') : ($dispatch->accrued_late_fee ?? '')),
                    'lateFeeDispatchId' => (string) ($useOldInput ? old('late_fee_dispatch_id', $dispatch->late_fee_dispatch_id ?? '') : ($dispatch->late_fee_dispatch_id ?? '')),
                    'lateFeeSourceLabel' => PaymentReceivableService::lateFeeSourceLabel($dispatch->late_fee_source),
                    'noOfBags'          => (int) ($useOldInput ? old('no_of_bags', $dispatch->no_of_bags) : $dispatch->no_of_bags),
                    'lessFreight'       => (string) ($useOldInput ? old('less_freight_per_qty', $dispatch->less_freight_per_qty ?? '') : ($dispatch->less_freight_per_qty ?? '')),
                    'unitPrice'         => (string) $kg->billingUnitPrice($dispatch),
                    'dispatchDate'      => (string) ($useOldInput ? old('dispatch_date', $dispatch->dispatch_date?->format('Y-m-d')) : ($dispatch->dispatch_date?->format('Y-m-d') ?? '')),
                    'productName'       => (string) ($dispatch->product?->name ?? $item->product?->name ?? ''),
                    'effectivePending'  => $effectivePending,
                    'updateUrl'         => route('dispatch.update', $dispatch->id),
                    'productUnit'       => (string) ($dispatch->product?->unit ?? $item->product?->unit ?? ''),
                    'usesKg'            => $usesKg ? '1' : '0',
                    'lineRole'          => (string) ($dispatch->line_role ?: 'main'),
                    'productId'         => (string) ($dispatch->product_id ?: $item->product_id),
                    'mainProductId'     => (string) $item->product_id,
                    'mainUnitPrice'     => (string) $item->unit_price,
                    'bagKg'             => (string) ($dispatch->bag_kg ?? ''),
                    'dispatchKg'        => (string) ($dispatch->dispatch_kg ?? ''),
                    'remainingKg'       => $usesKg ? (string) $effectivePending : '',
                ];
            }
        }

        return null;
    }

    /**
     * @param  Builder<DispatchManagement>  $query
     * @return Builder<DispatchManagement>
     */
    public function rowDetail(DispatchManagement $dispatch)
    {
        SalesScope::authorizeDispatchAccess($dispatch);

        $dispatch->load([
            'order.dealer.user',
            'order.dealer.city',
            'orderItem.product',
            'product:id,name,unit,price',
            'transporter',
            'trip.transporter',
            'trip.lateFeeDispatch.order:id,unique_order_id',
            'lateFeeDispatch.order:id,unique_order_id',
        ]);

        $receivable = app(PaymentReceivableService::class);
        $isTrip = $dispatch->dispatch_trip_id && $dispatch->trip && ! $dispatch->order?->isRetail();

        if ($isTrip) {
            $lines = SalesScope::scopeDispatches(
                DispatchManagement::query()->where('dispatch_trip_id', $dispatch->dispatch_trip_id)
            )->with([
                'order:id,unique_order_id,order_type',
                'orderItem.product:id,name,unit',
                'product:id,name,unit,price',
            ])->orderBy('id')->get();

            return response()->json([
                'html' => view('dispatch_management.partials.row-detail', [
                    'mode' => 'trip',
                    'dispatch' => $dispatch,
                    'trip' => $dispatch->trip,
                    'lines' => $lines,
                    'summary' => $receivable->summarizeTrip($dispatch->trip),
                ])->render(),
            ]);
        }

        return response()->json([
            'html' => view('dispatch_management.partials.row-detail', [
                'mode' => 'line',
                'dispatch' => $dispatch,
                'trip' => null,
                'lines' => collect([$dispatch]),
                'summary' => $receivable->summarizeDispatch($dispatch),
            ])->render(),
        ]);
    }

    public function tripLines(DispatchTrip $dispatchTrip)
    {
        $lines = SalesScope::scopeDispatches(
            DispatchManagement::query()->where('dispatch_trip_id', $dispatchTrip->id)
        )->with([
            'order:id,unique_order_id,order_type',
            'orderItem.product:id,name,unit',
            'transporter:id,name',
        ])->orderBy('id')->get();

        $returnedBags = \App\Models\CreditNote::query()
            ->whereIn('dispatch_id', $lines->pluck('id'))
            ->selectRaw('dispatch_id, SUM(bags) as bags')
            ->groupBy('dispatch_id')
            ->pluck('bags', 'dispatch_id');

        return response()->json([
            'html' => view('dispatch_management.partials.trip-lines', [
                'trip' => $dispatchTrip,
                'lines' => $lines,
                'returnedBags' => $returnedBags,
            ])->render(),
        ]);
    }

    /**
     * One listing row per trip. Standalone dispatches stay as their own rows.
     * A trip stays in the list when any of its lines matches the current filters.
     */
    private function groupDispatchIndexByTrip(Builder $query): Builder
    {
        $leadIds = (clone $query)
            ->setEagerLoads([])
            ->whereNotNull('dispatch_management.dispatch_trip_id')
            ->whereHas('order', fn (Builder $order) => $order->where('order_type', OrderManagement::TYPE_SODA))
            ->reorder()
            ->select(DB::raw('MIN(dispatch_management.id) as lead_id'))
            ->groupBy('dispatch_management.dispatch_trip_id')
            ->pluck('lead_id');

        return $query->where(function (Builder $rows) use ($leadIds) {
            $rows->whereNull('dispatch_management.dispatch_trip_id')
                ->orWhereHas('order', fn (Builder $order) => $order->where('order_type', OrderManagement::TYPE_RETAIL));
            if ($leadIds->isNotEmpty()) {
                $rows->orWhereIn('dispatch_management.id', $leadIds->all());
            }
        });
    }

    private function applyDispatchIndexFilters(Builder $query, Request $request): Builder
    {
        $hasDateFilter = $request->filled('date_from') || $request->filled('date_to');
        $hasTripFilter = $request->filled('trip_id') && $request->trip_id !== 'all';

        if (! $hasDateFilter && ! $hasTripFilter) {
            $query = FinancialYear::applyDefaultListingFilter(
                $query,
                DispatchManagement::pendingPaymentStatuses(),
                'status',
                'dispatch_date'
            );
        }

        if ($request->filled('date_from')) {
            $query->whereDate('dispatch_date', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('dispatch_date', '<=', $request->date_to);
        }

        if ($request->filled('dealer_id') && $request->dealer_id !== 'all') {
            SalesScope::authorizeDealerId($request->dealer_id);
            $query->whereHas('order', fn (Builder $q) => $q->where('dealer_id', $request->dealer_id));
        }

        if ($request->filled('bill_to_dealer_id') && $request->bill_to_dealer_id !== 'all') {
            SalesScope::authorizeDealerId($request->bill_to_dealer_id);
            $billToName = DealerManagement::query()
                ->with('user:id,name')
                ->find($request->bill_to_dealer_id);
            $name = trim((string) ($billToName?->user?->name ?: $billToName?->firm_shop_name ?: $billToName?->applicant_name));
            if ($name === '') {
                $query->whereRaw('0 = 1');
            } else {
                $query->whereHas('trip', fn (Builder $q) => $q->where('bill_to_name', $name));
            }
        }

        if ($request->filled('order_id') && $request->order_id !== 'all') {
            $query->where('order_id', $request->order_id);
        }

        if ($request->filled('order_type') && in_array($request->order_type, [OrderManagement::TYPE_SODA, OrderManagement::TYPE_RETAIL], true)) {
            $query->whereHas('order', fn (Builder $q) => $q->where('order_type', $request->order_type));
        }

        if ($request->filled('product_id') && $request->product_id !== 'all') {
            $query->where('product_id', $request->product_id);
        }

        if ($hasTripFilter) {
            $query->where('dispatch_management.dispatch_trip_id', (int) $request->trip_id);
        }

        return $query;
    }

    /**
     * Sort a dispatch listing column by the text or amount the row shows.
     * A soda trip is one row, so trip columns use the whole trip, not the lead line.
     */
    private function dispatchListingOrder(string $column, string $order): string
    {
        $direction = strtolower($order) === 'asc' ? 'asc' : 'desc';
        $trip = "(dispatch_management.dispatch_trip_id IS NOT NULL AND EXISTS (
            SELECT 1 FROM order_management om_trip
            WHERE om_trip.id = dispatch_management.order_id
              AND om_trip.deleted_at IS NULL
              AND om_trip.order_type = '".OrderManagement::TYPE_SODA."'
        ))";
        $tripQty = "(SELECT COALESCE(SUM(d_qty.no_of_bags), 0)
            FROM dispatch_management d_qty
            WHERE d_qty.dispatch_trip_id = dispatch_management.dispatch_trip_id
              AND d_qty.deleted_at IS NULL)";
        $tripGoods = "(SELECT COALESCE(SUM(CASE WHEN COALESCE(d_goods.dispatch_kg, 0) > 0 THEN d_goods.dispatch_kg * COALESCE(NULLIF(d_goods.unit_price, 0), CASE WHEN d_goods.product_id <> oi_goods.product_id AND COALESCE(p_goods.price, 0) > 0 THEN p_goods.price ELSE oi_goods.unit_price END, 0) ELSE d_goods.no_of_bags * COALESCE(NULLIF(d_goods.unit_price, 0), CASE WHEN d_goods.product_id <> oi_goods.product_id AND COALESCE(p_goods.price, 0) > 0 THEN p_goods.price ELSE oi_goods.unit_price END, 0) END), 0)
            FROM dispatch_management d_goods
            LEFT JOIN order_items oi_goods ON oi_goods.id = d_goods.order_item_id AND oi_goods.deleted_at IS NULL
            LEFT JOIN products p_goods ON p_goods.id = d_goods.product_id
            WHERE d_goods.dispatch_trip_id = dispatch_management.dispatch_trip_id
              AND d_goods.deleted_at IS NULL)";
        $tripRate = "(SELECT COALESCE(dt_rate.less_freight_per_qty, 0) FROM dispatch_trips dt_rate
            WHERE dt_rate.id = dispatch_management.dispatch_trip_id AND dt_rate.deleted_at IS NULL)";
        $tripLate = "(SELECT COALESCE(dt_late.accrued_late_fee, 0) FROM dispatch_trips dt_late
            WHERE dt_late.id = dispatch_management.dispatch_trip_id AND dt_late.deleted_at IS NULL)";
        $tripStatus = "(SELECT dt_status.status FROM dispatch_trips dt_status
            WHERE dt_status.id = dispatch_management.dispatch_trip_id AND dt_status.deleted_at IS NULL)";
        $tripPaid = "(SELECT CASE WHEN dt_paid.status = ".DispatchManagement::STATUS_PARTIAL."
            THEN COALESCE(dt_paid.partial_paid_amount, 0) ELSE 0 END
            FROM dispatch_trips dt_paid
            WHERE dt_paid.id = dispatch_management.dispatch_trip_id AND dt_paid.deleted_at IS NULL)";
        $tripCredit = "(
            (SELECT COALESCE(SUM(tcu.amount), 0) FROM trip_credit_uses tcu
                WHERE tcu.dispatch_trip_id = dispatch_management.dispatch_trip_id)
            + (SELECT COALESCE(SUM(dcl.amount), 0) FROM dealer_credit_ledger dcl
                WHERE dcl.from_trip_id = dispatch_management.dispatch_trip_id
                  AND dcl.entry_type = '".\App\Models\DealerCreditLedger::CUT_DUE."')
        )";
        $lineGoods = "(CASE WHEN COALESCE(dispatch_management.dispatch_kg, 0) > 0
            THEN dispatch_management.dispatch_kg * COALESCE(NULLIF(dispatch_management.unit_price, 0), (
                SELECT CASE
                    WHEN dispatch_management.product_id <> oi_line.product_id AND COALESCE(p_line.price, 0) > 0 THEN p_line.price
                    ELSE oi_line.unit_price
                END
                FROM order_items oi_line
                LEFT JOIN products p_line ON p_line.id = dispatch_management.product_id
                WHERE oi_line.id = dispatch_management.order_item_id AND oi_line.deleted_at IS NULL
                LIMIT 1
            ), 0)
            ELSE dispatch_management.no_of_bags * COALESCE(NULLIF(dispatch_management.unit_price, 0), (
                SELECT CASE
                    WHEN dispatch_management.product_id <> oi_line.product_id AND COALESCE(p_line.price, 0) > 0 THEN p_line.price
                    ELSE oi_line.unit_price
                END
                FROM order_items oi_line
                LEFT JOIN products p_line ON p_line.id = dispatch_management.product_id
                WHERE oi_line.id = dispatch_management.order_item_id AND oi_line.deleted_at IS NULL
                LIMIT 1
            ), 0) END)";
        $lineCut = "(SELECT COALESCE(SUM(dcl_line.amount), 0) FROM dealer_credit_ledger dcl_line
            WHERE dcl_line.from_dispatch_id = dispatch_management.id
              AND dcl_line.entry_type = '".\App\Models\DealerCreditLedger::CUT_DUE."')";
        $tripFinal = "GREATEST(0, {$tripGoods} - ({$tripQty} * {$tripRate}) - {$tripCredit}) + {$tripLate}";
        $lineBase = "GREATEST(0, {$lineGoods} - (dispatch_management.no_of_bags * COALESCE(dispatch_management.less_freight_per_qty, 0)) - {$lineCut})";
        $lineFinal = "{$lineBase} + COALESCE(dispatch_management.accrued_late_fee, 0)";

        $expression = match ($column) {
            'unique_order_id' => "CASE WHEN {$trip} THEN CONCAT('DD-', LPAD(dispatch_management.dispatch_trip_id, 8, '0'))
                ELSE COALESCE((SELECT om_id.unique_order_id FROM order_management om_id
                    WHERE om_id.id = dispatch_management.order_id AND om_id.deleted_at IS NULL LIMIT 1), '') END",
            'order_type' => "COALESCE((SELECT om_type.order_type FROM order_management om_type
                WHERE om_type.id = dispatch_management.order_id AND om_type.deleted_at IS NULL LIMIT 1), '')",
            'product_name' => "CASE WHEN {$trip} THEN COALESCE((
                    SELECT GROUP_CONCAT(DISTINCT p_trip.name ORDER BY p_trip.name SEPARATOR ', ')
                    FROM dispatch_management d_prod
                    INNER JOIN order_items oi_prod ON oi_prod.id = d_prod.order_item_id AND oi_prod.deleted_at IS NULL
                    INNER JOIN products p_trip ON p_trip.id = oi_prod.product_id AND p_trip.deleted_at IS NULL
                    WHERE d_prod.dispatch_trip_id = dispatch_management.dispatch_trip_id AND d_prod.deleted_at IS NULL
                ), '')
                ELSE COALESCE((
                    SELECT p_line.name FROM order_items oi_name
                    INNER JOIN products p_line ON p_line.id = oi_name.product_id AND p_line.deleted_at IS NULL
                    WHERE oi_name.id = dispatch_management.order_item_id AND oi_name.deleted_at IS NULL
                    LIMIT 1
                ), '') END",
            'no_of_bags' => "CASE WHEN {$trip} THEN {$tripQty} ELSE dispatch_management.no_of_bags END",
            'dispatch_amount' => "CASE WHEN {$trip} THEN {$tripGoods} ELSE {$lineGoods} END",
            'final_amount' => "CASE WHEN {$trip} THEN {$tripFinal} ELSE {$lineBase} END",
            'balance_due' => "CASE WHEN {$trip} THEN
                    CASE WHEN {$tripStatus} = ".DispatchManagement::STATUS_PAID." THEN 0
                    ELSE GREATEST(0, ({$tripFinal}) - {$tripPaid}) END
                ELSE
                    CASE WHEN dispatch_management.status = ".DispatchManagement::STATUS_PAID." THEN 0
                    ELSE GREATEST(0, ({$lineFinal}) - CASE
                        WHEN dispatch_management.status = ".DispatchManagement::STATUS_PARTIAL."
                        THEN COALESCE(dispatch_management.partial_paid_amount, 0) ELSE 0 END)
                    END
                END",
            'dealer_name' => "(SELECT CASE
                    WHEN om_party.order_type = '".OrderManagement::TYPE_RETAIL."' THEN COALESCE(NULLIF(om_party.party_name, ''), '')
                    ELSE COALESCE(
                        (SELECT u_party.name FROM dealer_management dm_party INNER JOIN users u_party ON u_party.id = dm_party.user_id WHERE dm_party.id = om_party.dealer_id LIMIT 1),
                        (SELECT dm_party2.firm_shop_name FROM dealer_management dm_party2 WHERE dm_party2.id = om_party.dealer_id LIMIT 1),
                        ''
                    )
                END
                FROM order_management om_party
                WHERE om_party.id = dispatch_management.order_id AND om_party.deleted_at IS NULL
                LIMIT 1)",
            'bill_to' => "CASE WHEN {$trip} THEN COALESCE((
                    SELECT NULLIF(TRIM(CONCAT_WS(', ',
                        NULLIF(dt_bill.bill_to_name, ''),
                        NULLIF(dt_bill.bill_to_city, ''),
                        NULLIF(dt_bill.bill_to_address, '')
                    )), '')
                    FROM dispatch_trips dt_bill
                    WHERE dt_bill.id = dispatch_management.dispatch_trip_id AND dt_bill.deleted_at IS NULL
                ), '') ELSE '' END",
            'transporter_name' => "COALESCE((SELECT u_trans.name FROM users u_trans WHERE u_trans.id = dispatch_management.transporter_id LIMIT 1), '')",
            'status' => "CASE WHEN {$trip} THEN COALESCE({$tripStatus}, dispatch_management.status) ELSE dispatch_management.status END",
            default => 'dispatch_management.id',
        };

        return "({$expression}) {$direction}";
    }

    /* ------------------------------------------------------------------ */
    /*  RESOURCE STUBS — dispatch UI is modal / order-history based         */
    /* ------------------------------------------------------------------ */
    public function create()
    {
        return redirect()->route('dispatch.index')
            ->with('info', 'Dispatches are created from the order dispatch workflow.');
    }

    public function show(DispatchManagement $dispatch)
    {
        SalesScope::authorizeDispatchAccess($dispatch);

        return redirect()->route('dispatch.orderHistory', $dispatch->order_id);
    }

    public function edit(DispatchManagement $dispatch)
    {
        SalesScope::authorizeDispatchAccess($dispatch);

        return redirect()->route('dispatch.orderHistory', $dispatch->order_id);
    }
}
