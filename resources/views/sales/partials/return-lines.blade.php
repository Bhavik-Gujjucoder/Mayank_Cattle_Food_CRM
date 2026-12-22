@php
    use App\Models\CreditNote;
    use App\Services\PaymentReceivableService;

    $returns = $returns ?? CreditNote::query()->forDisplay()->whereRaw('0 = 1')->get();
    $balances = [];
@endphp
@if ($returns->isNotEmpty())
    <div class="sales-return-panel">
        <div class="sales-return-head">
            <span class="sales-return-title"><i class="ti ti-arrow-back-up"></i>Returns</span>
            <span class="sales-return-note">Returned bags and Contract KG go back to pending. Unpaid bills are reduced. Paid bills credit the dealer.</span>
        </div>
        <div class="sales-return-list">
            @foreach ($returns as $note)
                @php
                    $balanceKey = $note->dispatch_trip_id ? 'trip-'.$note->dispatch_trip_id : 'dispatch-'.$note->dispatch_id;
                    if (! array_key_exists($balanceKey, $balances)) {
                        if ($note->trip) {
                            $balances[$balanceKey] = app(PaymentReceivableService::class)->summarizeTrip($note->trip)['balance_due'];
                        } elseif ($note->dispatch) {
                            $balances[$balanceKey] = app(PaymentReceivableService::class)->balanceDue($note->dispatch);
                        } else {
                            $balances[$balanceKey] = null;
                        }
                    }
                    $toPay = $balances[$balanceKey];
                    $dailyUrl = $note->trip?->dispatch_date
                        ? route('weekly-report.index', ['date' => $note->trip->dispatch_date->toDateString()])
                        : null;
                @endphp
                <article class="sales-return-card">
                    <div class="sales-return-links">
                        @if ($note->order_id)
                            <a href="{{ route('dispatch.orderHistory', $note->order_id) }}">{{ $note->order?->unique_order_id ?? 'Order' }}</a>
                        @endif
                        @if ($note->dispatch_trip_id)
                            <a href="{{ route('dispatch.index', ['trip_id' => $note->dispatch_trip_id]) }}">{!! $note->trip?->displayLabelHtml() ?? e('DD-'.$note->dispatch_trip_id) !!}</a>
                            @if ($dailyUrl)
                                <a href="{{ $dailyUrl }}">Daily dispatch</a>
                            @endif
                        @endif
                    </div>
                    <div class="sales-return-product">{{ $note->product?->name ?? '—' }}</div>
                    <div class="sales-return-metrics">
                        <div class="sales-return-metric"><span>Bags</span><strong>{{ (int) $note->bags }}</strong></div>
                        <div class="sales-return-metric"><span>Return amount</span><strong>₹ {{ number_format((float) $note->amount, 2) }}</strong></div>
                        <div class="sales-return-metric"><span>Cut from bill</span><strong>₹ {{ number_format((float) ($note->cut_amount ?? 0), 2) }}</strong></div>
                        <div class="sales-return-metric"><span>Credited</span><strong>₹ {{ number_format((float) ($note->earn_amount ?? 0), 2) }}</strong></div>
                        <div class="sales-return-metric sales-return-metric--due">
                            <span>To pay now</span>
                            <strong>{{ $toPay === null ? '—' : '₹ '.number_format((float) $toPay, 2) }}</strong>
                        </div>
                    </div>
                </article>
            @endforeach
        </div>
    </div>
@endif
