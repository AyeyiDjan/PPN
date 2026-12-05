<!-- START: Footer Component -->
<footer class="footer-custom">
  <div class="footer-left">
    <span class="footer-logo">
      <i class="bi {{ $ppn['icon'] }}"></i> {{ $ppn['name'] }}
    </span>
    <span class="footer-separator">|</span>
    <span class="footer-copy">&copy; {{ date('Y') }} Private Personal Network</span>
  </div>
  <div class="footer-right">
    <ul class="footer-links">
      <li><a href="{{ route('dashboard') }}" class="footer-link">Home</a></li>
      <li><a href="{{ route('contacts.index') }}" class="footer-link">Contacts</a></li>
      <li><a href="{{ route('reminders.index') }}" class="footer-link">Reminders</a></li>
      <li><a href="{{ route('settings.index') }}" class="footer-link">Private <span class="status-dot"></span></a></li>
    </ul>
  </div>
</footer>
<!-- END: Footer Component -->
