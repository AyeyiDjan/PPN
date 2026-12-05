<!-- START: Tag Modal -->
<div class="modal fade ppn-modal" id="tagModal" tabindex="-1" aria-labelledby="tagModalTitle"
  aria-hidden="true" data-default-title="New Tag" data-edit-title="Edit Tag"
  data-default-submit="Save Tag" data-edit-submit="Update Tag">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content" action="{{ route('tags.store') }}" method="POST">
      @csrf
      <input type="hidden" name="tag_id" value="">

      <div class="modal-header">
        <div class="d-flex align-items-center gap-2">
          <span class="ppn-modal-icon bg-forest-light text-lime">
            <i class="bi bi-tag-fill"></i>
          </span>
          <div>
            <h5 class="modal-title mb-0" id="tagModalTitle">New Tag</h5>
            <span class="text-muted-green small">Label contacts across any circle (e.g. Investor, Mentor).</span>
          </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body">
        <div class="mb-3">
          <label for="tag-name" class="form-label-custom">Tag Name <span class="text-danger">*</span></label>
          <input type="text" id="tag-name" name="name" class="form-control-custom"
            placeholder="e.g. Investor, Mentor, College" required>
        </div>

        <div class="mb-3">
          <label for="tag-style" class="form-label-custom">Badge Colour</label>
          <select id="tag-style" name="style" class="form-select-custom">
            <option value="default">Neutral (Default)</option>
            <option value="success">Green / Success</option>
            <option value="pending">Amber / Highlight</option>
            <option value="forest">Forest Dark</option>
          </select>
        </div>

        <div class="mb-0">
          <label for="tag-description" class="form-label-custom">Description (Optional)</label>
          <textarea id="tag-description" name="description" class="form-control-custom" rows="2"
            placeholder="When to apply this tag..."></textarea>
        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn-custom btn-custom-light" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn-custom btn-custom-primary" data-modal-submit>
          <i class="bi bi-check-lg"></i> Save Tag
        </button>
      </div>
    </form>
  </div>
</div>
<!-- END: Tag Modal -->
