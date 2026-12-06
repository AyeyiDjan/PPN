@php
  $ownerUser = auth()->user();
  $ownerName = $ownerUser?->name ?? $ppn['owner']['name'];
  $ownerFirstName = explode(' ', trim($ownerName))[0] ?: $ppn['owner']['first_name'];
  $defaultPersonAvatar = asset('assets/images/default-avatar.svg');
  $ownerAvatar = !empty($ownerUser?->photo_url) ? $ownerUser->photo_url : $defaultPersonAvatar;
  $notifications = $ppn['notifications'] ?? [];
  $hasUnreadNotifications = collect($notifications)->contains('unread', true);
  $searchItems = collect($ppn['search_preview'] ?? [])->map(function ($item) {
    return [
      'group' => $item['group'],
      'title' => $item['title'],
      'subtitle' => $item['subtitle'],
      'icon' => $item['icon'],
      'url' => route($item['route_name']),
    ];
  })->values();
@endphp

<!-- START: Top Navbar Component -->
<header class="navbar-custom">
  <div class="navbar-left">
    <!-- Desktop sidebar toggle (visible on large screens only) -->
    <button class="btn-desktop-toggle d-none d-xl-flex align-items-center justify-content-center me-3"
      id="desktop-sidebar-toggle" aria-label="Minimize Sidebar">
      <i class="bi bi-chevron-bar-left"></i>
    </button>
    <!-- Mobile sidebar toggle -->
    <button class="sidebar-toggle-btn me-2" id="sidebar-toggle" aria-label="Toggle Navigation">
      <i class="bi bi-list"></i>
    </button>

    <!-- Quick-Add Actions Dropdown -->
    <div class="dropdown ms-2">
      <button class="btn-quick-action dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false"
        id="quick-actions-dropdown">
        <i class="bi bi-plus-lg"></i>
        <span>Quick Add</span>
      </button>
      <ul class="dropdown-menu dropdown-menu-quick-action" aria-labelledby="quick-actions-dropdown">
        <li class="dropdown-header">Quick-Add Actions</li>
        <li><a class="dropdown-item" href="#" data-open-modal="#contactWizardModal" data-mode="create"><i class="bi bi-person-plus"></i> New Contact</a></li>
        <li><a class="dropdown-item" href="#" data-open-modal="#interactionModal" data-mode="create"><i class="bi bi-journal-plus"></i> Log Interaction</a></li>
        <li><a class="dropdown-item" href="#" data-open-modal="#reminderModal" data-mode="create"><i class="bi bi-alarm"></i> Add Reminder</a></li>
        <li><a class="dropdown-item" href="#" data-open-modal="#relationshipModal" data-mode="create"><i class="bi bi-diagram-3"></i> Link Relationship</a></li>
        <li>
          <hr class="dropdown-divider">
        </li>
        <li><a class="dropdown-item" href="#" data-open-modal="#circleModal" data-mode="create"><i class="bi bi-collection"></i> New Circle</a></li>
        <li><a class="dropdown-item" href="#" data-open-modal="#tagModal" data-mode="create"><i class="bi bi-tag"></i> New Tag</a></li>
      </ul>
    </div>
  </div>

  <!-- Mid navbar: search pill -->
  <div class="navbar-search-wrapper">
    <form action="{{ route('search') }}" method="GET" class="w-100" role="search" autocomplete="off">
      <input type="text" class="navbar-search-input" name="q" value="{{ request('q') }}"
        placeholder="Search people, notes, tags, places…" id="main-search" aria-label="Global Search">
      <button class="navbar-search-btn" type="submit" aria-label="Search">
        <i class="bi bi-search"></i>
      </button>
    </form>

    <div class="ppn-search-dropdown" id="global-search-dropdown" hidden>
      <div class="ppn-search-header">
        <span>Quick Matches</span>
        <span class="ppn-search-shortcut">Press /</span>
      </div>
      <div class="ppn-search-results" id="global-search-results"></div>
      <a href="{{ route('search') }}" class="ppn-search-footer" id="global-search-all-link">
        View all results <i class="bi bi-arrow-right ms-1"></i>
      </a>
    </div>

    <script id="ppn-search-data" type="application/json">@json($searchItems)</script>
  </div>

  <!-- Right actions -->
  <div class="navbar-actions">
    <!-- Fullscreen Toggle -->
    <button class="navbar-action-btn me-1" aria-label="Toggle Fullscreen" id="btn-fullscreen">
      <i class="bi bi-arrows-fullscreen"></i>
    </button>
    <div class="dropdown">
      <button class="navbar-action-btn dropdown-toggle" type="button" data-bs-toggle="dropdown"
        aria-expanded="false" id="btn-notifications" data-bs-auto-close="outside" aria-label="Notifications">
        <i class="bi bi-bell"></i>
        @if ($hasUnreadNotifications)
          <span class="navbar-action-badge" id="navbar-notification-badge"></span>
        @endif
      </button>
      <div class="dropdown-menu dropdown-menu-end dropdown-menu-notification p-0"
        aria-labelledby="btn-notifications">
        <div class="notification-header">
          <h6 class="notification-title">Notifications</h6>
          <button class="btn-clear-all" type="button" id="btn-mark-all-read">Mark all read</button>
        </div>
        <div class="notification-list">
          @foreach ($notifications as $notification)
            <a href="{{ route($notification['route']) }}" class="notification-item">
              <div class="notification-icon {{ $notification['bg'] }}">
                <i class="bi {{ $notification['icon'] }}"></i>
              </div>
              <div class="notification-content">
                <p class="notification-text">{!! $notification['html'] !!}</p>
                <span class="notification-time">{{ $notification['time'] }}</span>
              </div>
              @if (!empty($notification['unread']))
                <span class="notification-unread-dot"></span>
              @endif
            </a>
          @endforeach
        </div>
        <a href="{{ route('notifications.index') }}" class="notification-footer">View All Notifications</a>
      </div>
    </div>

    <!-- Profile Dropdown -->
    <div class="dropdown ms-2">
      <button class="navbar-profile-btn dropdown-toggle" type="button" data-bs-toggle="dropdown"
        aria-expanded="false" id="profile-dropdown">
        <img src="{{ $ownerAvatar }}" alt="{{ $ownerName }}" class="navbar-profile-img"
          onerror="this.src='{{ $defaultPersonAvatar }}'">
        <span class="navbar-profile-name d-none d-md-inline">{{ $ownerName }}</span>
        <i class="bi bi-chevron-down navbar-profile-caret"></i>
      </button>
      <ul class="dropdown-menu dropdown-menu-end dropdown-menu-profile" aria-labelledby="profile-dropdown">
        <li class="dropdown-header">Welcome, {{ $ownerFirstName }}</li>
        <li><a class="dropdown-item" href="{{ route('lock') }}"><i class="bi bi-lock"></i> Lock Screen</a></li>
        <li>
          <hr class="dropdown-divider">
        </li>
        <li><a class="dropdown-item text-danger" href="{{ route('login') }}" id="btn-logout" data-logout-url="/api/v1/auth/logout"><i class="bi bi-box-arrow-right"></i>
            Logout</a></li>
      </ul>
    </div>
  </div>
</header>
<!-- END: Top Navbar Component -->
