/* ========================================================================
   Private Personal Network - Circles & Tags API Integration
   ======================================================================== */

document.addEventListener('DOMContentLoaded', function () {
    const pageEl = document.getElementById('circles-page');
    const pageAlertEl = document.getElementById('circles-tags-alert');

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

    function showPageAlert(message, type) {
        if (!pageAlertEl) return;
        pageAlertEl.className = 'alert mb-4 ' + (type === 'danger' ? 'alert-danger' : 'alert-success');
        pageAlertEl.textContent = message;
        pageAlertEl.classList.remove('d-none');
    }

    function showModalError(el, message) {
        if (!el) return;
        el.textContent = message;
        el.classList.remove('d-none');
    }

    function clearModalError(el) {
        if (!el) return;
        el.textContent = '';
        el.classList.add('d-none');
    }

    function hideBootstrapModal(modalSelector) {
        const modalEl = document.querySelector(modalSelector);
        if (!modalEl || typeof bootstrap === 'undefined') return;
        const instance = bootstrap.Modal.getInstance(modalEl);
        if (instance) instance.hide();
    }

    function bindColorPickerSync(pickerSelector, hexInputSelector, defaultHex) {
        const picker = document.querySelector(pickerSelector);
        const hexInput = document.querySelector(hexInputSelector);
        if (!picker || !hexInput) return;

        function syncHexFromPicker() {
            hexInput.value = (picker.value || defaultHex).toUpperCase();
        }

        picker.addEventListener('input', syncHexFromPicker);
        picker.addEventListener('change', syncHexFromPicker);

        hexInput.addEventListener('input', function () {
            const val = hexInput.value.trim();
            if (/^#[0-9A-Fa-f]{6}$/.test(val)) {
                picker.value = val.toLowerCase();
            }
        });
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

    bindColorPickerSync('#circle-color', '#circle-color-hex', '#072F1F');
    bindColorPickerSync('#tag-color', '#tag-color-hex', '#072F1F');

    // -----------------------------------------------------------------
    // 1. Circle Modal Create / Update Submission
    // -----------------------------------------------------------------
    const circleForm = document.getElementById('circleModalForm');
    if (circleForm) {
        const circleErrorEl = document.getElementById('circle-modal-error');
        const circleSubmitBtn = circleForm.querySelector('[data-modal-submit]');

        circleForm.addEventListener('submit', async function (event) {
            event.preventDefault();
            clearModalError(circleErrorEl);

            const circleIdInput = circleForm.querySelector('input[name="circle_id"]');
            const circleId = circleIdInput ? circleIdInput.value.trim() : '';
            const isEdit = circleId !== '';

            const nameInput = circleForm.querySelector('input[name="name"]');
            const colorPicker = circleForm.querySelector('#circle-color');
            const colorHexInput = circleForm.querySelector('#circle-color-hex');
            const cadenceSelect = circleForm.querySelector('select[name="cadence_days"]');
            const descInput = circleForm.querySelector('textarea[name="description"]');

            const nameVal = nameInput ? nameInput.value.trim() : '';
            if (!nameVal) {
                showModalError(circleErrorEl, 'Please enter a circle name.');
                if (nameInput) nameInput.focus();
                return;
            }

            const hexVal = colorHexInput ? colorHexInput.value.trim().toUpperCase() : '';
            const colorVal = hexVal !== '' ? hexVal : (colorPicker ? colorPicker.value.toUpperCase() : '#072F1F');
            const cadenceRaw = cadenceSelect ? cadenceSelect.value.trim() : '';
            const descRaw = descInput ? descInput.value.trim() : '';

            const body = {
                name: nameVal,
                color: colorVal,
                cadence_days: cadenceRaw === '' ? null : Number(cadenceRaw),
                description: descRaw === '' ? null : descRaw,
            };

            const originalHtml = circleSubmitBtn ? circleSubmitBtn.innerHTML : '';
            if (circleSubmitBtn) {
                circleSubmitBtn.disabled = true;
                circleSubmitBtn.textContent = isEdit ? 'Updating...' : 'Saving...';
            }

            try {
                const url = isEdit
                    ? '/api/v1/circles/' + encodeURIComponent(circleId)
                    : '/api/v1/circles';

                const response = await fetch(url, {
                    method: isEdit ? 'PUT' : 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify(body),
                });

                if (handleAuthRedirect(response.status)) return;

                const payload = await response.json().catch(function () { return null; });
                if (!response.ok) {
                    showModalError(circleErrorEl, extractApiError(payload, 'Unable to save circle.'));
                    return;
                }

                hideBootstrapModal('#circleModal');
                showPageAlert(payload.message || (isEdit ? 'Circle updated.' : 'Circle created.'), 'success');
                document.dispatchEvent(new CustomEvent('ppn:circles-updated', { detail: payload.data }));
            } catch (err) {
                showModalError(circleErrorEl, 'Network error while saving circle.');
            } finally {
                if (circleSubmitBtn) {
                    circleSubmitBtn.disabled = false;
                    circleSubmitBtn.innerHTML = originalHtml;
                }
            }
        });
    }

    // -----------------------------------------------------------------
    // 2. Tag Modal Create / Update Submission
    // -----------------------------------------------------------------
    const tagForm = document.getElementById('tagModalForm');
    if (tagForm) {
        const tagErrorEl = document.getElementById('tag-modal-error');
        const tagSubmitBtn = tagForm.querySelector('[data-modal-submit]');

        tagForm.addEventListener('submit', async function (event) {
            event.preventDefault();
            clearModalError(tagErrorEl);

            const tagIdInput = tagForm.querySelector('input[name="tag_id"]');
            const tagId = tagIdInput ? tagIdInput.value.trim() : '';
            const isEdit = tagId !== '';

            const nameInput = tagForm.querySelector('input[name="name"]');
            const colorPicker = tagForm.querySelector('#tag-color');
            const colorHexInput = tagForm.querySelector('#tag-color-hex');
            const descInput = tagForm.querySelector('textarea[name="description"]');

            const nameVal = nameInput ? nameInput.value.trim() : '';
            if (!nameVal) {
                showModalError(tagErrorEl, 'Please enter a tag name.');
                if (nameInput) nameInput.focus();
                return;
            }

            const hexVal = colorHexInput ? colorHexInput.value.trim().toUpperCase() : '';
            const colorVal = hexVal !== '' ? hexVal : (colorPicker ? colorPicker.value.toUpperCase() : '#072F1F');
            const descRaw = descInput ? descInput.value.trim() : '';

            const body = {
                name: nameVal,
                color: colorVal,
                description: descRaw === '' ? null : descRaw,
            };

            const originalHtml = tagSubmitBtn ? tagSubmitBtn.innerHTML : '';
            if (tagSubmitBtn) {
                tagSubmitBtn.disabled = true;
                tagSubmitBtn.textContent = isEdit ? 'Updating...' : 'Saving...';
            }

            try {
                const url = isEdit
                    ? '/api/v1/tags/' + encodeURIComponent(tagId)
                    : '/api/v1/tags';

                const response = await fetch(url, {
                    method: isEdit ? 'PUT' : 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify(body),
                });

                if (handleAuthRedirect(response.status)) return;

                const payload = await response.json().catch(function () { return null; });
                if (!response.ok) {
                    showModalError(tagErrorEl, extractApiError(payload, 'Unable to save tag.'));
                    return;
                }

                hideBootstrapModal('#tagModal');
                showPageAlert(payload.message || (isEdit ? 'Tag updated.' : 'Tag created.'), 'success');
                document.dispatchEvent(new CustomEvent('ppn:tags-updated', { detail: payload.data }));
            } catch (err) {
                showModalError(tagErrorEl, 'Network error while saving tag.');
            } finally {
                if (tagSubmitBtn) {
                    tagSubmitBtn.disabled = false;
                    tagSubmitBtn.innerHTML = originalHtml;
                }
            }
        });
    }

    // -----------------------------------------------------------------
    // 3. API-Backed Delete Confirmation Handler (#confirmDeleteModal)
    // -----------------------------------------------------------------
    const confirmDeleteForm = document.getElementById('confirmDeleteForm');
    let pendingDeleteKind = '';

    document.addEventListener('click', function (event) {
        const trigger = event.target.closest('[data-confirm-delete]');
        if (!trigger || !confirmDeleteForm) return;

        const apiUrl = trigger.getAttribute('data-api-delete-url');
        if (apiUrl) {
            confirmDeleteForm.dataset.apiDeleteUrl = apiUrl;
            pendingDeleteKind = trigger.getAttribute('data-api-delete-kind') || '';
        } else {
            delete confirmDeleteForm.dataset.apiDeleteUrl;
            pendingDeleteKind = '';
        }
    });

    if (confirmDeleteForm) {
        confirmDeleteForm.addEventListener('submit', async function (event) {
            const apiUrl = confirmDeleteForm.dataset.apiDeleteUrl;
            if (!apiUrl) return;

            event.preventDefault();
            try {
                const response = await fetch(apiUrl, {
                    method: 'DELETE',
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json' },
                });

                if (handleAuthRedirect(response.status)) return;

                const payload = await response.json().catch(function () { return null; });
                hideBootstrapModal('#confirmDeleteModal');
                delete confirmDeleteForm.dataset.apiDeleteUrl;

                if (!response.ok) {
                    showPageAlert(extractApiError(payload, 'Unable to delete item.'), 'danger');
                    return;
                }

                showPageAlert((payload && payload.message) || 'Deleted successfully.', 'success');
                const contactsAlert = document.getElementById('contacts-page-alert');
                if (contactsAlert && pendingDeleteKind === 'contact') {
                    contactsAlert.className = 'alert alert-success mb-4';
                    contactsAlert.textContent = (payload && payload.message) || 'Contact deleted successfully.';
                    contactsAlert.classList.remove('d-none');
                }
                const interactionsAlert = document.getElementById('interactions-page-alert');
                if (interactionsAlert && pendingDeleteKind === 'interaction') {
                    interactionsAlert.className = 'alert alert-success mb-4';
                    interactionsAlert.textContent = (payload && payload.message) || 'Interaction deleted successfully.';
                    interactionsAlert.classList.remove('d-none');
                }
                const networkAlert = document.getElementById('network-page-alert');
                if (networkAlert && (pendingDeleteKind === 'relationship' || pendingDeleteKind === 'relationship_type')) {
                    networkAlert.className = 'alert alert-success mb-4';
                    networkAlert.textContent = (payload && payload.message) || 'Removed successfully.';
                    networkAlert.classList.remove('d-none');
                }
                const remindersAlert = document.getElementById('reminders-page-alert');
                if (remindersAlert && pendingDeleteKind === 'reminder') {
                    remindersAlert.className = 'alert alert-success mb-4';
                    remindersAlert.textContent = (payload && payload.message) || 'Reminder deleted successfully.';
                    remindersAlert.classList.remove('d-none');
                }
                if (pendingDeleteKind === 'circle') {
                    document.dispatchEvent(new CustomEvent('ppn:circles-updated'));
                } else if (pendingDeleteKind === 'tag') {
                    document.dispatchEvent(new CustomEvent('ppn:tags-updated'));
                } else if (pendingDeleteKind === 'contact') {
                    document.dispatchEvent(new CustomEvent('ppn:contacts-updated'));
                } else if (pendingDeleteKind === 'interaction') {
                    document.dispatchEvent(new CustomEvent('ppn:interactions-updated'));
                } else if (pendingDeleteKind === 'relationship') {
                    document.dispatchEvent(new CustomEvent('ppn:relationships-updated'));
                } else if (pendingDeleteKind === 'relationship_type') {
                    document.dispatchEvent(new CustomEvent('ppn:relationship-types-updated'));
                } else if (pendingDeleteKind === 'reminder') {
                    document.dispatchEvent(new CustomEvent('ppn:reminders-updated'));
                }
            } catch (err) {
                hideBootstrapModal('#confirmDeleteModal');
                showPageAlert('Network error while deleting item.', 'danger');
            }
        });
    }

    // -----------------------------------------------------------------
    // 4. Live /circles Management Page Loader (with Pagination)
    // -----------------------------------------------------------------
    if (!pageEl) return;

    const circlesListEl = document.getElementById('circles-list');
    const circlesCountEl = document.getElementById('circles-count');
    const circlesSearchEl = document.getElementById('circles-search');
    const circlesPaginationEl = document.getElementById('circles-pagination');

    const tagsListEl = document.getElementById('tags-list');
    const tagsCountEl = document.getElementById('tags-count');
    const tagsSearchEl = document.getElementById('tags-search');
    const tagsPaginationEl = document.getElementById('tags-pagination');

    const CIRCLES_PER_PAGE_OPTIONS = [6, 10, 20, 50];
    const TAGS_PER_PAGE_OPTIONS = [8, 12, 24, 50];
    const CIRCLES_PER_PAGE_STORAGE_KEY = 'ppn_circles_per_page';
    const TAGS_PER_PAGE_STORAGE_KEY = 'ppn_tags_per_page';

    function parseDefaultPerPage(rawValue, allowedOptions, fallback) {
        const parsed = parseInt(rawValue || '', 10);
        return allowedOptions.includes(parsed) ? parsed : fallback;
    }

    function readStoredPerPage(storageKey, allowedOptions) {
        try {
            const raw = window.localStorage ? window.localStorage.getItem(storageKey) : null;
            const parsed = raw ? parseInt(raw, 10) : NaN;
            return allowedOptions.includes(parsed) ? parsed : null;
        } catch (err) {
            return null;
        }
    }

    function persistPerPage(storageKey, value) {
        try {
            if (window.localStorage) {
                window.localStorage.setItem(storageKey, String(value));
            }
        } catch (err) {
            // Ignore storage errors in restricted contexts
        }
    }

    const defaultCirclesPerPage = parseDefaultPerPage(pageEl.dataset.circlesPerPage, CIRCLES_PER_PAGE_OPTIONS, 6);
    const defaultTagsPerPage = parseDefaultPerPage(pageEl.dataset.tagsPerPage, TAGS_PER_PAGE_OPTIONS, 8);

    let circlesPage = 1;
    let circlesPerPage = readStoredPerPage(CIRCLES_PER_PAGE_STORAGE_KEY, CIRCLES_PER_PAGE_OPTIONS) || defaultCirclesPerPage;
    let circlesSearchTimer = null;
    let circlesAbortController = null;
    let circlesRequestSeq = 0;

    let tagsPage = 1;
    let tagsPerPage = readStoredPerPage(TAGS_PER_PAGE_STORAGE_KEY, TAGS_PER_PAGE_OPTIONS) || defaultTagsPerPage;
    let tagsSearchTimer = null;
    let tagsAbortController = null;
    let tagsRequestSeq = 0;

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

    function renderCardPagination(containerEl, pagination, config) {
        if (!containerEl) return;
        while (containerEl.firstChild) containerEl.removeChild(containerEl.firstChild);

        if (!pagination || !pagination.total || pagination.total <= 0) {
            containerEl.classList.add('d-none');
            return;
        }

        containerEl.classList.remove('d-none');

        const bar = document.createElement('div');
        bar.className = 'table-footer-control ppn-card-pagination-bar';

        const from = pagination.from || ((pagination.current_page - 1) * pagination.per_page + 1);
        const to = pagination.to || Math.min(pagination.current_page * pagination.per_page, pagination.total);

        const info = document.createElement('span');
        info.className = 'table-pagination-info';
        info.textContent = 'Showing ' + from + '\u2013' + to + ' of ' + pagination.total + ' ' +
            (pagination.total === 1 ? config.singular : config.plural);

        const controlsWrap = document.createElement('div');
        controlsWrap.className = 'contacts-pagination-controls';

        // Per-page selector
        const perPageWrap = document.createElement('div');
        perPageWrap.className = 'contacts-per-page-wrap';

        const perPageLabel = document.createElement('label');
        perPageLabel.setAttribute('for', config.perPageSelectId);
        perPageLabel.textContent = 'Per page';

        const perPageSelect = document.createElement('select');
        perPageSelect.id = config.perPageSelectId;
        perPageSelect.className = 'form-select-custom contacts-per-page-select';
        perPageSelect.setAttribute('aria-label', config.plural + ' per page');

        config.perPageOptions.forEach(function (size) {
            const opt = document.createElement('option');
            opt.value = String(size);
            opt.textContent = String(size);
            if (size === config.perPage) {
                opt.selected = true;
            }
            perPageSelect.appendChild(opt);
        });

        perPageSelect.addEventListener('change', function () {
            const nextSize = parseInt(perPageSelect.value, 10);
            if (!config.perPageOptions.includes(nextSize)) return;
            config.onPerPageChange(nextSize);
        });

        perPageWrap.appendChild(perPageLabel);
        perPageWrap.appendChild(perPageSelect);

        // Page navigation
        const nav = document.createElement('nav');
        nav.setAttribute('aria-label', config.navLabel);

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
                config.onPageChange(pagination.current_page - 1);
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
                    config.onPageChange(item);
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
                config.onPageChange(pagination.current_page + 1);
            }
        });
        nextLi.appendChild(nextBtn);
        ul.appendChild(nextLi);

        nav.appendChild(ul);
        controlsWrap.appendChild(perPageWrap);
        controlsWrap.appendChild(nav);
        bar.appendChild(info);
        bar.appendChild(controlsWrap);
        containerEl.appendChild(bar);
    }

    function createActionButtons(modalSelector, fields, deleteUrl, deleteKind, deleteTitle, deleteMessage) {
        const actionsWrap = document.createElement('div');
        actionsWrap.className = 'd-flex align-items-center gap-2 flex-shrink-0';

        const editBtn = document.createElement('button');
        editBtn.type = 'button';
        editBtn.className = 'btn-custom btn-custom-light btn-custom-sm';
        editBtn.setAttribute('data-open-modal', modalSelector);
        editBtn.setAttribute('data-mode', 'edit');
        editBtn.setAttribute('data-fields', JSON.stringify(fields));
        const editIcon = document.createElement('i');
        editIcon.className = 'bi bi-pencil';
        editBtn.appendChild(editIcon);
        editBtn.appendChild(document.createTextNode(' Edit'));

        const delBtn = document.createElement('button');
        delBtn.type = 'button';
        delBtn.className = 'btn-custom btn-custom-light btn-custom-sm text-danger';
        delBtn.setAttribute('data-confirm-delete', 'true');
        delBtn.setAttribute('data-confirm-action', '#');
        delBtn.setAttribute('data-api-delete-url', deleteUrl);
        delBtn.setAttribute('data-api-delete-kind', deleteKind);
        delBtn.setAttribute('data-confirm-title', deleteTitle);
        delBtn.setAttribute('data-confirm-message', deleteMessage);
        const delIcon = document.createElement('i');
        delIcon.className = 'bi bi-trash';
        delBtn.appendChild(delIcon);

        actionsWrap.appendChild(editBtn);
        actionsWrap.appendChild(delBtn);
        return actionsWrap;
    }

    function renderCircles(circles, pagination, query) {
        if (!circlesListEl) return;
        while (circlesListEl.firstChild) circlesListEl.removeChild(circlesListEl.firstChild);

        const total = pagination && typeof pagination.total === 'number' ? pagination.total : circles.length;
        if (circlesCountEl) {
            circlesCountEl.textContent = String(total);
        }

        if (!circles.length) {
            const empty = document.createElement('div');
            empty.className = 'text-muted-green small py-4 text-center';
            empty.textContent = query
                ? 'No circles match "' + query + '".'
                : 'No circles found. Click "New Circle" to create your first relationship ring.';
            circlesListEl.appendChild(empty);
            renderCardPagination(circlesPaginationEl, null, {});
            return;
        }

        circles.forEach(function (circle) {
            const colorHex = (circle.color || '#072F1F').toUpperCase();

            const card = document.createElement('div');
            card.className = 'border rounded-3 p-3 d-flex align-items-start justify-content-between gap-3';

            const left = document.createElement('div');
            left.className = 'd-flex align-items-start gap-3 min-w-0';

            const swatch = document.createElement('span');
            swatch.className = 'rounded-3 flex-shrink-0 border';
            swatch.style.width = '36px';
            swatch.style.height = '36px';
            swatch.style.backgroundColor = colorHex;
            swatch.title = colorHex;

            const info = document.createElement('div');
            info.className = 'min-w-0';

            const titleRow = document.createElement('div');
            titleRow.className = 'd-flex flex-wrap align-items-center gap-2';

            const nameEl = document.createElement('strong');
            nameEl.className = 'text-main';
            nameEl.textContent = circle.name;

            const cadenceBadge = document.createElement('span');
            cadenceBadge.className = 'badge-table';
            cadenceBadge.textContent = circle.cadence_days
                ? 'Every ' + circle.cadence_days + 'd'
                : 'No cadence';

            const hexLabel = document.createElement('span');
            hexLabel.className = 'text-muted-green small font-monospace';
            hexLabel.textContent = colorHex;

            titleRow.appendChild(nameEl);
            titleRow.appendChild(cadenceBadge);
            titleRow.appendChild(hexLabel);
            info.appendChild(titleRow);

            if (circle.description) {
                const descEl = document.createElement('p');
                descEl.className = 'text-muted-green small mb-0 mt-1';
                descEl.textContent = circle.description;
                info.appendChild(descEl);
            }

            left.appendChild(swatch);
            left.appendChild(info);

            const fields = {
                circle_id: circle.id,
                name: circle.name,
                color: colorHex.toLowerCase(),
                cadence_days: circle.cadence_days !== null && circle.cadence_days !== undefined ? String(circle.cadence_days) : '',
                description: circle.description || '',
            };

            const actions = createActionButtons(
                '#circleModal',
                fields,
                '/api/v1/circles/' + circle.id,
                'circle',
                'Delete Circle',
                'Are you sure you want to delete the "' + circle.name + '" circle?'
            );

            card.appendChild(left);
            card.appendChild(actions);
            circlesListEl.appendChild(card);
        });

        renderCardPagination(circlesPaginationEl, pagination, {
            singular: 'circle',
            plural: 'circles',
            perPageSelectId: 'circles-per-page',
            perPageOptions: CIRCLES_PER_PAGE_OPTIONS,
            perPage: circlesPerPage,
            navLabel: 'Circles pagination',
            onPerPageChange: function (nextSize) {
                circlesPerPage = nextSize;
                persistPerPage(CIRCLES_PER_PAGE_STORAGE_KEY, circlesPerPage);
                circlesPage = 1;
                loadCircles({ scrollIntoView: true });
            },
            onPageChange: function (nextPage) {
                circlesPage = nextPage;
                loadCircles({ scrollIntoView: true });
            },
        });
    }

    function renderTags(tags, pagination, query) {
        if (!tagsListEl) return;
        while (tagsListEl.firstChild) tagsListEl.removeChild(tagsListEl.firstChild);

        const total = pagination && typeof pagination.total === 'number' ? pagination.total : tags.length;
        if (tagsCountEl) {
            tagsCountEl.textContent = String(total);
        }

        if (!tags.length) {
            const empty = document.createElement('div');
            empty.className = 'text-muted-green small py-4 text-center';
            empty.textContent = query
                ? 'No tags match "' + query + '".'
                : 'No tags found. Click "New Tag" to create a cross-cutting label.';
            tagsListEl.appendChild(empty);
            renderCardPagination(tagsPaginationEl, null, {});
            return;
        }

        tags.forEach(function (tag) {
            const colorHex = (tag.color || '#072F1F').toUpperCase();

            const row = document.createElement('div');
            row.className = 'border rounded-3 p-3 d-flex align-items-start justify-content-between gap-2';

            const left = document.createElement('div');
            left.className = 'min-w-0';

            const top = document.createElement('div');
            top.className = 'd-flex flex-wrap align-items-center gap-2';

            const badge = document.createElement('span');
            badge.className = 'badge-table';
            badge.style.backgroundColor = colorHex;
            badge.style.color = getContrastTextColor(colorHex);
            badge.textContent = tag.name;

            const hexLabel = document.createElement('span');
            hexLabel.className = 'text-muted-green small font-monospace';
            hexLabel.textContent = colorHex;

            top.appendChild(badge);
            top.appendChild(hexLabel);
            left.appendChild(top);

            if (tag.description) {
                const descEl = document.createElement('p');
                descEl.className = 'text-muted-green small mb-0 mt-1';
                descEl.textContent = tag.description;
                left.appendChild(descEl);
            }

            const fields = {
                tag_id: tag.id,
                name: tag.name,
                color: colorHex.toLowerCase(),
                description: tag.description || '',
            };

            const actions = createActionButtons(
                '#tagModal',
                fields,
                '/api/v1/tags/' + tag.id,
                'tag',
                'Delete Tag',
                'Are you sure you want to delete the "' + tag.name + '" tag?'
            );

            row.appendChild(left);
            row.appendChild(actions);
            tagsListEl.appendChild(row);
        });

        renderCardPagination(tagsPaginationEl, pagination, {
            singular: 'tag',
            plural: 'tags',
            perPageSelectId: 'tags-per-page',
            perPageOptions: TAGS_PER_PAGE_OPTIONS,
            perPage: tagsPerPage,
            navLabel: 'Tags pagination',
            onPerPageChange: function (nextSize) {
                tagsPerPage = nextSize;
                persistPerPage(TAGS_PER_PAGE_STORAGE_KEY, tagsPerPage);
                tagsPage = 1;
                loadTags({ scrollIntoView: true });
            },
            onPageChange: function (nextPage) {
                tagsPage = nextPage;
                loadTags({ scrollIntoView: true });
            },
        });
    }

    async function loadCircles(options) {
        const opts = options || {};
        const seq = ++circlesRequestSeq;

        if (circlesAbortController) {
            circlesAbortController.abort();
        }
        circlesAbortController = typeof AbortController !== 'undefined' ? new AbortController() : null;

        const base = pageEl.dataset.circlesEndpoint || '/api/v1/circles';
        const q = circlesSearchEl ? circlesSearchEl.value.trim() : '';
        const params = new URLSearchParams();
        if (q) params.set('q', q);
        params.set('page', String(circlesPage));
        params.set('per_page', String(circlesPerPage));

        if (circlesListEl) {
            circlesListEl.setAttribute('aria-busy', 'true');
            circlesListEl.classList.add('opacity-50');
        }

        try {
            const response = await fetch(base + '?' + params.toString(), {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' },
                signal: circlesAbortController ? circlesAbortController.signal : undefined,
            });
            if (seq !== circlesRequestSeq) return;
            if (handleAuthRedirect(response.status)) return;

            const payload = await response.json().catch(function () { return null; });
            if (seq !== circlesRequestSeq) return;
            if (!response.ok || !payload || !payload.data) {
                showPageAlert(extractApiError(payload, 'Unable to load circles.'), 'danger');
                return;
            }

            const pagination = payload.data.pagination || null;
            if (pagination && pagination.total > 0 && pagination.current_page > pagination.last_page && !opts._clamped) {
                circlesPage = pagination.last_page;
                return loadCircles({
                    scrollIntoView: Boolean(opts.scrollIntoView),
                    _clamped: true,
                });
            }

            if (pagination && typeof pagination.current_page === 'number') {
                circlesPage = pagination.current_page;
            }

            renderCircles(payload.data.circles || [], pagination, q);

            if (opts.scrollIntoView && circlesListEl) {
                const card = circlesListEl.closest('.card') || circlesListEl;
                if (typeof card.scrollIntoView === 'function') {
                    card.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                }
            }
        } catch (err) {
            if (err && err.name === 'AbortError') return;
            if (seq !== circlesRequestSeq) return;
            showPageAlert('Network error while loading circles.', 'danger');
        } finally {
            if (seq === circlesRequestSeq && circlesListEl) {
                circlesListEl.removeAttribute('aria-busy');
                circlesListEl.classList.remove('opacity-50');
            }
        }
    }

    async function loadTags(options) {
        const opts = options || {};
        const seq = ++tagsRequestSeq;

        if (tagsAbortController) {
            tagsAbortController.abort();
        }
        tagsAbortController = typeof AbortController !== 'undefined' ? new AbortController() : null;

        const base = pageEl.dataset.tagsEndpoint || '/api/v1/tags';
        const q = tagsSearchEl ? tagsSearchEl.value.trim() : '';
        const params = new URLSearchParams();
        if (q) params.set('q', q);
        params.set('page', String(tagsPage));
        params.set('per_page', String(tagsPerPage));

        if (tagsListEl) {
            tagsListEl.setAttribute('aria-busy', 'true');
            tagsListEl.classList.add('opacity-50');
        }

        try {
            const response = await fetch(base + '?' + params.toString(), {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' },
                signal: tagsAbortController ? tagsAbortController.signal : undefined,
            });
            if (seq !== tagsRequestSeq) return;
            if (handleAuthRedirect(response.status)) return;

            const payload = await response.json().catch(function () { return null; });
            if (seq !== tagsRequestSeq) return;
            if (!response.ok || !payload || !payload.data) {
                showPageAlert(extractApiError(payload, 'Unable to load tags.'), 'danger');
                return;
            }

            const pagination = payload.data.pagination || null;
            if (pagination && pagination.total > 0 && pagination.current_page > pagination.last_page && !opts._clamped) {
                tagsPage = pagination.last_page;
                return loadTags({
                    scrollIntoView: Boolean(opts.scrollIntoView),
                    _clamped: true,
                });
            }

            if (pagination && typeof pagination.current_page === 'number') {
                tagsPage = pagination.current_page;
            }

            renderTags(payload.data.tags || [], pagination, q);

            if (opts.scrollIntoView && tagsListEl) {
                const card = tagsListEl.closest('.card') || tagsListEl;
                if (typeof card.scrollIntoView === 'function') {
                    card.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                }
            }
        } catch (err) {
            if (err && err.name === 'AbortError') return;
            if (seq !== tagsRequestSeq) return;
            showPageAlert('Network error while loading tags.', 'danger');
        } finally {
            if (seq === tagsRequestSeq && tagsListEl) {
                tagsListEl.removeAttribute('aria-busy');
                tagsListEl.classList.remove('opacity-50');
            }
        }
    }

    if (circlesSearchEl) {
        circlesSearchEl.addEventListener('input', function () {
            if (circlesSearchTimer) clearTimeout(circlesSearchTimer);
            circlesSearchTimer = setTimeout(function () {
                circlesPage = 1;
                loadCircles();
            }, 200);
        });
    }
    if (tagsSearchEl) {
        tagsSearchEl.addEventListener('input', function () {
            if (tagsSearchTimer) clearTimeout(tagsSearchTimer);
            tagsSearchTimer = setTimeout(function () {
                tagsPage = 1;
                loadTags();
            }, 200);
        });
    }

    document.addEventListener('ppn:circles-updated', function () {
        loadCircles();
    });
    document.addEventListener('ppn:tags-updated', function () {
        loadTags();
    });

    loadCircles();
    loadTags();
});
