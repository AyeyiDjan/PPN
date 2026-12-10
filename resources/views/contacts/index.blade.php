@extends('layouts.app')

@section('title', 'Contacts')

@section('content')
    @php
        $headerActionsHtml = '<div class="d-flex flex-wrap gap-2">'
            . '<button type="button" class="btn-custom btn-custom-primary" data-open-modal="#contactWizardModal" data-mode="create">'
            . '<i class="bi bi-person-plus-fill"></i> New Contact</button>'
            . '<button type="button" class="btn-custom btn-custom-light" data-open-modal="#importContactsModal">'
            . '<i class="bi bi-file-earmark-arrow-up"></i> Import</button>'
            . '<div class="dropdown">'
            . '<button type="button" id="contacts-export-btn" class="btn-custom btn-custom-light dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">'
            . '<i class="bi bi-file-earmark-arrow-down"></i> Export</button>'
            . '<ul class="dropdown-menu dropdown-menu-end shadow-sm border-light">'
            . '<li><button type="button" class="dropdown-item d-flex align-items-center gap-2" data-export-contacts="csv">'
            . '<i class="bi bi-filetype-csv text-forest"></i> Export as CSV (.csv)</button></li>'
            . '<li><button type="button" class="dropdown-item d-flex align-items-center gap-2" data-export-contacts="vcf">'
            . '<i class="bi bi-person-vcard text-forest"></i> Export as vCard (.vcf)</button></li>'
            . '</ul>'
            . '</div>'
            . '</div>';
    @endphp

    @include('partials.page-header', [
        'title' => 'Contacts',
        'subtitle' => 'Browse, filter, and manage everyone in your private network.',
        'breadcrumbs' => [
            ['label' => 'Home', 'url' => route('dashboard')],
            ['label' => 'Contacts', 'url' => null],
        ],
        'actionHtml' => $headerActionsHtml,
    ])

    <div id="contacts-page"
         data-contacts-endpoint="/api/v1/contacts"
         data-export-endpoint="/api/v1/contacts/export"
         data-circles-endpoint="/api/v1/circles"
         data-tags-endpoint="/api/v1/tags"
         data-default-avatar="{{ asset('assets/images/default-avatar.svg') }}"
         data-default-per-page="10">

        <div id="contacts-page-alert" class="alert d-none mb-4" role="alert"></div>

        <!-- Filters Card -->
        <div class="card border-light shadow-sm mb-4">
            <div class="card-body p-3 p-md-4">
                <div class="row g-3 align-items-end">
                    <div class="col-md-4">
                        <label for="contacts-search" class="form-label-custom">Search Contacts</label>
                        <input type="search" id="contacts-search" class="form-control-custom"
                            placeholder="Name, nickname, company, phone, email, city...">
                    </div>
                    <div class="col-sm-6 col-md-3">
                        <label for="contacts-circle-filter" class="form-label-custom">Circle</label>
                        <select id="contacts-circle-filter" class="form-select-custom">
                            <option value="">All Circles</option>
                        </select>
                    </div>
                    <div class="col-sm-6 col-md-2">
                        <label for="contacts-tag-filter" class="form-label-custom">Tag</label>
                        <select id="contacts-tag-filter" class="form-select-custom">
                            <option value="">All Tags</option>
                        </select>
                    </div>
                    <div class="col-sm-8 col-md-2">
                        <label for="contacts-sort" class="form-label-custom">Sort By</label>
                        <select id="contacts-sort" class="form-select-custom">
                            <option value="name_asc">Name (A–Z)</option>
                            <option value="name_desc">Name (Z–A)</option>
                            <option value="recent">Recently Added</option>
                            <option value="next_checkin">Next Check-In</option>
                        </select>
                    </div>
                    <div class="col-sm-4 col-md-1 text-md-end">
                        <span class="badge-table success" id="contacts-count">0</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Contacts Table -->
        <div class="table-card-custom">
            <div class="table-responsive">
                <table class="table-custom" id="contacts-table">
                    <thead>
                        <tr>
                            <th>Contact</th>
                            <th>Phone &amp; Email</th>
                            <th>Location</th>
                            <th>Circles</th>
                            <th>Tags</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="contacts-list">
                        <tr>
                            <td colspan="6" class="text-center text-muted-green small py-4">
                                Loading contacts...
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <div id="contacts-pagination" class="d-none" aria-label="Contacts pagination container"></div>
        </div>
    </div>
@endsection
