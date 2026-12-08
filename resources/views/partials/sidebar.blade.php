<!-- ==========================================
       START: Sidebar Component
       Highly polished, dark-green sticky navigation
       ========================================== -->
<div class="sidebar-wrapper" id="sidebar">
  <!-- Brand Logo / Identity -->
  <a href="{{ route('dashboard') }}" class="sidebar-brand">
    <i class="bi {{ $ppn['icon'] }}"></i>
    <span>{{ $ppn['name'] }}</span>
  </a>

  <!-- Navigation Menu -->
  <div class="flex-grow-1 overflow-y-auto">
    <!-- Group: Menu -->
    <div class="sidebar-menu-section">
      <div class="sidebar-menu-title">Menu</div>
      <ul class="sidebar-menu-list">
        <li class="sidebar-menu-item">
          <a href="{{ route('dashboard') }}" class="sidebar-menu-link {{ request()->routeIs('dashboard') ? 'active' : '' }}" id="menu-home" title="Home">
            <i class="bi bi-grid-fill"></i>
            <span>Home</span>
          </a>
        </li>
        <li class="sidebar-menu-item">
          <a href="{{ route('contacts.index') }}" class="sidebar-menu-link {{ request()->routeIs('contacts.*') ? 'active' : '' }}" id="menu-contacts" title="Contacts">
            <i class="bi bi-people-fill"></i>
            <span>Contacts</span>
          </a>
        </li>
        <li class="sidebar-menu-item">
          <a href="{{ route('network.index') }}" class="sidebar-menu-link {{ request()->routeIs('network.*') ? 'active' : '' }}" id="menu-network" title="Network Map">
            <i class="bi bi-diagram-3-fill"></i>
            <span>Network Map</span>
          </a>
        </li>
      </ul>
    </div>

    <!-- Group: Stay in Touch -->
    <div class="sidebar-menu-section">
      <div class="sidebar-menu-title">Stay in Touch</div>
      <ul class="sidebar-menu-list">
        <li class="sidebar-menu-item">
          <a href="{{ route('reminders.index') }}" class="sidebar-menu-link {{ request()->routeIs('reminders.*', 'notifications.*') ? 'active' : '' }}" id="menu-reminders" title="Reminders">
            <i class="bi bi-bell-fill"></i>
            <span>Reminders</span>
            <span class="sidebar-menu-badge d-none" id="sidebar-reminders-badge"></span>
          </a>
        </li>
        <li class="sidebar-menu-item">
          <a href="{{ route('reconnect.index') }}" class="sidebar-menu-link {{ request()->routeIs('reconnect.*') ? 'active' : '' }}" id="menu-reconnect" title="Reconnect Queue">
            <i class="bi bi-arrow-repeat"></i>
            <span>Reconnect Queue</span>
            <span class="sidebar-menu-badge d-none" id="sidebar-reconnect-badge" data-reconnect-stat-endpoint="/api/v1/dashboard/reconnect-stat"></span>
          </a>
        </li>
        <li class="sidebar-menu-item">
          <a href="{{ route('interactions.index') }}" class="sidebar-menu-link {{ request()->routeIs('interactions.*') ? 'active' : '' }}" id="menu-interactions" title="Interaction Log">
            <i class="bi bi-journal-text"></i>
            <span>Interaction Log</span>
          </a>
        </li>
      </ul>
    </div>

    <!-- Group: Organise -->
    <div class="sidebar-menu-section">
      <div class="sidebar-menu-title">Organise</div>
      <ul class="sidebar-menu-list">
        <li class="sidebar-menu-item">
          <a href="{{ route('circles.index') }}" class="sidebar-menu-link {{ request()->routeIs('circles.*', 'tags.*') ? 'active' : '' }}" id="menu-circles" title="Circles & Tags">
            <i class="bi bi-tags-fill"></i>
            <span>Circles &amp; Tags</span>
          </a>
        </li>
        <li class="sidebar-menu-item">
          <a href="{{ route('data.index') }}" class="sidebar-menu-link {{ request()->routeIs('data.*') ? 'active' : '' }}" id="menu-data" title="Import / Export">
            <i class="bi bi-arrow-down-up"></i>
            <span>Import / Export</span>
          </a>
        </li>
      </ul>
    </div>

  </div>

  @php
    $sidebarOwner = auth()->user();
    $sidebarOwnerName = $sidebarOwner?->name ?? $ppn['owner']['name'];
    $sidebarOwnerEmail = $sidebarOwner?->email ?? $ppn['owner']['email'];
    $defaultPersonAvatar = asset('assets/images/default-avatar.svg');
    $sidebarOwnerAvatar = !empty($sidebarOwner?->photo_url) ? $sidebarOwner->photo_url : $defaultPersonAvatar;
  @endphp

  <!-- Sidebar Profile Card (Dynamic Footer) -->
  <div class="sidebar-profile">
    <img src="{{ $sidebarOwnerAvatar }}" alt="{{ $sidebarOwnerName }}" class="sidebar-profile-img"
      onerror="this.src='{{ $defaultPersonAvatar }}'">
    <div class="sidebar-profile-info">
      <div class="sidebar-profile-name">{{ $sidebarOwnerName }}</div>
      <div class="sidebar-profile-email">{{ $sidebarOwnerEmail }}</div>
    </div>
  </div>
</div>
<!-- ==========================================
       END: Sidebar Component
       ========================================== -->
