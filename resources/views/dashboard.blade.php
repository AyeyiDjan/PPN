@extends('layouts.app')

@section('title', 'Home')

@section('content')
  <div id="dashboard-page" data-stats-endpoint="/api/v1/dashboard/stats">
    <!-- START: Dashboard Header Banner -->
    <div class="page-header">
      <div>
        <h1 class="page-title">Home Feed</h1>
        <p class="page-subtitle">Stay close to the people who matter across your personal and professional circles.</p>
      </div>
      <div class="d-flex align-items-center gap-2 flex-wrap">
        <button class="btn-date-picker" type="button" id="date-picker-trigger">
          <i class="bi bi-calendar4-event"></i>
          <span id="selected-date-range">Loading range...</span>
          <i class="bi bi-chevron-down ms-1"></i>
        </button>
        <button type="button" class="btn-custom btn-custom-light btn-custom-sm d-none" id="date-range-reset"
          title="Reset to last 30 days" aria-label="Reset date range">
          <i class="bi bi-arrow-counterclockwise"></i>
          <span>Reset</span>
        </button>
      </div>
    </div>
    <!-- END: Dashboard Header Banner -->

    <div id="dashboard-alert" class="alert alert-danger d-none mb-4" role="alert"></div>

    <!-- START: Main Layout Grid (2 Columns: Dashboard + Network Sidebar) -->
    <div class="row g-4">

      <!-- TOP AREA: Quick Info Stat Cards Row (Full Width) -->
      <div class="col-12">
        <div class="row g-4">
          <!-- Stat Card 1: Green Milestone Highlight Banner -->
          <div class="col-md-4">
            <div class="card alert-green-card">
              <div class="position-relative z-index-2">
                <span class="alert-green-badge" id="dashboard-highlight-badge">Today</span>
                <div class="alert-green-date" id="dashboard-highlight-date">—</div>
                <div class="alert-green-text" id="dashboard-highlight-text">Loading today's highlights...</div>
              </div>
              <a href="{{ route('reminders.index') }}" class="alert-green-link z-index-2" id="alert-link-statistics">
                <span id="dashboard-highlight-cta-label">View Reminders</span>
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
                  <span class="stat-label" id="dashboard-contacts-label">Total Contacts</span>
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
                <div class="stat-value" id="dashboard-contacts-value">—</div>
                <div class="trend-badge trend-up" id="dashboard-contacts-trend-badge">
                  <i class="bi bi-arrow-up-right" id="dashboard-contacts-trend-icon"></i>
                  <span id="dashboard-contacts-trend-text">Loading...</span>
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
                  <span class="stat-label" id="dashboard-reconnect-label">Reconnect Due</span>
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
                <div class="stat-value" id="dashboard-reconnect-value">—</div>
                <div class="trend-badge trend-down" id="dashboard-reconnect-trend-badge">
                  <i class="bi bi-clock-history" id="dashboard-reconnect-trend-icon"></i>
                  <span id="dashboard-reconnect-trend-text">Loading...</span>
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
                <h2 class="card-title" id="dashboard-activity-title">Relationship Activity</h2>
                <!-- Custom Static Legends -->
                <div class="d-flex gap-3 align-items-center">
                  <div class="chart-legend-item">
                    <span class="legend-dot bg-forest-medium"></span>
                    <span class="chart-legend-label" id="dashboard-activity-legend-a">Interactions</span>
                  </div>
                  <div class="chart-legend-item">
                    <span class="legend-dot bg-lime-accent"></span>
                    <span class="chart-legend-label" id="dashboard-activity-legend-b">Check-Ins &amp; Links</span>
                  </div>
                </div>
              </div>
              <div class="d-flex align-items-baseline gap-2 mb-3">
                <span class="stat-value-amount" id="dashboard-activity-headline">—</span>
                <span class="trend-badge trend-up fs-xs" id="dashboard-activity-trend">Loading...</span>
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
              <div class="transaction-list" id="dashboard-upcoming-list">
                <div class="text-muted-green small py-3 text-center">Loading upcoming items...</div>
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

              <div id="dashboard-circles-list">
                <div class="text-muted-green small py-3 text-center">Loading circles overview...</div>
              </div>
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
              <h2 class="card-title" id="dashboard-network-title">Network Breakdown</h2>
            </div>

            <div id="views-chart"></div>

            <!-- Custom Legends below the chart -->
            <div class="chart-legends-container" id="dashboard-network-legends">
              <div class="chart-legend-item">
                <span class="legend-dot bg-lime-accent"></span>
                <span class="text-muted-green">Professional</span>
              </div>
              <div class="chart-legend-item">
                <span class="legend-dot bg-forest-medium"></span>
                <span class="text-muted-green">Family</span>
              </div>
              <div class="chart-legend-item">
                <span class="legend-dot bg-brand-orange"></span>
                <span class="text-muted-green">Social</span>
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

            <h3 class="promo-title">Explore how your people connect.</h3>
            <p class="promo-desc">Trace shortest relationship paths and map family, work, and social links.</p>
            <a href="{{ route('network.index') }}" class="btn-promo text-decoration-none d-block" id="btn-promo-action">
              Open Network Map
            </a>
          </div>
        </div>
      </div>
      <!-- END: RIGHT AREA -->

    </div>
    <!-- END: Main Layout Grid -->
  </div>
@endsection
