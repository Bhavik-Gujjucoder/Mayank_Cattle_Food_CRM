@php
    $billToPrefix = $billToPrefix ?? '';
    $billToSize = $billToSize ?? '';
    $billToName = $billToName ?? '';
    $billToCity = $billToCity ?? '';
    $billToAddress = $billToAddress ?? '';
    $billToKey = $billToKey ?? 'bill-to';
    $billToSlot = $billToSlot ?? 'stack';
    $billToOpen = trim((string) $billToName) !== '' || trim((string) $billToCity) !== '' || trim((string) $billToAddress) !== '';
    $billToCities = once(fn () => \App\Models\CityManagement::query()
        ->where('status', 1)
        ->with('state:id,state_name')
        ->orderBy('city_name')
        ->get(['id', 'city_name', 'state_id']));
    $knownCity = $billToCities->contains(fn ($city) => $city->city_name === $billToCity);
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
        @if ($billToSlot === 'stack')
            <input type="text" name="bill_to_name" class="form-control {{ $billToSize }} {{ $billToPrefix }}bill-to-name mb-1" maxlength="255" placeholder="Name" value="{{ $billToName }}" @disabled(! $billToOpen)>
            <select name="bill_to_city" class="form-select {{ $billToSize }} bill-to-city-select {{ $billToPrefix }}bill-to-city mb-1" @disabled(! $billToOpen)>
                <option value="">— Select city —</option>
                @if ($billToCity !== '' && ! $knownCity)
                    <option value="{{ $billToCity }}" selected>{{ $billToCity }}</option>
                @endif
                @foreach ($billToCities as $city)
                    <option value="{{ $city->city_name }}" @selected($billToCity === $city->city_name)>
                        {{ $city->city_name }}{{ $city->state?->state_name ? ' — '.$city->state->state_name : '' }}
                    </option>
                @endforeach
            </select>
            <input type="text" name="bill_to_address" class="form-control {{ $billToSize }} {{ $billToPrefix }}bill-to-address" maxlength="500" placeholder="Address" value="{{ $billToAddress }}" @disabled(! $billToOpen)>
        @else
            <div class="row g-2">
                <div class="col-12 col-md-4">
                    <label class="col-form-label">Name</label>
                    <input type="text" name="bill_to_name" class="form-control {{ $billToSize }} {{ $billToPrefix }}bill-to-name" maxlength="255" placeholder="Name" value="{{ $billToName }}" @disabled(! $billToOpen)>
                </div>
                <div class="col-12 col-md-4">
                    <label class="col-form-label">City</label>
                    <select name="bill_to_city" class="form-select {{ $billToSize }} bill-to-city-select {{ $billToPrefix }}bill-to-city" @disabled(! $billToOpen)>
                        <option value="">— Select city —</option>
                        @if ($billToCity !== '' && ! $knownCity)
                            <option value="{{ $billToCity }}" selected>{{ $billToCity }}</option>
                        @endif
                        @foreach ($billToCities as $city)
                            <option value="{{ $city->city_name }}" @selected($billToCity === $city->city_name)>
                                {{ $city->city_name }}{{ $city->state?->state_name ? ' — '.$city->state->state_name : '' }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-4">
                    <label class="col-form-label">Address</label>
                    <input type="text" name="bill_to_address" class="form-control {{ $billToSize }} {{ $billToPrefix }}bill-to-address" maxlength="500" placeholder="Address" value="{{ $billToAddress }}" @disabled(! $billToOpen)>
                </div>
            </div>
        @endif
        <span class="text-danger small d-block bill_to_name_error"></span>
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
        .bill-to-panel .bill_to_name_error:empty { display: none; }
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
            var $city = window.jQuery(panel).find('select.bill-to-city-select');
            if (window.enableWrSearch) {
                window.enableWrSearch($city);
            } else if (window.jQuery.fn.select2 && !$city.hasClass('select2-hidden-accessible')) {
                $city.select2({ width: '100%', dropdownParent: window.jQuery(document.body) });
            }
        }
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
