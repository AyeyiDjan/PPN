<!-- START: Confirm Delete Modal -->
<div class="modal fade ppn-modal" id="confirmDeleteModal" tabindex="-1" aria-labelledby="confirmDeleteTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <div class="d-flex align-items-center gap-2">
          <span class="ppn-modal-icon bg-danger bg-opacity-10 text-danger">
            <i class="bi bi-exclamation-triangle-fill"></i>
          </span>
          <h5 class="modal-title mb-0" id="confirmDeleteTitle">Confirm Removal</h5>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <p class="text-muted-green mb-0" id="confirmDeleteMessage">
          Are you sure you want to remove this item? This action cannot be undone.
        </p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn-custom btn-custom-light" data-bs-dismiss="modal">Cancel</button>
        <form id="confirmDeleteForm" method="POST" action="#">
          @csrf
          @method('DELETE')
          <button type="submit" class="btn-custom btn-custom-danger">
            <i class="bi bi-trash"></i> Delete
          </button>
        </form>
      </div>
    </div>
  </div>
</div>
<!-- END: Confirm Delete Modal -->
