@extends('layouts.app')

@section('title', $initialQuery ? 'Search: ' . $initialQuery : 'Global Search')

@section('content')
    @include('partials.page-header', [
        'title' => 'Global Search',
        'subtitle' => 'Instant search across people, notes & interactions, circles, tags, places, relationships, and custom details.',
        'breadcrumbs' => [
            ['label' => 'Home', 'url' => route('dashboard')],
            ['label' => 'Global Search', 'url' => null],
        ],
    ])

    <div id="global-search-page"
         data-search-endpoint="/api/v1/search"
         data-initial-query="{{ $initialQuery }}"
         data-initial-group="{{ $initialGroup ?: 'all' }}"
         data-default-avatar="{{ asset('assets/images/default-avatar.svg') }}">

        <div id="search-page-alert" class="alert d-none mb-4" role="alert"></div>

        <!-- Search Input & Category Tabs -->
        <div class="card border-light shadow-sm mb-4">
            <div class="card-body p-3 p-md-4">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                    <div class="input-group-custom flex-grow-1">
                        <span class="input-group-text-custom"><i class="bi bi-search"></i></span>
                        <input type="search" id="global-search-page-input" class="form-control-custom"
                            value="{{ $initialQuery }}"
                            placeholder="Search people, notes, interactions, circles, tags, places, relationships, custom details..."
                            autocomplete="off">
                        <button type="button" class="btn-custom btn-custom-light btn-custom-sm rounded-0"
                            id="global-search-page-clear" @if(!$initialQuery) hidden @endif aria-label="Clear search">
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </div>
                    <span class="badge-table success" id="search-total-badge">0 results</span>
                </div>

                <div class="ppn-chip-group" id="search-group-tabs" role="tablist" aria-label="Search Categories">
                    @php
                        $tabs = [
                            ['key' => 'all', 'label' => 'All', 'icon' => 'bi-grid'],
                            ['key' => 'people', 'label' => 'People', 'icon' => 'bi-people'],
                            ['key' => 'interactions', 'label' => 'Notes & Interactions', 'icon' => 'bi-journal-text'],
                            ['key' => 'circles', 'label' => 'Circles', 'icon' => 'bi-collection'],
                            ['key' => 'tags', 'label' => 'Tags', 'icon' => 'bi-tags'],
                            ['key' => 'places', 'label' => 'Places', 'icon' => 'bi-geo-alt'],
                            ['key' => 'relationships', 'label' => 'Relationships', 'icon' => 'bi-diagram-3'],
                            ['key' => 'attributes', 'label' => 'Custom Details', 'icon' => 'bi-card-list'],
                        ];
                        $activeGroup = in_array($initialGroup, array_column($tabs, 'key'), true) ? $initialGroup : 'all';
                    @endphp
                    @foreach ($tabs as $tab)
                        <button type="button"
                            class="ppn-chip {{ $activeGroup === $tab['key'] ? 'active' : '' }}"
                            data-search-group="{{ $tab['key'] }}"
                            data-group-label="{{ $tab['label'] }}"
                            aria-pressed="{{ $activeGroup === $tab['key'] ? 'true' : 'false' }}">
                            <i class="bi {{ $tab['icon'] }}"></i>
                            <span>{{ $tab['label'] }}</span>
                        </button>
                    @endforeach
                </div>
            </div>
        </div>

        <!-- Grouped Results Container -->
        <div id="search-results-container" class="d-flex flex-column gap-4">
            <div class="card border-light shadow-sm p-4 text-center text-muted-green small">
                Searching your network...
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/ppn-search.js') }}?v={{ filemtime(public_path('assets/js/ppn-search.js')) }}"></script>
@endpush
