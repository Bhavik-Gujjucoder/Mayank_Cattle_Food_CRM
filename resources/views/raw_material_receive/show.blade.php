@extends('layouts.main')
@section('title')
    {{ $page_title }}
@endsection
@section('styles')
    @include('raw_material.partials.module-responsive')
@endsection
@section('content')

<div class="raw-material-module">
<div class="card mb-3">
    <div class="card-body">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
            <p class="form-section-title mb-0"><i class="ti ti-truck-delivery me-1"></i>Received Entry</p>
            <div class="d-flex gap-2">
                @if ($receive->isEditable() && auth()->user()->can('edit-raw-material-receive'))
                    <a href="{{ route('raw-material.receive.edit', $receive->id) }}" class="btn btn-warning btn-sm">
                        <i class="ti ti-edit me-1"></i>Edit
                    </a>
                @endif
                @if ($receive->isOnRoad() && auth()->user()->can('edit-raw-material-receive'))
                    <button type="button" class="btn btn-success btn-sm mark-received-btn"
                        data-url="{{ route('raw-material.receive.markReceived', $receive->id) }}"
                        data-received-date="{{ $receive->received_date?->format('Y-m-d') }}"
                        data-on-road-date="{{ $receive->on_road_date?->format('Y-m-d') }}"
                        data-material="{{ $lines->map(fn ($line) => $line->rawMaterial?->name)->filter()->unique()->implode(', ') }}">
                        <i class="ti ti-check me-1"></i>Mark Received
                    </button>
                @endif
                <a href="{{ route('raw-material.receive.index') }}" class="btn btn-light btn-sm">
                    <i class="ti ti-arrow-left me-1"></i>Back
                </a>
            </div>
        </div>
        <div class="row">
            <div class="col-12 col-sm-6 col-md-4 mb-3">
                <label class="col-form-label text-muted">Entry No</label>
                <div class="fw-semibold">{{ $receive->entryNumber() }}</div>
            </div>
            <div class="col-12 col-sm-6 col-md-4 mb-3">
                <label class="col-form-label text-muted">Supplier</label>
                <div class="fw-semibold">{{ $receive->order?->supplier?->name ?? '—' }}</div>
            </div>
            <div class="col-12 col-sm-6 col-md-4 mb-3">
                <label class="col-form-label text-muted">Transport</label>
                <div class="fw-semibold">{{ $receive->transport ?: '—' }}</div>
            </div>
            <div class="col-12 col-sm-6 col-md-4 mb-3">
                <label class="col-form-label text-muted">Vehicle Number</label>
                <div class="fw-semibold">{{ $receive->vehicle_number ?: '—' }}</div>
            </div>
            <div class="col-12 col-sm-6 col-md-4 mb-3">
                <label class="col-form-label text-muted">Bill No</label>
                <div class="fw-semibold">{{ $receive->bill_no ?: '—' }}</div>
            </div>
            <div class="col-12 col-sm-6 col-md-4 mb-3">
                <label class="col-form-label text-muted">On Road Date</label>
                <div class="fw-semibold">{{ $receive->on_road_date?->format('d M Y') ?? '—' }}</div>
            </div>
            <div class="col-12 col-sm-6 col-md-4 mb-3">
                <label class="col-form-label text-muted">Received Date</label>
                <div class="fw-semibold">{{ $receive->received_date?->format('d M Y') ?? '—' }}</div>
            </div>
            <div class="col-12 col-sm-6 col-md-4 mb-3">
                <label class="col-form-label text-muted">Status</label>
                <div>{!! $receive->statusBadge() !!}</div>
            </div>
            <div class="col-12 col-sm-6 col-md-4 mb-3">
                <label class="col-form-label text-muted">Payment</label>
                <div>{!! $receive->paymentStatusBadge() !!}</div>
            </div>
        </div>
    </div>
</div>

@foreach ($lines as $line)
<div class="card mb-3">
    <div class="card-body">
        <p class="form-section-title"><i class="ti ti-list-details me-1"></i>{{ $lines->count() > 1 ? 'Product '.$loop->iteration : 'Product' }}</p>
        <div class="row">
            <div class="col-12 col-sm-6 col-md-4 mb-3">
                <label class="col-form-label text-muted">Order ID</label>
                <div class="fw-semibold">
                    @if ($line->order)
                        <a href="{{ route('raw-material.order.show', $line->order->id) }}">
                            {{ $line->order->order_unique_id }}
                        </a>
                    @else
                        —
                    @endif
                </div>
            </div>
            <div class="col-12 col-sm-6 col-md-4 mb-3">
                <label class="col-form-label text-muted">Supplier Order ID</label>
                <div class="fw-semibold">{{ $line->order?->supplier_order_id ?: '—' }}</div>
            </div>
            <div class="col-12 col-sm-6 col-md-4 mb-3">
                <label class="col-form-label text-muted">Advance Payment</label>
                <div class="fw-semibold">₹ {{ number_format((float) ($line->order?->advance_payment ?? 0), 2) }}</div>
            </div>
            <div class="col-12 col-sm-6 col-md-4 mb-3">
                <label class="col-form-label text-muted">Remaining</label>
                <div class="fw-semibold">₹ {{ number_format($line->order?->remainingAmount() ?? 0, 2) }}</div>
            </div>
            <div class="col-12 col-sm-6 col-md-4 mb-3">
                <label class="col-form-label text-muted">Category</label>
                <div class="fw-semibold">{{ $line->rawMaterial?->category?->name ?? '—' }}</div>
            </div>
            <div class="col-12 col-sm-6 col-md-4 mb-3">
                <label class="col-form-label text-muted">Material</label>
                <div class="fw-semibold">{{ $line->rawMaterial?->name ?? '—' }}</div>
            </div>
            <div class="col-12 col-sm-6 col-md-4 mb-3">
                <label class="col-form-label text-muted">Quantity</label>
                <div class="fw-semibold">{{ rmQtyFormat($line->qty) }} tons</div>
            </div>
            <div class="col-12 col-sm-6 col-md-4 mb-3">
                <label class="col-form-label text-muted">Freight</label>
                <div class="fw-semibold">@include('raw_material.partials.receive-freight-display', ['receive' => $line])</div>
            </div>
            <div class="col-12 col-sm-6 col-md-4 mb-3">
                <label class="col-form-label text-muted">Order Date</label>
                <div class="fw-semibold">{{ $line->order?->order_date?->format('d M Y') ?? '—' }}</div>
            </div>
        </div>
        @if ($line->orderItem)
        <p class="form-section-title">Order Item Details</p>
        <div class="row">
            <div class="col-12 col-sm-6 col-md-3 mb-3">
                <label class="col-form-label text-muted">Total Qty</label>
                <div class="fw-semibold">{{ rmQtyFormat($line->orderItem->total_qty) }} tons</div>
            </div>
            <div class="col-12 col-sm-6 col-md-3 mb-3">
                <label class="col-form-label text-muted">Pending Qty</label>
                <div class="fw-semibold">{{ rmQtyFormat($line->orderItem->pending_qty) }} tons</div>
            </div>
            <div class="col-12 col-sm-6 col-md-3 mb-3">
                <label class="col-form-label text-muted">Received Qty</label>
                <div class="fw-semibold">{{ rmQtyFormat($line->orderItem->received_qty) }} tons</div>
            </div>
            <div class="col-12 col-sm-6 col-md-3 mb-3">
                <label class="col-form-label text-muted">Price / kg</label>
                <div class="fw-semibold">₹ {{ number_format($line->orderItem->price, 3) }}</div>
            </div>
        </div>
        @endif
    </div>
</div>
@endforeach
</div>
@include('raw_material_receive.partials.mark-received-modal')

@endsection
