@php
    use App\Services\DeliveryPendingPaymentsReportService;
    use App\Services\PaymentReceivableService;

    $rows = $section['rows'] ?? [];
    $brandTitle = DeliveryPendingPaymentsReportService::formatBrandSectionTitle($section['brand_name'] ?? '');
    $dealerCount = count($rows);
@endphp

<section class="dpp-brand-section">
    <div class="dpp-brand-section-head">
        <h6 class="dpp-brand-section-title mb-0">{{ $brandTitle }}</h6>
        <span class="badge bg-light text-dark">{{ $dealerCount }} {{ $dealerCount === 1 ? 'dealer' : 'dealers' }}</span>
    </div>

    <div class="table-responsive custom-table dpp-table-wrap d-none d-md-block">
        <table class="table mb-0 dpp-report-table">
            <thead class="thead-light">
                <tr>
                    <th class="dpp-col-city dpp-sortable" data-sort="text">City</th>
                    <th class="dpp-col-dealer dpp-sortable" data-sort="text">Dealer</th>
                    <th class="dpp-col-order dpp-sortable" data-sort="text">Broker</th>
                    <th class="dpp-col-amount text-end dpp-sortable" data-sort="number">Late Fee</th>
                    <th class="dpp-col-amount text-end dpp-sortable" data-sort="number">Balance Due</th>
                    <th class="dpp-col-days dpp-sortable" data-sort="number">Pending Payment Days</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr>
                        <td data-sort="{{ $row['city_name'] }}">{{ $row['city_name'] }}</td>
                        <td data-sort="{{ $row['dealer_name'] }}">{{ $row['dealer_name'] }}</td>
                        <td data-sort="{{ $row['broker_name'] ?? '' }}">{{ $row['broker_name'] ?? '—' }}</td>
                        <td class="text-end text-nowrap" data-sort="{{ (float) ($row['total_late_fee'] ?? 0) }}">
                            {!! PaymentReceivableService::formatLateFeeHtml((float) ($row['total_late_fee'] ?? 0), $row['total_late_fee_source'] ?? null) !!}
                        </td>
                        <td class="text-end text-nowrap fw-medium" data-sort="{{ (float) ($row['total_balance_due'] ?? 0) }}">
                            {{ PaymentReceivableService::formatMoney((float) ($row['total_balance_due'] ?? 0)) }}
                        </td>
                        <td class="dpp-days-col" data-sort="{{ (int) ($row['max_pending_days'] ?? 0) }}">
                            @include('delivery_pending_payments.partials.pending-days-cell', [
                                'row' => $row,
                                'canUpdateDispatchPayment' => $canUpdateDispatchPayment ?? false,
                            ])
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="d-md-none dpp-mobile-list">
        @foreach ($rows as $row)
            @include('delivery_pending_payments.partials.mobile-order-card', [
                'row' => $row,
                'canLinkOrder' => $canLinkOrder,
                'canUpdateDispatchPayment' => $canUpdateDispatchPayment ?? false,
            ])
        @endforeach
    </div>
</section>
