<!-- START: Page Header Banner -->
<div class="page-header">
  <div>
    <h1 class="page-title">{{ $title }}</h1>
    @if (!empty($subtitle))
      <p class="page-subtitle">{{ $subtitle }}</p>
    @endif
  </div>

  @if (!empty($actionHtml))
    {!! $actionHtml !!}
  @elseif (!empty($breadcrumbs))
    <nav aria-label="breadcrumb">
      <ol class="breadcrumb mb-0">
        @foreach ($breadcrumbs as $crumb)
          @if (!empty($crumb['url']) && !$loop->last)
            <li class="breadcrumb-item">
              <a href="{{ $crumb['url'] }}" class="text-decoration-none text-muted-green">{{ $crumb['label'] }}</a>
            </li>
          @else
            <li class="breadcrumb-item active text-main" aria-current="page">{{ $crumb['label'] }}</li>
          @endif
        @endforeach
      </ol>
    </nav>
  @endif
</div>
<!-- END: Page Header Banner -->
