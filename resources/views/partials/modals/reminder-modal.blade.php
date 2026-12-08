<!-- START: Reminder Modal -->
<div class="modal fade ppn-modal" id="reminderModal" tabindex="-1" aria-labelledby="reminderModalTitle"
  aria-hidden="true" data-default-title="Add Reminder" data-edit-title="Edit Reminder"
  data-default-submit="Save Reminder" data-edit-submit="Update Reminder">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form class="modal-content" id="reminderModalForm" action="/api/v1/reminders" method="POST" novalidate>
      <input type="hidden" name="reminder_id" id="reminder-id" value="">

      <div class="modal-header">
        <div class="d-flex align-items-center gap-2">
          <span class="ppn-modal-icon bg-forest-light text-lime">
            <i class="bi bi-alarm-fill"></i>
          </span>
          <div>
            <h5 class="modal-title mb-0" id="reminderModalTitle">Add Reminder</h5>
            <span class="text-muted-green small">Set recurring milestone dates or one-time follow-ups.</span>
          </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="px-4">
        <div id="reminder-api-error" class="alert alert-danger d-none mt-3 mb-0" role="alert"></div>
      </div>

      <div class="modal-body">
        <div class="row g-3">
          <div class="col-md-6">
            <label for="reminder-contact" class="form-label-custom">Contact <span class="text-danger">*</span></label>
            <select id="reminder-contact" name="contact_id" class="form-select-custom" data-searchable-select data-search-placeholder="Search contacts..." required>
              <option value="" disabled selected>Loading contacts...</option>
            </select>
          </div>

          <div class="col-md-6">
            <label for="reminder-type" class="form-label-custom">Reminder Type <span class="text-danger">*</span></label>
            <select id="reminder-type" name="type" class="form-select-custom" required>
              <option value="One-Time Follow-Up">One-Time Follow-Up</option>
              <option value="Birthday">Birthday</option>
              <option value="Anniversary">Anniversary</option>
              <option value="Custom Milestone">Custom Milestone</option>
            </select>
          </div>

          <div class="col-12">
            <label for="reminder-title" class="form-label-custom">Title / Task <span class="text-danger">*</span></label>
            <input type="text" id="reminder-title" name="title" class="form-control-custom"
              placeholder="e.g. Ask Sarah how her product launch went" required>
          </div>

          <div class="col-md-4">
            <label for="reminder-date" class="form-label-custom">Date <span class="text-danger">*</span></label>
            <div class="input-group-custom">
              <span class="input-group-text-custom"><i class="bi bi-calendar4-event"></i></span>
              <input type="text" id="reminder-date" name="remind_date" class="form-control-custom ppn-datepicker"
                placeholder="Pick date" required>
            </div>
          </div>

          <div class="col-md-4">
            <label for="reminder-time" class="form-label-custom">Time (Optional)</label>
            <input type="time" id="reminder-time" name="remind_time" class="form-control-custom" value="09:00">
          </div>

          <div class="col-md-4">
            <label for="reminder-recurrence" class="form-label-custom">Recurrence</label>
            <select id="reminder-recurrence" name="recurrence" class="form-select-custom">
              <option value="none">None (One-time)</option>
              <option value="yearly">Yearly</option>
              <option value="monthly">Monthly</option>
              <option value="quarterly">Quarterly</option>
            </select>
          </div>

          <div class="col-md-6">
            <label class="form-label-custom">Lead Times</label>
            <div class="d-flex flex-column gap-1">
              <div class="form-check-custom mb-1">
                <input class="form-check-input-custom" type="checkbox" name="lead_times[]" value="7_days" id="lead-7d" checked>
                <label class="form-check-label" for="lead-7d">7 days prior</label>
              </div>
              <div class="form-check-custom mb-1">
                <input class="form-check-input-custom" type="checkbox" name="lead_times[]" value="1_day" id="lead-1d" checked>
                <label class="form-check-label" for="lead-1d">1 day prior</label>
              </div>
              <div class="form-check-custom mb-1">
                <input class="form-check-input-custom" type="checkbox" name="lead_times[]" value="day_of" id="lead-0d" checked>
                <label class="form-check-label" for="lead-0d">On the day (morning)</label>
              </div>
              <div class="form-check-custom mb-1">
                <input class="form-check-input-custom" type="checkbox" name="lead_times[]" value="1_hour" id="lead-1h" checked>
                <label class="form-check-label" for="lead-1h">1 hour before</label>
              </div>
              <div class="form-check-custom mb-0">
                <input class="form-check-input-custom" type="checkbox" name="lead_times[]" value="15_mins" id="lead-15m" checked>
                <label class="form-check-label" for="lead-15m">15 minutes before</label>
              </div>
            </div>
          </div>

          <div class="col-md-6">
            <label class="form-label-custom">Delivery Channels</label>
            <div class="d-flex flex-column gap-1">
              <div class="form-check-custom mb-1">
                <input class="form-check-input-custom" type="checkbox" name="channels[]" value="in_app" id="chan-inapp" checked>
                <label class="form-check-label" for="chan-inapp">In-App Notification Center</label>
              </div>
              <div class="form-check-custom mb-1">
                <input class="form-check-input-custom" type="checkbox" name="channels[]" value="ical" id="chan-ical" checked>
                <label class="form-check-label" for="chan-ical">Private Calendar Feed (.ics)</label>
              </div>
              <div class="form-check-custom mb-0">
                <input class="form-check-input-custom" type="checkbox" name="channels[]" value="email" id="chan-email">
                <label class="form-check-label" for="chan-email">Email Digest</label>
              </div>
              <div class="form-text text-muted-green fs-xs mt-1">
                Sends email on selected lead times with an .ics calendar invite attached.
              </div>
            </div>
          </div>

          <div class="col-12">
            <label for="reminder-notes" class="form-label-custom">Notes</label>
            <textarea id="reminder-notes" name="notes" class="form-control-custom" rows="2"
              placeholder="Gift preferences, talking points, or context..."></textarea>
          </div>
        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn-custom btn-custom-light" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn-custom btn-custom-primary" id="reminder-modal-submit" data-modal-submit>
          <i class="bi bi-check-lg"></i> Save Reminder
        </button>
      </div>
    </form>
  </div>
</div>
<!-- END: Reminder Modal -->
