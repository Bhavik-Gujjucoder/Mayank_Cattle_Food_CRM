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
use App\Services\RawMaterialCacheService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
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
                        '(raw_material_receives.qty * (select price from raw_material_order_items where raw_material_order_items.id = raw_material_receives.raw_material_order_item_id)) '.$direction
                    );
                })
                ->addIndexColumn()
                ->addColumn('supplier_name', fn($row) => e($row->order?->supplier?->name ?? '—'))
                ->addColumn('order_date', fn($row) => $row->order?->order_date?->format('d M Y') ?? '—')
                ->addColumn('material_name', fn($row) => e($row->rawMaterial?->name ?? '—'))
                ->editColumn('qty', fn($row) => rmQtyFormat($row->qty))
                ->addColumn('price_amount', fn($row) => $this->priceAmountHtml($row))
                ->editColumn('freight', fn($row) => RawMaterialCacheService::receiveFreightHtml($row))
                ->editColumn('vehicle_number', fn($row) => e($row->vehicle_number ?: '—'))
                ->editColumn('transport', fn($row) => e($row->transport ?: '—'))
                ->editColumn('bill_no', fn($row) => e($row->bill_no ?: '—'))
                ->editColumn('on_road_date', fn($row) => $row->on_road_date?->format('d M Y') ?? '—')
                ->editColumn('received_date', fn($row) => $row->received_date?->format('d M Y') ?? '—')
                ->editColumn('status', fn($row) => $row->statusBadge())
                ->addColumn('payment_status', fn($row) => $row->paymentStatusBadge())
                ->addColumn('action', function ($row) use ($canView, $canEdit, $canDelete) {
                    $view   = $canView
                        ? '<a href="' . route('raw-material.receive.show', $row->id) . '" class="dropdown-item"><i class="ti ti-eye text-info"></i> View</a>'
                        : '';
                    $edit   = ($row->isEditable() && $canEdit)
                        ? '<a href="' . route('raw-material.receive.edit', $row->id) . '" class="dropdown-item"><i class="ti ti-edit text-warning"></i> Edit</a>' : '';
                    $mark   = ($row->isOnRoad() && $canEdit)
                        ? '<a href="javascript:void(0)" class="dropdown-item mark-received-btn" data-url="' . route('raw-material.receive.markReceived', $row->id) . '" data-received-date="' . e($row->received_date?->format('Y-m-d') ?? '') . '" data-on-road-date="' . e($row->on_road_date?->format('Y-m-d') ?? '') . '" data-material="' . e($row->rawMaterial?->name ?? '') . '"><i class="ti ti-check text-success"></i> Mark Received</a>' : '';
                    $cancel = ($row->isOnRoad() && $canEdit)
                        ? '<a href="javascript:void(0)" class="dropdown-item cancel-receive-btn" data-url="' . route('raw-material.receive.cancel', $row->id) . '"><i class="ti ti-ban text-danger"></i> Cancel</a>' : '';
                    $delete = $canDelete
                        ? '<a href="javascript:void(0)" class="dropdown-item delete-btn" data-id="' . $row->id . '"><i class="ti ti-trash text-danger"></i> Delete</a>
                           <form action="' . route('raw-material.receive.destroy', $row->id) . '" method="POST" class="delete-form" id="delete-form-' . $row->id . '">' . csrf_field() . method_field('DELETE') . '</form>' : '';

                    return '<div class="dropdown table-action"><a href="#" class="action-icon" data-bs-toggle="dropdown"><i class="fa fa-ellipsis-v"></i></a><div class="dropdown-menu dropdown-menu-right">' . $view . $edit . $mark . $cancel . $delete . '</div></div>';
                })
                ->rawColumns(['price_amount', 'freight', 'status', 'payment_status', 'action'])
                ->with('qty_summary', $qtySummary)
                ->make(true);
        }

        return view('raw_material_receive.index', $data);
    }

    public function create()
    {
        $data['page_title'] = 'Add Received Entry';
        $data = array_merge($data, $this->receiveFormLookups());

        return view('raw_material_receive.create', $data);
    }

    public function store(StoreRawMaterialReceiveRequest $request)
    {
        $item = RawMaterialOrderItem::findOrFail($request->raw_material_order_item_id);

        RawMaterialReceive::create($this->receiveAttributes($request, $item));

        return redirect()->route('raw-material.receive.index')->with('success', 'Receive entry created successfully.');
    }

    public function show(RawMaterialReceive $raw_material_receive)
    {
        $data['page_title'] = 'View Received Entry';
        $data['receive']    = $raw_material_receive->load(['order.supplier', 'rawMaterial.category', 'orderItem']);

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
        $data = array_merge($data, $this->receiveFormLookups($raw_material_receive));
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
    protected function receiveAttributes(Request $request, RawMaterialOrderItem $item): array
    {
        $vehicle = trim((string) $request->input('vehicle_number', ''));
        $transport = trim((string) $request->input('transport', ''));
        $billNo = trim((string) $request->input('bill_no', ''));
        $status = (int) $request->status;

        return [
            'raw_material_id'            => $item->raw_material_id,
            'raw_material_order_id'      => $request->raw_material_order_id,
            'raw_material_order_item_id' => $request->raw_material_order_item_id,
            'qty'                        => rmQty($request->qty),
            'freight'                    => $request->freight ?? 0,
            'vehicle_number'             => $vehicle !== '' ? $vehicle : null,
            'transport'                  => $transport !== '' ? $transport : null,
            'bill_no'                    => $billNo !== '' ? $billNo : null,
            'on_road_date'               => $request->on_road_date,
            'received_date'              => $status === 1 ? $request->received_date : null,
            'status'                     => $status,
            'payment_status'             => (int) $request->input('payment_status', 0),
        ];
    }

    protected function priceAmountHtml(RawMaterialReceive $receive): string
    {
        $item = $receive->orderItem;
        if (! $item) {
            return '—';
        }

        $price = (float) $item->price;
        $total = RawMaterialCacheService::qtyMaterialAmount((float) $receive->qty, $price);

        return '₹ ' . number_format($price, 3) . '/kg'
            . '<br><small class="text-muted">Total: ₹ ' . number_format($total, 2) . '</small>';
    }

    /** @return array{supplier_brokers: \Illuminate\Support\Collection, suppliers: \Illuminate\Support\Collection, receivable_orders: \Illuminate\Support\Collection} */
    protected function receiveFormLookups(?RawMaterialReceive $editingReceive = null): array
    {
        $orders = RawMaterialCacheService::receivableOrders($editingReceive);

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
            'receivable_orders' => $orders->map(function (RawMaterialOrder $order) use ($editingReceive) {
                $items = $order->items
                    ->filter(function (RawMaterialOrderItem $item) use ($editingReceive) {
                        if ((int) $item->status === 3) {
                            return false;
                        }

                        $isCurrent = $editingReceive
                            && (int) $editingReceive->raw_material_order_item_id === (int) $item->id;
                        $excludeQty = $isCurrent ? rmQty($editingReceive->qty) : 0;

                        return $isCurrent || RawMaterialCacheService::itemHasOrderedRemaining($item, $excludeQty);
                    })
                    ->map(function (RawMaterialOrderItem $item) use ($editingReceive) {
                        $isCurrent = $editingReceive
                            && (int) $editingReceive->raw_material_order_item_id === (int) $item->id;
                        $excludeQty = $isCurrent ? rmQty($editingReceive->qty) : 0;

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

    public function update(UpdateRawMaterialReceiveRequest $request, RawMaterialReceive $raw_material_receive)
    {
        if (! $raw_material_receive->isEditable()) {
            return redirect()->route('raw-material.receive.index')->with('error', 'Cancelled entries cannot be edited.');
        }

        $item = RawMaterialOrderItem::findOrFail($request->raw_material_order_item_id);

        $raw_material_receive->update($this->receiveAttributes($request, $item));

        return redirect()->route('raw-material.receive.index')->with('success', 'Receive entry updated successfully.');
    }

    public function destroy(RawMaterialReceive $raw_material_receive)
    {
        $raw_material_receive->delete();

        return redirect()->route('raw-material.receive.index')->with('success', 'Receive entry deleted successfully.');
    }

    public function markReceived(Request $request, RawMaterialReceive $raw_material_receive)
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

        $raw_material_receive->update([
            'status' => 1,
            'received_date' => $date,
            'on_road_date' => $onRoadDate,
        ]);

        return redirect()->back()->with('success', 'Entry marked as received.');
    }

    public function cancel(RawMaterialReceive $raw_material_receive)
    {
        if (! $raw_material_receive->isOnRoad()) {
            return redirect()->back()->with('error', 'Only on-road entries can be cancelled.');
        }

        $raw_material_receive->update(['status' => 2]);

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
            'recordCount' => $receives->count(),
            'recordLabel' => 'entries',
            'emptyLabel' => 'No receive entries',
        ])->setPaper('a4', 'landscape');

        return $pdf->download($filename);
    }
}
