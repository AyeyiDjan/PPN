/* ========================================================================
   Private Personal Network - Interactive Network Map & Pathfinder
   ======================================================================== */

document.addEventListener('DOMContentLoaded', function () {
    const dataEl = document.querySelector('#ppn-network-data');
    const canvasEl = document.querySelector('#ppn-network-canvas');
    if (!dataEl || !canvasEl || typeof vis === 'undefined') return;

    let payload = {};
    try {
        payload = JSON.parse(dataEl.textContent || '{}');
    } catch (e) {
        return;
    }

    const owner = payload.owner || { id: 'owner', name: 'You', avatar: '' };
    const circles = payload.circles || [];
    const contacts = payload.contacts || [];
    const relationships = payload.relationships || [];
    const ownerLinks = payload.owner_links || [];

    const circleColorMap = {};
    circles.forEach(function (c) {
        circleColorMap[c.name] = c.color || '#072F1F';
    });

    const categoryColorMap = {
        Family: '#072F1F',
        Professional: '#22C55E',
        Social: '#F97316',
        Custom: '#6C7E75'
    };

    const contactById = {};
    contacts.forEach(function (c) {
        contactById[String(c.id)] = c;
    });

    function getPersonMeta(id) {
        const key = String(id);
        if (key === 'owner') {
            return {
                id: 'owner',
                isOwner: true,
                name: owner.name || 'You',
                nickname: 'Owner',
                role: 'Your Private Network Hub',
                location: 'Account Owner',
                circle: 'Owner',
                circles: ['Owner'],
                avatar: owner.avatar,
                phone: '',
                whatsapp: '',
                email: owner.email || '',
                edit_url: owner.settings_url || '#'
            };
        }
        return contactById[key] || null;
    }

    // Build master node and edge descriptors
    const masterNodes = [
        {
            id: 'owner',
            label: (owner.first_name || 'You') + ' (Me)',
            isOwner: true,
            circles: ['__owner__'],
            shape: 'circularImage',
            image: owner.avatar,
            brokenImage: owner.avatar,
            size: 34,
            borderWidth: 4,
            borderWidthSelected: 6,
            color: {
                border: '#B4F105',
                background: '#051C12',
                highlight: { border: '#B4F105', background: '#051C12' },
                hover: { border: '#B4F105', background: '#051C12' }
            },
            font: {
                face: 'Plus Jakarta Sans, sans-serif',
                size: 13,
                bold: true,
                color: '#0B130F',
                strokeWidth: 4,
                strokeColor: '#FFFFFF'
            }
        }
    ];

    contacts.forEach(function (c) {
        const borderColor = circleColorMap[c.circle] || '#072F1F';
        masterNodes.push({
            id: String(c.id),
            label: c.name,
            isOwner: false,
            circles: c.circles || [c.circle],
            shape: 'circularImage',
            image: c.avatar,
            brokenImage: owner.avatar,
            size: 26,
            borderWidth: 3,
            borderWidthSelected: 5,
            color: {
                border: borderColor,
                background: '#FFFFFF',
                highlight: { border: '#B4F105', background: '#FFFFFF' },
                hover: { border: '#072F1F', background: '#FFFFFF' }
            },
            font: {
                face: 'Plus Jakarta Sans, sans-serif',
                size: 12,
                color: '#0B130F',
                strokeWidth: 3,
                strokeColor: '#FFFFFF'
            }
        });
    });

    const masterEdges = [];
    relationships.forEach(function (r) {
        const color = categoryColorMap[r.category] || '#6C7E75';
        masterEdges.push({
            id: 'rel-' + r.id,
            rawId: r.id,
            isOwnerEdge: false,
            from: String(r.from),
            to: String(r.to),
            label: r.label,
            reciprocal: r.reciprocal || r.label,
            category: r.category,
            note: r.note || '',
            baseColor: color,
            color: {
                color: color,
                highlight: '#B4F105',
                hover: '#051C12',
                opacity: 0.78
            },
            width: 2,
            font: {
                face: 'Plus Jakarta Sans, sans-serif',
                size: 10,
                color: '#6C7E75',
                strokeWidth: 3,
                strokeColor: '#FFFFFF',
                align: 'middle'
            },
            smooth: {
                type: 'dynamic'
            }
        });
    });

    ownerLinks.forEach(function (ol) {
        const color = categoryColorMap[ol.category] || '#072F1F';
        masterEdges.push({
            id: String(ol.id),
            rawId: null,
            isOwnerEdge: true,
            from: 'owner',
            to: String(ol.contact_id),
            label: ol.label,
            reciprocal: ol.reciprocal || ol.label,
            category: ol.category,
            note: ol.note || '',
            baseColor: color,
            dashes: [5, 4],
            color: {
                color: color,
                highlight: '#B4F105',
                hover: '#051C12',
                opacity: 0.65
            },
            width: 1.8,
            font: {
                face: 'Plus Jakarta Sans, sans-serif',
                size: 10,
                color: '#6C7E75',
                strokeWidth: 3,
                strokeColor: '#FFFFFF',
                align: 'middle'
            },
            smooth: {
                type: 'dynamic'
            }
        });
    });

    const nodesDataset = new vis.DataSet(masterNodes);
    const edgesDataset = new vis.DataSet(masterEdges);

    const networkOptions = {
        interaction: {
            hover: true,
            tooltipDelay: 150,
            navigationButtons: false,
            keyboard: false
        },
        physics: {
            enabled: true,
            solver: 'forceAtlas2Based',
            forceAtlas2Based: {
                gravitationalConstant: -58,
                centralGravity: 0.012,
                springLength: 145,
                springConstant: 0.06,
                damping: 0.45,
                avoidOverlap: 0.6
            },
            stabilization: {
                enabled: true,
                iterations: 180,
                updateInterval: 25
            }
        },
        layout: {
            improvedLayout: true
        }
    };

    const network = new vis.Network(canvasEl, { nodes: nodesDataset, edges: edgesDataset }, networkOptions);

    network.once('stabilizationIterationsDone', function () {
        network.fit({ animation: { duration: 400, easingFunction: 'easeInOutQuad' } });
    });

    // -----------------------------------------------------------------
    // State: Filters & Active Path Highlight
    // -----------------------------------------------------------------
    let activeCircle = 'all';
    let activeCategory = 'all';
    let showOwner = true;
    let physicsEnabled = true;
    let highlightedNodeSet = null;
    let highlightedEdgeSet = null;

    const statsBadge = document.querySelector('#network-stats-badge span');

    function applyGraphState() {
        const visibleNodeIds = new Set();

        masterNodes.forEach(function (node) {
            if (node.isOwner) {
                if (showOwner) visibleNodeIds.add(node.id);
                return;
            }
            if (activeCircle === 'all' || (node.circles || []).includes(activeCircle)) {
                visibleNodeIds.add(node.id);
            }
        });

        const nextNodes = [];
        masterNodes.forEach(function (node) {
            if (!visibleNodeIds.has(node.id)) return;
            const isDimmed = highlightedNodeSet && !highlightedNodeSet.has(node.id);
            const isPathNode = highlightedNodeSet && highlightedNodeSet.has(node.id);
            nextNodes.push(Object.assign({}, node, {
                opacity: isDimmed ? 0.25 : 1,
                borderWidth: isPathNode ? 5 : node.borderWidth,
                color: isPathNode
                    ? {
                        border: '#B4F105',
                        background: node.isOwner ? '#051C12' : '#FFFFFF',
                        highlight: { border: '#B4F105', background: '#FFFFFF' },
                        hover: { border: '#B4F105', background: '#FFFFFF' }
                    }
                    : node.color
            }));
        });

        const nextEdges = [];
        masterEdges.forEach(function (edge) {
            if (!visibleNodeIds.has(edge.from) || !visibleNodeIds.has(edge.to)) return;
            if (activeCategory !== 'all' && edge.category !== activeCategory) return;

            const isPathEdge = highlightedEdgeSet && highlightedEdgeSet.has(edge.id);
            const isDimmed = highlightedEdgeSet && !isPathEdge;
            nextEdges.push(Object.assign({}, edge, {
                width: isPathEdge ? 4.5 : edge.width,
                dashes: isPathEdge ? false : (edge.dashes || false),
                color: isPathEdge
                    ? { color: '#B4F105', highlight: '#B4F105', hover: '#B4F105', opacity: 1 }
                    : {
                        color: edge.baseColor,
                        highlight: '#B4F105',
                        hover: '#051C12',
                        opacity: isDimmed ? 0.14 : (edge.isOwnerEdge ? 0.65 : 0.78)
                    }
            }));
        });

        nodesDataset.clear();
        edgesDataset.clear();
        nodesDataset.add(nextNodes);
        edgesDataset.add(nextEdges);

        if (statsBadge) {
            statsBadge.textContent = nextNodes.length + ' nodes · ' + nextEdges.length + ' links';
        }
    }

    // Circle filter chips
    document.querySelectorAll('[data-circle-filter]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.querySelectorAll('[data-circle-filter]').forEach(function (b) {
                b.classList.remove('active');
            });
            btn.classList.add('active');
            activeCircle = btn.getAttribute('data-circle-filter') || 'all';
            applyGraphState();
            network.fit({ animation: true });
        });
    });

    // Category filter
    const categoryFilter = document.querySelector('#network-category-filter');
    if (categoryFilter) {
        categoryFilter.addEventListener('change', function () {
            activeCategory = categoryFilter.value || 'all';
            applyGraphState();
        });
    }

    // Show Me toggle
    const ownerToggle = document.querySelector('#network-toggle-owner');
    if (ownerToggle) {
        ownerToggle.addEventListener('change', function () {
            showOwner = ownerToggle.checked;
            applyGraphState();
        });
    }

    // -----------------------------------------------------------------
    // Toolbar Controls (Search, Zoom, Fit, Physics, Fullscreen)
    // -----------------------------------------------------------------
    const nodeSearchInput = document.querySelector('#network-node-search');
    function jumpToNodeByQuery(query) {
        const q = (query || '').trim().toLowerCase();
        if (!q) return;

        let targetId = null;
        if ((owner.name || '').toLowerCase().includes(q) || q === 'me' || q === 'you') {
            targetId = 'owner';
        } else {
            const match = contacts.find(function (c) {
                return c.name.toLowerCase().includes(q) || (c.nickname || '').toLowerCase().includes(q);
            });
            if (match) targetId = String(match.id);
        }

        if (targetId) {
            focusNode(targetId);
        }
    }

    if (nodeSearchInput) {
        nodeSearchInput.addEventListener('change', function () {
            jumpToNodeByQuery(nodeSearchInput.value);
        });
        nodeSearchInput.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();
                jumpToNodeByQuery(nodeSearchInput.value);
            }
        });
    }

    const zoomInBtn = document.querySelector('#network-zoom-in');
    const zoomOutBtn = document.querySelector('#network-zoom-out');
    const fitBtn = document.querySelector('#network-fit');
    const physicsBtn = document.querySelector('#network-toggle-physics');
    const fullscreenBtn = document.querySelector('#network-fullscreen');
    const stageEl = document.querySelector('#network-stage');

    if (zoomInBtn) {
        zoomInBtn.addEventListener('click', function () {
            network.moveTo({ scale: Math.min(network.getScale() * 1.25, 3), animation: true });
        });
    }
    if (zoomOutBtn) {
        zoomOutBtn.addEventListener('click', function () {
            network.moveTo({ scale: Math.max(network.getScale() * 0.8, 0.25), animation: true });
        });
    }
    if (fitBtn) {
        fitBtn.addEventListener('click', function () {
            network.fit({ animation: true });
        });
    }
    if (physicsBtn) {
        physicsBtn.addEventListener('click', function () {
            physicsEnabled = !physicsEnabled;
            network.setOptions({ physics: { enabled: physicsEnabled } });
            const icon = physicsBtn.querySelector('i');
            if (icon) {
                icon.className = physicsEnabled ? 'bi bi-pause-fill' : 'bi bi-play-fill';
            }
            physicsBtn.title = physicsEnabled ? 'Pause auto-layout' : 'Resume auto-layout';
        });
    }
    if (fullscreenBtn && stageEl) {
        fullscreenBtn.addEventListener('click', function () {
            if (!document.fullscreenElement) {
                if (stageEl.requestFullscreen) stageEl.requestFullscreen();
            } else if (document.exitFullscreen) {
                document.exitFullscreen();
            }
        });
    }

    // -----------------------------------------------------------------
    // Inspector Side Panel (Node + Edge Views)
    // -----------------------------------------------------------------
    const defaultView = document.querySelector('#inspector-default-view');
    const nodeView = document.querySelector('#inspector-node-view');
    const edgeView = document.querySelector('#inspector-edge-view');

    const nodeBadgeEl = document.querySelector('#inspector-node-badge');
    const nodeAvatarEl = document.querySelector('#inspector-node-avatar');
    const nodeNameEl = document.querySelector('#inspector-node-name');
    const nodeRoleEl = document.querySelector('#inspector-node-role');
    const nodeLocationEl = document.querySelector('#inspector-node-location');
    const nodeCirclesEl = document.querySelector('#inspector-node-circles');
    const oneTapRow = document.querySelector('#inspector-one-tap');
    const callBtn = document.querySelector('#inspector-call-btn');
    const waBtn = document.querySelector('#inspector-wa-btn');
    const emailBtn = document.querySelector('#inspector-email-btn');
    const editBtn = document.querySelector('#inspector-edit-btn');
    const linkBtn = document.querySelector('#inspector-link-btn');
    const pathBtn = document.querySelector('#inspector-path-btn');
    const connCountEl = document.querySelector('#inspector-connections-count');
    const connListEl = document.querySelector('#inspector-connections-list');

    const edgeCategoryEl = document.querySelector('#inspector-edge-category');
    const edgeFromBtn = document.querySelector('#inspector-edge-from-btn');
    const edgeToBtn = document.querySelector('#inspector-edge-to-btn');
    const edgeSummaryEl = document.querySelector('#inspector-edge-summary');
    const edgeNoteEl = document.querySelector('#inspector-edge-note');
    const edgeActionsEl = document.querySelector('#inspector-edge-actions');
    const edgeEditBtn = document.querySelector('#inspector-edge-edit');
    const edgeDeleteBtn = document.querySelector('#inspector-edge-delete');

    function showDefaultInspector() {
        if (defaultView) defaultView.hidden = false;
        if (nodeView) nodeView.hidden = true;
        if (edgeView) edgeView.hidden = true;
    }

    function showNodeInspector(nodeId) {
        const person = getPersonMeta(nodeId);
        if (!person) return;

        if (defaultView) defaultView.hidden = true;
        if (edgeView) edgeView.hidden = true;
        if (nodeView) nodeView.hidden = false;

        if (nodeBadgeEl) nodeBadgeEl.textContent = person.isOwner ? 'Network Owner' : person.circle;
        if (nodeAvatarEl) {
            nodeAvatarEl.src = person.avatar || owner.avatar;
            nodeAvatarEl.style.borderColor = person.isOwner ? '#B4F105' : (circleColorMap[person.circle] || '#072F1F');
        }
        if (nodeNameEl) nodeNameEl.textContent = person.name;
        if (nodeRoleEl) nodeRoleEl.textContent = person.role || '';
        if (nodeLocationEl) nodeLocationEl.textContent = person.location || '';

        if (nodeCirclesEl) {
            while (nodeCirclesEl.firstChild) nodeCirclesEl.removeChild(nodeCirclesEl.firstChild);
            (person.circles || []).forEach(function (cName) {
                const chip = document.createElement('span');
                chip.className = 'ppn-chip';
                const dot = document.createElement('span');
                dot.className = 'legend-dot';
                dot.style.backgroundColor = circleColorMap[cName] || '#072F1F';
                const label = document.createElement('span');
                label.textContent = cName;
                chip.appendChild(dot);
                chip.appendChild(label);
                nodeCirclesEl.appendChild(chip);
            });
        }

        if (oneTapRow) {
            oneTapRow.hidden = Boolean(person.isOwner);
            if (!person.isOwner) {
                if (callBtn) callBtn.href = person.phone ? 'tel:' + person.phone : '#';
                if (waBtn) waBtn.href = person.whatsapp ? 'https://wa.me/' + person.whatsapp : '#';
                if (emailBtn) emailBtn.href = person.email ? 'mailto:' + person.email : '#';
                if (editBtn) editBtn.href = person.edit_url || '#';
            }
        }

        if (linkBtn) {
            if (person.isOwner) {
                linkBtn.hidden = true;
            } else {
                linkBtn.hidden = false;
                linkBtn.setAttribute('data-fields', JSON.stringify({ contact_a_id: Number(person.id) }));
            }
        }

        if (pathBtn) {
            pathBtn.setAttribute('data-path-source', String(nodeId));
        }

        // Gather all direct connections for this person
        const connected = [];
        masterEdges.forEach(function (edge) {
            if (edge.from === String(nodeId)) {
                const other = getPersonMeta(edge.to);
                if (other) connected.push({ person: other, label: edge.label, category: edge.category });
            } else if (edge.to === String(nodeId)) {
                const other = getPersonMeta(edge.from);
                if (other) connected.push({ person: other, label: edge.reciprocal, category: edge.category });
            }
        });

        if (connCountEl) connCountEl.textContent = String(connected.length);
        if (connListEl) {
            while (connListEl.firstChild) connListEl.removeChild(connListEl.firstChild);
            if (connected.length === 0) {
                const emptyMsg = document.createElement('div');
                emptyMsg.className = 'text-muted-green small';
                emptyMsg.textContent = 'No connections recorded yet.';
                connListEl.appendChild(emptyMsg);
            } else {
                connected.forEach(function (item) {
                    const rowBtn = document.createElement('button');
                    rowBtn.type = 'button';
                    rowBtn.className = 'transaction-item border-0 w-100 text-start';
                    rowBtn.addEventListener('click', function () {
                        focusNode(String(item.person.id));
                    });

                    const left = document.createElement('div');
                    left.className = 'd-flex align-items-center min-w-0';

                    const img = document.createElement('img');
                    img.src = item.person.avatar || owner.avatar;
                    img.alt = item.person.name;
                    img.className = 'table-user-avatar me-3';

                    const info = document.createElement('div');
                    info.className = 'transaction-info';
                    const title = document.createElement('div');
                    title.className = 'transaction-name';
                    title.textContent = item.person.name;
                    const sub = document.createElement('div');
                    sub.className = 'transaction-date';
                    sub.textContent = item.category;

                    info.appendChild(title);
                    info.appendChild(sub);
                    left.appendChild(img);
                    left.appendChild(info);

                    const badge = document.createElement('span');
                    badge.className = 'badge-table pending ms-2';
                    badge.textContent = item.label;

                    rowBtn.appendChild(left);
                    rowBtn.appendChild(badge);
                    connListEl.appendChild(rowBtn);
                });
            }
        }
    }

    function showEdgeInspector(edgeId) {
        const edge = masterEdges.find(function (e) { return e.id === edgeId; });
        if (!edge) return;

        const fromPerson = getPersonMeta(edge.from);
        const toPerson = getPersonMeta(edge.to);
        if (!fromPerson || !toPerson) return;

        if (defaultView) defaultView.hidden = true;
        if (nodeView) nodeView.hidden = true;
        if (edgeView) edgeView.hidden = false;

        if (edgeCategoryEl) edgeCategoryEl.textContent = edge.category;
        if (edgeFromBtn) {
            edgeFromBtn.textContent = fromPerson.name;
            edgeFromBtn.onclick = function () { focusNode(String(fromPerson.id)); };
        }
        if (edgeToBtn) {
            edgeToBtn.textContent = toPerson.name;
            edgeToBtn.onclick = function () { focusNode(String(toPerson.id)); };
        }
        if (edgeSummaryEl) {
            edgeSummaryEl.textContent = fromPerson.name + ' is ' + edge.label + ' of ' + toPerson.name +
                ' (reciprocal: ' + edge.reciprocal + ').';
        }
        if (edgeNoteEl) {
            edgeNoteEl.textContent = edge.note || 'No context note added.';
        }

        if (edgeActionsEl) {
            edgeActionsEl.hidden = Boolean(edge.isOwnerEdge);
            if (!edge.isOwnerEdge && edgeEditBtn) {
                edgeEditBtn.setAttribute('data-fields', JSON.stringify({
                    relationship_id: edge.rawId,
                    contact_a_id: Number(edge.from),
                    contact_b_id: Number(edge.to),
                    relationship_type: edge.category === 'Custom' ? '__custom__' : edge.label,
                    custom_forward_label: edge.category === 'Custom' ? edge.label : '',
                    custom_reciprocal_label: edge.category === 'Custom' ? edge.reciprocal : '',
                    notes: edge.note
                }));
            }
            if (!edge.isOwnerEdge && edgeDeleteBtn) {
                edgeDeleteBtn.setAttribute('data-confirm-message',
                    'Remove the ' + edge.label + ' link between ' + fromPerson.name + ' and ' + toPerson.name + '?');
            }
        }
    }

    function focusNode(nodeId) {
        if (!nodesDataset.get(nodeId)) {
            if (nodeId === 'owner' && ownerToggle && !ownerToggle.checked) {
                ownerToggle.checked = true;
                showOwner = true;
            }
            activeCircle = 'all';
            document.querySelectorAll('[data-circle-filter]').forEach(function (b) {
                b.classList.toggle('active', b.getAttribute('data-circle-filter') === 'all');
            });
            applyGraphState();
        }

        network.selectNodes([nodeId]);
        network.focus(nodeId, { scale: 1.2, animation: { duration: 450, easingFunction: 'easeInOutQuad' } });
        showNodeInspector(nodeId);
    }

    network.on('selectNode', function (params) {
        if (params.nodes && params.nodes.length) {
            showNodeInspector(params.nodes[0]);
        }
    });

    network.on('selectEdge', function (params) {
        if ((!params.nodes || params.nodes.length === 0) && params.edges && params.edges.length) {
            showEdgeInspector(params.edges[0]);
        }
    });

    network.on('deselectNode', function (params) {
        if ((!params.nodes || !params.nodes.length) && (!params.edges || !params.edges.length)) {
            showDefaultInspector();
        }
    });

    network.on('deselectEdge', function (params) {
        if ((!params.nodes || !params.nodes.length) && (!params.edges || !params.edges.length)) {
            showDefaultInspector();
        }
    });

    const inspectorCloseBtn = document.querySelector('#inspector-close');
    const inspectorEdgeCloseBtn = document.querySelector('#inspector-edge-close');
    if (inspectorCloseBtn) {
        inspectorCloseBtn.addEventListener('click', function () {
            network.unselectAll();
            showDefaultInspector();
        });
    }
    if (inspectorEdgeCloseBtn) {
        inspectorEdgeCloseBtn.addEventListener('click', function () {
            network.unselectAll();
            showDefaultInspector();
        });
    }

    document.querySelectorAll('[data-focus-node]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            focusNode(btn.getAttribute('data-focus-node'));
        });
    });

    // -----------------------------------------------------------------
    // Connection Pathfinder (BFS Shortest Path)
    // -----------------------------------------------------------------
    const pfFrom = document.querySelector('#pathfinder-from');
    const pfTo = document.querySelector('#pathfinder-to');
    const pfSwap = document.querySelector('#pathfinder-swap');
    const pfRun = document.querySelector('#pathfinder-run');
    const pfClear = document.querySelector('#pathfinder-clear');
    const pfResult = document.querySelector('#pathfinder-result');

    if (pathBtn && pfFrom) {
        pathBtn.addEventListener('click', function () {
            const sourceId = pathBtn.getAttribute('data-path-source');
            if (sourceId) {
                pfFrom.value = sourceId;
                pfFrom.scrollIntoView({ behavior: 'smooth', block: 'center' });
                pfTo && pfTo.focus();
            }
        });
    }

    if (pfSwap && pfFrom && pfTo) {
        pfSwap.addEventListener('click', function () {
            const tmp = pfFrom.value;
            pfFrom.value = pfTo.value;
            pfTo.value = tmp;
        });
    }

    function findShortestPath(startId, endId) {
        const adjacency = {};
        masterEdges.forEach(function (edge) {
            if (!showOwner && edge.isOwnerEdge && startId !== 'owner' && endId !== 'owner') return;
            if (!adjacency[edge.from]) adjacency[edge.from] = [];
            if (!adjacency[edge.to]) adjacency[edge.to] = [];
            adjacency[edge.from].push({ next: edge.to, edgeId: edge.id, label: edge.label });
            adjacency[edge.to].push({ next: edge.from, edgeId: edge.id, label: edge.reciprocal });
        });

        const queue = [[startId]];
        const visited = new Set([startId]);
        const parentEdge = {};

        while (queue.length > 0) {
            const path = queue.shift();
            const curr = path[path.length - 1];
            if (curr === endId) {
                const edgesInPath = [];
                for (let i = 1; i < path.length; i++) {
                    edgesInPath.push(parentEdge[path[i]]);
                }
                return { nodes: path, edges: edgesInPath };
            }
            (adjacency[curr] || []).forEach(function (neighbor) {
                if (!visited.has(neighbor.next)) {
                    visited.add(neighbor.next);
                    parentEdge[neighbor.next] = neighbor;
                    queue.push(path.concat([neighbor.next]));
                }
            });
        }

        return null;
    }

    function clearPathfinder() {
        highlightedNodeSet = null;
        highlightedEdgeSet = null;
        if (pfResult) {
            pfResult.hidden = true;
            while (pfResult.firstChild) pfResult.removeChild(pfResult.firstChild);
        }
        if (pfClear) pfClear.hidden = true;
        applyGraphState();
        network.fit({ animation: true });
    }

    if (pfClear) {
        pfClear.addEventListener('click', clearPathfinder);
    }

    if (pfRun && pfFrom && pfTo && pfResult) {
        pfRun.addEventListener('click', function () {
            const startId = String(pfFrom.value);
            const endId = String(pfTo.value);

            while (pfResult.firstChild) pfResult.removeChild(pfResult.firstChild);
            pfResult.hidden = false;
            if (pfClear) pfClear.hidden = false;

            if (startId === endId) {
                const sameAlert = document.createElement('div');
                sameAlert.className = 'alert-custom alert-custom-info mb-0';
                const icon = document.createElement('i');
                icon.className = 'bi bi-info-circle-fill alert-custom-icon';
                const content = document.createElement('div');
                content.className = 'alert-custom-content';
                content.textContent = 'Select two different people to trace how they are connected.';
                sameAlert.appendChild(icon);
                sameAlert.appendChild(content);
                pfResult.appendChild(sameAlert);
                return;
            }

            // Ensure endpoints are visible when tracing
            if ((startId === 'owner' || endId === 'owner') && ownerToggle && !ownerToggle.checked) {
                ownerToggle.checked = true;
                showOwner = true;
            }
            if (activeCircle !== 'all') {
                activeCircle = 'all';
                document.querySelectorAll('[data-circle-filter]').forEach(function (b) {
                    b.classList.toggle('active', b.getAttribute('data-circle-filter') === 'all');
                });
            }
            if (activeCategory !== 'all' && categoryFilter) {
                activeCategory = 'all';
                categoryFilter.value = 'all';
            }

            const result = findShortestPath(startId, endId);
            if (!result) {
                highlightedNodeSet = null;
                highlightedEdgeSet = null;
                applyGraphState();

                const warnAlert = document.createElement('div');
                warnAlert.className = 'alert-custom alert-custom-warning mb-0';
                const icon = document.createElement('i');
                icon.className = 'bi bi-exclamation-circle-fill alert-custom-icon';
                const content = document.createElement('div');
                content.className = 'alert-custom-content';
                content.textContent = 'No connection path exists yet between these two people.';
                warnAlert.appendChild(icon);
                warnAlert.appendChild(content);
                pfResult.appendChild(warnAlert);
                return;
            }

            highlightedNodeSet = new Set(result.nodes);
            highlightedEdgeSet = new Set(result.edges.map(function (e) { return e.edgeId; }));
            applyGraphState();
            network.fit({ nodes: result.nodes, animation: true });

            const chainWrap = document.createElement('div');
            chainWrap.className = 'ppn-path-chain';

            const degreeBadge = document.createElement('span');
            degreeBadge.className = 'badge-table success me-1';
            const hops = result.edges.length;
            degreeBadge.textContent = hops === 1 ? 'Direct (1 hop)' : hops + ' hops';
            chainWrap.appendChild(degreeBadge);

            result.nodes.forEach(function (nodeId, index) {
                const person = getPersonMeta(nodeId);
                if (!person) return;

                const nodeBtn = document.createElement('button');
                nodeBtn.type = 'button';
                nodeBtn.className = 'ppn-path-node';
                nodeBtn.addEventListener('click', function () {
                    focusNode(nodeId);
                });

                const img = document.createElement('img');
                img.src = person.avatar || owner.avatar;
                img.alt = person.name;
                const nameSpan = document.createElement('span');
                nameSpan.textContent = person.isOwner ? 'You' : person.name;

                nodeBtn.appendChild(img);
                nodeBtn.appendChild(nameSpan);
                chainWrap.appendChild(nodeBtn);

                if (index < result.edges.length) {
                    const edgePill = document.createElement('span');
                    edgePill.className = 'ppn-path-edge-pill';
                    const arrowIcon = document.createElement('i');
                    arrowIcon.className = 'bi bi-arrow-right';
                    const edgeText = document.createElement('span');
                    edgeText.textContent = result.edges[index].label;
                    edgePill.appendChild(edgeText);
                    edgePill.appendChild(arrowIcon);
                    chainWrap.appendChild(edgePill);
                }
            });

            pfResult.appendChild(chainWrap);
        });
    }

    // -----------------------------------------------------------------
    // Relationships Directory Table Filter & Focus-on-Map
    // -----------------------------------------------------------------
    const relTableSearch = document.querySelector('#rel-table-search');
    if (relTableSearch) {
        relTableSearch.addEventListener('input', function () {
            const q = relTableSearch.value.trim().toLowerCase();
            document.querySelectorAll('[data-rel-row]').forEach(function (row) {
                const text = (row.textContent || '').toLowerCase();
                row.hidden = q !== '' && !text.includes(q);
            });
        });
    }

    const mapTabBtn = document.querySelector('#tab-network-map');
    let pendingEdgeFocus = null;

    function focusEdgeOnCanvas(edge) {
        activeCircle = 'all';
        activeCategory = 'all';
        if (categoryFilter) categoryFilter.value = 'all';
        document.querySelectorAll('[data-circle-filter]').forEach(function (b) {
            b.classList.toggle('active', b.getAttribute('data-circle-filter') === 'all');
        });
        applyGraphState();

        network.redraw();
        network.selectEdges([edge.id]);
        network.fit({ nodes: [edge.from, edge.to], animation: true });
        showEdgeInspector(edge.id);
        if (stageEl) stageEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    if (mapTabBtn) {
        mapTabBtn.addEventListener('shown.bs.tab', function () {
            if (pendingEdgeFocus) {
                const edge = pendingEdgeFocus;
                pendingEdgeFocus = null;
                focusEdgeOnCanvas(edge);
                return;
            }
            network.redraw();
            network.fit({ animation: false });
        });
    }

    document.querySelectorAll('[data-focus-edge]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const edgeId = btn.getAttribute('data-focus-edge');
            const edge = masterEdges.find(function (e) { return e.id === edgeId; });
            if (!edge) return;

            if (mapTabBtn && !mapTabBtn.classList.contains('active') && typeof bootstrap !== 'undefined') {
                pendingEdgeFocus = edge;
                bootstrap.Tab.getOrCreateInstance(mapTabBtn).show();
                return;
            }

            focusEdgeOnCanvas(edge);
        });
    });
});
