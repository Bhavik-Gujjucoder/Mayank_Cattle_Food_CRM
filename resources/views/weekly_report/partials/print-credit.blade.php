@if (($allocations ?? collect())->isNotEmpty() || ($notes ?? collect())->isNotEmpty())
    <tr>
        <td colspan="15" style="padding:6px 4px; background:#fff;">
            @if (($allocations ?? collect())->isNotEmpty())
                <div class="wr-print-extra wr-print-extra--credit">
                    <div class="wr-print-extra-title">Credit reserved — set aside on the order and used on a trip. This is not a bag return.</div>
                    <table>
                        <thead>
                            <tr>
                                <th>Order</th>
                                <th>Reserved</th>
                                <th>Used on trips</th>
                                <th>Pending</th>
                                <th>Order amount</th>
                                <th>Final after credit</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($allocations as $allocation)
                                @php
                                    $goods = (float) ($allocation->order?->grand_total ?? 0);
                                    $reserved = (float) $allocation->amount;
                                @endphp
                                <tr>
                                    <td>{{ $allocation->order?->unique_order_id ?? '—' }}</td>
                                    <td>{{ number_format($reserved, 2) }}</td>
                                    <td>{{ number_format((float) $allocation->amount_used, 2) }}</td>
                                    <td>{{ number_format($allocation->pending(), 2) }}</td>
                                    <td>{{ number_format($goods, 2) }}</td>
                                    <td>{{ number_format(max(0, $goods - $reserved), 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @if (($notes ?? collect())->isNotEmpty())
                <div class="wr-print-extra wr-print-extra--return">
                    <div class="wr-print-extra-title">Return history — dispatched bags stay on the trip. These lines are what changed the bill.</div>
                    <table>
                        <thead>
                            <tr>
                                <th>Order</th>
                                <th>Trip</th>
                                <th>Product</th>
                                <th>Bags</th>
                                <th>Return amount</th>
                                <th>Cut from bill</th>
                                <th>Credited</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($notes as $note)
                                <tr>
                                    <td>{{ $note->order?->unique_order_id ?? '—' }}</td>
                                    <td>{!! $note->trip?->displayLabelHtml() ?? e($note->dispatch_trip_id ? 'DD-'.$note->dispatch_trip_id : '—') !!}</td>
                                    <td>{{ $note->product?->name ?? '—' }}</td>
                                    <td>{{ (int) $note->bags }}</td>
                                    <td>{{ number_format((float) $note->amount, 2) }}</td>
                                    <td>{{ number_format((float) ($note->cut_amount ?? 0), 2) }}</td>
                                    <td>{{ number_format((float) ($note->earn_amount ?? 0), 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </td>
    </tr>
@endif
