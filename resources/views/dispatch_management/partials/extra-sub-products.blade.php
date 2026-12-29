{{-- Add Dispatch: extra sub products for a Contract KG order. The first sub product uses the main form fields. --}}
<div class="col-12 mb-3 extra-sub-products" id="{{ $boxId }}" hidden>
    <div class="extra-sub-rows"></div>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <button type="button" class="btn btn-sm btn-outline-primary extra-sub-add">
            <i class="ti ti-plus me-1"></i>Add more
        </button>
        <div class="small extra-sub-total"></div>
    </div>
    <span class="field-error text-danger small d-block mt-1" id="extra_lines-error"></span>
</div>

<script>
    /**
     * options.products()  sub products to offer, without the main product: [{id, name, unit, price}]
     * options.first()     the sub product in the main form fields: {productId, kg}
     * options.remaining() contract KG still open
     * options.onChange()  called after any change
     */
    window.extraSubProducts = window.extraSubProducts || function (boxSelector, options) {
        var $box = $(boxSelector);
        var nextIndex = 0;
        var text = function (value) { return $('<div>').text(value == null ? '' : String(value)).html(); };
        var kgText = function (value) { return String(Math.round(value * 100) / 100); };

        function rowHtml(index) {
            var name = 'extra_lines[' + index + ']';
            var html = '<option value="">— Select sub product —</option>';
            (options.products() || []).forEach(function (product) {
                html += '<option value="' + product.id + '" data-price="' + (product.price || 0) + '">'
                    + text(product.name) + (product.unit ? ' (' + text(product.unit) + ')' : '') + '</option>';
            });
            return '<div class="extra-sub-row border rounded p-2 mb-2"><div class="row g-2 align-items-end">'
                + '<div class="col-md-8"><label class="small text-muted d-block mb-1">Sub product</label>'
                + '<select class="form-select extra-sub-product" name="' + name + '[product_id]">' + html + '</select></div>'
                + '<div class="col-md-4"><label class="small text-muted d-block mb-1">Price</label>'
                + '<input type="number" class="form-control extra-sub-price" name="' + name + '[unit_price]" min="0.01" step="0.01" placeholder="0"></div>'
                + '<div class="col-md-4"><label class="small text-muted d-block mb-1">Per bag KG</label>'
                + '<input type="number" class="form-control extra-sub-bag-kg" name="' + name + '[bag_kg]" min="0.01" step="0.01" placeholder="Any number"></div>'
                + '<div class="col-md-4"><label class="small text-muted d-block mb-1">Qty in KG</label>'
                + '<input type="number" class="form-control extra-sub-kg" name="' + name + '[dispatch_kg]" min="0.01" step="0.01" placeholder="0"></div>'
                + '<div class="col-md-4"><label class="small text-muted d-block mb-1">Calculated bags</label>'
                + '<input type="text" class="form-control extra-sub-bags" readonly></div>'
                + '<div class="col-12 text-end"><button type="button" class="btn btn-sm btn-link text-danger p-0 extra-sub-remove"><i class="ti ti-trash me-1"></i>Remove</button></div>'
                + '</div></div>';
        }

        function totals() {
            var sum = { kg: 0, bags: 0, gross: 0, count: 0 };
            $box.find('.extra-sub-row').each(function () {
                var kg = parseFloat($(this).find('.extra-sub-kg').val()) || 0;
                sum.kg += kg;
                sum.bags += parseInt($(this).find('.extra-sub-bags').val(), 10) || 0;
                sum.gross += kg * (parseFloat($(this).find('.extra-sub-price').val()) || 0);
                sum.count += 1;
            });
            return sum;
        }

        function refresh() {
            $box.find('.extra-sub-row').each(function () {
                var bagKg = parseFloat($(this).find('.extra-sub-bag-kg').val()) || 0;
                var kg = parseFloat($(this).find('.extra-sub-kg').val()) || 0;
                var bags = bagKg > 0 && kg > 0 ? kg / bagKg : 0;
                $(this).find('.extra-sub-bags').val(bags > 0 && Math.abs(bags - Math.round(bags)) < 0.001 ? Math.round(bags) : '');
            });
            var used = (parseFloat(options.first().kg) || 0) + totals().kg;
            var remaining = parseFloat(options.remaining()) || 0;
            var over = used - remaining > 0.009;
            $box.find('.extra-sub-total')
                .toggleClass('text-danger', over)
                .toggleClass('text-muted', !over)
                .text('Using ' + kgText(used) + ' of ' + kgText(remaining) + ' KG · '
                    + (over ? kgText(used - remaining) + ' KG too much' : kgText(remaining - used) + ' KG left'));
        }

        $box.on('click', '.extra-sub-add', function () {
            $box.find('.extra-sub-rows').append(rowHtml(nextIndex++));
            refresh();
            options.onChange();
        });
        $box.on('click', '.extra-sub-remove', function () {
            $(this).closest('.extra-sub-row').remove();
            $box.find('.field-error').text('');
            refresh();
            options.onChange();
        });
        $box.on('change', '.extra-sub-product', function () {
            var price = parseFloat($(this).find('option:selected').data('price')) || 0;
            $(this).closest('.extra-sub-row').find('.extra-sub-price').val(price > 0 ? price : '');
        });
        $box.on('input change', 'input, select', function () {
            $box.find('.field-error').text('');
            refresh();
            options.onChange();
        });

        return {
            totals: totals,
            /* Rows are removed when the form is not on a sub product, so they are never submitted. */
            toggle: function (active) {
                $box.prop('hidden', !active);
                if (!active) {
                    $box.find('.extra-sub-rows').empty();
                }
                refresh();
            },
            reset: function () {
                $box.find('.extra-sub-rows').empty();
                refresh();
            },
            /* Message for the first problem, or an empty string. */
            error: function () {
                var used = {};
                var message = '';
                used[String(options.first().productId || '')] = true;
                $box.find('.extra-sub-row').each(function () {
                    var productId = $(this).find('.extra-sub-product').val();
                    if (!productId) {
                        message = 'Select a product for every added sub product.';
                    } else if (used[productId]) {
                        message = 'Each sub product can be added only once.';
                    } else if (!(parseFloat($(this).find('.extra-sub-price').val()) > 0)) {
                        message = 'Enter a price for every added sub product.';
                    } else if (!(parseFloat($(this).find('.extra-sub-bag-kg').val()) > 0)) {
                        message = 'Enter kg per bag for every added sub product.';
                    } else if (!(parseFloat($(this).find('.extra-sub-kg').val()) > 0)) {
                        message = 'Enter qty in KG for every added sub product.';
                    } else if (!$(this).find('.extra-sub-bags').val()) {
                        message = 'Qty KG must divide evenly by kg per bag.';
                    }
                    used[productId] = true;
                    return message === '';
                });
                var total = (parseFloat(options.first().kg) || 0) + totals().kg;
                var remaining = parseFloat(options.remaining()) || 0;
                if (!message && totals().count && total - remaining > 0.009) {
                    message = 'Dispatch KG cannot exceed the remaining contract KG (' + kgText(remaining) + ' KG).';
                }
                $box.find('.field-error').text(message);
                return message;
            }
        };
    };
</script>
