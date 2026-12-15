@can('edit-weekly-report')
<div class="modal fade" id="changeDispatchDateModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form id="changeDispatchDateForm" method="POST" action="">
                @csrf
                @method('PATCH')
                <div class="modal-header">
                    <h5 class="modal-title">Change date</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted small mb-2" id="changeDispatchDateLabel">Move this entry to another Daily Dispatch day. This stays available until it is confirmed.</p>
                    <label for="changeDispatchDateInput" class="form-label">Date <span class="text-danger">*</span></label>
                    <input type="text" name="report_date" id="changeDispatchDateInput" class="form-control" placeholder="DD-MM-YYYY" autocomplete="off" required>
                    <div class="text-danger small mt-1 d-none" id="changeDispatchDateError">Please select a date.</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Move</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endcan
