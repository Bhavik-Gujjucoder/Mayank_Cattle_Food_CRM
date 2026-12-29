<?php

namespace App\Http\Controllers;

use App\Exports\RawMaterialReceivesExport;
use App\Http\Controllers\Concerns\ExportsExcel;
use App\Http\Requests\StoreRawMaterialReceiveRequest;
use App\Http\Requests\UpdateRawMaterialReceiveRequest;
use App\Models\RawMaterial;
use App\Models\RawMaterialOrder;
use App\Models\RawMaterialOrderItem;
use App\Models\RawMaterialReceive;
use App\Models\Supplier;
use App\Models\SupplierBroker;
use App\Services\RawMaterial\RawMaterialFilterService;
use App\Services\RawMaterial\RawMaterialReceiveEntryService;
use App\Services\RawMaterialCacheService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Yajra\DataTables\DataTables;

class RawMaterialReceiveController extends Controller
{
    use ExportsExcel;

    public function index(Request $request)
    {
        $data['page_title']    = 'Raw Material — Received';
        $data['raw_materials'] = RawMaterial::where('status', 1)->orderBy('name')->get();
        $data['orders']        = RawMaterialOrder::with('supplier')->whereIn('status', [0, 1, 2])->orderByDesc('id')->get();

        if ($request->ajax()) {
            $canView   = auth()->user()->can('view-raw-material-receive');
            $canEdit   = auth()->user()->can('edit-raw-material-receive');
            $canDelete = auth()->user()->can('delete-raw-material-receive');

            $query = RawMaterialFilterService::receives($request)->reorder();
            $qtySummary = [
                'on_road' => rmQty((clone $query)->where('raw_material_receives.status', 0)->sum('raw_material_receives.qty')),
                'received' => rmQty((clone $query)->where('raw_material_receives.status', 1)->sum('raw_material_receives.qty')),
            ];

            // One row for each entry that has at least one matching product.
            $entryIds = (clone $query)->setEagerLoads([])->toBase()
                ->selectRaw('MIN(raw_material_receives.id)')
                ->groupByRaw('COALESCE(raw_material_receives.receive_group_id, raw_material_receives.id)');
            $query = RawMaterialReceive::query()
                ->with(['entryLines.order.supplier', 'entryLines.orderItem', 'entryLines.rawMaterial'])
                ->whereIn('raw_material_receives.id', $entryIds);

            return DataTables::of($query)
                ->skipAutoFilter()
                ->orderColumn('supplier_name', function ($query, $order) {
                    $query->orderBy(
                        Supplier::query()
                            ->select('suppliers.name')
                            ->join('raw_material_orders', 'raw_material_orders.supplier_id', '=', 'suppliers.id')
                            ->whereColumn('raw_material_orders.id', 'raw_material_receives.raw_material_order_id')
                            ->limit(1),
                        $order
                    );
                })
                ->orderColumn('order_date', function ($query, $order) {
                    $query->orderBy(
                        RawMaterialOrder::query()->select('order_date')->whereColumn('raw_material_orders.id', 'raw_material_receives.raw_material_order_id'),
                        $order
                    );
                })
                ->orderColumn('material_name', function ($query, $order) {
                    $query->orderBy(
                        RawMaterial::query()->select('name')->whereColumn('raw_materials.id', 'raw_material_receives.raw_material_id'),
                        $order
                    );
                })
                ->orderColumn('price_amount', function ($query, $order) {
                    $direction = strtolower((string) $order) === 'desc' ? 'desc' : 'asc';
                    $query->orderByRaw(
                        '(select sum(entry_line.qty * entry_item.price) from raw_material_receives as entry_line'
                        .' join raw_material_order_items as entry_item on entry_item.id = entry_line.raw_material_order_item_id'
                        .' where entry_line.receive_group_id = raw_material_receives.receive_group_id and entry_line.deleted_at is null) '.$direction
                    );
                })
                ->orderColumn('qty', '(select sum(entry_line.qty) from raw_material_receives as entry_line where entry_line.receive_group_id = raw_material_receives.receive_group_id and entry_line.deleted_at is null) $1')
                ->orderColumn('id', 'raw_material_receives.receive_group_id $1')
                ->addIndexColumn()
                ->addColumn('supplier_name', fn($row) => e($row->entryLines->first()?->order?->supplier?->name ?? '—'))
                ->addColumn('order_date', fn($row) => $row->entryLines->map(fn ($line) => $line->order?->order_date?->format('d M Y'))->filter()->unique()->implode(', ') ?: '—')
                ->addColumn('material_name', fn($row) => $this->materialHtml($row->entryLines))
                ->editColumn('qty', fn($row) => rmQtyFormat($row->entryLines->sum('qty')))
                ->addColumn('price_amount', fn($row) => $this->priceAmountHtml($row->entryLines))
                ->editColumn('freight', fn($row) => $this->freightHtml($row->entryLines))
                ->editColumn('vehicle_number', fn($row) => e($row->vehicle_number ?: '—'))
                ->editColumn('transport', fn($row) => e($row->transport ?: '—'))
                ->editColumn('bill_no', fn($row) => e($row->bill_no ?: '—'))
                ->editColumn('on_road_date', fn($row) => $row->on_road_date?->format('d M Y') ?? '—')
                ->editColumn('received_date', fn($row) => $row->received_date?->format('d M Y') ?? '—')
                ->editColumn('status', fn($row) => $row->statusBadge())
                ->addColumn('payment_status', fn($row) => $row->paymentStatusBadge())
                ->addColumn('products_html', fn($row) => $row->entryLines->count() > 1
                    ? view('raw_material_receive.partials.entry-products', ['lines' => $row->entryLines])->render()
                    : '')
                ->addColumn('action', function ($row) use ($canView, $canEdit, $canDelete) {
                    $view   = $canView
                        ? '<a href="' . route('raw-material.receive.show', $row->id) . '" class="dropdown-item"><i class="ti ti-eye text-info"></i> View</a>'
                        : '';
                    $edit   = ($row->isEditable() && $canEdit)
                        ? '<a href="' . route('raw-material.receive.edit', $row->id) . '" class="dropdown-item"><i class="ti ti-edit text-warning"></i> Edit</a>' : '';
                    $mark   = ($row->isOnRoad() && $canEdit)
                        ? '<a href="javascript:void(0)" class="dropdown-item mark-received-btn" data-url="' . route('raw-material.receive.markReceived', $row->id) . '" data-received-date="' . e($row->received_date?->format('Y-m-d') ?? '') . '" data-on-road-date="' . e($row->on_road_date?->format('Y-m-d') ?? '') . '" data-material="' . e($this->materialNames($row->entryLines)) . '"><i class="ti ti-check text-success"></i> Mark Received</a>' : '';
                    $cancel = ($row->isOnRoad() && $canEdit)
                        ? '<a href="javascript:void(0)" class="dropdown-item cancel-receive-btn" data-url="' . route('raw-material.receive.cancel', $row->id) . '"><i class="ti ti-ban text-danger"></i> Cancel</a>' : '';
                    $delete = $canDelete
                        ? '<a href="javascript:void(0)" class="dropdown-item delete-btn" data-id="' . $row->id . '"><i class="ti ti-trash text-danger"></i> Delete</a>
                           <form action="' . route('raw-material.receive.destroy', $row->id) . '" method="POST" class="delete-form" id="delete-form-' . $row->id . '">' . csrf_field() . method_field('DELETE') . '</form>' : '';

                    return '<div class="dropdown table-action"><a href="#" class="action-icon" data-bs-toggle="dropdown"><i class="fa fa-ellipsis-v"></i></a><div class="dropdown-menu dropdown-menu-right">' . $view . $edit . $mark . $cancel . $delete . '</div></div>';
                })
                ->rawColumns(['material_name', 'products_html', 'price_amount', 'freight', 'status', 'payment_status', 'action'])
                ->with('qty_summary', $qtySummary)
                ->make(true);
        }

        return view('raw_material_receive.index', $data);
    }

    public function create()
    {
        $data['page_title'] = 'Add Received Entry';
        $data = array_merge($data, $this->receiveFormLookups());
        $data['form_lines'] = $this->formLines(collect());

        return view('raw_material_receive.create', $data);
    }

    public function store(StoreRawMaterialReceiveRequest $request, RawMaterialReceiveEntryService $entryService)
    {
        $entryService->save($this->sharedAttributes($request), array_values($request->receiveLines()));

        return redirect()->route('raw-material.receive.index')->with('success', 'Receive entry created successfully.');
    }

    public function show(RawMaterialReceive $raw_material_receive)
    {
        $data['page_title'] = 'View Received Entry';
        $data['receive']    = $raw_material_receive->load(['order.supplier', 'rawMaterial.category', 'orderItem']);
        $data['lines']      = $raw_material_receive->entryLines()->with(['order.supplier', 'rawMaterial.category', 'orderItem'])->get();

        return view('raw_material_receive.show', $data);
    }

    public function edit(RawMaterialReceive $raw_material_receive)
    {
        if (! $raw_material_receive->isEditable()) {
            return redirect()->route('raw-material.receive.show', $raw_material_receive)
                ->with('error', 'Cancelled entries cannot be edited.');
        }

        $raw_material_receive->load(['order.supplier', 'order.supplierBroker']);

        $data['page_title'] = 'Edit Received Entry';
        $data['receive']    = $raw_material_receive;
        $lines = $raw_material_receive->entryLines()->get();
        $data = array_merge($data, $this->receiveFormLookups($lines));
        $data['form_lines'] = $this->formLines($lines);
        $data['order_items'] = RawMaterialOrderItem::with('rawMaterial')
            ->where('raw_material_order_id', $raw_material_receive->raw_material_order_id)
            ->whereIn('status', [0, 1, 2])
            ->get()
            ->filter(function (RawMaterialOrderItem $item) use ($raw_material_receive) {
                if ((int) $item->id === (int) $raw_material_receive->raw_material_order_item_id) {
                    return true;
                }

                return RawMaterialCacheService::itemHasOrderedRemaining($item);
            })
            ->values();

        return view('raw_material_receive.edit', $data);
    }

    /** @return array<string, mixed> */
    protected function sharedAttributes(Request $request): array
    {
        $vehicle = trim((string) $request->input('vehicle_number', ''));
        $transport = trim((string) $request->input('transport', ''));
        $billNo = trim((string) $request->input('bill_no', ''));
        $status = (int) $request->status;

        return [
            'vehicle_number'             => $vehicle !== '' ? $vehicle : null,
            'transport'                  => $transport !== '' ? $transport : null,
            'bill_no'                    => $billNo !== '' ? $billNo : null,
            'on_road_date'               => $request->on_road_date,
            'received_date'              => $status === 1 ? $request->received_date : null,
            'status'                     => $status,
            'payment_status'             => (int) $request->input('payment_status', 0),
        ];
    }

    /** @param  Collection<int, RawMaterialReceive>  $lines */
    protected function priceAmountHtml(Collection $lines): string
    {
        $lines = $lines->filter(fn (RawMaterialReceive $line) => $line->orderItem !== null);
        if ($lines->isEmpty()) {
            return '—';
        }

        $total = $lines->sum(fn (RawMaterialReceive $line) => RawMaterialCacheService::qtyMaterialAmount((float) $line->qty, (float) $line->orderItem->price));
        $prices = $lines->map(fn (RawMaterialReceive $line) => number_format((float) $line->orderItem->price, 3))->unique();

        return '₹ ' . $prices->implode(', ') . '/kg'
            . '<br><small class="text-muted">Total: ₹ ' . number_format($total, 2) . '</small>';
    }

    /** @param  Collection<int, RawMaterialReceive>  $lines */
    protected function freightHtml(Collection $lines): string
    {
        if ($lines->count() === 1) {
            return RawMaterialCacheService::receiveFreightHtml($lines->first());
        }

        $rates = $lines->map(fn (RawMaterialReceive $line) => number_format((float) $line->freight, 2))->unique();
        $total = $lines->sum(fn (RawMaterialReceive $line) => RawMaterialCacheService::receiveFreightAmount($line));

        return '₹ ' . $rates->implode(', ') . '/ton'
            . '<br><small class="text-muted">Total: ₹ ' . number_format($total, 2) . '</small>';
    }

    /** @param  Collection<int, RawMaterialReceive>  $lines */
    protected function materialNames(Collection $lines): string
    {
        return $lines->map(fn (RawMaterialReceive $line) => $line->rawMaterial?->name)->filter()->unique()->implode(', ');
    }

    /** @param  Collection<int, RawMaterialReceive>  $lines */
    protected function materialHtml(Collection $lines): string
    {
        $names = e($this->materialNames($lines) ?: '—');

        return $lines->count() > 1
            ? $names . '<br><a href="javascript:void(0)" class="small entry-products-btn" aria-expanded="false"><i class="ti ti-chevron-down"></i> ' . $lines->count() . ' products</a>'
            : $names;
    }

    /**
     * Product rows for the form: the last submitted ones, the saved ones, or one empty row.
     *
     * @param  Collection<int, RawMaterialReceive>  $lines
     * @return list<array<string, mixed>>
     */
    protected function formLines(Collection $lines): array
    {
        $fields = ['id', 'raw_material_order_id', 'raw_material_order_item_id', 'qty', 'freight'];
        $rows = old('lines');
        if (! is_array($rows) || $rows === []) {
            $rows = $lines->map(fn (RawMaterialReceive $line) => ['qty' => rmQtyInput($line->qty)] + $line->only($fields))->all() ?: [[]];
        }

        return collect($rows)->map(function ($row, $index) use ($fields) {
            $row = is_array($row) ? $row : [];

            return ['index' => $index] + collect($fields)->mapWithKeys(fn ($field) => [$field => $row[$field] ?? null])->all();
        })->values()->all();
    }

    /**
     * @param  Collection<int, RawMaterialReceive>|null  $editingLines
     * @return array{supplier_brokers: \Illuminate\Support\Collection, suppliers: \Illuminate\Support\Collection, receivable_orders: \Illuminate\Support\Collection}
     */
    protected function receiveFormLookups(?Collection $editingLines = null): array
    {
        $editingQty = ($editingLines ?? collect())
            ->groupBy('raw_material_order_item_id')
            ->map(fn (Collection $lines) => rmQty($lines->sum('qty')))
            ->all();
        $orders = RawMaterialCacheService::receivableOrders($editingQty);

        return [
            'supplier_brokers' => SupplierBroker::query()
                ->where('status', 1)
                ->orderBy('name')
                ->get(['id', 'name']),
            'suppliers' => Supplier::query()
                ->with('supplierBrokers:id')
                ->where('status', 1)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(function (Supplier $supplier) {
                    return [
                        'id'                  => (int) $supplier->id,
                        'name'                => $supplier->name,
                        'supplier_broker_ids' => $supplier->supplierBrokers->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
                    ];
                })
                ->values(),
            'receivable_orders' => $orders->map(function (RawMaterialOrder $order) use ($editingQty) {
                $items = $order->items
                    ->filter(function (RawMaterialOrderItem $item) use ($editingQty) {
                        if ((int) $item->status === 3) {
                            return false;
                        }

                        $excludeQty = $editingQty[$item->id] ?? 0;

                        return isset($editingQty[$item->id]) || RawMaterialCacheService::itemHasOrderedRemaining($item, $excludeQty);
                    })
                    ->map(function (RawMaterialOrderItem $item) use ($editingQty) {
                        $excludeQty = $editingQty[$item->id] ?? 0;

                        return [
                            'id' => (int) $item->id,
                            'raw_material_id' => (int) $item->raw_material_id,
                            'name' => $item->rawMaterial?->name ?? '—',
                            'pending' => RawMaterialCacheService::itemOrderedRemaining($item, $excludeQty),
                            'price' => number_format((float) $item->price, 3, '.', ''),
                        ];
                    })
                    ->values();

                return [
                    'id' => (int) $order->id,
                    'order_unique_id' => $order->order_unique_id,
                    'order_date' => $order->order_date?->format('d M Y') ?? '—',
                    'supplier_id' => (int) $order->supplier_id,
                    'supplier_broker_id' => (int) $order->supplier_broker_id,
                    'items' => $items,
                ];
            })->filter(fn (array $order) => $order['items']->isNotEmpty())->values(),
        ];
    }

    public function update(UpdateRawMaterialReceiveRequest $request, RawMaterialReceive $raw_material_receive, RawMaterialReceiveEntryService $entryService)
    {
        if (! $raw_material_receive->isEditable()) {
            return redirect()->route('raw-material.receive.index')->with('error', 'Cancelled entries cannot be edited.');
        }

        $entryService->save(
            $this->sharedAttributes($request),
            array_values($request->receiveLines()),
            $raw_material_receive,
            $request->removedLineIds()
        );

        return redirect()->route('raw-material.receive.index')->with('success', 'Receive entry updated successfully.');
    }

    public function destroy(RawMaterialReceive $raw_material_receive, RawMaterialReceiveEntryService $entryService)
    {
        $entryService->delete($raw_material_receive);

        return redirect()->route('raw-material.receive.index')->with('success', 'Receive entry deleted successfully.');
    }

    public function markReceived(Request $request, RawMaterialReceive $raw_material_receive, RawMaterialReceiveEntryService $entryService)
    {
        if (! $raw_material_receive->isOnRoad()) {
            return redirect()->back()->with('error', 'Only on-road entries can be marked as received.');
        }

        $rules = [
            'received_date' => $raw_material_receive->received_date ? 'nullable|date' : 'required|date',
            'on_road_date' => $raw_material_receive->on_road_date ? 'nullable|date' : 'required|date',
        ];
        $validated = $request->validate($rules, [
            'received_date.required' => 'Received date is required before marking this entry as received.',
            'on_road_date.required' => 'On Road date is required before marking this entry as received.',
        ]);

        $date = $validated['received_date'] ?? $raw_material_receive->received_date?->format('Y-m-d');
        $onRoadDate = $validated['on_road_date'] ?? $raw_material_receive->on_road_date?->format('Y-m-d');
        if (! $date || ! $onRoadDate) {
            return redirect()->back()->with('error', 'On Road date and Received date are required before marking this entry as received.');
        }

        $entryService->updateAll($raw_material_receive, [
            'status' => 1,
            'received_date' => $date,
            'on_road_date' => $onRoadDate,
        ]);

        return redirect()->back()->with('success', 'Entry marked as received.');
    }

    public function cancel(RawMaterialReceive $raw_material_receive, RawMaterialReceiveEntryService $entryService)
    {
        if (! $raw_material_receive->isOnRoad()) {
            return redirect()->back()->with('error', 'Only on-road entries can be cancelled.');
        }

        $entryService->updateAll($raw_material_receive, ['status' => 2]);

        return redirect()->back()->with('success', 'Entry cancelled successfully.');
    }

    public function export(Request $request)
    {
        return $this->downloadExcel(
            $request,
            RawMaterialFilterService::receives($request),
            RawMaterialReceivesExport::class,
            'raw-material-receives'
        );
    }

    public function exportListPdf(Request $request)
    {
        $query = RawMaterialFilterService::receives($request);
        $count = (clone $query)->count();

        if ($count === 0) {
            return redirect()->back()->with('error', 'No records found to export for the current filters.');
        }

        $receives = $query->get();
        $built = \App\Support\RawMaterialReceiveExportRows::build($receives);
        $filename = 'raw-material-receives-' . now()->format('Y-m-d') . '.pdf';

        $pdf = Pdf::loadView('raw_material.partials.detail-export-pdf', [
            'title' => 'Raw Material Received',
            'headings' => \App\Support\RawMaterialReceiveExportRows::headings(),
            'groups' => \App\Support\RawMaterialReceiveExportRows::pdfGroups(),
            'lines' => $built['lines'],
            'summary' => $built['summary'],
            'recordCount' => $receives->unique('receive_group_id')->count(),
            'recordLabel' => 'entries',
            'emptyLabel' => 'No receive entries',
        ])->setPaper('a4', 'landscape');

        return $pdf->download($filename);
    }
}
