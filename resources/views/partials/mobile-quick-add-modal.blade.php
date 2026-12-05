<!-- START: Mobile Quick-Add Action Sheet Modal -->
<div class="modal fade ppn-modal" id="mobileQuickAddModal" tabindex="-1" aria-labelledby="mobileQuickAddTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <div>
          <h5 class="modal-title mb-0" id="mobileQuickAddTitle">Quick Add</h5>
          <p class="text-muted-green small mb-0">Rapidly capture someone or log a moment.</p>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="ppn-quick-sheet-grid">
          <button type="button" class="ppn-quick-tile text-start" data-open-modal="#contactWizardModal" data-mode="create">
            <span class="ppn-quick-tile-icon"><i class="bi bi-person-plus-fill"></i></span>
            <span class="ppn-quick-tile-label">New Contact</span>
            <span class="ppn-quick-tile-sub">Create a profile</span>
          </button>

          <button type="button" class="ppn-quick-tile text-start" data-open-modal="#interactionModal" data-mode="create">
            <span class="ppn-quick-tile-icon"><i class="bi bi-journal-plus"></i></span>
            <span class="ppn-quick-tile-label">Log Interaction</span>
            <span class="ppn-quick-tile-sub">Note, call, or gift</span>
          </button>

          <button type="button" class="ppn-quick-tile text-start" data-open-modal="#reminderModal" data-mode="create">
            <span class="ppn-quick-tile-icon"><i class="bi bi-alarm-fill"></i></span>
            <span class="ppn-quick-tile-label">Add Reminder</span>
            <span class="ppn-quick-tile-sub">Date or follow-up</span>
          </button>

          <button type="button" class="ppn-quick-tile text-start" data-open-modal="#relationshipModal" data-mode="create">
            <span class="ppn-quick-tile-icon"><i class="bi bi-diagram-3-fill"></i></span>
            <span class="ppn-quick-tile-label">Link Relationship</span>
            <span class="ppn-quick-tile-sub">Connect two people</span>
          </button>
        </div>
      </div>
    </div>
  </div>
</div>
<!-- END: Mobile Quick-Add Action Sheet Modal -->
