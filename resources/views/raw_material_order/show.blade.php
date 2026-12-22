@extends('layouts.main')
@section('title')
    {{ $page_title }}
@endsection
@section('styles')
    @include('raw_material.partials.module-responsive')
    <style>
        .raw-material-module .write-off-cell {
            min-width: 12.5rem;
            width: 12.5rem;
            vertical-align: top;
        }
        .raw-material-module .write-off-row {
            display: flex;
            align-items: center;
            gap: 0.35rem;
        }
        .raw-material-module .write-off-input {
            width: 6.5rem;
            min-width: 6.5rem;
            flex: 0 0 6.5rem;
        }
        .raw-material-module .write-off-input::-webkit-outer-spin-button,
        .raw-material-module .write-off-input::-webkit-inner-spin-button {
            -webkit-appearance: none;
            margin: 0;
        }
        .raw-material-module .write-off-input {
            -moz-appearance: textfield;
            appearance: textfield;
        }
        .raw-material-module .write-off-save {
            flex: 0 0 auto;
            white-space: nowrap;
        }
        .raw-material-module .write-off-meta,
        .raw-material-module .write-off-feedback {
            margin-top: 0.3rem;
            font-size: 0.75rem;
            line-height: 1.35;
            white-space: normal;
        }
        .raw-material-module .write-off-meta {
            color: #6c757d;
        }
        .raw-material-module .write-off-feedback {
            color: #dc3545;
            max-width: 12rem;
        }
    </style>
@endsection
@section('content')

<div class="raw-material-module">
<div class="card mb-3">
    <div class="card-body">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
            <p class="form-section-title mb-0"><i class="ti ti-file-description me-1"></i>Purchase Order</p>
            <div class="d-flex gap-2">
                @if ($order->isEditable() && auth()->user()->can('edit-raw-material-purchas-order'))
                    <a href="{{ route('raw-material.order.edit', $order->id) }}" class="btn btn-warning btn-sm">
                        <i class="ti ti-edit me-1"></i>Edit
                    </a>
                @endif
                <a href="{{ route('raw-material.order.exportPdf', $order->id) }}" class="btn btn-outline-primary btn-sm">
                    <i class="ti ti-file-type-pdf me-1"></i>Export PDF
                </a>
                <a href="{{ route('raw-material.order.index') }}" class="btn btn-light btn-sm">
                    <i class="ti ti-arrow-left me-1"></i>Back
                </a>
            </div>
        </div>
        <div class="row">
            <div class="col-12 col-sm-6 col-md-3 mb-3">
                <label class="col-form-label text-muted">Order ID</label>
                <div class="fw-semibold">{{ $order->order_unique_id }}</div>
            </div>
            <div class="col-12 col-sm-6 col-md-3 mb-3">
                <label class="col-form-label text-muted">Supplier Broker</label>
                <div class="fw-semibold">{{ $order->supplierBroker?->name ?? '—' }}</div>
            </div>
            <div class="col-12 col-sm-6 col-md-3 mb-3">
                <label class="col-form-label text-muted">Supplier</label>
                <div class="fw-semibold">{{ $order->supplier?->name ?? '—' }}</div>
            </div>
            <div class="col-12 col-sm-6 col-md-3 mb-3">
                <label class="col-form-label text-muted">Supplier Order ID</label>
                <div class="fw-semibold">{{ $order->supplier_order_id ?: '—' }}</div>
            </div>
            <div class="col-12 col-sm-6 col-md-3 mb-3">
                <label class="col-form-label text-muted">Order Date</label>
                <div class="fw-semibold">{{ $order->order_date?->format('d M Y') ?? '—' }}</div>
            </div>
            <div class="col-12 col-sm-6 col-md-3 mb-3">
                <label class="col-form-label text-muted">Price Basis</label>
                <div class="fw-semibold">{{ $order->price_basis ?: '—' }}</div>
            </div>
            <div class="col-12 col-sm-6 col-md-3 mb-3">
                <label class="col-form-label text-muted">Status</label>
                <div>{!! $order->statusBadge() !!}</div>
            </div>
            <div class="col-12 col-sm-6 col-md-3 mb-3">
                <label class="col-form-label text-muted">Total Qty</label>
                <div class="fw-semibold">{{ rmQtyFormat($order->total_qty ?? 0) }} tons</div>
            </div>
            <div class="col-12 col-sm-6 col-md-3 mb-3">
                <label class="col-form-label text-muted">Extra Qty</label>
                <div class="fw-semibold">{{ rmQtyFormat($order->extraQtyTotal()) }} tons</div>
            </div>
            <div class="col-12 col-sm-6 col-md-3 mb-3">
                <label class="col-form-label text-muted">Total Price</label>
                <div class="fw-semibold">₹ {{ number_format($order->total_price ?? 0, 2) }}</div>
            </div>
            <div class="col-12 col-sm-6 col-md-3 mb-3">
                <label class="col-form-label text-muted">Advance Payment</label>
                @if ((int) $order->status !== 3 && auth()->user()->can('edit-raw-material-purchas-order'))
                    <form action="{{ route('raw-material.order.update-advance-payment', $order->id) }}" method="POST" class="d-flex gap-2 align-items-start">
                        @csrf
                        @method('PATCH')
                        <div class="flex-grow-1">
                            <input type="number" name="advance_payment" step="0.01" min="0"
                                   value="{{ old('advance_payment', number_format((float) ($order->advance_payment ?? 0), 2, '.', '')) }}"
                                   class="form-control form-control-sm @error('advance_payment') is-invalid @enderror"
                                   placeholder="0.00">
                            @error('advance_payment')
                                <div class="invalid-feedback d-block">{{ $message }}</div>
                            @enderror
                        </div>
                        <button type="submit" class="btn btn-sm btn-outline-primary text-nowrap">
                            <i class="ti ti-device-floppy"></i>
                        </button>
                    </form>
                @else
                    <div class="fw-semibold">₹ {{ number_format($order->advance_payment ?? 0, 2) }}</div>
                @endif
            </div>
            <div class="col-12 col-sm-6 col-md-3 mb-3">
                <label class="col-form-label text-muted">Remaining</label>
                <div class="fw-semibold">₹ {{ number_format($order->remainingAmount(), 2) }}</div>
            </div>
            <div class="col-12 col-sm-6 col-md-3 mb-3">
                <label class="col-form-label text-muted">Total Freight</label>
                <div class="fw-semibold">₹ {{ number_format($order->total_freight ?? 0, 2) }}</div>
            </div>
        </div>
    </div>
</div>

<div class="card mb-3">
    <div class="card-body">
        <p class="form-section-title"><i class="ti ti-packages me-1"></i>Order Items</p>
        <div class="table-responsive custom-table">
            <table class="table table-bordered">
                <thead class="thead-light">
                    <tr>
                        <th>Sr No</th>
                        <th>Category</th>
                        <th>Material</th>
                        <th>Total Qty (tons)</th>
                        <th>Extra Qty</th>
                        <th>Pending Qty</th>
                        <th>Write Off</th>
                        <th>Received Qty</th>
                        <th>Price/kg</th>
                        <th>Avg Price/kg</th>
                        <th>Tax (%)</th>
                        <th>Tax (₹)</th>
                        <th>Other Expense</th>
                        <th>TDS (amount)</th>
                        <th>Total Price</th>
                        <th>Pending Price</th>
                        <th>Received Price</th>
                        <th>Freight</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($order->items as $index => $item)
                        <tr>
                            <td>{{ $index + 1 }}</td>
                            <td>{{ $item->rawMaterial?->category?->name ?? '—' }}</td>
                            <td>{{ $item->rawMaterial?->name ?? '—' }}</td>
                            <td>{{ rmQtyFormat($item->total_qty) }}</td>
                            <td>{{ rmQtyFormat($item->extra_qty) }}</td>
                            <td>{{ rmQtyFormat($item->pending_qty) }}</td>
                            <td class="write-off-cell">
                                @php
                                    $writeOffMax = \App\Services\RawMaterialCacheService::itemWriteOffMax($item);
                                    $writeOffError = (string) old('raw_material_order_item_id') === (string) $item->id
                                        ? $errors->first('write_off_qty')
                                        : '';
                                    $writeOffValue = $writeOffError !== ''
                                        ? old('write_off_qty')
                                        : rmQtyInput($item->write_off_qty);
                                @endphp
                                @if ((int) $order->status !== 3 && (int) $item->status !== 3 && auth()->user()->can('edit-raw-material-purchas-order') && ($writeOffMax > 0 || rmQty($item->write_off_qty) > 0))
                                    <form action="{{ route('raw-material.order.write-off', $order->id) }}" method="POST" class="write-off-form" novalidate>
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="raw_material_order_item_id" value="{{ $item->id }}">
                                        <div class="write-off-row">
                                            <input type="number" name="write_off_qty" class="form-control form-control-sm write-off-input @if($writeOffError !== '') is-invalid @endif" min="0" step="0.001" data-max="{{ rmQtyInput($writeOffMax) }}" value="{{ $writeOffValue }}" aria-label="Write off quantity" inputmode="decimal">
                                            <button type="submit" class="btn btn-sm btn-primary write-off-save">Save</button>
                                        </div>
                                        <div class="write-off-meta">Max {{ rmQtyFormat($writeOffMax) }} tons</div>
                                        <div class="write-off-feedback @if($writeOffError === '') d-none @endif">{{ $writeOffError }}</div>
                                    </form>
                                @else
                                    {{ rmQtyFormat($item->write_off_qty) }}
                                @endif
                            </td>
                            <td>{{ rmQtyFormat($item->received_qty) }}</td>
                            <td>₹ {{ number_format($item->price, 3) }}</td>
                            <td>₹ {{ number_format($item->price_avg, 3) }}</td>
                            <td>{{ number_format((float) $item->tax_percent, 2) }}%</td>
                            <td>₹ {{ number_format(\App\Services\RawMaterialCacheService::itemTaxAmount($item), 2) }}</td>
                            <td>₹ {{ number_format($item->other_expense, 2) }}</td>
                            <td>₹ {{ number_format($item->tds_amount, 2) }}</td>
                            <td>₹ {{ number_format($item->totalAmount(), 2) }}</td>
                            <td>₹ {{ number_format($item->pendingAmount(), 2) }}</td>
                            <td>₹ {{ number_format($item->received_price, 2) }}</td>
                            <td>₹ {{ number_format($item->total_freight, 2) }}</td>
                            <td>{!! $item->statusBadge() !!}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="19" class="text-center text-muted py-4">No items found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <p class="text-muted small mb-0 mt-2">Total Price = (Qty × 1000 × Price/kg) + Tax ₹ + Other Expense − TDS. Extra qty is taxed; Other Expense and TDS apply once on ordered qty.</p>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <p class="form-section-title"><i class="ti ti-truck-delivery me-1"></i>Receive Entries</p>
        <div class="table-responsive custom-table">
            <table class="table table-bordered">
                <thead class="thead-light">
                    <tr>
                        <th>Sr No</th>
                        <th>Material</th>
                        <th>Qty (tons)</th>
                        <th>Freight</th>
                        <th>Transport</th>
                        <th>Bill No</th>
                        <th>On Road Date</th>
                        <th>Received Date</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($order->receives as $index => $receive)
                        <tr>
                            <td>{{ $index + 1 }}</td>
                            <td>{{ $receive->rawMaterial?->name ?? '—' }}</td>
                            <td>{{ rmQtyFormat($receive->qty) }}</td>
                            <td>@include('raw_material.partials.receive-freight-display', ['receive' => $receive])</td>
                            <td>{{ $receive->transport ?: '—' }}</td>
                            <td>{{ $receive->bill_no ?: '—' }}</td>
                            <td>{{ $receive->on_road_date?->format('d M Y') ?? '—' }}</td>
                            <td>{{ $receive->received_date?->format('d M Y') ?? '—' }}</td>
                            <td>{!! $receive->statusBadge() !!}</td>
                            <td>
                                <a href="{{ route('raw-material.receive.show', $receive->id) }}" class="btn btn-sm btn-info">
                                    <i class="ti ti-eye"></i>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="text-center text-muted py-4">No receive entries yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
</div>

@endsection

@section('script')
<script>
    document.querySelectorAll('.write-off-form').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            var input = form.querySelector('[name="write_off_qty"]');
            var feedback = form.querySelector('.write-off-feedback');
            var max = parseFloat(input.getAttribute('data-max'));
            var raw = String(input.value).trim();
            var value = raw === '' ? NaN : Number(raw);
            var message = '';

            input.classList.remove('is-invalid');
            if (raw === '' || Number.isNaN(value) || value < 0) {
                message = 'Enter a quantity of 0 or more, with at most 3 decimal places.';
            } else if ((raw.split('.')[1] || '').length > 3) {
                message = 'Use at most 3 decimal places.';
            } else if (value > max + 0.0000001) {
                message = 'Cannot exceed ' + input.getAttribute('data-max') + ' tons. On Road quantity has to be received, cancelled, or deleted first.';
            }

            if (message !== '') {
                event.preventDefault();
                input.classList.add('is-invalid');
                feedback.textContent = message;
                feedback.classList.remove('d-none');
                return;
            }

            feedback.textContent = '';
            feedback.classList.add('d-none');
        });
    });
</script>
@endsection
