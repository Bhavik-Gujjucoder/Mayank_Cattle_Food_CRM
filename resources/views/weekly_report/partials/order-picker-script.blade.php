<script>
(function ($) {
    var pendingItemsUrl = @json(route('weekly-report.pendingItems'));
    var pickerModal = document.getElementById('sodaOrderPickerModal');
    if (!pickerModal || typeof bootstrap === 'undefined') {
        return;
    }

    var modal = new bootstrap.Modal(pickerModal);
    pickerModal.addEventListener('shown.bs.modal', function () {
        var backdrops = document.querySelectorAll('.modal-backdrop');
        if (backdrops.length > 1) {
            backdrops[backdrops.length - 1].style.zIndex = '1060';
        }
    });
    var target = null;
    var catalog = [];

    function money(n) {
        return '₹ ' + (Number(n) || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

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
        modal.show();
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
        modal.hide();
    });
})(jQuery);
</script>
