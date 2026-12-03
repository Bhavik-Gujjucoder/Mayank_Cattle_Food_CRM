@php
    $billToPrefix = $billToPrefix ?? '';
    $billToSize = $billToSize ?? '';
    $billToName = $billToName ?? '';
    $billToCity = $billToCity ?? '';
    $billToAddress = $billToAddress ?? '';
    $billToKey = $billToKey ?? 'bill-to';
    $billToSlot = $billToSlot ?? 'stack';
    $billToDealerId = $billToDealerId ?? null;
    $billToOpen = trim((string) $billToName) !== '' || trim((string) $billToCity) !== '' || trim((string) $billToAddress) !== '' || ! empty($billToDealerId);
    $billToDealers = once(fn () => \App\Models\DealerManagement::query()
        ->whereHas('user', fn ($query) => $query->where('status', 1)->whereHas('roles', fn ($roles) => $roles->where('name', 'dealer')))
        ->with(['user:id,name,status', 'city:id,city_name'])
        ->get()
        ->sortBy(fn ($dealer) => strtolower($dealer->user?->name ?? $dealer->firm_shop_name ?? ''))
        ->values());
    if (! $billToDealerId && $billToName !== '') {
        $billToDealerId = $billToDealers->first(function ($dealer) use ($billToName, $billToCity) {
            $name = $dealer->user?->name ?: $dealer->firm_shop_name;

            return strcasecmp((string) $name, (string) $billToName) === 0
                && (string) ($dealer->city?->city_name ?? '') === (string) $billToCity;
        })?->id;
    }
    $showButton = in_array($billToSlot, ['button', 'stack'], true);
    $showPanel = in_array($billToSlot, ['panel', 'stack'], true);
@endphp
@if ($showButton)
    <button type="button"
        class="btn btn-outline-primary btn-sm bill-to-toggle"
        data-bill-to="{{ $billToKey }}"
        aria-expanded="{{ $billToOpen ? 'true' : 'false' }}">
        Bill To
    </button>
@endif
@if ($showPanel)
    <div class="{{ $billToSlot === 'stack' ? '' : 'col-12' }} bill-to-panel {{ $billToClass ?? '' }} {{ $billToSize === 'form-control-sm' ? 'bill-to-panel--sm' : 'bill-to-panel--md' }}"
        data-bill-to-panel="{{ $billToKey }}"
        @unless ($billToOpen) hidden @endunless>
        <div class="bill-to-card">
            <div class="bill-to-card-title">Bill to</div>
            <div class="{{ $billToSlot === 'stack' ? '' : 'row g-2' }}">
                <div class="{{ $billToSlot === 'stack' ? '' : 'col-12 col-md-6' }}">
                    <label class="col-form-label">Dealer</label>
                    <select name="bill_to_dealer_id" class="form-select {{ $billToSize }} bill-to-dealer-select {{ $billToPrefix }}bill-to-dealer" @disabled(! $billToOpen)>
                        <option value="">— Select dealer —</option>
                        @foreach ($billToDealers as $dealer)
                            @php
                                $dealerLabel = $dealer->user?->name ?: $dealer->firm_shop_name;
                                $dealerCity = $dealer->city?->city_name;
                            @endphp
                            <option value="{{ $dealer->id }}"
                                data-city="{{ $dealerCity }}"
                                data-address="{{ $dealer->firm_shop_address }}"
                                @selected((int) $billToDealerId === (int) $dealer->id)>
                                {{ $dealerCity ? $dealerLabel.' — '.$dealerCity : $dealerLabel }}
                            </option>
                        @endforeach
                    </select>
                    <div class="small text-muted bill-to-preview mt-1"></div>
                    @if ($billToOpen && ! $billToDealerId && $billToName !== '')
                        <div class="small text-muted">Saved bill to {{ trim($billToName.($billToCity !== '' ? ', '.$billToCity : '')) }} is not an active dealer. Choose a dealer or close Bill To.</div>
                    @endif
                </div>
            </div>
        <span class="text-danger small d-block bill_to_dealer_id_error"></span>
        </div>
    </div>
@endif
@once
    <style>
        .bill-to-dealer { display: flex; align-items: center; gap: 0.5rem; }
        .bill-to-dealer .wr-dealer-field,
        .bill-to-dealer > .form-select { flex: 1 1 auto; min-width: 0; }
        .bill-to-toggle { height: 32px; min-height: 32px; width: auto; flex: 0 0 auto; white-space: nowrap; padding: 0 0.75rem; display: inline-flex; align-items: center; justify-content: center; }
        .modal .bill-to-toggle { height: 38px; min-height: 38px; }
        .bill-to-panel[hidden] { display: none !important; }
        .bill-to-panel .select2-container { width: 100% !important; }
        .bill-to-panel .bill_to_dealer_id_error:empty { display: none; }
        .bill-to-panel--sm .form-control,
        .bill-to-panel--sm .form-select,
        .bill-to-panel--sm .select2-container--default .select2-selection--single { height: 32px !important; min-height: 32px !important; }
        .bill-to-panel--sm .select2-container--default .select2-selection--single .select2-selection__rendered { line-height: 30px !important; height: 30px !important; font-size: 12px; padding-left: 0.5rem; }
        .bill-to-panel--sm .select2-container--default .select2-selection--single .select2-selection__arrow { height: 30px !important; }
        .bill-to-panel--md .form-control,
        .bill-to-panel--md .form-select,
        .bill-to-panel--md .select2-container--default .select2-selection--single { height: 38px !important; min-height: 38px !important; }
        .bill-to-panel--md .select2-container--default .select2-selection--single .select2-selection__rendered { line-height: 36px !important; font-size: 14px; }
    </style>
    <script>
    function wrBillToPanel(button) {
        var key = button.getAttribute('data-bill-to');
        return key ? document.querySelector('[data-bill-to-panel="' + key + '"]') : null;
    }
    function wrSetBillTo(button, open) {
        var panel = wrBillToPanel(button);
        if (!panel) return;
        button.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) {
            panel.removeAttribute('hidden');
        } else {
            panel.setAttribute('hidden', 'hidden');
        }
        panel.querySelectorAll('input, select').forEach(function (field) {
            field.disabled = !open;
        });
        if (open && window.jQuery) {
            var $dealer = window.jQuery(panel).find('select.bill-to-dealer-select');
            if (window.enableWrSearch) {
                window.enableWrSearch($dealer);
            } else if (window.jQuery.fn.select2 && !$dealer.hasClass('select2-hidden-accessible')) {
                $dealer.select2({ width: '100%', dropdownParent: window.jQuery(document.body) });
            }
            $dealer.off('change.billto').on('change.billto', function () {
                wrBillToPreview(panel);
            });
        }
        wrBillToPreview(panel);
    }
    function wrBillToPreview(panel) {
        var select = panel.querySelector('select.bill-to-dealer-select');
        var preview = panel.querySelector('.bill-to-preview');
        if (!select || !preview) return;
        var option = select.options[select.selectedIndex];
        if (!option || !option.value) {
            preview.textContent = '';
            return;
        }
        var parts = [option.getAttribute('data-city') || '', option.getAttribute('data-address') || ''].filter(function (part) {
            return part !== '';
        });
        preview.textContent = parts.join(', ');
    }
    document.addEventListener('click', function (event) {
        var button = event.target.closest ? event.target.closest('.bill-to-toggle') : null;
        if (!button) return;
        event.preventDefault();
        wrSetBillTo(button, button.getAttribute('aria-expanded') !== 'true');
    });
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.bill-to-toggle[aria-expanded="true"]').forEach(function (button) {
            wrSetBillTo(button, true);
        });
    });
    </script>
@endonce
