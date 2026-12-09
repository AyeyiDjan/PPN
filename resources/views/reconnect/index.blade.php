@extends('layouts.app')

@section('title', 'Reconnect Queue')

@section('content')
    @php
        $headerActionsHtml = '<div class="d-flex flex-wrap gap-2">'
            . '<button type="button" id="reconnect-send-weekly-digest" class="btn-custom btn-custom-light">'
            . '<i class="bi bi-envelope"></i> Send Weekly Digest</button>'
            . '<button type="button" class="btn-custom btn-custom-primary" data-open-modal="#checkinModal" data-mode="create">'
            . '<i class="bi bi-check2-circle"></i> Log Check-In</button>'
            . '</div>';
    @endphp

    @include('partials.page-header', [
        'title' => 'Reconnect Queue',
        'subtitle' => 'Contacts overdue or upcoming for a check-in based on your Keep-in-Touch cadence rules.',
        'breadcrumbs' => [
            ['label' => 'Home', 'url' => route('dashboard')],
            ['label' => 'Reconnect Queue', 'url' => null],
        ],
        'actionHtml' => $headerActionsHtml,
    ])

    <div id="reconnect-page"
         data-reconnect-endpoint="/api/v1/reconnect"
         data-circles-endpoint="/api/v1/circles"
         data-default-avatar="{{ asset('assets/images/default-avatar.svg') }}"
         data-default-per-page="8">

        <div id="reconnect-page-alert" class="alert d-none mb-4" role="alert"></div>

        <!-- Summary KPI Row -->
        <div class="row g-3 mb-3">
            <div class="col-6 col-lg-3">
                <div class="card ppn-kpi-card h-100">
                    <div class="stat-label mb-1">Due Now</div>
                    <div class="stat-value mb-0" id="reconnect-kpi-total-due">—</div>
                    <div class="text-muted-green fs-xs mt-1">Overdue + due this week</div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="card ppn-kpi-card h-100">
                    <div class="stat-label mb-1">Overdue</div>
                    <div class="stat-value mb-0" id="reconnect-kpi-overdue">—</div>
                    <div class="text-muted-green fs-xs mt-1">Past cadence date</div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="card ppn-kpi-card h-100">
                    <div class="stat-label mb-1">Upcoming (7d)</div>
                    <div class="stat-value mb-0" id="reconnect-kpi-week">—</div>
                    <div class="text-muted-green fs-xs mt-1">Next 7 days</div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="card ppn-kpi-card h-100">
                    <div class="stat-label mb-1">Snoozed</div>
                    <div class="stat-value mb-0" id="reconnect-kpi-snoozed">—</div>
                    <div class="text-muted-green fs-xs mt-1">Postponed reminders</div>
                </div>
            </div>
        </div>

        <!-- Queue Tabs & Filters Card -->
        <div class="card ppn-filter-card-compact border-light shadow-sm">
                <div class="ppn-chip-group mb-3" id="reconnect-status-tabs" role="tablist" aria-label="Reconnect Queue Status">
                    <button type="button" class="ppn-chip active" data-reconnect-status="due" aria-pressed="true">
                        <i class="bi bi-arrow-repeat"></i>
                        <span>Due Now</span>
                    </button>
                    <button type="button" class="ppn-chip" data-reconnect-status="overdue" aria-pressed="false">
                        <i class="bi bi-exclamation-circle"></i>
                        <span>Overdue</span>
                        <span class="ppn-notif-circle is-overdue d-none" id="reconnect-tab-overdue-badge" aria-label="Overdue check-ins count"></span>
                    </button>
                    <button type="button" class="ppn-chip" data-reconnect-status="upcoming" aria-pressed="false">
                        <i class="bi bi-calendar-week"></i>
                        <span>Upcoming (Next 7d)</span>
                        <span class="ppn-notif-circle is-upcoming d-none" id="reconnect-tab-upcoming-badge" aria-label="Upcoming check-ins in next 7 days count"></span>
                    </button>
                    <button type="button" class="ppn-chip" data-reconnect-status="snoozed" aria-pressed="false">
                        <i class="bi bi-clock-history"></i>
                        <span>Snoozed</span>
                    </button>
                    <button type="button" class="ppn-chip" data-reconnect-status="all_active" aria-pressed="false">
                        <i class="bi bi-people"></i>
                        <span>All Active</span>
                    </button>
                    <button type="button" class="ppn-chip" data-reconnect-status="paused" aria-pressed="false">
                        <i class="bi bi-pause-circle"></i>
                        <span>Paused</span>
                    </button>
                    <button type="button" class="ppn-chip" data-reconnect-status="recent_checkins" aria-pressed="false">
                        <i class="bi bi-check2-circle"></i>
                        <span>Recent Check-Ins</span>
                    </button>
                </div>

                <div class="row g-3 align-items-end">
                    <div class="col-md-5">
                        <label for="reconnect-search" class="form-label-custom">Search Queue</label>
                        <input type="search" id="reconnect-search" class="form-control-custom"
                            placeholder="Contact name, company, circle, location...">
                    </div>
                    <div class="col-sm-6 col-md-3">
                        <label for="reconnect-circle-filter" class="form-label-custom">Circle</label>
                        <select id="reconnect-circle-filter" class="form-select-custom">
                            <option value="">All Circles</option>
                        </select>
                    </div>
                    <div class="col-sm-6 col-md-3">
                        <label for="reconnect-sort" class="form-label-custom">Sort By</label>
                        <select id="reconnect-sort" class="form-select-custom">
                            <option value="urgency">Most Urgent</option>
                            <option value="name_asc">Name (A–Z)</option>
                            <option value="last_contacted">Least Recently Contacted</option>
                        </select>
                    </div>
                    <div class="col-md-1 text-md-end">
                        <span class="badge-table success" id="reconnect-count">0</span>
                    </div>
                </div>
        </div>

        <!-- Reconnect Queue List -->
        <div id="reconnect-list" class="d-flex flex-column gap-2">
            <div class="card ppn-interaction-card text-center text-muted-green small">
                Loading reconnect queue...
            </div>
        </div>

        <!-- Pagination -->
        <div id="reconnect-pagination" class="card ppn-pagination-card border-light shadow-sm d-none" aria-label="Reconnect queue pagination container"></div>
    </div>
@endsection
