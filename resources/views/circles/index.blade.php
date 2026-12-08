@extends('layouts.app')

@section('title', 'Circles & Tags')

@section('content')
    @include('partials.page-header', [
        'title' => 'Circles & Tags',
        'subtitle' => 'Group contacts into circles with check-in cadences and label them across circles with tags.',
        'breadcrumbs' => [
            ['label' => 'Home', 'url' => route('dashboard')],
            ['label' => 'Circles & Tags', 'url' => null],
        ],
    ])

    <div id="circles-page"
         data-circles-endpoint="/api/v1/circles"
         data-tags-endpoint="/api/v1/tags"
         data-circles-per-page="6"
         data-tags-per-page="8">
        <div id="circles-tags-alert" class="alert d-none mb-4" role="alert"></div>

        <div class="row g-4">
            <!-- Circles Column -->
            <div class="col-lg-7">
                <div class="card border-light shadow-sm h-100">
                    <div class="card-body p-4 d-flex flex-column">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                            <div>
                                <div class="d-flex align-items-center gap-2">
                                    <h5 class="mb-0">Circles</h5>
                                    <span class="badge-table success" id="circles-count">0</span>
                                </div>
                                <p class="text-muted-green small mb-0 mt-1">
                                    Relationship rings with optional Keep-in-Touch check-in cadences.
                                </p>
                            </div>
                            <button type="button" class="btn-custom btn-custom-primary btn-custom-sm"
                                data-open-modal="#circleModal" data-mode="create">
                                <i class="bi bi-plus-lg"></i> New Circle
                            </button>
                        </div>

                        <div class="mb-3">
                            <input type="search" id="circles-search" class="form-control-custom"
                                placeholder="Filter circles by name or description..." aria-label="Search circles">
                        </div>

                        <div id="circles-list" class="d-flex flex-column gap-3 flex-grow-1">
                            <div class="text-muted-green small py-4 text-center">Loading circles...</div>
                        </div>

                        <div id="circles-pagination" class="d-none mt-3" aria-label="Circles pagination container"></div>
                    </div>
                </div>
            </div>

            <!-- Tags Column -->
            <div class="col-lg-5">
                <div class="card border-light shadow-sm h-100">
                    <div class="card-body p-4 d-flex flex-column">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                            <div>
                                <div class="d-flex align-items-center gap-2">
                                    <h5 class="mb-0">Tags</h5>
                                    <span class="badge-table" id="tags-count">0</span>
                                </div>
                                <p class="text-muted-green small mb-0 mt-1">
                                    Cross-cutting attributes (e.g. Investor, Mentor, Lagos).
                                </p>
                            </div>
                            <button type="button" class="btn-custom btn-custom-secondary btn-custom-sm"
                                data-open-modal="#tagModal" data-mode="create">
                                <i class="bi bi-plus-lg"></i> New Tag
                            </button>
                        </div>

                        <div class="mb-3">
                            <input type="search" id="tags-search" class="form-control-custom"
                                placeholder="Filter tags by name or description..." aria-label="Search tags">
                        </div>

                        <div id="tags-list" class="d-flex flex-column gap-2 flex-grow-1">
                            <div class="text-muted-green small py-4 text-center">Loading tags...</div>
                        </div>

                        <div id="tags-pagination" class="d-none mt-3" aria-label="Tags pagination container"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
