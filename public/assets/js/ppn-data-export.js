/* ========================================================================
   Private Personal Network - Import / Export Page Controller
   ======================================================================== */

document.addEventListener('DOMContentLoaded', function () {
    const pageEl = document.getElementById('data-export-page');
    if (!pageEl) return;

    const alertEl = document.getElementById('data-page-alert');
    const totalEl = document.getElementById('data-contacts-total');
    const selectionBadgeEl = document.getElementById('data-selection-badge');
    const clearSelectionBtn = document.getElementById('data-clear-selection');
    const exportSelectedCsvBtn = document.getElementById('data-export-selected-csv');
    const exportSelectedVcfBtn = document.getElementById('data-export-selected-vcf');
    const exportAllBtn = document.getElementById('data-export-all-btn');

    const searchInput = document.getElementById('data-contacts-search');
    const circleFilterEl = document.getElementById('data-circle-filter');
    const tagFilterEl = document.getElementById('data-tag-filter');
    const sortFilterEl = document.getElementById('data-sort-filter');

    const selectPageCheckbox = document.getElementById('data-select-page-checkbox');
    const tbodyEl = document.getElementById('data-contacts-tbody');
    const paginationEl = document.getElementById('data-contacts-pagination');

    const contactsEndpoint = pageEl.dataset.contactsEndpoint || '/api/v1/contacts';
    const exportEndpoint = pageEl.dataset.exportEndpoint || '/api/v1/contacts/export';
    const circlesEndpoint = pageEl.dataset.circlesEndpoint || '/api/v1/circles';
    const tagsEndpoint = pageEl.dataset.tagsEndpoint || '/api/v1/tags';
    const defaultAvatar = pageEl.dataset.defaultAvatar || '/assets/images/default-avatar.svg';

    const PER_PAGE_OPTIONS = [10, 20, 50, 100];
    const PER_PAGE_STORAGE_KEY = 'ppn_data_export_per_page';
    const parsedDefaultPerPage = parseInt(pageEl.dataset.defaultPerPage || '10', 10);
    const defaultPerPage = PER_PAGE_OPTIONS.includes(parsedDefaultPerPage) ? parsedDefaultPerPage : 10;

    let selectedContactIds = new Set();
    let allMatchingSelected = false;
    let excludedContactIds = new Set();
    let allMatchingFilters = null;
    let allMatchingTotal = 0;
    let currentTotalContacts = 0;
    let currentPageContacts = [];
    let currentPage = 1;
    let perPage = readStoredPerPage() || defaultPerPage;
    let searchTimer = null;
    let activeAbortController = null;
    let requestSeq = 0;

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

    function showAlert(message, type) {
        if (!alertEl) return;
        const variantClass = type === 'danger'
            ? 'alert-danger'
            : (type === 'warning' ? 'alert-warning' : 'alert-success');
        alertEl.className = 'alert mb-4 ' + variantClass;
        alertEl.textContent = message;
        alertEl.classList.remove('d-none');
    }

    function hideAlert() {
        if (!alertEl) return;
        alertEl.textContent = '';
        alertEl.classList.add('d-none');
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
            // Ignore storage errors
        }
    }

    function setButtonLabelWithIcon(btn, iconClass, text) {
        if (!btn) return;
        while (btn.firstChild) btn.removeChild(btn.firstChild);
        const icon = document.createElement('i');
        icon.className = 'bi ' + iconClass;
        btn.appendChild(icon);
        btn.appendChild(document.createTextNode(' ' + text));
    }

    function isContactSelected(idStr) {
        return allMatchingSelected ? !excludedContactIds.has(idStr) : selectedContactIds.has(idStr);
    }

    function getSelectedCount() {
        if (allMatchingSelected) {
            return Math.max(0, allMatchingTotal - excludedContactIds.size);
        }
        return selectedContactIds.size;
    }

    function clearAllSelections() {
        allMatchingSelected = false;
        allMatchingFilters = null;
        allMatchingTotal = 0;
        selectedContactIds.clear();
        excludedContactIds.clear();
    }

    function setContactSelected(idStr, shouldSelect) {
        if (!idStr) return;
        if (allMatchingSelected) {
            if (shouldSelect) {
                excludedContactIds.delete(idStr);
            } else {
                excludedContactIds.add(idStr);
            }
            if (getSelectedCount() === 0) {
                clearAllSelections();
            }
        } else if (shouldSelect) {
            selectedContactIds.add(idStr);
        } else {
            selectedContactIds.delete(idStr);
        }
        syncSelectionUi();
    }

    function toggleContactSelection(idStr) {
        if (!idStr) return;
        setContactSelected(idStr, !isContactSelected(idStr));
    }

    function hasActiveFilter(filters) {
        return Boolean(filters && (filters.q || filters.circleId || filters.tagId));
    }

    function filtersMatchSnapshot(a, b) {
        if (!a || !b) return false;
        return a.q === b.q && a.circleId === b.circleId && a.tagId === b.tagId;
    }

    function syncSelectionUi() {
        const count = getSelectedCount();
        const totalSelectable = allMatchingSelected ? allMatchingTotal : currentTotalContacts;

        if (selectionBadgeEl) {
            selectionBadgeEl.textContent = (allMatchingSelected && excludedContactIds.size === 0 && count > 0)
                ? ('All ' + count + ' selected')
                : (count + ' selected');
            selectionBadgeEl.classList.toggle('d-none', count === 0);
        }
        if (clearSelectionBtn) {
            clearSelectionBtn.classList.toggle('d-none', count === 0);
        }

        if (exportSelectedCsvBtn) {
            exportSelectedCsvBtn.disabled = count === 0;
            setButtonLabelWithIcon(
                exportSelectedCsvBtn,
                'bi-filetype-csv',
                count > 0 ? 'Export CSV (' + count + ')' : 'Export Selected CSV'
            );
        }

        if (exportSelectedVcfBtn) {
            exportSelectedVcfBtn.disabled = count === 0;
            setButtonLabelWithIcon(
                exportSelectedVcfBtn,
                'bi-person-vcard',
                count > 0 ? 'Export vCard (' + count + ')' : 'Export Selected vCard'
            );
        }

        if (tbodyEl) {
            tbodyEl.querySelectorAll('tr[data-contact-id]').forEach(function (row) {
                const id = String(row.getAttribute('data-contact-id') || '');
                const isSelected = isContactSelected(id);
                row.classList.toggle('is-row-selected', isSelected);
                const cb = row.querySelector('[data-export-row-checkbox]');
                if (cb) {
                    cb.checked = isSelected;
                }
            });
        }

        if (selectPageCheckbox) {
            if (currentTotalContacts === 0 && !allMatchingSelected) {
                selectPageCheckbox.checked = false;
                selectPageCheckbox.indeterminate = false;
                selectPageCheckbox.disabled = true;
            } else {
                selectPageCheckbox.disabled = false;
                selectPageCheckbox.checked = count > 0 && count >= totalSelectable && totalSelectable > 0;
                selectPageCheckbox.indeterminate = count > 0 && count < totalSelectable;
            }
        }
    }

    function appendPillWithOverflow(cell, items, maxVisible, buildPillFn) {
        if (!items || !items.length) {
            const empty = document.createElement('span');
            empty.className = 'text-muted-green small';
            empty.textContent = '\u2014';
            cell.appendChild(empty);
            return;
        }

        const wrap = document.createElement('div');
        wrap.className = 'd-flex flex-wrap gap-1';

        items.slice(0, maxVisible).forEach(function (item) {
            wrap.appendChild(buildPillFn(item));
        });

        if (items.length > maxVisible) {
            const extra = document.createElement('span');
            extra.className = 'badge-table';
            extra.textContent = '+' + (items.length - maxVisible);
            wrap.appendChild(extra);
        }

        cell.appendChild(wrap);
    }

    function renderContactsTable(contacts, pagination) {
        if (!tbodyEl) return;
        while (tbodyEl.firstChild) tbodyEl.removeChild(tbodyEl.firstChild);

        currentPageContacts = Array.isArray(contacts) ? contacts : [];

        const total = pagination && typeof pagination.total === 'number' ? pagination.total : currentPageContacts.length;
        currentTotalContacts = total;
        if (allMatchingSelected && filtersMatchSnapshot(getFilterValues(), allMatchingFilters)) {
            allMatchingTotal = total;
        }
        if (totalEl) {
            totalEl.textContent = String(total);
        }

        if (!currentPageContacts.length) {
            const tr = document.createElement('tr');
            const td = document.createElement('td');
            td.colSpan = 6;
            td.className = 'text-center text-muted-green small py-4';
            td.textContent = 'No contacts found matching your filters.';
            tr.appendChild(td);
            tbodyEl.appendChild(tr);
            syncSelectionUi();
            renderPagination(null);
            return;
        }

        currentPageContacts.forEach(function (contact) {
            const idStr = String(contact.id);
            const isSelected = isContactSelected(idStr);

            const tr = document.createElement('tr');
            tr.className = 'ppn-export-row' + (isSelected ? ' is-row-selected' : '');
            tr.setAttribute('data-contact-id', idStr);

            // 1. Checkbox
            const checkTd = document.createElement('td');
            checkTd.className = 'ppn-export-checkbox-col';
            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.className = 'form-check-input-custom';
            checkbox.setAttribute('data-export-row-checkbox', idStr);
            checkbox.setAttribute('aria-label', 'Select ' + (contact.full_name || 'contact'));
            checkbox.checked = isSelected;
            checkTd.appendChild(checkbox);
            tr.appendChild(checkTd);

            // 2. Contact (Avatar, Name, Role/Company)
            const userTd = document.createElement('td');
            const userCell = document.createElement('div');
            userCell.className = 'table-user-cell';

            const img = document.createElement('img');
            img.src = contact.photo_url || defaultAvatar;
            img.alt = contact.full_name || 'Contact';
            img.className = 'table-user-avatar';
            img.onerror = function () { img.src = defaultAvatar; };

            const meta = document.createElement('div');
            const nameEl = document.createElement('div');
            nameEl.className = 'table-user-name';
            nameEl.textContent = contact.nickname
                ? contact.full_name + ' (' + contact.nickname + ')'
                : (contact.full_name || 'Unnamed Contact');

            const roleParts = [contact.job_title, contact.company].filter(Boolean);
            const subEl = document.createElement('div');
            subEl.className = 'table-user-sub';
            subEl.textContent = roleParts.length ? roleParts.join(' \u00B7 ') : '\u2014';

            meta.appendChild(nameEl);
            meta.appendChild(subEl);
            userCell.appendChild(img);
            userCell.appendChild(meta);
            userTd.appendChild(userCell);
            tr.appendChild(userTd);

            // 3. Phone & Email
            const reachTd = document.createElement('td');
            const primaryPhone = Array.isArray(contact.phones) && contact.phones.length
                ? (contact.phones.find(function (p) { return p.is_primary; }) || contact.phones[0])
                : null;
            const primaryEmail = Array.isArray(contact.emails) && contact.emails.length
                ? (contact.emails.find(function (e) { return e.is_primary; }) || contact.emails[0])
                : null;

            if (!primaryPhone && !primaryEmail) {
                const emptyReach = document.createElement('span');
                emptyReach.className = 'text-muted-green small';
                emptyReach.textContent = '\u2014';
                reachTd.appendChild(emptyReach);
            } else {
                if (primaryPhone && primaryPhone.number) {
                    const phoneDiv = document.createElement('div');
                    phoneDiv.className = 'small fw-semibold text-main';
                    phoneDiv.textContent = primaryPhone.number;
                    reachTd.appendChild(phoneDiv);
                }
                if (primaryEmail && primaryEmail.address) {
                    const emailDiv = document.createElement('div');
                    emailDiv.className = 'table-user-sub';
                    emailDiv.textContent = primaryEmail.address;
                    reachTd.appendChild(emailDiv);
                }
            }
            tr.appendChild(reachTd);

            // 4. Circles
            const circlesTd = document.createElement('td');
            appendPillWithOverflow(circlesTd, contact.circles || [], 2, function (circle) {
                const pill = document.createElement('span');
                pill.className = 'badge-table d-inline-flex align-items-center gap-1';
                const dot = document.createElement('span');
                dot.className = 'legend-dot';
                dot.style.backgroundColor = circle.color || '#072F1F';
                const label = document.createElement('span');
                label.textContent = circle.name;
                pill.appendChild(dot);
                pill.appendChild(label);
                return pill;
            });
            tr.appendChild(circlesTd);

            // 5. Tags
            const tagsTd = document.createElement('td');
            appendPillWithOverflow(tagsTd, contact.tags || [], 2, function (tag) {
                const tagColor = (tag.color || '#072F1F').toUpperCase();
                const pill = document.createElement('span');
                pill.className = 'badge-table';
                pill.style.backgroundColor = tagColor;
                pill.style.color = getContrastTextColor(tagColor);
                pill.textContent = tag.name;
                return pill;
            });
            tr.appendChild(tagsTd);

            // 6. Location
            const locTd = document.createElement('td');
            const firstAddr = Array.isArray(contact.addresses) && contact.addresses.length ? contact.addresses[0] : null;
            const locParts = firstAddr ? [firstAddr.city, firstAddr.country].filter(Boolean) : [];
            const locText = locParts.length ? locParts.join(', ') : (firstAddr && firstAddr.formatted ? firstAddr.formatted : '');
            if (locText) {
                const locSpan = document.createElement('span');
                locSpan.className = 'small text-main';
                locSpan.textContent = locText;
                locTd.appendChild(locSpan);
            } else {
                const emptyLoc = document.createElement('span');
                emptyLoc.className = 'text-muted-green small';
                emptyLoc.textContent = '\u2014';
                locTd.appendChild(emptyLoc);
            }
            tr.appendChild(locTd);

            tbodyEl.appendChild(tr);
        });

        syncSelectionUi();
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
        if (!paginationEl) return;
        while (paginationEl.firstChild) paginationEl.removeChild(paginationEl.firstChild);

        if (!pagination || !pagination.total || pagination.total <= 0) {
            paginationEl.classList.add('d-none');
            return;
        }

        paginationEl.classList.remove('d-none');

        const bar = document.createElement('div');
        bar.className = 'table-footer-control';

        const from = pagination.from || ((pagination.current_page - 1) * pagination.per_page + 1);
        const to = pagination.to || Math.min(pagination.current_page * pagination.per_page, pagination.total);

        const info = document.createElement('span');
        info.className = 'table-pagination-info';
        info.textContent = 'Showing ' + from + '\u2013' + to + ' of ' + pagination.total + ' ' +
            (pagination.total === 1 ? 'contact' : 'contacts');

        const controlsWrap = document.createElement('div');
        controlsWrap.className = 'contacts-pagination-controls';

        // Per-page selector
        const perPageWrap = document.createElement('div');
        perPageWrap.className = 'contacts-per-page-wrap';

        const perPageLabel = document.createElement('label');
        perPageLabel.setAttribute('for', 'data-contacts-per-page');
        perPageLabel.textContent = 'Per page';

        const perPageSelect = document.createElement('select');
        perPageSelect.id = 'data-contacts-per-page';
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
            loadContacts();
        });

        perPageWrap.appendChild(perPageLabel);
        perPageWrap.appendChild(perPageSelect);

        // Page navigation
        const nav = document.createElement('nav');
        nav.setAttribute('aria-label', 'Export contacts pagination');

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
                loadContacts();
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
                    loadContacts();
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
                loadContacts();
            }
        });
        nextLi.appendChild(nextBtn);
        ul.appendChild(nextLi);

        nav.appendChild(ul);
        controlsWrap.appendChild(perPageWrap);
        controlsWrap.appendChild(nav);
        bar.appendChild(info);
        bar.appendChild(controlsWrap);
        paginationEl.appendChild(bar);
    }

    function getFilterValues() {
        return {
            q: searchInput ? searchInput.value.trim() : '',
            circleId: circleFilterEl ? (circleFilterEl.value || '') : '',
            tagId: tagFilterEl ? (tagFilterEl.value || '') : '',
            sort: sortFilterEl ? (sortFilterEl.value || 'name_asc') : 'name_asc',
        };
    }

    async function loadContacts(options) {
        const opts = options || {};
        const seq = ++requestSeq;

        if (activeAbortController) {
            activeAbortController.abort();
        }
        activeAbortController = typeof AbortController !== 'undefined' ? new AbortController() : null;

        const filters = getFilterValues();
        const params = new URLSearchParams();
        if (filters.q) params.set('q', filters.q);
        if (filters.circleId) params.set('circle_id', filters.circleId);
        if (filters.tagId) params.set('tag_id', filters.tagId);
        if (filters.sort) params.set('sort', filters.sort);
        params.set('per_page', String(perPage));
        params.set('page', String(currentPage));

        if (tbodyEl) {
            tbodyEl.setAttribute('aria-busy', 'true');
            tbodyEl.classList.add('opacity-50');
        }

        try {
            const response = await fetch(contactsEndpoint + '?' + params.toString(), {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' },
                signal: activeAbortController ? activeAbortController.signal : undefined,
            });
            if (seq !== requestSeq) return;
            if (handleAuthRedirect(response.status)) return;

            const payload = await response.json().catch(function () { return null; });
            if (seq !== requestSeq) return;

            if (!response.ok || !payload || !payload.data) {
                showAlert(extractApiError(payload, 'Unable to load contacts.'), 'danger');
                return;
            }

            const pagination = payload.data.pagination || null;
            if (pagination && pagination.total > 0 && pagination.current_page > pagination.last_page && !opts._clamped) {
                currentPage = pagination.last_page;
                return loadContacts({ _clamped: true });
            }

            if (pagination && typeof pagination.current_page === 'number') {
                currentPage = pagination.current_page;
            }

            renderContactsTable(payload.data.contacts || [], pagination);
        } catch (err) {
            if (err && err.name === 'AbortError') return;
            if (seq !== requestSeq) return;
            showAlert('Network error while loading contacts.', 'danger');
        } finally {
            if (seq === requestSeq && tbodyEl) {
                tbodyEl.removeAttribute('aria-busy');
                tbodyEl.classList.remove('opacity-50');
            }
        }
    }

    function populateSelect(selectEl, items, defaultLabel) {
        if (!selectEl) return;
        const current = selectEl.value || '';
        while (selectEl.firstChild) selectEl.removeChild(selectEl.firstChild);

        const def = document.createElement('option');
        def.value = '';
        def.textContent = defaultLabel;
        selectEl.appendChild(def);

        items.forEach(function (item) {
            const opt = document.createElement('option');
            opt.value = String(item.id);
            opt.textContent = item.name;
            selectEl.appendChild(opt);
        });

        if (current && Array.from(selectEl.options).some(function (opt) { return opt.value === current; })) {
            selectEl.value = current;
        } else {
            selectEl.value = '';
        }
    }

    async function loadFilterOptions() {
        try {
            const [cResp, tResp] = await Promise.all([
                fetch(circlesEndpoint, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } }),
                fetch(tagsEndpoint, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } }),
            ]);
            if (handleAuthRedirect(cResp.status) || handleAuthRedirect(tResp.status)) return;

            const [cPayload, tPayload] = await Promise.all([
                cResp.json().catch(function () { return null; }),
                tResp.json().catch(function () { return null; }),
            ]);

            if (cResp.ok && cPayload && cPayload.data) {
                populateSelect(circleFilterEl, cPayload.data.circles || [], 'All Circles');
            }
            if (tResp.ok && tPayload && tPayload.data) {
                populateSelect(tagFilterEl, tPayload.data.tags || [], 'All Tags');
            }
        } catch (err) {
            // Keep existing options if network request fails
        }
    }

    function triggerBlobDownload(blob, filename) {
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
    }

    async function downloadFromResponse(response, fallbackFilename) {
        const blob = await response.blob();
        const disposition = response.headers.get('Content-Disposition') || '';
        const filenameMatch = disposition.match(/filename="?([^";]+)"?/i);
        const filename = filenameMatch && filenameMatch[1] ? filenameMatch[1] : fallbackFilename;
        triggerBlobDownload(blob, filename);
    }

    async function exportSelected(format, triggerBtn) {
        const count = getSelectedCount();
        if (count === 0) return;
        hideAlert();

        const originalNodes = triggerBtn
            ? Array.from(triggerBtn.childNodes).map(function (node) { return node.cloneNode(true); })
            : null;

        if (exportSelectedCsvBtn) exportSelectedCsvBtn.disabled = true;
        if (exportSelectedVcfBtn) exportSelectedVcfBtn.disabled = true;
        if (triggerBtn) triggerBtn.textContent = 'Exporting...';

        const requestBody = { format: format };
        if (allMatchingSelected) {
            if (allMatchingFilters) {
                if (allMatchingFilters.q) requestBody.q = allMatchingFilters.q;
                if (allMatchingFilters.circleId) requestBody.circle_id = allMatchingFilters.circleId;
                if (allMatchingFilters.tagId) requestBody.tag_id = allMatchingFilters.tagId;
                if (allMatchingFilters.sort) requestBody.sort = allMatchingFilters.sort;
            }
            if (excludedContactIds.size > 0) {
                requestBody.exclude_contact_ids = Array.from(excludedContactIds).map(function (id) { return Number(id); });
            }
        } else {
            requestBody.contact_ids = Array.from(selectedContactIds).map(function (id) { return Number(id); });
        }

        try {
            const response = await fetch(exportEndpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'text/csv, text/vcard, application/json',
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify(requestBody),
            });

            if (handleAuthRedirect(response.status)) return;

            if (!response.ok) {
                const payload = await response.json().catch(function () { return null; });
                showAlert(extractApiError(payload, 'Unable to export selected contacts.'), 'danger');
                return;
            }

            await downloadFromResponse(response, 'ppn-contacts.' + (format === 'vcf' ? 'vcf' : 'csv'));
            showAlert(
                'Exported ' + count + ' selected ' + (count === 1 ? 'contact' : 'contacts') + ' as ' +
                (format === 'vcf' ? 'vCard (.vcf)' : 'CSV (.csv)') + '.',
                'success'
            );
        } catch (err) {
            showAlert('Network error while exporting selected contacts.', 'danger');
        } finally {
            if (triggerBtn && originalNodes) {
                while (triggerBtn.firstChild) triggerBtn.removeChild(triggerBtn.firstChild);
                originalNodes.forEach(function (node) { triggerBtn.appendChild(node); });
            }
            syncSelectionUi();
        }
    }

    async function exportAllMatching(format) {
        hideAlert();
        const filters = getFilterValues();
        const params = new URLSearchParams();
        params.set('format', format);
        if (filters.q) params.set('q', filters.q);
        if (filters.circleId) params.set('circle_id', filters.circleId);
        if (filters.tagId) params.set('tag_id', filters.tagId);
        if (filters.sort) params.set('sort', filters.sort);

        const originalNodes = exportAllBtn
            ? Array.from(exportAllBtn.childNodes).map(function (node) { return node.cloneNode(true); })
            : null;
        if (exportAllBtn) {
            exportAllBtn.disabled = true;
            exportAllBtn.textContent = 'Exporting...';
        }

        try {
            const response = await fetch(exportEndpoint + '?' + params.toString(), {
                credentials: 'same-origin',
                headers: { 'Accept': 'text/csv, text/vcard, application/json' },
            });
            if (handleAuthRedirect(response.status)) return;

            if (!response.ok) {
                const payload = await response.json().catch(function () { return null; });
                showAlert(extractApiError(payload, 'Unable to export contacts.'), 'danger');
                return;
            }

            await downloadFromResponse(response, 'ppn-contacts.' + (format === 'vcf' ? 'vcf' : 'csv'));
            showAlert('Exported matching contacts as ' + (format === 'vcf' ? 'vCard (.vcf)' : 'CSV (.csv)') + '.', 'success');
        } catch (err) {
            showAlert('Network error while exporting contacts.', 'danger');
        } finally {
            if (exportAllBtn && originalNodes) {
                while (exportAllBtn.firstChild) exportAllBtn.removeChild(exportAllBtn.firstChild);
                originalNodes.forEach(function (node) { exportAllBtn.appendChild(node); });
                exportAllBtn.disabled = false;
            }
        }
    }

    async function downloadTemplate(btn) {
        const url = btn ? btn.getAttribute('data-data-template-url') : '';
        if (!url) return;
        hideAlert();

        const originalNodes = Array.from(btn.childNodes).map(function (node) { return node.cloneNode(true); });
        btn.disabled = true;
        btn.textContent = 'Preparing...';

        try {
            const response = await fetch(url, {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/octet-stream, text/csv, application/json' },
            });
            if (handleAuthRedirect(response.status)) return;

            if (!response.ok) {
                const payload = await response.json().catch(function () { return null; });
                showAlert(extractApiError(payload, 'Unable to download import template.'), 'danger');
                return;
            }

            await downloadFromResponse(
                response,
                url.indexOf('format=csv') !== -1 ? 'ppn-contacts-template.csv' : 'ppn-contacts-template.xlsx'
            );
        } catch (err) {
            showAlert('Network error while downloading import template.', 'danger');
        } finally {
            while (btn.firstChild) btn.removeChild(btn.firstChild);
            originalNodes.forEach(function (node) { btn.appendChild(node); });
            btn.disabled = false;
        }
    }

    // Event Listeners
    if (tbodyEl) {
        tbodyEl.addEventListener('change', function (event) {
            const cb = event.target.closest('[data-export-row-checkbox]');
            if (!cb) return;
            const idStr = String(cb.getAttribute('data-export-row-checkbox') || '');
            setContactSelected(idStr, Boolean(cb.checked));
        });

        tbodyEl.addEventListener('click', function (event) {
            if (event.target.closest('input, button, a, label')) return;
            const row = event.target.closest('tr[data-contact-id]');
            if (!row) return;
            const idStr = String(row.getAttribute('data-contact-id') || '');
            toggleContactSelection(idStr);
        });
    }

    if (selectPageCheckbox) {
        selectPageCheckbox.addEventListener('change', function () {
            if (selectPageCheckbox.checked) {
                allMatchingSelected = true;
                allMatchingFilters = getFilterValues();
                allMatchingTotal = currentTotalContacts;
                selectedContactIds.clear();
                excludedContactIds.clear();
            } else {
                clearAllSelections();
            }
            syncSelectionUi();
        });
    }

    if (clearSelectionBtn) {
        clearSelectionBtn.addEventListener('click', function () {
            clearAllSelections();
            syncSelectionUi();
        });
    }

    if (exportSelectedCsvBtn) {
        exportSelectedCsvBtn.addEventListener('click', function () {
            exportSelected('csv', exportSelectedCsvBtn);
        });
    }

    if (exportSelectedVcfBtn) {
        exportSelectedVcfBtn.addEventListener('click', function () {
            exportSelected('vcf', exportSelectedVcfBtn);
        });
    }

    pageEl.addEventListener('click', function (event) {
        const exportAllLink = event.target.closest('[data-export-all]');
        if (exportAllLink) {
            event.preventDefault();
            exportAllMatching(exportAllLink.getAttribute('data-export-all') || 'csv');
            return;
        }

        const tplBtn = event.target.closest('[data-data-template-url]');
        if (tplBtn) {
            event.preventDefault();
            downloadTemplate(tplBtn);
        }
    });

    if (searchInput) {
        searchInput.addEventListener('input', function () {
            if (searchTimer) clearTimeout(searchTimer);
            searchTimer = setTimeout(function () {
                if (allMatchingSelected && hasActiveFilter(allMatchingFilters)) {
                    clearAllSelections();
                }
                currentPage = 1;
                loadContacts();
            }, 250);
        });
    }

    [circleFilterEl, tagFilterEl].forEach(function (el) {
        if (el) {
            el.addEventListener('change', function () {
                if (allMatchingSelected && hasActiveFilter(allMatchingFilters)) {
                    clearAllSelections();
                }
                currentPage = 1;
                loadContacts();
            });
        }
    });

    if (sortFilterEl) {
        sortFilterEl.addEventListener('change', function () {
            currentPage = 1;
            loadContacts();
        });
    }

    document.addEventListener('ppn:contacts-updated', function () {
        loadContacts();
    });
    document.addEventListener('ppn:circles-updated', loadFilterOptions);
    document.addEventListener('ppn:tags-updated', loadFilterOptions);

    loadFilterOptions();
    loadContacts();
});
