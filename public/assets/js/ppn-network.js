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

    const defaultAvatarFallback = (payload.owner && payload.owner.avatar) || '/assets/images/default-avatar.svg';

    const categoryColorMap = {
        Family: '#072F1F',
        Professional: '#22C55E',
        Social: '#F97316',
        Custom: '#6C7E75'
    };

    let owner = { id: 'owner', name: 'You', avatar: defaultAvatarFallback };
    let circles = [];
    let contacts = [];
    let relationships = [];
    let ownerLinks = [];
    let relationshipTypes = [];
    let circleColorMap = {};
    let contactById = {};
    let masterNodes = [];
    let masterEdges = [];

    const nodesDataset = new vis.DataSet([]);
    const edgesDataset = new vis.DataSet([]);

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
    let hasStabilizedOnce = false;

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
                avatar: owner.avatar || defaultAvatarFallback,
                phone: '',
                whatsapp: '',
                email: owner.email || '',
                edit_url: owner.settings_url || '#'
            };
        }
        return contactById[key] || null;
    }

    function isCatalogLabel(label) {
        const target = String(label || '').trim().toLowerCase();
        if (!target) return false;

        if (relationshipTypes.some(function (t) {
            return String(t.forward_label || '').trim().toLowerCase() === target;
        })) {
            return true;
        }

        const relTypeSelect = document.querySelector('#rel-type');
        if (relTypeSelect) {
            return Array.from(relTypeSelect.options).some(function (opt) {
                return opt.value !== '__custom__' && String(opt.value || '').trim().toLowerCase() === target;
            });
        }

        return false;
    }

    // -----------------------------------------------------------------
    // State: Filters, Inspector Selection & Active Path Highlight
    // -----------------------------------------------------------------
    let activeCircle = 'all';
    let activeCategory = 'all';
    let showOwner = true;
    let physicsEnabled = true;
    let highlightedNodeSet = null;
    let highlightedEdgeSet = null;
    let selectedNodeId = null;
    let selectedEdgeId = null;

    const statsBadge = document.querySelector('#network-stats-badge span');
    const circleFiltersEl = document.querySelector('#network-circle-filters');
    const legendEl = document.querySelector('#network-legend');
    const nodeSearchSelect = document.querySelector('#network-node-search');
    const overviewSummaryEl = document.querySelector('#network-overview-summary');
    const overviewTopEl = document.querySelector('#network-overview-top');
    const mostConnectedListEl = document.querySelector('#network-most-connected-list');
    const tableCountEl = document.querySelector('#network-table-count');
    const relTableBody = document.querySelector('#relationships-table tbody');
    const relTableSearch = document.querySelector('#rel-table-search');

    const categoryFilter = document.querySelector('#network-category-filter');
    const ownerToggle = document.querySelector('#network-toggle-owner');
    const pfFrom = document.querySelector('#pathfinder-from');
    const pfTo = document.querySelector('#pathfinder-to');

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

    function renderCircleChipsAndLegend() {
        if (activeCircle !== 'all' && !circles.some(function (c) { return c.name === activeCircle; })) {
            activeCircle = 'all';
        }

        if (circleFiltersEl) {
            while (circleFiltersEl.firstChild) circleFiltersEl.removeChild(circleFiltersEl.firstChild);

            const allBtn = document.createElement('button');
            allBtn.type = 'button';
            allBtn.className = 'ppn-chip' + (activeCircle === 'all' ? ' active' : '');
            allBtn.setAttribute('data-circle-filter', 'all');
            const allLabel = document.createElement('span');
            allLabel.textContent = 'All Circles';
            const allCount = document.createElement('span');
            allCount.className = 'text-lime fw-bold';
            allCount.textContent = String(contacts.length);
            allBtn.appendChild(allLabel);
            allBtn.appendChild(allCount);
            circleFiltersEl.appendChild(allBtn);

            circles.forEach(function (circle) {
                const count = contacts.filter(function (c) {
                    const memberCircles = c.circles && c.circles.length ? c.circles : (c.circle ? [c.circle] : []);
                    return memberCircles.includes(circle.name);
                }).length;

                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'ppn-chip' + (activeCircle === circle.name ? ' active' : '');
                btn.setAttribute('data-circle-filter', circle.name);

                const dot = document.createElement('span');
                dot.className = 'legend-dot';
                dot.style.backgroundColor = circle.color || '#072F1F';

                const label = document.createElement('span');
                label.textContent = circle.name;

                const countSpan = document.createElement('span');
                countSpan.className = 'text-muted-green';
                countSpan.textContent = String(count);

                btn.appendChild(dot);
                btn.appendChild(label);
                btn.appendChild(countSpan);
                circleFiltersEl.appendChild(btn);
            });
        }

        if (legendEl) {
            while (legendEl.firstChild) legendEl.removeChild(legendEl.firstChild);

            circles.forEach(function (circle) {
                const item = document.createElement('div');
                item.className = 'chart-legend-item';
                const dot = document.createElement('span');
                dot.className = 'legend-dot';
                dot.style.backgroundColor = circle.color || '#072F1F';
                const txt = document.createElement('span');
                txt.className = 'text-muted-green small';
                txt.textContent = circle.name;
                item.appendChild(dot);
                item.appendChild(txt);
                legendEl.appendChild(item);
            });

            const activeItem = document.createElement('div');
            activeItem.className = 'chart-legend-item';
            const activeDot = document.createElement('span');
            activeDot.className = 'legend-dot bg-lime-accent';
            const activeTxt = document.createElement('span');
            activeTxt.className = 'text-main small fw-semibold';
            activeTxt.textContent = 'Active Path';
            activeItem.appendChild(activeDot);
            activeItem.appendChild(activeTxt);
            legendEl.appendChild(activeItem);
        }
    }

    function renderSearchAndPathfinderSelects() {
        if (nodeSearchSelect) {
            const prevSearch = nodeSearchSelect.value;
            while (nodeSearchSelect.firstChild) nodeSearchSelect.removeChild(nodeSearchSelect.firstChild);

            const placeholderOpt = document.createElement('option');
            placeholderOpt.value = '';
            placeholderOpt.textContent = 'Jump to a person on map...';
            nodeSearchSelect.appendChild(placeholderOpt);

            const ownerOpt = document.createElement('option');
            ownerOpt.value = 'owner';
            ownerOpt.textContent = 'You (' + (owner.name || 'Owner') + ')';
            ownerOpt.dataset.searchText = ['me', 'you', owner.name].filter(Boolean).join(' ');
            nodeSearchSelect.appendChild(ownerOpt);

            contacts.forEach(function (c) {
                const opt = document.createElement('option');
                opt.value = String(c.id);
                opt.textContent = c.circle ? c.name + ' (' + c.circle + ')' : c.name;
                opt.dataset.searchText = [c.name, c.nickname, c.circle, c.role].filter(Boolean).join(' ');
                nodeSearchSelect.appendChild(opt);
            });

            const hasPrevSearch = prevSearch && Array.from(nodeSearchSelect.options).some(function (o) {
                return o.value === prevSearch;
            });
            nodeSearchSelect.value = hasPrevSearch ? prevSearch : '';

            if (window.PPNSearchableSelect) {
                window.PPNSearchableSelect.refresh(nodeSearchSelect);
            }
        }

        function rebuildSelect(selectEl, defaultVal) {
            if (!selectEl) return;
            const prev = selectEl.value;
            while (selectEl.firstChild) selectEl.removeChild(selectEl.firstChild);

            const ownerOpt = document.createElement('option');
            ownerOpt.value = 'owner';
            ownerOpt.textContent = 'You (' + (owner.name || 'Owner') + ')';
            selectEl.appendChild(ownerOpt);

            contacts.forEach(function (c) {
                const opt = document.createElement('option');
                opt.value = String(c.id);
                opt.textContent = c.circle ? c.name + ' (' + c.circle + ')' : c.name;
                opt.dataset.searchText = [c.name, c.circle, c.role].filter(Boolean).join(' ');
                selectEl.appendChild(opt);
            });

            const hasPrev = prev && Array.from(selectEl.options).some(function (o) { return o.value === prev; });
            if (hasPrev) {
                selectEl.value = prev;
            } else if (defaultVal && Array.from(selectEl.options).some(function (o) { return o.value === defaultVal; })) {
                selectEl.value = defaultVal;
            }

            if (window.PPNSearchableSelect) {
                window.PPNSearchableSelect.refresh(selectEl);
            }
        }

        rebuildSelect(pfFrom, 'owner');
        rebuildSelect(pfTo, contacts.length ? String(contacts[0].id) : 'owner');
    }

    function renderOverviewPanel() {
        const degreeMap = {};
        contacts.forEach(function (c) {
            degreeMap[String(c.id)] = 0;
        });
        relationships.forEach(function (rel) {
            const fromKey = String(rel.from);
            const toKey = String(rel.to);
            if (Object.prototype.hasOwnProperty.call(degreeMap, fromKey)) degreeMap[fromKey]++;
            if (Object.prototype.hasOwnProperty.call(degreeMap, toKey)) degreeMap[toKey]++;
        });
        ownerLinks.forEach(function (ol) {
            const cKey = String(ol.contact_id);
            if (Object.prototype.hasOwnProperty.call(degreeMap, cKey)) degreeMap[cKey]++;
        });

        const sortedIds = Object.keys(degreeMap).sort(function (a, b) {
            return degreeMap[b] - degreeMap[a];
        });
        const topHubId = sortedIds[0] || null;
        const topHubContact = topHubId ? contactById[topHubId] : null;
        const totalLinks = relationships.length + ownerLinks.length;

        if (overviewSummaryEl) {
            const cWord = contacts.length === 1 ? 'contact' : 'contacts';
            const lWord = totalLinks === 1 ? 'link' : 'links';
            overviewSummaryEl.textContent = contacts.length + ' ' + cWord + ' connected across ' + totalLinks + ' ' + lWord;
        }

        if (overviewTopEl) {
            if (topHubContact && degreeMap[topHubId] > 0) {
                const connWord = degreeMap[topHubId] === 1 ? 'connection' : 'connections';
                overviewTopEl.textContent = 'Top connector: ' + topHubContact.name + ' (' + degreeMap[topHubId] + ' ' + connWord + ')';
            } else {
                overviewTopEl.textContent = 'Link two people to map your first connection.';
            }
        }

        if (mostConnectedListEl) {
            while (mostConnectedListEl.firstChild) mostConnectedListEl.removeChild(mostConnectedListEl.firstChild);
            const topIds = sortedIds.slice(0, 5);
            if (!topIds.length) {
                const empty = document.createElement('div');
                empty.className = 'text-muted-green small py-2';
                empty.textContent = 'No contacts in your network yet.';
                mostConnectedListEl.appendChild(empty);
                return;
            }

            topIds.forEach(function (personId) {
                const person = contactById[personId];
                if (!person) return;

                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'transaction-item border-0 w-100 text-start';
                btn.setAttribute('data-focus-node', String(person.id));

                const left = document.createElement('div');
                left.className = 'd-flex align-items-center min-w-0';

                const img = document.createElement('img');
                img.src = person.avatar || defaultAvatarFallback;
                img.alt = person.name;
                img.className = 'table-user-avatar me-3';
                img.onerror = function () { this.src = defaultAvatarFallback; };

                const info = document.createElement('div');
                info.className = 'transaction-info';
                const nameEl = document.createElement('div');
                nameEl.className = 'transaction-name';
                nameEl.textContent = person.name;
                const subEl = document.createElement('div');
                subEl.className = 'transaction-date';
                subEl.textContent = [person.circle, person.location].filter(Boolean).join(' · ') || 'Contact';

                info.appendChild(nameEl);
                info.appendChild(subEl);
                left.appendChild(img);
                left.appendChild(info);

                const badge = document.createElement('span');
                badge.className = 'badge-table success ms-2';
                badge.textContent = degreeMap[personId] + ' links';

                btn.appendChild(left);
                btn.appendChild(badge);
                mostConnectedListEl.appendChild(btn);
            });
        }
    }

    function applyTableSearchFilter() {
        if (!relTableSearch || !relTableBody) return;
        const q = relTableSearch.value.trim().toLowerCase();
        relTableBody.querySelectorAll('[data-rel-row]').forEach(function (row) {
            const text = (row.textContent || '').toLowerCase();
            row.hidden = q !== '' && !text.includes(q);
        });
    }

    function renderRelationshipsTable() {
        const totalLinks = relationships.length + ownerLinks.length;
        if (tableCountEl) {
            tableCountEl.textContent = String(totalLinks);
        }

        if (!relTableBody) return;
        while (relTableBody.firstChild) relTableBody.removeChild(relTableBody.firstChild);

        const rows = [];
        ownerLinks.forEach(function (ol) {
            const personB = contactById[String(ol.contact_id)];
            if (!personB) return;
            rows.push({
                edgeId: String(ol.id),
                relationshipId: ol.relationship_id || null,
                fromId: 'owner',
                toId: Number(ol.contact_id),
                fromName: 'You (' + (owner.name || 'Owner') + ')',
                fromSub: 'Network Owner',
                fromAvatar: owner.avatar || defaultAvatarFallback,
                toName: personB.name,
                toSub: personB.circle || 'Contact',
                toAvatar: personB.avatar || defaultAvatarFallback,
                category: ol.category,
                label: ol.label,
                reciprocal: ol.reciprocal || ol.label,
                note: ol.note || ''
            });
        });

        relationships.forEach(function (rel) {
            const personA = contactById[String(rel.from)];
            const personB = contactById[String(rel.to)];
            if (!personA || !personB) return;
            rows.push({
                edgeId: 'rel-' + rel.id,
                relationshipId: rel.id,
                fromId: Number(rel.from),
                toId: Number(rel.to),
                fromName: personA.name,
                fromSub: personA.circle || 'Contact',
                fromAvatar: personA.avatar || defaultAvatarFallback,
                toName: personB.name,
                toSub: personB.circle || 'Contact',
                toAvatar: personB.avatar || defaultAvatarFallback,
                category: rel.category,
                label: rel.label,
                reciprocal: rel.reciprocal || rel.label,
                note: rel.note || ''
            });
        });

        if (!rows.length) {
            const tr = document.createElement('tr');
            const td = document.createElement('td');
            td.colSpan = 6;
            td.className = 'text-center text-muted-green py-4';
            td.textContent = 'No relationships recorded yet. Click "Link Relationship" to connect two people.';
            tr.appendChild(td);
            relTableBody.appendChild(tr);
            return;
        }

        rows.forEach(function (row) {
            const tr = document.createElement('tr');
            tr.setAttribute('data-rel-row', '');

            function makePersonCell(name, sub, avatar) {
                const td = document.createElement('td');
                const cell = document.createElement('div');
                cell.className = 'table-user-cell';
                const img = document.createElement('img');
                img.src = avatar;
                img.alt = name;
                img.className = 'table-user-avatar';
                img.onerror = function () { this.src = defaultAvatarFallback; };
                const textWrap = document.createElement('div');
                const nameEl = document.createElement('div');
                nameEl.className = 'table-user-name';
                nameEl.textContent = name;
                const subEl = document.createElement('div');
                subEl.className = 'table-user-sub';
                subEl.textContent = sub;
                textWrap.appendChild(nameEl);
                textWrap.appendChild(subEl);
                cell.appendChild(img);
                cell.appendChild(textWrap);
                td.appendChild(cell);
                return td;
            }

            tr.appendChild(makePersonCell(row.fromName, row.fromSub, row.fromAvatar));

            const relTd = document.createElement('td');
            const relFwd = document.createElement('div');
            relFwd.className = 'fw-semibold text-main';
            relFwd.textContent = row.label;
            relTd.appendChild(relFwd);
            if (row.reciprocal !== row.label) {
                const relRec = document.createElement('div');
                relRec.className = 'text-muted-green small';
                relRec.textContent = 'Reciprocal: ' + row.reciprocal;
                relTd.appendChild(relRec);
            }
            tr.appendChild(relTd);

            tr.appendChild(makePersonCell(row.toName, row.toSub, row.toAvatar));

            const catTd = document.createElement('td');
            const badge = document.createElement('span');
            const badgeClass = (row.category === 'Family' || row.category === 'Social') ? 'success' : 'pending';
            badge.className = 'badge-table ' + badgeClass;
            badge.textContent = row.category;
            catTd.appendChild(badge);
            tr.appendChild(catTd);

            const noteTd = document.createElement('td');
            noteTd.className = 'text-muted-green small';
            noteTd.textContent = row.note;
            tr.appendChild(noteTd);

            const actionsTd = document.createElement('td');
            const actionsWrap = document.createElement('div');
            actionsWrap.className = 'd-flex justify-content-center gap-1';

            const focusBtn = document.createElement('button');
            focusBtn.type = 'button';
            focusBtn.className = 'table-btn-action';
            focusBtn.setAttribute('data-focus-edge', row.edgeId);
            focusBtn.title = 'Focus on Network Map';
            focusBtn.setAttribute('aria-label', 'Focus on Network Map');
            const focusIcon = document.createElement('i');
            focusIcon.className = 'bi bi-crosshair';
            focusBtn.appendChild(focusIcon);
            actionsWrap.appendChild(focusBtn);

            if (row.relationshipId) {
                const isCatalog = isCatalogLabel(row.label);
                const editBtn = document.createElement('button');
                editBtn.type = 'button';
                editBtn.className = 'table-btn-action';
                editBtn.title = 'Edit relationship';
                editBtn.setAttribute('aria-label', 'Edit relationship');
                editBtn.setAttribute('data-open-modal', '#relationshipModal');
                editBtn.setAttribute('data-mode', 'edit');
                editBtn.setAttribute('data-fields', JSON.stringify({
                    relationship_id: row.relationshipId,
                    contact_a_id: row.fromId,
                    contact_b_id: row.toId,
                    relationship_type: isCatalog ? row.label : '__custom__',
                    custom_forward_label: isCatalog ? '' : row.label,
                    custom_reciprocal_label: isCatalog ? '' : row.reciprocal,
                    notes: row.note
                }));
                const editIcon = document.createElement('i');
                editIcon.className = 'bi bi-pencil';
                editBtn.appendChild(editIcon);
                actionsWrap.appendChild(editBtn);

                const delBtn = document.createElement('button');
                delBtn.type = 'button';
                delBtn.className = 'table-btn-action delete';
                delBtn.title = 'Remove relationship';
                delBtn.setAttribute('aria-label', 'Remove relationship');
                delBtn.setAttribute('data-confirm-delete', 'true');
                delBtn.setAttribute('data-confirm-title', 'Remove Relationship');
                delBtn.setAttribute(
                    'data-confirm-message',
                    'Remove the ' + row.label + ' link between ' + row.fromName + ' and ' + row.toName + '?'
                );
                delBtn.setAttribute('data-confirm-action', '#');
                delBtn.setAttribute('data-api-delete-url', '/api/v1/relationships/' + row.relationshipId);
                delBtn.setAttribute('data-api-delete-kind', 'relationship');
                const delIcon = document.createElement('i');
                delIcon.className = 'bi bi-trash';
                delBtn.appendChild(delIcon);
                actionsWrap.appendChild(delBtn);
            }

            actionsTd.appendChild(actionsWrap);
            tr.appendChild(actionsTd);
            relTableBody.appendChild(tr);
        });

        applyTableSearchFilter();
    }

    function hydratePayload(nextPayload, isLiveRefresh) {
        payload = nextPayload || {};
        owner = payload.owner || { id: 'owner', name: 'You', avatar: defaultAvatarFallback };
        circles = Array.isArray(payload.circles) ? payload.circles : [];
        contacts = Array.isArray(payload.contacts) ? payload.contacts : [];
        relationships = Array.isArray(payload.relationships) ? payload.relationships : [];
        ownerLinks = Array.isArray(payload.owner_links) ? payload.owner_links : [];
        relationshipTypes = Array.isArray(payload.relationship_types) ? payload.relationship_types : [];

        circleColorMap = {};
        circles.forEach(function (c) {
            circleColorMap[c.name] = c.color || '#072F1F';
        });

        contactById = {};
        contacts.forEach(function (c) {
            contactById[String(c.id)] = c;
        });

        masterNodes = [
            {
                id: 'owner',
                label: (owner.first_name || 'You') + ' (Me)',
                isOwner: true,
                circles: ['__owner__'],
                shape: 'circularImage',
                image: owner.avatar || defaultAvatarFallback,
                brokenImage: defaultAvatarFallback,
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
            const memberCircles = c.circles && c.circles.length ? c.circles : (c.circle ? [c.circle] : []);
            masterNodes.push({
                id: String(c.id),
                label: c.name,
                isOwner: false,
                circles: memberCircles,
                shape: 'circularImage',
                image: c.avatar || defaultAvatarFallback,
                brokenImage: defaultAvatarFallback,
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

        masterEdges = [];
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
                rawId: ol.relationship_id || null,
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

        renderCircleChipsAndLegend();
        renderSearchAndPathfinderSelects();
        renderOverviewPanel();
        renderRelationshipsTable();
        applyGraphState();

        if (!isLiveRefresh && !hasStabilizedOnce) {
            network.once('stabilizationIterationsDone', function () {
                hasStabilizedOnce = true;
                network.fit({ animation: { duration: 400, easingFunction: 'easeInOutQuad' } });
            });
        } else if (isLiveRefresh) {
            if (selectedNodeId && getPersonMeta(selectedNodeId)) {
                showNodeInspector(selectedNodeId);
            } else if (selectedEdgeId && masterEdges.some(function (e) { return e.id === selectedEdgeId; })) {
                showEdgeInspector(selectedEdgeId);
            } else {
                showDefaultInspector();
            }
        }
    }

    // Circle filter chips (delegated so live refreshes keep working)
    if (circleFiltersEl) {
        circleFiltersEl.addEventListener('click', function (event) {
            const btn = event.target.closest('[data-circle-filter]');
            if (!btn) return;
            circleFiltersEl.querySelectorAll('[data-circle-filter]').forEach(function (b) {
                b.classList.remove('active');
            });
            btn.classList.add('active');
            activeCircle = btn.getAttribute('data-circle-filter') || 'all';
            applyGraphState();
            network.fit({ animation: true });
        });
    }

    // Category filter
    if (categoryFilter) {
        categoryFilter.addEventListener('change', function () {
            activeCategory = categoryFilter.value || 'all';
            applyGraphState();
        });
    }

    // Show Me toggle
    if (ownerToggle) {
        ownerToggle.addEventListener('change', function () {
            showOwner = ownerToggle.checked;
            applyGraphState();
        });
    }

    // -----------------------------------------------------------------
    // Toolbar Controls (Search, Zoom, Fit, Physics, Fullscreen)
    // -----------------------------------------------------------------
    if (nodeSearchSelect) {
        nodeSearchSelect.addEventListener('change', function () {
            const targetId = (nodeSearchSelect.value || '').trim();
            if (targetId !== '') {
                focusNode(targetId);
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
        selectedNodeId = null;
        selectedEdgeId = null;
        if (defaultView) defaultView.hidden = false;
        if (nodeView) nodeView.hidden = true;
        if (edgeView) edgeView.hidden = true;
    }

    function showNodeInspector(nodeId) {
        const person = getPersonMeta(nodeId);
        if (!person) return;

        selectedNodeId = String(nodeId);
        selectedEdgeId = null;

        if (defaultView) defaultView.hidden = true;
        if (edgeView) edgeView.hidden = true;
        if (nodeView) nodeView.hidden = false;

        if (nodeBadgeEl) nodeBadgeEl.textContent = person.isOwner ? 'Network Owner' : (person.circle || 'Contact');
        if (nodeAvatarEl) {
            nodeAvatarEl.src = person.avatar || defaultAvatarFallback;
            nodeAvatarEl.style.borderColor = person.isOwner ? '#B4F105' : (circleColorMap[person.circle] || '#072F1F');
        }
        if (nodeNameEl) nodeNameEl.textContent = person.name;
        if (nodeRoleEl) nodeRoleEl.textContent = person.role || '';
        if (nodeLocationEl) nodeLocationEl.textContent = person.location || '';

        if (nodeCirclesEl) {
            while (nodeCirclesEl.firstChild) nodeCirclesEl.removeChild(nodeCirclesEl.firstChild);
            (person.circles || []).forEach(function (cName) {
                if (!cName) return;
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
                if (callBtn) {
                    callBtn.hidden = !person.phone;
                    callBtn.href = person.phone ? 'tel:' + person.phone : '#';
                }
                if (waBtn) {
                    waBtn.hidden = !person.whatsapp;
                    waBtn.href = person.whatsapp ? 'https://wa.me/' + person.whatsapp : '#';
                }
                if (emailBtn) {
                    emailBtn.hidden = !person.email;
                    emailBtn.href = person.email ? 'mailto:' + person.email : '#';
                }
                if (editBtn) editBtn.href = person.edit_url || '#';
            }
        }

        if (linkBtn) {
            linkBtn.hidden = false;
            linkBtn.setAttribute('data-fields', JSON.stringify({
                contact_a_id: person.isOwner ? 'owner' : Number(person.id)
            }));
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
                    img.src = item.person.avatar || defaultAvatarFallback;
                    img.alt = item.person.name;
                    img.className = 'table-user-avatar me-3';
                    img.onerror = function () { this.src = defaultAvatarFallback; };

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

        selectedEdgeId = String(edgeId);
        selectedNodeId = null;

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
            edgeActionsEl.hidden = !edge.rawId;
            if (edge.rawId && edgeEditBtn) {
                const isCatalog = isCatalogLabel(edge.label);
                edgeEditBtn.setAttribute('data-fields', JSON.stringify({
                    relationship_id: edge.rawId,
                    contact_a_id: edge.isOwnerEdge ? 'owner' : Number(edge.from),
                    contact_b_id: Number(edge.to),
                    relationship_type: isCatalog ? edge.label : '__custom__',
                    custom_forward_label: isCatalog ? '' : edge.label,
                    custom_reciprocal_label: isCatalog ? '' : edge.reciprocal,
                    notes: edge.note
                }));
            }
            if (edge.rawId && edgeDeleteBtn) {
                edgeDeleteBtn.setAttribute('data-confirm-action', '#');
                edgeDeleteBtn.setAttribute('data-api-delete-url', '/api/v1/relationships/' + edge.rawId);
                edgeDeleteBtn.setAttribute('data-api-delete-kind', 'relationship');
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
            if (circleFiltersEl) {
                circleFiltersEl.querySelectorAll('[data-circle-filter]').forEach(function (b) {
                    b.classList.toggle('active', b.getAttribute('data-circle-filter') === 'all');
                });
            }
            applyGraphState();
        }

        if (!nodesDataset.get(nodeId)) return;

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

    if (mostConnectedListEl) {
        mostConnectedListEl.addEventListener('click', function (event) {
            const btn = event.target.closest('[data-focus-node]');
            if (!btn) return;
            focusNode(btn.getAttribute('data-focus-node'));
        });
    }

    // -----------------------------------------------------------------
    // Connection Pathfinder (BFS Shortest Path)
    // -----------------------------------------------------------------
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
                if (circleFiltersEl) {
                    circleFiltersEl.querySelectorAll('[data-circle-filter]').forEach(function (b) {
                        b.classList.toggle('active', b.getAttribute('data-circle-filter') === 'all');
                    });
                }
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
                img.src = person.avatar || defaultAvatarFallback;
                img.alt = person.name;
                img.onerror = function () { this.src = defaultAvatarFallback; };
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
    if (relTableSearch) {
        relTableSearch.addEventListener('input', applyTableSearchFilter);
    }

    const mapTabBtn = document.querySelector('#tab-network-map');
    let pendingEdgeFocus = null;

    function focusEdgeOnCanvas(edge) {
        activeCircle = 'all';
        activeCategory = 'all';
        if (categoryFilter) categoryFilter.value = 'all';
        if (edge.isOwnerEdge && ownerToggle && !ownerToggle.checked) {
            ownerToggle.checked = true;
            showOwner = true;
        }
        if (circleFiltersEl) {
            circleFiltersEl.querySelectorAll('[data-circle-filter]').forEach(function (b) {
                b.classList.toggle('active', b.getAttribute('data-circle-filter') === 'all');
            });
        }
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

    document.addEventListener('click', function (event) {
        const btn = event.target.closest('[data-focus-edge]');
        if (!btn) return;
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

    // -----------------------------------------------------------------
    // Live API Refresh on Relationship / Contact / Circle / Type Changes
    // -----------------------------------------------------------------
    async function refreshNetworkFromApi() {
        try {
            const response = await fetch('/api/v1/network/map', {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' }
            });
            if (response.status === 401) {
                window.location.href = '/login';
                return;
            }
            if (response.status === 423) {
                window.location.href = '/lock';
                return;
            }
            const next = await response.json().catch(function () { return null; });
            if (response.ok && next && next.data) {
                if (highlightedNodeSet || highlightedEdgeSet) {
                    highlightedNodeSet = null;
                    highlightedEdgeSet = null;
                    if (pfResult) {
                        pfResult.hidden = true;
                        while (pfResult.firstChild) pfResult.removeChild(pfResult.firstChild);
                    }
                    if (pfClear) pfClear.hidden = true;
                }
                hydratePayload(next.data, true);
            }
        } catch (err) {
            // Keep existing graph state if refresh fails
        }
    }

    ['ppn:relationships-updated', 'ppn:contacts-updated', 'ppn:circles-updated', 'ppn:relationship-types-updated']
        .forEach(function (eventName) {
            document.addEventListener(eventName, refreshNetworkFromApi);
        });

    hydratePayload(payload, false);
});
