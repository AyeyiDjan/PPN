@php
  $swatches = [
    ['value' => '#072F1F', 'label' => 'Forest'],
    ['value' => '#B4F105', 'label' => 'Lime'],
    ['value' => '#22C55E', 'label' => 'Emerald'],
    ['value' => '#F97316', 'label' => 'Orange'],
    ['value' => '#3B82F6', 'label' => 'Blue'],
    ['value' => '#8B5CF6', 'label' => 'Purple'],
  ];
@endphp

<!-- START: Circle Modal -->
<div class="modal fade ppn-modal" id="circleModal" tabindex="-1" aria-labelledby="circleModalTitle"
  aria-hidden="true" data-default-title="New Circle" data-edit-title="Edit Circle"
  data-default-submit="Save Circle" data-edit-submit="Update Circle">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content" action="{{ route('circles.store') }}" method="POST">
      @csrf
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
        <div class="mb-3">
          <label for="circle-name" class="form-label-custom">Circle Name <span class="text-danger">*</span></label>
          <input type="text" id="circle-name" name="name" class="form-control-custom"
            placeholder="e.g. Close Friends, Mentors, Alumni" required>
        </div>

        <div class="mb-3">
          <label class="form-label-custom">Accent Colour</label>
          <div class="ppn-color-swatch-group">
            @foreach ($swatches as $idx => $swatch)
              <label class="ppn-color-swatch" title="{{ $swatch['label'] }}">
                <input type="radio" name="color" value="{{ $swatch['value'] }}" @checked($idx === 0)>
                <span class="ppn-color-swatch-dot" style="background-color: {{ $swatch['value'] }};"></span>
              </label>
            @endforeach
          </div>
        </div>

        <div class="row g-3 mb-3">
          <div class="col-md-6">
            <label for="circle-icon" class="form-label-custom">Icon</label>
            <select id="circle-icon" name="icon" class="form-select-custom">
              <option value="bi-house-heart-fill">Family / Home</option>
              <option value="bi-people-fill" selected>People / Friends</option>
              <option value="bi-briefcase-fill">Work / Business</option>
              <option value="bi-globe2">Community</option>
              <option value="bi-star-fill">VIP / Inner Circle</option>
              <option value="bi-mortarboard-fill">Alumni / School</option>
            </select>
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
