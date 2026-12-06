<!-- START: Link Relationship Modal -->
<div class="modal fade ppn-modal" id="relationshipModal" tabindex="-1" aria-labelledby="relationshipModalTitle"
  aria-hidden="true" data-default-title="Link Relationship" data-edit-title="Edit Relationship"
  data-default-submit="Save Relationship" data-edit-submit="Update Relationship">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form class="modal-content" id="relationshipModalForm" action="/api/v1/relationships" method="POST" novalidate>
      <input type="hidden" name="relationship_id" value="">

      <div class="modal-header">
        <div class="d-flex align-items-center gap-2">
          <span class="ppn-modal-icon bg-forest-light text-lime">
            <i class="bi bi-diagram-3-fill"></i>
          </span>
          <div>
            <h5 class="modal-title mb-0" id="relationshipModalTitle">Link Relationship</h5>
            <span class="text-muted-green small">Create a bidirectional connection between two people.</span>
          </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="px-4">
        <div id="relationship-modal-error" class="alert alert-danger d-none mt-3 mb-0" role="alert"></div>
      </div>

      <div class="modal-body">
        <div class="row g-3">
          <div class="col-md-4">
            <label for="rel-contact-a" class="form-label-custom">Contact A <span class="text-danger">*</span></label>
            <select id="rel-contact-a" name="contact_a_id" class="form-select-custom" data-searchable-select data-search-placeholder="Search person..." required>
              <option value="" disabled selected>Loading people...</option>
            </select>
          </div>

          <div class="col-md-4">
            <label for="rel-type" class="form-label-custom">Is the… <span class="text-danger">*</span></label>
            <select id="rel-type" name="relationship_type" class="form-select-custom" required>
              <option value="" disabled selected>Loading relationship types...</option>
              <option value="__custom__">Custom Relationship Label…</option>
            </select>
          </div>

          <div class="col-md-4">
            <label for="rel-contact-b" class="form-label-custom">Of Contact B <span class="text-danger">*</span></label>
            <select id="rel-contact-b" name="contact_b_id" class="form-select-custom" data-searchable-select data-search-placeholder="Search person..." required>
              <option value="" disabled selected>Loading people...</option>
            </select>
          </div>

          <!-- Custom Label Inputs (shown when Custom Relationship Label is chosen) -->
          <div class="col-12" id="rel-custom-fields" hidden>
            <div class="ppn-repeater-card">
              <div class="row g-3">
                <div class="col-md-6">
                  <label for="rel-custom-forward" class="form-label-custom">Forward Label (A → B) <span class="text-danger">*</span></label>
                  <input type="text" id="rel-custom-forward" name="custom_forward_label"
                    class="form-control-custom" placeholder="e.g. Godparent">
                </div>
                <div class="col-md-6">
                  <label for="rel-custom-reciprocal" class="form-label-custom">Reciprocal Label (B → A)</label>
                  <input type="text" id="rel-custom-reciprocal" name="custom_reciprocal_label"
                    class="form-control-custom" placeholder="e.g. Godchild">
                </div>
              </div>
            </div>
          </div>

          <!-- Live Reciprocal Preview -->
          <div class="col-12">
            <div class="alert-custom alert-custom-info mb-0">
              <i class="bi bi-arrow-left-right alert-custom-icon"></i>
              <div class="alert-custom-content" id="rel-reciprocal-preview">
                Select two people and a relationship type to preview the reciprocal link.
              </div>
            </div>
          </div>

          <div class="col-12">
            <label for="rel-notes" class="form-label-custom">Context Note (Optional)</label>
            <textarea id="rel-notes" name="notes" class="form-control-custom" rows="2"
              placeholder="e.g. Introduced at the Lagos Founders Dinner in 2022"></textarea>
          </div>
        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn-custom btn-custom-light" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn-custom btn-custom-primary" id="relationship-modal-submit" data-modal-submit>
          <i class="bi bi-check-lg"></i> Save Relationship
        </button>
      </div>
    </form>
  </div>
</div>
<!-- END: Link Relationship Modal -->
