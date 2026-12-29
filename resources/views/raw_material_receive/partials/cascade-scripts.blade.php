@php
    $lineErrors = (object) collect($errors->getMessages())
        ->filter(fn ($messages, $key) => str_starts_with($key, 'lines.'))
        ->map(fn ($messages) => $messages[0])->all();
@endphp
<script>
window.RECEIVE_FORM_ORDERS = @json($receivableOrders);
window.RECEIVE_FORM_SUPPLIERS = @json($allSuppliers);

function initReceiveCascadeForm(options) {
    options = options || {};
    var requireStatus = !!options.requireStatus;
    var nextIndex = 0;
    var $lines = $('#receiveLines');

    function formatRmQty(n) {
        var rounded = Math.round((parseFloat(n) || 0) * 1000) / 1000;
        return rounded.toLocaleString(undefined, { maximumFractionDigits: 3 });
    }

    $('#receive_supplier_broker_id, #receive_supplier_id').select2({ width: '100%' });

    function ordersForSelection() {
        var brokerId = $('#receive_supplier_broker_id').val();
        var supplierId = $('#receive_supplier_id').val();
        if (!brokerId || !supplierId) {
            return [];
        }
        return (window.RECEIVE_FORM_ORDERS || []).filter(function (order) {
            return String(order.supplier_broker_id) === String(brokerId)
                && String(order.supplier_id) === String(supplierId);
        });
    }

    function orderOptionLabel(order, line) {
        return order.order_unique_id
            + ' · Pending ' + formatRmQty(line.pending) + ' tons'
            + ' · ₹ ' + line.price + '/kg'
            + ' · ' + (order.order_date || '—');
    }

    function materialOfItem(itemId) {
        var materialId = null;
        $.each(window.RECEIVE_FORM_ORDERS || [], function (i, order) {
            $.each(order.items || [], function (j, line) {
                if (String(line.id) === String(itemId || '')) {
                    materialId = line.raw_material_id;
                }
            });
        });
        return materialId;
    }

    /* ── Product rows ─────────────────────────────────────────────── */
    function setLineError($line, field, message) {
        $line.find('.' + field + '_error').text(message || '');
        var $field = {
            raw_material_order_item_id: $line.find('.receive-material'),
            raw_material_order_id: $line.find('.receive-order'),
            qty: $line.find('.receive-qty'),
            freight: $line.find('.receive-freight')
        }[field];
        rmSetInvalid($field, !!message);
    }

    function addLine(values) {
        values = values || {};
        var index = values.index !== undefined && values.index !== null ? values.index : nextIndex;
        nextIndex = Math.max(nextIndex, (parseInt(index, 10) || 0) + 1);

        var $line = $($.trim($('#receiveLineTemplate').html().replace(/__INDEX__/g, index)));
        $lines.append($line);
        $line.attr('data-index', index);
        $line.find('.receive-line-id').val(values.id || '');
        $line.find('.receive-qty').val(values.qty === undefined || values.qty === null ? '' : values.qty);
        $line.find('.receive-freight').val(values.freight === undefined || values.freight === null ? 0 : values.freight);
        $line.find('.receive-material, .receive-order').select2({ width: '100%' });
        populateMaterials($line, materialOfItem(values.raw_material_order_item_id), values.raw_material_order_item_id);
        refreshLines();
        return $line;
    }

    function resetLines() {
        // A saved product that is dropped here must also be removed from the entry.
        $lines.children('.receive-line').each(function () { removeLine($(this)); });
        addLine();
    }

    function removeLine($line) {
        var id = $line.find('.receive-line-id').val();
        if (id) {
            $('#receiveForm').append($('<input>', { type: 'hidden', name: 'removed_lines[]', value: id }));
        }
        $line.find('.receive-material, .receive-order').select2('destroy');
        $line.remove();
    }

    function refreshLines() {
        var $all = $lines.children('.receive-line');
        $all.each(function (i) {
            $(this).find('.receive-line-title').text('Product ' + (i + 1)).toggle($all.length > 1);
            $(this).find('.receive-line-remove').toggle($all.length > 1);
        });
        $('#addReceiveLine').prop('disabled', !ordersForSelection().length);
    }

    function populateMaterials($line, selectedMaterialId, selectedItemId) {
        var $select = $line.find('.receive-material').empty();
        var hasSupplier = !!$('#receive_supplier_id').val();
        var materials = {};
        $.each(ordersForSelection(), function (i, order) {
            $.each(order.items || [], function (j, item) {
                materials[String(item.raw_material_id)] = item.name;
            });
        });
        var ids = Object.keys(materials).sort(function (a, b) {
            return String(materials[a]).localeCompare(String(materials[b]));
        });

        $select.append($('<option>', {
            value: '',
            text: !hasSupplier ? '-- Select Supplier First --' : (ids.length ? '-- Select Order Item --' : 'No open order items')
        }));
        $.each(ids, function (i, materialId) {
            $select.append($('<option>', {
                value: materialId,
                text: materials[materialId],
                selected: String(selectedMaterialId || '') === String(materialId)
            }));
        });
        $select.prop('disabled', !ids.length).trigger('change.select2');
        populateOrders($line, selectedItemId);
    }

    function populateOrders($line, selectedItemId) {
        var materialId = $line.find('.receive-material').val();
        var $select = $line.find('.receive-order').empty()
            .append($('<option>', { value: '', text: materialId ? '-- Select Order --' : '-- Select Order Item First --' }));

        if (materialId) {
            $.each(ordersForSelection(), function (i, order) {
                $.each(order.items || [], function (j, item) {
                    if (String(item.raw_material_id) !== String(materialId)) {
                        return;
                    }
                    $select.append($('<option>', {
                        value: item.id,
                        text: orderOptionLabel(order, item),
                        selected: String(selectedItemId || '') === String(item.id)
                    }).attr('data-order-id', order.id).data('remaining', parseFloat(item.pending) || 0));
                });
            });
        }
        $select.prop('disabled', !materialId).trigger('change.select2');
        applyChosenLine($line);
    }

    function applyChosenLine($line) {
        var $opt = $line.find('.receive-order option:selected');
        $line.find('.receive-order-id').val($opt.val() ? $opt.attr('data-order-id') : '');
        $line.find('.receive-item-id').val($opt.val() || '');
        $line.find('.pending-qty-val').text($opt.val() ? formatRmQty($opt.data('remaining')) : '—');
        updateExtraHint($line);
    }

    function updateExtraHint($line) {
        var $opt = $line.find('.receive-order option:selected');
        var qty = parseFloat($.trim($line.find('.receive-qty').val())) || 0;
        var extra = Math.max(0, Math.round((qty - (parseFloat($opt.data('remaining')) || 0)) * 1000) / 1000);
        var show = !!$opt.val() && qty > 0 && extra > 0;
        $line.find('.extra-qty-val').text(formatRmQty(extra));
        $line.find('.extra-qty-hint').toggleClass('d-none', !show);
    }

    $('#addReceiveLine').on('click', function () {
        addLine({ freight: $lines.find('.receive-freight').first().val() });
    });
    $lines.on('click', '.receive-line-remove', function () {
        removeLine($(this).closest('.receive-line'));
        refreshLines();
    });
    $lines.on('change', '.receive-material', function () {
        var $line = $(this).closest('.receive-line');
        setLineError($line, 'raw_material_order_item_id', '');
        populateOrders($line, null);
    });
    $lines.on('change', '.receive-order', function () {
        var $line = $(this).closest('.receive-line');
        setLineError($line, 'raw_material_order_id', '');
        applyChosenLine($line);
    });
    $lines.on('input', '.receive-qty', function () {
        var $line = $(this).closest('.receive-line');
        setLineError($line, 'qty', '');
        updateExtraHint($line);
    });
    $lines.on('input', '.receive-freight', function () {
        setLineError($(this).closest('.receive-line'), 'freight', '');
    });

    /* ── Supplier list of the chosen broker ───────────────────────── */
    function populateSuppliers(selectedSupplierId) {
        var brokerId = $('#receive_supplier_broker_id').val();
        var $supplierSelect = $('#receive_supplier_id');
        $supplierSelect.empty().append('<option value="">-- Select Supplier --</option>');

        $.each(brokerId ? (window.RECEIVE_FORM_SUPPLIERS || []) : [], function (i, supplier) {
            if ((supplier.supplier_broker_ids || []).map(String).indexOf(String(brokerId)) === -1) {
                return;
            }
            $supplierSelect.append($('<option>', {
                value: supplier.id,
                text: supplier.name,
                selected: String(selectedSupplierId || '') === String(supplier.id)
            }));
        });
        $supplierSelect.prop('disabled', !brokerId).trigger('change.select2');
    }

    function clearFieldErrors() {
        $('.receive_supplier_broker_id_error, .receive_supplier_id_error, .transport_error, .bill_no_error, .vehicle_number_error, .on_road_date_error, .received_date_error, .status_error, .payment_status_error').text('');
        rmSetInvalid($('#receive_supplier_broker_id'), false);
        rmSetInvalid($('#receive_supplier_id'), false);
        rmSetInvalid($('#on_road_date'), false);
        rmSetInvalid($('#received_date'), false);
        $lines.children('.receive-line').each(function () {
            var $line = $(this);
            ['raw_material_order_item_id', 'raw_material_order_id', 'qty', 'freight'].forEach(function (field) {
                setLineError($line, field, '');
            });
        });
    }

    $('#receive_supplier_broker_id').on('change', function () {
        $(this).removeClass('is-invalid');
        $('.receive_supplier_broker_id_error').text('');
        populateSuppliers(null);
        resetLines();
    });

    $('#receive_supplier_id').on('change', function () {
        $(this).removeClass('is-invalid');
        $('.receive_supplier_id_error').text('');
        resetLines();
    });

    $('#on_road_date, #received_date').on('change input', function () {
        $(this).removeClass('is-invalid');
        $('.' + this.id + '_error').text('');
    });

    function syncDateFields(revealOnRoad) {
        var received = $('input[name="status"]:checked').val() === '1';
        $('.received-date-required').toggleClass('d-none', !received);
        $('.receive-received-date-wrap').toggleClass('d-none', !received);
        $('.receive-on-road-date-wrap').toggleClass('d-none', received && !revealOnRoad);
        if (!received) {
            $('.received_date_error').text('');
            rmSetInvalid($('#received_date'), false);
        }
    }

    $('input[name="status"]').on('change', function () {
        $('.status_error').text('');
        syncDateFields(false);
    });
    syncDateFields($('#receiveForm').attr('data-reveal-on-road') === '1');

    function validateForm() {
        clearFieldErrors();
        var isValid = true;

        if (!$('#receive_supplier_broker_id').val()) {
            $('.receive_supplier_broker_id_error').text('Please select a supplier broker.');
            rmSetInvalid($('#receive_supplier_broker_id'), true);
            isValid = false;
        }

        if ($('#receive_supplier_id').prop('disabled') || !$('#receive_supplier_id').val()) {
            $('.receive_supplier_id_error').text('Please select a supplier.');
            rmSetInvalid($('#receive_supplier_id'), true);
            isValid = false;
        }

        var usedItems = {};
        $lines.children('.receive-line').each(function () {
            var $line = $(this);
            var itemId = $line.find('.receive-order').val();
            var qtyVal = $.trim($line.find('.receive-qty').val());
            var fail = function (field, message) {
                setLineError($line, field, message);
                isValid = false;
            };

            if (!$line.find('.receive-material').val()) {
                fail('raw_material_order_item_id', 'Please select an order item.');
            }
            if (!itemId) {
                fail('raw_material_order_id', 'Please select a purchase order.');
            } else if (usedItems[itemId]) {
                fail('raw_material_order_id', 'This purchase order item is already added. Change its quantity instead.');
            }
            usedItems[itemId] = true;

            if (!qtyVal) {
                fail('qty', 'Please enter quantity.');
            } else if (!(parseFloat(qtyVal) > 0)) {
                fail('qty', 'Quantity must be greater than 0.');
            }
            if (parseFloat($line.find('.receive-freight').val()) < 0) {
                fail('freight', 'Freight cannot be negative.');
            }
        });

        if (!$.trim($('#on_road_date').val())) {
            syncDateFields(true);
            $('.on_road_date_error').text('Please select on road date.');
            rmSetInvalid($('#on_road_date'), true);
            isValid = false;
        }

        if ($('input[name="status"]:checked').val() === '1' && !$.trim($('#received_date').val())) {
            $('.received_date_error').text('Please select received date.');
            rmSetInvalid($('#received_date'), true);
            isValid = false;
        }

        if (requireStatus && !$('input[name="status"]:checked').length) {
            $('.status_error').text('Please select status.');
            isValid = false;
        }

        return isValid;
    }

    $(options.submitBtn || '#submitReceiveBtn').on('click', function () {
        if (validateForm()) {
            $('#receiveForm').submit();
        } else {
            rmScrollToFirstInvalid('#receiveForm');
        }
    });

    // First load: saved products, the last submitted ones after an error, or one empty row.
    populateSuppliers($('#receive_supplier_id').val());
    $.each(@json($formLines), function (i, line) { addLine(line); });
    $.each(@json($lineErrors), function (key, message) {
        var parts = key.split('.');
        setLineError($lines.children('.receive-line[data-index="' + parts[1] + '"]'), parts[2], message);
    });
}
</script>
