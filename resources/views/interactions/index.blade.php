@extends('layouts.app')

@section('title', 'Interaction Log')

@section('content')
    @php
        $headerActionsHtml = '<button type="button" class="btn-custom btn-custom-primary" data-open-modal="#interactionModal" data-mode="create">'
            . '<i class="bi bi-journal-plus"></i> Log Interaction</button>';
    @endphp

    @include('partials.page-header', [
        'title' => 'Interaction Log',
        'subtitle' => 'Chronological record of calls, meetings, favors, gift ideas, and life updates.',
        'breadcrumbs' => [
            ['label' => 'Home', 'url' => route('dashboard')],
            ['label' => 'Interaction Log', 'url' => null],
        ],
        'actionHtml' => $headerActionsHtml,
    ])

    <div id="interactions-page"
         data-interactions-endpoint="/api/v1/interactions"
         data-contacts-endpoint="/api/v1/contacts"
         data-default-avatar="{{ asset('assets/images/default-avatar.svg') }}"
         data-default-per-page="8">

        <div id="interactions-page-alert" class="alert d-none mb-4" role="alert"></div>

        <!-- Filters Card -->
        <div class="card ppn-filter-card-compact border-light shadow-sm">
            <div class="row g-3 align-items-end">
                    <div class="col-md-4">
                        <label for="interactions-search" class="form-label-custom">Search Interactions</label>
                        <input type="search" id="interactions-search" class="form-control-custom"
                            placeholder="Contact name, summary, notes, follow-up...">
                    </div>
                    <div class="col-sm-6 col-md-3">
                        <label for="interactions-contact-filter" class="form-label-custom">Contact</label>
                        <select id="interactions-contact-filter" class="form-select-custom" data-searchable-select data-search-placeholder="Search contacts...">
                            <option value="">All Contacts</option>
                        </select>
                    </div>
                    <div class="col-sm-6 col-md-2">
                        <label for="interactions-type-filter" class="form-label-custom">Type</label>
                        <select id="interactions-type-filter" class="form-select-custom">
                            <option value="">All Types</option>
                            @foreach (\App\Models\Interaction::TYPES as $interactionType)
                                <option value="{{ $interactionType }}">{{ $interactionType }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-sm-8 col-md-2">
                        <label for="interactions-sort" class="form-label-custom">Sort Order</label>
                        <select id="interactions-sort" class="form-select-custom">
                            <option value="latest">Newest First</option>
                            <option value="oldest">Oldest First</option>
                        </select>
                    </div>
                    <div class="col-sm-4 col-md-1 text-md-end">
                        <span class="badge-table success" id="interactions-count">0</span>
                    </div>
                </div>
        </div>

        <!-- Chronological Interactions Feed -->
        <div id="interactions-list" class="d-flex flex-column gap-2">
            <div class="card ppn-interaction-card text-center text-muted-green small">
                Loading interactions...
            </div>
        </div>

        <!-- Pagination -->
        <div id="interactions-pagination" class="card ppn-pagination-card border-light shadow-sm d-none" aria-label="Interactions pagination container"></div>
    </div>
@endsection
