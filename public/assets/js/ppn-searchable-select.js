/* ========================================================================
   Private Personal Network - Searchable Select Component (Offline Safe)
   ======================================================================== */

(function () {
    'use strict';

    const MAX_RENDERED_OPTIONS = 60;
    const instances = new WeakMap();
    let activeInstance = null;

    function closeActiveInstance(restoreFocus) {
        if (activeInstance) {
            activeInstance.close(Boolean(restoreFocus));
        }
    }

    function enhance(selectEl) {
        if (!(selectEl instanceof HTMLSelectElement)) return null;
        if (instances.has(selectEl)) {
            const existing = instances.get(selectEl);
            existing.refresh();
            return existing;
        }

        const nativeDescriptor = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value');

        const wrap = document.createElement('div');
        wrap.className = 'ppn-ss-wrap';

        if (selectEl.parentNode) {
            selectEl.parentNode.insertBefore(wrap, selectEl);
        }
        wrap.appendChild(selectEl);

        selectEl.classList.add('ppn-ss-native');
        selectEl.setAttribute('tabindex', '-1');
        selectEl.setAttribute('aria-hidden', 'true');
        selectEl.dataset.ssInitialized = '1';

        const triggerBtn = document.createElement('button');
        triggerBtn.type = 'button';
        triggerBtn.className = 'form-select-custom ppn-ss-trigger';
        triggerBtn.setAttribute('aria-haspopup', 'listbox');
        triggerBtn.setAttribute('aria-expanded', 'false');

        const labelEl = document.createElement('span');
        labelEl.className = 'ppn-ss-trigger-label';

        const chevronEl = document.createElement('span');
        chevronEl.className = 'ppn-ss-chevron';
        chevronEl.setAttribute('aria-hidden', 'true');
        const chevronIcon = document.createElement('i');
        chevronIcon.className = 'bi bi-chevron-down';
        chevronEl.appendChild(chevronIcon);

        triggerBtn.appendChild(labelEl);
        triggerBtn.appendChild(chevronEl);

        const clearBtn = document.createElement('button');
        clearBtn.type = 'button';
        clearBtn.className = 'ppn-ss-clear';
        clearBtn.setAttribute('aria-label', 'Clear selection');
        clearBtn.title = 'Clear selection';
        clearBtn.hidden = true;
        const clearIcon = document.createElement('i');
        clearIcon.className = 'bi bi-x';
        clearBtn.appendChild(clearIcon);

        wrap.appendChild(triggerBtn);
        wrap.appendChild(clearBtn);

        const menu = document.createElement('div');
        menu.className = 'ppn-ss-menu';
        menu.hidden = true;

        const searchWrap = document.createElement('div');
        searchWrap.className = 'ppn-ss-search-wrap';

        const searchIcon = document.createElement('i');
        searchIcon.className = 'bi bi-search ppn-ss-search-icon';
        searchIcon.setAttribute('aria-hidden', 'true');

        const searchInput = document.createElement('input');
        searchInput.type = 'search';
        searchInput.className = 'form-control-custom ppn-ss-search';
        searchInput.placeholder = selectEl.getAttribute('data-search-placeholder') || 'Search...';
        searchInput.setAttribute('autocomplete', 'off');
        searchInput.setAttribute('aria-label', searchInput.placeholder);

        searchWrap.appendChild(searchIcon);
        searchWrap.appendChild(searchInput);

        const listEl = document.createElement('div');
        listEl.className = 'ppn-ss-list';
        listEl.setAttribute('role', 'listbox');

        menu.appendChild(searchWrap);
        menu.appendChild(listEl);

        let cachedOptions = [];
        let renderedMatches = [];
        let activeIndex = -1;
        let isOpen = false;
        let isSyncing = false;

        function getNativeValue() {
            return nativeDescriptor && nativeDescriptor.get
                ? nativeDescriptor.get.call(selectEl)
                : selectEl.value;
        }

        function setNativeValue(val) {
            if (nativeDescriptor && nativeDescriptor.set) {
                nativeDescriptor.set.call(selectEl, val);
            } else {
                selectEl.value = val;
            }
        }

        function rebuildCache() {
            cachedOptions = Array.from(selectEl.options).map(function (opt) {
                const label = (opt.textContent || '').trim();
                const extraSearch = (opt.dataset && opt.dataset.searchText) ? opt.dataset.searchText : '';
                return {
                    value: opt.value,
                    label: label,
                    searchText: (label + ' ' + extraSearch).toLowerCase(),
                    disabled: Boolean(opt.disabled),
                };
            });
        }

        function hasEnabledEmptyOption() {
            return cachedOptions.some(function (opt) {
                return !opt.disabled && opt.value === '';
            });
        }

        function syncTrigger() {
            if (isSyncing) return;
            isSyncing = true;
            try {
                const val = getNativeValue();
                const selectedOpt = selectEl.selectedIndex >= 0
                    ? selectEl.options[selectEl.selectedIndex]
                    : null;

                const fallbackText = selectEl.getAttribute('data-placeholder') || 'Select...';
                const displayText = selectedOpt ? (selectedOpt.textContent || '').trim() : fallbackText;
                const isPlaceholder = !selectedOpt || selectedOpt.disabled || (val === '' && !hasEnabledEmptyOption());

                labelEl.textContent = displayText || fallbackText;
                triggerBtn.classList.toggle('is-placeholder', isPlaceholder);
                triggerBtn.disabled = Boolean(selectEl.disabled);

                const showClear = !selectEl.disabled && val !== '' && hasEnabledEmptyOption();
                clearBtn.hidden = !showClear;
                triggerBtn.classList.toggle('has-clear', showClear);
            } finally {
                isSyncing = false;
            }
        }

        function positionMenu() {
            if (!isOpen) return;
            const rect = triggerBtn.getBoundingClientRect();
            const viewportWidth = window.innerWidth || document.documentElement.clientWidth;
            const viewportHeight = window.innerHeight || document.documentElement.clientHeight;
            const menuWidth = Math.max(rect.width, 220);
            const left = Math.max(8, Math.min(rect.left, viewportWidth - menuWidth - 8));

            menu.style.width = menuWidth + 'px';
            menu.style.left = left + 'px';

            const spaceBelow = viewportHeight - rect.bottom - 12;
            const spaceAbove = rect.top - 12;

            if (spaceBelow < 220 && spaceAbove > spaceBelow) {
                menu.style.top = 'auto';
                menu.style.bottom = (viewportHeight - rect.top + 4) + 'px';
                listEl.style.maxHeight = Math.max(140, Math.min(280, spaceAbove - 58)) + 'px';
            } else {
                menu.style.bottom = 'auto';
                menu.style.top = (rect.bottom + 4) + 'px';
                listEl.style.maxHeight = Math.max(140, Math.min(280, spaceBelow - 58)) + 'px';
            }
        }

        function updateActiveRowHighlight() {
            const rows = listEl.querySelectorAll('.ppn-ss-option');
            rows.forEach(function (row, idx) {
                const active = idx === activeIndex;
                row.classList.toggle('is-active', active);
                if (active) {
                    row.scrollIntoView({ block: 'nearest' });
                }
            });
        }

        function selectOption(optionObj) {
            if (!optionObj || optionObj.disabled) return;
            const prev = getNativeValue();
            setNativeValue(optionObj.value);
            syncTrigger();
            close(true);
            if (prev !== optionObj.value) {
                selectEl.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }

        function renderOptionsList() {
            while (listEl.firstChild) listEl.removeChild(listEl.firstChild);

            const rawQuery = searchInput.value.trim().toLowerCase();
            const tokens = rawQuery ? rawQuery.split(/\s+/).filter(Boolean) : [];
            const currentVal = getNativeValue();

            const matches = cachedOptions.filter(function (opt) {
                if (opt.disabled) return false;
                if (!tokens.length) return true;
                for (let i = 0; i < tokens.length; i++) {
                    if (opt.searchText.indexOf(tokens[i]) === -1) {
                        return false;
                    }
                }
                return true;
            });

            if (!matches.length) {
                renderedMatches = [];
                activeIndex = -1;
                const empty = document.createElement('div');
                empty.className = 'ppn-ss-empty';
                empty.textContent = 'No matching contacts found';
                listEl.appendChild(empty);
                return;
            }

            renderedMatches = matches.slice(0, MAX_RENDERED_OPTIONS);
            activeIndex = -1;

            renderedMatches.forEach(function (opt, idx) {
                const isSelected = opt.value === currentVal;
                if (isSelected && activeIndex === -1) {
                    activeIndex = idx;
                }

                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'ppn-ss-option' + (isSelected ? ' is-selected' : '');
                btn.setAttribute('role', 'option');
                btn.setAttribute('aria-selected', isSelected ? 'true' : 'false');
                btn.textContent = opt.label;

                btn.addEventListener('mouseenter', function () {
                    activeIndex = idx;
                    updateActiveRowHighlight();
                });

                btn.addEventListener('click', function (event) {
                    event.preventDefault();
                    event.stopPropagation();
                    selectOption(opt);
                });

                listEl.appendChild(btn);
            });

            if (activeIndex === -1 && renderedMatches.length > 0) {
                activeIndex = 0;
            }
            updateActiveRowHighlight();

            if (matches.length > MAX_RENDERED_OPTIONS) {
                const more = document.createElement('div');
                more.className = 'ppn-ss-more';
                more.textContent = 'Showing ' + MAX_RENDERED_OPTIONS + ' of ' + matches.length + ' matches — type to narrow results';
                listEl.appendChild(more);
            }
        }

        function open() {
            if (isOpen || selectEl.disabled) return;
            closeActiveInstance(false);

            rebuildCache();
            isOpen = true;
            activeInstance = instanceApi;

            const host = selectEl.closest('.modal') || document.body;
            if (menu.parentNode !== host) {
                host.appendChild(menu);
            }

            menu.hidden = false;
            triggerBtn.setAttribute('aria-expanded', 'true');
            triggerBtn.classList.add('is-open');

            searchInput.value = '';
            renderOptionsList();
            positionMenu();

            setTimeout(function () {
                if (isOpen) {
                    searchInput.focus();
                }
            }, 0);
        }

        function close(restoreFocus) {
            if (!isOpen) return;
            isOpen = false;
            if (activeInstance === instanceApi) {
                activeInstance = null;
            }
            menu.hidden = true;
            triggerBtn.setAttribute('aria-expanded', 'false');
            triggerBtn.classList.remove('is-open');

            if (restoreFocus && document.body.contains(triggerBtn)) {
                triggerBtn.focus();
            }
        }

        if (nativeDescriptor && nativeDescriptor.get && nativeDescriptor.set) {
            Object.defineProperty(selectEl, 'value', {
                configurable: true,
                get: function () {
                    return nativeDescriptor.get.call(this);
                },
                set: function (val) {
                    nativeDescriptor.set.call(this, val);
                    syncTrigger();
                },
            });
        }

        triggerBtn.addEventListener('click', function (event) {
            event.preventDefault();
            if (isOpen) {
                close(false);
            } else {
                open();
            }
        });

        triggerBtn.addEventListener('keydown', function (event) {
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp' || event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                open();
            }
        });

        clearBtn.addEventListener('click', function (event) {
            event.preventDefault();
            event.stopPropagation();
            if (!hasEnabledEmptyOption()) return;
            const prev = getNativeValue();
            setNativeValue('');
            syncTrigger();
            if (prev !== '') {
                selectEl.dispatchEvent(new Event('change', { bubbles: true }));
            }
            triggerBtn.focus();
        });

        searchInput.addEventListener('input', function () {
            renderOptionsList();
            positionMenu();
        });

        searchInput.addEventListener('keydown', function (event) {
            if (event.key === 'ArrowDown') {
                event.preventDefault();
                if (renderedMatches.length > 0) {
                    activeIndex = (activeIndex + 1) % renderedMatches.length;
                    updateActiveRowHighlight();
                }
            } else if (event.key === 'ArrowUp') {
                event.preventDefault();
                if (renderedMatches.length > 0) {
                    activeIndex = activeIndex <= 0 ? renderedMatches.length - 1 : activeIndex - 1;
                    updateActiveRowHighlight();
                }
            } else if (event.key === 'Enter') {
                event.preventDefault();
                if (activeIndex >= 0 && renderedMatches[activeIndex]) {
                    selectOption(renderedMatches[activeIndex]);
                }
            } else if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                close(true);
            } else if (event.key === 'Tab') {
                close(false);
            }
        });

        selectEl.addEventListener('change', syncTrigger);
        selectEl.addEventListener('focus', function () {
            triggerBtn.focus();
        });

        if (selectEl.form) {
            selectEl.form.addEventListener('reset', function () {
                setTimeout(function () {
                    rebuildCache();
                    syncTrigger();
                }, 0);
            });
        }

        const parentModal = selectEl.closest('.modal');
        if (parentModal) {
            parentModal.addEventListener('hide.bs.modal', function () {
                close(false);
            });
        }

        const observer = new MutationObserver(function () {
            rebuildCache();
            syncTrigger();
            if (isOpen) {
                renderOptionsList();
                positionMenu();
            }
        });
        observer.observe(selectEl, {
            childList: true,
            subtree: true,
            characterData: true,
            attributes: true,
            attributeFilter: ['disabled', 'selected', 'value', 'data-search-text'],
        });

        const instanceApi = {
            refresh: function () {
                rebuildCache();
                syncTrigger();
                if (isOpen) {
                    renderOptionsList();
                    positionMenu();
                }
            },
            open: open,
            close: close,
            containsTarget: function (target) {
                return wrap.contains(target) || menu.contains(target);
            },
            reposition: positionMenu,
        };

        instances.set(selectEl, instanceApi);
        rebuildCache();
        syncTrigger();

        return instanceApi;
    }

    function init(root) {
        const scope = root && typeof root.querySelectorAll === 'function' ? root : document;
        scope.querySelectorAll('select[data-searchable-select]').forEach(function (selectEl) {
            enhance(selectEl);
        });
    }

    function refresh(selectEl) {
        if (!selectEl) return;
        const inst = instances.get(selectEl);
        if (inst) {
            inst.refresh();
        } else if (selectEl.hasAttribute('data-searchable-select')) {
            enhance(selectEl);
        }
    }

    document.addEventListener('mousedown', function (event) {
        if (activeInstance && !activeInstance.containsTarget(event.target)) {
            activeInstance.close(false);
        }
    });

    window.addEventListener('resize', function () {
        if (activeInstance) {
            activeInstance.reposition();
        }
    });

    window.addEventListener('scroll', function (event) {
        if (!activeInstance) return;
        const target = event.target;
        if (target && activeInstance.containsTarget(target)) {
            return;
        }
        activeInstance.reposition();
    }, true);

    document.addEventListener('DOMContentLoaded', function () {
        init(document);
    });

    window.PPNSearchableSelect = {
        init: init,
        enhance: enhance,
        refresh: refresh,
    };
})();
