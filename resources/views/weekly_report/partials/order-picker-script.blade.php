<script>
window.openDailyDispatchOrders = function (button) {
    var now = Date.now();
    if (window.__sodaPickerAt && now - window.__sodaPickerAt < 400) {
        return;
    }
    var form = button && button.closest ? button.closest('form') : null;
    if (form && window.jQuery) {
        var opener = window.jQuery(form).data('openTripOrders');
        if (typeof opener === 'function') {
            opener();
            return;
        }
    }
    window.__sodaPickerAt = now;
    if (typeof window.openSodaOrderPicker !== 'function') {
        return;
    }
    var dealer = form ? form.querySelector('[name="dealer_id"]') : null;
    if (dealer && !dealer.value) {
        var error = form.querySelector('.dealer_id_error');
        if (error) {
            error.textContent = 'Please select a dealer.';
        }
        return;
    }
    var dealerName = '';
    if (dealer && dealer.options && dealer.selectedIndex >= 0) {
        dealerName = dealer.options[dealer.selectedIndex].text || '';
    }
    window.openSodaOrderPicker({
        dealerId: dealer ? dealer.value : '',
        dealerName: dealerName.trim(),
        lines: (form && window.jQuery) ? (window.jQuery(form).data('tripLines') || []) : [],
        excludeOrderItemIds: button && button.getAttribute('data-exclude-ids') ? JSON.parse(button.getAttribute('data-exclude-ids')) : [],
        onApply: function (lines) {
            if (!form || !window.jQuery) {
                return;
            }
            var $form = window.jQuery(form);
            var apply = $form.data('applyTripLines');
            if (typeof apply === 'function') {
                apply(lines);
                return;
            }
            $form.trigger('soda-orders-applied', [lines]);
        }
    });
};
function onDailyDispatchOrdersPress(event) {
    var el = event.target;
    if (el && el.nodeType === 3) {
        el = el.parentElement;
    }
    var button = el && el.closest ? el.closest('.wr-open-order-picker') : null;
    if (!button) {
        return;
    }
    window.openDailyDispatchOrders(button);
}
document.addEventListener('pointerup', onDailyDispatchOrdersPress, true);
document.addEventListener('mouseup', onDailyDispatchOrdersPress, true);
document.addEventListener('click', onDailyDispatchOrdersPress, true);
(function ($) {
    function money(n) {
        return '₹ ' + (Number(n) || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    window.sodaTripTotals = function (lines, rate, late) {
        var qty = 0;
        var bagQty = 0;
        var kgQty = 0;
        var gross = 0;
        var units = {};
        (lines || []).forEach(function (line) {
            var lineQty = parseFloat(line.quantity) || 0;
            var price = parseFloat(line.unit_price) || 0;
            qty += lineQty;
            bagQty += line.uses_kg ? 0 : lineQty;
            kgQty += line.uses_kg ? (parseFloat(line.listing_qty) || 0) : 0;
            gross += (line.uses_kg ? (parseFloat(line.listing_qty) || 0) : lineQty) * price;
            if (line.product_unit) {
                units[line.product_unit] = true;
            }
        });
        rate = parseFloat(rate) || 0;
        late = parseFloat(late) || 0;
        var credit = parseFloat(arguments[3]) || 0;
        var freight = qty * rate;
        var unitKeys = Object.keys(units);
        return {
            qty: qty,
            gross: gross,
            freight: freight,
            late: late,
            finalAmt: Math.max(0, gross - freight - credit) + late,
            credit: credit,
            rateTooHigh: rate > 0 && freight - gross > 0.009,
            qtyLabel: (function () {
                var parts = [];
                if (bagQty > 0) {
                    var bagUnit = unitKeys.filter(function (unit) { return unit !== 'KG'; });
                    parts.push(bagUnit.length === 1 ? (bagQty + ' ' + bagUnit[0]) : String(bagQty));
                }
                if (kgQty > 0) {
                    parts.push(kgQty + ' KG');
                }
                return parts.length ? parts.join(' + ') : (unitKeys.length === 1 ? (qty + ' ' + unitKeys[0]) : String(qty));
            })()
        };
    };

    window.sodaTripTotalHtml = function (totals) {
        if (!totals || !totals.qty) {
            return '';
        }
        var html = 'Goods ' + money(totals.gross);
        if (totals.freight > 0) {
            html += ' − freight ' + money(totals.freight);
        }
        if (totals.credit > 0) {
            html += ' − credit ' + money(totals.credit);
        }
        if (totals.late > 0) {
            html += ' + late fee ' + money(totals.late);
        }
        html += '<div class="fw-semibold">Final amount ' + money(totals.finalAmt) + '</div>';
        if (totals.rateTooHigh) {
            html += '<div class="text-danger">Less freight cannot be more than the goods amount ' + money(totals.gross) + '.</div>';
        }
        return html;
    };

    window.renderTripCredit = function ($box, lines) {
        if (!$box || !$box.length) return;
        $box.empty();
        if (!lines || !lines.length) return;
        $.ajax({
            url: @json(route('dispatch.tripCreditPreview')),
            method: 'POST',
            data: { _token: $('meta[name="csrf-token"]').attr('content'), lines: lines },
            success: function (res) {
                var rows = res.rows || [];
                if (!rows.length) return;
                var html = '<div class="border rounded p-2"><div class="fw-medium mb-1">Credit reserved on these orders</div>';
                rows.forEach(function (row) {
                    html += '<div class="d-flex flex-wrap align-items-center gap-2 mb-1">'
                        + '<span class="small">' + $('<div>').text(row.order_no).html() + '</span>'
                        + '<span class="small text-muted">pending ₹ ' + Number(row.pending).toFixed(2) + '</span>';
                    if (row.last) {
                        html += '<span class="small">This trip finishes the order, so ₹ ' + Number(row.amount).toFixed(2) + ' is used.</span>';
                        html += '<input type="hidden" name="credit_uses[' + row.order_id + ']" value="' + row.amount + '">';
                    } else {
                        html += '<input type="number" class="form-control form-control-sm" style="max-width:140px" min="0" max="' + row.max + '" step="0.01" name="credit_uses[' + row.order_id + ']" value="0" aria-label="Credit to use">';
                    }
                    html += '</div>';
                });
                html += '</div>';
                $box.html(html);
                $box.find('input').trigger('input');
            }
        });
    };

    var pendingItemsUrl = @json(route('weekly-report.pendingItems'));
    var pickerModal = document.getElementById('sodaOrderPickerModal');
    if (!pickerModal) {
        return;
    }

    var modal = null;
    var fallbackBackdrop = null;

    function coveredModals() {
        return Array.prototype.filter.call(document.querySelectorAll('.modal.show'), function (openModal) {
            return openModal !== pickerModal;
        });
    }

    function pauseCoveredModalFocus() {
        coveredModals().forEach(function (openModal) {
            openModal.classList.add('soda-picker-covered');
            var instance = window.bootstrap && bootstrap.Modal ? bootstrap.Modal.getInstance(openModal) : null;
            if (instance && instance._focustrap) {
                instance._focustrap.deactivate();
            }
        });
    }

    function resumeCoveredModalFocus() {
        document.querySelectorAll('.modal.soda-picker-covered').forEach(function (openModal) {
            openModal.classList.remove('soda-picker-covered');
            var instance = window.bootstrap && bootstrap.Modal ? bootstrap.Modal.getInstance(openModal) : null;
            if (instance && instance._focustrap) {
                instance._focustrap.activate();
            }
        });
    }

    function showPickerModal() {
        if (pickerModal.parentNode !== document.body) {
            document.body.appendChild(pickerModal);
        }
        pauseCoveredModalFocus();
        pickerModal.style.display = 'block';
        pickerModal.classList.add('show');
        pickerModal.removeAttribute('aria-hidden');
        pickerModal.setAttribute('aria-modal', 'true');
        pickerModal.setAttribute('role', 'dialog');
        pickerModal.style.setProperty('position', 'fixed');
        pickerModal.style.setProperty('inset', '0');
        pickerModal.style.setProperty('z-index', '20000', 'important');
        pickerModal.style.setProperty('opacity', '1', 'important');
        pickerModal.style.setProperty('visibility', 'visible', 'important');
        pickerModal.style.setProperty('overflow', 'auto');
        pickerModal.style.setProperty('pointer-events', 'auto', 'important');
        document.body.classList.add('modal-open');
        if (!fallbackBackdrop) {
            fallbackBackdrop = document.createElement('div');
            fallbackBackdrop.className = 'modal-backdrop fade show';
            fallbackBackdrop.style.setProperty('z-index', '19990', 'important');
            document.body.appendChild(fallbackBackdrop);
        }
    }

    function hidePickerModal() {
        if (modal) {
            try {
                modal.hide();
                return;
            } catch (err) {
                modal = null;
            }
        }
        pickerModal.classList.remove('show');
        pickerModal.style.display = 'none';
        pickerModal.setAttribute('aria-hidden', 'true');
        resumeCoveredModalFocus();
        if (!document.querySelector('.modal.show')) {
            document.body.classList.remove('modal-open');
        }
        if (fallbackBackdrop) {
            fallbackBackdrop.remove();
            fallbackBackdrop = null;
        }
    }

    pickerModal.addEventListener('shown.bs.modal', function () {
        var backdrops = document.querySelectorAll('.modal-backdrop');
        if (backdrops.length > 1) {
            backdrops[backdrops.length - 1].style.zIndex = '1060';
        }
    });
    var target = null;
    var catalog = [];

    function escapeHtml(value) {
        return $('<div>').text(value == null ? '' : String(value)).html();
    }

    /* An order product has one main line, or one line for each sub product. */
    function selectedMap(lines) {
        var map = {};
        (lines || []).forEach(function (line) {
            var id = String(line.order_item_id);
            (map[id] = map[id] || []).push(line);
        });
        return map;
    }

    function unitLabel(row) {
        return row.product_unit ? (' ' + row.product_unit) : '';
    }

    /* Sub products of this order product that are already saved on the trip. */
    function subsOnTrip(orderItemId) {
        var ids = ((target && target.subProductsOnTrip) || {})[String(orderItemId)] || [];
        return ids.map(function (id) { return String(id); });
    }

    function productOptions(row, selectedId) {
        var used = subsOnTrip(row.order_item_id);
        var html = '<option value="">— Select sub product —</option>';
        (window.kgContractProducts || []).forEach(function (product) {
            if (row.brand_id && String(product.brand_id) !== String(row.brand_id)) {
                return;
            }
            if (String(product.id) === String(row.product_id) || used.indexOf(String(product.id)) !== -1) {
                return;
            }
            html += '<option value="' + product.id + '" data-price="' + (product.price || 0) + '"' + (String(product.id) === String(selectedId || '') ? ' selected' : '') + '>'
                + escapeHtml(product.name) + (product.unit ? ' (' + escapeHtml(product.unit) + ')' : '') + '</option>';
        });
        return html;
    }

    function kgLineHtml(row, line) {
        line = line || {};
        return '<div class="soda-kg-line border rounded p-2 mb-2">'
            + '<div class="row g-2 align-items-end">'
            + '<div class="col-md-8 soda-sub-product">'
            + '<label class="small text-muted d-block mb-1">Sub product</label>'
            + '<select class="form-select form-select-sm soda-sub-product-id">' + productOptions(row, line.line_role === 'sub' ? line.product_id : '') + '</select></div>'
            + '<div class="col-md-4 soda-sub-price">'
            + '<label class="small text-muted d-block mb-1">Price</label>'
            + '<input type="number" class="form-control form-control-sm soda-sub-unit-price" min="0.01" step="0.01" value="' + escapeHtml(line.line_role === 'sub' ? (line.unit_price || '') : '') + '" placeholder="0"></div>'
            + '<div class="col-md-4"><label class="small text-muted d-block mb-1">Qty in KG</label>'
            + '<input type="number" class="form-control form-control-sm soda-qty-kg" min="0.01" step="0.01" value="' + escapeHtml(line.dispatch_kg || '') + '" placeholder="0">'
            + '<input type="hidden" class="soda-order-qty" value="' + escapeHtml(line.quantity || '') + '"></div>'
            + '<div class="col-md-4"><label class="small text-muted d-block mb-1">Per bag KG</label>'
            + '<input type="number" class="form-control form-control-sm soda-bag-kg" min="0.01" step="0.01" value="' + escapeHtml(line.bag_kg || '') + '" placeholder="Any number"></div>'
            + '<div class="col-md-4"><label class="small text-muted d-block mb-1">Calculated bags</label>'
            + '<input type="text" class="form-control form-control-sm soda-calc-bags" readonly value=""></div>'
            + '<div class="col-12 text-end soda-remove-sub-wrap"><button type="button" class="btn btn-sm btn-link text-danger p-0 soda-remove-sub"><i class="ti ti-trash me-1"></i>Remove</button></div>'
            + '</div></div>';
    }

    function kgFieldsHtml(row, current) {
        current = current && current.length ? current : [null];
        var onlySub = subsOnTrip(row.order_item_id).length > 0;
        var role = onlySub || (current[0] && current[0].line_role === 'sub') ? 'sub' : 'main';
        return '<div class="soda-kg-fields mt-2">'
            + '<div class="row g-2 mb-2"><div class="col-md-4"><label class="small text-muted d-block mb-1">Main / Sub</label>'
            + '<select class="form-select form-select-sm soda-line-role">'
            + (onlySub ? '' : '<option value="main"' + (role === 'main' ? ' selected' : '') + '>Main product</option>')
            + '<option value="sub"' + (role === 'sub' ? ' selected' : '') + '>Sub product</option>'
            + '</select></div></div>'
            + '<div class="soda-kg-lines">' + current.map(function (line) { return kgLineHtml(row, line); }).join('') + '</div>'
            + '<div class="d-flex flex-wrap justify-content-between align-items-center gap-2">'
            + '<button type="button" class="btn btn-sm btn-outline-primary soda-add-sub"><i class="ti ti-plus me-1"></i>Add more</button>'
            + '<div class="small soda-kg-total"></div>'
            + '</div></div>';
    }

    function catalogRow($card) {
        var id = String($card.data('order-item-id'));
        return catalog.find(function (row) { return String(row.order_item_id) === id; });
    }

    /* The main product uses the first line only. Sub products use every line. */
    function activeLines($card) {
        var $lines = $card.find('.soda-kg-line');
        return $card.find('.soda-line-role').val() === 'sub' ? $lines : $lines.first();
    }

    function kgText(value) {
        return String(Math.round(value * 100) / 100);
    }

    function refreshKgCard($card) {
        if (!$card.find('.soda-kg-fields').length) {
            return;
        }
        var row = catalogRow($card) || {};
        var sub = $card.find('.soda-line-role').val() === 'sub';
        var $lines = $card.find('.soda-kg-line');
        var $active = activeLines($card);
        var usedKg = 0;
        $lines.prop('hidden', true);
        $active.prop('hidden', false).each(function () {
            var $line = $(this);
            var bagKg = parseFloat($line.find('.soda-bag-kg').val()) || 0;
            var qtyKg = parseFloat($line.find('.soda-qty-kg').val()) || 0;
            usedKg += qtyKg;
            $line.find('.soda-sub-product, .soda-sub-price').prop('hidden', !sub);
            $line.find('.soda-remove-sub-wrap').prop('hidden', !sub || $lines.length < 2);
            if (sub) {
                var $price = $line.find('.soda-sub-unit-price');
                var selectedPrice = parseFloat($line.find('.soda-sub-product-id option:selected').data('price')) || 0;
                if (!(parseFloat($price.val()) > 0) && selectedPrice > 0) {
                    $price.val(selectedPrice);
                }
            }
            var bags = bagKg > 0 && qtyKg > 0 ? qtyKg / bagKg : 0;
            var bagsText = bags > 0 && Math.abs(bags - Math.round(bags)) < 0.001 ? String(Math.round(bags)) : '';
            $line.find('.soda-order-qty, .soda-calc-bags').val(bagsText);
        });
        $card.find('.soda-add-sub').prop('hidden', !sub);
        var remaining = parseFloat(row.remaining_kg) || 0;
        var over = usedKg - remaining > 0.009;
        $card.find('.soda-kg-total')
            .toggleClass('text-danger', over)
            .toggleClass('text-muted', !over)
            .text('Using ' + kgText(usedKg) + ' of ' + kgText(remaining) + ' KG · '
                + (over ? kgText(usedKg - remaining) + ' KG too much' : kgText(remaining - usedKg) + ' KG left'));
    }

    function renderRows(lines) {
        var chosen = selectedMap(lines);
        var html = '';
        catalog.forEach(function (row) {
            var current = chosen[String(row.order_item_id)];
            var checked = current ? ' checked' : '';
            var qty = current ? current[0].quantity : '';
            var picked = current ? ' is-picked' : '';
            var remaining = row.uses_kg
                ? (escapeHtml(row.remaining_kg) + ' KG')
                : (escapeHtml(row.pending_qty) + escapeHtml(unitLabel(row)));
            html += '<div class="soda-order-card border rounded p-3 mb-2' + picked + '" data-order-item-id="' + row.order_item_id + '" data-uses-kg="' + (row.uses_kg ? '1' : '0') + '">'
                + '<div class="d-flex align-items-start gap-3">'
                + '<input type="checkbox" class="form-check-input mt-1 soda-order-check"' + checked + ' aria-label="Select ' + escapeHtml(row.unique_order_id) + '">'
                + '<div class="flex-grow-1">'
                + '<div class="fw-medium">' + escapeHtml(row.unique_order_id) + '</div>'
                + '<div class="small text-muted">' + escapeHtml(row.order_date || '') + '</div>'
                + '<div class="mt-1">' + escapeHtml(row.product_name) + (row.uses_kg ? ' · Contract ' + escapeHtml(row.contract_qty_kg) + ' KG' : '') + (row.price_basis ? ' · Price Basis: ' + escapeHtml(row.price_basis) : '') + '</div>'
                + '<div class="small text-muted">Price ' + money(row.unit_price) + ' · Remaining ' + remaining + '</div>'
                + (row.uses_kg ? kgFieldsHtml(row, current) : '')
                + '</div>';
            if (!row.uses_kg) {
                html += '<div style="width:150px;">'
                    + '<label class="small text-muted d-block mb-1">Qty to send</label>'
                    + '<input type="number" class="form-control soda-order-qty" min="1" max="' + row.pending_qty + '" value="' + escapeHtml(qty) + '" placeholder="0" aria-label="Quantity for ' + escapeHtml(row.unique_order_id) + '">'
                    + '<div class="small text-muted mt-1">Max ' + escapeHtml(row.pending_qty) + '</div>'
                    + '</div>';
            }
            html += '</div></div>';
        });
        $('#sodaOrderPickerList').html(html);
        $('#sodaOrderPickerList .soda-order-card').each(function () { refreshKgCard($(this)); });
        $('#sodaOrderPickerEmpty').prop('hidden', catalog.length > 0);
        $('#sodaOrderPickerList').toggle(catalog.length > 0);
        refreshTotal();
    }

    function refreshTotal() {
        var total = 0;
        var count = 0;
        $('#sodaOrderPickerList .soda-order-card').each(function () {
            var picked = $(this).find('.soda-order-check').is(':checked');
            var $source = String($(this).data('uses-kg')) === '1' ? activeLines($(this)) : $(this);
            var qty = 0;
            $source.find('.soda-order-qty').each(function () {
                qty += parseInt($(this).val(), 10) || 0;
            });
            $(this).toggleClass('is-picked', picked);
            if (picked && qty > 0) {
                count += 1;
                total += qty;
            }
        });
        $('#sodaOrderPickerTotal').text(count
            ? (count + (count === 1 ? ' order' : ' orders') + ' · ' + total + ' qty')
            : 'No orders ticked yet.');
    }

    window.formatSodaTripLines = function (lines, withInputs) {
        var html = '';
        (lines || []).forEach(function (line, index) {
            var unit = line.product_unit ? (' ' + line.product_unit) : '';
            html += '<div class="border rounded p-2 mb-2 d-flex justify-content-between align-items-center gap-2">'
                + '<div>'
                + '<div class="fw-medium">' + escapeHtml(line.unique_order_id) + '</div>'
                + '<div class="small text-muted">' + escapeHtml(line.order_date || '') + ' · ' + escapeHtml(line.product_name) + (line.price_basis ? ' · Price Basis: ' + escapeHtml(line.price_basis) : '') + ' · ' + money(line.unit_price) + '</div>'
                + '</div>'
                + '<div class="text-end">'
                + '<div class="fw-medium">' + escapeHtml(line.qty_label || (line.quantity + unit)) + '</div>'
                + '<div class="small text-muted">of ' + escapeHtml(line.pending_qty) + '</div>'
                + '</div>';
            if (withInputs) {
                html += '<input type="hidden" name="lines[' + index + '][order_item_id]" value="' + line.order_item_id + '">'
                    + '<input type="hidden" name="lines[' + index + '][quantity]" value="' + line.quantity + '">'
                    + (line.line_role ? '<input type="hidden" name="lines[' + index + '][line_role]" value="' + line.line_role + '">' : '')
                    + (line.product_id ? '<input type="hidden" name="lines[' + index + '][product_id]" value="' + line.product_id + '">' : '')
                    + (line.bag_kg ? '<input type="hidden" name="lines[' + index + '][bag_kg]" value="' + line.bag_kg + '">' : '')
                    + (line.dispatch_kg ? '<input type="hidden" name="lines[' + index + '][dispatch_kg]" value="' + line.dispatch_kg + '">' : '')
                    + (line.line_role === 'sub' && line.unit_price ? '<input type="hidden" name="lines[' + index + '][unit_price]" value="' + line.unit_price + '">' : '');
            }
            html += '</div>';
        });
        return html;
    };

    window.openSodaOrderPicker = function (options) {
        target = options || {};
        catalog = [];
        $('#sodaOrderPickerError').text('');
        $('#sodaOrderPickerHint').text(target.dealerName
            ? ('Tick the orders for ' + target.dealerName + '. Qty to send cannot be more than the remaining quantity.')
            : 'Tick the orders for this truck. Qty to send cannot be more than the remaining quantity.');
        $('#sodaOrderPickerList').html('<div class="text-muted">Loading orders…</div>');
        showPickerModal();
        $.get(pendingItemsUrl, { dealer_id: target.dealerId || '' }, function (res) {
            var exclude = (target.excludeOrderItemIds || []).map(function (id) { return String(id); });
            catalog = (res.results || []).filter(function (row) {
                return exclude.indexOf(String(row.order_item_id)) === -1;
            });
            renderRows(target.lines || []);
        }).fail(function () {
            $('#sodaOrderPickerList').empty();
            $('#sodaOrderPickerError').text('Could not load open orders.');
        });
    };

    pickerModal.addEventListener('show.bs.modal', function () {
        document.querySelectorAll('.modal.show').forEach(function (openModal) {
            if (openModal !== pickerModal) {
                openModal.classList.add('soda-picker-covered');
            }
        });
    });
    pickerModal.addEventListener('hidden.bs.modal', function () {
        document.querySelectorAll('.modal.soda-picker-covered').forEach(function (openModal) {
            openModal.classList.remove('soda-picker-covered');
        });
    });
    pickerModal.addEventListener('click', function (event) {
        if (!modal && event.target.closest('[data-bs-dismiss="modal"]')) {
            event.preventDefault();
            event.stopPropagation();
            hidePickerModal();
        }
    });

    $(document).on('change', '.soda-sub-product-id', function () {
        var selectedPrice = parseFloat($(this).find('option:selected').data('price')) || 0;
        $(this).closest('.soda-kg-line').find('.soda-sub-unit-price').val(selectedPrice > 0 ? selectedPrice : '');
    });

    $(document).on('click', '.soda-add-sub', function () {
        var $card = $(this).closest('.soda-order-card');
        $card.find('.soda-kg-lines').append(kgLineHtml(catalogRow($card) || {}, null));
        $card.find('.soda-order-check').prop('checked', true);
        refreshKgCard($card);
        refreshTotal();
        $card.find('.soda-kg-line').last().find('.soda-sub-product-id').trigger('focus');
    });

    $(document).on('click', '.soda-remove-sub', function () {
        var $card = $(this).closest('.soda-order-card');
        $(this).closest('.soda-kg-line').remove();
        refreshKgCard($card);
        refreshTotal();
    });

    $(document).on('input change', '.soda-order-qty, .soda-bag-kg, .soda-qty-kg, .soda-line-role, .soda-sub-product-id, .soda-sub-unit-price', function () {
        var $card = $(this).closest('.soda-order-card');
        var max = parseInt($(this).attr('max'), 10) || 0;
        if (max && (parseInt($(this).val(), 10) || 0) > max) {
            $(this).val(max);
        }
        refreshKgCard($card);
        var filled = $card.find('.soda-order-qty, .soda-qty-kg').filter(function () {
            return (parseFloat($(this).val()) || 0) > 0;
        }).length > 0;
        if (filled) {
            $card.find('.soda-order-check').prop('checked', true);
        }
        refreshTotal();
    });

    $(document).on('change', '.soda-order-check', refreshTotal);

    $('#sodaOrderPickerApply').on('click', function () {
        var lines = [];
        var error = '';
        $('#sodaOrderPickerList .soda-order-card').each(function () {
            var $row = $(this);
            if (! $row.find('.soda-order-check').is(':checked')) {
                return;
            }
            var source = catalogRow($row);
            if (!source) {
                return;
            }
            var base = {
                order_item_id: source.order_item_id,
                order_id: source.order_id,
                unique_order_id: source.unique_order_id,
                product_unit: source.product_unit,
                order_date: source.order_date,
                pending_qty: source.pending_qty
            };
            if (!source.uses_kg) {
                var qty = parseInt($row.find('.soda-order-qty').val(), 10) || 0;
                var max = parseInt($row.find('.soda-order-qty').attr('max'), 10) || 0;
                if (qty < 1) {
                    error = 'Enter a quantity for each selected order.';
                    return;
                }
                if (qty > max) {
                    error = 'Quantity cannot exceed the remaining quantity (' + max + ').';
                    return;
                }
                lines.push($.extend(base, {
                    product_id: source.product_id,
                    product_name: source.product_name,
                    unit_price: source.unit_price,
                    price_basis: source.price_basis || '',
                    quantity: qty,
                    uses_kg: false,
                    listing_qty: qty,
                    line_role: null,
                    bag_kg: null,
                    dispatch_kg: null,
                    qty_label: null
                }));
                return;
            }

            var sub = $row.find('.soda-line-role').val() === 'sub';
            var usedKg = 0;
            var pickedSubs = {};
            activeLines($row).each(function () {
                var $line = $(this);
                var bagKg = parseFloat($line.find('.soda-bag-kg').val()) || 0;
                var qtyKg = parseFloat($line.find('.soda-qty-kg').val()) || 0;
                var productId = sub ? ($line.find('.soda-sub-product-id').val() || '') : source.product_id;
                var productName = source.product_name;
                var unitPrice = source.unit_price;
                if (sub && !productId) {
                    error = 'Select a sub product.';
                    return false;
                }
                if (sub && pickedSubs[productId]) {
                    error = 'Each sub product can be added only once for an order.';
                    return false;
                }
                pickedSubs[productId] = true;
                if (bagKg <= 0) {
                    error = 'Enter kg per bag for each KG contract order.';
                    return false;
                }
                if (qtyKg <= 0) {
                    error = 'Enter qty in KG for each KG contract order.';
                    return false;
                }
                var calcBags = qtyKg / bagKg;
                if (Math.abs(calcBags - Math.round(calcBags)) > 0.001) {
                    error = 'Qty KG must divide evenly by kg per bag.';
                    return false;
                }
                if (sub) {
                    var product = (window.kgContractProducts || []).find(function (item) { return String(item.id) === String(productId); });
                    productName = product ? product.name : productName;
                    unitPrice = parseFloat($line.find('.soda-sub-unit-price').val())
                        || (product && parseFloat(product.price))
                        || parseFloat(source.unit_price)
                        || 0;
                    if (!(unitPrice > 0)) {
                        error = 'Enter a price for the sub product.';
                        return false;
                    }
                }
                usedKg += qtyKg;
                if (usedKg - (parseFloat(source.remaining_kg) || 0) > 0.009) {
                    error = 'Dispatch KG cannot exceed the remaining contract KG (' + source.remaining_kg + ').';
                    return false;
                }
                lines.push($.extend({}, base, {
                    product_id: productId,
                    product_name: (sub ? 'Sub · ' : 'Main · ') + productName + (sub ? ' (Main: ' + source.product_name + ')' : ''),
                    unit_price: unitPrice,
                    price_basis: source.price_basis || '',
                    quantity: Math.round(calcBags),
                    uses_kg: true,
                    listing_qty: qtyKg,
                    line_role: sub ? 'sub' : 'main',
                    bag_kg: bagKg,
                    dispatch_kg: qtyKg,
                    qty_label: Math.round(calcBags) + ' bags · ' + bagKg + ' KG/bag · ' + qtyKg + ' KG'
                }));
            });
        });
        if (error) {
            $('#sodaOrderPickerError').text(error);
            return;
        }
        if (!lines.length) {
            $('#sodaOrderPickerError').text('Select at least one order and enter a quantity.');
            return;
        }
        $('#sodaOrderPickerError').text('');
        if (target && typeof target.onApply === 'function') {
            target.onApply(lines);
        }
        hidePickerModal();
    });
})(jQuery);
</script>
