/* ========================================================================
   Private Personal Network - Check-In / Snooze Modal & Reconnect Queue Page
   ======================================================================== */

document.addEventListener('DOMContentLoaded', function () {
    const modalEl = document.getElementById('checkinModal');
    const formEl = document.getElementById('checkinModalForm');
    const reconnectPageEl = document.getElementById('reconnect-page');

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
        const marginClass = el.id === 'checkin-api-error' ? 'mt-3 mb-0 ' : 'mb-4 ';
        el.className = 'alert ' + marginClass + (type === 'danger' ? 'alert-danger' : 'alert-success');
        el.textContent = message;
        el.classList.remove('d-none');
    }

    function hideAlert(el) {
        if (!el) return;
        el.textContent = '';
        el.classList.add('d-none');
    }

    function setFlatpickrValue(inputEl, val) {
        if (!inputEl) return;
        inputEl.value = val || '';
        if (inputEl._flatpickr) {
            if (val) {
                inputEl._flatpickr.setDate(val, false);
            } else {
                inputEl._flatpickr.clear();
            }
        }
    }

    async function loadCheckinContactOptions(targetContactId) {
        const selectEl = document.getElementById('checkin-contact');
        if (!selectEl) return;

        try {
            const response = await fetch('/api/v1/contacts/options', {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' },
            });
            if (handleAuthRedirect(response.status)) return;
            const payload = await response.json().catch(function () { return null; });
            const contacts = response.ok && payload && payload.data ? (payload.data.contacts || []) : [];

            const preserveVal = targetContactId !== undefined && targetContactId !== null && targetContactId !== ''
                ? String(targetContactId)
                : selectEl.value;

            while (selectEl.firstChild) selectEl.removeChild(selectEl.firstChild);

            const defaultOpt = document.createElement('option');
            defaultOpt.value = '';
            defaultOpt.textContent = contacts.length ? 'Select contact...' : 'No contacts found — add a contact first';
            defaultOpt.disabled = true;
            defaultOpt.selected = true;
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

            if (preserveVal && Array.from(selectEl.options).some(function (o) { return o.value === preserveVal; })) {
                selectEl.value = preserveVal;
            }

            if (window.PPNSearchableSelect) {
                window.PPNSearchableSelect.refresh(selectEl);
            }
        } catch (err) {
            // Keep existing options on transient error
        }
    }

    // -----------------------------------------------------------------
    // 1. Check-In / Snooze Modal Controller
    // -----------------------------------------------------------------
    if (modalEl && formEl) {
        const errorEl = document.getElementById('checkin-api-error');
        const contactSelect = document.getElementById('checkin-contact');
        const methodSelect = document.getElementById('checkin-method');
        const dateInput = document.getElementById('checkin-date');
        const noteInput = document.getElementById('checkin-note');
        const snoozeDurationSelect = document.getElementById('snooze-duration');
        const snoozeUntilInput = document.getElementById('snooze-until-date');
        const snoozeReasonInput = document.getElementById('snooze-reason');
        const checkinPanelLog = document.getElementById('checkin-panel-log');
        const checkinPanelSnooze = document.getElementById('checkin-panel-snooze');
        const snoozeCustomWrap = document.getElementById('snooze-custom-date-wrap');
        const submitBtn = document.getElementById('checkin-modal-submit');
        const modalTitleEl = document.getElementById('checkinModalTitle');

        let isSubmitting = false;

        function setCheckinModeUi(mode) {
            const activeMode = mode === 'snooze' ? 'snooze' : 'checkin';
            formEl.querySelectorAll('input[name="mode"][data-checkin-mode]').forEach(function (radio) {
                radio.checked = radio.value === activeMode;
            });
            if (checkinPanelLog) checkinPanelLog.hidden = activeMode !== 'checkin';
            if (checkinPanelSnooze) checkinPanelSnooze.hidden = activeMode !== 'snooze';
            if (snoozeCustomWrap && snoozeDurationSelect) {
                snoozeCustomWrap.hidden = snoozeDurationSelect.value !== 'custom';
            }
            if (modalTitleEl) {
                modalTitleEl.textContent = activeMode === 'snooze'
                    ? (modalEl.getAttribute('data-edit-title') || 'Snooze Check-In')
                    : (modalEl.getAttribute('data-default-title') || 'Keep-in-Touch Check-In');
            }
        }

        function openCheckinModal(contactId, mode) {
            if (typeof bootstrap === 'undefined') return;
            hideAlert(errorEl);
            formEl.reset();
            setFlatpickrValue(dateInput, new Date().toISOString().slice(0, 10));
            setFlatpickrValue(snoozeUntilInput, '');
            setCheckinModeUi(mode || 'checkin');

            loadCheckinContactOptions(contactId);
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }

        document.addEventListener('click', function (event) {
            const actionBtn = event.target.closest('[data-reconnect-action]');
            if (actionBtn) {
                event.preventDefault();
                const actionMode = actionBtn.getAttribute('data-reconnect-action') || 'checkin';
                const targetContactId = actionBtn.getAttribute('data-contact-id') || '';
                openCheckinModal(targetContactId, actionMode);
                return;
            }

            const genericTrigger = event.target.closest('[data-open-modal="#checkinModal"]');
            if (!genericTrigger) return;
            hideAlert(errorEl);

            let targetContactId = null;
            let targetMode = 'checkin';
            const rawFields = genericTrigger.getAttribute('data-fields');
            if (rawFields) {
                try {
                    const fields = JSON.parse(rawFields);
                    if (fields && fields.contact_id) {
                        targetContactId = fields.contact_id;
                    }
                    if (fields && fields.mode) {
                        targetMode = fields.mode;
                    }
                } catch (e) {
                    // Ignore
                }
            }

            setTimeout(function () {
                if (targetMode === 'checkin' && dateInput && !dateInput.value) {
                    setFlatpickrValue(dateInput, new Date().toISOString().slice(0, 10));
                }
                loadCheckinContactOptions(targetContactId);
            }, 0);
        });

        async function submitCheckinForm() {
            if (isSubmitting) return;
            hideAlert(errorEl);

            const contactId = contactSelect ? contactSelect.value : '';
            const selectedModeEl = formEl.querySelector('input[name="mode"][data-checkin-mode]:checked');
            const mode = selectedModeEl ? selectedModeEl.value : 'checkin';

            if (!contactId) {
                showAlert(errorEl, 'Please select a contact.', 'danger');
                return;
            }

            const payloadBody = {
                contact_id: Number(contactId),
                mode: mode,
            };

            if (mode === 'snooze') {
                const duration = snoozeDurationSelect ? snoozeDurationSelect.value : '1_week';
                const snoozeUntil = snoozeUntilInput ? snoozeUntilInput.value.trim() : '';
                const snoozeReason = snoozeReasonInput ? snoozeReasonInput.value.trim() : '';

                if (duration === 'custom' && !snoozeUntil) {
                    showAlert(errorEl, 'Please choose a custom date to snooze until.', 'danger');
                    return;
                }

                payloadBody.snooze_duration = duration;
                payloadBody.snooze_until = duration === 'custom' ? snoozeUntil : null;
                payloadBody.snooze_reason = snoozeReason || null;
            } else {
                payloadBody.method = methodSelect ? methodSelect.value : 'Phone Call';
                payloadBody.checked_in_at = dateInput && dateInput.value.trim() ? dateInput.value.trim() : null;
                payloadBody.note = noteInput && noteInput.value.trim() ? noteInput.value.trim() : null;
            }

            isSubmitting = true;
            if (submitBtn) submitBtn.disabled = true;

            try {
                const endpoint = formEl.getAttribute('action') || '/api/v1/reconnect/checkins';
                const response = await fetch(endpoint, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify(payloadBody),
                });

                if (handleAuthRedirect(response.status)) return;
                const payload = await response.json().catch(function () { return null; });

                if (!response.ok || !payload) {
                    showAlert(errorEl, extractApiError(payload, 'Unable to save check-in action.'), 'danger');
                    return;
                }

                if (typeof bootstrap !== 'undefined') {
                    const inst = bootstrap.Modal.getInstance(modalEl);
                    if (inst) inst.hide();
                }

                const targetAlert = document.getElementById('reconnect-page-alert')
                    || document.getElementById('reminders-page-alert')
                    || document.getElementById('dashboard-alert');
                if (targetAlert) {
                    showAlert(targetAlert, payload.message || 'Check-in action saved.', 'success');
                }

                document.dispatchEvent(new CustomEvent('ppn:reconnect-updated', { detail: payload.data }));
                document.dispatchEvent(new CustomEvent('ppn:contacts-updated', { detail: payload.data }));
                if (mode === 'checkin') {
                    document.dispatchEvent(new CustomEvent('ppn:interactions-updated', { detail: payload.data }));
                }
            } catch (err) {
                showAlert(errorEl, 'Network error while saving check-in action.', 'danger');
            } finally {
                isSubmitting = false;
                if (submitBtn) submitBtn.disabled = false;
            }
        }

        if (submitBtn) {
            submitBtn.addEventListener('click', submitCheckinForm);
        }
        formEl.addEventListener('submit', function (event) {
            event.preventDefault();
            submitCheckinForm();
        });
    }

    // -----------------------------------------------------------------
    // 2. Reconnect Queue Page
    // -----------------------------------------------------------------
    if (!reconnectPageEl) return;

    const listEl = document.getElementById('reconnect-list');
    const paginationEl = document.getElementById('reconnect-pagination');
    const pageAlertEl = document.getElementById('reconnect-page-alert');
    const countBadgeEl = document.getElementById('reconnect-count');
    const searchEl = document.getElementById('reconnect-search');
    const circleFilterEl = document.getElementById('reconnect-circle-filter');
    const sortEl = document.getElementById('reconnect-sort');
    const statusTabsEl = document.getElementById('reconnect-status-tabs');
    const sendWeeklyDigestBtn = document.getElementById('reconnect-send-weekly-digest');

    const kpiTotalDueEl = document.getElementById('reconnect-kpi-total-due');
    const kpiOverdueEl = document.getElementById('reconnect-kpi-overdue');
    const kpiWeekEl = document.getElementById('reconnect-kpi-week');
    const kpiSnoozedEl = document.getElementById('reconnect-kpi-snoozed');
    const tabOverdueBadgeEl = document.getElementById('reconnect-tab-overdue-badge');
    const tabUpcomingBadgeEl = document.getElementById('reconnect-tab-upcoming-badge');

    const defaultAvatar = reconnectPageEl.getAttribute('data-default-avatar') || '/assets/images/default-avatar.svg';
    const reconnectEndpoint = reconnectPageEl.getAttribute('data-reconnect-endpoint') || '/api/v1/reconnect';
    const circlesEndpoint = reconnectPageEl.getAttribute('data-circles-endpoint') || '/api/v1/circles';

    const PER_PAGE_OPTIONS = [5, 8, 15, 30];
    const PER_PAGE_STORAGE_KEY = 'ppn_reconnect_per_page';

    function getInitialPerPage() {
        try {
            const stored = parseInt(localStorage.getItem(PER_PAGE_STORAGE_KEY) || '', 10);
            if (PER_PAGE_OPTIONS.includes(stored)) {
                return stored;
            }
        } catch (e) {
            // Ignore storage errors
        }
        const fallback = parseInt(reconnectPageEl.getAttribute('data-default-per-page') || '8', 10);
        return PER_PAGE_OPTIONS.includes(fallback) ? fallback : 8;
    }

    function persistPerPage(value) {
        try {
            localStorage.setItem(PER_PAGE_STORAGE_KEY, String(value));
        } catch (e) {
            // Ignore storage errors
        }
    }

    const ALLOWED_STATUSES = ['due', 'upcoming', 'overdue', 'due_this_week', 'snoozed', 'all_active', 'paused', 'recent_checkins'];

    function getInitialStatusState() {
        const params = new URLSearchParams(window.location.search);
        const requested = (params.get('status') || '').trim();
        if (requested && ALLOWED_STATUSES.includes(requested)) {
            return { status: requested, explicit: true };
        }
        return { status: 'due', explicit: false };
    }

    function getInitialPage() {
        const params = new URLSearchParams(window.location.search);
        const parsed = parseInt(params.get('page') || '1', 10);
        return Number.isFinite(parsed) && parsed > 0 ? parsed : 1;
    }

    const initialStatusState = getInitialStatusState();
    let currentStatus = initialStatusState.status;
    let hasCompletedInitialLoad = initialStatusState.explicit;
    let currentPage = getInitialPage();
    let perPage = getInitialPerPage();
    let searchDebounce = null;
    let loadSeq = 0;
    let queueReloadTimer = null;

    function setActiveTabUi(status) {
        if (!statusTabsEl) return;
        statusTabsEl.querySelectorAll('[data-reconnect-status]').forEach(function (tab) {
            const isActive = (tab.getAttribute('data-reconnect-status') || '') === status;
            tab.classList.toggle('active', isActive);
            tab.setAttribute('aria-pressed', isActive ? 'true' : 'false');
        });
    }

    function scheduleLoadQueue() {
        if (queueReloadTimer) clearTimeout(queueReloadTimer);
        queueReloadTimer = setTimeout(function () {
            queueReloadTimer = null;
            loadQueue();
        }, 0);
    }

    function isSafeQuickAction(type, url) {
        if (typeof url !== 'string' || !url.trim()) return false;
        const clean = url.trim();
        if (type === 'tel') return clean.indexOf('tel:') === 0;
        if (type === 'mailto') return clean.indexOf('mailto:') === 0;
        if (type === 'whatsapp') return clean.indexOf('https://wa.me/') === 0;
        return false;
    }

    function renderSummary(summary) {
        if (!summary) return;
        const overdueCount = Number(summary.overdue ?? 0);
        const upcoming7dCount = Number(summary.upcoming_7d ?? 0);

        if (kpiTotalDueEl) kpiTotalDueEl.textContent = String(summary.total_due ?? 0);
        if (kpiOverdueEl) kpiOverdueEl.textContent = String(overdueCount);
        if (kpiWeekEl) kpiWeekEl.textContent = String(upcoming7dCount);
        if (kpiSnoozedEl) kpiSnoozedEl.textContent = String(summary.snoozed ?? 0);

        if (tabOverdueBadgeEl) {
            if (overdueCount > 0) {
                tabOverdueBadgeEl.textContent = String(overdueCount);
                tabOverdueBadgeEl.classList.remove('d-none');
            } else {
                tabOverdueBadgeEl.textContent = '';
                tabOverdueBadgeEl.classList.add('d-none');
            }
        }

        if (tabUpcomingBadgeEl) {
            if (upcoming7dCount > 0) {
                tabUpcomingBadgeEl.textContent = String(upcoming7dCount);
                tabUpcomingBadgeEl.classList.remove('d-none');
            } else {
                tabUpcomingBadgeEl.textContent = '';
                tabUpcomingBadgeEl.classList.add('d-none');
            }
        }

        if (typeof window.ppnSyncReconnectBadge === 'function') {
            window.ppnSyncReconnectBadge({
                overdue: overdueCount,
                upcoming_7d: upcoming7dCount,
            });
        }
    }

    async function loadCircleFilterOptions() {
        if (!circleFilterEl) return;
        try {
            const response = await fetch(circlesEndpoint, {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' },
            });
            if (handleAuthRedirect(response.status)) return;
            const payload = await response.json().catch(function () { return null; });
            const circles = response.ok && payload && payload.data ? (payload.data.circles || []) : [];

            const currentVal = circleFilterEl.value;
            while (circleFilterEl.firstChild) circleFilterEl.removeChild(circleFilterEl.firstChild);

            const allOpt = document.createElement('option');
            allOpt.value = '';
            allOpt.textContent = 'All Circles';
            circleFilterEl.appendChild(allOpt);

            circles.forEach(function (circle) {
                const opt = document.createElement('option');
                opt.value = String(circle.id);
                opt.textContent = circle.name;
                circleFilterEl.appendChild(opt);
            });

            if (currentVal && Array.from(circleFilterEl.options).some(function (o) { return o.value === currentVal; })) {
                circleFilterEl.value = currentVal;
            }
        } catch (err) {
            // Ignore transient error
        }
    }

    async function toggleCadence(contactId, enable) {
        try {
            const response = await fetch(reconnectEndpoint + '/' + contactId + '/cadence', {
                method: 'PATCH',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({ cadence_enabled: Boolean(enable) }),
            });
            if (handleAuthRedirect(response.status)) return;
            const payload = await response.json().catch(function () { return null; });
            if (!response.ok) {
                showAlert(pageAlertEl, extractApiError(payload, 'Unable to update cadence.'), 'danger');
                return;
            }
            showAlert(pageAlertEl, enable ? 'Cadence resumed.' : 'Cadence paused.', 'success');
            document.dispatchEvent(new CustomEvent('ppn:reconnect-updated', { detail: payload ? payload.data : null }));
            document.dispatchEvent(new CustomEvent('ppn:contacts-updated'));
        } catch (err) {
            showAlert(pageAlertEl, 'Network error while updating cadence.', 'danger');
        }
    }

    async function sendContactCheckinEmail(contactId, btnEl) {
        if (btnEl) btnEl.disabled = true;
        try {
            const response = await fetch(reconnectEndpoint + '/' + contactId + '/send-email', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' },
            });
            if (handleAuthRedirect(response.status)) return;
            const payload = await response.json().catch(function () { return null; });
            if (!response.ok) {
                showAlert(pageAlertEl, extractApiError(payload, 'Unable to send check-in reminder email.'), 'danger');
                return;
            }
            showAlert(pageAlertEl, (payload && payload.message) || 'Check-in reminder email sent.', 'success');
        } catch (err) {
            showAlert(pageAlertEl, 'Network error while sending check-in reminder email.', 'danger');
        } finally {
            if (btnEl) btnEl.disabled = false;
        }
    }

    function renderQueue(items, pagination) {
        if (!listEl) return;
        while (listEl.firstChild) listEl.removeChild(listEl.firstChild);

        const total = pagination && typeof pagination.total === 'number' ? pagination.total : items.length;
        if (countBadgeEl) countBadgeEl.textContent = String(total);

        if (!items.length) {
            const emptyCard = document.createElement('div');
            emptyCard.className = 'card ppn-interaction-card p-4 text-center';

            const title = document.createElement('h6');
            title.className = 'fw-bold text-main mb-1';
            if (currentStatus === 'due') {
                title.textContent = 'You are all caught up!';
            } else if (currentStatus === 'upcoming') {
                title.textContent = 'No upcoming check-ins in the next 7 days';
            } else if (currentStatus === 'recent_checkins') {
                title.textContent = 'No check-ins logged yet';
            } else {
                title.textContent = 'No contacts match this queue filter';
            }

            const sub = document.createElement('p');
            sub.className = 'text-muted-green small mb-0';
            if (currentStatus === 'due') {
                sub.textContent = 'No contacts are currently overdue or due for a check-in this week.';
            } else if (currentStatus === 'upcoming') {
                sub.textContent = 'No active cadence check-ins fall within the next 7 days. Switch to All Active to see later check-ins.';
            } else if (currentStatus === 'recent_checkins') {
                sub.textContent = 'Log a check-in from the queue or Quick Add to see your recent check-in history here.';
            } else {
                sub.textContent = 'Try switching status tabs or clearing your search filter.';
            }

            emptyCard.appendChild(title);
            emptyCard.appendChild(sub);
            listEl.appendChild(emptyCard);
            renderPagination(null);
            return;
        }

        const allowedBadges = ['success', 'pending', 'failed'];

        items.forEach(function (item) {
            if (currentStatus === 'recent_checkins' || item.entry_kind === 'checkin') {
                const card = document.createElement('div');
                card.className = 'card ppn-interaction-card';

                const row = document.createElement('div');
                row.className = 'd-flex flex-wrap align-items-center justify-content-between gap-2';

                const left = document.createElement('div');
                left.className = 'd-flex align-items-center gap-2 min-w-0 flex-grow-1';

                const avatar = document.createElement('img');
                avatar.src = item.contact_photo_url || defaultAvatar;
                avatar.alt = item.contact_name || 'Contact';
                avatar.className = 'ppn-interaction-avatar border';
                avatar.onerror = function () { avatar.src = defaultAvatar; };

                const info = document.createElement('div');
                info.className = 'min-w-0 flex-grow-1';

                const headerLine = document.createElement('div');
                headerLine.className = 'd-flex flex-wrap align-items-center gap-2';

                const nameEl = document.createElement('span');
                nameEl.className = 'fw-semibold text-main small text-truncate';
                nameEl.textContent = item.contact_name || 'Unknown Contact';
                headerLine.appendChild(nameEl);

                const typeBadge = document.createElement('span');
                typeBadge.className = 'badge-table';
                typeBadge.textContent = item.type || 'Check-In';
                headerLine.appendChild(typeBadge);

                const nextBadge = document.createElement('span');
                nextBadge.className = item.next_checkin_label ? 'badge-table success' : 'badge-table';
                nextBadge.textContent = item.next_checkin_label
                    ? ('Next: ' + item.next_checkin_label)
                    : 'No cadence';
                headerLine.appendChild(nextBadge);

                info.appendChild(headerLine);

                const circleNames = (item.circles || []).map(function (c) { return c.name; }).join(', ');
                const metaParts = [circleNames, item.occurred_at_label].filter(Boolean);
                if (metaParts.length) {
                    const metaEl = document.createElement('div');
                    metaEl.className = 'text-muted-green fs-xs text-truncate';
                    metaEl.textContent = metaParts.join(' · ');
                    info.appendChild(metaEl);
                }

                left.appendChild(avatar);
                left.appendChild(info);

                const actions = document.createElement('div');
                actions.className = 'd-flex flex-wrap align-items-center gap-1 ms-auto';

                const againBtn = document.createElement('button');
                againBtn.type = 'button';
                againBtn.className = 'btn-custom btn-custom-primary btn-custom-sm';
                againBtn.setAttribute('data-reconnect-action', 'checkin');
                againBtn.setAttribute('data-contact-id', String(item.contact_id));
                const againIcon = document.createElement('i');
                againIcon.className = 'bi bi-check2-circle';
                againBtn.appendChild(againIcon);
                againBtn.appendChild(document.createTextNode(' Log Again'));
                actions.appendChild(againBtn);

                const logLink = document.createElement('a');
                logLink.className = 'btn-custom btn-custom-light btn-custom-sm text-decoration-none';
                logLink.href = '/interactions';
                logLink.textContent = 'Open Log';
                actions.appendChild(logLink);

                if (item.edit_url && item.edit_url.indexOf('/') === 0) {
                    const editLink = document.createElement('a');
                    editLink.className = 'table-btn-action text-decoration-none';
                    editLink.title = 'Edit contact';
                    editLink.setAttribute('aria-label', 'Edit contact');
                    editLink.href = item.edit_url;
                    const editIcon = document.createElement('i');
                    editIcon.className = 'bi bi-pencil';
                    editLink.appendChild(editIcon);
                    actions.appendChild(editLink);
                }

                row.appendChild(left);
                row.appendChild(actions);
                card.appendChild(row);

                if (item.notes) {
                    const notesWrap = document.createElement('div');
                    notesWrap.className = 'mt-2 ps-0 ps-sm-5';
                    const notesEl = document.createElement('p');
                    notesEl.className = 'ppn-interaction-notes text-muted-green';
                    notesEl.textContent = item.notes;
                    notesWrap.appendChild(notesEl);
                    card.appendChild(notesWrap);
                }

                listEl.appendChild(card);
                return;
            }

            const card = document.createElement('div');
            card.className = 'card ppn-interaction-card';

            const row = document.createElement('div');
            row.className = 'd-flex flex-wrap align-items-center justify-content-between gap-2';

            const left = document.createElement('div');
            left.className = 'd-flex align-items-center gap-2 min-w-0 flex-grow-1';

            const avatar = document.createElement('img');
            avatar.src = item.photo_url || defaultAvatar;
            avatar.alt = item.full_name || 'Contact';
            avatar.className = 'ppn-interaction-avatar border';
            avatar.onerror = function () { avatar.src = defaultAvatar; };

            const info = document.createElement('div');
            info.className = 'min-w-0 flex-grow-1';

            const headerLine = document.createElement('div');
            headerLine.className = 'd-flex flex-wrap align-items-center gap-2';

            const nameEl = document.createElement('span');
            nameEl.className = 'fw-semibold text-main small text-truncate';
            nameEl.textContent = item.full_name || 'Unknown Contact';
            headerLine.appendChild(nameEl);

            const statusBadge = document.createElement('span');
            const safeBadge = allowedBadges.indexOf(item.status_badge_class) !== -1 ? item.status_badge_class : '';
            statusBadge.className = ('badge-table ' + safeBadge).trim();
            statusBadge.textContent = item.status_label || '';
            headerLine.appendChild(statusBadge);

            if (item.is_snoozed) {
                const snoozeBadge = document.createElement('span');
                snoozeBadge.className = 'badge-table pending';
                snoozeBadge.textContent = 'Snoozed until ' + (item.snoozed_until || '');
                headerLine.appendChild(snoozeBadge);
            }

            info.appendChild(headerLine);

            const circleNames = (item.circles || []).map(function (c) { return c.name; }).join(', ');
            const roleText = [item.job_title, item.company].filter(Boolean).join(', ');
            const cadenceText = item.cadence_enabled
                ? ('Every ' + (item.cadence_days ? (item.cadence_days + 'd') : 'custom'))
                : 'Paused';
            const subParts = [
                circleNames,
                roleText,
                item.location,
                cadenceText,
                'Last: ' + (item.last_contacted_label || 'Never'),
                item.next_checkin_label
                    ? ('Due: ' + item.next_checkin_label + (item.effective_checkin_time ? (' at ' + item.effective_checkin_time) : ''))
                    : '',
            ].filter(Boolean);

            if (subParts.length) {
                const subEl = document.createElement('div');
                subEl.className = 'text-muted-green fs-xs text-truncate';
                subEl.textContent = subParts.join(' · ');
                info.appendChild(subEl);
            }

            left.appendChild(avatar);
            left.appendChild(info);

            const actions = document.createElement('div');
            actions.className = 'd-flex flex-wrap align-items-center gap-1 ms-auto';

            const qa = item.quick_actions || {};
            const quickLinks = [
                { key: 'tel', icon: 'bi-telephone', title: 'Call' },
                { key: 'whatsapp', icon: 'bi-whatsapp', title: 'WhatsApp' },
                { key: 'mailto', icon: 'bi-envelope', title: 'Email' },
            ];
            quickLinks.forEach(function (ql) {
                const href = qa[ql.key];
                if (!isSafeQuickAction(ql.key, href)) return;
                const a = document.createElement('a');
                a.className = 'table-btn-action text-decoration-none';
                a.href = href;
                a.title = ql.title;
                if (ql.key === 'whatsapp') {
                    a.target = '_blank';
                    a.rel = 'noopener noreferrer';
                }
                const icon = document.createElement('i');
                icon.className = 'bi ' + ql.icon;
                a.appendChild(icon);
                actions.appendChild(a);
            });

            const checkinBtn = document.createElement('button');
            checkinBtn.type = 'button';
            checkinBtn.className = 'btn-custom btn-custom-primary btn-custom-sm';
            checkinBtn.setAttribute('data-reconnect-action', 'checkin');
            checkinBtn.setAttribute('data-contact-id', String(item.contact_id));
            const ciIcon = document.createElement('i');
            ciIcon.className = 'bi bi-check2-circle';
            checkinBtn.appendChild(ciIcon);
            checkinBtn.appendChild(document.createTextNode(' Log Check-In'));
            actions.appendChild(checkinBtn);

            if (item.cadence_enabled && item.next_checkin_date) {
                const sendEmailBtn = document.createElement('button');
                sendEmailBtn.type = 'button';
                sendEmailBtn.className = 'table-btn-action';
                sendEmailBtn.title = 'Send check-in reminder email & calendar invite now';
                sendEmailBtn.setAttribute('aria-label', 'Send check-in reminder email now');
                const sendIcon = document.createElement('i');
                sendIcon.className = 'bi bi-send';
                sendEmailBtn.appendChild(sendIcon);
                sendEmailBtn.addEventListener('click', function () {
                    sendContactCheckinEmail(item.contact_id, sendEmailBtn);
                });
                actions.appendChild(sendEmailBtn);
            }

            if (item.cadence_enabled) {
                const snoozeBtn = document.createElement('button');
                snoozeBtn.type = 'button';
                snoozeBtn.className = 'btn-custom btn-custom-secondary btn-custom-sm';
                snoozeBtn.setAttribute('data-reconnect-action', 'snooze');
                snoozeBtn.setAttribute('data-contact-id', String(item.contact_id));
                const sIcon = document.createElement('i');
                sIcon.className = 'bi bi-clock-history';
                snoozeBtn.appendChild(sIcon);
                snoozeBtn.appendChild(document.createTextNode(' Snooze'));
                actions.appendChild(snoozeBtn);
            }

            const toggleBtn = document.createElement('button');
            toggleBtn.type = 'button';
            toggleBtn.className = 'btn-custom btn-custom-light btn-custom-sm';
            toggleBtn.textContent = item.cadence_enabled ? 'Pause' : 'Resume';
            toggleBtn.addEventListener('click', function () {
                toggleCadence(item.contact_id, !item.cadence_enabled);
            });
            actions.appendChild(toggleBtn);

            if (item.edit_url && item.edit_url.indexOf('/') === 0) {
                const viewLink = document.createElement('a');
                viewLink.className = 'table-btn-action text-decoration-none';
                viewLink.title = 'Edit contact';
                viewLink.setAttribute('aria-label', 'Edit contact');
                viewLink.href = item.edit_url;
                const editIcon = document.createElement('i');
                editIcon.className = 'bi bi-pencil';
                viewLink.appendChild(editIcon);
                actions.appendChild(viewLink);
            }

            row.appendChild(left);
            row.appendChild(actions);
            card.appendChild(row);

            if (item.is_snoozed && item.snooze_reason) {
                const reasonWrap = document.createElement('div');
                reasonWrap.className = 'mt-1 ps-0 ps-sm-5 text-muted-green fs-xs';
                reasonWrap.textContent = 'Snooze reason: ' + item.snooze_reason;
                card.appendChild(reasonWrap);
            }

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

        const unitSingular = currentStatus === 'recent_checkins' ? 'check-in' : 'contact';
        const unitPlural = currentStatus === 'recent_checkins' ? 'check-ins' : 'contacts';

        const info = document.createElement('span');
        info.className = 'table-pagination-info';
        info.textContent = 'Showing ' + from + '\u2013' + to + ' of ' + pagination.total + ' ' + (pagination.total === 1 ? unitSingular : unitPlural);

        const controlsWrap = document.createElement('div');
        controlsWrap.className = 'contacts-pagination-controls';

        const perPageWrap = document.createElement('div');
        perPageWrap.className = 'contacts-per-page-wrap';

        const perPageLabel = document.createElement('label');
        perPageLabel.setAttribute('for', 'reconnect-per-page');
        perPageLabel.textContent = 'Per page';

        const perPageSelect = document.createElement('select');
        perPageSelect.id = 'reconnect-per-page';
        perPageSelect.className = 'form-select-custom contacts-per-page-select';
        perPageSelect.setAttribute('aria-label', 'Items per page');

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
            loadQueue({ scrollToTop: true });
        });

        perPageWrap.appendChild(perPageLabel);
        perPageWrap.appendChild(perPageSelect);

        const nav = document.createElement('nav');
        nav.setAttribute('aria-label', 'Reconnect queue pagination');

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
                loadQueue({ scrollToTop: true });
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
                    loadQueue({ scrollToTop: true });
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
            if (currentPage < pagination.last_page) {
                currentPage = pagination.current_page + 1;
                loadQueue({ scrollToTop: true });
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

    async function loadQueue(options) {
        const opts = options || {};
        const seq = ++loadSeq;
        const params = new URLSearchParams();
        params.set('status', currentStatus);
        params.set('page', String(currentPage));
        params.set('per_page', String(perPage));

        const q = searchEl ? searchEl.value.trim() : '';
        const circleId = circleFilterEl ? circleFilterEl.value : '';
        const sort = sortEl ? sortEl.value : 'urgency';

        if (q) params.set('q', q);
        if (circleId) params.set('circle_id', circleId);
        if (sort) params.set('sort', sort);

        try {
            const response = await fetch(reconnectEndpoint + '?' + params.toString(), {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' },
            });
            if (seq !== loadSeq) return;
            if (handleAuthRedirect(response.status)) return;

            const payload = await response.json().catch(function () { return null; });
            if (seq !== loadSeq) return;

            if (!response.ok || !payload || !payload.data) {
                showAlert(pageAlertEl, (payload && payload.message) || 'Failed to load reconnect queue.', 'danger');
                return;
            }

            const items = payload.data.items || [];
            const pagination = payload.data.pagination || null;
            const summary = payload.data.summary || null;

            const isFirstUnfilteredDueLoad = !hasCompletedInitialLoad;
            hasCompletedInitialLoad = true;
            if (isFirstUnfilteredDueLoad && !q && !circleId && currentStatus === 'due' && items.length === 0 && summary && Number(summary.upcoming_7d) > 0) {
                currentStatus = 'upcoming';
                currentPage = 1;
                setActiveTabUi('upcoming');
                renderSummary(summary);
                loadQueue(opts);
                return;
            }

            if (pagination && pagination.last_page > 0 && currentPage > pagination.last_page) {
                currentPage = pagination.last_page;
                loadQueue(opts);
                return;
            }

            renderSummary(summary);
            renderQueue(items, pagination);
            if (opts.scrollToTop && typeof window.scrollTo === 'function') {
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
        } catch (err) {
            if (seq !== loadSeq) return;
            showAlert(pageAlertEl, 'Network error while loading reconnect queue.', 'danger');
        }
    }

    if (statusTabsEl) {
        statusTabsEl.addEventListener('click', function (event) {
            const btn = event.target.closest('[data-reconnect-status]');
            if (!btn) return;
            hasCompletedInitialLoad = true;
            currentStatus = btn.getAttribute('data-reconnect-status') || 'due';
            currentPage = 1;

            setActiveTabUi(currentStatus);

            loadQueue();
        });
    }

    if (searchEl) {
        searchEl.addEventListener('input', function () {
            if (searchDebounce) clearTimeout(searchDebounce);
            searchDebounce = setTimeout(function () {
                currentPage = 1;
                loadQueue();
            }, 180);
        });
    }

    [circleFilterEl, sortEl].forEach(function (el) {
        if (el) {
            el.addEventListener('change', function () {
                currentPage = 1;
                loadQueue();
            });
        }
    });

    if (sendWeeklyDigestBtn) {
        sendWeeklyDigestBtn.addEventListener('click', async function () {
            sendWeeklyDigestBtn.disabled = true;
            try {
                const response = await fetch(reconnectEndpoint + '/send-weekly-digest', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json' },
                });
                if (handleAuthRedirect(response.status)) return;
                const payload = await response.json().catch(function () { return null; });
                if (!response.ok) {
                    showAlert(pageAlertEl, extractApiError(payload, 'Unable to send weekly check-in digest.'), 'danger');
                    return;
                }
                showAlert(pageAlertEl, (payload && payload.message) || 'Weekly check-in digest sent.', 'success');
            } catch (err) {
                showAlert(pageAlertEl, 'Network error while sending weekly check-in digest.', 'danger');
            } finally {
                sendWeeklyDigestBtn.disabled = false;
            }
        });
    }

    document.addEventListener('ppn:reconnect-updated', scheduleLoadQueue);
    document.addEventListener('ppn:contacts-updated', scheduleLoadQueue);
    document.addEventListener('ppn:interactions-updated', scheduleLoadQueue);
    document.addEventListener('ppn:circles-updated', function () {
        loadCircleFilterOptions();
        scheduleLoadQueue();
    });

    setActiveTabUi(currentStatus);
    loadCircleFilterOptions();
    loadQueue();
});
