@php
    $excludeReceiveId = $excludeReceiveId ?? null;
    $initialOrderId = $initialOrderId ?? '';
    $initialItemId = $initialItemId ?? '';
@endphp
<script>
window.RECEIVE_FORM_ORDERS = @json($receivableOrders);
window.RECEIVE_FORM_SUPPLIERS = @json($allSuppliers);

function initReceiveCascadeForm(options) {
    options = options || {};
    var requireStatus = !!options.requireStatus;
    var pendingQty = 0;
    var orderedRemaining = 0;

    function formatRmQty(n) {
        var rounded = Math.round((parseFloat(n) || 0) * 1000) / 1000;
        return rounded.toLocaleString(undefined, { maximumFractionDigits: 3 });
    }

    $('#receive_supplier_broker_id, #receive_supplier_id, #receive_material_id, #receive_order_pick').select2({ width: '100%' });

    function clearChosenLine() {
        pendingQty = 0;
        orderedRemaining = 0;
        $('#pendingQtyVal').text('—');
        $('#extraQtyHint').addClass('d-none');
        $('#raw_material_order_id').val('');
        $('#raw_material_order_item_id').val('');
    }

    function resetOrderSelect() {
        clearChosenLine();
        var $orderSelect = $('#receive_order_pick');
        $orderSelect.empty().append('<option value="">-- Select Order Item First --</option>');
        $orderSelect.prop('disabled', true).trigger('change.select2');
    }

    function resetMaterialSelect() {
        var $materialSelect = $('#receive_material_id');
        $materialSelect.empty().append('<option value="">-- Select Supplier First --</option>');
        $materialSelect.prop('disabled', true).trigger('change.select2');
        resetOrderSelect();
    }

    function ordersForSelection(brokerId, supplierId) {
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

    function populateSuppliers(brokerId, selectedSupplierId, selectedMaterialId, selectedItemId) {
        var $supplierSelect = $('#receive_supplier_id');
        $supplierSelect.empty().append('<option value="">-- Select Supplier --</option>');

        if (!brokerId) {
            $supplierSelect.prop('disabled', true).trigger('change.select2');
            resetMaterialSelect();
            return;
        }

        $.each(window.RECEIVE_FORM_SUPPLIERS || [], function (i, supplier) {
            var brokerIds = (supplier.supplier_broker_ids || []).map(String);
            if (brokerIds.indexOf(String(brokerId)) === -1) {
                return;
            }
            var $opt = $('<option>', { value: supplier.id, text: supplier.name });
            if (selectedSupplierId && String(selectedSupplierId) === String(supplier.id)) {
                $opt.prop('selected', true);
            }
            $supplierSelect.append($opt);
        });

        $supplierSelect.prop('disabled', false).trigger('change.select2');
        populateMaterials(brokerId, $supplierSelect.val(), selectedMaterialId || null, selectedItemId || null);
    }

    function populateMaterials(brokerId, supplierId, selectedMaterialId, selectedItemId) {
        var $materialSelect = $('#receive_material_id');
        $materialSelect.empty().append('<option value="">-- Select Order Item --</option>');
        resetOrderSelect();

        if (!supplierId) {
            $materialSelect.prop('disabled', true).trigger('change.select2');
            return;
        }

        var materials = {};
        $.each(ordersForSelection(brokerId, supplierId), function (i, order) {
            $.each(order.items || [], function (j, line) {
                materials[String(line.raw_material_id)] = line.name;
            });
        });

        var ids = Object.keys(materials).sort(function (a, b) {
            return String(materials[a]).localeCompare(String(materials[b]));
        });

        if (!ids.length) {
            $materialSelect.append('<option value="">No open order items</option>');
            $materialSelect.prop('disabled', true).trigger('change.select2');
            return;
        }

        $.each(ids, function (i, materialId) {
            var $opt = $('<option>', { value: materialId, text: materials[materialId] });
            if (selectedMaterialId && String(selectedMaterialId) === String(materialId)) {
                $opt.prop('selected', true);
            }
            $materialSelect.append($opt);
        });

        $materialSelect.prop('disabled', false).trigger('change.select2');
        if ($materialSelect.val()) {
            populateOrders(brokerId, supplierId, $materialSelect.val(), selectedItemId || null);
        }
    }

    function populateOrders(brokerId, supplierId, materialId, selectedItemId) {
        var $orderSelect = $('#receive_order_pick');
        $orderSelect.empty().append('<option value="">-- Select Order --</option>');
        clearChosenLine();

        if (!materialId) {
            $orderSelect.prop('disabled', true).trigger('change.select2');
            return;
        }

        var matched = 0;
        $.each(ordersForSelection(brokerId, supplierId), function (i, order) {
            $.each(order.items || [], function (j, line) {
                if (String(line.raw_material_id) !== String(materialId)) {
                    return;
                }
                matched++;
                var remaining = parseFloat(line.pending) || 0;
                var $opt = $('<option>', {
                    value: line.id,
                    text: orderOptionLabel(order, line)
                }).attr('data-order-id', order.id).data('remaining', remaining);
                if (selectedItemId && String(selectedItemId) === String(line.id)) {
                    $opt.prop('selected', true);
                }
                $orderSelect.append($opt);
            });
        });

        if (!matched) {
            $orderSelect.append('<option value="">No open orders for this item</option>');
            $orderSelect.prop('disabled', true).trigger('change.select2');
            return;
        }

        $orderSelect.prop('disabled', false).trigger('change.select2');
        applyChosenLine();
    }

    function applyChosenLine() {
        var $opt = $('#receive_order_pick option:selected');
        var lineId = $opt.val();
        var orderId = $opt.attr('data-order-id') || '';
        if (!lineId || !orderId) {
            clearChosenLine();
            return;
        }
        $('#raw_material_order_id').val(orderId);
        $('#raw_material_order_item_id').val(lineId);
        var remaining = parseFloat($opt.data('remaining')) || 0;
        pendingQty = remaining;
        orderedRemaining = remaining;
        $('#pendingQtyVal').text(formatRmQty(remaining));
        $('#qty').removeAttr('max');
        updateExtraHint();
    }

    function updatePendingQty() {
        applyChosenLine();
    }

    function updateExtraHint() {
        var qty = parseFloat($.trim($('#qty').val())) || 0;
        var extra = Math.max(0, Math.round((qty - orderedRemaining) * 1000) / 1000);
        if ($('#raw_material_order_item_id').val() && qty > 0 && extra > 0) {
            $('#extraQtyVal').text(formatRmQty(extra));
            $('#extraQtyHint').removeClass('d-none');
        } else {
            $('#extraQtyHint').addClass('d-none');
        }
    }

    function clearFieldErrors() {
        $('.receive_supplier_broker_id_error, .receive_supplier_id_error, .raw_material_order_id_error, .raw_material_order_item_id_error, .qty_error, .freight_error, .transport_error, .bill_no_error, .on_road_date_error, .received_date_error, .status_error').text('');
        rmSetInvalid($('#receive_supplier_broker_id'), false);
        rmSetInvalid($('#receive_supplier_id'), false);
        rmSetInvalid($('#receive_material_id'), false);
        rmSetInvalid($('#receive_order_pick'), false);
        rmSetInvalid($('#qty'), false);
        rmSetInvalid($('#freight'), false);
        rmSetInvalid($('#on_road_date'), false);
        rmSetInvalid($('#received_date'), false);
    }

    $('#receive_supplier_broker_id').on('change', function () {
        $(this).removeClass('is-invalid');
        $('.receive_supplier_broker_id_error').text('');
        populateSuppliers($(this).val(), null, null, null);
    });

    $('#receive_supplier_id').on('change', function () {
        $(this).removeClass('is-invalid');
        $('.receive_supplier_id_error').text('');
        populateMaterials($('#receive_supplier_broker_id').val(), $(this).val(), null, null);
    });

    $('#receive_material_id').on('change', function () {
        $(this).removeClass('is-invalid');
        $('.receive_material_id_error, .raw_material_order_item_id_error').text('');
        populateOrders(
            $('#receive_supplier_broker_id').val(),
            $('#receive_supplier_id').val(),
            $(this).val(),
            null
        );
    });

    $('#receive_order_pick').on('change', function () {
        $(this).removeClass('is-invalid');
        $('.raw_material_order_id_error').text('');
        applyChosenLine();
    });

    $('#qty').on('input', function () {
        $(this).removeClass('is-invalid');
        $('.qty_error').text('');
        updateExtraHint();
    });

    $('#freight').on('input', function () {
        $(this).removeClass('is-invalid');
        $('.freight_error').text('');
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

        if ($('#receive_material_id').prop('disabled') || !$('#receive_material_id').val()) {
            $('.receive_material_id_error').text('Please select an order item.');
            rmSetInvalid($('#receive_material_id'), true);
            isValid = false;
        }

        if ($('#receive_order_pick').prop('disabled') || !$('#receive_order_pick').val()) {
            $('.raw_material_order_id_error').text('Please select a purchase order.');
            rmSetInvalid($('#receive_order_pick'), true);
            isValid = false;
        }

        var qtyVal = $.trim($('#qty').val());
        if (!qtyVal) {
            $('.qty_error').text('Please enter quantity.');
            rmSetInvalid($('#qty'), true);
            isValid = false;
        } else if (!(parseFloat(qtyVal) > 0)) {
            $('.qty_error').text('Quantity must be greater than 0.');
            rmSetInvalid($('#qty'), true);
            isValid = false;
        }

        var freightVal = $.trim($('#freight').val());
        if (freightVal !== '' && parseFloat(freightVal) < 0) {
            $('.freight_error').text('Freight cannot be negative.');
            rmSetInvalid($('#freight'), true);
            isValid = false;
        }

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

    // Initial cascade from current selections (edit / old input).
    var initialBroker = $('#receive_supplier_broker_id').val();
    var initialSupplier = $('#receive_supplier_id').val();
    var initialOrder = @json($initialOrderId);
    var initialItem = @json($initialItemId);

    var initialMaterial = null;
    if (initialItem) {
        $.each(window.RECEIVE_FORM_ORDERS || [], function (i, order) {
            $.each(order.items || [], function (j, line) {
                if (String(line.id) === String(initialItem)) {
                    initialMaterial = line.raw_material_id;
                }
            });
        });
    }

    if (initialBroker) {
        populateSuppliers(initialBroker, initialSupplier || null, initialMaterial, initialItem || null);
    } else {
        resetMaterialSelect();
    }
}
</script>
