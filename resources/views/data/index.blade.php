@extends('layouts.app')

@section('title', 'Import / Export')

@section('content')
    @php
        $headerActionsHtml = '<button type="button" class="btn-custom btn-custom-primary" data-open-modal="#importContactsModal" data-mode="create">'
            . '<i class="bi bi-file-earmark-arrow-up"></i> Import Contacts</button>';
    @endphp

    @include('partials.page-header', [
        'title' => 'Import / Export',
        'subtitle' => 'Bulk import from Excel, CSV, or Apple/Google vCard and select contacts to export anytime.',
        'breadcrumbs' => [
            ['label' => 'Home', 'url' => route('dashboard')],
            ['label' => 'Import / Export', 'url' => null],
        ],
        'actionHtml' => $headerActionsHtml,
    ])

    <div id="data-export-page"
         data-contacts-endpoint="/api/v1/contacts"
         data-export-endpoint="/api/v1/contacts/export"
         data-circles-endpoint="/api/v1/circles"
         data-tags-endpoint="/api/v1/tags"
         data-default-avatar="{{ asset('assets/images/default-avatar.svg') }}"
         data-default-per-page="10">

        <div id="data-page-alert" class="alert d-none mb-4" role="alert"></div>

        <!-- Import Card -->
        <div class="card border-light shadow-sm mb-4">
            <div class="card-body p-4 d-flex flex-wrap align-items-center justify-content-between gap-3">
                <div>
                    <div class="d-flex align-items-center gap-2 mb-1">
                        <span class="ppn-modal-icon bg-forest-light text-lime">
                            <i class="bi bi-file-earmark-arrow-up"></i>
                        </span>
                        <h5 class="mb-0">Bulk Import Contacts</h5>
                    </div>
                    <p class="text-muted-green small mb-0">
                        Download a pre-formatted template with your live circles and tags, or upload an .xlsx, .csv, or .vcf file.
                    </p>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <button type="button" class="btn-custom btn-custom-light btn-custom-sm"
                        data-data-template-url="/api/v1/contacts/import/template?format=xlsx">
                        <i class="bi bi-file-earmark-excel"></i> Download Excel Template (.xlsx)
                    </button>
                    <button type="button" class="btn-custom btn-custom-light btn-custom-sm"
                        data-data-template-url="/api/v1/contacts/import/template?format=csv">
                        <i class="bi bi-filetype-csv"></i> Download CSV Template (.csv)
                    </button>
                    <button type="button" class="btn-custom btn-custom-primary btn-custom-sm"
                        data-open-modal="#importContactsModal" data-mode="create">
                        <i class="bi bi-upload"></i> Import Contacts (.xlsx / .csv / .vcf)
                    </button>
                </div>
            </div>
        </div>

        <!-- Export Contacts Table Card -->
        <div class="table-card-custom">
            <!-- Header Controls -->
            <div class="table-header-control">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <h5 class="mb-0">Export Contacts</h5>
                    <span class="badge-table success" id="data-contacts-total">0</span>
                    <span class="badge-table pending d-none" id="data-selection-badge">0 selected</span>
                    <button type="button" class="btn-custom btn-custom-light btn-custom-sm d-none" id="data-clear-selection">
                        <i class="bi bi-x-lg"></i> Clear
                    </button>
                </div>

                <div class="d-flex flex-wrap align-items-center gap-2">
                    <button type="button" class="btn-custom btn-custom-primary btn-custom-sm" id="data-export-selected-csv" disabled>
                        <i class="bi bi-filetype-csv"></i> Export Selected CSV
                    </button>
                    <button type="button" class="btn-custom btn-custom-secondary btn-custom-sm" id="data-export-selected-vcf" disabled>
                        <i class="bi bi-person-vcard"></i> Export Selected vCard
                    </button>

                    <div class="dropdown">
                        <button type="button" class="btn-custom btn-custom-light btn-custom-sm dropdown-toggle"
                            id="data-export-all-btn" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="bi bi-file-earmark-arrow-down"></i> Export All
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm border-light" aria-labelledby="data-export-all-btn">
                            <li>
                                <a class="dropdown-item d-flex align-items-center gap-2"
                                    href="/api/v1/contacts/export?format=csv" data-export-all="csv">
                                    <i class="bi bi-filetype-csv text-forest"></i> Export All Matching as CSV (.csv)
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item d-flex align-items-center gap-2"
                                    href="/api/v1/contacts/export?format=vcf" data-export-all="vcf">
                                    <i class="bi bi-person-vcard text-forest"></i> Export All Matching as vCard (.vcf)
                                </a>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>

            <!-- Filter Row -->
            <div class="ppn-export-filters">
                <div class="row g-2 align-items-end">
                    <div class="col-md-5">
                        <label for="data-contacts-search" class="form-label-custom">Search Contacts</label>
                        <div class="table-search-box mw-100">
                            <i class="bi bi-search table-search-icon"></i>
                            <input type="search" id="data-contacts-search" class="table-search-input"
                                placeholder="Name, nickname, company, phone, email, city...">
                        </div>
                    </div>
                    <div class="col-sm-4 col-md-3">
                        <label for="data-circle-filter" class="form-label-custom">Circle</label>
                        <select id="data-circle-filter" class="form-select-custom">
                            <option value="">All Circles</option>
                        </select>
                    </div>
                    <div class="col-sm-4 col-md-2">
                        <label for="data-tag-filter" class="form-label-custom">Tag</label>
                        <select id="data-tag-filter" class="form-select-custom">
                            <option value="">All Tags</option>
                        </select>
                    </div>
                    <div class="col-sm-4 col-md-2">
                        <label for="data-sort-filter" class="form-label-custom">Sort By</label>
                        <select id="data-sort-filter" class="form-select-custom">
                            <option value="name_asc">Name (A–Z)</option>
                            <option value="name_desc">Name (Z–A)</option>
                            <option value="recent">Recently Added</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- Responsive Table Wrapper -->
            <div class="table-responsive">
                <table class="table-custom" id="data-export-table">
                    <thead>
                        <tr>
                            <th class="ppn-export-checkbox-col">
                                <input type="checkbox" class="form-check-input-custom" id="data-select-page-checkbox"
                                    aria-label="Select all contacts across all pages"
                                    title="Select all matching contacts across all pages">
                            </th>
                            <th>Contact</th>
                            <th>Phone &amp; Email</th>
                            <th>Circles</th>
                            <th>Tags</th>
                            <th>Location</th>
                        </tr>
                    </thead>
                    <tbody id="data-contacts-tbody">
                        <tr>
                            <td colspan="6" class="text-center text-muted-green small py-4">
                                Loading contacts...
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Footer Pagination -->
            <div id="data-contacts-pagination" class="d-none" aria-label="Export contacts pagination"></div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/ppn-data-export.js') }}?v={{ filemtime(public_path('assets/js/ppn-data-export.js')) }}"></script>
@endpush
