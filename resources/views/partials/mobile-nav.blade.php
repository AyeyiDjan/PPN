@php
  $hasRemindersDue = ($ppn['reconnect_due_count'] ?? 0) > 0
    || collect($ppn['notifications'] ?? [])->contains('unread', true);
@endphp

<!-- START: Mobile Bottom Navigation Bar -->
<nav class="ppn-mobile-nav" aria-label="Mobile Navigation">
  <a href="{{ route('dashboard') }}"
    class="ppn-mobile-nav-item {{ request()->routeIs('dashboard') ? 'active' : '' }}">
    <i class="bi bi-grid-fill"></i>
    <span>Home</span>
  </a>

  <a href="{{ route('contacts.index') }}"
    class="ppn-mobile-nav-item {{ request()->routeIs('contacts.*') ? 'active' : '' }}">
    <i class="bi bi-people-fill"></i>
    <span>Contacts</span>
  </a>

  <button type="button" class="ppn-mobile-fab" data-bs-toggle="modal" data-bs-target="#mobileQuickAddModal"
    aria-label="Quick Add">
    <i class="bi bi-plus-lg"></i>
  </button>

  <a href="{{ route('reminders.index') }}"
    class="ppn-mobile-nav-item {{ request()->routeIs('reminders.*', 'reconnect.*', 'notifications.*') ? 'active' : '' }}">
    <span class="position-relative d-inline-flex">
      <i class="bi bi-bell-fill"></i>
      @if ($hasRemindersDue)
        <span class="ppn-mobile-dot" aria-hidden="true"></span>
      @endif
    </span>
    <span>Reminders</span>
  </a>

  <a href="{{ route('network.index') }}"
    class="ppn-mobile-nav-item {{ request()->routeIs('network.*') ? 'active' : '' }}">
    <i class="bi bi-diagram-3-fill"></i>
    <span>Network</span>
  </a>
</nav>
<!-- END: Mobile Bottom Navigation Bar -->
