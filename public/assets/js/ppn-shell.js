/* ========================================================================
   Private Personal Network - Shell Interactions
   ======================================================================== */

document.addEventListener('DOMContentLoaded', function () {
    // -----------------------------------------------------------------
    // 1. Global Search Live Dropdown + "/" Keyboard Shortcut
    // -----------------------------------------------------------------
    const searchInput = document.querySelector('#main-search');
    const searchDropdown = document.querySelector('#global-search-dropdown');
    const searchHeaderEl = document.querySelector('#global-search-header');
    const searchResultsEl = document.querySelector('#global-search-results');
    const searchAllLink = document.querySelector('#global-search-all-link');

    const searchEndpoint = searchDropdown
        ? (searchDropdown.getAttribute('data-search-endpoint') || '/api/v1/search')
        : '/api/v1/search';

    let searchDebounceTimer = null;
    let searchAbortController = null;
    let searchRequestSeq = 0;
    let activeSearchIndex = -1;

    function handleSearchAuthRedirect(status) {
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

    function updateSearchFooter(query, total, isEmptyQuery) {
        if (!searchAllLink) return;
        const baseUrl = (searchAllLink.getAttribute('href') || '/search').split('?')[0];
        const trimmed = (query || '').trim();
        searchAllLink.href = trimmed ? baseUrl + '?q=' + encodeURIComponent(trimmed) : baseUrl;

        while (searchAllLink.firstChild) searchAllLink.removeChild(searchAllLink.firstChild);
        const label = trimmed && !isEmptyQuery && typeof total === 'number'
            ? 'View all ' + total + ' ' + (total === 1 ? 'result' : 'results') + ' '
            : 'View all results ';
        searchAllLink.appendChild(document.createTextNode(label));
        const arrow = document.createElement('i');
        arrow.className = 'bi bi-arrow-right ms-1';
        searchAllLink.appendChild(arrow);
    }

    function syncActiveSearchItem() {
        if (!searchResultsEl) return;
        const items = Array.from(searchResultsEl.querySelectorAll('.ppn-search-item'));
        items.forEach(function (item, idx) {
            const isActive = idx === activeSearchIndex;
            item.classList.toggle('is-active', isActive);
            if (isActive && typeof item.scrollIntoView === 'function') {
                item.scrollIntoView({ block: 'nearest' });
            }
        });
    }

    function appendSearchGroup(groupTitle, items) {
        if (!searchResultsEl || !items || !items.length) return;

        const groupHeader = document.createElement('div');
        groupHeader.className = 'ppn-search-group-title';
        groupHeader.textContent = groupTitle;
        searchResultsEl.appendChild(groupHeader);

        items.forEach(function (item) {
            const link = document.createElement('a');
            link.className = 'ppn-search-item';
            link.href = item.url || '/search';

            const iconWrap = document.createElement('span');
            iconWrap.className = 'ppn-search-item-icon';
            if (item.color) {
                iconWrap.style.backgroundColor = item.color;
                iconWrap.style.color = '#FFFFFF';
            }
            const icon = document.createElement('i');
            icon.className = 'bi ' + (item.icon || 'bi-search');
            iconWrap.appendChild(icon);

            const textWrap = document.createElement('div');
            textWrap.className = 'min-w-0 flex-grow-1';

            const titleDiv = document.createElement('div');
            titleDiv.className = 'ppn-search-item-title text-truncate';
            titleDiv.textContent = item.title || '';

            const subDiv = document.createElement('div');
            subDiv.className = 'ppn-search-item-sub text-truncate';
            subDiv.textContent = item.subtitle || '';

            textWrap.appendChild(titleDiv);
            textWrap.appendChild(subDiv);
            link.appendChild(iconWrap);
            link.appendChild(textWrap);
            searchResultsEl.appendChild(link);
        });
    }

    function renderSearchLoading(query) {
        if (!searchResultsEl) return;
        activeSearchIndex = -1;
        while (searchResultsEl.firstChild) searchResultsEl.removeChild(searchResultsEl.firstChild);

        const loadingDiv = document.createElement('div');
        loadingDiv.className = 'ppn-search-empty';
        loadingDiv.textContent = (query || '').trim() ? 'Searching...' : 'Loading quick browse...';
        searchResultsEl.appendChild(loadingDiv);
    }

    function renderSearchPayload(data, rawQuery) {
        if (!searchResultsEl) return;
        activeSearchIndex = -1;
        while (searchResultsEl.firstChild) searchResultsEl.removeChild(searchResultsEl.firstChild);

        const query = (data && typeof data.query === 'string') ? data.query : (rawQuery || '').trim();
        const isEmptyQuery = Boolean(data && data.is_empty_query);
        const total = data && typeof data.total === 'number' ? data.total : 0;
        const results = (data && data.results) || {};

        if (searchHeaderEl) {
            searchHeaderEl.textContent = isEmptyQuery
                ? 'Quick Browse'
                : ('Search Results (' + total + ')');
        }

        updateSearchFooter(query, total, isEmptyQuery);

        const groups = [
            {
                title: 'People',
                items: (results.people || []).map(function (p) {
                    const roleParts = [p.job_title, p.company].filter(Boolean);
                    const subParts = [];
                    if (roleParts.length) subParts.push(roleParts.join(' · '));
                    if (p.location) subParts.push(p.location);
                    if (!subParts.length && p.primary_email) subParts.push(p.primary_email);
                    if (!subParts.length && p.primary_phone) subParts.push(p.primary_phone);
                    return {
                        title: p.nickname ? p.full_name + ' (' + p.nickname + ')' : p.full_name,
                        subtitle: subParts.join(' · ') || 'Contact',
                        icon: 'bi-person-fill',
                        url: p.url || ('/contacts?q=' + encodeURIComponent(p.full_name || '')),
                    };
                }),
            },
            {
                title: 'Notes & Interactions',
                items: (results.interactions || []).map(function (it) {
                    const who = it.contact && it.contact.full_name ? it.contact.full_name + ' · ' : '';
                    return {
                        title: it.summary || it.type || 'Interaction',
                        subtitle: who + (it.occurred_at_label || it.type || 'Interaction'),
                        icon: 'bi-journal-text',
                        url: it.url || '/interactions',
                    };
                }),
            },
            {
                title: 'Circles',
                items: (results.circles || []).map(function (c) {
                    const countLabel = typeof c.contacts_count === 'number'
                        ? c.contacts_count + ' ' + (c.contacts_count === 1 ? 'contact' : 'contacts')
                        : 'Circle';
                    return {
                        title: c.name,
                        subtitle: c.cadence_days ? countLabel + ' · Every ' + c.cadence_days + 'd' : countLabel,
                        icon: 'bi-collection-fill',
                        url: c.url || ('/contacts?circle_id=' + c.id),
                    };
                }),
            },
            {
                title: 'Tags',
                items: (results.tags || []).map(function (t) {
                    const countLabel = typeof t.contacts_count === 'number'
                        ? t.contacts_count + ' ' + (t.contacts_count === 1 ? 'contact' : 'contacts')
                        : 'Tag';
                    return {
                        title: t.name,
                        subtitle: t.description ? countLabel + ' · ' + t.description : countLabel,
                        icon: 'bi-tag-fill',
                        url: t.url || ('/contacts?tag_id=' + t.id),
                    };
                }),
            },
            {
                title: 'Places',
                items: (results.places || []).map(function (pl) {
                    const who = pl.contact && pl.contact.full_name ? pl.contact.full_name : 'Address';
                    return {
                        title: pl.formatted || [pl.city, pl.country].filter(Boolean).join(', ') || 'Location',
                        subtitle: who + (pl.label ? ' (' + pl.label + ')' : ''),
                        icon: 'bi-geo-alt-fill',
                        url: pl.url || '/contacts',
                    };
                }),
            },
            {
                title: 'Relationships',
                items: (results.relationships || []).map(function (rel) {
                    return {
                        title: (rel.from_name || 'Someone') + ' — ' + (rel.label || 'Connected') + ' → ' + (rel.to_name || 'Someone'),
                        subtitle: rel.note ? (rel.category || 'Relationship') + ' · ' + rel.note : (rel.category || 'Network Link'),
                        icon: 'bi-diagram-3-fill',
                        url: rel.url || '/network',
                    };
                }),
            },
            {
                title: 'Custom Details',
                items: (results.attributes || []).map(function (attr) {
                    return {
                        title: (attr.name || 'Detail') + ': ' + (attr.value || ''),
                        subtitle: attr.contact && attr.contact.full_name ? attr.contact.full_name : 'Contact detail',
                        icon: 'bi-card-list',
                        url: attr.url || '/contacts',
                    };
                }),
            },
        ];

        let renderedGroups = 0;
        groups.forEach(function (g) {
            if (g.items.length > 0) {
                appendSearchGroup(g.title, g.items);
                renderedGroups++;
            }
        });

        if (renderedGroups === 0) {
            const emptyDiv = document.createElement('div');
            emptyDiv.className = 'ppn-search-empty';
            emptyDiv.textContent = query
                ? 'No matches for "' + query + '".'
                : 'No contacts or notes saved yet.';
            searchResultsEl.appendChild(emptyDiv);
        }
    }

    async function fetchAndRenderSearch(query) {
        if (!searchDropdown || !searchResultsEl) return;
        const seq = ++searchRequestSeq;

        if (searchAbortController) {
            searchAbortController.abort();
        }
        searchAbortController = typeof AbortController !== 'undefined' ? new AbortController() : null;

        const trimmed = (query || '').trim();
        updateSearchFooter(trimmed, null, trimmed === '');
        if (!searchResultsEl.children.length) {
            renderSearchLoading(trimmed);
        }

        try {
            const params = new URLSearchParams();
            if (trimmed) params.set('q', trimmed);
            params.set('limit', '4');

            const response = await fetch(searchEndpoint + '?' + params.toString(), {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' },
                signal: searchAbortController ? searchAbortController.signal : undefined,
            });
            if (seq !== searchRequestSeq) return;
            if (handleSearchAuthRedirect(response.status)) return;

            const payload = await response.json().catch(function () { return null; });
            if (seq !== searchRequestSeq) return;
            if (!response.ok || !payload || !payload.data) {
                const errDiv = document.createElement('div');
                errDiv.className = 'ppn-search-empty';
                errDiv.textContent = 'Unable to load search results.';
                while (searchResultsEl.firstChild) searchResultsEl.removeChild(searchResultsEl.firstChild);
                searchResultsEl.appendChild(errDiv);
                return;
            }

            renderSearchPayload(payload.data, trimmed);
        } catch (err) {
            if (err && err.name === 'AbortError') return;
            if (seq !== searchRequestSeq) return;
            const errDiv = document.createElement('div');
            errDiv.className = 'ppn-search-empty';
            errDiv.textContent = 'Network error while searching.';
            while (searchResultsEl.firstChild) searchResultsEl.removeChild(searchResultsEl.firstChild);
            searchResultsEl.appendChild(errDiv);
        }
    }

    function openSearchDropdown() {
        if (!searchDropdown || !searchInput) return;
        searchDropdown.hidden = false;
        fetchAndRenderSearch(searchInput.value);
    }

    function scheduleSearchDropdown() {
        if (!searchDropdown || !searchInput) return;
        searchDropdown.hidden = false;
        if (searchDebounceTimer) clearTimeout(searchDebounceTimer);
        searchDebounceTimer = setTimeout(function () {
            fetchAndRenderSearch(searchInput.value);
        }, 180);
    }

    function closeSearchDropdown() {
        if (!searchDropdown) return;
        searchDropdown.hidden = true;
        activeSearchIndex = -1;
    }

    if (searchInput && searchDropdown) {
        searchInput.addEventListener('focus', openSearchDropdown);
        searchInput.addEventListener('input', scheduleSearchDropdown);

        searchInput.addEventListener('keydown', function (event) {
            if (searchDropdown.hidden) return;
            const items = Array.from(searchResultsEl ? searchResultsEl.querySelectorAll('.ppn-search-item') : []);
            if (event.key === 'ArrowDown') {
                if (!items.length) return;
                event.preventDefault();
                activeSearchIndex = (activeSearchIndex + 1) % items.length;
                syncActiveSearchItem();
            } else if (event.key === 'ArrowUp') {
                if (!items.length) return;
                event.preventDefault();
                activeSearchIndex = activeSearchIndex <= 0 ? items.length - 1 : activeSearchIndex - 1;
                syncActiveSearchItem();
            } else if (event.key === 'Enter' && activeSearchIndex >= 0 && items[activeSearchIndex]) {
                event.preventDefault();
                window.location.href = items[activeSearchIndex].getAttribute('href') || '/search';
            }
        });

        document.addEventListener('click', function (event) {
            const wrapper = searchInput.closest('.navbar-search-wrapper');
            if (wrapper && !wrapper.contains(event.target)) {
                closeSearchDropdown();
            }
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                closeSearchDropdown();
                if (document.activeElement === searchInput) {
                    searchInput.blur();
                }
                return;
            }

            if (event.key === '/' && !event.ctrlKey && !event.metaKey && !event.altKey) {
                const target = event.target;
                const tag = target ? target.tagName : '';
                const isEditable = target && (
                    tag === 'INPUT' ||
                    tag === 'TEXTAREA' ||
                    tag === 'SELECT' ||
                    target.isContentEditable
                );
                if (!isEditable) {
                    event.preventDefault();
                    searchInput.focus();
                    openSearchDropdown();
                }
            }
        });
    }

    // -----------------------------------------------------------------
    // 2. Live Notification Bell (Reminders + Upcoming / Overdue Check-Ins)
    // -----------------------------------------------------------------
    const notifTriggerBtn = document.querySelector('#btn-notifications');
    const notifMenuEl = document.querySelector('#navbar-notifications-menu');
    const notifBadgeEl = document.querySelector('#navbar-notification-badge');
    const notifHeaderCountEl = document.querySelector('#navbar-notification-header-count');
    const notifTabsEl = document.querySelector('#navbar-notification-tabs');
    const notifListEl = document.querySelector('#navbar-notification-list');
    const markAllReadBtn = document.querySelector('#btn-mark-all-read');
    const sidebarRemindersBadge = document.querySelector('#sidebar-reminders-badge');

    function syncSidebarRemindersBadge(overdueCount, upcoming7dCount) {
        if (!sidebarRemindersBadge) return;
        const overdue = Number(overdueCount ?? 0);
        const upcoming7d = Number(upcoming7dCount ?? 0);

        sidebarRemindersBadge.classList.remove('is-overdue', 'is-upcoming');

        if (Number.isFinite(overdue) && overdue > 0) {
            const label = overdue + ' overdue reminder' + (overdue === 1 ? '' : 's');
            sidebarRemindersBadge.textContent = String(overdue);
            sidebarRemindersBadge.classList.add('is-overdue');
            sidebarRemindersBadge.classList.remove('d-none');
            sidebarRemindersBadge.setAttribute('title', label);
            sidebarRemindersBadge.setAttribute('aria-label', label);
        } else if (Number.isFinite(upcoming7d) && upcoming7d > 0) {
            const label = upcoming7d + ' upcoming reminder' + (upcoming7d === 1 ? '' : 's') + ' in the next 7 days';
            sidebarRemindersBadge.textContent = String(upcoming7d);
            sidebarRemindersBadge.classList.add('is-upcoming');
            sidebarRemindersBadge.classList.remove('d-none');
            sidebarRemindersBadge.setAttribute('title', label);
            sidebarRemindersBadge.setAttribute('aria-label', label);
        } else {
            sidebarRemindersBadge.textContent = '';
            sidebarRemindersBadge.classList.add('d-none');
            sidebarRemindersBadge.removeAttribute('title');
            sidebarRemindersBadge.removeAttribute('aria-label');
        }
    }

    window.ppnSyncRemindersBadge = syncSidebarRemindersBadge;

    const notifEndpoint = notifMenuEl
        ? (notifMenuEl.getAttribute('data-notifications-endpoint') || '/api/v1/notifications')
        : '/api/v1/notifications';
    const NOTIF_READ_STORAGE_KEY = 'ppn_read_notifications_v1';
    const ALLOWED_ICON_BGS = [
        'bg-danger text-white',
        'bg-success text-white',
        'bg-warning text-dark',
        'bg-primary text-white',
        'bg-secondary text-white',
    ];

    let allNotifications = [];
    let activeNotifFilter = 'all';
    let notifRequestSeq = 0;
    let notifReloadTimer = null;

    function loadReadNotificationIds() {
        try {
            const raw = localStorage.getItem(NOTIF_READ_STORAGE_KEY);
            if (!raw) return new Set();
            const parsed = JSON.parse(raw);
            if (!Array.isArray(parsed)) return new Set();
            return new Set(parsed.filter(function (id) { return typeof id === 'string' && id.length > 0; }));
        } catch (e) {
            return new Set();
        }
    }

    function saveReadNotificationIds(readSet) {
        try {
            const trimmed = Array.from(readSet).slice(-200);
            localStorage.setItem(NOTIF_READ_STORAGE_KEY, JSON.stringify(trimmed));
        } catch (e) {
            // Ignore storage errors
        }
    }

    function pruneReadNotificationIds(items) {
        const readSet = loadReadNotificationIds();
        if (!readSet.size) return readSet;
        const activeIds = new Set(items.map(function (it) { return String(it.id || ''); }));
        let changed = false;
        readSet.forEach(function (id) {
            if (!activeIds.has(id)) {
                readSet.delete(id);
                changed = true;
            }
        });
        if (changed) {
            saveReadNotificationIds(readSet);
        }
        return readSet;
    }

    function safeNotifUrl(url) {
        if (typeof url !== 'string') return '/reminders';
        const clean = url.trim();
        if (clean.indexOf('/') === 0 && clean.indexOf('//') !== 0) {
            return clean;
        }
        return '/reminders';
    }

    function updateNotificationChrome(summary, readSet) {
        const total = allNotifications.length;
        const unreadItems = allNotifications.filter(function (it) {
            return !readSet.has(String(it.id || ''));
        });
        const unreadCount = unreadItems.length;
        const unreadOverdue = unreadItems.filter(function (it) {
            return Boolean(it.is_overdue);
        }).length;

        if (notifBadgeEl) {
            notifBadgeEl.classList.remove('is-overdue', 'is-upcoming');
            if (unreadCount > 0) {
                const display = unreadCount > 99 ? '99+' : String(unreadCount);
                const label = unreadOverdue > 0
                    ? unreadCount + ' notifications (' + unreadOverdue + ' overdue)'
                    : unreadCount + ' upcoming notifications';
                notifBadgeEl.textContent = display;
                notifBadgeEl.classList.add(unreadOverdue > 0 ? 'is-overdue' : 'is-upcoming');
                notifBadgeEl.classList.remove('d-none');
                notifBadgeEl.setAttribute('title', label);
                notifBadgeEl.setAttribute('aria-label', label);
            } else {
                notifBadgeEl.textContent = '';
                notifBadgeEl.classList.add('d-none');
                notifBadgeEl.removeAttribute('title');
                notifBadgeEl.removeAttribute('aria-label');
            }
        }

        const totalOverdue = summary
            ? Number(summary.overdue || 0)
            : allNotifications.filter(function (it) { return Boolean(it.is_overdue); }).length;
        if (notifHeaderCountEl) {
            notifHeaderCountEl.classList.remove('is-overdue', 'is-upcoming');
            if (total > 0) {
                notifHeaderCountEl.textContent = String(total);
                notifHeaderCountEl.classList.add(totalOverdue > 0 ? 'is-overdue' : 'is-upcoming');
                notifHeaderCountEl.classList.remove('d-none');
            } else {
                notifHeaderCountEl.textContent = '';
                notifHeaderCountEl.classList.add('d-none');
            }
        }

        if (notifTabsEl) {
            const reminderCount = allNotifications.filter(function (it) { return it.category === 'reminder'; }).length;
            const checkinCount = allNotifications.filter(function (it) { return it.category === 'checkin'; }).length;
            const labelMap = {
                all: total > 0 ? 'All (' + total + ')' : 'All',
                reminder: reminderCount > 0 ? 'Reminders (' + reminderCount + ')' : 'Reminders',
                checkin: checkinCount > 0 ? 'Check-Ins (' + checkinCount + ')' : 'Check-Ins',
            };
            notifTabsEl.querySelectorAll('[data-notif-filter]').forEach(function (btn) {
                const key = btn.getAttribute('data-notif-filter') || 'all';
                if (labelMap[key]) {
                    btn.textContent = labelMap[key];
                }
                const isActive = key === activeNotifFilter;
                btn.classList.toggle('active', isActive);
                btn.setAttribute('aria-pressed', isActive ? 'true' : 'false');
            });
        }

        if (markAllReadBtn) {
            if (total === 0) {
                markAllReadBtn.classList.add('d-none');
                markAllReadBtn.disabled = true;
            } else if (unreadCount === 0) {
                markAllReadBtn.classList.remove('d-none');
                markAllReadBtn.disabled = true;
                markAllReadBtn.textContent = 'All read';
            } else {
                markAllReadBtn.classList.remove('d-none');
                markAllReadBtn.disabled = false;
                markAllReadBtn.textContent = 'Mark all read';
            }
        }
    }

    function renderNotificationList(readSet) {
        if (!notifListEl) return;
        while (notifListEl.firstChild) notifListEl.removeChild(notifListEl.firstChild);

        const filtered = allNotifications.filter(function (it) {
            return activeNotifFilter === 'all' || it.category === activeNotifFilter;
        });

        if (!filtered.length) {
            const emptyDiv = document.createElement('div');
            emptyDiv.className = 'notification-empty';

            const icon = document.createElement('i');
            icon.className = 'bi bi-check2-circle fs-4 text-muted-green d-block mb-1';
            emptyDiv.appendChild(icon);

            const titleDiv = document.createElement('div');
            titleDiv.className = 'fw-semibold text-main small';
            titleDiv.textContent = 'All caught up!';
            emptyDiv.appendChild(titleDiv);

            const subDiv = document.createElement('div');
            subDiv.className = 'text-muted-green fs-xs';
            if (activeNotifFilter === 'reminder') {
                subDiv.textContent = 'No overdue or upcoming reminders in the next 7 days.';
            } else if (activeNotifFilter === 'checkin') {
                subDiv.textContent = 'No overdue or upcoming check-ins in the next 7 days.';
            } else {
                subDiv.textContent = 'No overdue or upcoming reminders or check-ins in the next 7 days.';
            }
            emptyDiv.appendChild(subDiv);

            notifListEl.appendChild(emptyDiv);
            return;
        }

        filtered.forEach(function (item) {
            const itemId = String(item.id || '');
            const isUnread = !readSet.has(itemId);

            const link = document.createElement('a');
            link.className = 'notification-item';
            link.href = safeNotifUrl(item.url);

            link.addEventListener('click', function () {
                const updatedRead = loadReadNotificationIds();
                if (itemId) {
                    updatedRead.add(itemId);
                    saveReadNotificationIds(updatedRead);
                }
                const dot = link.querySelector('.notification-unread-dot');
                if (dot) dot.remove();
            });

            const iconWrap = document.createElement('div');
            const bgClass = ALLOWED_ICON_BGS.indexOf(item.icon_bg) !== -1
                ? item.icon_bg
                : 'bg-primary text-white';
            iconWrap.className = 'notification-icon ' + bgClass;

            const iconEl = document.createElement('i');
            const rawIcon = typeof item.icon === 'string' && /^bi-[a-z0-9-]+$/.test(item.icon)
                ? item.icon
                : 'bi-bell-fill';
            iconEl.className = 'bi ' + rawIcon;
            iconWrap.appendChild(iconEl);

            const content = document.createElement('div');
            content.className = 'notification-content';

            const textP = document.createElement('p');
            textP.className = 'notification-text';
            if (item.prefix) {
                textP.appendChild(document.createTextNode(item.prefix + ' '));
            }
            const strong = document.createElement('strong');
            strong.textContent = item.subject || '';
            textP.appendChild(strong);
            if (item.detail) {
                textP.appendChild(document.createTextNode(' \u2014 ' + item.detail));
            }

            const timeSpan = document.createElement('span');
            timeSpan.className = 'notification-time' + (item.is_overdue ? ' is-overdue' : '');
            timeSpan.textContent = item.time_label || '';

            content.appendChild(textP);
            content.appendChild(timeSpan);

            link.appendChild(iconWrap);
            link.appendChild(content);

            if (isUnread) {
                const dot = document.createElement('span');
                dot.className = 'notification-unread-dot' + (item.is_overdue ? ' is-overdue' : '');
                link.appendChild(dot);
            }

            notifListEl.appendChild(link);
        });
    }

    async function loadNotifications() {
        if (!notifListEl || !notifTriggerBtn) return;
        const seq = ++notifRequestSeq;

        try {
            const response = await fetch(notifEndpoint + '?limit=30&days=7', {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' },
            });
            if (seq !== notifRequestSeq) return;
            if (handleSearchAuthRedirect(response.status)) return;

            const payload = await response.json().catch(function () { return null; });
            if (seq !== notifRequestSeq) return;

            if (!response.ok || !payload || !payload.data) {
                return;
            }

            allNotifications = Array.isArray(payload.data.items) ? payload.data.items : [];
            const summary = payload.data.summary || null;
            const readSet = pruneReadNotificationIds(allNotifications);

            updateNotificationChrome(summary, readSet);
            renderNotificationList(readSet);
            if (summary) {
                syncSidebarRemindersBadge(summary.reminders_overdue, summary.reminders_upcoming);
            }
        } catch (err) {
            // Keep existing notification state on transient errors
        }
    }

    function scheduleLoadNotifications() {
        if (notifReloadTimer) clearTimeout(notifReloadTimer);
        notifReloadTimer = setTimeout(function () {
            notifReloadTimer = null;
            loadNotifications();
        }, 0);
    }

    if (notifTabsEl) {
        notifTabsEl.addEventListener('click', function (event) {
            const btn = event.target.closest('[data-notif-filter]');
            if (!btn) return;
            event.preventDefault();
            event.stopPropagation();
            activeNotifFilter = btn.getAttribute('data-notif-filter') || 'all';
            const readSet = loadReadNotificationIds();
            updateNotificationChrome(null, readSet);
            renderNotificationList(readSet);
        });
    }

    if (markAllReadBtn) {
        markAllReadBtn.addEventListener('click', function () {
            const readSet = loadReadNotificationIds();
            allNotifications.forEach(function (item) {
                if (item.id) {
                    readSet.add(String(item.id));
                }
            });
            saveReadNotificationIds(readSet);
            updateNotificationChrome({
                overdue: allNotifications.filter(function (i) { return i.is_overdue; }).length,
            }, readSet);
            renderNotificationList(readSet);
        });
    }

    if (notifTriggerBtn) {
        notifTriggerBtn.addEventListener('show.bs.dropdown', function () {
            loadNotifications();
        });

        loadNotifications();
        [
            'ppn:reminders-updated',
            'ppn:reconnect-updated',
            'ppn:contacts-updated',
            'ppn:interactions-updated',
            'ppn:circles-updated',
        ].forEach(function (evtName) {
            document.addEventListener(evtName, scheduleLoadNotifications);
        });
    }

    // -----------------------------------------------------------------
    // 3. Reusable Confirm-Delete Modal Trigger
    // -----------------------------------------------------------------
    document.addEventListener('click', function (event) {
        const trigger = event.target.closest('[data-confirm-delete]');
        if (!trigger) return;

        event.preventDefault();
        const modalEl = document.querySelector('#confirmDeleteModal');
        if (!modalEl || typeof bootstrap === 'undefined') return;

        const titleEl = modalEl.querySelector('#confirmDeleteTitle');
        const messageEl = modalEl.querySelector('#confirmDeleteMessage');
        const formEl = modalEl.querySelector('#confirmDeleteForm');

        if (titleEl) {
            titleEl.textContent = trigger.getAttribute('data-confirm-title') || 'Confirm Removal';
        }
        if (messageEl) {
            messageEl.textContent = trigger.getAttribute('data-confirm-message') ||
                'Are you sure you want to remove this item? This action cannot be undone.';
        }
        if (formEl) {
            formEl.setAttribute('action', trigger.getAttribute('data-confirm-action') || '#');
        }

        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    });

    // -----------------------------------------------------------------
    // 4. API Logout Trigger
    // -----------------------------------------------------------------
    const logoutBtn = document.querySelector('#btn-logout');
    if (logoutBtn) {
        logoutBtn.addEventListener('click', async function (event) {
            event.preventDefault();
            const logoutUrl = logoutBtn.getAttribute('data-logout-url') || '/api/v1/auth/logout';
            const redirectUrl = logoutBtn.getAttribute('href') || '/login';

            try {
                await fetch(logoutUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                    },
                });
            } finally {
                window.location.href = redirectUrl;
            }
        });
    }
});
