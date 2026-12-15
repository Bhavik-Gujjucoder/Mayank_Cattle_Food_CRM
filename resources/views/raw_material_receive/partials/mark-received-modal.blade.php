<div class="modal fade" id="markReceivedModal" tabindex="-1" aria-labelledby="markReceivedTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered mark-received-dialog">
        <div class="modal-content">
            <form id="markReceivedForm" method="POST" action="">
                @csrf
                @method('PATCH')
                <div class="modal-header">
                    <h5 class="modal-title" id="markReceivedTitle">Mark as Received</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="mark-received-note mb-0" id="markReceivedNote">This adds the quantity to stock.</p>
                    <div id="markOnRoadDateWrap" class="mt-3">
                        <label for="markOnRoadDate" class="form-label">On Road Date <span class="text-danger">*</span></label>
                        <input type="text" name="on_road_date" id="markOnRoadDate" class="form-control" placeholder="DD-MM-YYYY" autocomplete="off">
                        <div class="text-danger small mt-1 d-none" id="markOnRoadDateError">On Road date is required.</div>
                    </div>
                    <div id="markReceivedDateWrap" class="mt-3">
                        <label for="markReceivedDate" class="form-label">Received Date <span class="text-danger">*</span></label>
                        <input type="text" name="received_date" id="markReceivedDate" class="form-control" placeholder="DD-MM-YYYY" autocomplete="off">
                        <div class="text-danger small mt-1 d-none" id="markReceivedDateError">Received date is required.</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success">Mark Received</button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
    #markReceivedModal .mark-received-dialog { max-width: 440px; }
    #markReceivedModal .mark-received-note {
        background: #f4f6f8;
        border-radius: 8px;
        padding: 0.75rem 0.9rem;
        color: #4b5563;
        font-size: 0.925rem;
        line-height: 1.45;
    }
    #markReceivedModal .modal-footer { gap: 0.5rem; }
    #markReceivedModal .flatpickr-calendar.static { margin-top: 0.35rem; }
</style>

@push('datatable-scripts')
<script>
$(function () {
    var modalEl = document.getElementById('markReceivedModal');
    if (!modalEl || modalEl.dataset.bound === '1') {
        return;
    }
    modalEl.dataset.bound = '1';

    var modal = bootstrap.Modal.getOrCreateInstance(modalEl);
    var pickers = [];
    var $date = $('#markReceivedDate');
    var $wrap = $('#markReceivedDateWrap');
    var $error = $('#markReceivedDateError');
    var $onRoad = $('#markOnRoadDate');
    var $onRoadWrap = $('#markOnRoadDateWrap');
    var $onRoadError = $('#markOnRoadDateError');

    function clearDateError() {
        $date.add($onRoad).removeClass('is-invalid');
        $date.next('input').add($onRoad.next('input')).removeClass('is-invalid');
        $error.add($onRoadError).addClass('d-none');
    }

    function destroyPickers() {
        pickers.forEach(function (picker) { picker.destroy(); });
        pickers = [];
    }

    $(document).on('click', '.mark-received-btn', function (e) {
        e.preventDefault();
        var $btn = $(this);
        var existing = $btn.attr('data-received-date') || '';
        var onRoadDate = $btn.attr('data-on-road-date') || '';
        var material = $btn.attr('data-material') || '';
        var note = material
            ? 'This adds ' + material + ' to stock.'
            : 'This adds the quantity to stock.';

        $('#markReceivedForm').attr('action', $btn.attr('data-url') || '');
        clearDateError();
        destroyPickers();
        $date.val('');
        $onRoad.val('');

        if (existing) {
            $wrap.addClass('d-none');
            $date.prop('disabled', true);
        } else {
            $wrap.removeClass('d-none');
            $date.prop('disabled', false);
        }

        if (onRoadDate) {
            $onRoadWrap.addClass('d-none');
            $onRoad.prop('disabled', true);
        } else {
            $onRoadWrap.removeClass('d-none');
            $onRoad.prop('disabled', false);
        }

        if (existing && onRoadDate) {
            $('#markReceivedNote').text(note + ' The dates are already saved.');
        } else if (!existing && !onRoadDate) {
            $('#markReceivedNote').text(note + ' Choose the on road date and the date it was received.');
        } else if (!onRoadDate) {
            $('#markReceivedNote').text(note + ' Choose the on road date. The received date is already saved.');
        } else {
            $('#markReceivedNote').text(note + ' Choose the date it was received.');
        }

        modal.show();
    });

    modalEl.addEventListener('shown.bs.modal', function () {
        [['#markOnRoadDate', $onRoadWrap], ['#markReceivedDate', $wrap]].forEach(function (pair) {
            if (pair[1].hasClass('d-none')) {
                return;
            }
            var picker = flatpickr(pair[0], {
                dateFormat: 'Y-m-d',
                altInput: true,
                altFormat: 'd-m-Y',
                allowInput: true,
                static: true
            });
            pickers.push(picker);
        });
        var first = pickers[0];
        if (first && first.altInput) {
            first.altInput.focus();
        }
    });

    modalEl.addEventListener('hidden.bs.modal', function () {
        destroyPickers();
        clearDateError();
    });

    $('#markReceivedForm').on('submit', function (e) {
        var valid = true;
        if (!$wrap.hasClass('d-none') && !$.trim($date.val())) {
            $date.addClass('is-invalid').next('input').addClass('is-invalid');
            $error.removeClass('d-none');
            valid = false;
        }
        if (!$onRoadWrap.hasClass('d-none') && !$.trim($onRoad.val())) {
            $onRoad.addClass('is-invalid').next('input').addClass('is-invalid');
            $onRoadError.removeClass('d-none');
            valid = false;
        }
        if (!valid) {
            e.preventDefault();
        }
    });
});
</script>
@endpush
