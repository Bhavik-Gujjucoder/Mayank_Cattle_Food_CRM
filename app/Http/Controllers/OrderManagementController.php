<?php

namespace App\Http\Controllers;

use App\Models\BrandManagement;
use App\Models\DealerManagement;
use App\Models\DispatchManagement;
use App\Models\OrderManagement;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Support\ActiveDropdownValidation;
use App\Support\FinancialYear;
use App\Support\ProductUnit;
use App\Support\SalesScope;
use App\Support\SodaOrderExportRows;
use App\Support\SodaOrderPriceBasis;
use Illuminate\Database\Eloquent\Builder;
use App\Models\WeeklyReportItem;
use App\Exports\OrderImportSampleExport;
use App\Exports\SodaOrderExport;
use App\Services\OrderBulkImportService;
use App\Services\PaymentReceivableService;
use App\Services\SequentialDispatchService;
use App\Services\WeeklyReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use Yajra\DataTables\DataTables;

class OrderManagementController extends Controller
{
    public function __construct(
        private WeeklyReportService $weeklyReportService,
    ) {
        $this->middleware('permission:view-order')->only([
            'index', 'listItemsDetail', 'show', 'export', 'exportPdf', 'exportFull', 'exportFullPdf',
        ]);
        $this->middleware('permission:add-order')->only(['create']);
        $this->middleware('permission:edit-order')->only(['edit']);
    }

    /* ------------------------------------------------------------------ */
    /*  INDEX                                                               */
    /* ------------------------------------------------------------------ */
    public function index(Request $request)
    {
        $data['page_title'] = 'Soda/Order Management';
        $data['brokers']    = User::activeBrokersForDropdown();
        $data['brands']     = SalesScope::filterableBrands();
        $data['dealers']    = SalesScope::filterableDealers();
        if ($request->ajax()) {
            $canDispatch = auth()->user()->can('view-dispatch');
            $canEdit     = auth()->user()->can('edit-order');
            $canDelete   = auth()->user()->can('delete-order');

            $query = $this->scopedOrderQuery($request, true)->with([
                'broker', 'brand', 'dealer.user',
                'items.product', 'items.dispatches',
                'dispatches.orderItem',
                'dispatches.product',
                'creditNotes' => fn ($notes) => $notes->forDisplay(),
                'creditAllocation',
            ]);

            $receivableService = app(PaymentReceivableService::class);
            $productIds = $this->activeProductFilterIds($request);
            $qtyTitle = $productIds
                ? Product::query()->whereKey($productIds)->orderBy('name')->pluck('name')->implode(', ')
                : 'All products on this order';
            $bagSummary = $this->bagSummary(clone $query, $productIds);
            $kgSummary = $this->kgSummary(clone $query, $productIds);
            $listCounts = $this->listCounts($query);

            // The tabs only split the listing. Cards and exports cover both.
            match ($request->input('list')) {
                'active' => $query->notCompleted(),
                'completed' => $query->completed(),
                default => null,
            };

            return DataTables::of($query)
                ->skipAutoFilter() // scopedOrderQuery() already applied the search
                ->addIndexColumn()
                ->addColumn('expand_control', function ($row) {
                    return '<button type="button" class="btn btn-sm btn-light border-0 order-expand-btn" '
                        . 'title="Show product details" aria-expanded="false">'
                        . '<i class="ti ti-chevron-down"></i></button>';
                })
                ->addColumn('amount_summary', function ($row) {
                    $goods = (float) $row->grand_total;
                    $reserved = (float) ($row->creditAllocation->amount ?? 0);
                    $lessFreight = $row->lessFreightTotal();
                    $final = max(0, round($goods - $lessFreight - $reserved, 2));
                    $avgUnit = $row->averageUnitLabel();
                    $avg   = $avgUnit && ($row->bookingMode() === 'kg' || $row->totalOrderedQty() > 0)
                        ? 'Avg ₹ ' . number_format($row->weightedAvgUnitPrice(), 2) . ' / ' . strtolower($avgUnit === 'KG' ? 'KG' : $avgUnit)
                        : '—';
                    $freightLine = '';
                    if ($lessFreight > 0 && $reserved <= 0) {
                        $freightLine = '<div class="ol-amount-avg text-muted">Less freight ₹ '
                            . number_format($lessFreight, 2)
                            . '</div><div class="ol-amount-total">Net ₹ '
                            . number_format($row->netAmount(), 2)
                            . '</div>';
                    }
                    $creditLine = '';
                    $shown = $goods;
                    if ($reserved > 0) {
                        $shown = $final;
                        $creditLine = '<div class="ol-amount-avg text-muted">₹ '
                            . number_format($goods, 2)
                            . ' − reserved ₹ '
                            . number_format($reserved, 2)
                            . '</div>';
                        if ($lessFreight > 0) {
                            $creditLine .= '<div class="ol-amount-avg text-muted">Less freight ₹ '
                                . number_format($lessFreight, 2)
                                . '</div>';
                        }
                    }

                    return '<div class="ol-amount-cell">'
                        . '<div class="ol-amount-total fw-semibold">₹ ' . number_format($shown, 2) . '</div>'
                        . $freightLine
                        . $creditLine
                        . '<div class="ol-amount-avg text-muted">' . e($avg) . '</div>'
                        . '</div>';
                })
                ->addColumn('first_ordered', function ($row) use ($productIds, $qtyTitle) {
                    if ($row->items->isEmpty()) {
                        return '—';
                    }
                    $summary = $row->listingQtySummary($productIds);

                    return '<span title="'.e($qtyTitle).'">'.e($summary['ordered']).'</span>';
                })
                ->addColumn('first_pending', function ($row) use ($productIds, $qtyTitle) {
                    if ($row->items->isEmpty()) {
                        return '—';
                    }
                    $summary = $row->listingQtySummary($productIds);

                    return '<span class="'.($summary['pending_open'] ? 'ol-badge-pending' : 'ol-badge-done').'" title="'.e($qtyTitle).'">'
                        .e($summary['pending']).'</span>';
                })
                ->addColumn('first_dispatched', function ($row) use ($productIds, $qtyTitle) {
                    if ($row->items->isEmpty()) {
                        return '—';
                    }
                    $summary = $row->listingQtySummary($productIds);

                    return '<span class="ol-badge-dispatched" title="'.e($qtyTitle).'">'
                        .e($summary['dispatched']).'</span>';
                })
                ->addColumn('has_return', fn ($row) => $row->creditNotes->isNotEmpty() ? 1 : 0)
                ->addColumn('receivable_summary', function ($row) use ($receivableService) {
                    $summary = $receivableService->summarizeOrderPendingDispatches($row->dispatches);

                    return $receivableService->formatReceivableCell(
                        $summary['total_late_fee'],
                        $summary['total_balance_due'],
                        $summary['late_fee_source']
                    );
                })
                ->addColumn('checkbox', function ($row) {
                    return '<label class="checkboxs">
                                <input type="checkbox" class="checkbox-item order_checkbox"
                                    data-id="' . $row->id . '"
                                    data-label="' . e($row->unique_order_id) . '"
                                    data-check-url="' . route('order.deleteCheck', $row->id) . '">
                                <span class="checkmarks"></span>
                            </label>';
                })
                ->addColumn('broker_name', fn($row) => $row->broker?->name ?? '—')
                ->addColumn('brand_name',  fn($row) => $row->brand?->name  ?? '—')
                ->addColumn('order_type_label', fn ($row) => $row->orderTypeLabel())
                ->addColumn('dealer_name', fn ($row) => $row->partyLabel())
                ->editColumn('order_date',  fn($row) => $row->order_date?->format('d M Y') ?? '—')
                ->addColumn('return_summary', function ($row) {
                    $html = '';
                    $allocation = $row->creditAllocation;
                    if ($allocation && (float) $allocation->amount > 0) {
                        $html .= '<div class="sales-credit-inline">'
                            .'<span class="sales-credit-inline-label">Credit reserved</span>'
                            .'₹ '.number_format((float) $allocation->amount, 2)
                            .'<div class="text-muted">Used ₹ '.number_format((float) $allocation->amount_used, 2)
                            .' · Pending ₹ '.number_format($allocation->pending(), 2).'</div></div>';
                    }
                    if ($row->isRetail() || ($row->creditNotes->isEmpty() && $html === '')) {
                        return '—';
                    }
                    foreach ($row->creditNotes as $note) {
                        $tripLink = $note->dispatch_trip_id
                            ? '<a href="'.route('dispatch.index', ['trip_id' => $note->dispatch_trip_id]).'">'.($note->trip ? $note->trip->displayLabelHtml() : e('DD-'.$note->dispatch_trip_id)).'</a>'
                            : '';
                        $html .= '<div class="sales-return-inline">'
                            .'<span class="sales-return-inline-label">Return</span>'
                            .($tripLink !== '' ? $tripLink.' · ' : '')
                            .e($note->product?->name ?? 'Product')
                            .' · '.(int) $note->bags.' bags'
                            .'<div>₹ '.number_format((float) $note->amount, 2)
                            .' · Cut ₹ '.number_format((float) ($note->cut_amount ?? 0), 2)
                            .' · Credit ₹ '.number_format((float) ($note->earn_amount ?? 0), 2).'</div>'
                            .'</div>';
                    }

                    return $html.'<a class="small d-inline-block mt-1" href="'.route('dispatch.orderHistory', $row->id).'">Open dispatch</a>';
                })
                ->addColumn('payment_status', fn($row) => $row->paymentBadge())
                // ->addColumn('order_status', fn($row) => '<span class="badge badge-pill badge-status bg-secondary">Pending</span>')
                ->addColumn('action', function ($row) use ($canDispatch, $canEdit, $canDelete) {
                    $dispatch_btn = '<a href="javascript:void(0)"
                                        class="dropdown-item dispatch-check-btn"
                                        data-order-id="' . $row->id . '"
                                        data-history-url="' . route('dispatch.orderHistory', $row->id) . '"
                                        data-check-url="' . route('order.dispatchCheck', $row->id) . '">
                                        <i class="ti ti-truck me-1 text-info"></i> Dispatch
                                    </a>';
                    $edit_btn = '<a href="' . route('order.edit', $row->id) . '" class="dropdown-item">
                                    <i class="ti ti-edit text-warning"></i> Edit
                                </a>';
                    $delete_btn = '<a href="javascript:void(0)"
                                    class="dropdown-item deleteOrder"
                                    data-id="' . $row->id . '"
                                    data-check-url="' . route('order.deleteCheck', $row->id) . '">
                                    <i class="ti ti-trash text-danger"></i> Delete
                                </a>
                                <form action="' . route('order.destroy', $row->id) . '" method="POST"
                                    class="delete-form" id="order-delete-form-' . $row->id . '">'
                        . csrf_field() . method_field('DELETE') .
                        '</form>';
                    $btn  = '<div class="dropdown table-action">
                                 <a href="#" class="action-icon" data-bs-toggle="dropdown" aria-expanded="false">
                                     <i class="fa fa-ellipsis-v"></i>
                                 </a>
                                 <div class="dropdown-menu dropdown-menu-right">';
                    $btn .= $canDispatch ? $dispatch_btn : '';
                    $btn .= $canEdit ? $edit_btn : '';
                    $btn .= $canDelete ? $delete_btn : '';
                    $btn .= '</div></div>';
                    return $btn;
                })
                ->orderColumn('order_type_label', 'order_management.order_type $1')
                ->orderColumn('payment_status', 'order_management.payment_status $1')
                ->orderColumn('broker_name', function ($query, $order) {
                    $query->orderBy(
                        User::select('name')->whereColumn('users.id', 'order_management.broker_id')->limit(1),
                        strtolower((string) $order) === 'asc' ? 'asc' : 'desc'
                    );
                })
                ->orderColumn('brand_name', function ($query, $order) {
                    $query->orderBy(
                        BrandManagement::select('name')->whereColumn('brand_management.id', 'order_management.brand_id')->limit(1),
                        strtolower((string) $order) === 'asc' ? 'asc' : 'desc'
                    );
                })
                ->orderColumn('dealer_name', function ($query, $order) {
                    $direction = strtolower((string) $order) === 'asc' ? 'asc' : 'desc';
                    $query->orderByRaw(
                        "(SELECT CASE
                            WHEN om.order_type = ? THEN COALESCE(NULLIF(om.party_name, ''), '—')
                            ELSE COALESCE(
                                (SELECT u.name FROM dealer_management dm INNER JOIN users u ON u.id = dm.user_id WHERE dm.id = om.dealer_id LIMIT 1),
                                (SELECT dm.firm_shop_name FROM dealer_management dm WHERE dm.id = om.dealer_id LIMIT 1),
                                '—'
                            )
                        END
                        FROM order_management om
                        WHERE om.id = order_management.id
                        LIMIT 1) {$direction}",
                        [OrderManagement::TYPE_RETAIL]
                    );
                })
                ->rawColumns([
                    'expand_control', 'amount_summary', 'first_ordered', 'first_pending', 'first_dispatched', 'receivable_summary', 'return_summary',
                    'checkbox', 'payment_status', 'order_status', 'action',
                ])
                ->with('bag_summary', $bagSummary)
                ->with('kg_summary', $kgSummary)
                ->with('list_counts', $listCounts)
                ->make(true);
        }

        $data['products'] = Product::query()
            ->where('status', 1)
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('order_management.index', $data);
    }

    public function listItemsDetail(Request $request, OrderManagement $order)
    {
        $query = OrderManagement::with(['items.product', 'items.dispatches.trip', 'creditAllocation'])
            ->whereKey($order->id);
        SalesScope::scopeOrders($query);
        $order = $query->firstOrFail();

        $productIds = $this->activeProductFilterIds($request);
        if ($productIds) {
            $order->setRelation(
                'items',
                $order->items->whereIn('product_id', $productIds)->values()
            );
        }

        $returns = \App\Models\CreditNote::query()->forDisplay()->where('order_id', $order->id);
        if ($productIds) {
            $itemIds = $order->items->pluck('id');
            $returns->where(function ($notes) use ($itemIds, $productIds) {
                $notes->whereIn('order_item_id', $itemIds)
                    ->orWhere(function ($fallback) use ($productIds) {
                        $fallback->whereNull('order_item_id')->whereIn('product_id', $productIds);
                    });
            });
        }

        return response()->json([
            'html' => view('order_management.partials.list-items-detail', [
                'order' => $order,
                'returns' => $returns->get(),
            ])->render(),
        ]);
    }

    /* ------------------------------------------------------------------ */
    /*  SHOW                                                                */
    /* ------------------------------------------------------------------ */
    public function show(OrderManagement $order)
    {
        SalesScope::authorizeOrderAccess($order);

        $data['page_title'] = 'View - Soda/Order';
        $data['order']      = $order->load([
            'items.product',
            'items.dispatches.trip',
            'broker',
            'brand',
            'dealer.user',
        ]);

        return view('order_management.show', $data);
    }

    /* ------------------------------------------------------------------ */
    /*  CREATE                                                              */
    /* ------------------------------------------------------------------ */
    public function create()
    {
        $data['page_title'] = 'Add - Soda/Order';
        $data['brands']     = BrandManagement::activeForDropdown();
        $data['brokers']    = User::activeBrokersForDropdown();
        $data['products']   = Product::where('status', 1)->orderBy('name')->get();
        $data['locked_dealer'] = SalesScope::isDealer()
            ? DealerManagement::with('user')->where('user_id', auth()->id())->first()
            : null;
        $data['allow_retail'] = SalesScope::hasGlobalAccess();

        /* Auto-generate financial-year Order ID */
        $now           = now();
        $startYear     = $now->month >= 4 ? $now->year : $now->year - 1;
        $financialYear = $startYear . '-' . substr($startYear + 1, -2);
        $nextSeq       = OrderManagement::withTrashed()->count() + 1;
        $data['order_id'] = 'ORD/' . $financialYear . '/' . str_pad($nextSeq, 4, '0', STR_PAD_LEFT);

        return view('order_management.create', $data);
    }

    public function downloadImportSample(Request $request)
    {
        if ($request->query('order_type') === OrderManagement::TYPE_RETAIL) {
            if (! SalesScope::hasGlobalAccess()) {
                abort(403, 'Retail orders are available to admin and staff only.');
            }

            return Excel::download(new \App\Exports\RetailOrderImportSampleExport(), 'retail-order-import-sample.xlsx');
        }

        return Excel::download(new OrderImportSampleExport(), 'soda-order-import-sample.xlsx');
    }

    public function import(Request $request, OrderBulkImportService $importer)
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:5120',
            'order_type' => 'nullable|in:soda,retail',
        ], [
            'file.required' => 'Please choose an Excel file.',
            'file.mimes' => 'Upload an .xlsx, .xls, or .csv file.',
        ]);

        $retail = $request->input('order_type') === OrderManagement::TYPE_RETAIL;
        if ($retail && ! SalesScope::hasGlobalAccess()) {
            abort(403, 'Retail orders are available to admin and staff only.');
        }

        try {
            $result = $retail
                ? $importer->importRetail($request->file('file'))
                : $importer->import($request->file('file'));
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->implode("\n"));
        }

        return redirect()->route('order.index')->with(
            'success',
            $result['created'] . ' order(s) imported: ' . implode(', ', $result['ids'])
        );
    }

    /* ------------------------------------------------------------------ */
    /*  STORE                                                               */
    /* ------------------------------------------------------------------ */
    public function store(Request $request)
    {
        $validated = $this->validateOrder($request);
        $isRetail = ($validated['order_type'] ?? OrderManagement::TYPE_SODA) === OrderManagement::TYPE_RETAIL;
        if (! $isRetail) {
            $validated = SalesScope::enforceOrderAssignment($validated);
            SalesScope::authorizeDealerId($validated['dealer_id']);
        }

        /* Calculate totals from submitted line items */
        $totalAmount = 0;
        $items       = [];
        foreach ($validated['product_id'] as $i => $productId) {
            $qty   = (int)   ($validated['qty'][$i] ?? 0);
            $price = (float) $validated['price'][$i];
            $kg    = $isRetail ? null : $this->nullableKg($validated['contract_qty_kg'][$i] ?? null);
            $total = app(\App\Services\KgContract::class)->lineAmount($qty, $price, $kg);
            $totalAmount += $total;
            $items[] = [
                'product_id'       => $productId,
                'qty'              => $qty,
                'contract_qty_kg'  => $kg,
                'unit_price'       => $price,
                'price_basis'      => $kg === null ? null : ($validated['price_basis'][$i] ?? null),
                'total_price'      => $total,
            ];
        }

        /* The Order ID shown on the form may have been taken by another user
           in the meantime — walk forward to the next free number.          */
        $order = DB::transaction(function () use ($validated, $totalAmount, $items, $isRetail) {
            $uniqueOrderId = $this->nextAvailableOrderId($validated['unique_order_id']);
            if (OrderManagement::withTrashed()->where('unique_order_id', $uniqueOrderId)->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'unique_order_id' => 'This order ID is already used.',
                ]);
            }

            $order = OrderManagement::create([
                'unique_order_id'     => $uniqueOrderId,
                'order_type'          => $isRetail ? OrderManagement::TYPE_RETAIL : OrderManagement::TYPE_SODA,
                'broker_id'           => $isRetail ? null : $validated['broker_id'],
                'brand_id'            => $validated['brand_id'],
                'dealer_id'           => $isRetail ? null : $validated['dealer_id'],
                'party_name'          => $isRetail ? $validated['party_name'] : null,
                'order_date'          => $validated['order_date'],
                'delivery_address'    => $isRetail ? null : $validated['delivery_address'],
                'note'                => $isRetail ? ($validated['note'] ?? null) : null,
                'payment_status'      => $validated['payment_status'],
                'payment_type'        => $validated['payment_type'],
                'partial_paid_amount' => $validated['payment_status'] === 'partial'
                    ? $validated['partial_paid_amount'] : null,
                'total_order_amount'  => $totalAmount,
                'grand_total'         => $totalAmount,
                'status'              => 1,
            ]);

            $order->items()->createMany($items);

            if (! $isRetail && (float) ($validated['credit_amount'] ?? 0) > 0) {
                app(\App\Services\DealerCreditService::class)->reserveForOrder($order, (float) $validated['credit_amount']);
            }

            return $order;
        });

        return redirect()->route('order.index')
            ->with('success', 'Order created successfully. Order ID: ' . $order->unique_order_id)
            ->with('toast_duration', 12000);
    }

    /**
     * Starting at the requested Order ID (ORD/2026-27/0085), return the first
     * ID that is not already used (soft-deleted orders count as used).
     * Falls back to the original value if it does not match the pattern.
     */
    private function nextAvailableOrderId(string $requested): string
    {
        if (!preg_match('/^(.*\/)(\d+)$/', $requested, $m)) {
            return $requested;
        }

        $prefix = $m[1];
        $width  = strlen($m[2]);
        $seq    = (int) $m[2];

        do {
            $candidate = $prefix . str_pad($seq++, $width, '0', STR_PAD_LEFT);
            $exists = OrderManagement::withTrashed()
                ->where('unique_order_id', $candidate)
                ->lockForUpdate()
                ->exists();
        } while ($exists);

        return $candidate;
    }

    /* ------------------------------------------------------------------ */
    /*  EDIT                                                                */
    /* ------------------------------------------------------------------ */
    public function edit(OrderManagement $order)
    {
        SalesScope::authorizeOrderAccess($order);

        $data['page_title'] = 'Edit - Soda/Order';
        $data['order']      = $order->load('items.product', 'items.dispatches');
        $data['brands']     = BrandManagement::activeForDropdown();
        $data['brokers']    = User::activeBrokersForDropdown();
        $data['products']   = Product::where('status', 1)->orderBy('name')->get();

        /* Pre-load dealers for the order's broker + brand so the dropdown
           is already populated when the edit page opens.                  */
        $data['dealers'] = DealerManagement::with(['user', 'city'])
            ->where('broker_id', $order->broker_id)
            ->forBrand((int) $order->brand_id)
            ->get();

        return view('order_management.edit', $data);
    }

    /* ------------------------------------------------------------------ */
    /*  UPDATE                                                              */
    /* ------------------------------------------------------------------ */
    public function update(Request $request, OrderManagement $order)
    {
        SalesScope::authorizeOrderAccess($order);

        $validated = $this->validateOrder($request, $order->id);
        $isRetail = $order->isRetail();
        if (! $isRetail) {
            $validated = SalesScope::enforceOrderAssignment($validated);
            SalesScope::authorizeDealerId($validated['dealer_id']);
        }

        /* ── Guard: broker / brand / dealer are immutable once any item is dispatched ── */
        $order->loadMissing(['items.dispatches']);
        $hasDispatches = $order->items->some(
            fn($item) => $item->dispatches->sum('no_of_bags') > 0
        );
        if ($hasDispatches) {
            $submittedMode = $validated['product_item_mode'] ?? null;
            $existingMode = $order->bookingMode();
            if (! $order->isRetail() && in_array($submittedMode, ['qty', 'kg'], true) && $existingMode !== 'mixed' && $submittedMode !== $existingMode) {
                return back()->withInput()->withErrors([
                    'product_item_mode' => 'Product Item cannot be changed — this order has dispatched product items.',
                ]);
            }
            if ($order->isRetail()) {
                if (trim((string) $request->input('party_name')) !== trim((string) $order->party_name)) {
                    return back()->withInput()->withErrors([
                        'party_name' => 'Party name cannot be changed — this order has dispatched product items.',
                    ]);
                }
            } else {
                if ($request->broker_id != $order->broker_id) {
                    return back()->withInput()->withErrors([
                        'broker_id' => 'Broker cannot be changed — this order has dispatched product items.',
                    ]);
                }
                if ($request->dealer_id != $order->dealer_id) {
                    return back()->withInput()->withErrors([
                        'dealer_id' => 'Dealer cannot be changed — this order has dispatched product items.',
                    ]);
                }
            }
            if ($request->brand_id != $order->brand_id) {
                return back()->withInput()->withErrors([
                    'brand_id' => 'Brand cannot be changed — this order has dispatched product items.',
                ]);
            }
            if (($validated['payment_type'] ?? $order->payment_type) !== $order->payment_type) {
                return back()->withInput()->withErrors([
                    'payment_type' => 'Payment Type cannot be changed — this order has dispatched product items.',
                ]);
            }
            $validated['payment_type'] = $order->payment_type;
        }

        /* IDs that currently exist in the DB for this order */
        $existingIds = $order->items()->pluck('id')->toArray();

        /* IDs submitted from the form (empty string = new row, skip those) */
        $submittedItemIds = collect($request->input('item_id', []))
            ->filter(fn($id) => $id !== '' && $id !== null)
            ->map(fn($id)    => (int) $id)
            ->toArray();

        /* Any existing ID not present in the submission was removed by the user */
        $toDelete = array_diff($existingIds, $submittedItemIds);

        /* Raw item_id[] array — positions match product_id[], qty[], price[] */
        $rawItemIds = $request->input('item_id', []);

        /* ── Pre-load existing items with dispatch totals ─────────────────
           Keyed by item ID so both guards below can look up any item in O(1)
           without hitting the database again.
        ──────────────────────────────────────────────────────────────────── */
        $existingItemsMap = OrderItem::whereIn('id', $existingIds)
            ->with(['dispatches', 'product'])
            ->get()
            ->keyBy('id');

        /* ── Guard 1: cannot remove an item that has been dispatched ──────
           Even partially dispatched items must stay so dispatch history
           remains intact.
        ──────────────────────────────────────────────────────────────────── */
        foreach ($toDelete as $deleteId) {
            $item = $existingItemsMap->get($deleteId);
            if (! $item) continue;

            $dispatched = (int) $item->dispatches->sum('no_of_bags');
            if ($dispatched > 0) {
                return back()
                    ->withInput()
                    ->withErrors([
                        'product_id' => 'Product "' . ($item->product?->name ?? 'Unknown')
                            . '" cannot be removed — it has already been dispatched ('
                            . $dispatched . ' ' . ProductUnit::dispatchedSuffix($item->product?->unit) . ').',
                    ]);
            }
        }

        /* ── Guard 3: cannot remove an item with a confirmed weekly report row ─ */
        foreach ($toDelete as $deleteId) {
            $item = $existingItemsMap->get($deleteId);
            if (! $item) continue;

            if ($this->weeklyReportService->orderItemHasConfirmedItems((int) $deleteId)) {
                return back()
                    ->withInput()
                    ->withErrors([
                        'product_id' => 'Product "' . ($item->product?->name ?? 'Unknown')
                            . '" cannot be removed — it has a confirmed Daily Dispatch row.',
                    ]);
            }
        }

        /* ── Guard 2: qty cannot fall below already-dispatched qty ────────
           Prevents making the ordered qty smaller than what has already
           been sent out, which would produce a negative pending balance.
        ──────────────────────────────────────────────────────────────────── */
        foreach ($validated['product_id'] as $i => $productId) {
            $itemId = isset($rawItemIds[$i]) && $rawItemIds[$i] !== ''
                ? (int) $rawItemIds[$i]
                : null;

            if (! $itemId) continue;   // new row — nothing dispatched yet

            $item       = $existingItemsMap->get($itemId);
            if (! $item) continue;

            $dispatched = (int) $item->dispatches->sum('no_of_bags');
            $newQty     = (int) $validated['qty'][$i];
            $newKg      = $this->nullableKg($validated['contract_qty_kg'][$i] ?? null);

            if ($item->usesKgContract() || $newKg !== null) {
                $kgService = app(\App\Services\KgContract::class);
                $sentKg = $kgService->dispatchedKg($item);
                if ($newKg === null && $sentKg > 0) {
                    return back()
                        ->withInput()
                        ->withErrors([
                            'contract_qty_kg' => 'Contract KG for "' . ($item->product?->name ?? 'item')
                                . '" cannot be removed after dispatch.',
                        ]);
                }
                if ($newKg !== null && $newKg + 0.009 < $sentKg) {
                    return back()
                        ->withInput()
                        ->withErrors([
                            'contract_qty_kg' => 'Contract KG for "' . ($item->product?->name ?? 'item')
                                . '" cannot be less than the already dispatched KG ('
                                . $kgService->formatKg($sentKg) . ').',
                        ]);
                }
            }

            if ($dispatched > 0 && $newQty < $dispatched && ! $item->usesKgContract()) {
                return back()
                    ->withInput()
                    ->withErrors([
                        'qty' => 'Quantity for "' . ($item->product?->name ?? 'item')
                            . '" cannot be less than the already dispatched quantity ('
                            . $dispatched . ' ' . ProductUnit::dispatchedSuffix($item->product?->unit) . ').',
                    ]);
            }
        }

        $totalAmount = 0;

        foreach ($validated['product_id'] as $i => $productId) {
            $qty    = (int)   $validated['qty'][$i];
            $price  = (float) $validated['price'][$i];
            $kg     = $isRetail ? null : $this->nullableKg($validated['contract_qty_kg'][$i] ?? null);
            $total  = app(\App\Services\KgContract::class)->lineAmount($qty, $price, $kg);
            $totalAmount += $total;

            $itemId = isset($rawItemIds[$i]) && $rawItemIds[$i] !== ''
                ? (int) $rawItemIds[$i]
                : null;

            if ($itemId && in_array($itemId, $existingIds)) {
                /* ── Update the existing order_item row ── */
                OrderItem::where('id', $itemId)->update([
                    'product_id'      => $productId,
                    'qty'             => $qty,
                    'contract_qty_kg' => $isRetail ? null : $this->nullableKg($validated['contract_qty_kg'][$i] ?? null),
                    'unit_price'      => $price,
                    'price_basis'     => $isRetail ? null : ($validated['price_basis'][$i] ?? null),
                    'total_price'     => $total,
                ]);
            } else {
                /* ── Insert a brand-new order_item row ── */
                $order->items()->create([
                    'product_id'      => $productId,
                    'qty'             => $qty,
                    'contract_qty_kg' => $isRetail ? null : $this->nullableKg($validated['contract_qty_kg'][$i] ?? null),
                    'unit_price'      => $price,
                    'price_basis'     => $isRetail ? null : ($validated['price_basis'][$i] ?? null),
                    'total_price'     => $total,
                ]);
            }
        }

        /* Soft-delete weekly-report rows, then soft-delete removed order lines */
        if (! empty($toDelete)) {
            $this->weeklyReportService->deleteItemsForOrderItems(array_values($toDelete));
            $order->items()->whereIn('id', $toDelete)->delete();
        }

        $order->update([
            'unique_order_id'     => $validated['unique_order_id'],
            'order_type'          => $isRetail ? OrderManagement::TYPE_RETAIL : OrderManagement::TYPE_SODA,
            'broker_id'           => $isRetail ? null : $validated['broker_id'],
            'brand_id'            => $validated['brand_id'],
            'dealer_id'           => $isRetail ? null : $validated['dealer_id'],
            'party_name'          => $isRetail ? $validated['party_name'] : null,
            'order_date'          => $validated['order_date'],
            'delivery_address'    => $isRetail ? null : $validated['delivery_address'],
            'note'                => $isRetail ? ($validated['note'] ?? null) : null,
            'payment_status'      => $validated['payment_status'],
            'payment_type'        => $validated['payment_type'],
            'partial_paid_amount' => $validated['payment_status'] === 'partial'
                ? $validated['partial_paid_amount'] : null,
            'total_order_amount'  => $totalAmount,
            'grand_total'         => $totalAmount,
        ]);

        return redirect()->route('order.index')
            ->with('success', 'Order updated successfully.');
    }

    /* ------------------------------------------------------------------ */
    /*  DELETE ELIGIBILITY CHECK  (AJAX)                                    */
    /* ------------------------------------------------------------------ */
    public function deleteCheck(OrderManagement $order)
    {
        SalesScope::authorizeOrderAccess($order);

        $order->load(['items.dispatches', 'items.product']);

        $dispatchedItems = $order->items
            ->filter(fn($item) => $item->dispatches->sum('no_of_bags') > 0)
            ->map(function ($item) {
                $dispatched = (int) $item->dispatches->sum('no_of_bags');
                $lastDate   = $item->dispatches
                    ->sortByDesc('dispatch_date')
                    ->first()?->dispatch_date?->format('d M Y') ?? '—';
                return [
                    'product_name'   => ($item->product?->name ?? '—').\App\Support\SodaOrderPriceBasis::suffix($item),
                    'ordered_qty'    => (int) $item->qty,
                    'dispatched_qty' => $dispatched,
                    'remaining_qty'  => max(0, (int) $item->qty - $dispatched),
                    'last_dispatch'  => $lastDate,
                ];
            })
            ->values();

        $hasDailyDispatch = $this->weeklyReportService->orderHasLiveItems((int) $order->id);

        return response()->json([
            'can_delete'             => $dispatchedItems->isEmpty() && ! $hasDailyDispatch,
            'dispatched_items'       => $dispatchedItems,
            'has_daily_dispatch'     => $hasDailyDispatch,
            'has_confirmed_weekly'   => $this->weeklyReportService->orderHasConfirmedItems((int) $order->id),
        ]);
    }

    /* ------------------------------------------------------------------ */
    /*  DESTROY                                                             */
    /* ------------------------------------------------------------------ */
    public function destroy(OrderManagement $order)
    {
        SalesScope::authorizeOrderAccess($order);

        /* Server-side safety guard — block if any item was dispatched */
        $order->load(['items.dispatches']);
        $hasDispatched = $order->items->some(
            fn($item) => $item->dispatches->sum('no_of_bags') > 0
        );
        if ($hasDispatched) {
            return redirect()->route('order.index')
                ->with('error', 'This order cannot be deleted because it has dispatched product items.');
        }

        if ($this->weeklyReportService->orderHasLiveItems((int) $order->id)) {
            return redirect()->route('order.index')
                ->with('error', 'This order cannot be deleted because it has Daily Dispatch rows.');
        }

        DB::transaction(function () use ($order) {
            $this->weeklyReportService->deleteItemsForOrder((int) $order->id);
            $order->items()->delete();
            $order->delete();
        });

        return redirect()->route('order.index')
            ->with('success', 'Order deleted successfully.');
    }

    /* ------------------------------------------------------------------ */
    /*  LAST ITEM PRICE (AJAX)                                              */
    /* ------------------------------------------------------------------ */
    public function lastItemPrice(Request $request)
    {
        $dealerId  = $request->input('dealer_id');
        $productId = $request->input('product_id');

        if (!$dealerId || !$productId) {
            return response()->json(['price' => null]);
        }

        SalesScope::authorizeDealerId($dealerId);

        $lastItem = OrderItem::whereHas('order', function ($q) use ($dealerId) {
            SalesScope::scopeOrders($q);
            $q->where('dealer_id', $dealerId);
        })
            ->where('product_id', $productId)
            ->latest()
            ->first();

        return response()->json([
            'price' => $lastItem ? number_format((float) $lastItem->unit_price, 2) : null,
        ]);
    }

    /* ------------------------------------------------------------------ */
    /*  BULK DELETE                                                         */
    /* ------------------------------------------------------------------ */
    public function bulkDelete(Request $request)
    {
        $ids = $request->ids;
        if (empty($ids)) {
            return response()->json(['message' => 'No records selected.'], 400);
        }

        $orders = SalesScope::scopeOrders(
            OrderManagement::whereIn('id', $ids)->with(['items.dispatches'])
        )->get();

        /* Block if any selected order has dispatched items */
        $dispatchedBlocked = $orders
            ->filter(fn ($o) => $o->items->some(fn ($item) => $item->dispatches->sum('no_of_bags') > 0))
            ->pluck('unique_order_id')
            ->all();

        if (! empty($dispatchedBlocked)) {
            return response()->json([
                'blocked'        => true,
                'blocked_orders' => $dispatchedBlocked,
                'message'        => 'Cannot delete: the following order(s) have dispatched items — '
                    . implode(', ', $dispatchedBlocked) . '.',
            ], 422);
        }

        $weeklyBlocked = $orders
            ->filter(fn ($o) => $this->weeklyReportService->orderHasLiveItems((int) $o->id))
            ->pluck('unique_order_id')
            ->all();

        if (! empty($weeklyBlocked)) {
            return response()->json([
                'blocked'        => true,
                'blocked_orders' => $weeklyBlocked,
                'message'        => 'Cannot delete: the following order(s) have Daily Dispatch rows — '
                    . implode(', ', $weeklyBlocked) . '.',
            ], 422);
        }

        DB::transaction(function () use ($orders) {
            foreach ($orders as $order) {
                $this->weeklyReportService->deleteItemsForOrder((int) $order->id);
                $order->items()->delete();
                $order->delete();
            }
        });

        return response()->json(['message' => 'Selected orders deleted successfully.']);
    }

    /* ------------------------------------------------------------------ */
    /*  SEQUENTIAL DISPATCH ELIGIBILITY CHECK  (AJAX)                       */
    /* ------------------------------------------------------------------ */
    /**
     * Returns JSON indicating whether the given order can be dispatched next.
     * An order is eligible only when every earlier order for the same dealer
     * (ordered by id ASC, i.e. creation order) is fully dispatched.
     *
     * Response shape:
     *   { eligible: true }
     *   { eligible: false, blocking_order: { unique_order_id, order_date,
     *                                         history_url, pending_items[] } }
     */
    public function checkDispatchEligibility(OrderManagement $order): \Illuminate\Http\JsonResponse
    {
        SalesScope::authorizeOrderAccess($order);

        // Sequential dispatch is disabled. Uncomment to block a newer order until
        // every older order for the same dealer is fully dispatched.
        // $blockingOrder = app(SequentialDispatchService::class)->findBlockingOrderFor($order);
        //
        // if (! $blockingOrder) {
        //     return response()->json(['eligible' => true]);
        // }
        //
        // $pendingItems = $blockingOrder->items
        //     ->map(function ($item) {
        //         $dispatched = (int) $item->dispatches->sum('no_of_bags');
        //         $pending    = max(0, (int) $item->qty - $dispatched);
        //         return [
        //             'product_name'   => $item->product?->name ?? '—',
        //             'ordered_qty'    => (int) $item->qty,
        //             'dispatched_qty' => $dispatched,
        //             'pending_qty'    => $pending,
        //         ];
        //     })
        //     ->filter(fn($i) => $i['pending_qty'] > 0)
        //     ->values();
        //
        // return response()->json([
        //     'eligible'       => false,
        //     'blocking_order' => [
        //         'unique_order_id' => $blockingOrder->unique_order_id,
        //         'order_date'      => $blockingOrder->order_date?->format('d M Y') ?? '—',
        //         'history_url'     => route('dispatch.orderHistory', $blockingOrder->id),
        //         'pending_items'   => $pendingItems,
        //     ],
        // ]);

        return response()->json(['eligible' => true]);
    }

    /* ------------------------------------------------------------------ */
    /*  SHARED VALIDATION                                                   */
    /* ------------------------------------------------------------------ */
    private function validateOrder(Request $request, ?int $ignoreId = null): array
    {
        /* On create the ID may already be taken by another user; store()
           resolves the next free one, so uniqueness is only enforced on update. */
        $uniqueRule = $ignoreId
            ? "required|string|unique:order_management,unique_order_id,$ignoreId"
            : 'required|string';

        if (! $request->filled('order_type')) {
            $request->merge(['order_type' => OrderManagement::TYPE_SODA]);
        }
        $type = $request->input('order_type', OrderManagement::TYPE_SODA);
        if ($ignoreId) {
            $existing = OrderManagement::query()->find($ignoreId);
            $type = $existing?->order_type ?: OrderManagement::TYPE_SODA;
            $request->merge(['order_type' => $type]);
        }
        if (! in_array($type, [OrderManagement::TYPE_SODA, OrderManagement::TYPE_RETAIL], true)) {
            $type = OrderManagement::TYPE_SODA;
        }
        if ($type === OrderManagement::TYPE_RETAIL && ! SalesScope::hasGlobalAccess()) {
            abort(403, 'Retail orders are available to admin and staff only.');
        }

        $rules = [
            'order_type'          => 'required|in:soda,retail',
            'unique_order_id'     => $uniqueRule,
            'brand_id'            => ActiveDropdownValidation::brandId(),
            'order_date'          => 'required|date',
            'payment_status'      => 'required|in:unpaid,paid,partial',
            'credit_amount'       => 'nullable|numeric|min:0',
            'payment_type'        => 'required|in:cash,credit',
            'partial_paid_amount' => 'nullable|numeric|min:0|required_if:payment_status,partial',
            'product_id'          => $type === OrderManagement::TYPE_RETAIL
                ? 'required|array|size:1'
                : 'required|array|min:1',
            'product_id.*'        => 'required|exists:products,id',
            'qty'                 => 'required|array|min:1',
            'qty.*'               => 'nullable|integer|min:0',
            'contract_qty_kg'     => 'nullable|array',
            'contract_qty_kg.*'   => 'nullable|numeric|min:0',
            'product_item_mode'   => 'nullable|in:qty,kg',
            'price'               => 'required|array|min:1',
            'price.*'             => 'required|numeric|min:0',
            'price_basis'         => 'nullable|array',
            'price_basis.*'       => 'nullable|string|max:20',
        ];

        if ($type === OrderManagement::TYPE_RETAIL) {
            $rules['party_name'] = 'required|string|max:255';
            $rules['note'] = 'nullable|string|max:2000';
        } else {
            $rules['broker_id'] = ActiveDropdownValidation::brokerId();
            $rules['dealer_id'] = 'required|exists:dealer_management,id';
            $rules['delivery_address'] = 'required|string';
        }

        $validated = $request->validate($rules, [
            'broker_id.required'              => 'Please select a broker.',
            'brand_id.required'               => 'Please select a brand.',
            'dealer_id.required'              => 'Please select a dealer.',
            'order_date.required'             => 'Please select an order date.',
            'delivery_address.required'       => 'Delivery address is required.',
            'payment_status.required'         => 'Please select a payment status.',
            'payment_type.required'           => 'Please select a payment type.',
            'payment_type.in'                 => 'Payment type must be Cash or Credit.',
            'partial_paid_amount.required_if' => 'Please enter the paid amount.',
            'party_name.required'             => 'Party name is required.',
            'product_id.required'             => 'At least one product is required.',
            'product_id.size'                 => 'A retail order can have only one product.',
            'product_id.*.required'           => 'Please select a product.',
            'qty.*.required'                  => 'Quantity is required.',
            'qty.*.min'                       => 'Quantity must be at least 1.',
            'price.*.required'                => 'Unit price is required.',
            'price.*.min'                     => 'Unit price cannot be negative.',
        ]);

        $lineKg = [];
        $lineQty = [];
        foreach ($validated['product_id'] as $i => $productId) {
            $lineKg[$i] = $type === OrderManagement::TYPE_RETAIL ? null : $this->nullableKg($validated['contract_qty_kg'][$i] ?? null);
            $lineQty[$i] = (int) ($validated['qty'][$i] ?? 0);
        }

        $mode = $type === OrderManagement::TYPE_RETAIL
            ? 'qty'
            : $this->resolveBookingMode($request, $lineKg, $ignoreId);

        foreach ($validated['product_id'] as $i => $productId) {
            $kg = $lineKg[$i];
            $qty = $lineQty[$i];

            if ($mode === 'kg') {
                if ($kg === null) {
                    throw ValidationException::withMessages([
                        'contract_qty_kg.'.$i => 'Contract KG must be greater than 0.',
                    ]);
                }
                $qty = 0;
            } elseif ($mode === 'qty') {
                if ($kg !== null) {
                    throw ValidationException::withMessages([
                        'product_item_mode' => 'This order is booked in QTY. Leave Contract KG blank on every product.',
                    ]);
                }
                if ($qty < 1) {
                    throw ValidationException::withMessages([
                        'qty.'.$i => 'Quantity must be at least 1.',
                    ]);
                }
            } elseif ($kg === null && $qty < 1) {
                throw ValidationException::withMessages([
                    'qty.'.$i => 'Quantity must be at least 1.',
                ]);
            }

            $basis = null;
            if ($kg !== null) {
                $basis = SodaOrderPriceBasis::normalize($validated['price_basis'][$i] ?? null);
                if ($basis === null) {
                    throw ValidationException::withMessages([
                        'price_basis.'.$i => 'Select Price Basis for this Contract KG product.',
                    ]);
                }
            }

            $validated['qty'][$i] = $qty;
            $validated['contract_qty_kg'][$i] = $kg;
            $validated['price_basis'][$i] = $basis;
        }

        $validated['product_item_mode'] = $mode;

        return $validated;
    }

    /**
     * @param  array<int, float|null>  $lineKg
     */
    private function resolveBookingMode(Request $request, array $lineKg, ?int $ignoreId): string
    {
        $submitted = $request->input('product_item_mode');
        $hasKg = collect($lineKg)->contains(fn ($kg) => $kg !== null);
        $hasQty = collect($lineKg)->contains(fn ($kg) => $kg === null);
        $inferred = $hasKg && $hasQty ? 'mixed' : ($hasKg ? 'kg' : 'qty');

        $existingMixed = false;
        if ($ignoreId) {
            $existing = OrderManagement::query()->with('items')->find($ignoreId);
            $existingMixed = $existing?->bookingMode() === 'mixed';
        }

        if (in_array($submitted, ['qty', 'kg'], true)) {
            if ($inferred !== $submitted && ! ($existingMixed && $inferred === 'mixed')) {
                throw ValidationException::withMessages([
                    'product_item_mode' => 'Every product on this order must use the selected Product Item option.',
                ]);
            }

            return $submitted;
        }

        if ($inferred === 'mixed' && ! $existingMixed) {
            throw ValidationException::withMessages([
                'product_item_mode' => 'A soda order must use either QTY or Contract KG for every product.',
            ]);
        }

        return $inferred === 'mixed' ? 'mixed' : $inferred;
    }

    private function nullableKg(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        $kg = round((float) $value, 2);

        return $kg > 0 ? $kg : null;
    }

    public function export(Request $request)
    {
        $query = $this->scopedOrderQuery($request, true);
        if ((clone $query)->count() === 0) {
            return redirect()->back()->with('error', 'No records found to export for the current filters.');
        }

        $productIds = $this->activeProductFilterIds($request);

        return Excel::download(
            new SodaOrderExport($this->bagSummary(clone $query, $productIds), $this->ordersForExport($query), $this->exportTitle($request, false), $productIds),
            $this->exportBasename($request, false) . '.xlsx'
        );
    }

    public function exportPdf(Request $request)
    {
        $query = $this->scopedOrderQuery($request, true);
        if ((clone $query)->count() === 0) {
            return redirect()->back()->with('error', 'No records found to export for the current filters.');
        }

        $productIds = $this->activeProductFilterIds($request);

        return $this->downloadOrderPdf(
            $this->bagSummary(clone $query, $productIds),
            $this->ordersForExport($query),
            $this->exportTitle($request, false),
            $this->exportBasename($request, false) . '.pdf',
            $productIds
        );
    }

    public function exportFull(Request $request)
    {
        $query = $this->scopedOrderQuery($request, false);

        return Excel::download(
            new SodaOrderExport($this->bagSummary(clone $query), $this->ordersForExport($query), $this->exportTitle($request, true)),
            $this->exportBasename($request, true) . '.xlsx'
        );
    }

    public function exportFullPdf(Request $request)
    {
        $query = $this->scopedOrderQuery($request, false);

        return $this->downloadOrderPdf(
            $this->bagSummary(clone $query),
            $this->ordersForExport($query),
            $this->exportTitle($request, true),
            $this->exportBasename($request, true) . '.pdf'
        );
    }

    private function exportTitle(Request $request, bool $full): string
    {
        $name = match ($request->input('order_type')) {
            OrderManagement::TYPE_RETAIL => 'Retail Order',
            OrderManagement::TYPE_SODA => 'Soda Order',
            default => 'Soda/Order',
        };

        return $full ? $name . ' Full Export' : $name . ' Export';
    }

    private function exportBasename(Request $request, bool $full): string
    {
        $prefix = $request->input('order_type') === OrderManagement::TYPE_RETAIL
            ? 'retail-orders'
            : 'soda-orders';

        return $prefix . ($full ? '-full-' : '-') . now()->format('Y-m-d');
    }

    /**
     * @param  array{ordered: int, dispatched: int, pending: int}  $summary
     * @param  \Illuminate\Support\Collection<int, OrderManagement>  $orders
     */
    private function downloadOrderPdf($summary, $orders, string $title, string $filename, array $productIds = [])
    {
        ini_set('memory_limit', '102400M');
        $simple = SodaOrderExportRows::simple($summary, $orders, $productIds);
        $orderCount = $orders->count();
        $orders->each(fn ($order) => $order->unsetRelations());

        return Pdf::loadView('order_management.pdf_export', [
            'title' => $title,
            'headings' => SodaOrderExportRows::simpleHeadings(),
            'lines' => $simple['lines'],
            'summary' => $simple['summary'],
            'retail' => $simple['retail'],
            'soda' => $simple['soda'],
            'orderCount' => $orderCount,
        ])->setPaper('a4', 'landscape')->download($filename);
    }

    /**
     * @param  Builder<OrderManagement>  $query
     * @return \Illuminate\Support\Collection<int, OrderManagement>
     */
    private function ordersForExport(Builder $query)
    {
        return $query
            ->with([
                'broker',
                'brand',
                'dealer.user',
                'dealer.city',
                'items.product',
                'items.dispatches',
                'dispatches.orderItem.product',
                'dispatches.product',
                'dispatches.transporter',
                'dispatches.trip',
                'creditAllocation',
                'creditNotes' => fn ($notes) => $notes->forDisplay(),
            ])
            ->orderByDesc('order_management.id')
            ->get();
    }

    /**
     * @return Builder<OrderManagement>
     */
    private function scopedOrderQuery(Request $request, bool $applyListFilters): Builder
    {
        $query = OrderManagement::query();
        SalesScope::scopeOrders($query);
        $this->applyOrderTypeFilter($query, $request);

        if (! $applyListFilters) {
            return $query;
        }

        SalesScope::applyBrandFilter($query, $request->input('brand_id'));
        SalesScope::applyDealerFilter($query, $request->input('dealer_id'));
        if (SalesScope::showBrokerFilter() && $request->has('broker_id') && $request->broker_id !== 'all') {
            $brokerId = (int) $request->broker_id;
            if (User::isActiveBroker($brokerId)) {
                $query->where('broker_id', $brokerId);
            }
        }

        $query = $this->applyOrderIndexFilters($query, $request);

        return $this->applyOrderSearch($query, $request);
    }

    /**
     * One search for the listing, tab counts, cards and exports.
     * Every word must match the order ID, party name or payment status.
     *
     * @param  Builder<OrderManagement>  $query
     * @return Builder<OrderManagement>
     */
    private function applyOrderSearch(Builder $query, Request $request): Builder
    {
        // Exports send plain text. The listing table sends search[value].
        $search = $request->input('search');
        if (is_array($search)) {
            $search = $search['value'] ?? '';
        }
        if (! is_string($search)) {
            return $query;
        }

        foreach (preg_split('/\s+/', $search, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $query->where(function (Builder $inner) use ($word) {
                $inner->where('unique_order_id', 'like', '%' . $word . '%')
                    ->orWhere('party_name', 'like', '%' . $word . '%')
                    // Starts with, so "paid" does not also find "unpaid".
                    ->orWhere('payment_status', 'like', $word . '%');
            });
        }

        return $query;
    }

    /**
     * @param  Builder<OrderManagement>  $query
     * @return Builder<OrderManagement>
     */
    private function applyOrderIndexFilters(Builder $query, Request $request): Builder
    {
        $hasDateFilter = $request->filled('date_from') || $request->filled('date_to');

        if (! $hasDateFilter) {
            $query = FinancialYear::applyDefaultListingFilter(
                $query,
                OrderManagement::pendingPaymentStatuses(),
                'payment_status',
                'order_date'
            );
        }

        if ($request->filled('date_from')) {
            $query->where('order_date', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->where('order_date', '<=', $request->date_to);
        }

        $status = $request->input('payment_status');
        if (in_array($status, ['unpaid', 'paid', 'partial'], true)) {
            $query->where('payment_status', $status);
        }

        $productIds = $this->activeProductFilterIds($request);
        if ($productIds) {
            $query->whereHas('items', fn (Builder $items) => $items->whereIn('product_id', $productIds));
        }

        return $query;
    }

    /**
     * @param  Builder<OrderManagement>  $query
     */
    private function applyOrderTypeFilter(Builder $query, Request $request): void
    {
        $type = $request->input('order_type');
        if (! in_array($type, [OrderManagement::TYPE_SODA, OrderManagement::TYPE_RETAIL], true)) {
            return;
        }

        if ($type === OrderManagement::TYPE_RETAIL && ! SalesScope::hasGlobalAccess()) {
            abort(403, 'Retail orders are available to admin and staff only.');
        }

        $query->where('order_type', $type);
    }

    /**
     * Selected active products, sent as "3" or "3,7". Empty means every product.
     *
     * @return list<int>
     */
    private function activeProductFilterIds(Request $request): array
    {
        $value = $request->input('product_id');
        if (! is_scalar($value)) {
            return [];
        }

        $ids = array_filter(array_map('intval', explode(',', (string) $value)));
        if ($ids === []) {
            return [];
        }

        return Product::query()->where('status', 1)->whereKey($ids)->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Orders in each listing tab for the current filters and search.
     *
     * @param  Builder<OrderManagement>  $orders
     * @return array{active: int, completed: int}
     */
    private function listCounts(Builder $orders): array
    {
        return [
            'active' => (clone $orders)->notCompleted()->count(),
            'completed' => (clone $orders)->completed()->count(),
        ];
    }

    /**
     * Bag totals for every order matching the current list filters, not just the current page.
     *
     * @param  Builder<OrderManagement>  $orders
     * @return array{ordered: int, dispatched: int, pending: int}
     */
    private function bagSummary(Builder $orders, array $productIds = []): array
    {
        $orderIds = fn () => (clone $orders)->reorder()->select('order_management.id');

        $qtyItems = fn () => OrderItem::query()
            ->whereIn('order_id', $orderIds())
            ->when($productIds, fn (Builder $items) => $items->whereIn('product_id', $productIds))
            ->where(function (Builder $items) {
                $items->whereNull('contract_qty_kg')
                    ->orWhere('contract_qty_kg', '<=', 0);
            });

        $ordered = (int) $qtyItems()->sum('qty');

        $itemIds = $qtyItems()->select('order_items.id');

        $dispatched = (int) DispatchManagement::query()
            ->whereIn('order_item_id', $itemIds)
            ->sum('no_of_bags');
        $returned = (int) \App\Models\CreditNote::query()
            ->whereIn('order_item_id', $qtyItems()->select('order_items.id'))
            ->sum('bags');
        $dispatched = max(0, $dispatched - $returned);

        $clamp = DB::connection()->getDriverName() === 'sqlite' ? 'MAX' : 'GREATEST';

        $pendingRow = $qtyItems()
            ->selectRaw("COALESCE(SUM({$clamp}(0, qty - COALESCE((
                SELECT SUM(dm.no_of_bags)
                FROM dispatch_management dm
                WHERE dm.order_item_id = order_items.id
                  AND dm.deleted_at IS NULL
            ), 0) + COALESCE((
                SELECT SUM(cn.bags)
                FROM credit_notes cn
                WHERE cn.order_item_id = order_items.id
            ), 0))), 0) as pending")
            ->first();

        return [
            'ordered'    => $ordered,
            'dispatched' => $dispatched,
            'pending'    => (int) ($pendingRow->pending ?? 0),
        ];
    }

    /**
     * Contract KG totals for every order matching the current list filters.
     * QTY lines stay on the bag cards.
     *
     * @param  Builder<OrderManagement>  $orders
     * @return array{ordered: float, dispatched: float, pending: float}
     */
    private function kgSummary(Builder $orders, array $productIds = []): array
    {
        $orderIds = fn () => (clone $orders)->reorder()->select('order_management.id');

        $kgItems = fn () => OrderItem::query()
            ->whereIn('order_id', $orderIds())
            ->when($productIds, fn (Builder $items) => $items->whereIn('product_id', $productIds))
            ->where('contract_qty_kg', '>', 0);

        $ordered = round((float) $kgItems()->sum('contract_qty_kg'), 2);
        $itemIds = $kgItems()->select('order_items.id');

        $dispatched = round((float) DispatchManagement::query()
            ->whereIn('order_item_id', $itemIds)
            ->sum('dispatch_kg'), 2);

        $returned = round((float) DB::table('credit_notes')
            ->join('dispatch_management', function ($join) {
                $join->on('dispatch_management.id', '=', 'credit_notes.dispatch_id')
                    ->whereNull('dispatch_management.deleted_at');
            })
            ->whereIn('credit_notes.order_item_id', $kgItems()->select('order_items.id'))
            ->where('dispatch_management.dispatch_kg', '>', 0)
            ->where('dispatch_management.bag_kg', '>', 0)
            ->selectRaw('COALESCE(SUM(credit_notes.bags * dispatch_management.bag_kg), 0) as returned_kg')
            ->value('returned_kg'), 2);

        $dispatched = max(0, round($dispatched - $returned, 2));

        $clamp = DB::connection()->getDriverName() === 'sqlite' ? 'MAX' : 'GREATEST';

        $pendingRow = $kgItems()
            ->selectRaw("COALESCE(SUM({$clamp}(0, contract_qty_kg - COALESCE((
                SELECT SUM(dm.dispatch_kg)
                FROM dispatch_management dm
                WHERE dm.order_item_id = order_items.id
                  AND dm.deleted_at IS NULL
            ), 0) + COALESCE((
                SELECT SUM(cn.bags * dm.bag_kg)
                FROM credit_notes cn
                INNER JOIN dispatch_management dm ON dm.id = cn.dispatch_id AND dm.deleted_at IS NULL
                WHERE cn.order_item_id = order_items.id
                  AND dm.dispatch_kg > 0
                  AND dm.bag_kg > 0
            ), 0))), 0) as pending")
            ->first();

        return [
            'ordered'    => $ordered,
            'dispatched' => $dispatched,
            'pending'    => round((float) ($pendingRow->pending ?? 0), 2),
        ];
    }
}
