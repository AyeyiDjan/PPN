<!-- START: Check-In / Snooze Modal -->
<div class="modal fade ppn-modal" id="checkinModal" tabindex="-1" aria-labelledby="checkinModalTitle"
  aria-hidden="true" data-default-title="Keep-in-Touch Check-In" data-edit-title="Snooze Check-In"
  data-default-submit="Confirm Action" data-edit-submit="Confirm Action">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content" id="checkinModalForm" action="/api/v1/reconnect/checkins" method="POST" novalidate>
      <input type="hidden" name="checkin_id" value="">

      <div class="modal-header">
        <div class="d-flex align-items-center gap-2">
          <span class="ppn-modal-icon bg-forest-light text-lime">
            <i class="bi bi-arrow-repeat"></i>
          </span>
          <div>
            <h5 class="modal-title mb-0" id="checkinModalTitle">Keep-in-Touch Check-In</h5>
            <span class="text-muted-green small">Log a check-in to reset cadence or snooze the reminder.</span>
          </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="px-4">
        <div id="checkin-api-error" class="alert alert-danger d-none mt-3 mb-0" role="alert"></div>
      </div>

      <div class="modal-body">
        <div class="mb-3">
          <label for="checkin-contact" class="form-label-custom">Contact <span class="text-danger">*</span></label>
          <select id="checkin-contact" name="contact_id" class="form-select-custom" data-searchable-select data-search-placeholder="Search contacts..." required>
            <option value="" disabled selected>Loading contacts...</option>
          </select>
        </div>

        <div class="mb-3">
          <label class="form-label-custom">Action</label>
          <div class="ppn-mode-toggle" role="group" aria-label="Check-in mode">
            <label class="ppn-mode-option">
              <input type="radio" name="mode" value="checkin" checked data-checkin-mode="checkin">
              <span><i class="bi bi-check2-circle me-1"></i> Log Check-In</span>
            </label>
            <label class="ppn-mode-option">
              <input type="radio" name="mode" value="snooze" data-checkin-mode="snooze">
              <span><i class="bi bi-clock-history me-1"></i> Snooze</span>
            </label>
          </div>
        </div>

        <!-- Log Check-In Panel -->
        <div id="checkin-panel-log">
          <div class="row g-3 mb-3">
            <div class="col-md-6">
              <label for="checkin-method" class="form-label-custom">Method</label>
              <select id="checkin-method" name="method" class="form-select-custom">
                <option value="Phone Call">Phone Call</option>
                <option value="WhatsApp">WhatsApp</option>
                <option value="In-Person">In-Person</option>
                <option value="Email">Email</option>
              </select>
            </div>
            <div class="col-md-6">
              <label for="checkin-date" class="form-label-custom">Date</label>
              <div class="input-group-custom">
                <span class="input-group-text-custom"><i class="bi bi-calendar4-event"></i></span>
                <input type="text" id="checkin-date" name="checked_in_at" class="form-control-custom ppn-datepicker"
                  placeholder="Today">
              </div>
            </div>
          </div>

          <div class="mb-0">
            <label for="checkin-note" class="form-label-custom">Quick Note</label>
            <textarea id="checkin-note" name="note" class="form-control-custom" rows="2"
              placeholder="What did you catch up on?"></textarea>
          </div>
        </div>

        <!-- Snooze Panel -->
        <div id="checkin-panel-snooze" hidden>
          <div class="mb-3">
            <label for="snooze-duration" class="form-label-custom">Snooze For</label>
            <select id="snooze-duration" name="snooze_duration" class="form-select-custom">
              <option value="3_days">3 days</option>
              <option value="1_week" selected>1 week</option>
              <option value="2_weeks">2 weeks</option>
              <option value="1_month">1 month</option>
              <option value="custom">Custom date...</option>
            </select>
          </div>

          <div class="mb-3" id="snooze-custom-date-wrap" hidden>
            <label for="snooze-until-date" class="form-label-custom">Remind Me On</label>
            <div class="input-group-custom">
              <span class="input-group-text-custom"><i class="bi bi-calendar4-event"></i></span>
              <input type="text" id="snooze-until-date" name="snooze_until" class="form-control-custom ppn-datepicker"
                placeholder="Pick snooze date">
            </div>
          </div>

          <div class="mb-0">
            <label for="snooze-reason" class="form-label-custom">Reason (Optional)</label>
            <input type="text" id="snooze-reason" name="snooze_reason" class="form-control-custom"
              placeholder="e.g. Travelling until next Tuesday">
          </div>
        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn-custom btn-custom-light" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn-custom btn-custom-primary" id="checkin-modal-submit" data-modal-submit>
          <i class="bi bi-check-lg"></i> Confirm Action
        </button>
      </div>
    </form>
  </div>
</div>
<!-- END: Check-In / Snooze Modal -->
