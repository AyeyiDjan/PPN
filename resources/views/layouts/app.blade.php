<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <meta name="robots" content="noindex, nofollow">
  <title>@yield('title', 'Home') - {{ $ppn['name'] }}</title>

  <!-- SEO Optimization -->
  <meta name="description" content="@yield('description', $ppn['name'] . ' — Private Personal CRM & Network')">
  <meta name="author" content="200ok Studios">

  <!-- Favicon -->
  <link rel="icon" type="image/png" href="{{ asset('assets/images/favicon.ico') }}">

  <!-- Local Third-Party Libraries (100% Offline Compatible) -->
  <link rel="stylesheet" href="{{ asset('assets/libs/bootstrap/css/bootstrap.min.css') }}">
  <link rel="stylesheet" href="{{ asset('assets/libs/bootstrap-icons/bootstrap-icons.css') }}">
  <link rel="stylesheet" href="{{ asset('assets/libs/apexcharts/apexcharts.css') }}">
  <link rel="stylesheet" href="{{ asset('assets/libs/flatpickr/flatpickr.min.css') }}">

  <!-- Main Design System & Custom Stylesheet -->
  <link rel="stylesheet" href="{{ asset('assets/css/main.css') }}?v={{ filemtime(public_path('assets/css/main.css')) }}">

  @stack('styles')
</head>

<body>

  @include('partials.sidebar')

  <!-- ==========================================
         START: Main Content Area
         ========================================== -->
  <div class="main-wrapper">

    @include('partials.navbar')

    @include('partials.flash-alerts')

    @yield('content')

    @include('partials.footer')

  </div>
  <!-- ==========================================
         END: Main Content Area
         ========================================== -->

  @include('partials.mobile-nav')
  @include('partials.mobile-quick-add-modal')
  @include('partials.confirm-delete-modal')
  @include('partials.modals.all')

  <!-- Local Third-Party Libraries Script dependencies -->
  <script src="{{ asset('assets/libs/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
  <script src="{{ asset('assets/libs/apexcharts/apexcharts.min.js') }}"></script>
  <script src="{{ asset('assets/libs/flatpickr/flatpickr.min.js') }}"></script>

  <!-- Local dashboard interactions controller -->
  <script src="{{ asset('assets/js/ppn-api-client.js') }}?v={{ filemtime(public_path('assets/js/ppn-api-client.js')) }}"></script>
  <script src="{{ asset('assets/js/dashboard.js') }}?v={{ filemtime(public_path('assets/js/dashboard.js')) }}"></script>
  <script src="{{ asset('assets/js/ppn-shell.js') }}?v={{ filemtime(public_path('assets/js/ppn-shell.js')) }}"></script>
  <script src="{{ asset('assets/js/ppn-searchable-select.js') }}?v={{ filemtime(public_path('assets/js/ppn-searchable-select.js')) }}"></script>
  <script src="{{ asset('assets/js/ppn-forms.js') }}?v={{ filemtime(public_path('assets/js/ppn-forms.js')) }}"></script>
  <script src="{{ asset('assets/js/ppn-circles-tags.js') }}?v={{ filemtime(public_path('assets/js/ppn-circles-tags.js')) }}"></script>
  <script src="{{ asset('assets/js/ppn-contacts.js') }}?v={{ filemtime(public_path('assets/js/ppn-contacts.js')) }}"></script>
  <script src="{{ asset('assets/js/ppn-interactions.js') }}?v={{ filemtime(public_path('assets/js/ppn-interactions.js')) }}"></script>
  <script src="{{ asset('assets/js/ppn-reminders.js') }}?v={{ filemtime(public_path('assets/js/ppn-reminders.js')) }}"></script>
  <script src="{{ asset('assets/js/ppn-reconnect.js') }}?v={{ filemtime(public_path('assets/js/ppn-reconnect.js')) }}"></script>
  <script src="{{ asset('assets/js/ppn-relationships.js') }}?v={{ filemtime(public_path('assets/js/ppn-relationships.js')) }}"></script>

  @stack('scripts')
</body>

</html>
