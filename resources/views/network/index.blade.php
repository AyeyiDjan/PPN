@extends('layouts.app')

@section('title', 'Network Map')

@section('content')
    @php
        $circles = $networkPayload['circles'] ?? [];
        $contacts = collect($networkPayload['contacts'] ?? [])->keyBy('id');
        $relationships = $networkPayload['relationships'] ?? [];
        $ownerLinks = $networkPayload['owner_links'] ?? [];
        $owner = $networkPayload['owner'] ?? [];
        $relationshipTypes = $networkPayload['relationship_types'] ?? [];
        $catalogLabels = collect($relationshipTypes)->pluck('forward_label')->map(fn ($l) => mb_strtolower((string) $l))->all();
        $totalLinksCount = count($relationships) + count($ownerLinks);

        // Compute direct connection degree per contact (including owner links) for the overview panel
        $degreeMap = [];
        foreach ($contacts as $id => $c) {
            $degreeMap[$id] = 0;
        }
        foreach ($relationships as $rel) {
            if (isset($degreeMap[$rel['from']])) {
                $degreeMap[$rel['from']]++;
            }
            if (isset($degreeMap[$rel['to']])) {
                $degreeMap[$rel['to']]++;
            }
        }
        foreach ($ownerLinks as $ol) {
            if (isset($degreeMap[$ol['contact_id']])) {
                $degreeMap[$ol['contact_id']]++;
            }
        }
        arsort($degreeMap);
        $topHubId = array_key_first($degreeMap);
        $topHubContact = $topHubId ? ($contacts[$topHubId] ?? null) : null;
        $topConnectedIds = array_slice(array_keys($degreeMap), 0, 5);

        $circleCounts = [];
        foreach ($circles as $circle) {
            $circleName = $circle['name'];
            $circleCounts[$circleName] = $contacts->filter(function ($c) use ($circleName) {
                $memberCircles = $c['circles'] ?? (!empty($c['circle']) ? [$c['circle']] : []);

                return in_array($circleName, $memberCircles, true);
            })->count();
        }

        $tableRows = [];
        foreach ($ownerLinks as $ol) {
            $personB = $contacts[$ol['contact_id']] ?? null;
            if (!$personB) {
                continue;
            }
            $tableRows[] = [
                'edge_id' => $ol['id'],
                'relationship_id' => $ol['relationship_id'] ?? null,
                'from_id' => 'owner',
                'to_id' => $ol['contact_id'],
                'from_name' => 'You (' . ($owner['name'] ?? 'Owner') . ')',
                'from_sub' => 'Network Owner',
                'from_avatar' => $owner['avatar'] ?? asset('assets/images/default-avatar.svg'),
                'to_name' => $personB['name'],
                'to_sub' => $personB['circle'] ?: 'Contact',
                'to_avatar' => $personB['avatar'],
                'category' => $ol['category'],
                'label' => $ol['label'],
                'reciprocal' => $ol['reciprocal'] ?? $ol['label'],
                'note' => $ol['note'] ?? '',
            ];
        }
        foreach ($relationships as $rel) {
            $personA = $contacts[$rel['from']] ?? null;
            $personB = $contacts[$rel['to']] ?? null;
            if (!$personA || !$personB) {
                continue;
            }
            $tableRows[] = [
                'edge_id' => 'rel-' . $rel['id'],
                'relationship_id' => $rel['id'],
                'from_id' => $rel['from'],
                'to_id' => $rel['to'],
                'from_name' => $personA['name'],
                'from_sub' => $personA['circle'] ?: 'Contact',
                'from_avatar' => $personA['avatar'],
                'to_name' => $personB['name'],
                'to_sub' => $personB['circle'] ?: 'Contact',
                'to_avatar' => $personB['avatar'],
                'category' => $rel['category'],
                'label' => $rel['label'],
                'reciprocal' => $rel['reciprocal'] ?? $rel['label'],
                'note' => $rel['note'] ?? '',
            ];
        }

        $headerActions = '<div class="d-flex flex-wrap gap-2">'
            . '<button type="button" class="btn-custom btn-custom-primary" data-open-modal="#relationshipModal" data-mode="create">'
            . '<i class="bi bi-plus-lg"></i> Link Relationship</button>'
            . '<button type="button" class="btn-custom btn-custom-light" data-open-modal="#relationshipTypeModal" data-mode="create">'
            . '<i class="bi bi-arrow-left-right"></i> Custom Types</button>'
            . '</div>';
    @endphp

    @include('partials.page-header', [
        'title' => 'Network Map',
        'subtitle' => 'Explore how contacts connect to you and to one another.',
        'actionHtml' => $headerActions,
    ])

    <div id="network-page-alert" class="alert d-none mb-4" role="alert"></div>

    <!-- START: View Tabs (Interactive Map vs Relationships Table) -->
    <div class="ppn-tabs mb-4" role="tablist" aria-label="Network Map Views">
        <button type="button" class="ppn-tab-link active" id="tab-network-map"
            data-bs-toggle="tab" data-bs-target="#pane-network-map"
            role="tab" aria-controls="pane-network-map" aria-selected="true">
            <i class="bi bi-diagram-3-fill"></i>
            <span>Interactive Map</span>
        </button>
        <button type="button" class="ppn-tab-link" id="tab-network-table"
            data-bs-toggle="tab" data-bs-target="#pane-network-table"
            role="tab" aria-controls="pane-network-table" aria-selected="false">
            <i class="bi bi-table"></i>
            <span>Relationships Table</span>
            <span class="badge-table pending ms-1" id="network-table-count">{{ $totalLinksCount }}</span>
        </button>
    </div>

    <div class="tab-content">
        <!-- TAB 1: Interactive Map (Pathfinder + Node Canvas + Inspector) -->
        <div class="tab-pane fade show active" id="pane-network-map" role="tabpanel" aria-labelledby="tab-network-map">

    <!-- START: Connection Pathfinder Card -->
    <div class="card border-light shadow-sm p-4 mb-4">
        <div class="card-header mb-3">
            <div>
                <h2 class="card-title mb-0">Connection Pathfinder</h2>
                <p class="text-muted-green small mb-0">"How are they connected?" — highlight the shortest relationship chain between any two people.</p>
            </div>
        </div>

        <div class="row g-2 align-items-end">
            <div class="col-12 col-md-4">
                <label for="pathfinder-from" class="form-label-custom">From</label>
                <select id="pathfinder-from" class="form-select-custom" data-searchable-select data-search-placeholder="Search person...">
                    <option value="owner" selected>You ({{ $owner['name'] ?? 'Owner' }})</option>
                    @foreach ($contacts as $person)
                        <option value="{{ $person['id'] }}">{{ $person['name'] }}{{ !empty($person['circle']) ? ' (' . $person['circle'] . ')' : '' }}</option>
                    @endforeach
                </select>
            </div>

            <div class="col-auto d-flex align-items-center justify-content-center">
                <button type="button" class="btn-table-action" id="pathfinder-swap" title="Swap endpoints" aria-label="Swap endpoints">
                    <i class="bi bi-arrow-left-right"></i>
                </button>
            </div>

            <div class="col-12 col-md-4">
                <label for="pathfinder-to" class="form-label-custom">To</label>
                <select id="pathfinder-to" class="form-select-custom" data-searchable-select data-search-placeholder="Search person...">
                    <option value="owner">You ({{ $owner['name'] ?? 'Owner' }})</option>
                    @foreach ($contacts as $person)
                        <option value="{{ $person['id'] }}" @selected($loop->first)>{{ $person['name'] }}{{ !empty($person['circle']) ? ' (' . $person['circle'] . ')' : '' }}</option>
                    @endforeach
                </select>
            </div>

            <div class="col-12 col-md d-flex flex-wrap gap-2">
                <button type="button" class="btn-custom btn-custom-primary" id="pathfinder-run">
                    <i class="bi bi-signpost-split"></i> Find Connection
                </button>
                <button type="button" class="btn-custom btn-custom-light" id="pathfinder-clear" hidden>
                    <i class="bi bi-x-lg"></i> Clear
                </button>
            </div>
        </div>

        <div id="pathfinder-result" class="mt-3" hidden></div>
    </div>
    <!-- END: Connection Pathfinder Card -->

    <!-- START: Main Split Layout (Interactive Canvas + Inspector) -->
    <div class="row g-4 mb-4">

        <!-- LEFT: Interactive Node Canvas -->
        <div class="col-12 col-lg-8">
            <div class="card border-light shadow-sm p-3 p-md-4 h-100 mb-0">
                <!-- Toolbar -->
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <div style="min-width: 240px; flex: 1 1 240px; max-width: 320px;">
                        <select id="network-node-search" class="form-select-custom" data-searchable-select
                            data-placeholder="Jump to a person on map..."
                            data-search-placeholder="Search person on map..."
                            aria-label="Jump to a person on map">
                            <option value="">Jump to a person on map...</option>
                            <option value="owner">You ({{ $owner['name'] ?? 'Owner' }})</option>
                            @foreach ($contacts as $person)
                                <option value="{{ $person['id'] }}">{{ $person['name'] }}{{ !empty($person['circle']) ? ' (' . $person['circle'] . ')' : '' }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <select id="network-category-filter" class="form-select-custom form-control-custom-sm" style="width: auto;" aria-label="Filter by relationship category">
                            <option value="all" selected>All Categories</option>
                            <option value="Family">Family</option>
                            <option value="Professional">Professional</option>
                            <option value="Social">Social</option>
                            <option value="Custom">Custom</option>
                        </select>

                        <div class="form-switch-custom mb-0 me-1">
                            <input class="form-switch-input-custom" type="checkbox" id="network-toggle-owner" checked>
                            <label class="form-switch-label small" for="network-toggle-owner">Show Me</label>
                        </div>

                        <div class="d-flex align-items-center gap-1">
                            <button type="button" class="btn-table-action" id="network-zoom-in" title="Zoom in" aria-label="Zoom in">
                                <i class="bi bi-zoom-in"></i>
                            </button>
                            <button type="button" class="btn-table-action" id="network-zoom-out" title="Zoom out" aria-label="Zoom out">
                                <i class="bi bi-zoom-out"></i>
                            </button>
                            <button type="button" class="btn-table-action" id="network-fit" title="Fit map to view" aria-label="Fit map to view">
                                <i class="bi bi-fullscreen-exit"></i>
                            </button>
                            <button type="button" class="btn-table-action" id="network-toggle-physics" title="Pause auto-layout" aria-label="Pause auto-layout">
                                <i class="bi bi-pause-fill"></i>
                            </button>
                            <button type="button" class="btn-table-action" id="network-fullscreen" title="Expand canvas" aria-label="Expand canvas">
                                <i class="bi bi-arrows-fullscreen"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Circle Filter Chips -->
                <div class="ppn-chip-group mb-3" id="network-circle-filters">
                    <button type="button" class="ppn-chip active" data-circle-filter="all">
                        <span>All Circles</span>
                        <span class="text-lime fw-bold">{{ $contacts->count() }}</span>
                    </button>
                    @foreach ($circles as $circle)
                        <button type="button" class="ppn-chip" data-circle-filter="{{ $circle['name'] }}">
                            <span class="legend-dot" style="background-color: {{ $circle['color'] }};"></span>
                            <span>{{ $circle['name'] }}</span>
                            <span class="text-muted-green">{{ $circleCounts[$circle['name']] ?? 0 }}</span>
                        </button>
                    @endforeach
                </div>

                <!-- Graph Canvas Stage -->
                <div class="ppn-network-stage" id="network-stage">
                    <div id="ppn-network-canvas" class="ppn-network-canvas" aria-label="Interactive Contact Network Map"></div>

                    <!-- Floating Legend Pill -->
                    <div class="ppn-network-overlay ppn-network-legend d-none d-sm-flex flex-wrap align-items-center gap-3" id="network-legend">
                        @foreach ($circles as $circle)
                            <div class="chart-legend-item">
                                <span class="legend-dot" style="background-color: {{ $circle['color'] }};"></span>
                                <span class="text-muted-green small">{{ $circle['name'] }}</span>
                            </div>
                        @endforeach
                        <div class="chart-legend-item">
                            <span class="legend-dot bg-lime-accent"></span>
                            <span class="text-main small fw-semibold">Active Path</span>
                        </div>
                    </div>

                    <!-- Floating Stats Pill -->
                    <div class="ppn-network-overlay ppn-network-stats" id="network-stats-badge">
                        <i class="bi bi-diagram-3 text-muted-green me-1"></i>
                        <span>{{ $contacts->count() + 1 }} nodes · {{ $totalLinksCount }} links</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- RIGHT: Inspector Side Panel -->
        <div class="col-12 col-lg-4">
            <div class="card border-light shadow-sm p-4 h-100 mb-0">

                <!-- 1. Default Overview View -->
                <div id="inspector-default-view">
                    <div class="card alert-green-card ppn-network-compact-banner mb-3">
                        <div class="position-relative z-index-2">
                            <span class="alert-green-badge">Network Overview</span>
                            <div class="alert-green-text mt-2 mb-1" id="network-overview-summary">
                                {{ $contacts->count() }} {{ \Illuminate\Support\Str::plural('contact', $contacts->count()) }} connected across {{ $totalLinksCount }} {{ \Illuminate\Support\Str::plural('link', $totalLinksCount) }}
                            </div>
                            <div class="alert-green-date mb-0" id="network-overview-top">
                                @if ($topHubContact && ($degreeMap[$topHubId] ?? 0) > 0)
                                    Top connector: {{ $topHubContact['name'] }} ({{ $degreeMap[$topHubId] }} {{ \Illuminate\Support\Str::plural('connection', $degreeMap[$topHubId]) }})
                                @else
                                    Link two people to map your first connection.
                                @endif
                            </div>
                        </div>
                        <svg class="alert-green-bg-shape" viewBox="0 0 100 100" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <g transform="translate(50,50)">
                                <rect x="-6" y="-45" width="12" height="90" rx="6" ry="6" fill="#B4F105" />
                                <rect x="-6" y="-45" width="12" height="90" rx="6" ry="6" fill="#B4F105" transform="rotate(60)" />
                                <rect x="-6" y="-45" width="12" height="90" rx="6" ry="6" fill="#B4F105" transform="rotate(120)" />
                            </g>
                        </svg>
                    </div>

                    <p class="text-muted-green small mb-3">
                        Click any person node to inspect their connections, or click a link line to view relationship details. Drag nodes to rearrange.
                    </p>

                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <h6 class="fw-bold mb-0">Most Connected</h6>
                        <span class="text-muted-green small">Click to focus</span>
                    </div>

                    <div class="transaction-list" id="network-most-connected-list">
                        @forelse ($topConnectedIds as $personId)
                            @php
                                $person = $contacts[$personId] ?? null;
                                $subMeta = $person ? collect([$person['circle'] ?? '', $person['location'] ?? ''])->filter()->implode(' · ') : '';
                            @endphp
                            @if ($person)
                                <button type="button" class="transaction-item border-0 w-100 text-start"
                                    data-focus-node="{{ $person['id'] }}">
                                    <div class="d-flex align-items-center min-w-0">
                                        <img src="{{ $person['avatar'] }}" alt="{{ $person['name'] }}"
                                            class="table-user-avatar me-3" onerror="this.src='{{ asset('assets/images/default-avatar.svg') }}'">
                                        <div class="transaction-info">
                                            <div class="transaction-name">{{ $person['name'] }}</div>
                                            <div class="transaction-date">{{ $subMeta ?: 'Contact' }}</div>
                                        </div>
                                    </div>
                                    <span class="badge-table success ms-2">{{ $degreeMap[$personId] }} links</span>
                                </button>
                            @endif
                        @empty
                            <div class="text-muted-green small py-2">
                                No contacts in your network yet.
                            </div>
                        @endforelse
                    </div>
                </div>

                <!-- 2. Selected Contact Node View -->
                <div id="inspector-node-view" hidden>
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <span class="badge-table success" id="inspector-node-badge">Contact</span>
                        <button type="button" class="btn-table-action" id="inspector-close" title="Back to overview" aria-label="Back to overview">
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </div>

                    <div class="d-flex align-items-center gap-3 mb-3">
                        <img src="{{ asset('assets/images/default-avatar.svg') }}" alt="Selected contact"
                            class="ppn-inspector-avatar" id="inspector-node-avatar">
                        <div class="min-w-0">
                            <h5 class="fw-bold mb-0 text-truncate" id="inspector-node-name">Contact Name</h5>
                            <div class="text-muted-green small text-truncate" id="inspector-node-role">Role</div>
                            <div class="text-muted-green small" id="inspector-node-location">Location</div>
                        </div>
                    </div>

                    <div class="ppn-chip-group mb-3" id="inspector-node-circles"></div>

                    <!-- One-Tap Browser Actions -->
                    <div class="d-flex flex-wrap gap-2 mb-3" id="inspector-one-tap">
                        <a href="#" class="btn-custom btn-custom-light btn-custom-sm" id="inspector-call-btn">
                            <i class="bi bi-telephone"></i> Call
                        </a>
                        <a href="#" target="_blank" rel="noopener" class="btn-custom btn-custom-light btn-custom-sm" id="inspector-wa-btn">
                            <i class="bi bi-whatsapp"></i> WhatsApp
                        </a>
                        <a href="#" class="btn-custom btn-custom-light btn-custom-sm" id="inspector-email-btn">
                            <i class="bi bi-envelope"></i> Email
                        </a>
                        <a href="#" class="btn-custom btn-custom-light btn-custom-sm" id="inspector-edit-btn">
                            <i class="bi bi-pencil"></i> Edit
                        </a>
                    </div>

                    <!-- Graph Actions -->
                    <div class="d-flex flex-wrap gap-2 mb-4">
                        <button type="button" class="btn-custom btn-custom-primary btn-custom-sm" id="inspector-link-btn"
                            data-open-modal="#relationshipModal" data-mode="create">
                            <i class="bi bi-diagram-3"></i> Link Relationship
                        </button>
                        <button type="button" class="btn-custom btn-custom-secondary btn-custom-sm" id="inspector-path-btn">
                            <i class="bi bi-signpost-split"></i> Find Path From Here
                        </button>
                    </div>

                    <h6 class="fw-bold mb-2">Direct Connections (<span id="inspector-connections-count">0</span>)</h6>
                    <div class="transaction-list" id="inspector-connections-list"></div>
                </div>

                <!-- 3. Selected Relationship Edge View -->
                <div id="inspector-edge-view" hidden>
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <span class="badge-table pending" id="inspector-edge-category">Category</span>
                        <button type="button" class="btn-table-action" id="inspector-edge-close" title="Back to overview" aria-label="Back to overview">
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </div>

                    <div class="ppn-repeater-card mb-3">
                        <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                            <button type="button" class="btn-custom btn-custom-light btn-custom-sm" id="inspector-edge-from-btn">
                                Contact A
                            </button>
                            <i class="bi bi-arrow-left-right text-muted-green"></i>
                            <button type="button" class="btn-custom btn-custom-light btn-custom-sm" id="inspector-edge-to-btn">
                                Contact B
                            </button>
                        </div>
                        <div class="small text-muted-green" id="inspector-edge-summary"></div>
                    </div>

                    <div class="mb-3">
                        <div class="form-label-custom mb-1">Context Note</div>
                        <p class="text-muted-green small mb-0" id="inspector-edge-note"></p>
                    </div>

                    <div class="d-flex flex-wrap gap-2" id="inspector-edge-actions">
                        <button type="button" class="btn-custom btn-custom-secondary btn-custom-sm" id="inspector-edge-edit"
                            data-open-modal="#relationshipModal" data-mode="edit">
                            <i class="bi bi-pencil"></i> Edit Link
                        </button>
                        <button type="button" class="btn-custom btn-custom-outline-danger btn-custom-sm" id="inspector-edge-delete"
                            data-confirm-delete
                            data-api-delete-kind="relationship"
                            data-confirm-title="Remove Relationship"
                            data-confirm-message="Remove this relationship link between both contacts?"
                            data-confirm-action="#">
                            <i class="bi bi-trash"></i> Remove
                        </button>
                    </div>
                </div>

            </div>
        </div>
    </div>
    <!-- END: Main Split Layout -->

        </div>
        <!-- END TAB 1: Interactive Map -->

        <!-- TAB 2: Relationships Table -->
        <div class="tab-pane fade" id="pane-network-table" role="tabpanel" aria-labelledby="tab-network-table">

    <!-- START: Relationships Directory Card -->
    <div class="table-card-custom">
        <div class="table-header-control">
            <div class="table-search-box">
                <i class="bi bi-search table-search-icon"></i>
                <input type="text" id="rel-table-search" class="table-search-input"
                    placeholder="Filter relationships by name, label, category, or note...">
            </div>
            <div class="table-filter-group">
                <button type="button" class="btn-custom btn-custom-primary btn-custom-sm"
                    data-open-modal="#relationshipModal" data-mode="create">
                    <i class="bi bi-plus-lg"></i> Link Relationship
                </button>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table-custom" id="relationships-table">
                <thead>
                    <tr>
                        <th>Contact A</th>
                        <th>Relationship</th>
                        <th>Contact B</th>
                        <th>Category</th>
                        <th>Context Note</th>
                        <th class="text-center">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($tableRows as $row)
                        @php
                            $badgeClass = match ($row['category']) {
                                'Family' => 'success',
                                'Professional' => 'pending',
                                'Social' => 'success',
                                default => 'pending',
                            };
                            $isCatalogMatch = in_array(mb_strtolower((string) $row['label']), $catalogLabels, true);
                            $relEditFields = [
                                'relationship_id' => $row['relationship_id'],
                                'contact_a_id' => $row['from_id'],
                                'contact_b_id' => $row['to_id'],
                                'relationship_type' => $isCatalogMatch ? $row['label'] : '__custom__',
                                'custom_forward_label' => $isCatalogMatch ? '' : $row['label'],
                                'custom_reciprocal_label' => $isCatalogMatch ? '' : $row['reciprocal'],
                                'notes' => $row['note'],
                            ];
                        @endphp
                        <tr data-rel-row>
                            <td>
                                <div class="table-user-cell">
                                    <img src="{{ $row['from_avatar'] }}" alt="{{ $row['from_name'] }}"
                                        class="table-user-avatar" onerror="this.src='{{ asset('assets/images/default-avatar.svg') }}'">
                                    <div>
                                        <div class="table-user-name">{{ $row['from_name'] }}</div>
                                        <div class="table-user-sub">{{ $row['from_sub'] }}</div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div class="fw-semibold text-main">{{ $row['label'] }}</div>
                                @if ($row['reciprocal'] !== $row['label'])
                                    <div class="text-muted-green small">Reciprocal: {{ $row['reciprocal'] }}</div>
                                @endif
                            </td>
                            <td>
                                <div class="table-user-cell">
                                    <img src="{{ $row['to_avatar'] }}" alt="{{ $row['to_name'] }}"
                                        class="table-user-avatar" onerror="this.src='{{ asset('assets/images/default-avatar.svg') }}'">
                                    <div>
                                        <div class="table-user-name">{{ $row['to_name'] }}</div>
                                        <div class="table-user-sub">{{ $row['to_sub'] }}</div>
                                    </div>
                                </div>
                            </td>
                            <td><span class="badge-table {{ $badgeClass }}">{{ $row['category'] }}</span></td>
                            <td class="text-muted-green small">{{ $row['note'] }}</td>
                            <td>
                                <div class="d-flex justify-content-center gap-1">
                                    <button type="button" class="table-btn-action" data-focus-edge="{{ $row['edge_id'] }}"
                                        title="Focus on Network Map" aria-label="Focus on Network Map">
                                        <i class="bi bi-crosshair"></i>
                                    </button>
                                    <button type="button" class="table-btn-action"
                                        title="Edit relationship" aria-label="Edit relationship"
                                        data-open-modal="#relationshipModal"
                                        data-mode="edit"
                                        data-fields='@json($relEditFields)'>
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    <button type="button" class="table-btn-action delete"
                                        title="Remove relationship" aria-label="Remove relationship"
                                        data-confirm-delete
                                        data-confirm-title="Remove Relationship"
                                        data-confirm-message="Remove the {{ $row['label'] }} link between {{ $row['from_name'] }} and {{ $row['to_name'] }}?"
                                        data-confirm-action="#"
                                        data-api-delete-url="/api/v1/relationships/{{ $row['relationship_id'] }}"
                                        data-api-delete-kind="relationship">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center text-muted-green py-4">
                                No relationships recorded yet. Click "Link Relationship" to connect two people.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <!-- END: Relationships Directory Card -->

        </div>
        <!-- END TAB 2: Relationships Table -->
    </div>
    <!-- END: View Tabs -->
@endsection

@push('scripts')
    <script id="ppn-network-data" type="application/json">@json($networkPayload)</script>
    <script src="{{ asset('assets/libs/vis-network/vis-network.min.js') }}"></script>
    <script src="{{ asset('assets/js/ppn-network.js') }}?v={{ filemtime(public_path('assets/js/ppn-network.js')) }}"></script>
@endpush
