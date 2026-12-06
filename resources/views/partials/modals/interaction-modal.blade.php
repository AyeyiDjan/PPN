<!-- START: Interaction & Note Modal -->
<div class="modal fade ppn-modal" id="interactionModal" tabindex="-1" aria-labelledby="interactionModalTitle"
  aria-hidden="true" data-default-title="Log Interaction & Note" data-edit-title="Edit Interaction"
  data-default-submit="Save Interaction" data-edit-submit="Update Interaction">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form class="modal-content" id="interactionModalForm" action="/api/v1/interactions" method="POST" novalidate>
      <input type="hidden" name="interaction_id" id="interaction-id" value="">

      <div class="modal-header">
        <div class="d-flex align-items-center gap-2">
          <span class="ppn-modal-icon bg-forest-light text-lime">
            <i class="bi bi-journal-plus"></i>
          </span>
          <div>
            <h5 class="modal-title mb-0" id="interactionModalTitle">Log Interaction &amp; Note</h5>
            <span class="text-muted-green small">Record calls, meetings, favors, gift ideas, or life updates.</span>
          </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="px-4">
        <div id="interaction-api-error" class="alert alert-danger d-none mt-3 mb-0" role="alert"></div>
      </div>

      <div class="modal-body">
        <div class="row g-3">
          <div class="col-md-6">
            <label for="interaction-contact" class="form-label-custom">Contact <span class="text-danger">*</span></label>
            <select id="interaction-contact" name="contact_id" class="form-select-custom" data-searchable-select data-search-placeholder="Search contacts..." required>
              <option value="" disabled selected>Loading contacts...</option>
            </select>
          </div>

          <div class="col-md-6">
            <label for="interaction-type" class="form-label-custom">Interaction Type <span class="text-danger">*</span></label>
            <select id="interaction-type" name="type" class="form-select-custom" required>
              <option value="Call">Phone Call</option>
              <option value="Meeting">In-Person Meeting</option>
              <option value="WhatsApp / Message">WhatsApp / Message</option>
              <option value="Email">Email</option>
              <option value="Favor">Favor</option>
              <option value="Gift Idea">Gift Idea</option>
              <option value="Life Update">Life Update</option>
              <option value="General Note">General Note</option>
            </select>
          </div>

          <div class="col-md-6">
            <label for="interaction-occurred-at" class="form-label-custom">Date &amp; Time <span class="text-danger">*</span></label>
            <div class="input-group-custom">
              <span class="input-group-text-custom"><i class="bi bi-calendar4-event"></i></span>
              <input type="text" id="interaction-occurred-at" name="occurred_at"
                class="form-control-custom ppn-datetimepicker" placeholder="Pick date and time" required>
            </div>
          </div>

          <div class="col-md-6">
            <label for="interaction-summary" class="form-label-custom">Headline / Summary</label>
            <input type="text" id="interaction-summary" name="summary" class="form-control-custom"
              placeholder="e.g. Coffee catch-up in Victoria Island">
          </div>

          <div class="col-12">
            <label for="interaction-notes" class="form-label-custom">Notes <span class="text-danger">*</span></label>
            <textarea id="interaction-notes" name="notes" class="form-control-custom" rows="3"
              placeholder="Key takeaways, promises made, gift ideas, or personal milestones..." required></textarea>
          </div>

          <div class="col-12">
            <div class="form-switch-custom mb-0">
              <input class="form-switch-input-custom" type="checkbox" id="interaction-schedule-followup"
                name="schedule_followup" value="1">
              <label class="form-switch-label" for="interaction-schedule-followup">
                Also schedule a follow-up reminder
              </label>
            </div>
          </div>

          <div class="col-12" id="interaction-followup-fields" hidden>
            <div class="ppn-repeater-card">
              <div class="row g-3">
                <div class="col-md-5">
                  <label for="interaction-followup-date" class="form-label-custom">Follow-Up Date</label>
                  <div class="input-group-custom">
                    <span class="input-group-text-custom"><i class="bi bi-alarm"></i></span>
                    <input type="text" id="interaction-followup-date" name="followup_date"
                      class="form-control-custom ppn-datepicker" placeholder="Select date">
                  </div>
                </div>
                <div class="col-md-7">
                  <label for="interaction-followup-note" class="form-label-custom">Follow-Up Task</label>
                  <input type="text" id="interaction-followup-note" name="followup_note"
                    class="form-control-custom" placeholder="e.g. Send the pitch deck intro">
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn-custom btn-custom-light" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn-custom btn-custom-primary" id="interaction-modal-submit" data-modal-submit>
          <i class="bi bi-check-lg"></i> Save Interaction
        </button>
      </div>
    </form>
  </div>
</div>
<!-- END: Interaction & Note Modal -->
