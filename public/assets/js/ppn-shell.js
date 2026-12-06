/* ========================================================================
   Private Personal Network - Shell Interactions
   ======================================================================== */

document.addEventListener('DOMContentLoaded', function () {
    // -----------------------------------------------------------------
    // 1. Global Search Live Dropdown + "/" Keyboard Shortcut
    // -----------------------------------------------------------------
    const searchInput = document.querySelector('#main-search');
    const searchDropdown = document.querySelector('#global-search-dropdown');
    const searchResultsEl = document.querySelector('#global-search-results');
    const searchAllLink = document.querySelector('#global-search-all-link');
    const searchDataEl = document.querySelector('#ppn-search-data');

    let searchItems = [];
    if (searchDataEl) {
        try {
            searchItems = JSON.parse(searchDataEl.textContent || '[]');
        } catch (e) {
            searchItems = [];
        }
    }

    function renderSearchResults(query) {
        if (!searchDropdown || !searchResultsEl) return;

        const trimmed = (query || '').trim().toLowerCase();
        const matches = trimmed === ''
            ? searchItems.slice(0, 6)
            : searchItems.filter(function (item) {
                return (
                    (item.title || '').toLowerCase().includes(trimmed) ||
                    (item.subtitle || '').toLowerCase().includes(trimmed) ||
                    (item.group || '').toLowerCase().includes(trimmed)
                );
            });

        while (searchResultsEl.firstChild) {
            searchResultsEl.removeChild(searchResultsEl.firstChild);
        }

        if (matches.length === 0) {
            const emptyDiv = document.createElement('div');
            emptyDiv.className = 'ppn-search-empty';
            emptyDiv.textContent = 'No quick matches for "' + (query || '').trim() + '".';
            searchResultsEl.appendChild(emptyDiv);
        } else {
            const grouped = {};
            matches.forEach(function (item) {
                const groupName = item.group || 'Results';
                if (!grouped[groupName]) grouped[groupName] = [];
                grouped[groupName].push(item);
            });

            Object.keys(grouped).forEach(function (groupName) {
                const groupHeader = document.createElement('div');
                groupHeader.className = 'ppn-search-group-title';
                groupHeader.textContent = groupName;
                searchResultsEl.appendChild(groupHeader);

                grouped[groupName].forEach(function (item) {
                    const link = document.createElement('a');
                    link.className = 'ppn-search-item';
                    link.href = item.url || '#';

                    const iconWrap = document.createElement('span');
                    iconWrap.className = 'ppn-search-item-icon';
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
            });
        }

        if (searchAllLink) {
            const baseUrl = searchAllLink.getAttribute('href').split('?')[0];
            searchAllLink.href = trimmed ? baseUrl + '?q=' + encodeURIComponent((query || '').trim()) : baseUrl;
        }
    }

    function openSearchDropdown() {
        if (!searchDropdown || !searchInput) return;
        renderSearchResults(searchInput.value);
        searchDropdown.hidden = false;
    }

    function closeSearchDropdown() {
        if (!searchDropdown) return;
        searchDropdown.hidden = true;
    }

    if (searchInput && searchDropdown) {
        searchInput.addEventListener('focus', openSearchDropdown);
        searchInput.addEventListener('input', openSearchDropdown);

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
    // 2. Notification Center "Mark all read"
    // -----------------------------------------------------------------
    const markAllReadBtn = document.querySelector('#btn-mark-all-read');
    if (markAllReadBtn) {
        markAllReadBtn.addEventListener('click', function () {
            document.querySelectorAll('.notification-unread-dot').forEach(function (dot) {
                dot.remove();
            });
            const badge = document.querySelector('#navbar-notification-badge');
            if (badge) {
                badge.style.display = 'none';
            }
            markAllReadBtn.disabled = true;
            markAllReadBtn.textContent = 'All read';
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
