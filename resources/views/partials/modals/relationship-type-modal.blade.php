<!-- START: Custom Relationship Type Modal -->
<div class="modal fade ppn-modal" id="relationshipTypeModal" tabindex="-1" aria-labelledby="relationshipTypeModalTitle"
  aria-hidden="true" data-default-title="New Relationship Type" data-edit-title="Edit Relationship Type"
  data-default-submit="Save Relationship Type" data-edit-submit="Update Relationship Type">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
    <form class="modal-content" id="relationshipTypeModalForm" action="/api/v1/relationship-types" method="POST" novalidate>
      <input type="hidden" name="type_id" value="">

      <div class="modal-header">
        <div class="d-flex align-items-center gap-2">
          <span class="ppn-modal-icon bg-forest-light text-lime">
            <i class="bi bi-arrow-left-right"></i>
          </span>
          <div>
            <h5 class="modal-title mb-0" id="relationshipTypeModalTitle">New Relationship Type</h5>
            <span class="text-muted-green small">Define a custom forward and reciprocal link label.</span>
          </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body">
        <div id="relationship-type-modal-error" class="alert alert-danger d-none mb-3" role="alert"></div>

        <div class="mb-3">
          <label for="rel-type-category" class="form-label-custom">Category <span class="text-danger">*</span></label>
          <select id="rel-type-category" name="category" class="form-select-custom" required>
            <option value="Custom">Custom</option>
            <option value="Family">Family</option>
            <option value="Professional">Professional</option>
            <option value="Social">Social</option>
          </select>
        </div>

        <div class="mb-3">
          <label for="rel-type-forward" class="form-label-custom">Forward Label (A → B) <span class="text-danger">*</span></label>
          <input type="text" id="rel-type-forward" name="forward_label" class="form-control-custom"
            placeholder="e.g. Godparent" required>
        </div>

        <div class="mb-0">
          <label for="rel-type-reciprocal" class="form-label-custom">Reciprocal Label (B → A) <span class="text-danger">*</span></label>
          <input type="text" id="rel-type-reciprocal" name="reciprocal_label" class="form-control-custom"
            placeholder="e.g. Godchild" required>
        </div>

        <div id="custom-relationship-types-section" class="mt-4 pt-3 border-top" hidden>
          <div class="d-flex align-items-center justify-content-between mb-2">
            <span class="form-label-custom mb-0">Saved Custom Types</span>
            <span class="text-muted-green small" id="custom-relationship-types-count">0</span>
          </div>
          <div id="custom-relationship-types-list" class="d-flex flex-column gap-2"></div>
        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn-custom btn-custom-light" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn-custom btn-custom-primary" id="relationship-type-modal-submit" data-modal-submit>
          <i class="bi bi-check-lg"></i> Save Relationship Type
        </button>
      </div>
    </form>
  </div>
</div>
<!-- END: Custom Relationship Type Modal -->
