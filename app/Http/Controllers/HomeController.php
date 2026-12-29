<?php

namespace App\Http\Controllers;

use App\Exports\DailyReportExport;
use App\Exports\RawMaterialDailySummaryExport;
use App\Models\BrandManagement;
use App\Models\DealerManagement;
use App\Models\DispatchManagement;
use App\Models\OrderManagement;
use App\Models\Product;
use App\Models\RawMaterial;
use App\Models\RawMaterialOrder;
use App\Models\RawMaterialReceive;
use App\Models\User;
use App\Models\WeeklyReport;
use App\Services\RawMaterial\RawMaterialDailySummaryService;
use App\Services\RawMaterialCacheService;
use App\Services\SalesDailySheetsService;
use App\Services\SequentialDispatchService;
use App\Services\WeeklyReportService;
use App\Support\ProductUnit;
use App\Support\SalesScope;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Yajra\DataTables\DataTables;

class HomeController extends Controller
{
    private const DASHBOARD_RECENT_LIMIT = 10;

    public function __construct(
        protected RawMaterialDailySummaryService $rawMaterialDailySummaryService,
        protected SalesDailySheetsService $salesDailySheetsService,
        protected SequentialDispatchService $sequentialDispatch,
        protected WeeklyReportService $weeklyReportService,
    ) {}

    /* ------------------------------------------------------------------ */
    /*  DASHBOARD                                                         */
    /* ------------------------------------------------------------------ */
    public function dashboard(Request $request)
    {
        $loginUser = $request->user();

        $data['login_user'] = $loginUser;
        $data['role']       = $loginUser->roles->first()->name ?? '';
        $data['user_name']  = $loginUser->name;
        $data['page_title'] = ucfirst($data['role']) . ' Dashboard';

        $data['total_dealers'] = DealerManagement::whereHas('user', function ($q) {
            $q->where('status', 1);
        })->count();

        $data['total_broker'] = User::whereHas('roles', function ($q) {
            $q->where('name', 'broker');
        })->count();

        $data['total_soda_order'] = SalesScope::scopeOrders(OrderManagement::query())->count();
        $data['total_dispatch_order'] = SalesScope::scopeDispatches(DispatchManagement::query())->count();
        $data['total_raw_materials'] = RawMaterial::count();
        $data['total_raw_material_orders'] = RawMaterialOrder::count();

        $data['transporters'] = $loginUser->can('add-dispatch')
            ? User::whereHas('roles', fn ($q) => $q->where('name', 'transporter'))->orderBy('name')->get(['id', 'name'])
            : collect();

        $data['rm_daily_summary'] = null;
        $data['rm_summary_materials'] = collect();
        $data['rm_material_filter'] = 'all';
        $data['rm_date_from'] = null;
        $data['rm_date_to'] = null;
        $data['today_weekly_report'] = null;
        $data['wr_filters'] = null;
        $data['wr_days'] = [];
        $data['wr_transporters'] = collect();
        $data['wr_dealers'] = collect();

        if ($loginUser->can('view-weekly-report')) {
            $wrFilters = $this->weeklyReportService->resolveWorkspaceFilters(
                $request->input('wr_date', now()->toDateString()),
                $request->input('wr_date_from'),
                $request->input('wr_date_to'),
            );

            try {
                $autoCreate = $loginUser->can('add-weekly-report');
                $data['wr_days'] = $this->weeklyReportService->workspaceDays(
                    $wrFilters,
                    $autoCreate,
                    WeeklyReportService::MAX_DASHBOARD_DAYS,
                );
                $data['wr_filters'] = $wrFilters;
            } catch (\Illuminate\Validation\ValidationException $e) {
                $data['wr_filter_error'] = collect($e->errors())->flatten()->first();
                $wrFilters = $this->weeklyReportService->resolveWorkspaceFilters(now()->toDateString(), null, null);
                $data['wr_days'] = $this->weeklyReportService->workspaceDays(
                    $wrFilters,
                    $loginUser->can('add-weekly-report'),
                    WeeklyReportService::MAX_DASHBOARD_DAYS,
                );
                $data['wr_filters'] = $wrFilters;
            }

            $data['wr_transporters'] = User::whereHas('roles', fn ($q) => $q->where('name', 'transporter'))
                ->where('status', 1)
                ->orderBy('name')
                ->get(['id', 'name', 'phone_no']);

            $data['wr_dealers'] = SalesScope::filterableDealers();
            $data['allowRetail'] = SalesScope::hasGlobalAccess();
            $data['brands'] = BrandManagement::activeForDropdown();
            $data['products'] = Product::query()
                ->where('status', 1)
                ->orderBy('name')
                ->get(['id', 'name', 'unit', 'brand_id', 'price']);

            $data['today_weekly_report'] = collect($data['wr_days'])
                ->first(fn (array $day) => $day['date']->isToday())['report'] ?? null;
        }

        if ($loginUser->can('raw-material-daily-summary')) {
            $filters = $this->dailySummaryFilters($request);
            $data['rm_summary_materials'] = $this->rawMaterialDailySummaryService->build(
                null,
                null,
                null
            )['materials'];
            $data['rm_material_filter'] = $filters['material_filter'];
            $data['rm_date_from'] = $filters['date_from'];
            $data['rm_date_to'] = $filters['date_to'];
            $data['rm_daily_summary'] = [
                'summary_date' => now()->startOfDay(),
            ];
        }

        return view('dashboard', $data);
    }

    public function dataDealers(Request $request)
    {
        abort_unless($request->user()->can('recent-dealers'), 403);

        $canEdit = $request->user()->can('edit-dealer');

        $dealers = DealerManagement::with(['user', 'city'])
            ->whereHas('user', fn ($q) => $q->where('status', 1))
            ->orderByDesc('id')
            ->limit(self::DASHBOARD_RECENT_LIMIT)
            ->get();

        return DataTables::of($dealers)
            ->addIndexColumn()
            ->addColumn('dealer_name', function ($row) use ($canEdit) {
                $name = e($row->user?->name ?? '—');

                return $canEdit
                    ? '<a href="' . route('dealer.edit', $row->id) . '">' . $name . '</a>'
                    : $name;
            })
            ->addColumn('city_name', fn ($row) => e($row->city?->city_name ?? '—'))
            ->rawColumns(['dealer_name'])
            ->make(true);
    }

    public function dataSodaOrders(Request $request)
    {
        abort_unless($request->user()->can('recent-soda-orders'), 403);

        $canEdit = $request->user()->can('edit-order');

        $orders = SalesScope::scopeOrders(
            OrderManagement::with(['dealer.user'])->latest()
        )
            ->limit(self::DASHBOARD_RECENT_LIMIT)
            ->get();

        return DataTables::of($orders)
            ->addIndexColumn()
            ->addColumn('order_ref', function ($row) use ($canEdit) {
                $id = e(($row->unique_order_id ?? '—') . ' · ' . $row->orderTypeLabel());

                return $canEdit
                    ? '<a href="' . route('order.edit', $row->id) . '" class="text-info">' . $id . '</a>'
                    : '<span class="text-info">' . $id . '</span>';
            })
            ->addColumn('dealer_name', function ($row) use ($canEdit) {
                $name = e($row->partyLabel());

                return $canEdit
                    ? '<a href="' . route('order.edit', $row->id) . '">' . $name . '</a>'
                    : $name;
            })
            ->editColumn('order_date', fn ($row) => $row->order_date?->format('d M Y') ?? '—')
            ->addColumn('order_date_sort', fn ($row) => $row->order_date?->format('Y-m-d') ?? '')
            ->rawColumns(['order_ref', 'dealer_name'])
            ->make(true);
    }

    public function dataDispatches(Request $request)
    {
        abort_unless($request->user()->can('recent-dispatch-request'), 403);

        $canEdit = $request->user()->can('edit-dispatch');

        $dispatches = SalesScope::scopeDispatches(
            DispatchManagement::with(['product', 'order'])->latest()
        )
            ->limit(self::DASHBOARD_RECENT_LIMIT)
            ->get();

        return DataTables::of($dispatches)
            ->addIndexColumn()
            ->addColumn('product_info', function ($row) use ($canEdit) {
                $name = e($row->product?->name ?? '—');
                $qty = e(ProductUnit::formatWithUnit($row->no_of_bags, $row->product?->unit));

                if ($canEdit) {
                    return '<a href="' . route('dispatch.orderHistory', $row->order_id) . '">'
                        . $name . ' <small class="text-info">(' . $qty . ')</small></a>';
                }

                return $name . ' <small class="text-info">(' . $qty . ')</small>';
            })
            ->addColumn('order_ref', function ($row) use ($canEdit) {
                $id = e($row->order?->unique_order_id ?? '—');

                return $canEdit
                    ? '<a href="' . route('dispatch.orderHistory', $row->order_id) . '" class="text-info">' . $id . '</a>'
                    : '<span class="text-info">' . $id . '</span>';
            })
            ->editColumn('dispatch_date', fn ($row) => $row->dispatch_date?->format('d M Y') ?? '—')
            ->addColumn('dispatch_date_sort', fn ($row) => $row->dispatch_date?->format('Y-m-d') ?? '')
            ->rawColumns(['product_info', 'order_ref'])
            ->make(true);
    }

    public function dataRawMaterialOrders(Request $request)
    {
        abort_unless($request->user()->can('raw-material-orders'), 403);

        $canEdit = $request->user()->can('edit-raw-material-purchas-order');

        $orders = RawMaterialOrder::with(['supplierBroker', 'supplier'])
            ->latest()
            ->limit(self::DASHBOARD_RECENT_LIMIT)
            ->get();

        return DataTables::of($orders)
            ->addIndexColumn()
            ->addColumn('order_ref', function ($row) use ($canEdit) {
                $label = e($row->order_unique_id ?? '#' . $row->id);

                return $canEdit
                    ? '<a href="' . route('raw-material.order.show', $row->id) . '" class="text-info">' . $label . '</a>'
                    : $label;
            })
            ->addColumn('supplier_broker_name', fn ($row) => e($row->supplierBroker?->name ?? '—'))
            ->addColumn('supplier_name', fn ($row) => '<span class="fw-semibold">' . e($row->supplier?->name ?? '—') . '</span>')
            ->editColumn('order_date', fn ($row) => $row->order_date?->format('d M Y') ?? '—')
            ->addColumn('order_date_sort', fn ($row) => $row->order_date?->format('Y-m-d') ?? '')
            ->editColumn('total_qty', fn ($row) => rmQtyFormat($row->total_qty) . ' tons')
            ->addColumn('total_qty_sort', fn ($row) => (float) $row->total_qty)
            ->rawColumns(['order_ref', 'supplier_name'])
            ->make(true);
    }

    public function dataRawMaterialReceives(Request $request)
    {
        abort_unless($request->user()->can('raw-material-received-onroad'), 403);

        $canEdit = $request->user()->can('edit-raw-material-purchas-order');

        // One row for each received entry, with all its products.
        $receives = RawMaterialReceive::with(['entryLines.rawMaterial.category', 'entryLines.order'])
            ->whereIn('id', RawMaterialReceive::query()->where('status', 0)->toBase()
                ->selectRaw('MIN(id)')->groupByRaw('COALESCE(receive_group_id, id)'))
            ->latest()
            ->limit(self::DASHBOARD_RECENT_LIMIT)
            ->get();

        $joined = fn ($row, callable $value) => $row->entryLines->map($value)->filter()->unique()->implode(', ') ?: '—';

        return DataTables::of($receives)
            ->addIndexColumn()
            ->addColumn('order_ref', function ($row) use ($canEdit, $joined) {
                $label = e($joined($row, fn ($line) => $line->order?->order_unique_id ?? '#' . $line->id));

                return $canEdit
                    ? '<a href="' . route('raw-material.receive.edit', $row->id) . '" class="text-info">' . $label . '</a>'
                    : $label;
            })
            ->addColumn('supplier_order_id', fn ($row) => e($joined($row, fn ($line) => $line->order?->supplier_order_id)))
            ->addColumn('category_name', fn ($row) => '<span class="fw-semibold">' . e($joined($row, fn ($line) => $line->rawMaterial?->category?->name)) . '</span>')
            ->addColumn('material_name', fn ($row) => e($joined($row, fn ($line) => $line->rawMaterial?->name)))
            ->editColumn('qty', fn ($row) => rmQtyFormat($row->entryLines->sum('qty')))
            ->addColumn('qty_sort', fn ($row) => (float) $row->entryLines->sum('qty'))
            ->addColumn('freight_html', fn ($row) => $row->entryLines->map(fn ($line) => RawMaterialCacheService::receiveFreightHtml($line))->implode('<br>'))
            ->addColumn('freight_sort', fn ($row) => (float) ($row->freight ?? 0))
            ->editColumn('received_date', fn ($row) => $row->received_date?->format('d M Y') ?? '—')
            ->addColumn('received_date_sort', fn ($row) => $row->received_date?->format('Y-m-d') ?? '')
            ->rawColumns(['order_ref', 'category_name', 'freight_html'])
            ->make(true);
    }

    public function dataRmDailySummary(Request $request)
    {
        abort_unless($request->user()->can('raw-material-daily-summary'), 403);

        $filters = $this->dailySummaryFilters($request);
        $summary = $this->rawMaterialDailySummaryService->build(
            $filters['material_id'],
            $filters['date_from'],
            $filters['date_to']
        );

        $canViewOrder = $request->user()->can('view-raw-material-purchas-order');

        return DataTables::of($summary['rows'])
            ->addIndexColumn()
            ->addColumn('order_date', fn ($row) => e(data_get($row, 'order_date', '—')))
            ->addColumn('supplier_broker_name', fn ($row) => e(data_get($row, 'supplier_broker_name', '—')))
            ->addColumn('material_name', fn ($row) => e(data_get($row, 'material_name', '—')))
            ->addColumn('party_name', function ($row) use ($canViewOrder) {
                $name = e(data_get($row, 'party_name', '—'));
                $orderId = (int) data_get($row, 'order_id', 0);

                if ($canViewOrder && $orderId > 0) {
                    return '<a href="' . route('raw-material.order.show', $orderId) . '" class="text-decoration-none">' . $name . '</a>';
                }

                return $name;
            })
            ->addColumn('total_qty_fmt', fn ($row) => rmQtyFormat(data_get($row, 'total_qty', 0)))
            ->addColumn('extra_qty_fmt', fn ($row) => rmQtyFormat(data_get($row, 'extra_qty', 0)))
            ->addColumn('on_road_qty_fmt', fn ($row) => rmQtyFormat(data_get($row, 'on_road_qty', 0)))
            ->addColumn('unloading_qty_fmt', fn ($row) => rmQtyFormat(data_get($row, 'unloading_qty', 0)))
            ->addColumn('pending_qty_fmt', fn ($row) => rmQtyFormat(data_get($row, 'pending_qty', 0)))
            ->addColumn('rate_fmt', fn ($row) => number_format((float) data_get($row, 'rate', 0), 3))
            ->addColumn('average_fmt', fn ($row) => number_format((float) data_get($row, 'average', 0), 3))
            ->addColumn('pending_amount_fmt', fn ($row) => number_format((float) data_get($row, 'pending_amount', 0), 2))
            ->addColumn('received_amount_fmt', fn ($row) => number_format((float) data_get($row, 'received_amount', 0), 2))
            ->addColumn('freight_fmt', fn ($row) => number_format((float) data_get($row, 'freight', 0), 2))
            ->rawColumns(['party_name'])
            ->with([
                'totals'       => $summary['totals'],
                'summary_date' => $summary['summary_date']->format('d M Y'),
            ])
            ->make(true);
    }

    public function dataDispatchFormOrders(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('add-dispatch'), 403);

        $query = SalesScope::scopeOrders(
            OrderManagement::with(['dealer.user'])->orderByDesc('id')
        );

        $this->sequentialDispatch->scopeWithPendingDispatch($query);

        $orders = $query->limit(500)->get(['id', 'unique_order_id', 'dealer_id', 'order_type', 'party_name']);

        return response()->json([
            'orders' => $orders->map(fn (OrderManagement $order) => [
                'id'       => $order->id,
                'label'    => ($order->unique_order_id ?? '—') . ' · ' . $order->orderTypeLabel() . ' — ' . $order->partyLabel(),
                'form_url' => route('dispatch.orderFormData', $order->id),
                'order_type' => $order->order_type,
            ])->values(),
        ]);
    }

    public function exportRawMaterialDailySummary(Request $request): BinaryFileResponse|RedirectResponse
    {
        $filters = $this->dailySummaryFilters($request);

        $summary = $this->rawMaterialDailySummaryService->build(
            $filters['material_id'],
            $filters['date_from'],
            $filters['date_to']
        );

        if ($summary['rows']->isEmpty()) {
            return redirect()
                ->route('dashboard', $this->dailySummaryQueryParams($filters))
                ->with('error', 'No records found to export for the current filters.');
        }

        $filename = 'raw-material-daily-summary-' . now()->format('Y-m-d') . '.xlsx';

        return Excel::download(new RawMaterialDailySummaryExport($summary), $filename);
    }

    public function exportRawMaterialDailySummaryPdf(Request $request): Response|RedirectResponse
    {
        $filters = $this->dailySummaryFilters($request);

        $summary = $this->rawMaterialDailySummaryService->build(
            $filters['material_id'],
            $filters['date_from'],
            $filters['date_to']
        );

        if ($summary['rows']->isEmpty()) {
            return redirect()
                ->route('dashboard', $this->dailySummaryQueryParams($filters))
                ->with('error', 'No records found to export for the current filters.');
        }

        $filename = 'raw-material-daily-summary-' . now()->format('Y-m-d') . '.pdf';

        return Pdf::loadView('dashboard.pdf.raw_material_daily_summary', compact('summary'))
            ->setPaper('a4', 'landscape')
            ->download($filename);
    }

    public function exportDailyReportExcel(Request $request): BinaryFileResponse|RedirectResponse
    {
        abort_unless($this->canExportDailyReport($request), 403);

        [$summary, $payload] = $this->dailyReportDatasets($request);

        if ($this->dailyReportIsEmpty($summary, $payload)) {
            return redirect()
                ->route('dashboard')
                ->with('error', 'No records found to export for the daily report.');
        }

        $filename = 'daily-report-excel-' . now()->format('Y-m-d') . '.xlsx';

        return Excel::download(new DailyReportExport($summary, $payload), $filename);
    }

    public function exportDailyReportPdf(Request $request): Response|RedirectResponse
    {
        abort_unless($this->canExportDailyReport($request), 403);

        [$summary, $payload] = $this->dailyReportDatasets($request);

        if ($this->dailyReportIsEmpty($summary, $payload)) {
            return redirect()
                ->route('dashboard')
                ->with('error', 'No records found to export for the daily report.');
        }

        $filename = 'daily-report-' . now()->format('Y-m-d') . '.pdf';

        return Pdf::loadView('dashboard.pdf.daily_report', compact('summary', 'payload'))
            ->setPaper('a4', 'landscape')
            ->download($filename);
    }

    protected function canExportDailyReport(Request $request): bool
    {
        $user = $request->user();

        return $user->can('view-order')
            || $user->can('export-raw-material-purchas-order')
            || $user->can('raw-material-daily-summary');
    }

    /**
     * @return array{0: ?array, 1: ?array}
     */
    protected function dailyReportDatasets(Request $request): array
    {
        $user = $request->user();
        $summary = null;
        $payload = null;

        if ($user->can('export-raw-material-purchas-order') || $user->can('raw-material-daily-summary')) {
            $summary = $this->rawMaterialDailySummaryService->build();
        }

        if ($user->can('view-order')) {
            $payload = $this->salesDailySheetsService->build($user);
        }

        return [$summary, $payload];
    }

    protected function dailyReportIsEmpty(?array $summary, ?array $payload): bool
    {
        $rmEmpty = $summary === null || $summary['rows']->isEmpty();
        $salesEmpty = $payload === null || $this->salesDailySheetsService->isEmpty($payload);

        return $rmEmpty && $salesEmpty;
    }

    /**
     * @return array{
     *     material_id: ?int,
     *     material_filter: string,
     *     date_from: ?string,
     *     date_to: ?string
     * }
     */
    protected function dailySummaryFilters(Request $request): array
    {
        $materialFilter = $request->query('rm_material_id', 'all');
        $materialId = ($materialFilter !== 'all' && $materialFilter !== null && $materialFilter !== '')
            ? (int) $materialFilter
            : null;

        $dateFrom = $this->normalizeSummaryDate($request->query('rm_date_from'));
        $dateTo = $this->normalizeSummaryDate($request->query('rm_date_to'));

        if ($dateFrom && $dateTo && $dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        return [
            'material_id'     => $materialId,
            'material_filter' => $materialId ? (string) $materialId : 'all',
            'date_from'       => $dateFrom,
            'date_to'         => $dateTo,
        ];
    }

    /**
     * @param  array{material_id: ?int, material_filter: string, date_from: ?string, date_to: ?string}  $filters
     * @return array<string, string>
     */
    protected function dailySummaryQueryParams(array $filters): array
    {
        $params = [];

        if ($filters['material_filter'] !== 'all') {
            $params['rm_material_id'] = $filters['material_filter'];
        }

        if ($filters['date_from']) {
            $params['rm_date_from'] = $filters['date_from'];
        }

        if ($filters['date_to']) {
            $params['rm_date_to'] = $filters['date_to'];
        }

        return $params;
    }

    protected function normalizeSummaryDate(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return \Illuminate\Support\Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
