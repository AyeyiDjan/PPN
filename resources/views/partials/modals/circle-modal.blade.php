<!-- START: Circle Modal -->
<div class="modal fade ppn-modal" id="circleModal" tabindex="-1" aria-labelledby="circleModalTitle"
  aria-hidden="true" data-default-title="New Circle" data-edit-title="Edit Circle"
  data-default-submit="Save Circle" data-edit-submit="Update Circle">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content" action="/api/v1/circles" method="POST" id="circleModalForm" novalidate>
      <input type="hidden" name="circle_id" value="">

      <div class="modal-header">
        <div class="d-flex align-items-center gap-2">
          <span class="ppn-modal-icon bg-forest-light text-lime">
            <i class="bi bi-collection-fill"></i>
          </span>
          <div>
            <h5 class="modal-title mb-0" id="circleModalTitle">New Circle</h5>
            <span class="text-muted-green small">Group contacts and assign a default check-in cadence.</span>
          </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body">
        <div id="circle-modal-error" class="alert alert-danger d-none mb-3" role="alert"></div>

        <div class="mb-3">
          <label for="circle-name" class="form-label-custom">Circle Name <span class="text-danger">*</span></label>
          <input type="text" id="circle-name" name="name" class="form-control-custom"
            placeholder="e.g. Close Friends, Mentors, Alumni" required>
        </div>

        <div class="row g-3 mb-3">
          <div class="col-md-6">
            <label for="circle-color" class="form-label-custom">Colour</label>
            <div class="d-flex align-items-center gap-2">
              <input type="color" id="circle-color" name="color"
                class="form-control form-control-color flex-shrink-0" value="#072f1f"
                title="Choose circle colour">
              <input type="text" id="circle-color-hex" class="form-control-custom font-monospace"
                value="#072F1F" maxlength="7" pattern="^#[0-9A-Fa-f]{6}$"
                aria-label="Circle hex colour" placeholder="#072F1F">
            </div>
          </div>

          <div class="col-md-6">
            <label for="circle-cadence" class="form-label-custom">Default Cadence</label>
            <select id="circle-cadence" name="cadence_days" class="form-select-custom">
              <option value="">No automatic cadence</option>
              <option value="7">Every 7 days</option>
              <option value="14">Every 14 days</option>
              <option value="30" selected>Every 30 days</option>
              <option value="60">Every 60 days</option>
              <option value="90">Every 90 days</option>
              <option value="180">Every 180 days</option>
            </select>
          </div>
        </div>

        <div class="mb-0">
          <label for="circle-description" class="form-label-custom">Description</label>
          <textarea id="circle-description" name="description" class="form-control-custom" rows="2"
            placeholder="Who belongs in this circle and how often you aim to reconnect..."></textarea>
        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn-custom btn-custom-light" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn-custom btn-custom-primary" data-modal-submit>
          <i class="bi bi-check-lg"></i> Save Circle
        </button>
      </div>
    </form>
  </div>
</div>
<!-- END: Circle Modal -->
