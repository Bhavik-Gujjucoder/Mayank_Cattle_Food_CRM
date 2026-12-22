<?php

namespace App\Http\Controllers;

use App\Exports\RawMaterialOrderImportSampleExport;
use App\Exports\RawMaterialOrderReportExport;
use App\Http\Requests\StoreRawMaterialOrderRequest;
use App\Http\Requests\UpdateRawMaterialOrderRequest;
use App\Jobs\ExportRawMaterialFullPdfJob;
use App\Models\RawMaterial;
use App\Models\RawMaterialCategory;
use App\Models\RawMaterialOrder;
use App\Models\RawMaterialOrderItem;
use App\Models\RawMaterialReceive;
use App\Models\Supplier;
use App\Models\SupplierBroker;
use App\Support\RawMaterialOrderPriceBasis;
use App\Services\RawMaterial\RawMaterialFilterService;
use App\Services\RawMaterialCacheService;
use App\Support\RawMaterialOrderExportRows;
use App\Services\RawMaterialIdGenerator;
use App\Services\RawMaterialOrderBulkImportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Yajra\DataTables\DataTables;

class RawMaterialOrderController extends Controller
{
    public function index(Request $request)
    {
        $data['page_title'] = 'Raw Material — Orders';
        $data['suppliers']  = Supplier::where('status', 1)->orderBy('name')->get();
        $data['materials']  = RawMaterial::where('status', 1)->orderBy('name')->get();

        if ($request->ajax()) {
            $canView   = auth()->user()->can('view-raw-material-purchas-order');
            $canEdit   = auth()->user()->can('edit-raw-material-purchas-order');
            $canExport = auth()->user()->can('export-raw-material-purchas-order');
            $canDelete = auth()->user()->can('delete-raw-material-purchas-order');

            $query = RawMaterialFilterService::orders($request)
                ->withSum('items as received_qty_total', 'received_qty')
                ->withSum('items as pending_qty_total', 'pending_qty')
                ->withSum('items as write_off_qty_total', 'write_off_qty')
                ->withSum(['receives as on_road_qty_total' => fn ($receives) => $receives->where('status', 0)], 'qty')
                ->with(['items:id,raw_material_order_id,raw_material_id,price', 'items.rawMaterial:id,name'])
                ->reorder();

            $orderIds = (clone $query)->pluck('raw_material_orders.id');
            $lineTotals = RawMaterialOrderItem::query()
                ->whereIn('raw_material_order_id', $orderIds)
                ->selectRaw('raw_material_order_id, COALESCE(SUM(total_qty), 0) as total_qty, COALESCE(SUM(pending_qty), 0) as pending_qty, COALESCE(SUM(received_qty), 0) as received_qty')
                ->groupBy('raw_material_order_id')
                ->get();
            $onRoadByOrder = RawMaterialReceive::query()
                ->whereIn('raw_material_order_id', $orderIds)
                ->where('status', 0)
                ->selectRaw('raw_material_order_id, COALESCE(SUM(qty), 0) as on_road_qty')
                ->groupBy('raw_material_order_id')
                ->pluck('on_road_qty', 'raw_material_order_id');
            $pendingDisplay = 0.0;
            foreach ($lineTotals as $line) {
                $pendingDisplay += max(0, rmQty($line->pending_qty) - rmQty($onRoadByOrder[$line->raw_material_order_id] ?? 0));
            }
            $qtySummary = [
                'total' => rmQty($lineTotals->sum('total_qty')),
                'pending' => rmQty($pendingDisplay),
                'received' => rmQty($lineTotals->sum('received_qty')),
            ];

            return DataTables::of($query)
                ->skipAutoFilter()
                ->orderColumn('supplier_broker_name', function ($query, $order) {
                    $query->orderBy(
                        SupplierBroker::query()->select('name')->whereColumn('supplier_brokers.id', 'raw_material_orders.supplier_broker_id'),
                        $order
                    );
                })
                ->orderColumn('supplier_name', function ($query, $order) {
                    $query->orderBy(
                        Supplier::query()->select('name')->whereColumn('suppliers.id', 'raw_material_orders.supplier_id'),
                        $order
                    );
                })
                ->orderColumn('received_qty', 'received_qty_total $1')
                ->orderColumn('on_road_qty', function ($query, $order) {
                    $direction = strtolower((string) $order) === 'desc' ? 'desc' : 'asc';
                    $query->orderByRaw(RawMaterialFilterService::orderOnRoadQtySql() . ' ' . $direction);
                })
                ->orderColumn('pending_qty', function ($query, $order) {
                    $direction = strtolower((string) $order) === 'desc' ? 'desc' : 'asc';
                    $query->orderByRaw(RawMaterialFilterService::orderDisplayPendingSql() . ' ' . $direction);
                })
                ->orderColumn('write_off_qty', 'write_off_qty_total $1')
                ->orderColumn('price_per_kg', function ($query, $order) {
                    $aggregate = strtolower((string) $order) === 'desc' ? 'max(price)' : 'min(price)';
                    $query->orderBy(
                        RawMaterialOrderItem::query()
                            ->selectRaw($aggregate)
                            ->whereColumn('raw_material_order_items.raw_material_order_id', 'raw_material_orders.id'),
                        $order
                    );
                })
                ->addIndexColumn()
                ->addColumn('supplier_broker_name', fn($row) => e($row->supplierBroker?->name ?? '—'))
                ->addColumn('supplier_name', fn($row) => e($row->supplier?->name ?? '—'))
                ->addColumn('material_names', function ($row) {
                    $names = $row->items
                        ->map(fn ($item) => $item->rawMaterial?->name)
                        ->filter()
                        ->unique()
                        ->values();

                    return e($names->isEmpty() ? '—' : $names->implode(', '));
                })
                ->editColumn('price_basis', fn($row) => e($row->price_basis ?: '—'))
                ->editColumn('order_date', fn($row) => $row->order_date?->format('d M Y') ?? '—')
                ->editColumn('total_qty', fn($row) => rmQtyFormat($row->total_qty) . ' tons')
                ->addColumn('received_qty', fn($row) => rmQtyFormat($row->received_qty_total ?? 0) . ' tons')
                ->addColumn('on_road_qty', fn($row) => rmQtyFormat($row->on_road_qty_total ?? 0) . ' tons')
                ->addColumn('pending_qty', function ($row) {
                    $pending = max(0, rmQty($row->pending_qty_total ?? 0) - rmQty($row->on_road_qty_total ?? 0));

                    return rmQtyFormat($pending) . ' tons';
                })
                ->addColumn('write_off_qty', fn($row) => rmQtyFormat($row->write_off_qty_total ?? 0) . ' tons')
                ->addColumn('price_per_kg', fn($row) => $this->formatOrderPricePerKg($row))
                ->editColumn('advance_payment', fn($row) => '₹ ' . number_format((float) $row->advance_payment, 2))
                ->editColumn('total_freight', fn($row) => '₹ ' . number_format($row->total_freight, 2))
                ->editColumn('status', function ($row) {
                    $onRoad = rmQty($row->on_road_qty_total ?? 0);
                    $pending = max(0, rmQty($row->pending_qty_total ?? 0) - $onRoad);

                    return $row->listingStatusBadge($onRoad, $pending);
                })
                ->addColumn('checkbox', function ($row) {
                    return '<label class="checkboxs">
                                <input type="checkbox" class="checkbox-item rmo_checkbox"
                                    data-id="' . $row->id . '"
                                    data-label="' . e($row->order_unique_id) . '">
                                <span class="checkmarks"></span>
                            </label>';
                })
                ->addColumn('action', function ($row) use ($canView, $canEdit, $canExport, $canDelete) {
                    $view   = $canView
                        ? '<a href="' . route('raw-material.order.show', $row->id) . '" class="dropdown-item"><i class="ti ti-eye text-info"></i> View</a>'
                        : '';
                    $edit   = ($row->isEditable() && $canEdit)
                        ? '<a href="' . route('raw-material.order.edit', $row->id) . '" class="dropdown-item"><i class="ti ti-edit text-warning"></i> Edit</a>' : '';
                    $writeOff = ((int) $row->status !== 3 && $canEdit)
                        ? '<a href="javascript:void(0)" class="dropdown-item write-off-btn" data-url="' . route('raw-material.order.write-off-lines', $row->id) . '" data-save-url="' . route('raw-material.order.write-off', $row->id) . '" data-label="' . e($row->order_unique_id) . '"><i class="ti ti-eraser text-secondary"></i> Write Off</a>' : '';
                    $cancel = (in_array((int) $row->status, [0, 1], true) && $canEdit)
                        ? '<a href="javascript:void(0)" class="dropdown-item cancel-order-btn" data-url="' . route('raw-material.order.cancel', $row->id) . '"><i class="ti ti-ban text-danger"></i> Cancel</a>' : '';
                    $exportExcel = $canExport
                        ? '<a href="' . route('raw-material.order.export-order-excel', $row->id) . '" class="dropdown-item"><i class="ti ti-file-spreadsheet text-success"></i> Export Excel</a>' : '';
                    $exportPdf = $canExport
                        ? '<a href="' . route('raw-material.order.export-order-pdf', $row->id) . '" class="dropdown-item"><i class="ti ti-file-type-pdf text-danger"></i> Export PDF</a>' : '';
                    $delete = $canDelete
                        ? '<a href="javascript:void(0)" class="dropdown-item delete-btn" data-id="' . $row->id . '"><i class="ti ti-trash text-danger"></i> Delete</a>
                           <form action="' . route('raw-material.order.destroy', $row->id) . '" method="POST" class="delete-form" id="delete-form-' . $row->id . '">' . csrf_field() . method_field('DELETE') . '</form>' : '';

                    return '<div class="dropdown table-action"><a href="#" class="action-icon" data-bs-toggle="dropdown"><i class="fa fa-ellipsis-v"></i></a><div class="dropdown-menu dropdown-menu-right">' . $view . $edit . $writeOff . $cancel . $exportExcel . $exportPdf . $delete . '</div></div>';
                })
                ->rawColumns(['status', 'checkbox', 'action'])
                ->with('qty_summary', $qtySummary)
                ->make(true);
        }

        return view('raw_material_order.index', $data);
    }

    public function create()
    {
        $data = array_merge($this->orderFormSharedData(), [
            'page_title'      => 'Add Raw Material Order',
            'order_unique_id' => RawMaterialIdGenerator::nextOrderId(),
            'order'           => null,
            'old_rows'        => [],
        ]);

        return view('raw_material_order.create', $data);
    }

    public function downloadImportSample()
    {
        return Excel::download(new RawMaterialOrderImportSampleExport(), 'raw-material-order-import-sample.xlsx');
    }

    public function import(Request $request, RawMaterialOrderBulkImportService $importer)
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:5120',
        ], [
            'file.required' => 'Please choose an Excel file.',
            'file.mimes' => 'Upload an .xlsx, .xls, or .csv file.',
        ]);

        try {
            $result = $importer->import($request->file('file'));
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->implode("\n"));
        }

        return redirect()->route('raw-material.order.index')->with(
            'success',
            $result['created'] . ' order(s) imported: ' . implode(', ', $result['ids'])
        );
    }

    public function store(StoreRawMaterialOrderRequest $request)
    {
        DB::transaction(function () use ($request) {
            $order = RawMaterialOrder::create([
                'order_unique_id'    => $request->order_unique_id,
                'supplier_broker_id' => $request->supplier_broker_id,
                'supplier_id'        => $request->supplier_id,
                'supplier_order_id'  => self::normalizeSupplierOrderId($request),
                'order_date'         => $request->order_date,
                'price_basis'        => $request->price_basis,
                'advance_payment'    => $request->input('advance_payment', 0) ?? 0,
            ]);

            foreach ($request->raw_material_id as $i => $materialId) {
                $order->items()->create([
                    'raw_material_id' => $materialId,
                    'total_qty'       => rmQty($request->total_qty[$i]),
                    'price'           => $request->price[$i],
                    'tax_percent'     => $request->tax_percent[$i] ?? 0,
                    'other_expense'   => $request->other_expense[$i] ?? 0,
                    'tds_amount'      => $request->tds_amount[$i] ?? 0,
                ]);
            }
        });

        return redirect()->route('raw-material.order.index')->with('success', 'Order created successfully.');
    }

    public function show(RawMaterialOrder $raw_material_order)
    {
        $data['page_title'] = 'View Raw Material Order';
        $data['order']      = $raw_material_order->load(['supplier', 'supplierBroker', 'items.rawMaterial.category', 'items.receives', 'receives.rawMaterial.category']);

        return view('raw_material_order.show', $data);
    }

    public function edit(RawMaterialOrder $raw_material_order)
    {
        if (! $raw_material_order->isEditable()) {
            return redirect()->route('raw-material.order.show', $raw_material_order)
                ->with('error', 'Only pending orders can be edited.');
        }

        $raw_material_order->load(['items.rawMaterial']);

        $data = array_merge($this->orderFormSharedData(), [
            'page_title' => 'Edit Raw Material Order',
            'order'      => $raw_material_order,
            'old_rows'   => $raw_material_order->items->map(fn($item) => [
                'category_id'   => $item->rawMaterial?->raw_material_category_id,
                'material_id'   => $item->raw_material_id,
                'qty'           => rmQtyInput($item->total_qty),
                'price'         => number_format((float) $item->price, 3, '.', ''),
                'tax_percent'   => number_format((float) $item->tax_percent, 2, '.', ''),
                'other_expense' => number_format((float) $item->other_expense, 2, '.', ''),
                'tds_amount'    => number_format((float) $item->tds_amount, 2, '.', ''),
            ])->values()->all(),
        ]);

        return view('raw_material_order.edit', $data);
    }

    public function update(UpdateRawMaterialOrderRequest $request, RawMaterialOrder $raw_material_order)
    {
        if (! $raw_material_order->isEditable()) {
            return redirect()->route('raw-material.order.index')->with('error', 'Only pending orders can be edited.');
        }

        DB::transaction(function () use ($request, $raw_material_order) {
            $raw_material_order->update([
                'supplier_broker_id' => $request->supplier_broker_id,
                'supplier_id'        => $request->supplier_id,
                'supplier_order_id'  => self::normalizeSupplierOrderId($request),
                'order_date'         => $request->order_date,
                'price_basis'        => $request->price_basis,
                'advance_payment'    => $request->input('advance_payment', 0) ?? 0,
            ]);

            $raw_material_order->items()->forceDelete();

            foreach ($request->raw_material_id as $i => $materialId) {
                $raw_material_order->items()->create([
                    'raw_material_id' => $materialId,
                    'total_qty'       => rmQty($request->total_qty[$i]),
                    'price'           => $request->price[$i],
                    'tax_percent'     => $request->tax_percent[$i] ?? 0,
                    'other_expense'   => $request->other_expense[$i] ?? 0,
                    'tds_amount'      => $request->tds_amount[$i] ?? 0,
                ]);
            }
        });

        return redirect()->route('raw-material.order.index')->with('success', 'Order updated successfully.');
    }

    public function destroy(RawMaterialOrder $raw_material_order)
    {
        if ($raw_material_order->receives()->exists()) {
            return redirect()->route('raw-material.order.index')
                ->with('error', 'Cannot delete — receive entries exist for this order.');
        }

        $raw_material_order->items()->delete();
        $raw_material_order->delete();

        return redirect()->route('raw-material.order.index')->with('success', 'Order deleted successfully.');
    }

    public function bulkDelete(Request $request)
    {
        $ids = $request->input('ids', []);
        if (! is_array($ids) || $ids === []) {
            return response()->json(['message' => 'No records selected.'], 400);
        }

        $orders = RawMaterialOrder::with('receives')->whereIn('id', $ids)->get();
        $blocked = $orders
            ->filter(fn (RawMaterialOrder $order) => $order->receives->isNotEmpty())
            ->pluck('order_unique_id')
            ->all();

        if ($blocked !== []) {
            return response()->json([
                'blocked' => true,
                'blocked_orders' => $blocked,
                'message' => 'Cannot delete — receive entries exist for: ' . implode(', ', $blocked) . '.',
            ], 422);
        }

        DB::transaction(function () use ($orders) {
            foreach ($orders as $order) {
                $order->items()->delete();
                $order->delete();
            }
        });

        return response()->json(['message' => 'Selected orders deleted successfully.']);
    }

    public function cancel(RawMaterialOrder $raw_material_order)
    {
        if (! in_array((int) $raw_material_order->status, [0, 1], true)) {
            return redirect()->back()->with('error', 'This order cannot be cancelled.');
        }

        $raw_material_order->update(['status' => 3]);
        $raw_material_order->items()->update(['status' => 3]);

        return redirect()->back()->with('success', 'Order cancelled successfully.');
    }

    public function updateAdvancePayment(Request $request, RawMaterialOrder $raw_material_order)
    {
        if ((int) $raw_material_order->status === 3) {
            return redirect()->back()->with('error', 'Cannot update advance payment on a cancelled order.');
        }

        $validated = $request->validate([
            'advance_payment' => 'nullable|numeric|min:0',
        ]);

        $raw_material_order->update([
            'advance_payment' => $validated['advance_payment'] ?? 0,
        ]);

        return redirect()->back()->with('success', 'Advance payment updated successfully.');
    }

    public function writeOffLines(RawMaterialOrder $raw_material_order)
    {
        if ((int) $raw_material_order->status === 3) {
            return response()->json([
                'message' => 'Cannot write off a cancelled order.',
                'lines' => [],
            ], 422);
        }

        $items = $raw_material_order->items()
            ->with(['rawMaterial:id,name', 'receives:id,raw_material_order_item_id,qty,status'])
            ->orderBy('id')
            ->get();

        return response()->json([
            'order_label' => $raw_material_order->order_unique_id,
            'lines' => $items->map(fn (RawMaterialOrderItem $item) => $this->writeOffLinePayload($item))->values(),
        ]);
    }

    public function writeOff(Request $request, RawMaterialOrder $raw_material_order)
    {
        if ((int) $raw_material_order->status === 3) {
            $message = 'Cannot write off a cancelled order.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], 422)
                : redirect()->back()->with('error', $message);
        }

        $validated = $request->validate([
            'raw_material_order_item_id' => 'required|integer',
            'write_off_qty' => 'required|numeric|min:0|decimal:0,3',
        ]);

        $item = $raw_material_order->items()->whereKey($validated['raw_material_order_item_id'])->first();
        if (! $item || (int) $item->status === 3) {
            $message = 'That order line cannot be written off.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], 422)
                : redirect()->back()->with('error', $message);
        }

        $qty = rmQty($validated['write_off_qty']);
        $max = RawMaterialCacheService::itemWriteOffMax($item);
        if ($qty > $max) {
            $message = 'Write off cannot exceed ' . rmQtyFormat($max) . ' tons. Receive, cancel, or delete On Road quantity first.';

            return $request->expectsJson()
                ? response()->json(['message' => $message, 'errors' => ['write_off_qty' => [$message]]], 422)
                : redirect()->back()->withInput()->withErrors(['write_off_qty' => $message]);
        }

        $item->write_off_qty = $qty;
        $item->pending_qty = RawMaterialCacheService::itemPendingQty($item);
        $item->save();

        RawMaterialCacheService::syncItemStatus($item);
        RawMaterialCacheService::syncItemExtraQty($item);
        $item->load('order');
        if ($item->order) {
            RawMaterialCacheService::recalculateOrder($item->order);
        }

        if ($request->expectsJson()) {
            $item->refresh()->load(['rawMaterial:id,name', 'receives:id,raw_material_order_item_id,qty,status']);

            return response()->json([
                'message' => 'Write off updated.',
                'line' => $this->writeOffLinePayload($item),
            ]);
        }

        return redirect()->back()->with('success', 'Write off updated.');
    }

    private function writeOffLinePayload(RawMaterialOrderItem $item): array
    {
        $max = RawMaterialCacheService::itemWriteOffMax($item);
        $cancelled = (int) $item->status === 3;

        return [
            'id' => $item->id,
            'material' => $item->rawMaterial?->name ?? '—',
            'total_qty' => rmQtyFormat($item->total_qty),
            'received_qty' => rmQtyFormat($item->received_qty),
            'on_road_qty' => rmQtyFormat(RawMaterialCacheService::itemOnRoadQty($item)),
            'pending_qty' => rmQtyFormat($item->pending_qty),
            'write_off_qty' => rmQtyInput($item->write_off_qty),
            'max' => rmQtyInput($max),
            'max_label' => rmQtyFormat($max),
            'editable' => ! $cancelled && ($max > 0 || rmQty($item->write_off_qty) > 0),
            'cancelled' => $cancelled,
        ];
    }

    public function orderItems(RawMaterialOrder $raw_material_order)
    {
        $excludeReceiveId = (int) request()->integer('exclude_receive_id');
        $excludeReceive   = $excludeReceiveId > 0
            ? RawMaterialReceive::query()->find($excludeReceiveId)
            : null;

        $items = $raw_material_order->items()
            ->with('rawMaterial.category')
            ->whereIn('status', [0, 1, 2])
            ->get()
            ->map(function ($item) use ($excludeReceive) {
                $excludeQty = ($excludeReceive
                    && (int) $excludeReceive->raw_material_order_item_id === (int) $item->id
                    && (int) $excludeReceive->raw_material_order_id === (int) $item->raw_material_order_id)
                    ? rmQty($excludeReceive->qty)
                    : 0;

                $pipelineQty      = \App\Services\RawMaterialCacheService::itemPipelineQty($item);
                $orderedRemaining = \App\Services\RawMaterialCacheService::itemOrderedRemaining($item, $excludeQty);

                return [
                    'id'                => $item->id,
                    'label'             => ($item->rawMaterial?->name ?? '—')
                        . ' (Pending: ' . rmQtyFormat($orderedRemaining) . ' tons)',
                    'raw_material_id'   => $item->raw_material_id,
                    'pending_qty'       => $orderedRemaining,
                    'total_qty'         => rmQty($item->total_qty),
                    'pipeline_qty'      => max(0, rmQty($pipelineQty - $excludeQty)),
                    'ordered_remaining' => $orderedRemaining,
                    'extra_qty'         => rmQty($item->extra_qty),
                ];
            })
            ->filter(function (array $row) use ($excludeReceive) {
                if ($row['ordered_remaining'] > 0) {
                    return true;
                }

                // Keep the item currently being edited even if fully covered after this entry.
                return $excludeReceive
                    && (int) $excludeReceive->raw_material_order_item_id === (int) $row['id'];
            })
            ->values();

        return response()->json($items);
    }

    public function export(Request $request)
    {
        $query = RawMaterialFilterService::orders($request);
        $orderIds = (clone $query)->pluck('id')->all();

        if ($orderIds === []) {
            return redirect()->back()->with('error', 'No records found to export for the current filters.');
        }

        return $this->downloadReportExcel($orderIds, 'Raw Material Orders', 'raw-material-orders-' . now()->format('Y-m-d') . '.xlsx', true);
    }

    public function exportListPdf(Request $request)
    {
        $query = RawMaterialFilterService::orders($request);
        $orderIds = (clone $query)->pluck('id')->all();

        if ($orderIds === []) {
            return redirect()->back()->with('error', 'No records found to export for the current filters.');
        }

        return $this->downloadReportPdf($orderIds, 'Raw Material Orders', 'raw-material-orders-' . now()->format('Y-m-d') . '.pdf', true);
    }

    public function exportFull()
    {
        $count = RawMaterialOrder::count();
        $filename = 'raw-material-full-export-' . now()->format('Y-m-d') . '.xlsx';

        if ($count > 1000) {
            Excel::queue(new RawMaterialOrderReportExport(null, 'Raw Material Orders — Full Export'), $filename);

            return redirect()->back()->with(
                'success',
                "Full Excel export queued ({$count} records). Ensure the queue worker is running to generate the file."
            );
        }

        return Excel::download(new RawMaterialOrderReportExport(null, 'Raw Material Orders — Full Export'), $filename);
    }

    public function exportFullPdf()
    {
        $count = RawMaterialOrder::count();
        $filename = 'raw-material-full-export-' . now()->format('Y-m-d') . '.pdf';

        if ($count > 1000) {
            ExportRawMaterialFullPdfJob::dispatch($filename);

            return redirect()->back()->with(
                'success',
                "Full PDF export queued ({$count} records). The file will be saved to storage/app/exports/{$filename}. Ensure the queue worker is running."
            );
        }

        return $this->downloadReportPdf(null, 'Raw Material Orders — Full Export', $filename);
    }

    public function exportOrderExcel(RawMaterialOrder $raw_material_order)
    {
        $filename = 'order-' . Str::slug($raw_material_order->order_unique_id, '-') . '.xlsx';

        return Excel::download(
            new RawMaterialOrderReportExport([(int) $raw_material_order->id], 'Raw Material Order'),
            $filename
        );
    }

    public function exportOrderPdf(RawMaterialOrder $raw_material_order)
    {
        $filename = 'order-' . Str::slug($raw_material_order->order_unique_id, '-') . '.pdf';

        return $this->downloadReportPdf([(int) $raw_material_order->id], 'Raw Material Order', $filename);
    }

    public function exportPdf(RawMaterialOrder $raw_material_order)
    {
        $filename = 'purchase-order-' . Str::slug($raw_material_order->order_unique_id, '-') . '.pdf';

        return $this->downloadReportPdf([(int) $raw_material_order->id], 'Raw Material Order', $filename);
    }

    /** @param  list<int>|null  $orderIds */
    protected function downloadReportExcel(array $orderIds, string $title, string $filename, bool $listing = false)
    {
        $export = new RawMaterialOrderReportExport($orderIds, $title, $listing);

        if (count($orderIds) > 1000) {
            Excel::queue($export, $filename);

            return redirect()->back()->with(
                'success',
                'Export queued for ' . count($orderIds) . ' records. Ensure the queue worker is running to generate the file.'
            );
        }

        return Excel::download($export, $filename);
    }

    /** @param  list<int>|null  $orderIds */
    protected function downloadReportPdf(?array $orderIds, string $title, string $filename, bool $listing = false)
    {
        $query = RawMaterialOrder::query()
            ->with([
                'supplier',
                'supplierBroker',
                'items.rawMaterial.category',
                'receives.rawMaterial',
            ])
            ->orderByDesc('id');

        if ($orderIds !== null) {
            $query->whereIn('id', $orderIds);
        }

        $orders = $query->get();

        if ($listing) {
            $built = RawMaterialOrderExportRows::listing($orders);

            return Pdf::loadView('raw_material_order.pdf_orders_listing', [
                'title' => $title,
                'headings' => RawMaterialOrderExportRows::listingHeadings(),
                'lines' => $built['lines'],
                'summary' => $built['summary'],
                'recordCount' => $orders->count(),
            ])->setPaper('a4', 'landscape')->download($filename);
        }

        $built = RawMaterialOrderExportRows::build($orders);

        return Pdf::loadView('raw_material.partials.detail-export-pdf', [
            'title' => $title,
            'headings' => RawMaterialOrderExportRows::headings(),
            'groups' => RawMaterialOrderExportRows::pdfGroups(),
            'lines' => $built['lines'],
            'summary' => $built['summary'],
            'recordCount' => $orders->count(),
            'recordLabel' => 'orders',
            'emptyLabel' => 'No orders',
        ])->setPaper('a4', 'landscape')->download($filename);
    }

    protected function formatOrderPricePerKg(RawMaterialOrder $order): string
    {
        $prices = $order->items
            ->pluck('price')
            ->map(fn ($price) => round((float) $price, 3))
            ->unique()
            ->values();

        if ($prices->isEmpty()) {
            return '—';
        }

        return $prices
            ->map(fn ($price) => '₹ ' . number_format($price, 3))
            ->implode(', ');
    }

    protected static function normalizeSupplierOrderId(Request $request): ?string
    {
        $value = trim((string) $request->input('supplier_order_id', ''));

        return $value !== '' ? $value : null;
    }

    /** @return array<string, mixed> */
    protected function orderFormSharedData(): array
    {
        $suppliers = Supplier::with('supplierBrokers:id')->where('status', 1)->orderBy('name')->get();
        $materials = RawMaterial::with('category')->where('status', 1)->orderBy('name')->get();
        $categories = RawMaterialCategory::where('status', 1)->orderBy('name')->get();

        return [
            'supplier_brokers' => SupplierBroker::where('status', 1)->orderBy('name')->get(),
            'suppliers'        => $suppliers,
            'categories'       => $categories,
            'price_basis_options' => RawMaterialOrderPriceBasis::options(),
            'order_form_config' => [
                'isEdit'     => false,
                'categories' => $categories->map(fn($c) => ['id' => $c->id, 'name' => $c->name])->values(),
                'materials'  => $materials->map(fn($m) => [
                    'id'          => $m->id,
                    'name'        => $m->name,
                    'unit'        => $m->unit,
                    'category_id' => $m->raw_material_category_id,
                    'price'       => (float) $m->last_purchase_price,
                ])->values(),
                'suppliers' => $suppliers->map(fn($s) => [
                    'id'                  => $s->id,
                    'name'                => $s->name,
                    'supplier_broker_ids' => $s->supplierBrokers->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
                ])->values(),
                'oldRows' => [],
            ],
        ];
    }
}
