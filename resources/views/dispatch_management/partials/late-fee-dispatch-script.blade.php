<script>
    window.enableLateFeeSearch = function ($select) {
        if (!$select || !$select.length || typeof $.fn.select2 !== 'function') {
            return;
        }
        $select.each(function () {
            var $el = $(this);
            if ($el.hasClass('select2-hidden-accessible')) {
                try { $el.select2('destroy'); } catch (err) {}
            }
            $el.siblings('.select2-container').remove();
            $el.select2({
                width: '100%',
                dropdownParent: $(document.body),
                minimumResultsForSearch: 0
            });
            var $box = $el.next('.select2-container');
            $box.removeClass('select2').addClass('wr-search-dropdown late-fee-search');
            $el.off('select2:open.latefee').on('select2:open.latefee', function () {
                window.setTimeout(function () {
                    var fieldWidth = $box.outerWidth() || 220;
                    var width = Math.max(fieldWidth, 280);
                    var $open = $('body > .select2-container.select2-container--open');
                    $open.addClass('wr-search-dropdown late-fee-search').css({ width: width, minWidth: 0, zIndex: 20050 });
                    $open.find('.select2-dropdown').css({ width: width, minWidth: 0 });
                    $open.find('.select2-search__field').trigger('focus');
                }, 0);
            });
        });
    };

    window.loadLateFeeDispatches = function ($select, orderId, selectedId, excludeId, includeSelf, currentId) {
        if (!$select || !$select.length) {
            return;
        }

        selectedId = selectedId || $select.attr('data-selected') || '';
        excludeId = excludeId || '';
        includeSelf = includeSelf || $select.attr('data-include-self') === '1';
        currentId = currentId || $select.attr('data-current-id') || '';

        if ($select.hasClass('select2-hidden-accessible')) {
            try { $select.select2('destroy'); } catch (err) {}
        }

        if (!orderId) {
            $select.prop('disabled', true).html('<option value="">— Select an order first —</option>');
            return;
        }

        $select.prop('disabled', true).html('<option value="">Loading…</option>');
        $.get(@json(route('dispatch.lateFeeDispatches')), {
            order_id: orderId,
            exclude_id: excludeId,
            selected_id: selectedId,
            include_self: includeSelf ? 1 : 0,
            current_id: currentId
        }, function (res) {
            var html = '<option value="">' + (res.placeholder || '— Select a dispatch —') + '</option>';
            (res.results || []).forEach(function (row) {
                var selected = String(row.id) === String(selectedId) ? ' selected' : '';
                html += '<option value="' + row.id + '"' + selected + '>'
                    + $('<div>').text(row.label).html() + '</option>';
            });
            $select.html(html).prop('disabled', false);
            if (selectedId) {
                $select.val(String(selectedId));
            }
            window.enableLateFeeSearch($select);
            $select.trigger('change');
        }).fail(function () {
            $select.html('<option value="">Failed to load dispatches</option>').prop('disabled', false);
        });
    };

    $(function () {
        function wrMoney(n) {
            return '₹ ' + (Number(n) || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        function refreshDailyRowFinal($row) {
            var $cell = $row.find('.wr-final-amount');
            if (!$cell.length) {
                return;
            }
            var usesKg = String($row.data('uses-kg')) === '1';
            var bagKg = parseFloat($row.data('bag-kg')) || 0;
            var listQty = parseFloat($row.find('.item-qty').val());
            if (isNaN(listQty)) listQty = usesKg ? (parseFloat($row.data('dispatch-kg')) || 0) : (parseFloat($row.data('qty')) || 0);
            var qty = usesKg && bagKg > 0 ? (listQty / bagKg) : listQty;
            var rate = parseFloat($row.find('.item-less-freight').val()) || 0;
            var price = parseFloat($row.data('unit-price')) || 0;
            var calcPrice = price;
            var gross = usesKg ? (listQty * price) : (qty * price);
            var less = qty * rate;
            var finalAmt = Math.max(0, gross - less);
            var $lateInput = $row.find('.item-late-fee');
            var late = $lateInput.length ? (parseFloat($lateInput.val()) || 0) : (parseFloat($row.data('late-fee')) || 0);
            var behalf = '';
            var $dispatch = $row.find('.item-late-fee-dispatch');
            if ($dispatch.val()) {
                behalf = $.trim($dispatch.find('option:selected').text());
            }
            var html = '<div>' + (usesKg ? (listQty + ' KG') : qty) + ' × ' + wrMoney(calcPrice) + '</div>'
                + '<div>= ' + wrMoney(gross) + '</div>';
            if (rate > 0) html += '<div>− ' + wrMoney(less) + '</div>';
            if (late > 0) {
                html += '<div>+ ' + wrMoney(late) + ' late' + (behalf ? ' for ' + $('<div>').text(behalf).html() : '') + '</div>';
            }
            html += '<div class="wr-final-figure">' + wrMoney(finalAmt + late) + '</div>';
            $cell.html(html);
        }

        $('.item-late-fee-dispatch').each(function () {
            var $select = $(this);
            window.loadLateFeeDispatches(
                $select,
                $select.closest('tr').data('order-id'),
                $select.attr('data-selected'),
                '',
                true,
                $select.attr('data-current-id')
            );
        });

        $('.trip-late-fee-dispatch').each(function () {
            var $select = $(this);
            window.loadLateFeeDispatches(
                $select,
                $select.data('order-id'),
                $select.attr('data-selected'),
                '',
                true,
                $select.attr('data-current-id')
            );
        });

        $(document).on('input change', '.item-qty, .item-less-freight, .item-late-fee, .item-late-fee-dispatch', function () {
            refreshDailyRowFinal($(this).closest('tr'));
        });
    });
</script>
