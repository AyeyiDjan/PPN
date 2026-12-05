@php
  $icon = $icon ?? 'bi-inbox';
  $actions = $actions ?? [];
@endphp

<!-- START: Reusable Empty State Card -->
<div class="card p-4 p-md-5 border-light shadow-sm text-center">
  <div>
    @if (!empty($badgeText))
      <div class="mb-3">
        <span class="badge-table pending">{{ $badgeText }}</span>
      </div>
    @endif
    <div class="mb-4 text-lime empty-state-icon">
      <i class="bi {{ $icon }}"></i>
    </div>
    <h3 class="mb-2">{{ $title }}</h3>
    <p class="text-muted-green mb-4 mx-auto" style="max-width: 540px;">{{ $description }}</p>

    @if (!empty($actions))
      <div class="d-flex flex-wrap justify-content-center gap-2">
        @foreach ($actions as $act)
          @php $btnVariant = $act['variant'] ?? 'btn-custom-primary'; @endphp
          @if (!empty($act['modal']))
            <button type="button"
              class="btn-custom {{ $btnVariant }}"
              data-open-modal="{{ $act['modal'] }}"
              data-mode="{{ $act['mode'] ?? 'create' }}"
              @if (!empty($act['fields'])) data-fields='@json($act['fields'])' @endif>
              @if (!empty($act['icon']))
                <i class="bi {{ $act['icon'] }}"></i>
              @endif
              {{ $act['label'] }}
            </button>
          @elseif (!empty($act['url']))
            <a href="{{ $act['url'] }}" class="btn-custom {{ $btnVariant }}">
              @if (!empty($act['icon']))
                <i class="bi {{ $act['icon'] }}"></i>
              @endif
              {{ $act['label'] }}
            </a>
          @endif
        @endforeach
      </div>
    @elseif (!empty($actionLabel) && !empty($actionUrl))
      <a href="{{ $actionUrl }}" class="btn-custom btn-custom-primary">
        @if (!empty($actionIcon))
          <i class="bi {{ $actionIcon }}"></i>
        @endif
        {{ $actionLabel }}
      </a>
    @endif
  </div>
</div>
<!-- END: Reusable Empty State Card -->
