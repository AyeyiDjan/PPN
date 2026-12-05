@extends('layouts.app')

@section('title', 'Home')

@section('content')
    @php
      $dash = $ppn['dashboard'] ?? [];
      $highlight = $dash['highlight'] ?? [];
      $contactsStat = $dash['contacts_stat'] ?? [];
      $reconnectStat = $dash['reconnect_stat'] ?? [];
      $activityChart = $dash['activity_chart'] ?? [];
      $upcomingItems = $dash['upcoming_items'] ?? [];
      $circlesOverview = $dash['circles_overview'] ?? [];
      $networkDonut = $dash['network_donut'] ?? [];
      $promo = $dash['promo'] ?? [];

      $dashboardChartPayload = [
          'dateRangeDefault' => $dash['date_range_default'] ?? ['2026-11-05', '2026-12-05'],
          'contactsSparkline' => [
              'name' => $contactsStat['label'] ?? 'Total Contacts',
              'data' => $contactsStat['sparkline'] ?? [112, 115, 118, 121, 124, 126, 129, 132, 134, 136, 141, 148],
              'unit' => 'contacts',
          ],
          'reconnectSparkline' => [
              'name' => $reconnectStat['label'] ?? 'Reconnect Due',
              'data' => $reconnectStat['sparkline'] ?? [9, 8, 10, 7, 6, 8, 6, 5, 7, 6, 4, 5],
              'unit' => 'due',
          ],
          'activityChart' => [
              'categories' => $activityChart['categories'] ?? ['May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
              'seriesAName' => $activityChart['series_a_name'] ?? 'Interactions',
              'seriesA' => $activityChart['series_a'] ?? [22, 28, 25, 34, 30, 38, 33, 42],
              'seriesBName' => $activityChart['series_b_name'] ?? 'Check-Ins & Links',
              'seriesB' => $activityChart['series_b'] ?? [14, 18, 16, 23, 20, 26, 22, 31],
          ],
          'networkDonut' => [
              'labels' => $networkDonut['labels'] ?? ['Professional', 'Family', 'Social'],
              'series' => $networkDonut['series'] ?? [47, 31, 22],
              'counts' => $networkDonut['counts'] ?? [30, 20, 14],
              'totalLabel' => $networkDonut['total_label'] ?? 'Total Links',
              'totalValue' => $networkDonut['total_value'] ?? '64',
          ],
      ];
    @endphp

    <!-- START: Dashboard Header Banner -->
    <div class="page-header">
      <div>
        <h1 class="page-title">Home Feed</h1>
        <p class="page-subtitle">Stay close to the people who matter across your personal and professional circles.</p>
      </div>
      <button class="btn-date-picker" type="button" id="date-picker-trigger">
        <i class="bi bi-calendar4-event"></i>
        <span id="selected-date-range">{{ $dash['date_range_label'] ?? 'November 5, 2026 - December 5, 2026' }}</span>
        <i class="bi bi-chevron-down ms-1"></i>
      </button>
    </div>
    <!-- END: Dashboard Header Banner -->

    <!-- START: Main Layout Grid (2 Columns: Dashboard + Network Sidebar) -->
    <div class="row g-4">

      <!-- TOP AREA: Quick Info Stat Cards Row (Full Width) -->
      <div class="col-12">
        <div class="row g-4">
          <!-- Stat Card 1: Green Milestone Highlight Banner -->
          <div class="col-md-4">
            <div class="card alert-green-card">
              <div class="position-relative z-index-2">
                <span class="alert-green-badge">{{ $highlight['badge'] ?? 'Today' }}</span>
                <div class="alert-green-date">{{ $highlight['date'] ?? 'Dec 5th 2026' }}</div>
                <div class="alert-green-text">{{ $highlight['text'] ?? 'Adaeze Okafor turns 34 today — 4 more milestones this week' }}</div>
              </div>
              <a href="{{ route($highlight['route'] ?? 'reminders.index') }}" class="alert-green-link z-index-2" id="alert-link-statistics">
                <span>{{ $highlight['cta_label'] ?? 'View Reminders' }}</span>
                <i class="bi bi-arrow-right"></i>
              </a>

              <!-- Inline SVG geometric decoration (Lime green 6-pointed star/asterisk with rounded caps) -->
              <svg class="alert-green-bg-shape" viewBox="0 0 100 100" fill="none" xmlns="http://www.w3.org/2000/svg">
                <g transform="translate(50,50)">
                  <rect x="-6" y="-45" width="12" height="90" rx="6" ry="6" fill="#B4F105" />
                  <rect x="-6" y="-45" width="12" height="90" rx="6" ry="6" fill="#B4F105" transform="rotate(60)" />
                  <rect x="-6" y="-45" width="12" height="90" rx="6" ry="6" fill="#B4F105" transform="rotate(120)" />
                </g>
              </svg>
            </div>
          </div>

          <!-- Stat Card 2: Total Contacts -->
          <div class="col-md-4">
            <div class="card card-stat d-flex flex-column justify-content-between">
              <div>
                <div class="card-header">
                  <span class="stat-label">{{ $contactsStat['label'] ?? 'Total Contacts' }}</span>
                  <div class="dropdown">
                    <button class="card-more-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false"
                      aria-label="More Options" id="btn-more-income">
                      <i class="bi bi-three-dots"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end dropdown-menu-custom">
                      <li><a class="dropdown-item" href="#" data-open-modal="#contactWizardModal" data-mode="create"><i class="bi bi-person-plus"></i> Add Contact</a></li>
                      <li><a class="dropdown-item" href="#" data-open-modal="#importContactsModal" data-mode="create"><i class="bi bi-file-earmark-arrow-up"></i> Import Contacts</a></li>
                      <li>
                        <hr class="dropdown-divider">
                      </li>
                      <li><a class="dropdown-item" href="{{ route('contacts.index') }}"><i class="bi bi-people"></i> Browse All Contacts</a></li>
                    </ul>
                  </div>
                </div>
                <div class="stat-value">{{ $contactsStat['value'] ?? 148 }}</div>
                <div class="trend-badge trend-up">
                  <i class="bi bi-arrow-up-right"></i>
                  <span>{{ $contactsStat['trend'] ?? '+12 added this month' }}</span>
                </div>
              </div>
              <div class="sparkline-container sparkline-card-footer">
                <div id="income-sparkline"></div>
              </div>
            </div>
          </div>

          <!-- Stat Card 3: Reconnect Due -->
          <div class="col-md-4">
            <div class="card card-stat d-flex flex-column justify-content-between">
              <div>
                <div class="card-header">
                  <span class="stat-label">{{ $reconnectStat['label'] ?? 'Reconnect Due' }}</span>
                  <div class="dropdown">
                    <button class="card-more-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false"
                      aria-label="More Options" id="btn-more-return">
                      <i class="bi bi-three-dots"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end dropdown-menu-custom">
                      <li><a class="dropdown-item" href="#" data-open-modal="#checkinModal" data-mode="create"><i class="bi bi-check2-circle"></i> Log Check-In</a></li>
                      <li><a class="dropdown-item" href="{{ route('reconnect.index') }}"><i class="bi bi-arrow-repeat"></i> Reconnect Queue</a></li>
                      <li>
                        <hr class="dropdown-divider">
                      </li>
                      <li><a class="dropdown-item" href="{{ route('reminders.index') }}"><i class="bi bi-bell"></i> View Reminders</a></li>
                    </ul>
                  </div>
                </div>
                <div class="stat-value">{{ $reconnectStat['value'] ?? 5 }}</div>
                <div class="trend-badge trend-down">
                  <i class="bi bi-clock-history"></i>
                  <span>{{ $reconnectStat['trend'] ?? '2 overdue · 3 due this week' }}</span>
                </div>
              </div>
              <div class="sparkline-container sparkline-card-footer">
                <div id="return-sparkline"></div>
              </div>
            </div>
          </div>
        </div>
      </div>
      <!-- END: TOP AREA -->

      <!-- LEFT AREA: Primary Network Activity, Upcoming Feed & Circles Overview -->
      <div class="col-xl-9 col-lg-8">

        <!-- START: Details Area -->
        <div class="row g-4">
          <!-- Column: Relationship Activity Chart -->
          <div class="col-12">
            <div class="card mb-0">
              <div class="card-header mb-2">
                <h2 class="card-title">{{ $activityChart['title'] ?? 'Relationship Activity' }}</h2>
                <!-- Custom Static Legends -->
                <div class="d-flex gap-3 align-items-center">
                  <div class="chart-legend-item">
                    <span class="legend-dot bg-forest-medium"></span>
                    <span class="chart-legend-label">{{ $activityChart['series_a_name'] ?? 'Interactions' }}</span>
                  </div>
                  <div class="chart-legend-item">
                    <span class="legend-dot bg-lime-accent"></span>
                    <span class="chart-legend-label">{{ $activityChart['series_b_name'] ?? 'Check-Ins & Links' }}</span>
                  </div>
                </div>
              </div>
              <div class="d-flex align-items-baseline gap-2 mb-3">
                <span class="stat-value-amount">{{ $activityChart['headline'] ?? '214 Interactions' }}</span>
                <span class="trend-badge trend-up fs-xs">{{ $activityChart['trend'] ?? '+24% from last month' }}</span>
              </div>
              <div id="revenue-chart"></div>
            </div>
          </div>

          <!-- Column: Upcoming & Due Feed -->
          <div class="col-md-7 d-flex flex-column">
            <div class="card h-100 flex-grow-1">
              <div class="card-header">
                <h2 class="card-title">Upcoming &amp; Due</h2>
                <div class="dropdown">
                  <button class="card-more-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false"
                    aria-label="More Options" id="btn-more-transaction">
                    <i class="bi bi-three-dots"></i>
                  </button>
                  <ul class="dropdown-menu dropdown-menu-end dropdown-menu-custom">
                    <li><a class="dropdown-item" href="#" data-open-modal="#reminderModal" data-mode="create"><i class="bi bi-alarm"></i> Add Reminder</a></li>
                    <li><a class="dropdown-item" href="#" data-open-modal="#interactionModal" data-mode="create"><i class="bi bi-journal-plus"></i> Log Interaction</a></li>
                    <li>
                      <hr class="dropdown-divider">
                    </li>
                    <li><a class="dropdown-item" href="{{ route('reminders.index') }}"><i class="bi bi-bell"></i> View Reminders</a></li>
                    <li><a class="dropdown-item" href="{{ route('reconnect.index') }}"><i class="bi bi-arrow-repeat"></i> Open Reconnect Queue</a></li>
                  </ul>
                </div>
              </div>

              <!-- Upcoming Milestones & Reconnect Items -->
              <div class="transaction-list">
                @foreach ($upcomingItems as $item)
                  @if (!empty($item['modal']))
                    <a href="#" class="transaction-item text-decoration-none" data-open-modal="{{ $item['modal'] }}" data-mode="create">
                  @else
                    <a href="{{ route($item['route'] ?? 'reminders.index') }}" class="transaction-item text-decoration-none">
                  @endif
                      <div class="transaction-icon bg-forest-light text-lime">
                        <i class="bi {{ $item['icon'] ?? 'bi-bell-fill' }}"></i>
                      </div>
                      <div class="transaction-info">
                        <div class="transaction-name">{{ $item['title'] }}</div>
                        <div class="transaction-date">{{ $item['subtitle'] }}</div>
                      </div>
                      <div class="transaction-amount {{ $item['badge_class'] ?? 'text-main' }}">{{ $item['badge'] }}</div>
                    </a>
                @endforeach
              </div>

            </div>
          </div>

          <!-- Column: Circles Overview Progress -->
          <div class="col-md-5 d-flex flex-column">
            <div class="card h-100 flex-grow-1">
              <div class="card-header">
                <h2 class="card-title">Circles Overview</h2>
                <div class="dropdown">
                  <button class="card-more-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false"
                    aria-label="More Options" id="btn-more-products">
                    <i class="bi bi-three-dots"></i>
                  </button>
                  <ul class="dropdown-menu dropdown-menu-end dropdown-menu-custom">
                    <li><a class="dropdown-item" href="#" data-open-modal="#circleModal" data-mode="create"><i class="bi bi-plus-lg"></i> New Circle</a></li>
                    <li><a class="dropdown-item" href="{{ route('circles.index') }}"><i class="bi bi-gear"></i> Manage Circles &amp; Tags</a></li>
                  </ul>
                </div>
              </div>

              @foreach ($circlesOverview as $bar)
                <div class="progress-container">
                  <div class="progress-label-row">
                    <span class="progress-label">{{ $bar['label'] }}</span>
                    <span class="progress-value">{{ $bar['value'] }}</span>
                  </div>
                  <div class="progress" role="progressbar" aria-label="{{ $bar['label'] }}" aria-valuenow="{{ $bar['percent'] }}"
                    aria-valuemin="0" aria-valuemax="100">
                    <div class="progress-bar {{ $bar['bar_class'] }}" style="width: {{ $bar['percent'] }}%"></div>
                  </div>
                </div>
              @endforeach
            </div>

          </div>
        </div>
        <!-- END: Details Area -->

      </div>

      <!-- RIGHT AREA: Network Breakdown & Pathfinder CTA -->
      <div class="col-xl-3 col-lg-4">
        <div class="right-panel-wrapper d-flex flex-column gap-4 h-100">

          <!-- Network Breakdown Donut Chart card -->
          <div class="card flex-grow-1 d-flex flex-column justify-content-between mb-0">
            <div class="card-header mb-1">
              <h2 class="card-title">{{ $networkDonut['title'] ?? 'Network Breakdown' }}</h2>
            </div>

            <div id="views-chart"></div>

            <!-- Custom Legends below the chart -->
            <div class="chart-legends-container">
              <div class="chart-legend-item">
                <span class="legend-dot bg-lime-accent"></span>
                <span class="text-muted-green">{{ $networkDonut['labels'][0] ?? 'Professional' }}</span>
              </div>
              <div class="chart-legend-item">
                <span class="legend-dot bg-forest-medium"></span>
                <span class="text-muted-green">{{ $networkDonut['labels'][1] ?? 'Family' }}</span>
              </div>
              <div class="chart-legend-item">
                <span class="legend-dot bg-brand-orange"></span>
                <span class="text-muted-green">{{ $networkDonut['labels'][2] ?? 'Social' }}</span>
              </div>
            </div>
          </div>

          <!-- Network Pathfinder CTA banner -->
          <div class="promo-banner-card">
            <!-- Inline SVG geometric decoration (Lime green 6-pointed star/asterisk with rounded caps) -->
            <svg class="promo-banner-bg-shape" viewBox="0 0 100 100" fill="none" xmlns="http://www.w3.org/2000/svg">
              <g transform="translate(50,50)">
                <rect x="-6" y="-45" width="12" height="90" rx="6" ry="6" fill="#B4F105" />
                <rect x="-6" y="-45" width="12" height="90" rx="6" ry="6" fill="#B4F105" transform="rotate(60)" />
                <rect x="-6" y="-45" width="12" height="90" rx="6" ry="6" fill="#B4F105" transform="rotate(120)" />
              </g>
            </svg>

            <h3 class="promo-title">{{ $promo['title'] ?? 'Explore how your people connect.' }}</h3>
            <p class="promo-desc">{{ $promo['desc'] ?? 'Trace shortest relationship paths and map family, work, and social links.' }}</p>
            <a href="{{ route($promo['route'] ?? 'network.index') }}" class="btn-promo text-decoration-none d-block" id="btn-promo-action">
              {{ $promo['cta_label'] ?? 'Open Network Map' }}
            </a>
          </div>
        </div>
      </div>
      <!-- END: RIGHT AREA -->

    </div>
    <!-- END: Main Layout Grid -->

    <script id="ppn-dashboard-data" type="application/json">@json($dashboardChartPayload)</script>
@endsection
