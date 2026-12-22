<div class="weekly-report-footer wr-summary-section">
    @php
        $bagsPerHour = $report->bagsPerHour();
    @endphp
    <div class="wr-summary-head">
        <div class="wr-section-label mb-0">
            <i class="ti ti-chart-bar"></i> Production summary
        </div>
        @if ($canEdit)
            <button type="button" class="btn btn-primary btn-sm save-footer-btn">
                <i class="ti ti-device-floppy me-1"></i>Save summary
            </button>
        @endif
    </div>
    <div class="row g-3 wr-footer-grid">
        <div class="col-12 col-sm-6 col-lg-4 col-xl">
            <div class="wr-footer-card h-100">
                <label class="wr-footer-label">Total quantity (bags)</label>
                <span class="wr-footer-hint">Soda only. A product counts when its production summary switch is on.</span>
                <input type="text" class="form-control wr-footer-input footer-total" readonly
                    value="{{ number_format($totalBags, 2, '.', '') }}">
            </div>
        </div>
        <div class="col-12 col-sm-6 col-lg-4 col-xl">
            <div class="wr-footer-card h-100">
                <label class="wr-footer-label">Already produced / ready stock</label>
                <input type="number" class="form-control wr-footer-input footer-already-produced"
                    min="0" step="0.01"
                    value="{{ number_format((float) $report->already_produced, 2, '.', '') }}"
                    {{ $canEdit ? '' : 'readonly' }}>
                <div class="text-danger small mt-1 footer-already-produced-error"></div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-lg-4 col-xl">
            <div class="wr-footer-card h-100">
                <label class="wr-footer-label">Difference</label>
                <input type="text" class="form-control wr-footer-input footer-difference" readonly
                    value="{{ number_format($difference, 2, '.', '') }}">
                <span class="wr-footer-hint">Total minus ready stock</span>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-lg-6 col-xl">
            <div class="wr-footer-card h-100">
                <label class="wr-footer-label">Bags per hour (divisor)</label>
                <input type="number" class="form-control wr-footer-input footer-bags-per-hour"
                    min="0.01" step="0.01"
                    value="{{ number_format($bagsPerHour, 2, '.', '') }}"
                    {{ $canEdit ? '' : 'readonly' }}>
                <span class="wr-footer-hint">Used as difference ÷ this value</span>
                <div class="text-danger small mt-1 footer-bags-per-hour-error"></div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-lg-6 col-xl">
            <div class="wr-footer-card h-100">
                <label class="wr-footer-label footer-hours-label">Production hours (÷ {{ rtrim(rtrim(number_format($bagsPerHour, 2, '.', ''), '0'), '.') }})</label>
                <input type="number" class="form-control wr-footer-input footer-hours"
                    step="0.01"
                    value="{{ number_format($hours, 2, '.', '') }}"
                    {{ $canEdit ? '' : 'readonly' }}>
                <span class="wr-footer-hint">Auto-calculated; you may override</span>
            </div>
        </div>
    </div>

    @php
        $plannedItems = $plannedItems ?? collect();
        $countItems = ($report && $report->relationLoaded('items')) ? $report->items : collect();
        $retailByUnit = [];
        $sodaByProduct = [];
        foreach ($countItems as $countItem) {
            $countType = $countItem->order?->order_type ?: 'soda';
            $countContractKg = $countItem->dispatch_kg !== null && (float) $countItem->dispatch_kg > 0;
            $countQty = $countContractKg ? $report->productionBags($countItem) : (float) $countItem->quantity;
            $countUnit = $countContractKg ? 'Bag' : (string) ($countItem->product?->unit ?? '');
            if ($countType === 'retail') {
                $retailByUnit[$countUnit] = ($retailByUnit[$countUnit] ?? 0) + $countQty;
                continue;
            }
            $countKey = (int) $countItem->product_id.'|'.$countUnit;
            if (! isset($sodaByProduct[$countKey])) {
                $sodaByProduct[$countKey] = [
                    'name' => $countItem->product?->name ?: 'Unknown product',
                    'unit' => $countUnit,
                    'qty' => 0,
                ];
            }
            $sodaByProduct[$countKey]['qty'] += $countQty;
        }
        uasort($sodaByProduct, fn ($a, $b) => strcasecmp($a['name'], $b['name']));
        $formatCount = function (float $qty, string $unit): string {
            $text = fmod($qty, 1.0) === 0.0 ? (string) (int) $qty : number_format($qty, 2, '.', '');

            return trim($text.' '.$unit);
        };
        $hiddenQty = $countItems
            ->reject(fn ($countItem) => $plannedItems->contains('id', $countItem->id))
            ->map(fn ($countItem) => [
                'type' => $countItem->order?->order_type ?: 'soda',
                'product_id' => (int) $countItem->product_id,
                'name' => $countItem->product?->name ?: 'Unknown product',
                'unit' => ($countItem->dispatch_kg !== null && (float) $countItem->dispatch_kg > 0) ? 'Bag' : (string) ($countItem->product?->unit ?? ''),
                'qty' => ($countItem->dispatch_kg !== null && (float) $countItem->dispatch_kg > 0) ? $report->productionBags($countItem) : (float) $countItem->quantity,
            ])
            ->values();
    @endphp
    <div class="wr-dispatch-counts">
        <div class="wr-section-label">
            <i class="ti ti-sum"></i> Dispatch quantities
        </div>
        <div class="row g-3">
            <div class="col-12 col-lg-4">
                <div class="wr-count-card wr-count-card--retail h-100">
                    <div class="wr-count-kicker">Retail</div>
                    <div class="wr-count-title">Total quantity</div>
                    <div class="wr-retail-figures">
                        @forelse ($retailByUnit as $unit => $qty)
                            <div class="wr-count-figure">{{ $formatCount($qty, $unit) }}</div>
                        @empty
                            <div class="wr-count-empty">No retail orders on this date.</div>
                        @endforelse
                    </div>
                    <span class="wr-footer-hint">Every retail order added for this date.</span>
                </div>
            </div>
            <div class="col-12 col-lg-8">
                <div class="wr-count-card wr-count-card--soda h-100">
                    <div class="wr-count-kicker">Soda</div>
                    <div class="wr-count-title">Quantity by product</div>
                    <span class="wr-footer-hint">Trips and single soda orders on this date. Only products added to the dispatch.</span>
                    <div class="wr-soda-products">
                        @forelse ($sodaByProduct as $product)
                            <div class="wr-product-qty">
                                <span class="wr-product-qty-name">{{ $product['name'] }}</span>
                                <span class="wr-product-qty-value">{{ $formatCount($product['qty'], $product['unit']) }}</span>
                            </div>
                        @empty
                            <div class="wr-count-empty">No soda orders on this date.</div>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
        <script type="application/json" class="wr-hidden-qty">@json($hiddenQty)</script>
    </div>
</div>
