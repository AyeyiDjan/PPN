/* ========================================================================
   Private Personal Network - Reminders Modal & Unified Reminders Page
   ======================================================================== */

document.addEventListener('DOMContentLoaded', function () {
    const modalEl = document.getElementById('reminderModal');
    const formEl = document.getElementById('reminderModalForm');
    const remindersPageEl = document.getElementById('reminders-page');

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
        const marginClass = el.id === 'reminder-api-error' ? 'mt-3 mb-0 ' : 'mb-4 ';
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

    async function loadReminderContactOptions(targetContactId) {
        const selectEl = document.getElementById('reminder-contact');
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
    // 1. Reminder Modal (Create & Edit via API)
    // -----------------------------------------------------------------
    if (modalEl && formEl) {
        const errorEl = document.getElementById('reminder-api-error');
        const idInput = document.getElementById('reminder-id');
        const contactSelect = document.getElementById('reminder-contact');
        const typeSelect = document.getElementById('reminder-type');
        const titleInput = document.getElementById('reminder-title');
        const dateInput = document.getElementById('reminder-date');
        const timeInput = document.getElementById('reminder-time');
        const recurrenceSelect = document.getElementById('reminder-recurrence');
        const notesInput = document.getElementById('reminder-notes');
        const submitBtn = document.getElementById('reminder-modal-submit');
        const modalTitleEl = document.getElementById('reminderModalTitle');
        const modalBodyEl = modalEl.querySelector('.modal-body');

        let isSubmitting = false;

        function setModalLabels(isEdit) {
            if (modalTitleEl) {
                modalTitleEl.textContent = isEdit
                    ? (modalEl.getAttribute('data-edit-title') || 'Edit Reminder')
                    : (modalEl.getAttribute('data-default-title') || 'Add Reminder');
            }
            if (submitBtn) {
                while (submitBtn.firstChild) submitBtn.removeChild(submitBtn.firstChild);
                const icon = document.createElement('i');
                icon.className = 'bi bi-check-lg';
                submitBtn.appendChild(icon);
                submitBtn.appendChild(document.createTextNode(
                    ' ' + (isEdit
                        ? (modalEl.getAttribute('data-edit-submit') || 'Update Reminder')
                        : (modalEl.getAttribute('data-default-submit') || 'Save Reminder'))
                ));
            }
        }

        function setCheckboxGroup(name, values) {
            const valSet = Array.isArray(values) ? values.map(String) : [];
            formEl.querySelectorAll('input[type="checkbox"][name="' + name + '"]').forEach(function (cb) {
                cb.checked = valSet.indexOf(String(cb.value)) !== -1;
            });
        }

        document.addEventListener('click', function (event) {
            const createTrigger = event.target.closest('[data-open-modal="#reminderModal"]');
            if (!createTrigger) return;
            delete modalEl.dataset.editingReminderId;
            if (idInput) idInput.value = '';
            hideAlert(errorEl);

            let prefillContactId = null;
            const rawFields = createTrigger.getAttribute('data-fields');
            if (rawFields) {
                try {
                    const parsed = JSON.parse(rawFields);
                    if (parsed && parsed.contact_id) {
                        prefillContactId = parsed.contact_id;
                    }
                } catch (e) {
                    // Ignore
                }
            }
            loadReminderContactOptions(prefillContactId);
        });

        async function openEditReminderModal(reminderId) {
            if (typeof bootstrap === 'undefined') return;
            hideAlert(errorEl);
            formEl.reset();
            setModalLabels(true);
            modalEl.dataset.editingReminderId = String(reminderId);
            if (idInput) idInput.value = String(reminderId);

            try {
                const response = await fetch('/api/v1/reminders/' + reminderId, {
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json' },
                });
                if (handleAuthRedirect(response.status)) return;
                const payload = await response.json().catch(function () { return null; });
                if (!response.ok || !payload || !payload.data || !payload.data.reminder) {
                    showAlert(document.getElementById('reminders-page-alert'), 'Unable to load reminder.', 'danger');
                    return;
                }

                const rem = payload.data.reminder;
                await loadReminderContactOptions(rem.contact_id);

                if (contactSelect) {
                    contactSelect.value = String(rem.contact_id || '');
                    if (window.PPNSearchableSelect) window.PPNSearchableSelect.refresh(contactSelect);
                }
                if (typeSelect) typeSelect.value = rem.type || 'One-Time Follow-Up';
                if (titleInput) titleInput.value = rem.title || '';
                setFlatpickrValue(dateInput, rem.remind_date || '');
                if (timeInput) timeInput.value = rem.remind_time || '';
                if (recurrenceSelect) recurrenceSelect.value = rem.recurrence || 'none';
                setCheckboxGroup('lead_times[]', rem.lead_times || []);
                setCheckboxGroup('channels[]', rem.channels || []);
                if (notesInput) notesInput.value = rem.notes || '';

                bootstrap.Modal.getOrCreateInstance(modalEl).show();
            } catch (err) {
                showAlert(document.getElementById('reminders-page-alert'), 'Network error while loading reminder.', 'danger');
            }
        }

        document.addEventListener('click', function (event) {
            const editTrigger = event.target.closest('[data-reminder-edit]');
            if (!editTrigger) return;
            event.preventDefault();
            const reminderId = editTrigger.getAttribute('data-reminder-edit');
            if (reminderId) {
                openEditReminderModal(reminderId);
            }
        });

        async function submitReminderForm() {
            if (isSubmitting) return;
            hideAlert(errorEl);

            const contactId = contactSelect ? contactSelect.value : '';
            const type = typeSelect ? typeSelect.value : '';
            const title = titleInput ? titleInput.value.trim() : '';
            const remindDate = dateInput ? dateInput.value.trim() : '';
            const remindTime = timeInput ? timeInput.value.trim() : '';
            const recurrence = recurrenceSelect ? recurrenceSelect.value : 'none';
            const notes = notesInput ? notesInput.value.trim() : '';

            const leadTimes = Array.from(formEl.querySelectorAll('input[name="lead_times[]"]:checked'))
                .map(function (el) { return el.value; });
            const channels = Array.from(formEl.querySelectorAll('input[name="channels[]"]:checked'))
                .map(function (el) { return el.value; });

            if (!contactId || !type || !title || !remindDate) {
                showAlert(errorEl, 'Please select a contact, reminder type, title, and date.', 'danger');
                if (modalBodyEl) modalBodyEl.scrollTop = 0;
                return;
            }

            if (channels.indexOf('email') !== -1 && leadTimes.length === 0) {
                showAlert(errorEl, 'Please select at least one lead time when Email Digest is enabled.', 'danger');
                if (modalBodyEl) modalBodyEl.scrollTop = 0;
                return;
            }

            const timedLeadTimes = ['1_hour', '15_mins'];
            const onlyTimedLeadTimes = leadTimes.length > 0 && leadTimes.every(function (lt) {
                return timedLeadTimes.indexOf(lt) !== -1;
            });
            if (channels.indexOf('email') !== -1 && onlyTimedLeadTimes && !remindTime) {
                showAlert(errorEl, 'Please set a reminder time when using only "1 hour before" or "15 minutes before" lead times.', 'danger');
                if (modalBodyEl) modalBodyEl.scrollTop = 0;
                return;
            }

            const editingId = modalEl.dataset.editingReminderId || (idInput ? idInput.value : '');
            const isEdit = Boolean(editingId);
            const url = isEdit ? ('/api/v1/reminders/' + editingId) : '/api/v1/reminders';
            const method = isEdit ? 'PATCH' : 'POST';

            const bodyPayload = {
                contact_id: Number(contactId),
                type: type,
                title: title,
                remind_date: remindDate,
                remind_time: remindTime || null,
                recurrence: recurrence || 'none',
                lead_times: leadTimes,
                channels: channels,
                notes: notes || null,
            };

            isSubmitting = true;
            if (submitBtn) submitBtn.disabled = true;

            try {
                const response = await fetch(url, {
                    method: method,
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify(bodyPayload),
                });

                if (handleAuthRedirect(response.status)) return;
                const payload = await response.json().catch(function () { return null; });

                if (!response.ok || !payload) {
                    showAlert(errorEl, extractApiError(payload, 'Unable to save reminder.'), 'danger');
                    if (modalBodyEl) modalBodyEl.scrollTop = 0;
                    return;
                }

                if (typeof bootstrap !== 'undefined') {
                    const inst = bootstrap.Modal.getInstance(modalEl);
                    if (inst) inst.hide();
                }

                delete modalEl.dataset.editingReminderId;
                if (idInput) idInput.value = '';

                const pageAlert = document.getElementById('reminders-page-alert');
                if (pageAlert) {
                    showAlert(pageAlert, payload.message || 'Reminder saved successfully.', 'success');
                }

                document.dispatchEvent(new CustomEvent('ppn:reminders-updated', { detail: payload.data }));
            } catch (err) {
                showAlert(errorEl, 'Network error while saving reminder.', 'danger');
            } finally {
                isSubmitting = false;
                if (submitBtn) submitBtn.disabled = false;
            }
        }

        if (submitBtn) {
            submitBtn.addEventListener('click', submitReminderForm);
        }
        formEl.addEventListener('submit', function (event) {
            event.preventDefault();
            submitReminderForm();
        });
    }

    // -----------------------------------------------------------------
    // 2. Unified Reminders Timeline Page
    // -----------------------------------------------------------------
    if (!remindersPageEl) return;

    const listEl = document.getElementById('reminders-list');
    const paginationEl = document.getElementById('reminders-pagination');
    const pageAlertEl = document.getElementById('reminders-page-alert');
    const countBadgeEl = document.getElementById('reminders-count');
    const searchEl = document.getElementById('reminders-search');
    const typeFilterEl = document.getElementById('reminders-type-filter');
    const sourceFilterEl = document.getElementById('reminders-source-filter');
    const exportIcsBtn = document.getElementById('reminders-export-ics');
    const viewTabsEl = document.getElementById('reminders-view-tabs');

    const kpiOverdueEl = document.getElementById('reminders-kpi-overdue');
    const kpiTodayEl = document.getElementById('reminders-kpi-today');
    const kpiWeekEl = document.getElementById('reminders-kpi-week');
    const kpiUpcomingEl = document.getElementById('reminders-kpi-upcoming');
    const tabOverdueBadgeEl = document.getElementById('reminders-tab-overdue-badge');
    const tabWeekBadgeEl = document.getElementById('reminders-tab-week-badge');

    const defaultAvatar = remindersPageEl.getAttribute('data-default-avatar') || '/assets/images/default-avatar.svg';
    const remindersEndpoint = remindersPageEl.getAttribute('data-reminders-endpoint') || '/api/v1/reminders';
    const interactionsEndpoint = remindersPageEl.getAttribute('data-interactions-endpoint') || '/api/v1/interactions';
    const icsEndpoint = remindersPageEl.getAttribute('data-ics-endpoint') || '/api/v1/reminders/calendar.ics';

    const PER_PAGE_OPTIONS = [5, 8, 15, 30];
    const PER_PAGE_STORAGE_KEY = 'ppn_reminders_per_page';

    function getInitialPerPage() {
        try {
            const stored = parseInt(localStorage.getItem(PER_PAGE_STORAGE_KEY) || '', 10);
            if (PER_PAGE_OPTIONS.includes(stored)) {
                return stored;
            }
        } catch (e) {
            // Ignore storage errors
        }
        const fallback = parseInt(remindersPageEl.getAttribute('data-default-per-page') || '8', 10);
        return PER_PAGE_OPTIONS.includes(fallback) ? fallback : 8;
    }

    function persistPerPage(value) {
        try {
            localStorage.setItem(PER_PAGE_STORAGE_KEY, String(value));
        } catch (e) {
            // Ignore storage errors
        }
    }

    const ALLOWED_VIEWS = ['upcoming', 'overdue', 'week', 'completed', 'all'];

    function getInitialView() {
        const params = new URLSearchParams(window.location.search);
        const requested = (params.get('view') || '').trim();
        return ALLOWED_VIEWS.includes(requested) ? requested : 'upcoming';
    }

    function getInitialPage() {
        const params = new URLSearchParams(window.location.search);
        const parsed = parseInt(params.get('page') || '1', 10);
        return Number.isFinite(parsed) && parsed > 0 ? parsed : 1;
    }

    let currentView = getInitialView();
    let currentPage = getInitialPage();

    function setActiveViewUi(view) {
        if (!viewTabsEl) return;
        viewTabsEl.querySelectorAll('[data-reminder-view]').forEach(function (tab) {
            const isActive = (tab.getAttribute('data-reminder-view') || '') === view;
            tab.classList.toggle('active', isActive);
            tab.setAttribute('aria-pressed', isActive ? 'true' : 'false');
        });
    }
    let perPage = getInitialPerPage();
    let searchDebounce = null;
    let loadSeq = 0;

    function recurrenceLabel(rec) {
        return {
            yearly: 'Yearly',
            monthly: 'Monthly',
            quarterly: 'Quarterly',
        }[rec] || '';
    }

    function formatLeadTimeLabel(code) {
        return {
            '7_days': '7d prior',
            '1_day': '1d prior',
            'day_of': 'day of',
            '1_hour': '1h before',
            '15_mins': '15m before',
        }[code] || code;
    }

    function renderSummary(summary) {
        if (!summary) return;
        const overdueCount = Number(summary.overdue ?? 0);
        const weekCount = Number(summary.this_week ?? 0);

        if (kpiOverdueEl) kpiOverdueEl.textContent = String(overdueCount);
        if (kpiTodayEl) kpiTodayEl.textContent = String(summary.today ?? 0);
        if (kpiWeekEl) kpiWeekEl.textContent = String(weekCount);
        if (kpiUpcomingEl) kpiUpcomingEl.textContent = String(summary.upcoming_30d ?? 0);

        if (tabOverdueBadgeEl) {
            if (overdueCount > 0) {
                tabOverdueBadgeEl.textContent = String(overdueCount);
                tabOverdueBadgeEl.classList.remove('d-none');
            } else {
                tabOverdueBadgeEl.textContent = '';
                tabOverdueBadgeEl.classList.add('d-none');
            }
        }

        if (tabWeekBadgeEl) {
            if (weekCount > 0) {
                tabWeekBadgeEl.textContent = String(weekCount);
                tabWeekBadgeEl.classList.remove('d-none');
            } else {
                tabWeekBadgeEl.textContent = '';
                tabWeekBadgeEl.classList.add('d-none');
            }
        }

        if (typeof window.ppnSyncRemindersBadge === 'function') {
            window.ppnSyncRemindersBadge(overdueCount, weekCount);
        }
    }

    async function postReminderAction(reminderId, action) {
        try {
            const response = await fetch(remindersEndpoint + '/' + reminderId + '/' + action, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' },
            });
            if (handleAuthRedirect(response.status)) return;
            const payload = await response.json().catch(function () { return null; });
            if (!response.ok) {
                showAlert(pageAlertEl, extractApiError(payload, 'Unable to update reminder.'), 'danger');
                return;
            }
            showAlert(pageAlertEl, (payload && payload.message) || 'Reminder updated.', 'success');
            document.dispatchEvent(new CustomEvent('ppn:reminders-updated', { detail: payload ? payload.data : null }));
        } catch (err) {
            showAlert(pageAlertEl, 'Network error while updating reminder.', 'danger');
        }
    }

    async function completeInteractionFollowup(interactionId) {
        try {
            const response = await fetch(interactionsEndpoint + '/' + interactionId, {
                method: 'PATCH',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({ schedule_followup: false }),
            });
            if (handleAuthRedirect(response.status)) return;
            const payload = await response.json().catch(function () { return null; });
            if (!response.ok) {
                showAlert(pageAlertEl, extractApiError(payload, 'Unable to complete follow-up.'), 'danger');
                return;
            }
            showAlert(pageAlertEl, 'Follow-up marked as done.', 'success');
            document.dispatchEvent(new CustomEvent('ppn:reminders-updated'));
            document.dispatchEvent(new CustomEvent('ppn:interactions-updated'));
        } catch (err) {
            showAlert(pageAlertEl, 'Network error while updating follow-up.', 'danger');
        }
    }

    function renderReminders(items, pagination) {
        if (!listEl) return;
        while (listEl.firstChild) listEl.removeChild(listEl.firstChild);

        const total = pagination && typeof pagination.total === 'number' ? pagination.total : items.length;
        if (countBadgeEl) countBadgeEl.textContent = String(total);

        if (!items.length) {
            const emptyCard = document.createElement('div');
            emptyCard.className = 'card ppn-interaction-card p-4 text-center';

            const title = document.createElement('h6');
            title.className = 'fw-bold text-main mb-1';
            title.textContent = 'No reminders match this view';

            const sub = document.createElement('p');
            sub.className = 'text-muted-green small mb-3';
            sub.textContent = 'Add a custom reminder, set birthdays/anniversaries on contacts, or schedule a follow-up in an interaction.';

            const btnWrap = document.createElement('div');
            const addBtn = document.createElement('button');
            addBtn.type = 'button';
            addBtn.className = 'btn-custom btn-custom-primary btn-custom-sm';
            addBtn.setAttribute('data-open-modal', '#reminderModal');
            addBtn.setAttribute('data-mode', 'create');
            const addIcon = document.createElement('i');
            addIcon.className = 'bi bi-alarm';
            addBtn.appendChild(addIcon);
            addBtn.appendChild(document.createTextNode(' Add Reminder'));

            btnWrap.appendChild(addBtn);
            emptyCard.appendChild(title);
            emptyCard.appendChild(sub);
            emptyCard.appendChild(btnWrap);
            listEl.appendChild(emptyCard);
            renderPagination(null);
            return;
        }

        const allowedBadgeClasses = ['success', 'pending', 'failed'];

        items.forEach(function (item) {
            const card = document.createElement('div');
            card.className = 'card ppn-interaction-card';

            const top = document.createElement('div');
            top.className = 'd-flex flex-wrap align-items-center justify-content-between gap-2';

            const left = document.createElement('div');
            left.className = 'd-flex align-items-center gap-2 min-w-0 flex-grow-1';

            const contact = item.contact || {};
            const avatar = document.createElement('img');
            avatar.src = contact.photo_url || defaultAvatar;
            avatar.alt = contact.full_name || 'Contact';
            avatar.className = 'ppn-interaction-avatar border';
            avatar.onerror = function () { avatar.src = defaultAvatar; };

            const textCol = document.createElement('div');
            textCol.className = 'min-w-0 flex-grow-1';

            const titleRow = document.createElement('div');
            titleRow.className = 'd-flex flex-wrap align-items-center gap-2';

            const iconSpan = document.createElement('span');
            iconSpan.className = 'text-forest small';
            const iconEl = document.createElement('i');
            const safeIcon = /^bi-[a-z0-9-]+$/.test(item.icon || '') ? item.icon : 'bi-bell-fill';
            iconEl.className = 'bi ' + safeIcon;
            iconSpan.appendChild(iconEl);

            const titleEl = document.createElement('span');
            titleEl.className = 'fw-semibold text-main small text-truncate';
            titleEl.textContent = (contact.full_name || 'Unknown') + ' — ' + (item.title || '');

            titleRow.appendChild(iconSpan);
            titleRow.appendChild(titleEl);

            const metaRow = document.createElement('div');
            metaRow.className = 'text-muted-green fs-xs text-truncate';

            const dateStr = item.remind_date_label || item.remind_date || '';
            const timeStr = item.remind_time ? (' · ' + item.remind_time) : '';
            const circleNames = (contact.circles || []).map(function (c) { return c.name; }).join(', ');
            const metaParts = [item.source_label || item.type, circleNames, dateStr + timeStr].filter(Boolean);
            metaRow.textContent = metaParts.join(' · ');

            textCol.appendChild(titleRow);
            textCol.appendChild(metaRow);

            left.appendChild(avatar);
            left.appendChild(textCol);

            const right = document.createElement('div');
            right.className = 'd-flex flex-wrap align-items-center gap-1 ms-auto';

            const dueBadge = document.createElement('span');
            const safeBadge = allowedBadgeClasses.indexOf(item.due_badge_class) !== -1 ? item.due_badge_class : '';
            dueBadge.className = ('badge-table ' + safeBadge).trim();
            dueBadge.textContent = item.due_label || '';
            right.appendChild(dueBadge);

            const recLabel = recurrenceLabel(item.recurrence);
            if (recLabel) {
                const recBadge = document.createElement('span');
                recBadge.className = 'badge-table';
                recBadge.textContent = recLabel;
                right.appendChild(recBadge);
            }

            if (item.source === 'reminder') {
                const emailMeta = item.email_delivery || {};
                const emailEnabled = Boolean(
                    emailMeta.enabled
                    || (Array.isArray(item.channels) && item.channels.indexOf('email') !== -1)
                );
                const sentLeadTimes = Array.isArray(emailMeta.sent_lead_times) ? emailMeta.sent_lead_times : [];

                if (emailEnabled) {
                    const emailBadge = document.createElement('span');
                    emailBadge.className = 'badge-table';
                    emailBadge.title = sentLeadTimes.length
                        ? ('Email Digest enabled · Sent: ' + sentLeadTimes.map(formatLeadTimeLabel).join(', '))
                        : 'Email Digest enabled';
                    const envIcon = document.createElement('i');
                    envIcon.className = sentLeadTimes.length ? 'bi bi-envelope-check' : 'bi bi-envelope';
                    emailBadge.appendChild(envIcon);
                    emailBadge.appendChild(document.createTextNode(' Email'));
                    right.appendChild(emailBadge);
                }

                if (item.can_complete) {
                    const completeBtn = document.createElement('button');
                    completeBtn.type = 'button';
                    completeBtn.className = 'btn-custom btn-custom-primary btn-custom-sm';
                    const cIcon = document.createElement('i');
                    cIcon.className = 'bi bi-check2';
                    completeBtn.appendChild(cIcon);
                    completeBtn.appendChild(document.createTextNode(
                        item.recurrence && item.recurrence !== 'none' ? ' Done & Next' : ' Complete'
                    ));
                    completeBtn.addEventListener('click', function () {
                        postReminderAction(item.reminder_id, 'complete');
                    });
                    right.appendChild(completeBtn);
                }

                if (item.can_reopen) {
                    const reopenBtn = document.createElement('button');
                    reopenBtn.type = 'button';
                    reopenBtn.className = 'btn-custom btn-custom-light btn-custom-sm';
                    const rIcon = document.createElement('i');
                    rIcon.className = 'bi bi-arrow-counterclockwise';
                    reopenBtn.appendChild(rIcon);
                    reopenBtn.appendChild(document.createTextNode(' Reopen'));
                    reopenBtn.addEventListener('click', function () {
                        postReminderAction(item.reminder_id, 'reopen');
                    });
                    right.appendChild(reopenBtn);
                }

                if (item.status === 'pending') {
                    const dismissBtn = document.createElement('button');
                    dismissBtn.type = 'button';
                    dismissBtn.className = 'btn-custom btn-custom-light btn-custom-sm';
                    dismissBtn.title = 'Dismiss reminder';
                    dismissBtn.textContent = 'Dismiss';
                    dismissBtn.addEventListener('click', function () {
                        postReminderAction(item.reminder_id, 'dismiss');
                    });
                    right.appendChild(dismissBtn);

                    if (emailEnabled) {
                        const sendEmailBtn = document.createElement('button');
                        sendEmailBtn.type = 'button';
                        sendEmailBtn.className = 'table-btn-action';
                        sendEmailBtn.title = 'Send reminder email & calendar invite now';
                        sendEmailBtn.setAttribute('aria-label', 'Send reminder email now');
                        const sIcon = document.createElement('i');
                        sIcon.className = 'bi bi-send';
                        sendEmailBtn.appendChild(sIcon);
                        sendEmailBtn.addEventListener('click', async function () {
                            sendEmailBtn.disabled = true;
                            try {
                                await postReminderAction(item.reminder_id, 'send-email');
                            } finally {
                                sendEmailBtn.disabled = false;
                            }
                        });
                        right.appendChild(sendEmailBtn);
                    }
                }

                const editBtn = document.createElement('button');
                editBtn.type = 'button';
                editBtn.className = 'table-btn-action';
                editBtn.title = 'Edit reminder';
                editBtn.setAttribute('aria-label', 'Edit reminder');
                editBtn.setAttribute('data-reminder-edit', String(item.reminder_id));
                const eIcon = document.createElement('i');
                eIcon.className = 'bi bi-pencil';
                editBtn.appendChild(eIcon);
                right.appendChild(editBtn);

                const delBtn = document.createElement('button');
                delBtn.type = 'button';
                delBtn.className = 'table-btn-action delete';
                delBtn.title = 'Delete reminder';
                delBtn.setAttribute('aria-label', 'Delete reminder');
                delBtn.setAttribute('data-confirm-delete', 'true');
                delBtn.setAttribute('data-confirm-action', '#');
                delBtn.setAttribute('data-api-delete-url', remindersEndpoint + '/' + item.reminder_id);
                delBtn.setAttribute('data-api-delete-kind', 'reminder');
                delBtn.setAttribute('data-confirm-title', 'Delete Reminder');
                delBtn.setAttribute('data-confirm-message', 'Delete reminder "' + (item.title || '') + '"?');
                const dIcon = document.createElement('i');
                dIcon.className = 'bi bi-trash';
                delBtn.appendChild(dIcon);
                right.appendChild(delBtn);
            } else if (item.source === 'followup') {
                const doneBtn = document.createElement('button');
                doneBtn.type = 'button';
                doneBtn.className = 'btn-custom btn-custom-primary btn-custom-sm';
                const fIcon = document.createElement('i');
                fIcon.className = 'bi bi-check2';
                doneBtn.appendChild(fIcon);
                doneBtn.appendChild(document.createTextNode(' Mark Done'));
                doneBtn.addEventListener('click', function () {
                    completeInteractionFollowup(item.interaction_id);
                });
                right.appendChild(doneBtn);

                const logLink = document.createElement('a');
                logLink.className = 'btn-custom btn-custom-light btn-custom-sm text-decoration-none';
                logLink.href = '/interactions';
                logLink.textContent = 'Open Log';
                right.appendChild(logLink);
            } else {
                const checkinBtn = document.createElement('button');
                checkinBtn.type = 'button';
                checkinBtn.className = 'btn-custom btn-custom-secondary btn-custom-sm';
                checkinBtn.setAttribute('data-reconnect-action', 'checkin');
                checkinBtn.setAttribute('data-contact-id', String(item.contact_id));
                const ciIcon = document.createElement('i');
                ciIcon.className = 'bi bi-check2-circle';
                checkinBtn.appendChild(ciIcon);
                checkinBtn.appendChild(document.createTextNode(' Log Check-In'));
                right.appendChild(checkinBtn);

                if (item.action_url && item.action_url.indexOf('/') === 0) {
                    const editContactLink = document.createElement('a');
                    editContactLink.className = 'table-btn-action text-decoration-none';
                    editContactLink.title = 'View contact';
                    editContactLink.setAttribute('aria-label', 'View contact');
                    editContactLink.href = item.action_url;
                    const viewIcon = document.createElement('i');
                    viewIcon.className = 'bi bi-person';
                    editContactLink.appendChild(viewIcon);
                    right.appendChild(editContactLink);
                }
            }

            top.appendChild(left);
            top.appendChild(right);
            card.appendChild(top);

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
        info.textContent = 'Showing ' + from + '\u2013' + to + ' of ' + pagination.total + ' ' + (pagination.total === 1 ? 'reminder' : 'reminders');

        const controlsWrap = document.createElement('div');
        controlsWrap.className = 'contacts-pagination-controls';

        const perPageWrap = document.createElement('div');
        perPageWrap.className = 'contacts-per-page-wrap';

        const perPageLabel = document.createElement('label');
        perPageLabel.setAttribute('for', 'reminders-per-page');
        perPageLabel.textContent = 'Per page';

        const perPageSelect = document.createElement('select');
        perPageSelect.id = 'reminders-per-page';
        perPageSelect.className = 'form-select-custom contacts-per-page-select';
        perPageSelect.setAttribute('aria-label', 'Reminders per page');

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
            loadReminders({ scrollToTop: true });
        });

        perPageWrap.appendChild(perPageLabel);
        perPageWrap.appendChild(perPageSelect);

        const nav = document.createElement('nav');
        nav.setAttribute('aria-label', 'Reminders pagination');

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
                loadReminders({ scrollToTop: true });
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
                    loadReminders({ scrollToTop: true });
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
                loadReminders({ scrollToTop: true });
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

    async function loadReminders(options) {
        const opts = options || {};
        const seq = ++loadSeq;
        const params = new URLSearchParams();
        params.set('view', currentView);
        params.set('page', String(currentPage));
        params.set('per_page', String(perPage));

        const q = searchEl ? searchEl.value.trim() : '';
        const type = typeFilterEl ? typeFilterEl.value : '';
        const source = sourceFilterEl ? sourceFilterEl.value : '';

        if (q) params.set('q', q);
        if (type) params.set('type', type);
        if (source) params.set('source', source);

        try {
            const response = await fetch(remindersEndpoint + '?' + params.toString(), {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' },
            });
            if (seq !== loadSeq) return;
            if (handleAuthRedirect(response.status)) return;

            const payload = await response.json().catch(function () { return null; });
            if (seq !== loadSeq) return;

            if (!response.ok || !payload || !payload.data) {
                showAlert(pageAlertEl, (payload && payload.message) || 'Failed to load reminders.', 'danger');
                return;
            }

            const items = payload.data.items || [];
            const pagination = payload.data.pagination || null;

            if (pagination && pagination.last_page > 0 && currentPage > pagination.last_page) {
                currentPage = pagination.last_page;
                loadReminders(opts);
                return;
            }

            renderSummary(payload.data.summary || null);
            renderReminders(items, pagination);
            if (opts.scrollToTop && typeof window.scrollTo === 'function') {
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
        } catch (err) {
            if (seq !== loadSeq) return;
            showAlert(pageAlertEl, 'Network error while loading reminders.', 'danger');
        }
    }

    if (viewTabsEl) {
        viewTabsEl.addEventListener('click', function (event) {
            const btn = event.target.closest('[data-reminder-view]');
            if (!btn) return;
            currentView = btn.getAttribute('data-reminder-view') || 'upcoming';
            currentPage = 1;

            setActiveViewUi(currentView);

            loadReminders();
        });
    }

    if (searchEl) {
        searchEl.addEventListener('input', function () {
            if (searchDebounce) clearTimeout(searchDebounce);
            searchDebounce = setTimeout(function () {
                currentPage = 1;
                loadReminders();
            }, 180);
        });
    }

    [typeFilterEl, sourceFilterEl].forEach(function (el) {
        if (el) {
            el.addEventListener('change', function () {
                currentPage = 1;
                loadReminders();
            });
        }
    });

    if (exportIcsBtn) {
        exportIcsBtn.addEventListener('click', async function () {
            exportIcsBtn.disabled = true;
            try {
                const response = await fetch(icsEndpoint, {
                    credentials: 'same-origin',
                });
                if (handleAuthRedirect(response.status)) return;
                if (!response.ok) {
                    showAlert(pageAlertEl, 'Unable to export calendar feed.', 'danger');
                    return;
                }
                const blob = await response.blob();
                const url = URL.createObjectURL(blob);
                const anchor = document.createElement('a');
                anchor.href = url;
                anchor.download = 'ppn-reminders.ics';
                document.body.appendChild(anchor);
                anchor.click();
                document.body.removeChild(anchor);
                URL.revokeObjectURL(url);
            } catch (err) {
                showAlert(pageAlertEl, 'Network error while exporting calendar feed.', 'danger');
            } finally {
                exportIcsBtn.disabled = false;
            }
        });
    }

    document.addEventListener('ppn:reminders-updated', loadReminders);
    document.addEventListener('ppn:contacts-updated', loadReminders);
    document.addEventListener('ppn:interactions-updated', loadReminders);

    setActiveViewUi(currentView);
    loadReminders();
});
