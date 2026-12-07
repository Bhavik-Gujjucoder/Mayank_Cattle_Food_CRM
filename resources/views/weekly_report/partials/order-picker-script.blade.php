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
            if (form && form.id === 'sodaDispatchTripForm' && window.jQuery) {
                window.jQuery(form).trigger('soda-orders-applied', [lines]);
                return;
            }
            if (window.jQuery && form) {
                window.jQuery(form).trigger('soda-orders-applied', [lines]);
            }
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
        var gross = 0;
        var minPrice = null;
        var units = {};
        (lines || []).forEach(function (line) {
            var lineQty = parseFloat(line.quantity) || 0;
            var price = parseFloat(line.unit_price) || 0;
            qty += lineQty;
            gross += lineQty * price;
            if (minPrice === null || price < minPrice) {
                minPrice = price;
            }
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
            minPrice: minPrice,
            rateTooHigh: rate > 0 && minPrice !== null && rate > minPrice,
            qtyLabel: unitKeys.length === 1 ? (qty + ' ' + unitKeys[0]) : String(qty)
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
            html += '<div class="text-danger">Freight cannot exceed ' + money(totals.minPrice) + ' per qty.</div>';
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

    function selectedMap(lines) {
        var map = {};
        (lines || []).forEach(function (line) {
            map[String(line.order_item_id)] = line;
        });
        return map;
    }

    function unitLabel(row) {
        return row.product_unit ? (' ' + row.product_unit) : '';
    }

    function renderRows(lines) {
        var chosen = selectedMap(lines);
        var html = '';
        catalog.forEach(function (row) {
            var current = chosen[String(row.order_item_id)];
            var checked = current ? ' checked' : '';
            var qty = current ? current.quantity : '';
            var picked = current ? ' is-picked' : '';
            html += '<div class="soda-order-card border rounded p-3 mb-2' + picked + '" data-order-item-id="' + row.order_item_id + '">'
                + '<div class="d-flex align-items-start gap-3">'
                + '<input type="checkbox" class="form-check-input mt-1 soda-order-check"' + checked + ' aria-label="Select ' + escapeHtml(row.unique_order_id) + '">'
                + '<div class="flex-grow-1">'
                + '<div class="fw-medium">' + escapeHtml(row.unique_order_id) + '</div>'
                + '<div class="small text-muted">' + escapeHtml(row.order_date || '') + '</div>'
                + '<div class="mt-1">' + escapeHtml(row.product_name) + '</div>'
                + '<div class="small text-muted">Price ' + money(row.unit_price) + ' · Remaining ' + escapeHtml(row.pending_qty) + escapeHtml(unitLabel(row)) + '</div>'
                + '</div>'
                + '<div style="width:150px;">'
                + '<label class="small text-muted d-block mb-1">Qty to send</label>'
                + '<input type="number" class="form-control soda-order-qty" min="1" max="' + row.pending_qty + '" value="' + escapeHtml(qty) + '" placeholder="0" aria-label="Quantity for ' + escapeHtml(row.unique_order_id) + '">'
                + '<div class="small text-muted mt-1">Max ' + escapeHtml(row.pending_qty) + '</div>'
                + '</div>'
                + '</div></div>';
        });
        $('#sodaOrderPickerList').html(html);
        $('#sodaOrderPickerEmpty').prop('hidden', catalog.length > 0);
        $('#sodaOrderPickerList').toggle(catalog.length > 0);
        refreshTotal();
    }

    function refreshTotal() {
        var total = 0;
        var count = 0;
        $('#sodaOrderPickerList .soda-order-card').each(function () {
            var picked = $(this).find('.soda-order-check').is(':checked');
            var qty = parseInt($(this).find('.soda-order-qty').val(), 10) || 0;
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
                + '<div class="small text-muted">' + escapeHtml(line.order_date || '') + ' · ' + escapeHtml(line.product_name) + ' · ' + money(line.unit_price) + '</div>'
                + '</div>'
                + '<div class="text-end">'
                + '<div class="fw-medium">' + escapeHtml(line.quantity) + escapeHtml(unit) + '</div>'
                + '<div class="small text-muted">of ' + escapeHtml(line.pending_qty) + '</div>'
                + '</div>';
            if (withInputs) {
                html += '<input type="hidden" name="lines[' + index + '][order_item_id]" value="' + line.order_item_id + '">'
                    + '<input type="hidden" name="lines[' + index + '][quantity]" value="' + line.quantity + '">';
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

    $(document).on('input change', '.soda-order-qty', function () {
        var max = parseInt($(this).attr('max'), 10) || 0;
        var qty = parseInt($(this).val(), 10) || 0;
        if (max && qty > max) {
            $(this).val(max);
        }
        if (qty > 0) {
            $(this).closest('.soda-order-card').find('.soda-order-check').prop('checked', true);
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
            var qty = parseInt($row.find('.soda-order-qty').val(), 10) || 0;
            var max = parseInt($row.find('.soda-order-qty').attr('max'), 10) || 0;
            var id = String($row.data('order-item-id'));
            var source = catalog.find(function (row) { return String(row.order_item_id) === id; });
            if (!source) {
                return;
            }
            if (qty < 1) {
                error = 'Enter a quantity for each selected order.';
                return;
            }
            if (qty > max) {
                error = 'Quantity cannot exceed the remaining quantity (' + max + ').';
                return;
            }
            lines.push({
                order_item_id: source.order_item_id,
                order_id: source.order_id,
                unique_order_id: source.unique_order_id,
                product_name: source.product_name,
                product_unit: source.product_unit,
                unit_price: source.unit_price,
                order_date: source.order_date,
                pending_qty: source.pending_qty,
                quantity: qty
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
