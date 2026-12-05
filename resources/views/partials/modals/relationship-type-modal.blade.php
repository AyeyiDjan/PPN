<!-- START: Custom Relationship Type Modal -->
<div class="modal fade ppn-modal" id="relationshipTypeModal" tabindex="-1" aria-labelledby="relationshipTypeModalTitle"
  aria-hidden="true" data-default-title="New Relationship Type" data-edit-title="Edit Relationship Type"
  data-default-submit="Save Relationship Type" data-edit-submit="Update Relationship Type">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content" action="{{ route('relationship-types.store') }}" method="POST">
      @csrf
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
      </div>

      <div class="modal-footer">
        <button type="button" class="btn-custom btn-custom-light" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn-custom btn-custom-primary" data-modal-submit>
          <i class="bi bi-check-lg"></i> Save Relationship Type
        </button>
      </div>
    </form>
  </div>
</div>
<!-- END: Custom Relationship Type Modal -->
