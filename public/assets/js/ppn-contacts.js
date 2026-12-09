/* ========================================================================
   Private Personal Network - Contacts API Integration
   ======================================================================== */

document.addEventListener('DOMContentLoaded', function () {
    const wizardModalEl = document.getElementById('contactWizardModal');
    const wizardForm = document.getElementById('contact-wizard-form');
    const contactForm = document.getElementById('contact-form');
    const contactsPageEl = document.getElementById('contacts-page');

    function handleAuthRedirect(status) {
        if (status === 401) {
            window.location.href = '/login';
            return true;
        }
        if (status === 423) {
            window.location.href = '/lock';
            return true;
        }
        return false;
    }

    function extractApiError(payload, fallback) {
        if (payload && payload.errors && typeof payload.errors === 'object') {
            const firstKey = Object.keys(payload.errors)[0];
            if (firstKey && Array.isArray(payload.errors[firstKey]) && payload.errors[firstKey][0]) {
                return payload.errors[firstKey][0];
            }
        }
        if (payload && payload.message) {
            return payload.message;
        }
        return fallback;
    }

    function showAlert(el, message, type) {
        if (!el) return;
        const marginClass = el.id && el.id.indexOf('wiz-') === 0 ? 'mt-3 mb-0 ' : 'mb-3 ';
        const variantClass = type === 'danger'
            ? 'alert-danger'
            : (type === 'warning' ? 'alert-warning' : 'alert-success');
        el.className = 'alert ' + marginClass + variantClass;
        el.textContent = message;
        el.classList.remove('d-none');
    }

    function hideAlert(el) {
        if (!el) return;
        el.textContent = '';
        el.classList.add('d-none');
    }

    function getContrastTextColor(hex) {
        const clean = (hex || '').replace('#', '');
        if (!/^[0-9A-Fa-f]{6}$/.test(clean)) return '#FFFFFF';
        const r = parseInt(clean.slice(0, 2), 16);
        const g = parseInt(clean.slice(2, 4), 16);
        const b = parseInt(clean.slice(4, 6), 16);
        const luminance = (0.299 * r + 0.587 * g + 0.114 * b) / 255;
        return luminance > 0.62 ? '#072F1F' : '#FFFFFF';
    }

    // -----------------------------------------------------------------
    // 1. Live Circles & Tags Loaders (Wizard, Edit Form & Directory Filters)
    // -----------------------------------------------------------------
    async function fetchCircles() {
        try {
            const response = await fetch('/api/v1/circles', {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' },
            });
            if (handleAuthRedirect(response.status)) return [];
            const payload = await response.json().catch(function () { return null; });
            return response.ok && payload && payload.data ? (payload.data.circles || []) : [];
        } catch (err) {
            return [];
        }
    }

    async function fetchTags() {
        try {
            const response = await fetch('/api/v1/tags', {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' },
            });
            if (handleAuthRedirect(response.status)) return [];
            const payload = await response.json().catch(function () { return null; });
            return response.ok && payload && payload.data ? (payload.data.tags || []) : [];
        } catch (err) {
            return [];
        }
    }

    function applyTwoRowLimit(container, overflowBar, options) {
        if (!container) return;
        const opts = options || {};
        const maxRows = typeof opts.maxRows === 'number' ? opts.maxRows : 2;
        const expanded = Boolean(opts.expanded);
        const itemSelector = opts.itemSelector || ':scope > *';
        const nounSingular = opts.nounSingular || 'item';
        const nounPlural = opts.nounPlural || 'items';
        const fallbackMaxItems = typeof opts.fallbackMaxItems === 'number' ? opts.fallbackMaxItems : 8;
        const hasSearchQuery = Boolean(opts.hasSearchQuery);
        const onToggle = typeof opts.onToggle === 'function' ? opts.onToggle : null;

        const items = Array.from(container.querySelectorAll(itemSelector));
        items.forEach(function (el) {
            el.hidden = false;
        });

        if (overflowBar) {
            while (overflowBar.firstChild) overflowBar.removeChild(overflowBar.firstChild);
            overflowBar.hidden = true;
        }

        if (!items.length) return;

        const rect = container.getBoundingClientRect();
        const isVisible = container.offsetParent !== null && rect.width > 0;

        let hiddenCount = 0;
        let hasOverflow = false;

        if (isVisible) {
            const rowTops = [];
            const itemRowIndices = items.map(function (el) {
                const top = Math.round(el.getBoundingClientRect().top);
                let rowIdx = rowTops.findIndex(function (existingTop) {
                    return Math.abs(existingTop - top) <= 4;
                });
                if (rowIdx === -1) {
                    rowTops.push(top);
                    rowIdx = rowTops.length - 1;
                }
                return rowIdx;
            });

            hasOverflow = rowTops.length > maxRows;
            if (!hasOverflow) return;

            if (!expanded) {
                items.forEach(function (el, idx) {
                    if (itemRowIndices[idx] >= maxRows) {
                        el.hidden = true;
                        hiddenCount++;
                    }
                });
            }
        } else {
            hasOverflow = items.length > fallbackMaxItems;
            if (!hasOverflow) return;

            if (!expanded) {
                items.forEach(function (el, idx) {
                    if (idx >= fallbackMaxItems) {
                        el.hidden = true;
                        hiddenCount++;
                    }
                });
            }
        }

        if (!overflowBar) return;

        if (!expanded && hiddenCount > 0) {
            const badge = document.createElement('span');
            badge.className = 'ppn-overflow-badge';
            badge.textContent = '+' + hiddenCount + ' more ' + (hiddenCount === 1 ? nounSingular : nounPlural);

            const hint = document.createElement('span');
            hint.className = 'ppn-overflow-hint';
            hint.textContent = hasSearchQuery ? 'Keep typing to narrow or' : 'Search above or';

            const toggleBtn = document.createElement('button');
            toggleBtn.type = 'button';
            toggleBtn.className = 'ppn-overflow-toggle';
            toggleBtn.textContent = 'Show all (' + items.length + ')';
            if (onToggle) {
                toggleBtn.addEventListener('click', function () {
                    onToggle(true);
                });
            }

            overflowBar.appendChild(badge);
            overflowBar.appendChild(hint);
            overflowBar.appendChild(toggleBtn);
            overflowBar.hidden = false;
        } else if (expanded && hasOverflow) {
            const lessBtn = document.createElement('button');
            lessBtn.type = 'button';
            lessBtn.className = 'ppn-overflow-toggle';
            lessBtn.textContent = 'Show less';
            if (onToggle) {
                lessBtn.addEventListener('click', function () {
                    onToggle(false);
                });
            }
            overflowBar.appendChild(lessBtn);
            overflowBar.hidden = false;
        }
    }

    let allWizardCircles = [];
    let selectedWizardCircleIds = new Set();
    let wizardCirclesExpanded = false;

    let allWizardTags = [];
    let wizardTagsExpanded = false;

    let circlesRefreshPromise = null;
    let tagsRefreshPromise = null;

    function getWizardCircleSearchQuery() {
        const searchInput = document.getElementById('wiz-circle-search');
        return searchInput ? searchInput.value.trim() : '';
    }

    function getWizardTagSearchQuery() {
        const tagInput = document.getElementById('wiz-tag-input');
        return tagInput ? tagInput.value.trim() : '';
    }

    function getSelectedWizardTagNamesLower() {
        const chipsWrap = document.getElementById('wiz-tag-chips');
        const names = new Set();
        if (!chipsWrap) return names;
        chipsWrap.querySelectorAll('[data-wiz-tag-chip]').forEach(function (el) {
            const val = (el.getAttribute('data-wiz-tag-chip') || '').trim().toLowerCase();
            if (val) names.add(val);
        });
        return names;
    }

    function renderWizardCircleChips() {
        const chipsWrap = document.getElementById('wiz-circle-chips');
        if (!chipsWrap) return;

        while (chipsWrap.firstChild) chipsWrap.removeChild(chipsWrap.firstChild);

        const circleMap = new Map();
        allWizardCircles.forEach(function (c) {
            circleMap.set(String(c.id), c);
        });

        selectedWizardCircleIds.forEach(function (idStr) {
            const circle = circleMap.get(idStr);
            const name = circle ? circle.name : ('Circle #' + idStr);
            const color = circle && circle.color ? circle.color : '#B4F105';

            const chip = document.createElement('span');
            chip.className = 'ppn-chip active';
            chip.setAttribute('data-wiz-circle-chip', idStr);

            const dot = document.createElement('span');
            dot.className = 'legend-dot';
            dot.style.backgroundColor = color;

            const label = document.createElement('span');
            label.textContent = name;

            const removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.className = 'ppn-chip-remove text-white';
            removeBtn.setAttribute('aria-label', 'Remove circle ' + name);
            removeBtn.setAttribute('data-wiz-circle-remove', idStr);
            removeBtn.textContent = '×';

            const hiddenInput = document.createElement('input');
            hiddenInput.type = 'hidden';
            hiddenInput.name = 'circle_ids[]';
            hiddenInput.value = idStr;
            hiddenInput.dataset.circleName = name;

            chip.appendChild(dot);
            chip.appendChild(label);
            chip.appendChild(removeBtn);
            chip.appendChild(hiddenInput);
            chipsWrap.appendChild(chip);
        });
    }

    function syncWizardCircleGridSelection() {
        const grid = document.getElementById('wiz-circles-grid');
        if (!grid) return;
        grid.querySelectorAll('[data-wiz-circle-id]').forEach(function (btn) {
            const idStr = String(btn.getAttribute('data-wiz-circle-id') || '');
            const isSelected = selectedWizardCircleIds.has(idStr);
            btn.classList.toggle('is-selected', isSelected);
            btn.setAttribute('aria-pressed', isSelected ? 'true' : 'false');
        });
    }

    function toggleWizardCircle(idStr) {
        const key = String(idStr || '');
        if (!key) return;
        if (selectedWizardCircleIds.has(key)) {
            selectedWizardCircleIds.delete(key);
        } else {
            selectedWizardCircleIds.add(key);
        }
        syncWizardCircleGridSelection();
        renderWizardCircleChips();
    }

    function applyWizardCirclesRowLimit() {
        const grid = document.getElementById('wiz-circles-grid');
        const overflowBar = document.getElementById('wiz-circles-overflow');
        if (!grid) return;
        const query = getWizardCircleSearchQuery();
        applyTwoRowLimit(grid, overflowBar, {
            maxRows: 2,
            itemSelector: ':scope > .ppn-circle-pill',
            expanded: wizardCirclesExpanded,
            nounSingular: 'circle',
            nounPlural: 'circles',
            fallbackMaxItems: 6,
            hasSearchQuery: query !== '',
            onToggle: function (nextExpanded) {
                wizardCirclesExpanded = nextExpanded;
                applyWizardCirclesRowLimit();
            },
        });
    }

    function renderWizardCircles(circles, preselectedIds) {
        const grid = document.getElementById('wiz-circles-grid');
        const overflowBar = document.getElementById('wiz-circles-overflow');
        if (!grid) return;

        if (Array.isArray(circles)) {
            allWizardCircles = circles;
        }

        if (preselectedIds) {
            selectedWizardCircleIds = new Set(Array.from(preselectedIds).map(String));
        } else if (allWizardCircles.length > 0) {
            const validIds = new Set(allWizardCircles.map(function (c) { return String(c.id); }));
            Array.from(selectedWizardCircleIds).forEach(function (idStr) {
                if (!validIds.has(idStr)) {
                    selectedWizardCircleIds.delete(idStr);
                }
            });
        }

        while (grid.firstChild) grid.removeChild(grid.firstChild);

        if (!allWizardCircles.length) {
            if (overflowBar) overflowBar.hidden = true;
            const empty = document.createElement('div');
            empty.className = 'text-muted-green small';
            empty.textContent = 'No circles created yet. You can add circles under Circles & Tags.';
            grid.appendChild(empty);
            renderWizardCircleChips();
            return;
        }

        const rawQuery = getWizardCircleSearchQuery();
        const queryLower = rawQuery.toLowerCase();
        const filtered = queryLower === ''
            ? allWizardCircles
            : allWizardCircles.filter(function (circle) {
                const name = String(circle.name || '').toLowerCase();
                const desc = String(circle.description || '').toLowerCase();
                return name.indexOf(queryLower) !== -1 || desc.indexOf(queryLower) !== -1;
            });

        if (!filtered.length) {
            if (overflowBar) overflowBar.hidden = true;
            const empty = document.createElement('div');
            empty.className = 'text-muted-green small';
            empty.textContent = 'No circles match "' + rawQuery + '".';
            grid.appendChild(empty);
            renderWizardCircleChips();
            return;
        }

        filtered.forEach(function (circle) {
            const idStr = String(circle.id);
            const isSelected = selectedWizardCircleIds.has(idStr);

            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'ppn-circle-pill' + (isSelected ? ' is-selected' : '');
            btn.setAttribute('data-wiz-circle-id', idStr);
            btn.setAttribute('aria-pressed', isSelected ? 'true' : 'false');

            const dot = document.createElement('span');
            dot.className = 'legend-dot';
            dot.style.backgroundColor = circle.color || '#072F1F';

            const nameSpan = document.createElement('span');
            nameSpan.className = 'ppn-circle-pill-name';
            nameSpan.textContent = circle.name;

            const cadenceSpan = document.createElement('span');
            cadenceSpan.className = 'ppn-circle-pill-cadence';
            cadenceSpan.textContent = circle.cadence_days ? circle.cadence_days + 'd' : 'No cadence';

            const checkIcon = document.createElement('i');
            checkIcon.className = 'bi bi-check-lg ppn-circle-pill-check';
            checkIcon.setAttribute('aria-hidden', 'true');

            btn.appendChild(dot);
            btn.appendChild(nameSpan);
            btn.appendChild(cadenceSpan);
            btn.appendChild(checkIcon);
            grid.appendChild(btn);
        });

        renderWizardCircleChips();
        applyWizardCirclesRowLimit();
    }

    function syncWizardTagSuggestionStates() {
        const container = document.getElementById('wiz-tag-suggestions');
        if (!container) return;
        const selectedLower = getSelectedWizardTagNamesLower();
        container.querySelectorAll('[data-wiz-tag-suggestion]').forEach(function (btn) {
            const nameLower = String(btn.getAttribute('data-wiz-tag-suggestion') || '').trim().toLowerCase();
            const isSelected = selectedLower.has(nameLower);
            btn.classList.toggle('is-selected', isSelected);
            btn.setAttribute('aria-pressed', isSelected ? 'true' : 'false');
        });
    }

    function applyWizardTagsRowLimit() {
        const container = document.getElementById('wiz-tag-suggestions');
        const overflowBar = document.getElementById('wiz-tags-overflow');
        if (!container) return;
        const query = getWizardTagSearchQuery();
        applyTwoRowLimit(container, overflowBar, {
            maxRows: 2,
            itemSelector: ':scope > .ppn-chip',
            expanded: wizardTagsExpanded,
            nounSingular: 'tag',
            nounPlural: 'tags',
            fallbackMaxItems: 10,
            hasSearchQuery: query !== '',
            onToggle: function (nextExpanded) {
                wizardTagsExpanded = nextExpanded;
                applyWizardTagsRowLimit();
            },
        });
    }

    function renderWizardTags(tags) {
        const container = document.getElementById('wiz-tag-suggestions');
        const overflowBar = document.getElementById('wiz-tags-overflow');
        if (!container) return;

        if (Array.isArray(tags)) {
            allWizardTags = tags;
        }

        while (container.firstChild) container.removeChild(container.firstChild);

        if (!allWizardTags.length) {
            if (overflowBar) overflowBar.hidden = true;
            const empty = document.createElement('span');
            empty.className = 'text-muted-green small';
            empty.textContent = 'No saved tags yet. Type any new tag above and press Enter.';
            container.appendChild(empty);
            return;
        }

        const rawQuery = getWizardTagSearchQuery();
        const queryLower = rawQuery.toLowerCase();
        const filtered = queryLower === ''
            ? allWizardTags
            : allWizardTags.filter(function (tag) {
                const name = String(tag.name || '').toLowerCase();
                const desc = String(tag.description || '').toLowerCase();
                return name.indexOf(queryLower) !== -1 || desc.indexOf(queryLower) !== -1;
            });

        if (!filtered.length) {
            if (overflowBar) overflowBar.hidden = true;
            const empty = document.createElement('span');
            empty.className = 'text-muted-green small';
            empty.textContent = 'No matching saved tags — press Enter or click Add to create "' + rawQuery + '".';
            container.appendChild(empty);
            return;
        }

        const selectedLower = getSelectedWizardTagNamesLower();

        filtered.forEach(function (tag) {
            const isSelected = selectedLower.has(String(tag.name || '').trim().toLowerCase());
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'ppn-chip border-1' + (isSelected ? ' is-selected' : '');
            btn.setAttribute('data-wiz-tag-suggestion', tag.name);
            btn.setAttribute('aria-pressed', isSelected ? 'true' : 'false');

            const dot = document.createElement('span');
            dot.className = 'legend-dot';
            dot.style.backgroundColor = tag.color || '#072F1F';

            const nameSpan = document.createElement('span');
            nameSpan.textContent = tag.name;

            const checkIcon = document.createElement('i');
            checkIcon.className = 'bi bi-check-lg ppn-chip-check';
            checkIcon.setAttribute('aria-hidden', 'true');

            btn.appendChild(dot);
            btn.appendChild(nameSpan);
            btn.appendChild(checkIcon);
            container.appendChild(btn);
        });

        applyWizardTagsRowLimit();
    }

    function relayoutWizardSelectors() {
        applyWizardCirclesRowLimit();
        applyWizardTagsRowLimit();
    }

    let editCirclesExpanded = false;
    let editTagsExpanded = false;

    function filterAndClampEditCircles() {
        const list = document.getElementById('contact-circles-list');
        const overflowBar = document.getElementById('contact-circles-overflow');
        const searchInput = document.getElementById('contact-circle-search');
        if (!list) return;

        const existingEmpty = list.querySelector('[data-circle-search-empty]');
        if (existingEmpty) existingEmpty.remove();

        const query = searchInput ? searchInput.value.trim().toLowerCase() : '';
        const cols = Array.from(list.querySelectorAll('[data-circle-col]'));
        if (!cols.length) {
            if (overflowBar) overflowBar.hidden = true;
            return;
        }

        const matchingCols = [];
        cols.forEach(function (col) {
            const name = (col.getAttribute('data-circle-name') || col.textContent || '').toLowerCase();
            const matches = query === '' || name.indexOf(query) !== -1;
            col.hidden = !matches;
            col.classList.toggle('ppn-circle-match', matches);
            if (matches) matchingCols.push(col);
        });

        if (!matchingCols.length) {
            if (overflowBar) overflowBar.hidden = true;
            const empty = document.createElement('div');
            empty.className = 'col-12 text-muted-green small';
            empty.setAttribute('data-circle-search-empty', '1');
            empty.textContent = 'No circles match "' + (searchInput ? searchInput.value.trim() : '') + '".';
            list.appendChild(empty);
            return;
        }

        applyTwoRowLimit(list, overflowBar, {
            maxRows: 2,
            itemSelector: ':scope > [data-circle-col].ppn-circle-match',
            expanded: editCirclesExpanded,
            nounSingular: 'circle',
            nounPlural: 'circles',
            fallbackMaxItems: 4,
            hasSearchQuery: query !== '',
            onToggle: function (nextExpanded) {
                editCirclesExpanded = nextExpanded;
                filterAndClampEditCircles();
            },
        });
    }

    function filterAndClampEditTags() {
        const container = document.getElementById('contact-tag-suggestions');
        const overflowBar = document.getElementById('contact-tags-overflow');
        const tagInput = document.getElementById('contact-tag-input');
        const chipsWrap = document.getElementById('contact-tag-chips');
        if (!container) return;

        const existingEmpty = container.querySelector('[data-tag-search-empty]');
        if (existingEmpty) existingEmpty.remove();

        const selectedLower = new Set();
        if (chipsWrap) {
            chipsWrap.querySelectorAll('[data-tag-chip]').forEach(function (el) {
                const val = (el.getAttribute('data-tag-chip') || '').trim().toLowerCase();
                if (val) selectedLower.add(val);
            });
        }

        const rawQuery = tagInput ? tagInput.value.trim() : '';
        const queryLower = rawQuery.toLowerCase();
        const chips = Array.from(container.querySelectorAll('[data-tag-suggestion]'));
        if (!chips.length) {
            if (overflowBar) overflowBar.hidden = true;
            return;
        }

        const matchingChips = [];
        chips.forEach(function (btn) {
            const name = String(btn.getAttribute('data-tag-suggestion') || '');
            const nameLower = name.trim().toLowerCase();
            const isSelected = selectedLower.has(nameLower);
            btn.classList.toggle('is-selected', isSelected);
            btn.setAttribute('aria-pressed', isSelected ? 'true' : 'false');

            const matches = queryLower === '' || nameLower.indexOf(queryLower) !== -1;
            btn.hidden = !matches;
            btn.classList.toggle('ppn-tag-match', matches);
            if (matches) matchingChips.push(btn);
        });

        if (!matchingChips.length) {
            if (overflowBar) overflowBar.hidden = true;
            const empty = document.createElement('span');
            empty.className = 'text-muted-green small';
            empty.setAttribute('data-tag-search-empty', '1');
            empty.textContent = 'No matching saved tags — press Enter or click Add to create "' + rawQuery + '".';
            container.appendChild(empty);
            return;
        }

        applyTwoRowLimit(container, overflowBar, {
            maxRows: 2,
            itemSelector: ':scope > [data-tag-suggestion].ppn-tag-match',
            expanded: editTagsExpanded,
            nounSingular: 'tag',
            nounPlural: 'tags',
            fallbackMaxItems: 8,
            hasSearchQuery: rawQuery !== '',
            onToggle: function (nextExpanded) {
                editTagsExpanded = nextExpanded;
                filterAndClampEditTags();
            },
        });
    }

    function renderEditFormCircles(circles) {
        const list = document.getElementById('contact-circles-list');
        if (!list) return;

        const checkedIds = new Set(
            Array.from(list.querySelectorAll('input[name="circle_ids[]"]:checked')).map(function (cb) {
                return String(cb.value);
            })
        );

        while (list.firstChild) list.removeChild(list.firstChild);

        if (!circles.length) {
            const overflowBar = document.getElementById('contact-circles-overflow');
            if (overflowBar) overflowBar.hidden = true;
            const empty = document.createElement('div');
            empty.className = 'col-12 text-muted-green small';
            empty.textContent = 'No circles created yet. Click "+ Circle" above to add one.';
            list.appendChild(empty);
            return;
        }

        circles.forEach(function (circle) {
            const idStr = String(circle.id);
            const col = document.createElement('div');
            col.className = 'col-6';
            col.setAttribute('data-circle-col', '');
            col.setAttribute('data-circle-name', String(circle.name || '').toLowerCase());

            const checkWrap = document.createElement('div');
            checkWrap.className = 'form-check-custom mb-0';

            const input = document.createElement('input');
            input.className = 'form-check-input-custom';
            input.type = 'checkbox';
            input.name = 'circle_ids[]';
            input.value = idStr;
            input.id = 'circle-opt-' + idStr;
            input.checked = checkedIds.has(idStr);

            const label = document.createElement('label');
            label.className = 'form-check-label d-inline-flex align-items-center gap-2';
            label.setAttribute('for', 'circle-opt-' + idStr);

            const dot = document.createElement('span');
            dot.className = 'legend-dot';
            dot.style.backgroundColor = circle.color || '#072F1F';

            const text = document.createElement('span');
            text.textContent = circle.name;

            label.appendChild(dot);
            label.appendChild(text);
            checkWrap.appendChild(input);
            checkWrap.appendChild(label);
            col.appendChild(checkWrap);
            list.appendChild(col);
        });

        filterAndClampEditCircles();
    }

    function renderEditFormTags(tags) {
        const container = document.getElementById('contact-tag-suggestions');
        if (!container) return;

        while (container.firstChild) container.removeChild(container.firstChild);

        if (!tags.length) {
            const overflowBar = document.getElementById('contact-tags-overflow');
            if (overflowBar) overflowBar.hidden = true;
            const empty = document.createElement('span');
            empty.className = 'text-muted-green small';
            empty.textContent = 'No saved tags yet. Type a tag above or click "+ Tag".';
            container.appendChild(empty);
            return;
        }

        tags.forEach(function (tag) {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'ppn-chip border-1';
            btn.setAttribute('data-tag-suggestion', tag.name);

            const dot = document.createElement('span');
            dot.className = 'legend-dot';
            dot.style.backgroundColor = tag.color || '#072F1F';

            const text = document.createElement('span');
            text.textContent = tag.name;

            btn.appendChild(dot);
            btn.appendChild(text);
            container.appendChild(btn);
        });

        filterAndClampEditTags();
    }

    function populateFilterSelect(selectEl, items, defaultLabel) {
        if (!selectEl) return;
        const pendingValue = selectEl.dataset.pendingValue || '';
        const currentValue = selectEl.value || pendingValue;
        while (selectEl.firstChild) selectEl.removeChild(selectEl.firstChild);

        const defaultOpt = document.createElement('option');
        defaultOpt.value = '';
        defaultOpt.textContent = defaultLabel;
        selectEl.appendChild(defaultOpt);

        items.forEach(function (item) {
            const opt = document.createElement('option');
            opt.value = String(item.id);
            opt.textContent = item.name;
            selectEl.appendChild(opt);
        });

        if (currentValue && Array.from(selectEl.options).some(function (opt) { return opt.value === currentValue; })) {
            selectEl.value = currentValue;
        } else {
            selectEl.value = '';
        }
        delete selectEl.dataset.pendingValue;
    }

    function refreshWizardCircles() {
        if (circlesRefreshPromise) return circlesRefreshPromise;
        circlesRefreshPromise = fetchCircles().then(function (circles) {
            renderWizardCircles(circles);
            renderEditFormCircles(circles);
            populateFilterSelect(document.getElementById('contacts-circle-filter'), circles, 'All Circles');
            return circles;
        }).finally(function () {
            circlesRefreshPromise = null;
        });
        return circlesRefreshPromise;
    }

    function refreshWizardTags() {
        if (tagsRefreshPromise) return tagsRefreshPromise;
        tagsRefreshPromise = fetchTags().then(function (tags) {
            renderWizardTags(tags);
            renderEditFormTags(tags);
            populateFilterSelect(document.getElementById('contacts-tag-filter'), tags, 'All Tags');
            return tags;
        }).finally(function () {
            tagsRefreshPromise = null;
        });
        return tagsRefreshPromise;
    }

    const editCircleSearchEl = document.getElementById('contact-circle-search');
    if (editCircleSearchEl) {
        editCircleSearchEl.addEventListener('input', function () {
            editCirclesExpanded = false;
            filterAndClampEditCircles();
        });
        editCircleSearchEl.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();
            }
        });
    }

    const editTagInputEl = document.getElementById('contact-tag-input');
    if (editTagInputEl) {
        editTagInputEl.addEventListener('input', function () {
            editTagsExpanded = false;
            filterAndClampEditTags();
        });
    }

    document.addEventListener('ppn:contact-form-tags-changed', filterAndClampEditTags);
    if (contactForm) {
        filterAndClampEditCircles();
        filterAndClampEditTags();
    }

    if (wizardModalEl) {
        const wizCirclesGridEl = document.getElementById('wiz-circles-grid');
        const wizCircleChipsEl = document.getElementById('wiz-circle-chips');
        const wizCircleSearchEl = document.getElementById('wiz-circle-search');
        const wizCircleSearchClearEl = document.getElementById('wiz-circle-search-clear');
        const wizTagInputEl = document.getElementById('wiz-tag-input');

        if (wizCirclesGridEl) {
            wizCirclesGridEl.addEventListener('click', function (event) {
                const pill = event.target.closest('[data-wiz-circle-id]');
                if (!pill) return;
                event.preventDefault();
                toggleWizardCircle(pill.getAttribute('data-wiz-circle-id'));
            });
        }

        if (wizCircleChipsEl) {
            wizCircleChipsEl.addEventListener('click', function (event) {
                const removeBtn = event.target.closest('[data-wiz-circle-remove]');
                if (!removeBtn) return;
                event.preventDefault();
                const idStr = String(removeBtn.getAttribute('data-wiz-circle-remove') || '');
                if (selectedWizardCircleIds.has(idStr)) {
                    selectedWizardCircleIds.delete(idStr);
                    syncWizardCircleGridSelection();
                    renderWizardCircleChips();
                }
            });
        }

        if (wizCircleSearchEl) {
            wizCircleSearchEl.addEventListener('input', function () {
                if (wizCircleSearchClearEl) {
                    wizCircleSearchClearEl.hidden = wizCircleSearchEl.value.trim() === '';
                }
                wizardCirclesExpanded = false;
                renderWizardCircles();
            });

            wizCircleSearchEl.addEventListener('keydown', function (event) {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    const q = wizCircleSearchEl.value.trim().toLowerCase();
                    if (!q) return;
                    const matches = allWizardCircles.filter(function (c) {
                        const name = String(c.name || '').toLowerCase();
                        const desc = String(c.description || '').toLowerCase();
                        return name.indexOf(q) !== -1 || desc.indexOf(q) !== -1;
                    });
                    const exactMatch = matches.find(function (c) {
                        return String(c.name || '').trim().toLowerCase() === q;
                    });
                    const target = exactMatch || (matches.length === 1 ? matches[0] : null);
                    if (target) {
                        toggleWizardCircle(String(target.id));
                    }
                }
            });
        }

        if (wizCircleSearchClearEl && wizCircleSearchEl) {
            wizCircleSearchClearEl.addEventListener('click', function () {
                wizCircleSearchEl.value = '';
                wizCircleSearchClearEl.hidden = true;
                wizardCirclesExpanded = false;
                renderWizardCircles();
                wizCircleSearchEl.focus();
            });
        }

        if (wizTagInputEl) {
            wizTagInputEl.addEventListener('input', function () {
                wizardTagsExpanded = false;
                renderWizardTags();
            });
        }

        wizardModalEl.addEventListener('ppn:wizard-tags-changed', function () {
            syncWizardTagSuggestionStates();
        });

        wizardModalEl.addEventListener('ppn:wizard-did-reset', function () {
            selectedWizardCircleIds = new Set();
            wizardCirclesExpanded = false;
            wizardTagsExpanded = false;
            if (wizCircleSearchClearEl) {
                wizCircleSearchClearEl.hidden = true;
            }
            if (allWizardCircles.length > 0) {
                renderWizardCircles();
            } else {
                renderWizardCircleChips();
            }
            if (allWizardTags.length > 0) {
                renderWizardTags();
            }
        });

        wizardModalEl.addEventListener('ppn:wizard-step-changed', function (event) {
            if (event.detail && Number(event.detail.step) === 3) {
                relayoutWizardSelectors();
                if (typeof window.requestAnimationFrame === 'function') {
                    window.requestAnimationFrame(relayoutWizardSelectors);
                }
            }
        });

        wizardModalEl.addEventListener('shown.bs.modal', function () {
            relayoutWizardSelectors();
        });

        let resizeTimer = null;
        window.addEventListener('resize', function () {
            if (resizeTimer) clearTimeout(resizeTimer);
            resizeTimer = setTimeout(function () {
                if (wizardModalEl.classList.contains('show')) {
                    relayoutWizardSelectors();
                }
                if (contactForm) {
                    filterAndClampEditCircles();
                    filterAndClampEditTags();
                }
            }, 120);
        });

        wizardModalEl.addEventListener('show.bs.modal', function () {
            hideAlert(document.getElementById('wiz-api-error'));
            hideAlert(document.getElementById('wiz-api-success'));
            if (wizardModalEl.dataset.skipNextFetch === '1') {
                delete wizardModalEl.dataset.skipNextFetch;
                return;
            }
            refreshWizardCircles();
            refreshWizardTags();
        });

        if (wizardModalEl.getAttribute('data-open-on-load') === '1') {
            refreshWizardCircles();
            refreshWizardTags();
        }
    }

    function setWizardValue(selector, value) {
        if (!wizardForm) return;
        const el = wizardForm.querySelector(selector);
        if (!el) return;
        el.value = value || '';
        if (el._flatpickr) {
            if (value) {
                el._flatpickr.setDate(value, true);
            } else {
                el._flatpickr.clear();
            }
        }
    }

    function populateWizardRepeater(key, items, fillRowFn) {
        if (!wizardForm) return;
        const container = wizardForm.querySelector('[data-repeater="' + key + '"]');
        const tpl = wizardForm.querySelector('template[data-repeater-template="' + key + '"]');
        if (!container) return;

        const existingRows = Array.from(container.querySelectorAll('[data-repeater-item]'));
        existingRows.forEach(function (row, idx) {
            if (idx > 0 || (key === 'wiz_socials' && items.length === 0)) {
                row.remove();
            }
        });

        if (!items.length) {
            container.dataset.repeaterNextIndex = key === 'wiz_socials' ? '0' : '1';
            return;
        }

        items.forEach(function (item, idx) {
            let row = container.querySelectorAll('[data-repeater-item]')[idx];
            if (!row && tpl) {
                const wrapper = document.createElement('div');
                wrapper.innerHTML = tpl.innerHTML.replace(/__INDEX__/g, String(idx)).trim();
                row = wrapper.firstElementChild;
                if (row) {
                    container.appendChild(row);
                }
            }
            if (row) {
                fillRowFn(row, item);
            }
        });

        container.dataset.repeaterNextIndex = String(items.length);
    }

    async function openEditContactWizard(contactId) {
        if (!wizardModalEl || !wizardForm || !contactId) return;

        const pageAlert = document.getElementById('contacts-page-alert');

        try {
            const [contactResp, circles, tags] = await Promise.all([
                fetch('/api/v1/contacts/' + encodeURIComponent(contactId), {
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json' },
                }),
                fetchCircles(),
                fetchTags(),
            ]);

            if (handleAuthRedirect(contactResp.status)) return;

            const contactPayload = await contactResp.json().catch(function () { return null; });
            if (!contactResp.ok || !contactPayload || !contactPayload.data || !contactPayload.data.contact) {
                showAlert(pageAlert, extractApiError(contactPayload, 'Unable to load contact for editing.'), 'danger');
                return;
            }

            const contact = contactPayload.data.contact;

            wizardModalEl.dispatchEvent(new CustomEvent('ppn:wizard-reset'));

            const wizContactIdInput = wizardForm.querySelector('#wiz-contact-id');
            if (wizContactIdInput) wizContactIdInput.value = String(contact.id);
            wizardModalEl.dataset.editingContactId = String(contact.id);

            const wizTitleEl = wizardModalEl.querySelector('#contactWizardModalTitle');
            if (wizTitleEl) wizTitleEl.textContent = wizardModalEl.getAttribute('data-edit-title') || 'Edit Contact';
            const wizSubtitleEl = wizardModalEl.querySelector('#wiz-subtitle');
            if (wizSubtitleEl) wizSubtitleEl.textContent = 'Edit any section and click Save Changes at any time.';
            const wizReviewQ = wizardModalEl.querySelector('#wiz-review-question');
            if (wizReviewQ) wizReviewQ.textContent = 'Ready to save your changes?';
            const wizPhotoUrlEl = document.getElementById('wiz-photo-url');
            if (wizPhotoUrlEl) wizPhotoUrlEl.classList.remove('is-invalid-custom');
            const wizPhotoUrlErrEl = document.getElementById('wiz-photo-url-error');
            if (wizPhotoUrlErrEl) wizPhotoUrlErrEl.hidden = true;

            const btnSubmit = document.getElementById('wiz-btn-submit');
            if (btnSubmit) {
                btnSubmit.textContent = '';
                const sIcon = document.createElement('i');
                sIcon.className = 'bi bi-check-lg';
                btnSubmit.appendChild(sIcon);
                btnSubmit.appendChild(document.createTextNode(' Update Contact'));
            }
            const btnSaveNow = document.getElementById('wiz-btn-save-now');
            if (btnSaveNow) {
                btnSaveNow.textContent = '';
                const nIcon = document.createElement('i');
                nIcon.className = 'bi bi-check2';
                btnSaveNow.appendChild(nIcon);
                btnSaveNow.appendChild(document.createTextNode(' Save Changes'));
            }

            // Step 1: Identity & Photo
            const wizPhotoPreview = document.getElementById('wiz-photo-preview');
            if (wizPhotoPreview) {
                wizPhotoPreview.src = contact.photo_url || wizPhotoPreview.getAttribute('data-default-src') || '';
            }
            const photoUrlValue = contact.photo_url && /^https?:\/\//i.test(contact.photo_url)
                ? contact.photo_url
                : '';
            setWizardValue('#wiz-photo-url', photoUrlValue);
            setWizardValue('#wiz-full-name', contact.full_name || '');
            setWizardValue('#wiz-nickname', contact.nickname || '');
            setWizardValue('#wiz-job-title', contact.job_title || '');
            setWizardValue('#wiz-company', contact.company || '');
            setWizardValue('#wiz-gender', contact.gender || '');
            setWizardValue('#wiz-bio', contact.bio || '');

            // Step 2: Phones, Emails, Addresses
            populateWizardRepeater('wiz_phones', contact.phones || [], function (row, phone) {
                const typeSel = row.querySelector('select');
                const numInp = row.querySelector('input[type="tel"]');
                if (typeSel) typeSel.value = phone.type || 'Mobile';
                if (numInp) numInp.value = phone.number || '';
            });

            populateWizardRepeater('wiz_emails', contact.emails || [], function (row, email) {
                const typeSel = row.querySelector('select');
                const addrInp = row.querySelector('input[type="email"]');
                if (typeSel) typeSel.value = email.type || 'Personal';
                if (addrInp) addrInp.value = email.address || '';
            });

            const addresses = contact.addresses || [];
            populateWizardRepeater('wiz_addresses', addresses, function (card, addr) {
                const labelSel = card.querySelector('select');
                const parts = card.querySelectorAll('[data-address-part]');
                if (labelSel) labelSel.value = addr.label || 'Home';
                if (parts[0]) parts[0].value = addr.street || '';
                if (parts[1]) parts[1].value = addr.city || '';
                if (parts[2]) parts[2].value = addr.state || '';
                if (parts[3]) parts[3].value = addr.country || '';
                if (parts[4]) parts[4].value = addr.postal_code || '';
                if (parts[0]) parts[0].dispatchEvent(new Event('input', { bubbles: true }));
            });

            const addressSection = document.getElementById('wiz-address-section');
            const toggleAddressBtn = document.getElementById('wiz-toggle-address-btn');
            if (addressSection && toggleAddressBtn && addresses.length > 0) {
                addressSection.hidden = false;
                toggleAddressBtn.setAttribute('aria-expanded', 'true');
                toggleAddressBtn.textContent = '';
                const upIcon = document.createElement('i');
                upIcon.className = 'bi bi-chevron-up';
                toggleAddressBtn.appendChild(upIcon);
                toggleAddressBtn.appendChild(document.createTextNode(' Hide Physical Address'));
            }

            // Step 3: Circles, Tags & Cadence
            renderWizardCircles(circles, (contact.circles || []).map(function (c) { return c.id; }));
            renderWizardTags(tags);
            (contact.tags || []).forEach(function (tag) {
                wizardModalEl.dispatchEvent(new CustomEvent('ppn:wizard-add-tag', { detail: tag.name }));
            });

            const wizCadenceEnabled = document.getElementById('wiz-cadence-enabled');
            const wizCadenceSelect = document.getElementById('wiz-cadence-select');
            const wizCadenceCustom = document.getElementById('wiz-cadence-custom-days');
            if (wizCadenceEnabled) {
                wizCadenceEnabled.checked = Boolean(contact.cadence_enabled);
                wizCadenceEnabled.dispatchEvent(new Event('change', { bubbles: true }));
            }
            if (wizCadenceSelect) {
                const presets = ['7', '14', '30', '60', '90', '180'];
                if (contact.cadence_mode === 'custom' && contact.cadence_days) {
                    const daysStr = String(contact.cadence_days);
                    if (presets.includes(daysStr)) {
                        wizCadenceSelect.value = daysStr;
                    } else {
                        wizCadenceSelect.value = 'custom';
                        if (wizCadenceCustom) wizCadenceCustom.value = daysStr;
                    }
                } else {
                    wizCadenceSelect.value = 'circle_default';
                }
                wizCadenceSelect.dispatchEvent(new Event('change', { bubbles: true }));
            }
            setWizardValue('#wiz-next-checkin', contact.next_checkin_date || '');
            setWizardValue('#wiz-next-checkin-time', contact.next_checkin_time || '');

            // Step 4: Dates, Socials & Custom Attributes
            setWizardValue('#wiz-birthday', contact.birthday || '');
            setWizardValue('#wiz-anniversary', contact.anniversary || '');

            const standardKeys = ['linkedin', 'instagram', 'x', 'website'];
            const extraSocials = [];
            const seenStandard = new Set();
            (contact.socials || []).forEach(function (social) {
                const key = String(social.platform || '').toLowerCase();
                if (standardKeys.includes(key) && !seenStandard.has(key)) {
                    seenStandard.add(key);
                    setWizardValue('[name="socials[' + key + ']"]', social.url || '');
                } else {
                    extraSocials.push(social);
                }
            });
            populateWizardRepeater('wiz_socials', extraSocials, function (row, social) {
                const inputs = row.querySelectorAll('input');
                if (inputs[0]) inputs[0].value = social.platform || '';
                if (inputs[1]) inputs[1].value = social.url || '';
            });

            populateWizardRepeater('wiz_custom_attributes', contact.custom_attributes || [], function (row, attr) {
                const inputs = row.querySelectorAll('input');
                if (inputs[0]) inputs[0].value = attr.name || '';
                if (inputs[1]) inputs[1].value = attr.value || '';
            });

            wizardModalEl.dispatchEvent(new CustomEvent('ppn:wizard-go-step', { detail: 1 }));
            wizardModalEl.dataset.skipNextReset = '1';
            wizardModalEl.dataset.skipNextFetch = '1';

            if (typeof bootstrap !== 'undefined') {
                bootstrap.Modal.getOrCreateInstance(wizardModalEl).show();
            }
        } catch (err) {
            showAlert(pageAlert, 'Network error while loading contact details.', 'danger');
        }
    }

    document.addEventListener('click', function (event) {
        const editTrigger = event.target.closest('[data-edit-contact-id]');
        if (!editTrigger) return;
        event.preventDefault();
        openEditContactWizard(editTrigger.getAttribute('data-edit-contact-id'));
    });

    if (wizardModalEl) {
        const initialEditId = (wizardModalEl.getAttribute('data-edit-contact-id') || '').trim();
        if (initialEditId !== '') {
            openEditContactWizard(initialEditId);
        }
    }

    document.addEventListener('ppn:circles-updated', refreshWizardCircles);
    document.addEventListener('ppn:tags-updated', refreshWizardTags);

    // -----------------------------------------------------------------
    // 2. Shared Payload & FormData Builders (Wizard & Create/Edit Form)
    // -----------------------------------------------------------------
    function buildContactPayload(form, isEdit, isWizard) {
        const payload = {};

        const coreFields = [
            'full_name',
            'nickname',
            'photo_url',
            'gender',
            'company',
            'job_title',
            'birthday',
            'anniversary',
            'bio',
            'next_checkin_date',
            'next_checkin_time',
        ];
        coreFields.forEach(function (field) {
            const input = form.querySelector('[name="' + field + '"]');
            if (input) {
                const trimmed = input.value.trim();
                payload[field] = trimmed === '' ? null : trimmed;
            }
        });

        const cadenceToggle = form.querySelector('input[name="cadence_enabled"]');
        const cadenceSelect = form.querySelector('select[name="cadence_days"]');
        const cadenceCustom = form.querySelector('input[name="cadence_custom_days"]');
        const cadenceEnabled = cadenceToggle ? Boolean(cadenceToggle.checked) : true;

        payload.cadence_enabled = cadenceEnabled;
        if (cadenceEnabled && cadenceSelect) {
            const selVal = cadenceSelect.value;
            if (selVal === 'circle_default') {
                payload.cadence_mode = 'circle_default';
                payload.cadence_days = null;
            } else if (selVal === 'custom') {
                const parsedCustom = cadenceCustom ? parseInt(cadenceCustom.value.trim(), 10) : NaN;
                payload.cadence_mode = 'custom';
                payload.cadence_days = Number.isNaN(parsedCustom) ? null : parsedCustom;
            } else {
                const parsedPreset = parseInt(selVal, 10);
                payload.cadence_mode = 'custom';
                payload.cadence_days = Number.isNaN(parsedPreset) ? null : parsedPreset;
            }
        } else {
            payload.cadence_mode = 'circle_default';
            payload.cadence_days = null;
        }

        const removePhotoInput = form.querySelector('input[name="remove_photo"]');
        if (removePhotoInput && removePhotoInput.value === '1') {
            payload.remove_photo = true;
        }

        const phoneKey = isWizard ? 'wiz_phones' : 'phones';
        const phones = [];
        form.querySelectorAll('[data-repeater="' + phoneKey + '"] [data-repeater-item]').forEach(function (row) {
            const typeEl = row.querySelector('select');
            const numEl = row.querySelector('input[type="tel"]');
            const num = numEl ? numEl.value.trim() : '';
            if (!num) return;
            phones.push({
                type: typeEl ? typeEl.value : 'Mobile',
                number: num,
            });
        });
        payload.phones = phones;

        const emailKey = isWizard ? 'wiz_emails' : 'emails';
        const emails = [];
        form.querySelectorAll('[data-repeater="' + emailKey + '"] [data-repeater-item]').forEach(function (row) {
            const typeEl = row.querySelector('select');
            const addrEl = row.querySelector('input[type="email"]');
            const addr = addrEl ? addrEl.value.trim() : '';
            if (!addr) return;
            emails.push({
                type: typeEl ? typeEl.value : 'Personal',
                address: addr,
            });
        });
        payload.emails = emails;

        const addressKey = isWizard ? 'wiz_addresses' : 'addresses';
        const addresses = [];
        form.querySelectorAll('[data-repeater="' + addressKey + '"] [data-repeater-item]').forEach(function (card) {
            const labelEl = card.querySelector('select');
            const inputs = card.querySelectorAll('[data-address-part]');
            const street = inputs[0] ? inputs[0].value.trim() : '';
            const city = inputs[1] ? inputs[1].value.trim() : '';
            const state = inputs[2] ? inputs[2].value.trim() : '';
            const country = inputs[3] ? inputs[3].value.trim() : '';
            const postal = inputs[4] ? inputs[4].value.trim() : '';

            if (!street && !city && !state && !country && !postal) return;

            addresses.push({
                label: labelEl ? labelEl.value : 'Home',
                street: street,
                city: city,
                state: state,
                country: country,
                postal_code: postal,
            });
        });
        payload.addresses = addresses;

        const socialKeys = ['linkedin', 'instagram', 'x', 'facebook', 'website'];
        const socialsMap = {};
        let hasStandardSocial = false;
        socialKeys.forEach(function (key) {
            const inp = form.querySelector('[name="socials[' + key + ']"]');
            if (!inp) return;
            const val = inp.value.trim();
            if (val) {
                socialsMap[key] = val;
                hasStandardSocial = true;
            }
        });
        payload.socials = hasStandardSocial ? socialsMap : [];

        const socialKey = isWizard ? 'wiz_socials' : 'socials';
        const extraSocials = [];
        form.querySelectorAll('[data-repeater="' + socialKey + '"] [data-repeater-item]').forEach(function (row) {
            const inputs = row.querySelectorAll('input');
            const platform = inputs[0] ? inputs[0].value.trim() : '';
            const url = inputs[1] ? inputs[1].value.trim() : '';
            if (!url) return;
            extraSocials.push({
                platform: platform || 'Other',
                url: url,
            });
        });
        payload.extra_socials = extraSocials;

        const attrKey = isWizard ? 'wiz_custom_attributes' : 'custom_attributes';
        const customAttributes = [];
        form.querySelectorAll('[data-repeater="' + attrKey + '"] [data-repeater-item]').forEach(function (row) {
            const inputs = row.querySelectorAll('input');
            const name = inputs[0] ? inputs[0].value.trim() : '';
            const value = inputs[1] ? inputs[1].value.trim() : '';
            if (!name || !value) return;
            customAttributes.push({
                name: name,
                value: value,
            });
        });
        payload.custom_attributes = customAttributes;

        const circleIdsSet = new Set();
        form.querySelectorAll('input[name="circle_ids[]"]:checked, input[type="hidden"][name="circle_ids[]"]').forEach(function (cb) {
            const parsed = parseInt(cb.value, 10);
            if (!Number.isNaN(parsed) && parsed > 0) {
                circleIdsSet.add(parsed);
            }
        });
        payload.circle_ids = Array.from(circleIdsSet);

        const tags = [];
        form.querySelectorAll('input[name="tags[]"]').forEach(function (inp) {
            const tagVal = inp.value.trim();
            if (tagVal) {
                tags.push(tagVal);
            }
        });
        payload.tags = tags;

        return payload;
    }

    function stepForApiErrorKey(fieldKey) {
        const key = String(fieldKey || '').split('.')[0];
        if (['full_name', 'nickname', 'photo_url', 'photo', 'gender', 'company', 'job_title', 'bio'].includes(key)) {
            return 1;
        }
        if (['phones', 'emails', 'addresses'].includes(key)) {
            return 2;
        }
        if (['circle_ids', 'circles', 'tag_ids', 'tags', 'cadence_enabled', 'cadence_mode', 'cadence_days', 'next_checkin_date', 'next_checkin_time'].includes(key)) {
            return 3;
        }
        if (['birthday', 'anniversary', 'socials', 'extra_socials', 'custom_attributes'].includes(key)) {
            return 4;
        }
        return null;
    }

    function buildContactFormData(form, isEdit, isWizard) {
        const fd = new FormData();
        if (isEdit) {
            fd.append('_method', 'PUT');
        }

        const coreFields = [
            'full_name',
            'nickname',
            'photo_url',
            'gender',
            'company',
            'job_title',
            'birthday',
            'anniversary',
            'bio',
            'next_checkin_date',
            'next_checkin_time',
        ];
        coreFields.forEach(function (field) {
            const input = form.querySelector('[name="' + field + '"]');
            if (input) {
                fd.append(field, input.value.trim());
            }
        });

        const cadenceToggle = form.querySelector('input[name="cadence_enabled"]');
        const cadenceSelect = form.querySelector('select[name="cadence_days"]');
        const cadenceCustom = form.querySelector('input[name="cadence_custom_days"]');
        const cadenceEnabled = cadenceToggle ? cadenceToggle.checked : true;

        fd.append('cadence_enabled', cadenceEnabled ? '1' : '0');
        if (cadenceEnabled && cadenceSelect) {
            const selVal = cadenceSelect.value;
            if (selVal === 'circle_default') {
                fd.append('cadence_mode', 'circle_default');
                fd.append('cadence_days', '');
            } else if (selVal === 'custom') {
                fd.append('cadence_mode', 'custom');
                fd.append('cadence_days', cadenceCustom ? cadenceCustom.value.trim() : '');
            } else {
                fd.append('cadence_mode', 'custom');
                fd.append('cadence_days', selVal);
            }
        } else {
            fd.append('cadence_mode', 'circle_default');
            fd.append('cadence_days', '');
        }

        const photoInput = form.querySelector('input[name="photo"]');
        if (photoInput && photoInput.files && photoInput.files[0]) {
            fd.append('photo', photoInput.files[0]);
        }

        const removePhotoInput = form.querySelector('input[name="remove_photo"]');
        if (removePhotoInput && removePhotoInput.value === '1') {
            fd.append('remove_photo', '1');
        }

        const phoneKey = isWizard ? 'wiz_phones' : 'phones';
        let phoneIdx = 0;
        form.querySelectorAll('[data-repeater="' + phoneKey + '"] [data-repeater-item]').forEach(function (row) {
            const typeEl = row.querySelector('select');
            const numEl = row.querySelector('input[type="tel"]');
            const num = numEl ? numEl.value.trim() : '';
            if (!num) return;
            fd.append('phones[' + phoneIdx + '][type]', typeEl ? typeEl.value : 'Mobile');
            fd.append('phones[' + phoneIdx + '][number]', num);
            phoneIdx++;
        });
        if (isEdit && phoneIdx === 0) {
            fd.append('phones', '');
        }

        const emailKey = isWizard ? 'wiz_emails' : 'emails';
        let emailIdx = 0;
        form.querySelectorAll('[data-repeater="' + emailKey + '"] [data-repeater-item]').forEach(function (row) {
            const typeEl = row.querySelector('select');
            const addrEl = row.querySelector('input[type="email"]');
            const addr = addrEl ? addrEl.value.trim() : '';
            if (!addr) return;
            fd.append('emails[' + emailIdx + '][type]', typeEl ? typeEl.value : 'Personal');
            fd.append('emails[' + emailIdx + '][address]', addr);
            emailIdx++;
        });
        if (isEdit && emailIdx === 0) {
            fd.append('emails', '');
        }

        const addressKey = isWizard ? 'wiz_addresses' : 'addresses';
        let addrIdx = 0;
        form.querySelectorAll('[data-repeater="' + addressKey + '"] [data-repeater-item]').forEach(function (card) {
            const labelEl = card.querySelector('select');
            const inputs = card.querySelectorAll('[data-address-part]');
            const street = inputs[0] ? inputs[0].value.trim() : '';
            const city = inputs[1] ? inputs[1].value.trim() : '';
            const state = inputs[2] ? inputs[2].value.trim() : '';
            const country = inputs[3] ? inputs[3].value.trim() : '';
            const postal = inputs[4] ? inputs[4].value.trim() : '';

            if (!street && !city && !state && !country && !postal) return;

            fd.append('addresses[' + addrIdx + '][label]', labelEl ? labelEl.value : 'Home');
            fd.append('addresses[' + addrIdx + '][street]', street);
            fd.append('addresses[' + addrIdx + '][city]', city);
            fd.append('addresses[' + addrIdx + '][state]', state);
            fd.append('addresses[' + addrIdx + '][country]', country);
            fd.append('addresses[' + addrIdx + '][postal_code]', postal);
            addrIdx++;
        });
        if (isEdit && addrIdx === 0) {
            fd.append('addresses', '');
        }

        const socialKeys = ['linkedin', 'instagram', 'x', 'facebook', 'website'];
        let hasStandardSocial = false;
        socialKeys.forEach(function (key) {
            const inp = form.querySelector('[name="socials[' + key + ']"]');
            if (!inp) return;
            const val = inp.value.trim();
            if (val) {
                fd.append('socials[' + key + ']', val);
                hasStandardSocial = true;
            }
        });

        const socialKey = isWizard ? 'wiz_socials' : 'socials';
        let extraSocialIdx = 0;
        form.querySelectorAll('[data-repeater="' + socialKey + '"] [data-repeater-item]').forEach(function (row) {
            const inputs = row.querySelectorAll('input');
            const platform = inputs[0] ? inputs[0].value.trim() : '';
            const url = inputs[1] ? inputs[1].value.trim() : '';
            if (!url) return;
            fd.append('extra_socials[' + extraSocialIdx + '][platform]', platform || 'Other');
            fd.append('extra_socials[' + extraSocialIdx + '][url]', url);
            extraSocialIdx++;
        });
        if (isEdit && !hasStandardSocial && extraSocialIdx === 0) {
            fd.append('socials', '');
            fd.append('extra_socials', '');
        }

        const attrKey = isWizard ? 'wiz_custom_attributes' : 'custom_attributes';
        let attrIdx = 0;
        form.querySelectorAll('[data-repeater="' + attrKey + '"] [data-repeater-item]').forEach(function (row) {
            const inputs = row.querySelectorAll('input');
            const name = inputs[0] ? inputs[0].value.trim() : '';
            const value = inputs[1] ? inputs[1].value.trim() : '';
            if (!name || !value) return;
            fd.append('custom_attributes[' + attrIdx + '][name]', name);
            fd.append('custom_attributes[' + attrIdx + '][value]', value);
            attrIdx++;
        });
        if (isEdit && attrIdx === 0) {
            fd.append('custom_attributes', '');
        }

        const circleIdsSet = new Set();
        form.querySelectorAll('input[name="circle_ids[]"]:checked, input[type="hidden"][name="circle_ids[]"]').forEach(function (cb) {
            const parsed = parseInt(cb.value, 10);
            if (!Number.isNaN(parsed) && parsed > 0) {
                circleIdsSet.add(String(parsed));
            }
        });
        if (circleIdsSet.size > 0) {
            circleIdsSet.forEach(function (idStr) {
                fd.append('circle_ids[]', idStr);
            });
        } else if (isEdit) {
            fd.append('circle_ids', '');
        }

        const tagInputs = form.querySelectorAll('input[name="tags[]"]');
        if (tagInputs.length > 0) {
            tagInputs.forEach(function (inp) {
                if (inp.value.trim()) {
                    fd.append('tags[]', inp.value.trim());
                }
            });
        } else if (isEdit) {
            fd.append('tags', '');
        }

        return fd;
    }

    // -----------------------------------------------------------------
    // 3. Wizard Form Submission (Create POST / Edit PUT /api/v1/contacts)
    // -----------------------------------------------------------------
    if (wizardForm && wizardModalEl) {
        const wizErrorEl = document.getElementById('wiz-api-error');
        const wizSuccessEl = document.getElementById('wiz-api-success');
        const btnSaveNow = document.getElementById('wiz-btn-save-now');
        const btnSaveAnother = document.getElementById('wiz-btn-save-another');
        const btnSubmit = document.getElementById('wiz-btn-submit');
        const wizRemovePhotoFlag = document.getElementById('wiz-remove-photo-flag');
        const wizPhotoRemoveBtn = document.getElementById('wiz-photo-remove');
        const wizPhotoUrlInput = document.getElementById('wiz-photo-url');
        const wizPhotoUrlErrorEl = document.getElementById('wiz-photo-url-error');
        const wizPhotoPreviewImg = document.getElementById('wiz-photo-preview');
        const wizModalBody = wizardModalEl.querySelector('.modal-body');

        function setPhotoUrlError(show) {
            if (wizPhotoUrlInput) {
                wizPhotoUrlInput.classList.toggle('is-invalid-custom', Boolean(show));
            }
            if (wizPhotoUrlErrorEl) {
                wizPhotoUrlErrorEl.hidden = !show;
            }
        }

        function syncPhotoPreviewFromUrl(urlInput, previewImg, removeFlag) {
            if (!urlInput || !previewImg) return;
            const val = urlInput.value.trim();
            const defaultSrc = previewImg.getAttribute('data-default-src') || '';
            if (val === '') {
                previewImg.src = defaultSrc;
                setPhotoUrlError(false);
            } else if (/^https?:\/\/.+/i.test(val)) {
                previewImg.src = val;
                if (removeFlag) removeFlag.value = '0';
                setPhotoUrlError(false);
            } else {
                previewImg.src = defaultSrc;
                setPhotoUrlError(true);
            }
        }

        if (wizPhotoUrlInput && wizPhotoPreviewImg) {
            wizPhotoUrlInput.addEventListener('input', function () {
                syncPhotoPreviewFromUrl(wizPhotoUrlInput, wizPhotoPreviewImg, wizRemovePhotoFlag);
            });
            wizPhotoUrlInput.addEventListener('change', function () {
                syncPhotoPreviewFromUrl(wizPhotoUrlInput, wizPhotoPreviewImg, wizRemovePhotoFlag);
            });
        }

        if (wizPhotoRemoveBtn) {
            wizPhotoRemoveBtn.addEventListener('click', function () {
                if (wizPhotoUrlInput) wizPhotoUrlInput.value = '';
                if (wizPhotoPreviewImg) {
                    wizPhotoPreviewImg.src = wizPhotoPreviewImg.getAttribute('data-default-src') || '';
                }
                if (wizRemovePhotoFlag) wizRemovePhotoFlag.value = '1';
                setPhotoUrlError(false);
            });
        }

        let isWizardSubmitting = false;

        async function submitContactWizard(triggerBtn) {
            if (isWizardSubmitting) return;
            isWizardSubmitting = true;

            const submitButtons = [btnSaveNow, btnSaveAnother, btnSubmit].filter(Boolean);
            let activeBtn = null;
            let originalBtnNodes = null;

            try {
                hideAlert(wizErrorEl);
                hideAlert(wizSuccessEl);

                const fullNameInput = wizardForm.querySelector('#wiz-full-name');
                const fullNameErrorEl = wizardForm.querySelector('#wiz-full-name-error');
                if (!fullNameInput || !fullNameInput.value.trim()) {
                    if (fullNameInput) fullNameInput.classList.add('is-invalid-custom');
                    if (fullNameErrorEl) fullNameErrorEl.hidden = false;
                    wizardModalEl.dispatchEvent(new CustomEvent('ppn:wizard-go-step', { detail: 1 }));
                    showAlert(wizErrorEl, 'Please enter a full name before saving.', 'danger');
                    if (wizModalBody) wizModalBody.scrollTop = 0;
                    if (fullNameInput) fullNameInput.focus();
                    return;
                }
                if (fullNameInput) fullNameInput.classList.remove('is-invalid-custom');
                if (fullNameErrorEl) fullNameErrorEl.hidden = true;

                if (wizPhotoUrlInput) {
                    const urlVal = wizPhotoUrlInput.value.trim();
                    if (urlVal !== '' && !/^https?:\/\/.+/i.test(urlVal)) {
                        setPhotoUrlError(true);
                        wizardModalEl.dispatchEvent(new CustomEvent('ppn:wizard-go-step', { detail: 1 }));
                        showAlert(
                            wizErrorEl,
                            'Please enter a valid direct image URL starting with http:// or https:// (base64 data: links are not supported).',
                            'danger'
                        );
                        if (wizModalBody) wizModalBody.scrollTop = 0;
                        wizPhotoUrlInput.focus();
                        return;
                    }
                    setPhotoUrlError(false);
                }

                const wizContactIdInput = wizardForm.querySelector('#wiz-contact-id');
                const editContactId = (wizContactIdInput ? wizContactIdInput.value.trim() : '')
                    || (wizardModalEl.dataset.editingContactId || '').trim();
                const isEdit = editContactId !== '';

                const saveAnother = !isEdit && Boolean(triggerBtn && triggerBtn.id === 'wiz-btn-save-another');
                activeBtn = triggerBtn || (btnSubmit && !btnSubmit.hidden ? btnSubmit : btnSaveNow);
                originalBtnNodes = activeBtn
                    ? Array.from(activeBtn.childNodes).map(function (node) { return node.cloneNode(true); })
                    : null;

                submitButtons.forEach(function (btn) { btn.disabled = true; });
                if (activeBtn) {
                    activeBtn.textContent = isEdit ? 'Updating...' : 'Saving...';
                }

                const endpoint = isEdit
                    ? '/api/v1/contacts/' + encodeURIComponent(editContactId)
                    : (wizardForm.getAttribute('action') || '/api/v1/contacts');

                const photoFileInput = wizardForm.querySelector('input[name="photo"]');
                const hasFileUpload = Boolean(photoFileInput && photoFileInput.files && photoFileInput.files[0]);

                const fetchOptions = hasFileUpload
                    ? {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: { 'Accept': 'application/json' },
                        body: buildContactFormData(wizardForm, isEdit, true),
                    }
                    : {
                        method: isEdit ? 'PUT' : 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                        },
                        body: JSON.stringify(buildContactPayload(wizardForm, isEdit, true)),
                    };

                const response = await fetch(endpoint, fetchOptions);

                if (handleAuthRedirect(response.status)) return;

                const payload = await response.json().catch(function () { return null; });
                if (!response.ok) {
                    const errorStep = payload && payload.errors && typeof payload.errors === 'object'
                        ? stepForApiErrorKey(Object.keys(payload.errors)[0])
                        : null;
                    if (errorStep !== null) {
                        wizardModalEl.dispatchEvent(new CustomEvent('ppn:wizard-go-step', { detail: errorStep }));
                    }
                    showAlert(wizErrorEl, extractApiError(payload, 'Unable to save contact.'), 'danger');
                    if (wizModalBody) wizModalBody.scrollTop = 0;
                    if (wizErrorEl && typeof wizErrorEl.scrollIntoView === 'function') {
                        wizErrorEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                    }
                    return;
                }

                const savedName = payload && payload.data && payload.data.contact
                    ? payload.data.contact.full_name
                    : fullNameInput.value.trim();

                document.dispatchEvent(new CustomEvent('ppn:contacts-updated', { detail: payload ? payload.data : null }));

                if (saveAnother) {
                    wizardModalEl.dispatchEvent(new CustomEvent('ppn:wizard-reset'));
                    refreshWizardCircles();
                    refreshWizardTags();
                    showAlert(wizSuccessEl, 'Contact "' + savedName + '" saved! Ready to add another.', 'success');
                } else {
                    delete wizardModalEl.dataset.editingContactId;
                    if (typeof bootstrap !== 'undefined') {
                        bootstrap.Modal.getOrCreateInstance(wizardModalEl).hide();
                    }
                    const pageAlert = document.getElementById('contacts-page-alert');
                    if (pageAlert) {
                        showAlert(
                            pageAlert,
                            isEdit
                                ? 'Contact "' + savedName + '" updated successfully.'
                                : 'Contact "' + savedName + '" created successfully.',
                            'success'
                        );
                        window.scrollTo({ top: 0, behavior: 'smooth' });
                    } else {
                        window.location.href = '/contacts';
                    }
                }
            } catch (err) {
                if (typeof console !== 'undefined' && typeof console.error === 'function') {
                    console.error('[PPN] Save contact failed:', err);
                }
                const message = err && err.message
                    ? 'Error saving contact: ' + err.message
                    : 'Network error while saving contact.';
                showAlert(wizErrorEl, message, 'danger');
                if (wizModalBody) wizModalBody.scrollTop = 0;
                if (wizErrorEl && typeof wizErrorEl.scrollIntoView === 'function') {
                    wizErrorEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                }
            } finally {
                if (activeBtn && originalBtnNodes) {
                    while (activeBtn.firstChild) activeBtn.removeChild(activeBtn.firstChild);
                    originalBtnNodes.forEach(function (node) { activeBtn.appendChild(node); });
                }
                submitButtons.forEach(function (btn) { btn.disabled = false; });
                isWizardSubmitting = false;
            }
        }

        document.addEventListener('click', function (event) {
            const saveBtn = event.target.closest('#wiz-btn-save-now, #wiz-btn-save-another, #wiz-btn-submit');
            if (!saveBtn || !wizardModalEl.contains(saveBtn)) return;
            event.preventDefault();
            submitContactWizard(saveBtn);
        });

        wizardForm.addEventListener('submit', function (event) {
            event.preventDefault();
            submitContactWizard(event.submitter || null);
        });
    }

    // -----------------------------------------------------------------
    // 4. Create / Edit Full Contact Form Submission
    // -----------------------------------------------------------------
    if (contactForm) {
        const formErrorEl = document.getElementById('contact-form-error');
        const removePhotoFlag = document.getElementById('contact-remove-photo-flag');
        const photoRemoveBtn = document.getElementById('contact-photo-remove');
        const photoUrlInput = document.getElementById('contact-photo-url');
        const photoPreviewImg = document.getElementById('contact-photo-preview');

        if (photoUrlInput && photoPreviewImg) {
            photoUrlInput.addEventListener('input', function () {
                const val = photoUrlInput.value.trim();
                const defaultSrc = photoPreviewImg.getAttribute('data-default-src') || '';
                if (/^https?:\/\/.+/i.test(val)) {
                    photoPreviewImg.src = val;
                    if (removePhotoFlag) removePhotoFlag.value = '0';
                } else if (val === '') {
                    photoPreviewImg.src = defaultSrc;
                }
            });
        }

        if (photoRemoveBtn) {
            photoRemoveBtn.addEventListener('click', function () {
                if (photoUrlInput) photoUrlInput.value = '';
                if (photoPreviewImg) {
                    photoPreviewImg.src = photoPreviewImg.getAttribute('data-default-src') || '';
                }
                if (removePhotoFlag) removePhotoFlag.value = '1';
            });
        }

        contactForm.addEventListener('submit', async function (event) {
            event.preventDefault();
            hideAlert(formErrorEl);

            const fullNameInput = contactForm.querySelector('#contact-full-name');
            if (!fullNameInput || !fullNameInput.value.trim()) {
                showAlert(formErrorEl, 'Full name is required.', 'danger');
                if (fullNameInput) fullNameInput.focus();
                return;
            }

            const isEdit = contactForm.dataset.isEdit === '1';
            const submitBtns = Array.from(contactForm.querySelectorAll('button[type="submit"]'));
            submitBtns.forEach(function (btn) { btn.disabled = true; });

            try {
                const photoFileInput = contactForm.querySelector('input[name="photo"]');
                const hasFileUpload = Boolean(photoFileInput && photoFileInput.files && photoFileInput.files[0]);
                const endpoint = contactForm.getAttribute('action') || '/api/v1/contacts';

                const fetchOptions = hasFileUpload
                    ? {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: { 'Accept': 'application/json' },
                        body: buildContactFormData(contactForm, isEdit, false),
                    }
                    : {
                        method: isEdit ? 'PUT' : 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                        },
                        body: JSON.stringify(buildContactPayload(contactForm, isEdit, false)),
                    };

                const response = await fetch(endpoint, fetchOptions);

                if (handleAuthRedirect(response.status)) return;

                const payload = await response.json().catch(function () { return null; });
                if (!response.ok) {
                    showAlert(formErrorEl, extractApiError(payload, 'Unable to save contact changes.'), 'danger');
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                    return;
                }

                window.location.href = contactForm.dataset.redirectUrl || '/contacts';
            } catch (err) {
                showAlert(formErrorEl, 'Network error while saving contact.', 'danger');
            } finally {
                submitBtns.forEach(function (btn) { btn.disabled = false; });
            }
        });
    }

    // -----------------------------------------------------------------
    // 5. Import Contacts Modal (Live Template Download & Batch Import)
    // -----------------------------------------------------------------
    const importModalEl = document.getElementById('importContactsModal');
    const importForm = document.getElementById('import-contacts-form');

    if (importModalEl && importForm) {
        const importAlertEl = document.getElementById('import-api-alert');
        const importResultsEl = document.getElementById('import-results-panel');
        const importLoadingEl = document.getElementById('import-loading-panel');
        const importProgressTextEl = document.getElementById('import-progress-text');
        const importProgressPercentEl = document.getElementById('import-progress-percent');
        const importProgressBarEl = document.getElementById('import-progress-bar');
        const importProgressSubEl = document.getElementById('import-progress-sub');
        const importCancelBtn = document.getElementById('import-cancel-btn');
        const importFileInput = document.getElementById('import-file-input');
        const importDropzone = importForm.querySelector('[data-dropzone]');
        const importDropzoneList = importForm.querySelector('[data-dropzone-list]');
        const importDefaultCircleEl = document.getElementById('import-default-circle');
        const importDefaultTagEl = document.getElementById('import-default-tag');
        const importSubmitBtn = document.getElementById('import-submit-btn');
        const downloadXlsxBtn = document.getElementById('import-download-xlsx');
        const downloadCsvBtn = document.getElementById('import-download-csv');

        let selectedImportFile = null;
        let isImporting = false;
        let activeBatchId = null;
        let activeAbortController = null;
        let cancelRequested = false;

        async function refreshImportOptions() {
            const [circles, tags] = await Promise.all([fetchCircles(), fetchTags()]);
            populateFilterSelect(importDefaultCircleEl, circles, 'None (use file values only)');
            populateFilterSelect(importDefaultTagEl, tags, 'None (use file values only)');
        }

        function chooseChunkSize(total) {
            if (total <= 20) return 1;
            if (total <= 80) return 3;
            if (total <= 250) return 8;
            return 25;
        }

        function updateImportProgress(processed, total, stats, customLabel) {
            const safeTotal = total > 0 ? total : 0;
            const safeProcessed = Math.min(Math.max(0, processed), safeTotal);
            const pct = safeTotal > 0 ? Math.min(100, Math.round((safeProcessed / safeTotal) * 100)) : 0;

            if (importProgressTextEl) {
                importProgressTextEl.textContent = customLabel
                    || ('Uploading ' + safeProcessed + ' / ' + safeTotal + ' ' + (safeTotal === 1 ? 'contact' : 'contacts') + '...');
            }
            if (importProgressPercentEl) {
                importProgressPercentEl.textContent = pct + '%';
            }
            if (importProgressBarEl) {
                importProgressBarEl.style.width = pct + '%';
                importProgressBarEl.setAttribute('aria-valuenow', String(pct));
            }
            if (importProgressSubEl) {
                if (!stats) {
                    importProgressSubEl.textContent = '';
                } else {
                    const parts = [];
                    if (stats.imported_count > 0) parts.push(stats.imported_count + ' imported');
                    if (stats.updated_count > 0) parts.push(stats.updated_count + ' updated');
                    if (stats.skipped_count > 0) parts.push(stats.skipped_count + ' skipped');
                    if (stats.failed_count > 0) parts.push(stats.failed_count + ' failed');
                    importProgressSubEl.textContent = parts.join(' • ');
                }
            }
        }

        function setImportLoading(loading, originalNodes) {
            if (importLoadingEl) {
                importLoadingEl.classList.toggle('d-none', !loading);
            }
            if (importCancelBtn) {
                importCancelBtn.disabled = !loading;
                importCancelBtn.textContent = '';
                const cancelIcon = document.createElement('i');
                cancelIcon.className = 'bi bi-x-circle';
                importCancelBtn.appendChild(cancelIcon);
                importCancelBtn.appendChild(document.createTextNode(' Cancel'));
            }
            if (!importSubmitBtn) return;

            if (loading) {
                while (importSubmitBtn.firstChild) importSubmitBtn.removeChild(importSubmitBtn.firstChild);
                const spinner = document.createElement('span');
                spinner.className = 'spinner-border spinner-border-sm me-1';
                spinner.setAttribute('role', 'status');
                spinner.setAttribute('aria-hidden', 'true');
                importSubmitBtn.appendChild(spinner);
                importSubmitBtn.appendChild(document.createTextNode(' Importing...'));
                importSubmitBtn.disabled = true;
            } else {
                if (originalNodes) {
                    while (importSubmitBtn.firstChild) importSubmitBtn.removeChild(importSubmitBtn.firstChild);
                    originalNodes.forEach(function (node) { importSubmitBtn.appendChild(node); });
                }
                importSubmitBtn.disabled = false;
            }
        }

        async function cancelBatchOnServer(batchId) {
            if (!batchId) return;
            const batchBase = importForm.dataset.batchEndpoint || '/api/v1/contacts/import/batches';
            try {
                await fetch(batchBase + '/' + encodeURIComponent(batchId), {
                    method: 'DELETE',
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json' },
                });
            } catch (err) {
                // Best-effort cleanup
            }
        }

        function requestImportCancel() {
            if (!isImporting || cancelRequested) return;
            cancelRequested = true;
            if (importCancelBtn) {
                importCancelBtn.disabled = true;
                importCancelBtn.textContent = 'Cancelling...';
            }
            if (activeAbortController) {
                activeAbortController.abort();
            }
        }

        if (importCancelBtn) {
            importCancelBtn.addEventListener('click', requestImportCancel);
        }

        function resetImportResults() {
            hideAlert(importAlertEl);
            if (importLoadingEl) {
                importLoadingEl.classList.add('d-none');
            }
            if (importResultsEl) {
                while (importResultsEl.firstChild) importResultsEl.removeChild(importResultsEl.firstChild);
                importResultsEl.classList.add('d-none');
            }
        }

        function renderImportResults(data) {
            if (!importResultsEl || !data) return;
            while (importResultsEl.firstChild) importResultsEl.removeChild(importResultsEl.firstChild);

            const summary = document.createElement('div');
            summary.className = 'ppn-import-summary';

            const stats = [
                { label: (data.imported_count || 0) + ' imported', cls: 'success', show: (data.imported_count || 0) > 0 },
                { label: (data.updated_count || 0) + ' updated', cls: 'success', show: (data.updated_count || 0) > 0 },
                { label: (data.skipped_count || 0) + ' skipped', cls: 'warning', show: (data.skipped_count || 0) > 0 },
                { label: (data.failed_count || 0) + ' failed', cls: 'danger', show: (data.failed_count || 0) > 0 },
            ];

            stats.forEach(function (st) {
                if (!st.show) return;
                const badge = document.createElement('span');
                badge.className = 'badge-table ' + st.cls;
                badge.textContent = st.label;
                summary.appendChild(badge);
            });

            if (summary.childNodes.length > 0) {
                importResultsEl.appendChild(summary);
            }

            if (Array.isArray(data.errors) && data.errors.length > 0) {
                const box = document.createElement('div');
                box.className = 'ppn-import-error-list';

                const heading = document.createElement('div');
                heading.className = 'fw-semibold text-danger mb-1';
                heading.textContent = 'Row issues (' + data.errors.length + '):';
                box.appendChild(heading);

                const list = document.createElement('ul');
                data.errors.forEach(function (errItem) {
                    const li = document.createElement('li');
                    li.textContent = errItem && errItem.message ? errItem.message : 'Invalid row.';
                    list.appendChild(li);
                });
                box.appendChild(list);
                importResultsEl.appendChild(box);
            }

            if (importResultsEl.childNodes.length > 0) {
                importResultsEl.classList.remove('d-none');
            }
        }

        async function downloadTemplateFile(btn) {
            if (!btn) return;
            const url = btn.getAttribute('data-template-url');
            if (!url) return;

            const originalNodes = Array.from(btn.childNodes).map(function (node) { return node.cloneNode(true); });
            btn.disabled = true;
            btn.textContent = 'Preparing...';
            hideAlert(importAlertEl);

            try {
                const response = await fetch(url, {
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/octet-stream, text/csv, application/json' },
                });
                if (handleAuthRedirect(response.status)) return;

                if (!response.ok) {
                    const errPayload = await response.json().catch(function () { return null; });
                    showAlert(importAlertEl, extractApiError(errPayload, 'Unable to download import template.'), 'danger');
                    return;
                }

                const blob = await response.blob();
                const disposition = response.headers.get('Content-Disposition') || '';
                const filenameMatch = disposition.match(/filename="?([^";]+)"?/i);
                const filename = filenameMatch && filenameMatch[1]
                    ? filenameMatch[1]
                    : (url.indexOf('format=csv') !== -1 ? 'ppn-contacts-template.csv' : 'ppn-contacts-template.xlsx');

                const blobUrl = window.URL.createObjectURL(blob);
                const link = document.createElement('a');
                link.href = blobUrl;
                link.download = filename;
                document.body.appendChild(link);
                link.click();
                link.remove();
                setTimeout(function () {
                    window.URL.revokeObjectURL(blobUrl);
                }, 1000);
            } catch (err) {
                showAlert(importAlertEl, 'Network error while downloading the template.', 'danger');
            } finally {
                while (btn.firstChild) btn.removeChild(btn.firstChild);
                originalNodes.forEach(function (node) { btn.appendChild(node); });
                btn.disabled = false;
            }
        }

        if (downloadXlsxBtn) {
            downloadXlsxBtn.addEventListener('click', function () {
                downloadTemplateFile(downloadXlsxBtn);
            });
        }
        if (downloadCsvBtn) {
            downloadCsvBtn.addEventListener('click', function () {
                downloadTemplateFile(downloadCsvBtn);
            });
        }

        if (importFileInput) {
            importFileInput.addEventListener('change', function () {
                selectedImportFile = importFileInput.files && importFileInput.files[0]
                    ? importFileInput.files[0]
                    : null;
                resetImportResults();
            });
        }

        if (importDropzone) {
            importDropzone.addEventListener('drop', function (event) {
                if (event.dataTransfer && event.dataTransfer.files && event.dataTransfer.files.length) {
                    selectedImportFile = event.dataTransfer.files[0];
                    resetImportResults();
                }
            });
        }

        importModalEl.addEventListener('hide.bs.modal', function () {
            if (isImporting) {
                requestImportCancel();
            }
        });

        importModalEl.addEventListener('show.bs.modal', function () {
            selectedImportFile = null;
            if (importFileInput) importFileInput.value = '';
            if (importDropzoneList) {
                while (importDropzoneList.firstChild) importDropzoneList.removeChild(importDropzoneList.firstChild);
            }
            resetImportResults();
            refreshImportOptions();
        });

        document.addEventListener('ppn:circles-updated', refreshImportOptions);
        document.addEventListener('ppn:tags-updated', refreshImportOptions);

        importForm.addEventListener('submit', async function (event) {
            event.preventDefault();
            if (isImporting) return;

            resetImportResults();

            const file = (importFileInput && importFileInput.files && importFileInput.files[0]) || selectedImportFile;
            if (!file) {
                showAlert(importAlertEl, 'Please choose a completed .xlsx, .csv, or .vcf file first.', 'danger');
                return;
            }

            isImporting = true;
            cancelRequested = false;
            activeBatchId = null;

            const originalNodes = importSubmitBtn
                ? Array.from(importSubmitBtn.childNodes).map(function (node) { return node.cloneNode(true); })
                : null;
            setImportLoading(true, originalNodes);
            updateImportProgress(0, 0, null, 'Uploading and reading file...');

            const aggregate = {
                imported_count: 0,
                updated_count: 0,
                skipped_count: 0,
                failed_count: 0,
                total_rows: 0,
                errors: [],
            };
            let processedTotal = 0;

            try {
                const fd = new FormData();
                fd.append('import_file', file);
                if (importDefaultCircleEl && importDefaultCircleEl.value) {
                    fd.append('default_circle_id', importDefaultCircleEl.value);
                }
                if (importDefaultTagEl && importDefaultTagEl.value) {
                    fd.append('default_tag_id', importDefaultTagEl.value);
                }
                const dupModeEl = document.getElementById('import-duplicate-mode');
                if (dupModeEl && dupModeEl.value) {
                    fd.append('duplicate_mode', dupModeEl.value);
                }

                const prepareEndpoint = importForm.dataset.prepareEndpoint || '/api/v1/contacts/import/prepare';
                const batchBase = importForm.dataset.batchEndpoint || '/api/v1/contacts/import/batches';

                activeAbortController = typeof AbortController !== 'undefined' ? new AbortController() : null;
                const prepareResp = await fetch(prepareEndpoint, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json' },
                    body: fd,
                    signal: activeAbortController ? activeAbortController.signal : undefined,
                });

                if (handleAuthRedirect(prepareResp.status)) return;

                const preparePayload = await prepareResp.json().catch(function () { return null; });
                if (!prepareResp.ok || !preparePayload || !preparePayload.data || !preparePayload.data.batch_id) {
                    showAlert(importAlertEl, extractApiError(preparePayload, 'Unable to read import file.'), 'danger');
                    return;
                }

                activeBatchId = preparePayload.data.batch_id;
                aggregate.total_rows = Number(preparePayload.data.total_rows || 0);
                const chunkSize = chooseChunkSize(aggregate.total_rows);
                updateImportProgress(0, aggregate.total_rows, aggregate);

                let offset = 0;
                let done = false;

                while (!done && !cancelRequested) {
                    activeAbortController = typeof AbortController !== 'undefined' ? new AbortController() : null;
                    const chunkResp = await fetch(batchBase + '/' + encodeURIComponent(activeBatchId) + '/chunk', {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                        },
                        body: JSON.stringify({ offset: offset, limit: chunkSize }),
                        signal: activeAbortController ? activeAbortController.signal : undefined,
                    });

                    if (handleAuthRedirect(chunkResp.status)) return;

                    const chunkPayload = await chunkResp.json().catch(function () { return null; });
                    if (!chunkResp.ok || !chunkPayload || !chunkPayload.data) {
                        showAlert(importAlertEl, extractApiError(chunkPayload, 'Unable to import contacts.'), 'danger');
                        renderImportResults(aggregate);
                        return;
                    }

                    const chunk = chunkPayload.data;
                    aggregate.imported_count += Number(chunk.imported_count || 0);
                    aggregate.updated_count += Number(chunk.updated_count || 0);
                    aggregate.skipped_count += Number(chunk.skipped_count || 0);
                    aggregate.failed_count += Number(chunk.failed_count || 0);
                    if (Array.isArray(chunk.errors) && chunk.errors.length > 0) {
                        aggregate.errors = aggregate.errors.concat(chunk.errors);
                    }

                    processedTotal = Number(chunk.processed_total || (offset + Number(chunk.processed_in_chunk || 0)));
                    offset = processedTotal;
                    done = Boolean(chunk.done) || offset >= aggregate.total_rows;

                    updateImportProgress(processedTotal, aggregate.total_rows, aggregate);
                }

                if (cancelRequested && !done) {
                    await cancelBatchOnServer(activeBatchId);
                    const pct = aggregate.total_rows > 0
                        ? Math.round((processedTotal / aggregate.total_rows) * 100)
                        : 0;
                    showAlert(
                        importAlertEl,
                        'Import cancelled at ' + processedTotal + ' / ' + aggregate.total_rows + ' (' + pct + '%).',
                        'warning'
                    );
                    renderImportResults(aggregate);
                } else {
                    const summaryParts = [];
                    if (aggregate.imported_count > 0) summaryParts.push(aggregate.imported_count + ' imported');
                    if (aggregate.updated_count > 0) summaryParts.push(aggregate.updated_count + ' updated');
                    if (aggregate.skipped_count > 0) summaryParts.push(aggregate.skipped_count + ' skipped');
                    if (aggregate.failed_count > 0) summaryParts.push(aggregate.failed_count + ' failed');

                    if (
                        aggregate.imported_count === 0
                        && aggregate.updated_count === 0
                        && aggregate.skipped_count === 0
                        && aggregate.failed_count > 0
                    ) {
                        showAlert(importAlertEl, 'No contacts could be imported. Please review the row errors below.', 'danger');
                    } else {
                        showAlert(
                            importAlertEl,
                            'Batch import finished: ' + (summaryParts.join(', ') || 'done') + '.',
                            'success'
                        );
                    }
                    renderImportResults(aggregate);

                    selectedImportFile = null;
                    if (importFileInput) importFileInput.value = '';
                    if (importDropzoneList) {
                        while (importDropzoneList.firstChild) importDropzoneList.removeChild(importDropzoneList.firstChild);
                    }
                }

                const changedCount = aggregate.imported_count + aggregate.updated_count;
                if (changedCount > 0) {
                    document.dispatchEvent(new CustomEvent('ppn:contacts-updated', { detail: aggregate }));
                    document.dispatchEvent(new CustomEvent('ppn:tags-updated'));

                    const pageAlert = document.getElementById('contacts-page-alert');
                    if (pageAlert) {
                        const pageMessage = cancelRequested
                            ? 'Import cancelled: ' + changedCount + ' contact(s) saved before cancelling.'
                            : 'Batch import complete: ' + changedCount + ' contact(s) saved.';
                        showAlert(pageAlert, pageMessage, cancelRequested ? 'warning' : 'success');
                    }
                }
            } catch (err) {
                if (err && err.name === 'AbortError' && cancelRequested) {
                    await cancelBatchOnServer(activeBatchId);
                    const pct = aggregate.total_rows > 0
                        ? Math.round((processedTotal / aggregate.total_rows) * 100)
                        : 0;
                    const cancelledMsg = aggregate.total_rows > 0
                        ? 'Import cancelled at ' + processedTotal + ' / ' + aggregate.total_rows + ' (' + pct + '%).'
                        : 'Upload cancelled.';
                    showAlert(importAlertEl, cancelledMsg, 'warning');
                    renderImportResults(aggregate);

                    const changedCount = aggregate.imported_count + aggregate.updated_count;
                    if (changedCount > 0) {
                        document.dispatchEvent(new CustomEvent('ppn:contacts-updated', { detail: aggregate }));
                        document.dispatchEvent(new CustomEvent('ppn:tags-updated'));
                    }
                } else {
                    if (activeBatchId) {
                        await cancelBatchOnServer(activeBatchId);
                    }
                    showAlert(importAlertEl, 'Network error while importing contacts.', 'danger');
                    renderImportResults(aggregate);
                }
            } finally {
                activeAbortController = null;
                activeBatchId = null;
                cancelRequested = false;
                setImportLoading(false, originalNodes);
                isImporting = false;
            }
        });
    }

    // -----------------------------------------------------------------
    // 6. Live /contacts Directory Listing & Filtering
    // -----------------------------------------------------------------
    if (!contactsPageEl) return;

    const contactsListEl = document.getElementById('contacts-list');
    const contactsCountEl = document.getElementById('contacts-count');
    const contactsSearchEl = document.getElementById('contacts-search');
    const contactsCircleFilterEl = document.getElementById('contacts-circle-filter');
    const contactsTagFilterEl = document.getElementById('contacts-tag-filter');
    const contactsSortEl = document.getElementById('contacts-sort');
    const contactsPaginationEl = document.getElementById('contacts-pagination');
    const contactsPageAlertEl = document.getElementById('contacts-page-alert');
    const defaultAvatar = contactsPageEl.dataset.defaultAvatar || '/assets/images/default-avatar.svg';

    const PER_PAGE_OPTIONS = [6, 9, 12, 24, 48];
    const PER_PAGE_STORAGE_KEY = 'ppn_contacts_per_page';
    const parsedDefaultPerPage = parseInt(contactsPageEl.dataset.defaultPerPage || '9', 10);
    const defaultPerPage = PER_PAGE_OPTIONS.includes(parsedDefaultPerPage) ? parsedDefaultPerPage : 9;

    let currentPage = 1;
    let perPage = defaultPerPage;
    let searchDebounceTimer = null;
    let activeAbortController = null;
    let requestSeq = 0;

    function readStoredPerPage() {
        try {
            const raw = window.localStorage ? window.localStorage.getItem(PER_PAGE_STORAGE_KEY) : null;
            const parsed = raw ? parseInt(raw, 10) : NaN;
            return PER_PAGE_OPTIONS.includes(parsed) ? parsed : null;
        } catch (err) {
            return null;
        }
    }

    function persistPerPage(value) {
        try {
            if (window.localStorage) {
                window.localStorage.setItem(PER_PAGE_STORAGE_KEY, String(value));
            }
        } catch (err) {
            // Ignore storage errors in restricted contexts
        }
    }

    function applySelectValueOrPending(selectEl, value) {
        if (!selectEl) return;
        const normalized = value ? String(value) : '';
        if (!normalized) {
            selectEl.value = '';
            delete selectEl.dataset.pendingValue;
            return;
        }
        if (Array.from(selectEl.options).some(function (opt) { return opt.value === normalized; })) {
            selectEl.value = normalized;
            delete selectEl.dataset.pendingValue;
        } else {
            selectEl.dataset.pendingValue = normalized;
        }
    }

    function restoreStateFromUrl() {
        const params = new URLSearchParams(window.location.search);

        const pageParam = parseInt(params.get('page') || '1', 10);
        currentPage = !Number.isNaN(pageParam) && pageParam > 0 ? pageParam : 1;

        const perPageParam = parseInt(params.get('per_page') || '', 10);
        if (PER_PAGE_OPTIONS.includes(perPageParam)) {
            perPage = perPageParam;
        } else {
            perPage = readStoredPerPage() || defaultPerPage;
        }

        if (contactsSearchEl) {
            contactsSearchEl.value = params.get('q') || '';
        }
        if (contactsSortEl) {
            const sortParam = params.get('sort') || 'name_asc';
            const validSort = Array.from(contactsSortEl.options).some(function (opt) { return opt.value === sortParam; });
            contactsSortEl.value = validSort ? sortParam : 'name_asc';
        }
        applySelectValueOrPending(contactsCircleFilterEl, params.get('circle_id') || '');
        applySelectValueOrPending(contactsTagFilterEl, params.get('tag_id') || '');
    }

    function getFilterValues() {
        return {
            q: contactsSearchEl ? contactsSearchEl.value.trim() : '',
            circleId: contactsCircleFilterEl
                ? (contactsCircleFilterEl.value || contactsCircleFilterEl.dataset.pendingValue || '')
                : '',
            tagId: contactsTagFilterEl
                ? (contactsTagFilterEl.value || contactsTagFilterEl.dataset.pendingValue || '')
                : '',
            sort: contactsSortEl ? (contactsSortEl.value || 'name_asc') : 'name_asc',
        };
    }

    function syncUrlState(pushHistory) {
        if (!window.history || typeof window.history.replaceState !== 'function') return;
        const filters = getFilterValues();
        const params = new URLSearchParams();

        if (filters.q) params.set('q', filters.q);
        if (filters.circleId) params.set('circle_id', filters.circleId);
        if (filters.tagId) params.set('tag_id', filters.tagId);
        if (filters.sort && filters.sort !== 'name_asc') params.set('sort', filters.sort);
        if (perPage !== defaultPerPage) params.set('per_page', String(perPage));
        if (currentPage > 1) params.set('page', String(currentPage));

        const queryStr = params.toString();
        const nextUrl = window.location.pathname + (queryStr ? '?' + queryStr : '') + window.location.hash;
        const currentUrl = window.location.pathname + window.location.search + window.location.hash;
        if (nextUrl === currentUrl) return;

        if (pushHistory && typeof window.history.pushState === 'function') {
            window.history.pushState(null, '', nextUrl);
        } else {
            window.history.replaceState(null, '', nextUrl);
        }
    }

    restoreStateFromUrl();

    function createQuickActionLink(href, iconClass, title, external) {
        const a = document.createElement('a');
        a.href = href;
        a.className = 'btn-custom btn-custom-light btn-custom-sm';
        a.title = title;
        if (external) {
            a.target = '_blank';
            a.rel = 'noopener';
        }
        const i = document.createElement('i');
        i.className = 'bi ' + iconClass;
        a.appendChild(i);
        return a;
    }

    function renderContacts(contacts, pagination) {
        if (!contactsListEl) return;
        while (contactsListEl.firstChild) contactsListEl.removeChild(contactsListEl.firstChild);

        const total = pagination && typeof pagination.total === 'number' ? pagination.total : contacts.length;
        if (contactsCountEl) {
            contactsCountEl.textContent = String(total);
        }

        if (!contacts.length) {
            const col = document.createElement('div');
            col.className = 'col-12';
            const empty = document.createElement('div');
            empty.className = 'card border-light shadow-sm p-5 text-center';
            const title = document.createElement('h5');
            title.className = 'mb-2';
            title.textContent = 'No contacts found';
            const desc = document.createElement('p');
            desc.className = 'text-muted-green mb-3';
            desc.textContent = 'Add your first contact or adjust your search and filters.';
            const btnWrap = document.createElement('div');
            const addBtn = document.createElement('button');
            addBtn.type = 'button';
            addBtn.className = 'btn-custom btn-custom-primary';
            addBtn.setAttribute('data-open-modal', '#contactWizardModal');
            addBtn.setAttribute('data-mode', 'create');
            addBtn.textContent = 'New Contact';
            btnWrap.appendChild(addBtn);
            empty.appendChild(title);
            empty.appendChild(desc);
            empty.appendChild(btnWrap);
            col.appendChild(empty);
            contactsListEl.appendChild(col);
            renderPagination(null);
            return;
        }

        contacts.forEach(function (contact) {
            const col = document.createElement('div');
            col.className = 'col-md-6 col-xl-4';

            const card = document.createElement('div');
            card.className = 'card border-light shadow-sm h-100';

            const body = document.createElement('div');
            body.className = 'card-body p-4 d-flex flex-column justify-content-between gap-3';

            // Top identity row
            const top = document.createElement('div');
            top.className = 'd-flex align-items-start gap-3';

            const img = document.createElement('img');
            img.src = contact.photo_url || defaultAvatar;
            img.alt = contact.full_name;
            img.className = 'rounded-circle flex-shrink-0 object-fit-cover border';
            img.style.width = '52px';
            img.style.height = '52px';
            img.onerror = function () { img.src = defaultAvatar; };

            const info = document.createElement('div');
            info.className = 'min-w-0 flex-grow-1';

            const nameRow = document.createElement('div');
            nameRow.className = 'd-flex align-items-center justify-content-between gap-2';

            const nameEl = document.createElement('h6');
            nameEl.className = 'mb-0 text-main text-truncate';
            nameEl.textContent = contact.nickname
                ? contact.full_name + ' (' + contact.nickname + ')'
                : contact.full_name;
            nameRow.appendChild(nameEl);

            info.appendChild(nameRow);

            const roleParts = [contact.job_title, contact.company].filter(Boolean);
            if (roleParts.length) {
                const roleEl = document.createElement('div');
                roleEl.className = 'text-muted-green small text-truncate';
                roleEl.textContent = roleParts.join(' · ');
                info.appendChild(roleEl);
            }

            if (contact.addresses && contact.addresses.length) {
                const firstAddr = contact.addresses[0];
                const locParts = [firstAddr.city, firstAddr.country].filter(Boolean);
                const locText = locParts.length ? locParts.join(', ') : (firstAddr.formatted || '');
                if (locText) {
                    const locEl = document.createElement('div');
                    locEl.className = 'text-muted-green small text-truncate mt-1';
                    locEl.textContent = locText;
                    info.appendChild(locEl);
                }
            }

            top.appendChild(img);
            top.appendChild(info);
            body.appendChild(top);

            // Circles & Tags chips
            if ((contact.circles && contact.circles.length) || (contact.tags && contact.tags.length)) {
                const badgesWrap = document.createElement('div');
                badgesWrap.className = 'd-flex flex-wrap gap-1';

                (contact.circles || []).forEach(function (circle) {
                    const pill = document.createElement('span');
                    pill.className = 'badge-table d-inline-flex align-items-center gap-1';
                    const dot = document.createElement('span');
                    dot.className = 'legend-dot';
                    dot.style.backgroundColor = circle.color || '#072F1F';
                    const label = document.createElement('span');
                    label.textContent = circle.name;
                    pill.appendChild(dot);
                    pill.appendChild(label);
                    badgesWrap.appendChild(pill);
                });

                (contact.tags || []).forEach(function (tag) {
                    const tagColor = (tag.color || '#072F1F').toUpperCase();
                    const pill = document.createElement('span');
                    pill.className = 'badge-table';
                    pill.style.backgroundColor = tagColor;
                    pill.style.color = getContrastTextColor(tagColor);
                    pill.textContent = tag.name;
                    badgesWrap.appendChild(pill);
                });

                body.appendChild(badgesWrap);
            }

            // Bottom Actions row
            const footer = document.createElement('div');
            footer.className = 'd-flex align-items-center justify-content-between gap-2 pt-2 border-top';

            const quickWrap = document.createElement('div');
            quickWrap.className = 'd-flex align-items-center gap-1';
            const qa = contact.quick_actions || {};
            if (qa.tel) quickWrap.appendChild(createQuickActionLink(qa.tel, 'bi-telephone', 'Call', false));
            if (qa.whatsapp) quickWrap.appendChild(createQuickActionLink(qa.whatsapp, 'bi-whatsapp', 'WhatsApp', true));
            if (qa.mailto) quickWrap.appendChild(createQuickActionLink(qa.mailto, 'bi-envelope', 'Email', false));
            if (qa.maps) quickWrap.appendChild(createQuickActionLink(qa.maps, 'bi-geo-alt', 'Open Map', true));

            const manageWrap = document.createElement('div');
            manageWrap.className = 'd-flex align-items-center gap-1 ms-auto';

            const editBtn = document.createElement('button');
            editBtn.type = 'button';
            editBtn.className = 'btn-custom btn-custom-light btn-custom-sm';
            editBtn.setAttribute('data-edit-contact-id', String(contact.id));
            const editIcon = document.createElement('i');
            editIcon.className = 'bi bi-pencil';
            editBtn.appendChild(editIcon);
            editBtn.appendChild(document.createTextNode(' Edit'));

            const delBtn = document.createElement('button');
            delBtn.type = 'button';
            delBtn.className = 'btn-custom btn-custom-light btn-custom-sm text-danger';
            delBtn.setAttribute('data-confirm-delete', 'true');
            delBtn.setAttribute('data-confirm-action', '#');
            delBtn.setAttribute('data-api-delete-url', '/api/v1/contacts/' + contact.id);
            delBtn.setAttribute('data-api-delete-kind', 'contact');
            delBtn.setAttribute('data-confirm-title', 'Delete Contact');
            delBtn.setAttribute('data-confirm-message', 'Are you sure you want to delete "' + contact.full_name + '"?');
            const delIcon = document.createElement('i');
            delIcon.className = 'bi bi-trash';
            delBtn.appendChild(delIcon);

            manageWrap.appendChild(editBtn);
            manageWrap.appendChild(delBtn);

            footer.appendChild(quickWrap);
            footer.appendChild(manageWrap);
            body.appendChild(footer);

            card.appendChild(body);
            col.appendChild(card);
            contactsListEl.appendChild(col);
        });

        renderPagination(pagination);
    }

    function buildPageItems(current, last) {
        if (last <= 7) {
            const items = [];
            for (let p = 1; p <= last; p++) {
                items.push(p);
            }
            return items;
        }
        if (current <= 4) {
            return [1, 2, 3, 4, 5, 'ellipsis', last];
        }
        if (current >= last - 3) {
            return [1, 'ellipsis', last - 4, last - 3, last - 2, last - 1, last];
        }
        return [1, 'ellipsis', current - 1, current, current + 1, 'ellipsis', last];
    }

    function renderPagination(pagination) {
        if (!contactsPaginationEl) return;
        while (contactsPaginationEl.firstChild) contactsPaginationEl.removeChild(contactsPaginationEl.firstChild);

        if (!pagination || !pagination.total || pagination.total <= 0) {
            contactsPaginationEl.classList.add('d-none');
            return;
        }

        contactsPaginationEl.classList.remove('d-none');

        const bar = document.createElement('div');
        bar.className = 'table-footer-control contacts-pagination-bar';

        const from = pagination.from || ((pagination.current_page - 1) * pagination.per_page + 1);
        const to = pagination.to || Math.min(pagination.current_page * pagination.per_page, pagination.total);

        const info = document.createElement('span');
        info.className = 'table-pagination-info';
        info.textContent = 'Showing ' + from + '\u2013' + to + ' of ' + pagination.total + ' ' + (pagination.total === 1 ? 'contact' : 'contacts');

        const controlsWrap = document.createElement('div');
        controlsWrap.className = 'contacts-pagination-controls';

        // Per-page selector
        const perPageWrap = document.createElement('div');
        perPageWrap.className = 'contacts-per-page-wrap';

        const perPageLabel = document.createElement('label');
        perPageLabel.setAttribute('for', 'contacts-per-page');
        perPageLabel.textContent = 'Per page';

        const perPageSelect = document.createElement('select');
        perPageSelect.id = 'contacts-per-page';
        perPageSelect.className = 'form-select-custom contacts-per-page-select';
        perPageSelect.setAttribute('aria-label', 'Contacts per page');

        PER_PAGE_OPTIONS.forEach(function (size) {
            const opt = document.createElement('option');
            opt.value = String(size);
            opt.textContent = String(size);
            if (size === perPage) {
                opt.selected = true;
            }
            perPageSelect.appendChild(opt);
        });

        perPageSelect.addEventListener('change', function () {
            const nextSize = parseInt(perPageSelect.value, 10);
            if (!PER_PAGE_OPTIONS.includes(nextSize)) return;
            perPage = nextSize;
            persistPerPage(perPage);
            currentPage = 1;
            loadContacts({ scrollToTop: true, pushHistory: false });
        });

        perPageWrap.appendChild(perPageLabel);
        perPageWrap.appendChild(perPageSelect);

        // Page navigation
        const nav = document.createElement('nav');
        nav.setAttribute('aria-label', 'Contacts pagination');

        const ul = document.createElement('ul');
        ul.className = 'pagination mb-0 gap-1';

        const prevLi = document.createElement('li');
        prevLi.className = 'page-item' + (pagination.current_page <= 1 ? ' disabled' : '');
        const prevBtn = document.createElement('button');
        prevBtn.type = 'button';
        prevBtn.className = 'page-link border-0';
        prevBtn.setAttribute('aria-label', 'Previous page');
        prevBtn.disabled = pagination.current_page <= 1;
        const prevIcon = document.createElement('i');
        prevIcon.className = 'bi bi-chevron-left';
        prevBtn.appendChild(prevIcon);
        prevBtn.addEventListener('click', function () {
            if (pagination.current_page > 1) {
                currentPage = pagination.current_page - 1;
                loadContacts({ scrollToTop: true, pushHistory: true });
            }
        });
        prevLi.appendChild(prevBtn);
        ul.appendChild(prevLi);

        buildPageItems(pagination.current_page, pagination.last_page).forEach(function (item) {
            const li = document.createElement('li');
            if (item === 'ellipsis') {
                li.className = 'page-item disabled';
                li.setAttribute('aria-hidden', 'true');
                const span = document.createElement('span');
                span.className = 'page-link border-0';
                span.textContent = '\u2026';
                li.appendChild(span);
                ul.appendChild(li);
                return;
            }

            const isCurrent = item === pagination.current_page;
            li.className = 'page-item' + (isCurrent ? ' active' : '');
            const pageBtn = document.createElement('button');
            pageBtn.type = 'button';
            pageBtn.className = 'page-link border-0';
            pageBtn.textContent = String(item);
            if (isCurrent) {
                pageBtn.setAttribute('aria-current', 'page');
            } else {
                pageBtn.setAttribute('aria-label', 'Page ' + item);
                pageBtn.addEventListener('click', function () {
                    currentPage = item;
                    loadContacts({ scrollToTop: true, pushHistory: true });
                });
            }
            li.appendChild(pageBtn);
            ul.appendChild(li);
        });

        const nextLi = document.createElement('li');
        nextLi.className = 'page-item' + (pagination.current_page >= pagination.last_page ? ' disabled' : '');
        const nextBtn = document.createElement('button');
        nextBtn.type = 'button';
        nextBtn.className = 'page-link border-0';
        nextBtn.setAttribute('aria-label', 'Next page');
        nextBtn.disabled = pagination.current_page >= pagination.last_page;
        const nextIcon = document.createElement('i');
        nextIcon.className = 'bi bi-chevron-right';
        nextBtn.appendChild(nextIcon);
        nextBtn.addEventListener('click', function () {
            if (pagination.current_page < pagination.last_page) {
                currentPage = pagination.current_page + 1;
                loadContacts({ scrollToTop: true, pushHistory: true });
            }
        });
        nextLi.appendChild(nextBtn);
        ul.appendChild(nextLi);

        nav.appendChild(ul);
        controlsWrap.appendChild(perPageWrap);
        controlsWrap.appendChild(nav);
        bar.appendChild(info);
        bar.appendChild(controlsWrap);
        contactsPaginationEl.appendChild(bar);
    }

    async function loadContacts(options) {
        const opts = options || {};
        const seq = ++requestSeq;

        if (activeAbortController) {
            activeAbortController.abort();
        }
        activeAbortController = typeof AbortController !== 'undefined' ? new AbortController() : null;

        const base = contactsPageEl.dataset.contactsEndpoint || '/api/v1/contacts';
        const filters = getFilterValues();
        const params = new URLSearchParams();

        if (filters.q) params.set('q', filters.q);
        if (filters.circleId) params.set('circle_id', filters.circleId);
        if (filters.tagId) params.set('tag_id', filters.tagId);
        if (filters.sort) params.set('sort', filters.sort);
        params.set('per_page', String(perPage));
        params.set('page', String(currentPage));

        if (contactsListEl) {
            contactsListEl.setAttribute('aria-busy', 'true');
            contactsListEl.classList.add('opacity-50');
        }

        try {
            const response = await fetch(base + '?' + params.toString(), {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' },
                signal: activeAbortController ? activeAbortController.signal : undefined,
            });
            if (seq !== requestSeq) return;
            if (handleAuthRedirect(response.status)) return;

            const payload = await response.json().catch(function () { return null; });
            if (seq !== requestSeq) return;

            if (!response.ok || !payload || !payload.data) {
                showAlert(contactsPageAlertEl, extractApiError(payload, 'Unable to load contacts.'), 'danger');
                return;
            }

            const pagination = payload.data.pagination || null;
            if (pagination && pagination.total > 0 && pagination.current_page > pagination.last_page && !opts._clamped) {
                currentPage = pagination.last_page;
                syncUrlState(false);
                return loadContacts({
                    scrollToTop: Boolean(opts.scrollToTop),
                    pushHistory: false,
                    syncUrl: false,
                    _clamped: true,
                });
            }

            if (contactsPageAlertEl && contactsPageAlertEl.classList.contains('alert-danger')) {
                hideAlert(contactsPageAlertEl);
            }

            if (pagination && typeof pagination.current_page === 'number') {
                currentPage = pagination.current_page;
            }

            if (opts.syncUrl !== false) {
                syncUrlState(Boolean(opts.pushHistory));
            }

            renderContacts(payload.data.contacts || [], pagination);

            if (opts.scrollToTop) {
                contactsPageEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        } catch (err) {
            if (err && err.name === 'AbortError') return;
            if (seq !== requestSeq) return;
            showAlert(contactsPageAlertEl, 'Network error while loading contacts.', 'danger');
        } finally {
            if (seq === requestSeq && contactsListEl) {
                contactsListEl.removeAttribute('aria-busy');
                contactsListEl.classList.remove('opacity-50');
            }
        }
    }

    if (contactsSearchEl) {
        contactsSearchEl.addEventListener('input', function () {
            if (searchDebounceTimer) {
                clearTimeout(searchDebounceTimer);
            }
            searchDebounceTimer = setTimeout(function () {
                currentPage = 1;
                loadContacts({ pushHistory: false });
            }, 250);
        });
    }

    [contactsCircleFilterEl, contactsTagFilterEl, contactsSortEl].forEach(function (el) {
        if (el) {
            el.addEventListener('change', function () {
                delete el.dataset.pendingValue;
                currentPage = 1;
                loadContacts({ pushHistory: false });
            });
        }
    });

    window.addEventListener('popstate', function () {
        restoreStateFromUrl();
        loadContacts({ pushHistory: false, syncUrl: false });
    });

    async function exportContacts(format) {
        const exportBtn = document.getElementById('contacts-export-btn');
        const exportBase = contactsPageEl.dataset.exportEndpoint || '/api/v1/contacts/export';
        const filters = getFilterValues();
        const params = new URLSearchParams();
        params.set('format', format);
        if (filters.q) params.set('q', filters.q);
        if (filters.circleId) params.set('circle_id', filters.circleId);
        if (filters.tagId) params.set('tag_id', filters.tagId);
        if (filters.sort) params.set('sort', filters.sort);

        const originalNodes = exportBtn
            ? Array.from(exportBtn.childNodes).map(function (node) { return node.cloneNode(true); })
            : null;
        if (exportBtn) {
            exportBtn.disabled = true;
            exportBtn.textContent = 'Exporting...';
        }

        try {
            const response = await fetch(exportBase + '?' + params.toString(), {
                credentials: 'same-origin',
                headers: { 'Accept': 'text/csv, text/vcard, application/json' },
            });
            if (handleAuthRedirect(response.status)) return;

            if (!response.ok) {
                const payload = await response.json().catch(function () { return null; });
                showAlert(contactsPageAlertEl, extractApiError(payload, 'Unable to export contacts.'), 'danger');
                return;
            }

            const blob = await response.blob();
            const disposition = response.headers.get('Content-Disposition') || '';
            const filenameMatch = disposition.match(/filename="?([^";]+)"?/i);
            const filename = filenameMatch && filenameMatch[1]
                ? filenameMatch[1]
                : ('ppn-contacts.' + (format === 'vcf' ? 'vcf' : 'csv'));

            const blobUrl = window.URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = blobUrl;
            link.download = filename;
            document.body.appendChild(link);
            link.click();
            link.remove();
            setTimeout(function () {
                window.URL.revokeObjectURL(blobUrl);
            }, 1000);
        } catch (err) {
            showAlert(contactsPageAlertEl, 'Network error while exporting contacts.', 'danger');
        } finally {
            if (exportBtn && originalNodes) {
                while (exportBtn.firstChild) exportBtn.removeChild(exportBtn.firstChild);
                originalNodes.forEach(function (node) { exportBtn.appendChild(node); });
                exportBtn.disabled = false;
            }
        }
    }

    document.addEventListener('click', function (event) {
        const exportTrigger = event.target.closest('[data-export-contacts]');
        if (!exportTrigger) return;
        event.preventDefault();
        const format = exportTrigger.getAttribute('data-export-contacts') || 'csv';
        exportContacts(format);
    });

    document.addEventListener('ppn:contacts-updated', function () {
        loadContacts({ pushHistory: false, syncUrl: false });
    });

    refreshWizardCircles();
    refreshWizardTags();
    loadContacts({ pushHistory: false, syncUrl: false });
});
