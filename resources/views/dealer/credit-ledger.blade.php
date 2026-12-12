@extends('layouts.main')
@section('title', $page_title)
@section('content')
<div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <div class="text-muted small">Dealer credit ledger</div>
            <h5 class="mb-0">{{ $dealer->user?->name ?? $dealer->firm_shop_name }}</h5>
        </div>
        <div class="text-end">
            <div class="text-muted small">Free credit</div>
            <div class="fw-bold">₹ {{ number_format($free, 2) }}</div>
        </div>
    </div>
    <div class="card-body">
        <p class="text-muted small">Each row says where the credit came from and, when it was used, which order and trip took it.</p>
        <div class="table-responsive">
            <table class="table table-sm table-bordered align-middle">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Type</th>
                        <th class="text-end">Amount</th>
                        <th>From</th>
                        <th>To</th>
                        <th>Note</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($entries as $entry)
                        <tr>
                            <td>{{ $entry->created_at?->format('d M Y, h:i A') }}</td>
                            <td>{{ $entry->typeLabel() }}</td>
                            <td class="text-end">₹ {{ number_format((float) $entry->amount, 2) }}</td>
                            <td>
                                {{ $entry->fromOrder?->unique_order_id ?? '—' }}
                                @if ($entry->fromTrip)
                                    <div class="small text-muted">{!! $entry->fromTrip->displayLabelHtml() !!}</div>
                                @endif
                            </td>
                            <td>
                                {{ $entry->toOrder?->unique_order_id ?? '—' }}
                                @if ($entry->toTrip)
                                    <div class="small text-muted">{!! $entry->toTrip->displayLabelHtml() !!}</div>
                                @endif
                            </td>
                            <td>{{ $entry->note }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-muted text-center">No credit movements yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <a href="{{ route('dealer.index') }}" class="btn btn-light">Back to dealers</a>
    </div>
</div>
@endsection
