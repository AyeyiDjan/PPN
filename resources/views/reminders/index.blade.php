@extends('layouts.app')

@section('title', 'Reminders')

@section('content')
    @php
        $headerActionsHtml = '<div class="d-flex flex-wrap gap-2">'
            . '<button type="button" id="reminders-export-ics" class="btn-custom btn-custom-light">'
            . '<i class="bi bi-calendar2-week"></i> Export Calendar (.ics)</button>'
            . '<button type="button" class="btn-custom btn-custom-primary" data-open-modal="#reminderModal" data-mode="create">'
            . '<i class="bi bi-alarm"></i> Add Reminder</button>'
            . '</div>';
    @endphp

    @include('partials.page-header', [
        'title' => 'Reminders',
        'subtitle' => 'Birthdays, anniversaries, interaction follow-ups, and custom milestones on your calendar.',
        'breadcrumbs' => [
            ['label' => 'Home', 'url' => route('dashboard')],
            ['label' => 'Reminders', 'url' => null],
        ],
        'actionHtml' => $headerActionsHtml,
    ])

    <div id="reminders-page"
         data-reminders-endpoint="/api/v1/reminders"
         data-interactions-endpoint="/api/v1/interactions"
         data-ics-endpoint="/api/v1/reminders/calendar.ics"
         data-default-avatar="{{ asset('assets/images/default-avatar.svg') }}"
         data-default-per-page="8">

        <div id="reminders-page-alert" class="alert d-none mb-4" role="alert"></div>

        <!-- Summary KPI Row -->
        <div class="row g-3 mb-3">
            <div class="col-6 col-lg-3">
                <div class="card ppn-kpi-card h-100">
                    <div class="stat-label mb-1">Overdue</div>
                    <div class="stat-value mb-0" id="reminders-kpi-overdue">—</div>
                    <div class="text-muted-green fs-xs mt-1">Needs attention</div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="card ppn-kpi-card h-100">
                    <div class="stat-label mb-1">Due Today</div>
                    <div class="stat-value mb-0" id="reminders-kpi-today">—</div>
                    <div class="text-muted-green fs-xs mt-1">Happening today</div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="card ppn-kpi-card h-100">
                    <div class="stat-label mb-1">This Week</div>
                    <div class="stat-value mb-0" id="reminders-kpi-week">—</div>
                    <div class="text-muted-green fs-xs mt-1">Next 7 days</div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="card ppn-kpi-card h-100">
                    <div class="stat-label mb-1">Upcoming (30d)</div>
                    <div class="stat-value mb-0" id="reminders-kpi-upcoming">—</div>
                    <div class="text-muted-green fs-xs mt-1">Milestones &amp; follow-ups</div>
                </div>
            </div>
        </div>

        <!-- View Tabs & Filters Card -->
        <div class="card ppn-filter-card-compact border-light shadow-sm">
                <div class="ppn-chip-group mb-3" id="reminders-view-tabs" role="tablist" aria-label="Reminder Views">
                    <button type="button" class="ppn-chip active" data-reminder-view="upcoming" aria-pressed="true">
                        <i class="bi bi-calendar-event"></i>
                        <span>Upcoming</span>
                    </button>
                    <button type="button" class="ppn-chip" data-reminder-view="overdue" aria-pressed="false">
                        <i class="bi bi-exclamation-circle"></i>
                        <span>Overdue</span>
                        <span class="ppn-notif-circle is-overdue d-none" id="reminders-tab-overdue-badge" aria-label="Overdue reminders count"></span>
                    </button>
                    <button type="button" class="ppn-chip" data-reminder-view="week" aria-pressed="false">
                        <i class="bi bi-clock"></i>
                        <span>Today &amp; This Week</span>
                        <span class="ppn-notif-circle is-upcoming d-none" id="reminders-tab-week-badge" aria-label="Reminders in next 7 days count"></span>
                    </button>
                    <button type="button" class="ppn-chip" data-reminder-view="completed" aria-pressed="false">
                        <i class="bi bi-check2-circle"></i>
                        <span>Completed</span>
                    </button>
                    <button type="button" class="ppn-chip" data-reminder-view="all" aria-pressed="false">
                        <i class="bi bi-list-ul"></i>
                        <span>All</span>
                    </button>
                </div>

                <div class="row g-3 align-items-end">
                    <div class="col-md-5">
                        <label for="reminders-search" class="form-label-custom">Search Reminders</label>
                        <input type="search" id="reminders-search" class="form-control-custom"
                            placeholder="Person, title, notes, circle...">
                    </div>
                    <div class="col-sm-6 col-md-3">
                        <label for="reminders-type-filter" class="form-label-custom">Type</label>
                        <select id="reminders-type-filter" class="form-select-custom">
                            <option value="">All Types</option>
                            @foreach (\App\Models\Reminder::TYPES as $reminderType)
                                <option value="{{ $reminderType }}">{{ $reminderType }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-sm-6 col-md-3">
                        <label for="reminders-source-filter" class="form-label-custom">Source</label>
                        <select id="reminders-source-filter" class="form-select-custom">
                            <option value="">All Sources</option>
                            <option value="reminder">Custom Reminders</option>
                            <option value="contact_dates">Birthdays &amp; Anniversaries</option>
                            <option value="followup">Interaction Follow-Ups</option>
                        </select>
                    </div>
                    <div class="col-md-1 text-md-end">
                        <span class="badge-table success" id="reminders-count">0</span>
                    </div>
                </div>
        </div>

        <!-- Unified Reminders Feed -->
        <div id="reminders-list" class="d-flex flex-column gap-2">
            <div class="card ppn-interaction-card text-center text-muted-green small">
                Loading reminders...
            </div>
        </div>

        <!-- Pagination -->
        <div id="reminders-pagination" class="card ppn-pagination-card border-light shadow-sm d-none" aria-label="Reminders pagination container"></div>
    </div>
@endsection
