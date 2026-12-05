<!-- START: Custom Attribute Modal -->
<div class="modal fade ppn-modal" id="customFieldModal" tabindex="-1" aria-labelledby="customFieldModalTitle"
  aria-hidden="true" data-default-title="New Custom Attribute" data-edit-title="Edit Custom Attribute"
  data-default-submit="Save Attribute" data-edit-submit="Update Attribute">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content" action="{{ route('custom-fields.store') }}" method="POST">
      @csrf
      <input type="hidden" name="field_id" value="">

      <div class="modal-header">
        <div class="d-flex align-items-center gap-2">
          <span class="ppn-modal-icon bg-forest-light text-lime">
            <i class="bi bi-sliders"></i>
          </span>
          <div>
            <h5 class="modal-title mb-0" id="customFieldModalTitle">New Custom Attribute</h5>
            <span class="text-muted-green small">Create reusable ad-hoc fields for contact profiles.</span>
          </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body">
        <div class="mb-3">
          <label for="custom-field-label" class="form-label-custom">Attribute Label <span class="text-danger">*</span></label>
          <input type="text" id="custom-field-label" name="label" class="form-control-custom"
            placeholder="e.g. Dietary Restrictions, Alma Mater, Favorite Coffee" required>
        </div>

        <div class="mb-3">
          <label for="custom-field-type" class="form-label-custom">Field Type</label>
          <select id="custom-field-type" name="field_type" class="form-select-custom">
            <option value="text">Short Text</option>
            <option value="textarea">Long Text</option>
            <option value="date">Date</option>
            <option value="number">Number</option>
            <option value="url">URL</option>
            <option value="tel">Phone</option>
          </select>
        </div>

        <div class="mb-3">
          <label for="custom-field-placeholder" class="form-label-custom">Placeholder / Hint</label>
          <input type="text" id="custom-field-placeholder" name="placeholder" class="form-control-custom"
            placeholder="e.g. Vegetarian, allergies, or preferences">
        </div>

        <div class="mb-0">
          <label for="custom-field-options" class="form-label-custom">Suggested Options (Optional)</label>
          <input type="text" id="custom-field-options" name="suggested_options" class="form-control-custom"
            placeholder="Comma-separated, e.g. Vegan, Halal, Gluten-free">
        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn-custom btn-custom-light" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn-custom btn-custom-primary" data-modal-submit>
          <i class="bi bi-check-lg"></i> Save Attribute
        </button>
      </div>
    </form>
  </div>
</div>
<!-- END: Custom Attribute Modal -->
