@php
    use App\Models\CreditNote;
    use App\Services\PaymentReceivableService;

    $returns = $returns ?? CreditNote::query()->forDisplay()->whereRaw('0 = 1')->get();
    $balances = [];
@endphp
@if ($returns->isNotEmpty())
    <div class="mt-3">
        <div class="fw-semibold mb-1">Returns</div>
        <div class="small text-muted mb-2">The dispatched bags stay on the trip. This is the order, product, and money that changed the bill.</div>
        <div class="table-responsive">
            <table class="table table-sm table-bordered align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Order</th>
                        <th>Trip</th>
                        <th>Product</th>
                        <th class="text-center">Bags</th>
                        <th class="text-end">Return amount</th>
                        <th class="text-end">Cut from bill</th>
                        <th class="text-end">Credited to dealer</th>
                        <th class="text-end">To pay now</th>
                    </tr>
                </thead>
                <tbody>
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
                        <tr>
                            <td>
                                @if ($note->order_id)
                                    <a href="{{ route('dispatch.orderHistory', $note->order_id) }}">{{ $note->order?->unique_order_id ?? 'Order' }}</a>
                                @else
                                    —
                                @endif
                            </td>
                            <td>
                                @if ($note->dispatch_trip_id)
                                    <a href="{{ route('dispatch.index', ['trip_id' => $note->dispatch_trip_id]) }}">{{ $note->trip?->label() ?? ('DD-'.$note->dispatch_trip_id) }}</a>
                                    @if ($dailyUrl)
                                        <div><a class="small" href="{{ $dailyUrl }}">Daily dispatch</a></div>
                                    @endif
                                @else
                                    —
                                @endif
                            </td>
                            <td>{{ $note->product?->name ?? '—' }}</td>
                            <td class="text-center">{{ (int) $note->bags }}</td>
                            <td class="text-end">₹ {{ number_format((float) $note->amount, 2) }}</td>
                            <td class="text-end">₹ {{ number_format((float) ($note->cut_amount ?? 0), 2) }}</td>
                            <td class="text-end">₹ {{ number_format((float) ($note->earn_amount ?? 0), 2) }}</td>
                            <td class="text-end">{{ $toPay === null ? '—' : '₹ '.number_format((float) $toPay, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif
