@include('dispatch_management.partials.late-fee-dispatch-script')
@include('dispatch_management.partials.status-field-script')
<script>
(function ($) {
    var defaultBagsPerHour = {{ \App\Models\WeeklyReport::BAGS_PER_HOUR }};
    var csrf = $('meta[name="csrf-token"]').attr('content');
    var trucksUrl = "{{ url('dispatch/transporter-trucks') }}";
    var pendingItemsUrl = "{{ route('weekly-report.pendingItems') }}";
    var alreadyProducedUrlTemplate = "{{ url('weekly-report') }}/REPORT_ID/already-produced";
    var reorderUrlTemplate = "{{ url('weekly-report') }}/REPORT_ID/items/reorder";
    var itemUpdateBaseTemplate = "{{ url('weekly-report') }}/REPORT_ID/items";
    var confirmBaseTemplate = "{{ url('weekly-report') }}/REPORT_ID/items";

    $(document).on('click', '.wr-trip-expand', function (e) {
        e.preventDefault();
        var id = $(this).data('trip-id');
        var open = $(this).attr('aria-expanded') === 'true';
        var $detail = $(this).closest('tbody').find('tr.wr-trip-detail[data-trip-detail="' + id + '"]');
        $(this).attr('aria-expanded', open ? 'false' : 'true');
        $(this).attr('title', open ? 'Show trip orders' : 'Hide trip orders');
        $(this).find('i').toggleClass('ti-chevron-down', open).toggleClass('ti-chevron-up', !open);
        $detail.toggleClass('is-open', !open);
    });

    $(document).on('click', '.add-trip-orders-btn', function () {
        var $btn = $(this);
        var tripId = $btn.closest('tr').data('trip-header');
        var $error = $btn.closest('tbody').find('tr.wr-trip-detail[data-trip-detail="' + tripId + '"] .trip-charge-error');
        $error.text('');
        if (typeof window.openSodaOrderPicker !== 'function') {
            return;
        }
        window.openSodaOrderPicker({
            dealerId: $btn.data('dealer-id') || '',
            dealerName: $btn.data('dealer-name') || '',
            excludeOrderItemIds: $btn.data('exclude-ids') || [],
            subProductsOnTrip: $btn.data('sub-products') || {},
            lines: [],
            onApply: function (lines) {
                $btn.prop('disabled', true);
                $.ajax({
                    url: $btn.data('url'),
                    method: 'POST',
                    data: {
                        lines: lines.map(function (line) {
                            return {
                                order_item_id: line.order_item_id,
                                quantity: line.quantity,
                                line_role: line.line_role || null,
                                product_id: line.product_id || null,
                                bag_kg: line.bag_kg || null,
                                dispatch_kg: line.dispatch_kg || null,
                                unit_price: line.line_role === 'sub' ? (line.unit_price || null) : null
                            };
                        })
                    },
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                    success: function () {
                        window.location.reload();
                    },
                    error: function (xhr) {
                        $btn.prop('disabled', false);
                        var errors = xhr.responseJSON && xhr.responseJSON.errors;
                        $error.text(errors ? Object.values(errors)[0][0] : 'Could not add these orders.');
                    }
                });
            }
        });
    });

    function kgPerBag() { return 60; }
    function kgPerTon() { return 1000; }

    function toBags(qty, unit) {
        qty = parseFloat(qty) || 0;
        if (unit === 'Ton') return qty * (kgPerTon() / kgPerBag());
        if (unit === 'KG') return qty / kgPerBag();
        return qty;
    }

    function reportUrl(template, reportId) {
        return template.replace('REPORT_ID', reportId);
    }

    function getBagsPerHour($block) {
        var val = parseFloat($block.find('.footer-bags-per-hour').val());
        return (val > 0) ? val : defaultBagsPerHour;
    }

    function updateHoursLabel($block, rate) {
        var display = (Math.round(rate) === rate) ? rate : rate.toFixed(2);
        $block.find('.footer-hours-label').text('Production hours (÷ ' + display + ')');
    }

    function formatDispatchQty(qty, unit) {
        var n = Math.round((parseFloat(qty) || 0) * 100) / 100;
        var text = (n % 1 === 0) ? String(n) : n.toFixed(2);
        return unit ? (text + ' ' + unit) : text;
    }

    function rowUsesKg($row) {
        return String($row.data('uses-kg')) === '1';
    }

    function rowStoredBagKg($row) {
        var $input = $row.find('.item-bag-kg');
        var bagKg = $input.length ? parseFloat($input.val()) : parseFloat($row.attr('data-bag-kg'));
        return !isNaN(bagKg) && bagKg > 0 ? bagKg : 0;
    }

    function rowBagQty($row) {
        if (rowUsesKg($row)) {
            var $qtyInput = $row.find('.item-qty');
            var kg = $qtyInput.length
                ? parseFloat($qtyInput.val())
                : parseFloat($row.attr('data-dispatch-kg'));
            var bagKg = rowStoredBagKg($row);
            if (!isNaN(kg) && bagKg > 0) {
                return kg / bagKg;
            }
            if (!$qtyInput.length) {
                var storedBags = parseFloat($row.attr('data-qty'));
                return !isNaN(storedBags) ? storedBags : 0;
            }
            return 0;
        }
        var qty = parseFloat($row.find('.item-qty').val());
        if (isNaN(qty)) qty = parseFloat($row.data('qty')) || 0;
        return qty;
    }

    function formatCalcBags(bags) {
        if (Math.abs(bags - Math.round(bags)) < 0.001) {
            return String(Math.round(bags));
        }
        return (Math.round(bags * 100) / 100).toFixed(2);
    }

    function refreshCalcBags($row) {
        if (!rowUsesKg($row)) {
            return true;
        }
        var bagKg = rowStoredBagKg($row);
        var bags = rowBagQty($row);
        var whole = bagKg > 0 && bags > 0 && Math.abs(bags - Math.round(bags)) < 0.001;
        $row.attr('data-bag-kg', bagKg > 0 ? bagKg : '');
        $row.data('bag-kg', bagKg > 0 ? bagKg : '');
        $row.find('.wr-calc-bags').text(bags > 0 ? (formatCalcBags(bags) + ' Bag') : '');
        if (bagKg <= 0) {
            $row.find('.wr-kg-bag-error').text('Enter kg per bag.');
        } else {
            $row.find('.wr-kg-bag-error').text(whole || !(bags > 0) ? '' : 'Dispatch KG must divide evenly by kg per bag.');
        }
        return whole;
    }

    function rowListingQty($row) {
        var qty = parseFloat($row.find('.item-qty').val());
        if (isNaN(qty)) {
            qty = rowUsesKg($row) ? (parseFloat($row.data('dispatch-kg')) || 0) : (parseFloat($row.data('qty')) || 0);
        }
        return qty;
    }

    function refreshDispatchCounts($block) {
        var $retail = $block.find('.wr-retail-figures');
        var $soda = $block.find('.wr-soda-products');
        if (!$retail.length || !$soda.length) return;

        var retail = {};
        var soda = {};

        function addLine(type, productId, name, unit, qty) {
            qty = parseFloat(qty) || 0;
            unit = unit || '';
            if (type === 'retail') {
                retail[unit] = (retail[unit] || 0) + qty;
                return;
            }
            var key = String(productId || 0) + '|' + unit;
            if (!soda[key]) soda[key] = { name: name || 'Unknown product', unit: unit, qty: 0 };
            soda[key].qty += qty;
        }

        $block.find('.weekly-report-items-body tr[data-item-id]').each(function () {
            var $row = $(this);
            var qty = rowBagQty($row);
            addLine($row.data('order-type') || 'soda', $row.data('product-id'), $row.data('product-name'), rowUsesKg($row) ? 'Bag' : ($row.data('unit') || 'Bag'), qty);
        });

        var hidden = [];
        try {
            hidden = JSON.parse($block.find('.wr-hidden-qty').text() || '[]');
        } catch (err) {
            hidden = [];
        }
        hidden.forEach(function (line) {
            addLine(line.type, line.product_id, line.name, line.unit, line.qty);
        });

        var retailUnits = Object.keys(retail);
        if (!retailUnits.length) {
            $retail.html('<div class="wr-count-empty">No retail orders on this date.</div>');
        } else {
            $retail.html(retailUnits.map(function (unit) {
                return '<div class="wr-count-figure">' + $('<div>').text(formatDispatchQty(retail[unit], unit)).html() + '</div>';
            }).join(''));
        }

        var products = Object.keys(soda).map(function (key) { return soda[key]; });
        products.sort(function (a, b) { return String(a.name).localeCompare(String(b.name)); });
        if (!products.length) {
            $soda.html('<div class="wr-count-empty">No soda orders on this date.</div>');
        } else {
            $soda.html(products.map(function (product) {
                return '<div class="wr-product-qty"><span class="wr-product-qty-name">'
                    + $('<div>').text(product.name).html()
                    + '</span><span class="wr-product-qty-value">'
                    + $('<div>').text(formatDispatchQty(product.qty, product.unit)).html()
                    + '</span></div>';
            }).join(''));
        }
    }

    function recalcFooter($block, opts) {
        opts = opts || {};
        var total = 0;
        $block.find('.weekly-report-items-body tr[data-item-id]').each(function () {
            var $row = $(this);
            if (!rowUsesKg($row) && String($row.data('production')) === '0') {
                return;
            }
            var qty = rowBagQty($row);
            total += rowUsesKg($row) ? qty : toBags(qty, $row.data('unit'));
        });
        total += parseFloat($block.data('hidden-production')) || 0;
        var $produced = $block.find('.footer-already-produced');
        var produced = parseFloat($produced.val()) || 0;
        $block.find('.footer-already-produced-error').text('');
        $produced.removeAttr('max');
        var diff = total - produced;
        var bagsPerHour = getBagsPerHour($block);
        updateHoursLabel($block, bagsPerHour);
        var hours = opts.preserveHours
            ? (parseFloat($block.find('.footer-hours').val()) || 0)
            : (diff / bagsPerHour);
        $block.find('.footer-total').val(total.toFixed(2));
        $block.find('.footer-difference').val(diff.toFixed(2));
        refreshDispatchCounts($block);
        if (!opts.preserveHours) {
            $block.find('.footer-hours').val(hours.toFixed(2));
        }
    }

    window.enableWrSearch = function ($select) {
        if (!$select || !$select.length || typeof $.fn.select2 !== 'function') return;
        $select.each(function () {
            var $el = $(this);
            if ($el.hasClass('select2-hidden-accessible')) {
                try { $el.select2('destroy'); } catch (err) {}
            }
            $el.siblings('.select2-container').remove();
            $el.select2({
                width: '100%',
                dropdownParent: $(document.body)
            });
            // The theme script later runs $(".select2").select2().
            // Select2's own box also has class "select2", so that call wraps
            // the real dropdown in an empty one ("No results found").
            var $box = $el.next('.select2-container');
            $box.removeClass('select2').addClass('wr-search-dropdown');
            $el.off('select2:open.wrsearch').on('select2:open.wrsearch', function () {
                window.setTimeout(function () {
                    var fieldWidth = $box.outerWidth() || 180;
                    var width = Math.max(fieldWidth, 220);
                    var $open = $('body > .select2-container.select2-container--open');
                    $open.addClass('wr-search-dropdown').css({ width: width, minWidth: 0 });
                    $open.find('.select2-dropdown').css({ width: width, minWidth: 0 });
                }, 0);
            });
        });
    };

    function loadTrucks($select, transporterId, selectedTruck, $contactInput) {
        var $field = $select.closest('.wr-truck-field');
        $select.prop('disabled', true).html('<option value="">Loading…</option>');
        window.enableWrSearch($select);
        if (!transporterId) {
            $select.html('<option value="">Select transporter first</option>');
            window.enableWrSearch($select);
            if ($field.length) $field.find('.wr-truck-add-link').hide();
            return;
        }
        if ($field.length) $field.find('.wr-truck-add-link').show();
        $.get(trucksUrl + '/' + transporterId, function (res) {
            var html = '<option value="">— Select —</option>';
            (res.trucks || []).forEach(function (t) {
                var sel = selectedTruck && selectedTruck === t.truck_number ? ' selected' : '';
                html += '<option value="' + t.truck_number + '"' + sel + '>' + t.truck_number + '</option>';
            });
            $select.html(html).prop('disabled', false);
            window.enableWrSearch($select);
            if ($contactInput && res.phone && !$contactInput.val()) {
                $contactInput.val(res.phone);
            }
        }).fail(function () {
            $select.html('<option value="">Failed to load</option>').prop('disabled', false);
            window.enableWrSearch($select);
        });
    }

    function loadPendingOptions($select, dealerId) {
        var $form = $select.closest('.wr-add-item-form');
        var $hint = $form.find('.wr-add-pending-hint');
        var $qty = $form.find('.wr-add-quantity');

        $hint.text('');
        $qty.removeAttr('max').val('');

        if ($form.find('.wr-add-dealer').length && !dealerId) {
            $select.prop('disabled', true)
                .html('<option value="">— Select dealer first —</option>');
            window.loadLateFeeDispatches($form.find('.wr-add-late-fee-dispatch'), null);
            return;
        }

        $select.prop('disabled', true).html('<option value="">Loading…</option>');
        $.get(pendingItemsUrl, { dealer_id: dealerId || '' }, function (res) {
            var html = '<option value="">— Select pending order line —</option>';
            (res.results || []).forEach(function (r) {
                html += '<option value="' + r.order_item_id + '" data-pending="' + r.pending_qty + '" data-order-id="' + (r.order_id || '') + '" data-unit="' + (r.product_unit || '') + '" data-unit-price="' + (r.unit_price || 0) + '">'
                    + r.label + '</option>';
            });
            if (!(res.results || []).length) {
                html = '<option value="">— No pending orders for this dealer —</option>';
            }
            $select.html(html).prop('disabled', false);
            window.loadLateFeeDispatches($form.find('.wr-add-late-fee-dispatch'), null);
        }).fail(function () {
            $select.html('<option value="">Failed to load pending orders</option>').prop('disabled', false);
        });
    }

    function saveDispatchOrder($body, reorderUrl) {
        var n = 0;
        var orders = [];
        $body.children('tr').each(function () {
            var $tr = $(this);
            var $items = $tr.hasClass('wr-trip-detail')
                ? $tr.find('tr[data-item-id]')
                : ($tr.is('[data-item-id]') ? $tr : $());
            $items.each(function () {
                $(this).find('.item-sort-order').val(n);
                orders.push({ id: $(this).data('item-id'), sort_order: n });
                n += 1;
            });
        });
        if (!orders.length) return;
        $.ajax({
            url: reorderUrl,
            method: 'POST',
            data: { _token: csrf, _method: 'PUT', orders: orders },
            headers: { 'Accept': 'application/json' },
            error: function () {
                if (typeof show_error === 'function') show_error('Could not save the new order.');
                window.location.reload();
            }
        });
    }

    function bindDispatchSort($block, reorderUrl) {
        var $body = $block.find('tbody.weekly-report-items-body');
        if (!$body.length || $body.data('sort-ready')) return;
        $body.data('sort-ready', 1);
        var drag = null;

        function unitFrom(node) {
            var tr = node && node.closest ? node.closest('tr') : null;
            if (!tr || !$body[0].contains(tr)) return null;
            var nestedDetail = tr.closest('tr.wr-trip-detail');
            if (nestedDetail && nestedDetail !== tr) tr = nestedDetail;
            if (tr.classList.contains('wr-trip-detail')) {
                var id = tr.getAttribute('data-trip-detail');
                var header = $body.children('tr.wr-trip-header[data-trip-header="' + id + '"]')[0];
                return header ? { header: header, detail: tr } : null;
            }
            if (tr.classList.contains('wr-trip-header')) {
                var headerId = tr.getAttribute('data-trip-header');
                var detail = $body.children('tr.wr-trip-detail[data-trip-detail="' + headerId + '"]')[0] || null;
                return { header: tr, detail: detail };
            }
            if (tr.hasAttribute('data-item-id') && tr.parentElement === $body[0]) {
                return { header: tr, detail: null };
            }
            return null;
        }

        $body.on('dragstart', '.wr-drag-handle', function (e) {
            drag = unitFrom(this);
            if (!drag) {
                e.preventDefault();
                return;
            }
            drag.dropOn = null;
            e.originalEvent.dataTransfer.effectAllowed = 'move';
            e.originalEvent.dataTransfer.setData('text/plain', 'dispatch-row');
            $(drag.header).addClass('wr-row-dragging');
            if (drag.detail) $(drag.detail).addClass('wr-row-dragging');
        });

        $body.on('dragend', '.wr-drag-handle', function () {
            $body.find('.wr-row-dragging, .wr-row-drop-before, .wr-row-drop-after')
                .removeClass('wr-row-dragging wr-row-drop-before wr-row-drop-after');
            drag = null;
        });

        $body.on('dragover', 'tr', function (e) {
            if (!drag) return;
            var target = unitFrom(this);
            if (!target || target.header === drag.header) return;
            e.preventDefault();
            e.originalEvent.dataTransfer.dropEffect = 'move';
            var top = target.header.getBoundingClientRect().top;
            var bottom = (target.detail && target.detail.classList.contains('is-open'))
                ? target.detail.getBoundingClientRect().bottom
                : target.header.getBoundingClientRect().bottom;
            var after = e.originalEvent.clientY > (top + bottom) / 2;
            $body.children('tr').removeClass('wr-row-drop-before wr-row-drop-after');
            var mark = after ? (target.detail || target.header) : target.header;
            $(mark).addClass(after ? 'wr-row-drop-after' : 'wr-row-drop-before');
            target.after = after;
            drag.dropOn = target;
        });

        $body.on('drop', 'tr', function (e) {
            if (!drag || !drag.dropOn || drag.dropOn.header === drag.header) return;
            e.preventDefault();
            var target = drag.dropOn;
            var parent = drag.header.parentNode;
            var ref = target.after ? (target.detail || target.header).nextSibling : target.header;
            if (ref === drag.header) return;
            parent.insertBefore(drag.header, ref);
            if (drag.detail) parent.insertBefore(drag.detail, drag.header.nextSibling);
            $body.find('.wr-row-drop-before, .wr-row-drop-after').removeClass('wr-row-drop-before wr-row-drop-after');
            saveDispatchOrder($body, reorderUrl);
        });

        bindColumnSort($block, $body, reorderUrl);
    }

    function columnSortValue(cell) {
        if (!cell) {
            return '';
        }
        var qty = cell.querySelector('.item-qty');
        if (qty) {
            return parseFloat(qty.value) || 0;
        }
        if (cell.getAttribute('data-sort-kind') === 'number' && cell.hasAttribute('data-sort')) {
            return parseFloat(cell.getAttribute('data-sort')) || 0;
        }
        var field = cell.querySelector('select, textarea, input:not([type="hidden"]):not(.trip-reference)');
        if (field) {
            if (field.tagName === 'SELECT') {
                var option = field.options[field.selectedIndex];
                return (option ? option.text : '').trim().toLowerCase();
            }
            return (field.value || '').trim().toLowerCase();
        }
        if (cell.hasAttribute('data-sort')) {
            return (cell.getAttribute('data-sort') || '').trim().toLowerCase();
        }
        return (cell.innerText || '').replace(/\s+/g, ' ').trim().toLowerCase();
    }

    function listingUnits($body) {
        var units = [];
        Array.prototype.forEach.call($body[0].children, function (tr) {
            if (tr.classList.contains('wr-trip-detail')) {
                return;
            }
            if (tr.classList.contains('wr-trip-header')) {
                var id = tr.getAttribute('data-trip-header');
                units.push({
                    header: tr,
                    detail: $body[0].querySelector(':scope > tr.wr-trip-detail[data-trip-detail="' + id + '"]')
                });
                return;
            }
            if (tr.hasAttribute('data-item-id')) {
                units.push({ header: tr, detail: null });
            }
        });
        return units;
    }

    function bindColumnSort($block, $body, reorderUrl) {
        function markHeader(th, asc) {
            var row = th.parentElement;
            Array.prototype.forEach.call(row.children, function (other) {
                other.classList.remove('wr-sort-asc', 'wr-sort-desc');
                other.removeAttribute('data-dir');
            });
            th.setAttribute('data-dir', asc ? 'asc' : 'desc');
            th.classList.add(asc ? 'wr-sort-asc' : 'wr-sort-desc');
        }

        $block.on('click', 'table.weekly-report-items-table > thead th.wr-col-sort', function () {
            var th = this;
            var index = th.cellIndex;
            var asc = th.getAttribute('data-dir') !== 'asc';
            var units = listingUnits($body);
            units.sort(function (a, b) {
                var av = columnSortValue(a.header.cells[index]);
                var bv = columnSortValue(b.header.cells[index]);
                if (typeof av === 'number' || typeof bv === 'number') {
                    return (Number(av) || 0) - (Number(bv) || 0);
                }
                return String(av).localeCompare(String(bv), undefined, { numeric: true, sensitivity: 'base' });
            });
            if (!asc) {
                units.reverse();
            }
            units.forEach(function (unit) {
                $body[0].appendChild(unit.header);
                if (unit.detail) {
                    $body[0].appendChild(unit.detail);
                }
            });
            markHeader(th, asc);
            if ($body.find('.wr-drag-handle').length) {
                saveDispatchOrder($body, reorderUrl);
            }
        });

        $block.on('click', 'table.wr-detail-table > thead th.wr-detail-col-sort', function (e) {
            e.stopPropagation();
            var th = this;
            var table = th.closest('table');
            var tbody = table ? table.tBodies[0] : null;
            if (!tbody) {
                return;
            }
            var index = th.cellIndex;
            var numeric = th.getAttribute('data-sort-kind') === 'number';
            var asc = th.getAttribute('data-dir') !== 'asc';
            var rows = Array.prototype.slice.call(tbody.rows);
            rows.sort(function (a, b) {
                var av = columnSortValue(a.cells[index]);
                var bv = columnSortValue(b.cells[index]);
                if (numeric || typeof av === 'number' || typeof bv === 'number') {
                    return (Number(av) || 0) - (Number(bv) || 0);
                }
                return String(av).localeCompare(String(bv), undefined, { numeric: true, sensitivity: 'base' });
            });
            if (!asc) {
                rows.reverse();
            }
            rows.forEach(function (row) {
                tbody.appendChild(row);
            });
            markHeader(th, asc);
            if ($body.find('.wr-drag-handle').length) {
                saveDispatchOrder($body, reorderUrl);
            }
        });
    }

    function initDayBlock($block) {
        var reportId = $block.data('report-id');
        if (!reportId) return;

        var itemUpdateBase = reportUrl(itemUpdateBaseTemplate, reportId);
        var reorderUrl = reportUrl(reorderUrlTemplate, reportId);
        var alreadyProducedUrl = reportUrl(alreadyProducedUrlTemplate, reportId);

        window.enableWrSearch($block.find('.wr-transport-select, .wr-truck-select, .wr-add-dealer'));
        bindDispatchSort($block, reorderUrl);
        refreshDispatchCounts($block);

        $block.find('.weekly-report-items-body tr[data-locked="0"], .weekly-report-items-body tr.wr-trip-header').each(function () {
            var $row = $(this);
            var tid = $row.find('.wr-transport-select').val();
            var $truck = $row.find('.wr-truck-select');
            if (tid && $truck.length) {
                loadTrucks($truck, tid, $truck.data('current'), $row.find('.item-contact, .trip-driver-contact'));
            }
        });

        var $addForm = $block.find('.wr-add-item-form');
        if ($addForm.length && !$addForm.hasClass('wr-add-trip-form')) {
            var $dealer = $addForm.find('.wr-add-dealer');
            if ($dealer.length) {
                loadPendingOptions($addForm.find('.wr-add-order-item'), $dealer.val());
            } else {
                loadPendingOptions($addForm.find('.wr-add-order-item'), null);
            }
        }

        function wrMoney(n) {
            return '₹ ' + (Number(n) || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        function refreshRowFinal($row) {
            var bags = rowBagQty($row);
            var listQty = rowListingQty($row);
            var rate = parseFloat($row.find('.item-less-freight').val()) || 0;
            var price = parseFloat($row.data('unit-price')) || 0;
            var bagKg = parseFloat($row.data('bag-kg')) || 0;
            var calcPrice = price;
            var gross = rowUsesKg($row) ? (listQty * price) : (bags * price);
            var less = bags * rate;
            var finalAmt = Math.max(0, gross - less);
            var $lateInput = $row.find('.item-late-fee');
            var late = $lateInput.length ? (parseFloat($lateInput.val()) || 0) : (parseFloat($row.data('late-fee')) || 0);
            var behalf = '';
            var $dispatch = $row.find('.item-late-fee-dispatch');
            if ($dispatch.val()) {
                behalf = $.trim($dispatch.find('option:selected').text());
            }
            var html = '<div>' + (rowUsesKg($row) ? (listQty + ' KG') : listQty) + ' × ' + wrMoney(calcPrice) + '</div>'
                + '<div>= ' + wrMoney(gross) + '</div>';
            if (rate > 0) html += '<div>− ' + wrMoney(less) + '</div>';
            if (late > 0) {
                html += '<div>+ ' + wrMoney(late) + ' late' + (behalf ? ' for ' + $('<div>').text(behalf).html() : '') + '</div>';
            }
            html += '<div class="wr-final-figure">' + wrMoney(finalAmt + late) + '</div>';
            $row.find('.wr-final-amount').html(html);
            $row.find('td.wr-cell-final').attr('data-sort', (finalAmt + late).toFixed(2));
            var qtyCell = $row.find('.item-qty').closest('td');
            if (qtyCell.length) {
                qtyCell.attr('data-sort', listQty);
            }
        }

        function tripLinesFromRows($rows) {
            return $rows.map(function () {
                var $row = $(this);
                var lineQty = rowBagQty($row);
                return {
                    quantity: lineQty,
                    listing_qty: rowListingQty($row),
                    uses_kg: rowUsesKg($row),
                    unit_price: $row.data('unit-price'),
                    product_unit: rowUsesKg($row) ? 'KG' : ($row.data('unit') || '')
                };
            }).get();
        }

        function refreshTripHeader($header) {
            if (!$header.length || !window.sodaTripTotals) {
                return;
            }
            var tripId = $header.data('trip-header');
            var $rows = $header.closest('tbody').find('tr[data-trip-id="' + tripId + '"]');
            var $charges = $header.closest('tbody').find('tr.wr-trip-detail[data-trip-detail="' + tripId + '"]');
            var rate = parseFloat($charges.find('.trip-less-freight').val()) || 0;
            var late = parseFloat($charges.find('.trip-late-fee').val()) || 0;
            var credit = parseFloat($header.attr('data-credit-off')) || 0;
            var totals = window.sodaTripTotals(tripLinesFromRows($rows), rate, late, credit);
            $header.find('.trip-qty-figure').text(totals.qtyLabel);
            $header.find('.trip-qty-figure').closest('td').attr('data-sort', totals.qty);
            $header.find('.trip-total-figure').text(wrMoney(totals.finalAmt));
            $header.find('.trip-total-figure').closest('td').attr('data-sort', Number(totals.finalAmt || 0).toFixed(2));
            var breakdown = 'Goods ' + wrMoney(totals.gross);
            if (totals.freight > 0) {
                breakdown += ' − freight ' + wrMoney(totals.freight);
            }
            if (totals.credit > 0) {
                breakdown += ' − credit ' + wrMoney(totals.credit);
            }
            if (totals.late > 0) {
                breakdown += ' + late fee ' + wrMoney(totals.late);
            }
            if (totals.rateTooHigh) {
                breakdown += '<div class="text-danger">Less freight cannot be more than the goods amount ' + wrMoney(totals.gross) + '.</div>';
            }
            $header.find('.trip-total-breakdown').html(breakdown);
        }

        function refreshAddFreight($form) {
            if ($form.hasClass('wr-add-trip-form')) {
                var lines = $form.data('tripLines') || [];
                var $preview = $form.find('.wr-add-freight-preview');
                if (!lines.length || !window.sodaTripTotals) {
                    $preview.html('');
                    return;
                }
                var rate = parseFloat($form.find('.wr-add-less-freight').val()) || 0;
                var late = parseFloat($form.find('.wr-add-late-fee').val()) || 0;
                var credit = 0;
                $form.find('.trip-credit-box input').each(function () {
                    credit += parseFloat($(this).val()) || 0;
                });
                $preview.html(window.sodaTripTotalHtml(window.sodaTripTotals(lines, rate, late, credit)));
                return;
            }
            var qty = parseFloat($form.find('.wr-add-quantity').val()) || 0;
            var rate = parseFloat($form.find('.wr-add-less-freight').val()) || 0;
            var price = parseFloat($form.find('.wr-add-order-item option:selected').data('unit-price')) || 0;
            var $preview = $form.find('.wr-add-freight-preview');
            if (qty <= 0 || price <= 0) {
                $preview.text('');
                return;
            }
            var gross = qty * price;
            var less = qty * rate;
            var finalAmt = Math.max(0, gross - less);
            var text = qty + ' × ' + wrMoney(price) + ' = ' + wrMoney(gross);
            if (rate > 0) text += ' − less freight ' + wrMoney(less);
            text += ' = ' + wrMoney(finalAmt);
            $preview.text(text);
        }

        function renderTripLines($form, lines) {
            $form.data('tripLines', lines || []);
            var html = '';
            html = window.formatSodaTripLines ? window.formatSodaTripLines(lines, false) : '';
            $form.find('.wr-trip-lines').html(html);
            if (window.renderTripCredit) {
                window.renderTripCredit($form.find('.trip-credit-box'), lines || []);
            }
            var total = (lines || []).reduce(function (sum, line) {
                return sum + (parseInt(line.quantity, 10) || 0);
            }, 0);
            $form.find('.wr-trip-summary').text(lines && lines.length
                ? (lines.length + ' orders · ' + total + ' qty')
                : 'No orders selected.');
            refreshAddFreight($form);
        }

        $block.on('input change', '.item-qty, .item-bag-kg, .item-unit-price, .item-less-freight, .item-late-fee, .item-late-fee-dispatch', function () {
            var $priceRow = $(this).closest('tr');
            if ($(this).hasClass('item-unit-price')) {
                $priceRow.attr('data-unit-price', $(this).val() || 0);
                $priceRow.data('unit-price', $(this).val() || 0);
            }
            var $row = $(this).closest('tr');
            if ($(this).hasClass('item-less-freight') && $row.data('trip-id')) {
                var rate = $(this).val();
                $block.find('tr[data-trip-id="' + $row.data('trip-id') + '"] .item-less-freight').not(this).val(rate);
                $block.find('tr[data-trip-id="' + $row.data('trip-id') + '"]').each(function () {
                    refreshRowFinal($(this));
                });
                return;
            }
            refreshRowFinal($row);
            if ($row.data('trip-id')) {
                refreshTripHeader($block.find('tr[data-trip-header="' + $row.data('trip-id') + '"]'));
            }
        });
        $block.on('input change', '.trip-less-freight, .trip-late-fee', function () {
            var tripId = $(this).closest('tr.wr-trip-detail').data('trip-detail');
            refreshTripHeader($block.find('tr[data-trip-header="' + tripId + '"]'));
        });
        $block.on('input change', '.wr-add-quantity, .wr-add-less-freight, .wr-add-late-fee, .wr-add-order-item, .trip-credit-box input', function () {
            refreshAddFreight($(this).closest('.wr-add-item-form'));
        });

        $block.on('change', '.wr-add-order-item', function () {
            var $form = $(this).closest('.wr-add-item-form');
            var orderId = $(this).find('option:selected').data('order-id') || '';
            window.loadLateFeeDispatches($form.find('.wr-add-late-fee-dispatch'), orderId, '', '', true);
        });

        $block.on('change', '.wr-add-dealer', function () {
            var $form = $(this).closest('.wr-add-item-form');
            $form.find('.dealer_id_error, .order_item_id_error, .quantity_error, .no_of_entries_error, .lines_error').text('');
            if ($form.hasClass('wr-add-trip-form')) {
                renderTripLines($form, []);
                window.loadLateFeeDispatches($form.find('.wr-add-late-fee-dispatch'), null);
                return;
            }
            loadPendingOptions($form.find('.wr-add-order-item'), $(this).val());
        });

        $block.on('change', '.wr-transport-select', function () {
            var $scope = $(this).closest('tr, .wr-add-item-form, .wr-add-retail-form');
            var phone = $(this).find(':selected').attr('data-phone') || '';
            $scope.find('.item-contact, .wr-add-contact').val(phone);
            loadTrucks(
                $scope.find('.wr-truck-select'),
                $(this).val(),
                null,
                $scope.find('.item-contact, .wr-add-contact')
            );
        });

        $block.on('input change', '.item-qty, .item-bag-kg', function () {
            var $row = $(this).closest('tr[data-item-id]');
            if ($row.length) {
                var bags = rowBagQty($row);
                $row.attr('data-qty', bags);
                $row.data('qty', bags);
                if (rowUsesKg($row)) {
                    $row.attr('data-dispatch-kg', rowListingQty($row));
                    $row.data('dispatch-kg', rowListingQty($row));
                    refreshCalcBags($row);
                }
            }
            recalcFooter($block);
        });

        $block.on('change', '.wr-add-order-item', function () {
            var pending = $(this).find(':selected').data('pending');
            var unit = $(this).find(':selected').data('unit') || '';
            var $hint = $block.find('.wr-add-pending-hint');
            var $qty = $block.find('.wr-add-quantity');
            var $entries = $block.find('.wr-add-entries');
            if (pending) {
                $hint.text('Remaining: ' + pending + (unit ? ' ' + unit : ''));
                $qty.attr('max', pending).val(pending);
                if (!$entries.val() || parseInt($entries.val(), 10) < 1) {
                    $entries.val(1);
                }
            } else {
                $hint.text('');
            }
            $block.find('.quantity_error, .no_of_entries_error').text('');
        });

        $block.on('change', '.wr-order-type', function () {
            var retail = $(this).val() === 'retail';
            var $panel = $(this).closest('.wr-add-panel');
            $panel.find('.wr-soda-add').toggle(!retail);
            $panel.find('.wr-retail-add').toggle(retail);
        });

        function syncRetailForm($form) {
            var existing = $form.find('.wr-retail-mode:checked').val() === 'existing';
            var credit = existing
                ? ($form.find('.wr-retail-order :selected').data('payment-type') === 'credit')
                : ($form.find('.wr-retail-payment-type').val() === 'credit');
            $form.find('.wr-retail-new').toggle(!existing);
            $form.find('.wr-retail-existing').toggle(existing);
            $form.find('.wr-retail-late-fee').toggle(credit);
            if (!credit) {
                $form.find('[name="accrued_late_fee"]').val('');
            }
        }

        $block.on('change', '.wr-retail-mode, .wr-retail-payment-type', function () {
            syncRetailForm($(this).closest('.wr-add-retail-form'));
        });

        $block.on('change', '.wr-retail-brand', function () {
            var brand = String($(this).val() || '');
            var $product = $(this).closest('form').find('.wr-retail-product');
            $product.find('option').each(function () {
                var optionBrand = String($(this).data('brand') || '');
                $(this).toggle(!optionBrand || !brand || optionBrand === brand);
            });
            $product.val('');
        });

        $block.on('input', '.wr-retail-order-qty', function () {
            var $form = $(this).closest('form');
            var qty = $(this).val();
            $form.find('.wr-retail-dispatch-qty').attr('max', qty).val(qty);
        });

        $block.on('change', '.wr-retail-product', function () {
            var price = $(this).find(':selected').data('price');
            if (price !== undefined && price !== '') {
                $(this).closest('form').find('.wr-retail-price').val(price);
            }
        });

        $block.on('change', '.wr-retail-order', function () {
            var $form = $(this).closest('form');
            var pending = $(this).find(':selected').data('pending');
            var orderId = $(this).find(':selected').data('order-id') || '';
            if (pending) {
                $form.find('.wr-retail-dispatch-qty').attr('max', pending).val(pending);
            }
            syncRetailForm($form);
        });

        $block.find('.wr-retail-add').each(function () {
            var $select = $(this).find('.wr-retail-order');
            $.get(pendingItemsUrl, { order_type: 'retail' }, function (res) {
                var html = '<option value="">— Select pending retail order —</option>';
                (res.results || []).forEach(function (r) {
                    html += '<option value="' + r.order_item_id + '" data-pending="' + r.pending_qty + '" data-order-id="' + (r.order_id || '') + '" data-payment-type="' + (r.payment_type || 'cash') + '">'
                        + $('<div>').text(r.label).html() + '</option>';
                });
                $select.html(html);
            });
        });

        $block.on('submit', '.wr-add-retail-form', function (e) {
            e.preventDefault();
            var $form = $(this);
            $form.find('[class$="_error"]').text('');
            $.ajax({
                url: $form.attr('action'),
                method: 'POST',
                data: $form.serialize(),
                headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                success: function () {
                    window.location.reload();
                },
                error: function (xhr) {
                    var errors = (xhr.responseJSON && xhr.responseJSON.errors) || {};
                    $.each(errors, function (key, msgs) {
                        $form.find('.' + key + '_error').text(msgs[0]);
                    });
                    if (!Object.keys(errors).length) {
                        show_error((xhr.responseJSON && xhr.responseJSON.message) || 'Could not add the retail order.');
                    }
                }
            });
        });

        function openAddFormOrders($form) {
            var now = Date.now();
            if (window.__sodaPickerAt && now - window.__sodaPickerAt < 400) {
                return;
            }
            var $dealer = $form.find('.wr-add-dealer');
            $form.find('.dealer_id_error, .lines_error').text('');
            if ($dealer.length && !$dealer.val()) {
                $form.find('.dealer_id_error').text('Please select a dealer.');
                return;
            }
            window.__sodaPickerAt = now;
            if (typeof window.openSodaOrderPicker !== 'function') {
                return;
            }
            window.openSodaOrderPicker({
                dealerId: $dealer.val() || '',
                dealerName: $dealer.length ? $.trim($dealer.find('option:selected').text()) : '',
                lines: $form.data('tripLines') || [],
                onApply: function (lines) {
                    renderTripLines($form, lines);
                    window.loadLateFeeDispatches($form.find('.wr-add-late-fee-dispatch'), lines[0] ? lines[0].order_id : null, '', '', true);
                }
            });
        }

        $block.find('.wr-add-trip-form').each(function () {
            var $form = $(this);
            $form.data('openTripOrders', function () {
                openAddFormOrders($form);
            });
            $form.data('applyTripLines', function (lines) {
                renderTripLines($form, lines || []);
                window.loadLateFeeDispatches($form.find('.wr-add-late-fee-dispatch'), lines && lines[0] ? lines[0].order_id : null, '', '', true);
            });
            $form.off('soda-orders-applied').on('soda-orders-applied', function (event, lines) {
                $form.data('applyTripLines')(lines || []);
            });
        });

        $block.on('mouseup click', '.wr-open-order-picker', function () {
            openAddFormOrders($(this).closest('.wr-add-trip-form'));
        });

        $block.on('submit', '.wr-add-trip-form', function (e) {
            e.preventDefault();
            var $form = $(this);
            $form.find('.text-danger.small').text('');
            var lines = $form.data('tripLines') || [];
            var $dealer = $form.find('.wr-add-dealer');
            if ($dealer.length && !$dealer.val()) {
                $form.find('.dealer_id_error').text('Please select a dealer.');
                return;
            }
            if (!lines.length) {
                $form.find('.lines_error').text('Select at least one order and enter a quantity.');
                return;
            }
            var data = $form.serializeArray();
            lines.forEach(function (line, index) {
                data.push({ name: 'lines[' + index + '][order_item_id]', value: line.order_item_id });
                data.push({ name: 'lines[' + index + '][quantity]', value: line.quantity });
                if (line.line_role) data.push({ name: 'lines[' + index + '][line_role]', value: line.line_role });
                if (line.product_id) data.push({ name: 'lines[' + index + '][product_id]', value: line.product_id });
                if (line.bag_kg) data.push({ name: 'lines[' + index + '][bag_kg]', value: line.bag_kg });
                if (line.dispatch_kg) data.push({ name: 'lines[' + index + '][dispatch_kg]', value: line.dispatch_kg });
                if (line.line_role === 'sub' && line.unit_price) data.push({ name: 'lines[' + index + '][unit_price]', value: line.unit_price });
            });
            $.ajax({
                url: $form.attr('action'),
                method: 'POST',
                data: $.param(data),
                headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                success: function () {
                    window.location.reload();
                },
                error: function (xhr) {
                    var errors = (xhr.responseJSON && xhr.responseJSON.errors) || {};
                    $.each(errors, function (key, msgs) {
                        var field = String(key).replace(/\./g, '_');
                        var $slot = $form.find('.' + field + '_error');
                        if (!$slot.length && field.indexOf('lines_') === 0) {
                            $slot = $form.find('.lines_error');
                        }
                        ($slot.length ? $slot : $form.find('.lines_error')).text(msgs[0]);
                    });
                    if (!Object.keys(errors).length) {
                        show_error((xhr.responseJSON && xhr.responseJSON.message) || 'Could not add the trip.');
                    }
                }
            });
        });

        $block.on('submit', '.wr-add-item-form', function (e) {
            if ($(this).hasClass('wr-add-trip-form')) {
                return;
            }
            e.preventDefault();
            var $form = $(this);
            $form.find('.dealer_id_error, .order_item_id_error, .quantity_error, .no_of_entries_error').text('');

            var $dealer = $form.find('.wr-add-dealer');
            if ($dealer.length && !$dealer.val()) {
                $form.find('.dealer_id_error').text('Please select a dealer.');
                return;
            }

            var qty = parseInt($form.find('.wr-add-quantity').val(), 10) || 0;
            var entries = parseInt($form.find('.wr-add-entries').val(), 10) || 0;
            var pending = parseInt($form.find('.wr-add-order-item :selected').data('pending'), 10) || 0;

            if (entries < 1) {
                $form.find('.no_of_entries_error').text('No. of Entries must be at least 1.');
                return;
            }
            if (pending > 0 && qty * entries > pending) {
                var msg = 'Qty × No. of Entries (' + qty + ' × ' + entries + ' = ' + (qty * entries)
                    + ') cannot exceed the remaining pending quantity (' + pending + ').';
                $form.find('.no_of_entries_error').text(msg);
                return;
            }

            $.ajax({
                url: $form.attr('action'),
                method: 'POST',
                data: $form.serialize(),
                headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                success: function () {
                    window.location.reload();
                },
                error: function (xhr) {
                    var errors = (xhr.responseJSON && xhr.responseJSON.errors) || {};
                    $.each(errors, function (key, msgs) {
                        $form.find('.' + key + '_error').text(msgs[0]);
                    });
                    if (!Object.keys(errors).length) {
                        show_error((xhr.responseJSON && xhr.responseJSON.message) || 'Could not add row.');
                    }
                }
            });
        });

        $block.on('click', '.save-item-btn', function () {
            var $row = $(this).closest('tr');
            var id = $row.data('item-id');
            if (rowUsesKg($row) && !refreshCalcBags($row)) {
                show_error($row.find('.wr-kg-bag-error').text() || 'Dispatch KG must divide evenly by kg per bag.');
                return;
            }
            var payload = {
                quantity: rowUsesKg($row) ? Math.round(rowBagQty($row)) : $row.find('.item-qty').val(),
                bag_kg: rowUsesKg($row) ? (rowStoredBagKg($row) || null) : null,
                dispatch_kg: rowUsesKg($row) ? rowListingQty($row) : null,
                unit_price: $row.find('.item-unit-price').length ? $row.find('.item-unit-price').val() : null,
                less_freight_per_qty: $row.find('.item-less-freight').val(),
                accrued_late_fee: $row.find('.item-late-fee').val(),
                late_fee_dispatch_id: $row.find('.item-late-fee-dispatch').val() || null,
                transport_id: $row.find('.wr-transport-select').val() || $row.find('.item-transport-id').val() || null,
                truck_number: $row.find('.wr-truck-select').val() || $row.find('.item-truck-number').val() || null,
                driver_contact: $row.find('.item-contact').val() || null,
                note: $row.find('.item-note').val() || null,
                sort_order: $row.find('.item-sort-order').val(),
                _token: csrf,
                _method: 'PUT'
            };
            $.ajax({
                url: itemUpdateBase + '/' + id,
                method: 'POST',
                data: payload,
                headers: { 'Accept': 'application/json' },
                success: function (res) {
                    if ($row.data('trip-id')) {
                        window.location.reload();
                        return;
                    }
                    $row.attr('data-qty', payload.quantity);
                    $row.data('qty', payload.quantity);
                    $row.data('late-fee', payload.accrued_late_fee || 0);
                    refreshRowFinal($row);
                    if (res.total !== undefined) {
                        $block.find('.footer-total').val(parseFloat(res.total).toFixed(2));
                        $block.find('.footer-difference').val(parseFloat(res.difference).toFixed(2));
                        $block.find('.footer-hours').val(parseFloat(res.hours).toFixed(2));
                        refreshDispatchCounts($block);
                    } else {
                        recalcFooter($block);
                    }
                    if (typeof show_success === 'function') show_success(res.message || 'Saved');
                },
                error: function (xhr) {
                    var msg = 'Could not save row.';
                    var errors = xhr.responseJSON && xhr.responseJSON.errors;
                    if (errors) msg = Object.values(errors)[0][0];
                    show_error(msg);
                }
            });
        });

        $block.on('change', '.item-sort-order', function () {
            var orders = [];
            $block.find('.weekly-report-items-body tr[data-item-id]').each(function () {
                var $r = $(this);
                var so = $r.find('.item-sort-order').val();
                if (so === undefined) return;
                orders.push({ id: $r.data('item-id'), sort_order: parseInt(so, 10) || 0 });
            });
            $.ajax({
                url: reorderUrl,
                method: 'POST',
                data: { _token: csrf, _method: 'PUT', orders: orders },
                headers: { 'Accept': 'application/json' }
            });
        });

        $block.on('click', '.save-footer-btn', function () {
            $block.find('.footer-already-produced-error').text('');
            $block.find('.footer-bags-per-hour-error').text('');
            $.ajax({
                url: alreadyProducedUrl,
                method: 'POST',
                data: {
                    _token: csrf,
                    already_produced: $block.find('.footer-already-produced').val(),
                    production_hours: $block.find('.footer-hours').val(),
                    bags_per_hour: $block.find('.footer-bags-per-hour').val()
                },
                headers: { 'Accept': 'application/json' },
                success: function (res) {
                    $block.find('.footer-total').val(parseFloat(res.total).toFixed(2));
                    $block.find('.footer-difference').val(parseFloat(res.difference).toFixed(2));
                    $block.find('.footer-hours').val(parseFloat(res.hours).toFixed(2));
                    if (res.bags_per_hour !== undefined) {
                        $block.find('.footer-bags-per-hour').val(parseFloat(res.bags_per_hour).toFixed(2));
                        updateHoursLabel($block, parseFloat(res.bags_per_hour));
                    }
                    refreshDispatchCounts($block);
                    if (typeof show_success === 'function') show_success('Updated');
                },
                error: function (xhr) {
                    var errors = xhr.responseJSON && xhr.responseJSON.errors;
                    if (errors && errors.already_produced) {
                        $block.find('.footer-already-produced-error').text(errors.already_produced[0]);
                    } else if (errors && errors.bags_per_hour) {
                        $block.find('.footer-bags-per-hour-error').text(errors.bags_per_hour[0]);
                    } else {
                        show_error('Could not update footer values.');
                    }
                }
            });
        });

        $block.on('input change', '.footer-already-produced', function () {
            recalcFooter($block, { preserveHours: false });
        });

        $block.on('input change', '.footer-bags-per-hour', function () {
            recalcFooter($block, { preserveHours: false });
        });

        $block.on('input change', '.footer-hours', function () {
            recalcFooter($block, { preserveHours: true });
        });

        $block.on('submit', '.mark-trip-paid-form', function (e) {
            e.preventDefault();
            var form = this;
            Swal.fire({
                title: 'Mark this trip as paid?',
                text: 'Every order on this trip will be set to Paid.',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'Mark as paid',
                cancelButtonText: 'Cancel',
                customClass: { confirmButton: 'btn btn-primary', cancelButton: 'btn btn-secondary' }
            }).then(function (result) {
                if (result.isConfirmed) form.submit();
            });
        });

        $block.on('submit', '.delete-trip-form', function (e) {
            e.preventDefault();
            var form = this;
            Swal.fire({
                title: 'Remove this trip?',
                text: 'Every order on this trip will be removed.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Yes, remove',
                cancelButtonText: 'Cancel',
                customClass: { confirmButton: 'btn btn-primary', cancelButton: 'btn btn-secondary' }
            }).then(function (result) {
                if (result.isConfirmed) form.submit();
            });
        });

        $block.on('submit', '.delete-item-form', function (e) {
            e.preventDefault();
            var form = this;
            var fromTrip = $(form).find('[data-from-trip]').length > 0;
            Swal.fire({
                title: fromTrip ? 'Remove this order from the trip?' : 'Remove row?',
                text: fromTrip ? 'The other orders on this trip stay.' : '',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Yes, remove',
                cancelButtonText: 'Cancel',
                customClass: { confirmButton: 'btn btn-primary', cancelButton: 'btn btn-secondary' }
            }).then(function (result) {
                if (result.isConfirmed) form.submit();
            });
        });

        @if (auth()->user()->can('edit-weekly-report') && auth()->user()->can('add-dispatch'))
        $block.on('click', '.confirm-item-btn', function () {
            var itemId = $(this).data('item-id');
            var retail = String($(this).data('order-type')) === 'retail';
            var confirmUrl = itemUpdateBase + '/' + itemId + '/confirm';
            $('#confirmFormError').text('');
            $('#confirmItemForm').attr('action', confirmUrl);
            $('#wrConfirm_status_partial').closest('.form-check').toggle(!retail);
            if (window.dispatchPaymentStatusHelpers) {
                window.dispatchPaymentStatusHelpers.setFormStatus($('#confirmItemForm'), 0, '');
            }
            if (retail) {
                $('#wrConfirm_partial_amount_wrap').hide();
            }
            window.wrConfirmModal.show();
        });
        @endif
    }

    $(function () {
        $('.weekly-report-day-block').each(function () {
            initDayBlock($(this));
        });
    });

    @if (auth()->user()->can('edit-weekly-report') && auth()->user()->can('add-dispatch'))
    window.wrConfirmModal = (function () {
        var el = document.getElementById('confirmItemModal');
        if (!el || !window.bootstrap || typeof bootstrap.Modal.getOrCreateInstance !== 'function') {
            return { show: function () {} };
        }
        try {
            return bootstrap.Modal.getOrCreateInstance(el);
        } catch (err) {
            return { show: function () {} };
        }
    })();
    window.wrTripConfirmModal = (function () {
        var el = document.getElementById('confirmTripModal');
        if (!el || !window.bootstrap || typeof bootstrap.Modal.getOrCreateInstance !== 'function') {
            return { show: function () {} };
        }
        try {
            return bootstrap.Modal.getOrCreateInstance(el);
        } catch (err) {
            return { show: function () {} };
        }
    })();

    $(document).on('click', '.confirm-trip-btn', function () {
        var lines = $(this).data('lines') || [];
        var html = '';
        lines.forEach(function (line) {
            var goods = '₹ ' + (Number(line.goods) || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            html += '<div class="small mb-1">' + $('<div>').text(line.order + ' · ' + line.product + ' · ' + line.qty + ' · ' + goods).html() + '</div>';
        });
        $('#confirmTripLines').html(html);
        var total = Number($(this).data('total')) || 0;
        $('#confirmTripTotal').text('₹ ' + total.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
        $('#confirmTripForm').find('[name="status"][value="0"]').prop('checked', true);
        $('#confirmTripPartial').prop('hidden', true).find('input').val('');
        $('#confirmTripMarkPaid').text('Mark as paid');
        $('#confirmTripForm').find('[name="mark_paid"]').val('0');
        $('#confirmTripForm').attr('action', $(this).data('confirm-url'));
        $('#confirmTripError').text('');
        window.wrTripConfirmModal.show();
    });

    $(document).on('change', '#confirmTripForm input[name="status"]', function () {
        $('#confirmTripPartial').prop('hidden', $(this).val() !== '2');
        if ($(this).val() !== '2') {
            $('#confirmTripPartial input').val('');
        }
        $('#confirmTripForm').find('[name="mark_paid"]').val('0');
        $('#confirmTripMarkPaid').text('Mark as paid');
    });

    $('#confirmTripMarkPaid').on('click', function () {
        $('#confirmTripForm').find('[name="status"][value="1"]').prop('checked', true);
        $('#confirmTripPartial').prop('hidden', true).find('input').val('');
        $('#confirmTripForm').find('[name="mark_paid"]').val('1');
        $(this).text('Trip set to Paid');
    });

    $(document).on('click', '.change-dispatch-date-btn', function () {
        var $btn = $(this);
        var modalEl = document.getElementById('changeDispatchDateModal');
        if (!modalEl) {
            return;
        }
        var label = $btn.data('label') || 'this entry';
        $('#changeDispatchDateForm').attr('action', $btn.data('url') || '');
        $('#changeDispatchDateLabel').text('Move ' + label + ' to another Daily Dispatch day. This stays available until it is confirmed.');
        $('#changeDispatchDateError').addClass('d-none');
        var input = document.getElementById('changeDispatchDateInput');
        if (input._flatpickr) {
            input._flatpickr.setDate($btn.data('current') || '', false);
        } else {
            $(input).val($btn.data('current') || '');
        }
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    });

    var changeDateInput = document.getElementById('changeDispatchDateInput');
    if (changeDateInput && typeof flatpickr === 'function' && !changeDateInput._flatpickr) {
        flatpickr(changeDateInput, {
            dateFormat: 'Y-m-d',
            altInput: true,
            altFormat: 'd-m-Y',
            allowInput: true
        });
    }
    $('#changeDispatchDateForm').on('submit', function (e) {
        if (!$.trim($('#changeDispatchDateInput').val())) {
            e.preventDefault();
            $('#changeDispatchDateError').removeClass('d-none');
        }
    });

    $(document).on('click', '.save-trip-btn', function () {
        var $btn = $(this);
        var $header = $btn.closest('tr');
        var $detail = $header.closest('tbody').find('tr.wr-trip-detail[data-trip-detail="' + $btn.data('trip-id') + '"]');
        var $box = $detail.find('.wr-trip-charges');
        var $error = $detail.find('.trip-charge-error');
        var lines = [];
        $error.text('');
        var tripTransport = $header.find('.wr-transport-select').val() || null;
        var tripTruck = $header.find('.wr-truck-select').val() || null;
        var tripContact = $header.find('.trip-driver-contact').val();
        var $tripNote = $header.find('.trip-note').not('.trip-reference');
        var tripNote = $tripNote.length ? ($tripNote.val() || null) : null;
        var $tripReference = $header.find('.trip-reference');
        var tripQtyError = '';
        $header.closest('tbody').find('tr[data-trip-id="' + $btn.data('trip-id') + '"][data-locked="0"]').each(function () {
            var $row = $(this);
            if (rowUsesKg($row) && !refreshCalcBags($row)) {
                tripQtyError = $row.find('.wr-kg-bag-error').text() || 'Dispatch KG must divide evenly by kg per bag.';
                return false;
            }
            lines.push({
                id: $row.data('item-id'),
                quantity: rowUsesKg($row) ? Math.round(rowBagQty($row)) : $row.find('.item-qty').val(),
                bag_kg: rowUsesKg($row) ? (rowStoredBagKg($row) || null) : null,
                dispatch_kg: rowUsesKg($row) ? rowListingQty($row) : null,
                unit_price: $row.find('.item-unit-price').length ? $row.find('.item-unit-price').val() : null,
                transport_id: tripTransport,
                truck_number: tripTruck,
                driver_contact: tripContact !== undefined ? (tripContact || null) : ($row.find('.item-contact').val() || null),
                note: $tripNote.length ? tripNote : ($row.find('.item-note').val() || null),
                sort_order: $row.find('.item-sort-order').val()
            });
        });
        if (tripQtyError) {
            $error.text(tripQtyError);
            return;
        }
        $btn.prop('disabled', true);
        $.ajax({
            url: $btn.data('save-url'),
            method: 'POST',
            data: {
                _method: 'PUT',
                lines: lines,
                less_freight_per_qty: $box.find('.trip-less-freight').val(),
                accrued_late_fee: $box.find('.trip-late-fee').val(),
                late_fee_dispatch_id: $box.find('.trip-late-fee-dispatch').val(),
                transport_id: tripTransport,
                truck_number: tripTruck,
                driver_contact: tripContact !== undefined ? (tripContact || null) : null,
                note: $tripNote.length ? (tripNote || '') : undefined,
                reference: $tripReference.length ? ($tripReference.val() || '') : undefined,
                bill_to_dealer_id: $header.find('.bill-to-panel').is(':visible') ? ($header.find('.trip-bill-to-dealer').val() || '') : ''
            },
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            success: function () {
                window.location.reload();
            },
            error: function (xhr) {
                $btn.prop('disabled', false);
                var errors = xhr.responseJSON && xhr.responseJSON.errors;
                $error.text(errors ? Object.values(errors)[0][0] : 'Could not save this trip.');
            }
        });
    });

    $('#confirmTripForm').on('submit', function (e) {
        e.preventDefault();
        var $form = $(this);
        $('#confirmTripError').text('');
        $('#confirmTripSubmit').prop('disabled', true);
        $.ajax({
            url: $form.attr('action'),
            method: 'POST',
            data: $form.serialize(),
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            success: function () {
                window.location.reload();
            },
            error: function (xhr) {
                $('#confirmTripSubmit').prop('disabled', false);
                var errors = xhr.responseJSON && xhr.responseJSON.errors;
                var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Could not confirm the trip.';
                if (errors) msg = Object.values(errors)[0][0];
                $('#confirmTripError').text(msg);
            }
        });
    });

    $('#confirmItemForm').on('submit', function (e) {
        e.preventDefault();
        var $form = $(this);
        $('#confirmFormError').text('');
        $('#confirmSubmitBtn').prop('disabled', true);
        $.ajax({
            url: $form.attr('action'),
            method: 'POST',
            data: $form.serialize(),
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            success: function () {
                window.location.reload();
            },
            error: function (xhr) {
                $('#confirmSubmitBtn').prop('disabled', false);
                var errors = xhr.responseJSON && xhr.responseJSON.errors;
                var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Confirm failed.';
                if (errors) msg = Object.values(errors)[0][0];
                $('#confirmFormError').text(msg);
            }
        });
    });
    @endif
})(jQuery);
</script>
