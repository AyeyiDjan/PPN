@php
  $flashMap = [
    'success' => ['class' => 'alert-custom-success', 'icon' => 'bi-check-circle-fill', 'label' => 'Success'],
    'error' => ['class' => 'alert-custom-danger', 'icon' => 'bi-exclamation-triangle-fill', 'label' => 'Error'],
    'warning' => ['class' => 'alert-custom-warning', 'icon' => 'bi-exclamation-circle-fill', 'label' => 'Notice'],
    'info' => ['class' => 'alert-custom-info', 'icon' => 'bi-lightbulb-fill', 'label' => 'Info'],
  ];
@endphp

@foreach ($flashMap as $key => $meta)
  @if (session($key))
    <div class="alert-custom {{ $meta['class'] }}" role="alert">
      <i class="bi {{ $meta['icon'] }} alert-custom-icon"></i>
      <div class="alert-custom-content">
        <strong>{{ $meta['label'] }}:</strong> {{ session($key) }}
      </div>
      <button class="alert-custom-close" type="button" aria-label="Close" onclick="this.parentElement.remove();">
        <i class="bi bi-x-lg"></i>
      </button>
    </div>
  @endif
@endforeach
