/* ========================================================================
   Private Personal Network - Interactions API & Interaction Log Page
   ======================================================================== */

document.addEventListener('DOMContentLoaded', function () {
    const modalEl = document.getElementById('interactionModal');
    const formEl = document.getElementById('interactionModalForm');
    const interactionsPageEl = document.getElementById('interactions-page');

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
        const marginClass = el.id === 'interaction-api-error' ? 'mt-3 mb-0 ' : 'mb-4 ';
        el.className = 'alert ' + marginClass + (type === 'danger' ? 'alert-danger' : 'alert-success');
        el.textContent = message;
        el.classList.remove('d-none');
    }

    function hideAlert(el) {
        if (!el) return;
        el.textContent = '';
        el.classList.add('d-none');
    }

    function formatDisplayDateTime(isoString) {
        if (!isoString) return '';
        const date = new Date(isoString);
        if (Number.isNaN(date.getTime())) return isoString;
        return date.toLocaleString(undefined, {
            year: 'numeric',
            month: 'short',
            day: 'numeric',
            hour: 'numeric',
            minute: '2-digit',
        });
    }

    function formatDisplayDate(dateStr) {
        if (!dateStr) return '';
        const parts = String(dateStr).split('-');
        if (parts.length !== 3) return dateStr;
        const date = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]));
        if (Number.isNaN(date.getTime())) return dateStr;
        return date.toLocaleDateString(undefined, {
            year: 'numeric',
            month: 'short',
            day: 'numeric',
        });
    }

    function typeBadgeMeta(type) {
        const map = {
            'Call': { icon: 'bi-telephone-fill', badge: 'success' },
            'Meeting': { icon: 'bi-people-fill', badge: 'success' },
            'WhatsApp / Message': { icon: 'bi-chat-dots-fill', badge: '' },
            'Email': { icon: 'bi-envelope-fill', badge: '' },
            'Favor': { icon: 'bi-heart-fill', badge: 'warning' },
            'Gift Idea': { icon: 'bi-gift-fill', badge: 'warning' },
            'Life Update': { icon: 'bi-stars', badge: 'success' },
            'General Note': { icon: 'bi-journal-text', badge: '' },
        };
        return map[type] || { icon: 'bi-journal-text', badge: '' };
    }

    // -----------------------------------------------------------------
    // 1. Live Contacts Dropdown Loader (Modal & Page Filter)
    // -----------------------------------------------------------------
    let cachedContactsPromise = null;

    async function loadContactOptions(forceRefresh) {
        if (!cachedContactsPromise || forceRefresh) {
            cachedContactsPromise = (async function () {
                const response = await fetch('/api/v1/contacts/options', {
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json' },
                });
                if (handleAuthRedirect(response.status)) return [];
                const payload = await response.json().catch(function () { return null; });
                return response.ok && payload && payload.data ? (payload.data.contacts || []) : [];
            })();
        }
        return cachedContactsPromise;
    }

    function populateContactSelect(selectEl, contacts, defaultLabel, disableDefault) {
        if (!selectEl) return;
        const currentValue = selectEl.value;
        while (selectEl.firstChild) selectEl.removeChild(selectEl.firstChild);

        const defaultOpt = document.createElement('option');
        defaultOpt.value = '';
        defaultOpt.textContent = defaultLabel;
        if (disableDefault) {
            defaultOpt.disabled = true;
            defaultOpt.selected = true;
        }
        selectEl.appendChild(defaultOpt);

        contacts.forEach(function (contact) {
            const opt = document.createElement('option');
            opt.value = String(contact.id);
            const circleNames = (contact.circles || []).map(function (c) { return c.name; }).join(', ');
            opt.textContent = circleNames
                ? contact.full_name + ' (' + circleNames + ')'
                : contact.full_name;
            opt.dataset.searchText = [contact.full_name, contact.nickname, contact.company, circleNames]
                .filter(Boolean)
                .join(' ');
            selectEl.appendChild(opt);
        });

        if (currentValue && Array.from(selectEl.options).some(function (o) { return o.value === currentValue; })) {
            selectEl.value = currentValue;
        }

        if (window.PPNSearchableSelect) {
            window.PPNSearchableSelect.refresh(selectEl);
        }
    }

    async function refreshContactDropdowns(forceRefresh) {
        const contacts = await loadContactOptions(Boolean(forceRefresh));
        const selectPlaceholder = contacts.length ? 'Select contact...' : 'No contacts found — add a contact first';
        populateContactSelect(
            document.getElementById('interaction-contact'),
            contacts,
            selectPlaceholder,
            true
        );
        populateContactSelect(
            document.getElementById('interactions-contact-filter'),
            contacts,
            'All Contacts',
            false
        );
        populateContactSelect(
            document.getElementById('checkin-contact'),
            contacts,
            selectPlaceholder,
            true
        );
        populateContactSelect(
            document.getElementById('reminder-contact'),
            contacts,
            selectPlaceholder,
            true
        );
        return contacts;
    }

    document.addEventListener('click', function (event) {
        if (event.target.closest('[data-open-modal="#checkinModal"], [data-open-modal="#reminderModal"]')) {
            refreshContactDropdowns(true);
        }
    });

    document.addEventListener('ppn:contacts-updated', function () {
        refreshContactDropdowns(true);
    });

    // -----------------------------------------------------------------
    // 2. Interaction Modal (Create & Edit via API)
    // -----------------------------------------------------------------
    if (modalEl && formEl) {
        const errorEl = document.getElementById('interaction-api-error');
        const idInput = document.getElementById('interaction-id');
        const contactSelect = document.getElementById('interaction-contact');
        const typeSelect = document.getElementById('interaction-type');
        const occurredAtInput = document.getElementById('interaction-occurred-at');
        const summaryInput = document.getElementById('interaction-summary');
        const notesInput = document.getElementById('interaction-notes');
        const followupSwitch = document.getElementById('interaction-schedule-followup');
        const followupDateInput = document.getElementById('interaction-followup-date');
        const followupNoteInput = document.getElementById('interaction-followup-note');
        const submitBtn = document.getElementById('interaction-modal-submit');
        const modalTitleEl = document.getElementById('interactionModalTitle');
        const modalBodyEl = modalEl.querySelector('.modal-body');

        let isSubmitting = false;

        function setModalLabels(isEdit) {
            if (modalTitleEl) {
                modalTitleEl.textContent = isEdit
                    ? (modalEl.getAttribute('data-edit-title') || 'Edit Interaction')
                    : (modalEl.getAttribute('data-default-title') || 'Log Interaction & Note');
            }
            if (submitBtn) {
                while (submitBtn.firstChild) submitBtn.removeChild(submitBtn.firstChild);
                const icon = document.createElement('i');
                icon.className = 'bi bi-check-lg';
                submitBtn.appendChild(icon);
                submitBtn.appendChild(document.createTextNode(
                    ' ' + (isEdit
                        ? (modalEl.getAttribute('data-edit-submit') || 'Update Interaction')
                        : (modalEl.getAttribute('data-default-submit') || 'Save Interaction'))
                ));
            }
        }

        function setFlatpickrValue(inputEl, val) {
            if (!inputEl) return;
            inputEl.value = val || '';
            if (inputEl._flatpickr) {
                if (val) {
                    inputEl._flatpickr.setDate(val, true);
                } else {
                    inputEl._flatpickr.clear();
                }
            }
        }

        document.addEventListener('click', function (event) {
            const createTrigger = event.target.closest('[data-open-modal="#interactionModal"]');
            if (!createTrigger) return;
            delete modalEl.dataset.editingInteractionId;
            if (idInput) idInput.value = '';
            hideAlert(errorEl);
            refreshContactDropdowns(true);
            setTimeout(function () {
                if (occurredAtInput && !occurredAtInput.value) {
                    setFlatpickrValue(occurredAtInput, new Date());
                }
            }, 0);
        });

        async function openEditInteractionModal(interactionId) {
            const pageAlert = document.getElementById('interactions-page-alert');
            try {
                const [interactionResp] = await Promise.all([
                    fetch('/api/v1/interactions/' + encodeURIComponent(interactionId), {
                        credentials: 'same-origin',
                        headers: { 'Accept': 'application/json' },
                    }),
                    refreshContactDropdowns(false),
                ]);

                if (handleAuthRedirect(interactionResp.status)) return;

                const payload = await interactionResp.json().catch(function () { return null; });
                if (!interactionResp.ok || !payload || !payload.data || !payload.data.interaction) {
                    showAlert(pageAlert, extractApiError(payload, 'Unable to load interaction.'), 'danger');
                    return;
                }

                const interaction = payload.data.interaction;
                formEl.reset();
                hideAlert(errorEl);

                if (idInput) idInput.value = String(interaction.id);
                modalEl.dataset.editingInteractionId = String(interaction.id);
                setModalLabels(true);

                if (contactSelect) {
                    contactSelect.value = String(interaction.contact_id || '');
                }
                if (typeSelect) {
                    typeSelect.value = interaction.type || 'Call';
                }
                setFlatpickrValue(occurredAtInput, interaction.occurred_at_input || interaction.occurred_at || '');
                if (summaryInput) summaryInput.value = interaction.summary || '';
                if (notesInput) notesInput.value = interaction.notes || '';

                const hasFollowup = Boolean(interaction.followup_date || interaction.followup_note);
                if (followupSwitch) {
                    followupSwitch.checked = hasFollowup;
                    followupSwitch.dispatchEvent(new Event('change', { bubbles: true }));
                }
                setFlatpickrValue(followupDateInput, interaction.followup_date || '');
                if (followupNoteInput) followupNoteInput.value = interaction.followup_note || '';

                if (typeof bootstrap !== 'undefined') {
                    bootstrap.Modal.getOrCreateInstance(modalEl).show();
                }
            } catch (err) {
                showAlert(pageAlert, 'Network error while loading interaction.', 'danger');
            }
        }

        document.addEventListener('click', function (event) {
            const editBtn = event.target.closest('[data-edit-interaction-id]');
            if (!editBtn) return;
            event.preventDefault();
            openEditInteractionModal(editBtn.getAttribute('data-edit-interaction-id'));
        });

        async function submitInteractionModal() {
            if (isSubmitting) return;
            isSubmitting = true;

            const originalNodes = submitBtn
                ? Array.from(submitBtn.childNodes).map(function (n) { return n.cloneNode(true); })
                : null;

            try {
                hideAlert(errorEl);

                const contactId = contactSelect ? contactSelect.value.trim() : '';
                const typeVal = typeSelect ? typeSelect.value.trim() : '';
                const occurredAtVal = occurredAtInput ? occurredAtInput.value.trim() : '';
                const summaryVal = summaryInput ? summaryInput.value.trim() : '';
                const notesVal = notesInput ? notesInput.value.trim() : '';
                const scheduleFollowup = Boolean(followupSwitch && followupSwitch.checked);
                const followupDateVal = scheduleFollowup && followupDateInput ? followupDateInput.value.trim() : '';
                const followupNoteVal = scheduleFollowup && followupNoteInput ? followupNoteInput.value.trim() : '';

                if (!contactId) {
                    showAlert(errorEl, 'Please select a contact.', 'danger');
                    if (modalBodyEl) modalBodyEl.scrollTop = 0;
                    if (contactSelect) contactSelect.focus();
                    return;
                }
                if (!occurredAtVal) {
                    showAlert(errorEl, 'Please pick a date and time for this interaction.', 'danger');
                    if (modalBodyEl) modalBodyEl.scrollTop = 0;
                    if (occurredAtInput) occurredAtInput.focus();
                    return;
                }
                if (!notesVal) {
                    showAlert(errorEl, 'Please enter notes for this interaction.', 'danger');
                    if (modalBodyEl) modalBodyEl.scrollTop = 0;
                    if (notesInput) notesInput.focus();
                    return;
                }

                const editId = (idInput ? idInput.value.trim() : '')
                    || (modalEl.dataset.editingInteractionId || '').trim();
                const isEdit = editId !== '';

                if (submitBtn) {
                    submitBtn.disabled = true;
                    submitBtn.textContent = isEdit ? 'Updating...' : 'Saving...';
                }

                const endpoint = isEdit
                    ? '/api/v1/interactions/' + encodeURIComponent(editId)
                    : '/api/v1/interactions';

                const bodyPayload = {
                    contact_id: Number(contactId),
                    type: typeVal,
                    occurred_at: occurredAtVal,
                    summary: summaryVal || null,
                    notes: notesVal,
                    schedule_followup: scheduleFollowup,
                    followup_date: followupDateVal || null,
                    followup_note: followupNoteVal || null,
                };

                const response = await fetch(endpoint, {
                    method: isEdit ? 'PUT' : 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify(bodyPayload),
                });

                if (handleAuthRedirect(response.status)) return;

                const payload = await response.json().catch(function () { return null; });
                if (!response.ok) {
                    showAlert(errorEl, extractApiError(payload, 'Unable to save interaction.'), 'danger');
                    if (modalBodyEl) modalBodyEl.scrollTop = 0;
                    return;
                }

                delete modalEl.dataset.editingInteractionId;
                if (typeof bootstrap !== 'undefined') {
                    bootstrap.Modal.getOrCreateInstance(modalEl).hide();
                }

                document.dispatchEvent(new CustomEvent('ppn:interactions-updated', { detail: payload ? payload.data : null }));

                const pageAlert = document.getElementById('interactions-page-alert');
                if (pageAlert) {
                    showAlert(
                        pageAlert,
                        isEdit ? 'Interaction updated successfully.' : 'Interaction logged successfully.',
                        'success'
                    );
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                }
            } catch (err) {
                showAlert(errorEl, 'Network error while saving interaction.', 'danger');
                if (modalBodyEl) modalBodyEl.scrollTop = 0;
            } finally {
                if (submitBtn) {
                    if (originalNodes) {
                        while (submitBtn.firstChild) submitBtn.removeChild(submitBtn.firstChild);
                        originalNodes.forEach(function (n) { submitBtn.appendChild(n); });
                    }
                    submitBtn.disabled = false;
                }
                isSubmitting = false;
            }
        }

        if (submitBtn) {
            submitBtn.addEventListener('click', function (event) {
                event.preventDefault();
                submitInteractionModal();
            });
        }

        formEl.addEventListener('submit', function (event) {
            event.preventDefault();
            submitInteractionModal();
        });
    }

    refreshContactDropdowns(false);

    // -----------------------------------------------------------------
    // 3. Live /interactions Directory & Chronological Feed
    // -----------------------------------------------------------------
    if (!interactionsPageEl) return;

    const listEl = document.getElementById('interactions-list');
    const countEl = document.getElementById('interactions-count');
    const searchEl = document.getElementById('interactions-search');
    const contactFilterEl = document.getElementById('interactions-contact-filter');
    const typeFilterEl = document.getElementById('interactions-type-filter');
    const sortEl = document.getElementById('interactions-sort');
    const paginationEl = document.getElementById('interactions-pagination');
    const defaultAvatar = interactionsPageEl.dataset.defaultAvatar || '/assets/images/default-avatar.svg';
    const PER_PAGE_OPTIONS = [5, 8, 15, 30];
    const PER_PAGE_STORAGE_KEY = 'ppn_interactions_per_page';

    function getInitialPerPage() {
        try {
            const stored = parseInt(localStorage.getItem(PER_PAGE_STORAGE_KEY) || '', 10);
            if (PER_PAGE_OPTIONS.includes(stored)) {
                return stored;
            }
        } catch (e) {
            // Ignore storage access errors
        }
        const fallback = parseInt(interactionsPageEl.dataset.defaultPerPage || '8', 10);
        return PER_PAGE_OPTIONS.includes(fallback) ? fallback : 8;
    }

    function persistPerPage(value) {
        try {
            localStorage.setItem(PER_PAGE_STORAGE_KEY, String(value));
        } catch (e) {
            // Ignore storage access errors
        }
    }

    function getInitialPage() {
        const params = new URLSearchParams(window.location.search);
        const parsed = parseInt(params.get('page') || '1', 10);
        return Number.isFinite(parsed) && parsed > 0 ? parsed : 1;
    }

    let currentPage = getInitialPage();
    let perPage = getInitialPerPage();
    let loadSeq = 0;
    let searchDebounceTimer = null;

    function renderInteractions(interactions, pagination) {
        if (!listEl) return;
        while (listEl.firstChild) listEl.removeChild(listEl.firstChild);

        const total = pagination && typeof pagination.total === 'number' ? pagination.total : interactions.length;
        if (countEl) countEl.textContent = String(total);

        if (!interactions.length) {
            const empty = document.createElement('div');
            empty.className = 'card ppn-interaction-card p-4 text-center';

            const title = document.createElement('h6');
            title.className = 'fw-bold text-main mb-1';
            title.textContent = 'No interactions logged yet';

            const desc = document.createElement('p');
            desc.className = 'text-muted-green small mb-3';
            desc.textContent = 'Log a call, meeting, favor, gift idea, or life update to build your timeline.';

            const btnWrap = document.createElement('div');
            const addBtn = document.createElement('button');
            addBtn.type = 'button';
            addBtn.className = 'btn-custom btn-custom-primary btn-custom-sm';
            addBtn.setAttribute('data-open-modal', '#interactionModal');
            addBtn.setAttribute('data-mode', 'create');
            addBtn.textContent = 'Log Interaction';

            btnWrap.appendChild(addBtn);
            empty.appendChild(title);
            empty.appendChild(desc);
            empty.appendChild(btnWrap);
            listEl.appendChild(empty);
            renderPagination(null);
            return;
        }

        interactions.forEach(function (item) {
            const card = document.createElement('div');
            card.className = 'card ppn-interaction-card';

            // Sleek single-line header: avatar + name · datetime | badge + icon buttons
            const top = document.createElement('div');
            top.className = 'd-flex flex-wrap align-items-center justify-content-between gap-2';

            const contactWrap = document.createElement('div');
            contactWrap.className = 'd-flex align-items-center gap-2 min-w-0';

            const contactInfo = item.contact || {};
            const img = document.createElement('img');
            img.src = contactInfo.photo_url || defaultAvatar;
            img.alt = contactInfo.full_name || 'Contact';
            img.className = 'ppn-interaction-avatar border';
            img.onerror = function () { img.src = defaultAvatar; };

            const identityLine = document.createElement('div');
            identityLine.className = 'd-flex flex-wrap align-items-baseline gap-2 min-w-0';

            const nameEl = document.createElement('span');
            nameEl.className = 'fw-semibold text-main small text-truncate';
            nameEl.textContent = contactInfo.full_name || 'Unknown Contact';

            const dotEl = document.createElement('span');
            dotEl.className = 'text-muted-green fs-xs';
            dotEl.setAttribute('aria-hidden', 'true');
            dotEl.textContent = '·';

            const metaLine = document.createElement('span');
            metaLine.className = 'text-muted-green fs-xs text-nowrap';
            metaLine.textContent = formatDisplayDateTime(item.occurred_at);

            identityLine.appendChild(nameEl);
            identityLine.appendChild(dotEl);
            identityLine.appendChild(metaLine);
            contactWrap.appendChild(img);
            contactWrap.appendChild(identityLine);

            const rightWrap = document.createElement('div');
            rightWrap.className = 'd-flex align-items-center gap-1 ms-auto';

            const meta = typeBadgeMeta(item.type);
            const typeBadge = document.createElement('span');
            typeBadge.className = 'badge-table ' + meta.badge + ' d-inline-flex align-items-center gap-1 me-1';
            const typeIcon = document.createElement('i');
            typeIcon.className = 'bi ' + meta.icon;
            typeBadge.appendChild(typeIcon);
            typeBadge.appendChild(document.createTextNode(' ' + item.type));

            const editBtn = document.createElement('button');
            editBtn.type = 'button';
            editBtn.className = 'table-btn-action';
            editBtn.title = 'Edit interaction';
            editBtn.setAttribute('aria-label', 'Edit interaction');
            editBtn.setAttribute('data-edit-interaction-id', String(item.id));
            const editIcon = document.createElement('i');
            editIcon.className = 'bi bi-pencil';
            editBtn.appendChild(editIcon);

            const delBtn = document.createElement('button');
            delBtn.type = 'button';
            delBtn.className = 'table-btn-action delete';
            delBtn.title = 'Delete interaction';
            delBtn.setAttribute('aria-label', 'Delete interaction');
            delBtn.setAttribute('data-confirm-delete', 'true');
            delBtn.setAttribute('data-confirm-action', '#');
            delBtn.setAttribute('data-api-delete-url', '/api/v1/interactions/' + item.id);
            delBtn.setAttribute('data-api-delete-kind', 'interaction');
            delBtn.setAttribute('data-confirm-title', 'Delete Interaction');
            delBtn.setAttribute(
                'data-confirm-message',
                'Are you sure you want to delete this ' + item.type.toLowerCase() + ' entry?'
            );
            const delIcon = document.createElement('i');
            delIcon.className = 'bi bi-trash';
            delBtn.appendChild(delIcon);

            rightWrap.appendChild(typeBadge);
            rightWrap.appendChild(editBtn);
            rightWrap.appendChild(delBtn);

            top.appendChild(contactWrap);
            top.appendChild(rightWrap);
            card.appendChild(top);

            const bodyContent = document.createElement('div');
            bodyContent.className = 'mt-2 ps-0 ps-sm-5';

            if (item.summary) {
                const summaryEl = document.createElement('div');
                summaryEl.className = 'fw-semibold text-main small mb-1';
                summaryEl.textContent = item.summary;
                bodyContent.appendChild(summaryEl);
            }

            const notesEl = document.createElement('p');
            notesEl.className = 'ppn-interaction-notes text-muted-green';
            notesEl.textContent = item.notes || '';
            bodyContent.appendChild(notesEl);

            if (item.followup_date || item.followup_note) {
                const followupWrap = document.createElement('div');
                followupWrap.className = 'ppn-interaction-followup';

                const badge = document.createElement('span');
                badge.className = 'badge-table pending d-inline-flex align-items-center gap-1';
                const alarmIcon = document.createElement('i');
                alarmIcon.className = 'bi bi-alarm';
                badge.appendChild(alarmIcon);
                badge.appendChild(document.createTextNode(
                    item.followup_date ? 'Follow-up: ' + formatDisplayDate(item.followup_date) : 'Follow-up'
                ));
                followupWrap.appendChild(badge);

                if (item.followup_note) {
                    const noteSpan = document.createElement('span');
                    noteSpan.className = 'text-main';
                    noteSpan.textContent = item.followup_note;
                    followupWrap.appendChild(noteSpan);
                }

                bodyContent.appendChild(followupWrap);
            }

            card.appendChild(bodyContent);
            listEl.appendChild(card);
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
        if (!paginationEl) return;
        while (paginationEl.firstChild) paginationEl.removeChild(paginationEl.firstChild);

        if (!pagination || !pagination.total || pagination.total <= 0) {
            paginationEl.classList.add('d-none');
            return;
        }

        paginationEl.classList.remove('d-none');

        const bar = document.createElement('div');
        bar.className = 'table-footer-control contacts-pagination-bar';

        const from = pagination.from || ((pagination.current_page - 1) * pagination.per_page + 1);
        const to = pagination.to || Math.min(pagination.current_page * pagination.per_page, pagination.total);

        const info = document.createElement('span');
        info.className = 'table-pagination-info';
        info.textContent = 'Showing ' + from + '\u2013' + to + ' of ' + pagination.total + ' ' + (pagination.total === 1 ? 'interaction' : 'interactions');

        const controlsWrap = document.createElement('div');
        controlsWrap.className = 'contacts-pagination-controls';

        // Per-page selector
        const perPageWrap = document.createElement('div');
        perPageWrap.className = 'contacts-per-page-wrap';

        const perPageLabel = document.createElement('label');
        perPageLabel.setAttribute('for', 'interactions-per-page');
        perPageLabel.textContent = 'Per page';

        const perPageSelect = document.createElement('select');
        perPageSelect.id = 'interactions-per-page';
        perPageSelect.className = 'form-select-custom contacts-per-page-select';
        perPageSelect.setAttribute('aria-label', 'Interactions per page');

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
            loadInteractions({ scrollToTop: true });
        });

        perPageWrap.appendChild(perPageLabel);
        perPageWrap.appendChild(perPageSelect);

        // Numbered page navigation
        const nav = document.createElement('nav');
        nav.setAttribute('aria-label', 'Interactions pagination');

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
                loadInteractions({ scrollToTop: true });
            }
        });
        prevLi.appendChild(prevBtn);
        ul.appendChild(prevLi);

        buildPageItems(pagination.current_page, pagination.last_page).forEach(function (pageItem) {
            const li = document.createElement('li');
            if (pageItem === 'ellipsis') {
                li.className = 'page-item disabled';
                li.setAttribute('aria-hidden', 'true');
                const span = document.createElement('span');
                span.className = 'page-link border-0';
                span.textContent = '\u2026';
                li.appendChild(span);
                ul.appendChild(li);
                return;
            }

            const isCurrent = pageItem === pagination.current_page;
            li.className = 'page-item' + (isCurrent ? ' active' : '');
            const pageBtn = document.createElement('button');
            pageBtn.type = 'button';
            pageBtn.className = 'page-link border-0';
            pageBtn.textContent = String(pageItem);
            if (isCurrent) {
                pageBtn.setAttribute('aria-current', 'page');
            }
            pageBtn.addEventListener('click', function () {
                if (pageItem !== pagination.current_page) {
                    currentPage = pageItem;
                    loadInteractions({ scrollToTop: true });
                }
            });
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
                loadInteractions({ scrollToTop: true });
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

    async function loadInteractions(options) {
        const opts = options || {};
        const seq = ++loadSeq;
        const base = interactionsPageEl.dataset.interactionsEndpoint || '/api/v1/interactions';
        const params = new URLSearchParams();
        const q = searchEl ? searchEl.value.trim() : '';
        const contactId = contactFilterEl ? contactFilterEl.value : '';
        const type = typeFilterEl ? typeFilterEl.value : '';
        const sort = sortEl ? sortEl.value : 'latest';

        if (q) params.set('q', q);
        if (contactId) params.set('contact_id', contactId);
        if (type) params.set('type', type);
        if (sort) params.set('sort', sort);
        params.set('page', String(currentPage));
        params.set('per_page', String(perPage));

        const response = await fetch(base + '?' + params.toString(), {
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' },
        });
        if (seq !== loadSeq) return;
        if (handleAuthRedirect(response.status)) return;

        const payload = await response.json().catch(function () { return null; });
        if (seq !== loadSeq) return;

        if (response.ok && payload && payload.data) {
            const interactions = payload.data.interactions || [];
            const pagination = payload.data.pagination || null;

            if (pagination && pagination.last_page > 0 && currentPage > pagination.last_page) {
                currentPage = pagination.last_page;
                loadInteractions(opts);
                return;
            }

            renderInteractions(interactions, pagination);
            if (opts.scrollToTop && typeof window.scrollTo === 'function') {
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
        }
    }

    if (searchEl) {
        searchEl.addEventListener('input', function () {
            if (searchDebounceTimer) clearTimeout(searchDebounceTimer);
            searchDebounceTimer = setTimeout(function () {
                currentPage = 1;
                loadInteractions();
            }, 180);
        });
    }

    [contactFilterEl, typeFilterEl, sortEl].forEach(function (el) {
        if (el) {
            el.addEventListener('change', function () {
                currentPage = 1;
                loadInteractions();
            });
        }
    });

    document.addEventListener('ppn:interactions-updated', function () {
        loadInteractions();
    });
    document.addEventListener('ppn:contacts-updated', function () {
        loadInteractions();
    });

    const initialParams = new URLSearchParams(window.location.search);
    const initialQuery = initialParams.get('q');
    const initialType = initialParams.get('type');
    if (initialQuery && searchEl) {
        searchEl.value = initialQuery;
    }
    if (initialType && typeFilterEl && Array.from(typeFilterEl.options).some(function (opt) { return opt.value === initialType; })) {
        typeFilterEl.value = initialType;
    }

    loadInteractions();
});
