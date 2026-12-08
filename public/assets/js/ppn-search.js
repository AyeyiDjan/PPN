/* ========================================================================
   Private Personal Network - Full Global Search Results Page
   ======================================================================== */

document.addEventListener('DOMContentLoaded', function () {
    const pageEl = document.getElementById('global-search-page');
    if (!pageEl) return;

    const searchInput = document.getElementById('global-search-page-input');
    const clearBtn = document.getElementById('global-search-page-clear');
    const totalBadgeEl = document.getElementById('search-total-badge');
    const tabsContainer = document.getElementById('search-group-tabs');
    const alertEl = document.getElementById('search-page-alert');
    const resultsContainer = document.getElementById('search-results-container');
    const navbarSearchInput = document.getElementById('main-search');

    const endpoint = pageEl.dataset.searchEndpoint || '/api/v1/search';
    const defaultAvatar = pageEl.dataset.defaultAvatar || '/assets/images/default-avatar.svg';

    const VALID_GROUPS = ['all', 'people', 'interactions', 'circles', 'tags', 'places', 'relationships', 'attributes'];
    let activeGroup = VALID_GROUPS.includes(pageEl.dataset.initialGroup) ? pageEl.dataset.initialGroup : 'all';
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

    function showAlert(message, type) {
        if (!alertEl) return;
        alertEl.className = 'alert mb-4 ' + (type === 'danger' ? 'alert-danger' : 'alert-success');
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

    function syncUrlState(query) {
        if (!window.history || typeof window.history.replaceState !== 'function') return;
        const params = new URLSearchParams();
        if (query) params.set('q', query);
        if (activeGroup && activeGroup !== 'all') params.set('group', activeGroup);
        const qStr = params.toString();
        const nextUrl = window.location.pathname + (qStr ? '?' + qStr : '');
        const currentUrl = window.location.pathname + window.location.search;
        if (nextUrl !== currentUrl) {
            window.history.replaceState(null, '', nextUrl);
        }
    }

    function updateGroupTabs(counts, total) {
        if (!tabsContainer) return;
        tabsContainer.querySelectorAll('[data-search-group]').forEach(function (btn) {
            const key = btn.getAttribute('data-search-group');
            const baseLabel = btn.getAttribute('data-group-label') || key;
            const isActive = key === activeGroup;
            btn.classList.toggle('active', isActive);
            btn.setAttribute('aria-pressed', isActive ? 'true' : 'false');

            const count = key === 'all'
                ? (typeof total === 'number' ? total : null)
                : (counts && typeof counts[key] === 'number' ? counts[key] : null);

            const labelSpan = btn.querySelector('span');
            if (labelSpan) {
                labelSpan.textContent = count !== null ? baseLabel + ' (' + count + ')' : baseLabel;
            }
        });
    }

    function createActionLink(href, iconClass, title, labelText, external) {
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
        if (labelText) {
            a.appendChild(document.createTextNode(' ' + labelText));
        }
        return a;
    }

    function createSection(titleText, count, viewAllHref, viewAllLabel, bodyNode) {
        const card = document.createElement('div');
        card.className = 'card border-light shadow-sm';

        const cardBody = document.createElement('div');
        cardBody.className = 'card-body p-4';

        const header = document.createElement('div');
        header.className = 'ppn-search-section-header';

        const titleWrap = document.createElement('div');
        titleWrap.className = 'd-flex align-items-center gap-2';

        const h5 = document.createElement('h5');
        h5.className = 'mb-0';
        h5.textContent = titleText;

        const badge = document.createElement('span');
        badge.className = 'badge-table success';
        badge.textContent = String(count);

        titleWrap.appendChild(h5);
        titleWrap.appendChild(badge);
        header.appendChild(titleWrap);

        if (viewAllHref && viewAllLabel) {
            const link = document.createElement('a');
            link.href = viewAllHref;
            link.className = 'btn-custom btn-custom-light btn-custom-sm';
            link.textContent = viewAllLabel + ' ';
            const arrow = document.createElement('i');
            arrow.className = 'bi bi-arrow-right';
            link.appendChild(arrow);
            header.appendChild(link);
        }

        cardBody.appendChild(header);
        cardBody.appendChild(bodyNode);
        card.appendChild(cardBody);
        return card;
    }

    function buildPeopleSection(people, count, query) {
        const grid = document.createElement('div');
        grid.className = 'row g-3';

        people.forEach(function (person) {
            const col = document.createElement('div');
            col.className = 'col-md-6';

            const box = document.createElement('div');
            box.className = 'ppn-search-result-card h-100 d-flex flex-column justify-content-between gap-2';

            const top = document.createElement('div');
            top.className = 'd-flex align-items-start gap-3';

            const img = document.createElement('img');
            img.src = person.photo_url || defaultAvatar;
            img.alt = person.full_name || 'Contact';
            img.className = 'rounded-circle flex-shrink-0 object-fit-cover border';
            img.style.width = '46px';
            img.style.height = '46px';
            img.onerror = function () { img.src = defaultAvatar; };

            const info = document.createElement('div');
            info.className = 'min-w-0 flex-grow-1';

            const nameEl = document.createElement('div');
            nameEl.className = 'fw-bold text-main text-truncate';
            nameEl.textContent = person.nickname
                ? person.full_name + ' (' + person.nickname + ')'
                : person.full_name;
            info.appendChild(nameEl);

            const roleParts = [person.job_title, person.company].filter(Boolean);
            if (roleParts.length) {
                const roleEl = document.createElement('div');
                roleEl.className = 'text-muted-green small text-truncate';
                roleEl.textContent = roleParts.join(' \u00B7 ');
                info.appendChild(roleEl);
            }

            if (person.location) {
                const locEl = document.createElement('div');
                locEl.className = 'text-muted-green small text-truncate';
                locEl.textContent = person.location;
                info.appendChild(locEl);
            }

            top.appendChild(img);
            top.appendChild(info);
            box.appendChild(top);

            if ((person.circles && person.circles.length) || (person.tags && person.tags.length)) {
                const badges = document.createElement('div');
                badges.className = 'd-flex flex-wrap gap-1';

                (person.circles || []).forEach(function (c) {
                    const pill = document.createElement('span');
                    pill.className = 'badge-table d-inline-flex align-items-center gap-1';
                    const dot = document.createElement('span');
                    dot.className = 'legend-dot';
                    dot.style.backgroundColor = c.color || '#072F1F';
                    const txt = document.createElement('span');
                    txt.textContent = c.name;
                    pill.appendChild(dot);
                    pill.appendChild(txt);
                    badges.appendChild(pill);
                });

                (person.tags || []).forEach(function (t) {
                    const colorHex = (t.color || '#072F1F').toUpperCase();
                    const pill = document.createElement('span');
                    pill.className = 'badge-table';
                    pill.style.backgroundColor = colorHex;
                    pill.style.color = getContrastTextColor(colorHex);
                    pill.textContent = t.name;
                    badges.appendChild(pill);
                });

                box.appendChild(badges);
            }

            const footer = document.createElement('div');
            footer.className = 'd-flex flex-wrap align-items-center justify-content-between gap-2 pt-2 border-top';

            const qaWrap = document.createElement('div');
            qaWrap.className = 'd-flex align-items-center gap-1';
            const qa = person.quick_actions || {};
            if (qa.tel) qaWrap.appendChild(createActionLink(qa.tel, 'bi-telephone', 'Call', '', false));
            if (qa.whatsapp) qaWrap.appendChild(createActionLink(qa.whatsapp, 'bi-whatsapp', 'WhatsApp', '', true));
            if (qa.mailto) qaWrap.appendChild(createActionLink(qa.mailto, 'bi-envelope', 'Email', '', false));
            if (qa.maps) qaWrap.appendChild(createActionLink(qa.maps, 'bi-geo-alt', 'Map', '', true));

            const btnWrap = document.createElement('div');
            btnWrap.className = 'd-flex align-items-center gap-1 ms-auto';
            btnWrap.appendChild(createActionLink(person.url || '/contacts', 'bi-person', 'View in Contacts', 'View', false));

            const editBtn = document.createElement('button');
            editBtn.type = 'button';
            editBtn.className = 'btn-custom btn-custom-light btn-custom-sm';
            editBtn.setAttribute('data-edit-contact-id', String(person.id));
            const editIcon = document.createElement('i');
            editIcon.className = 'bi bi-pencil';
            editBtn.appendChild(editIcon);
            editBtn.appendChild(document.createTextNode(' Edit'));
            btnWrap.appendChild(editBtn);

            footer.appendChild(qaWrap);
            footer.appendChild(btnWrap);
            box.appendChild(footer);

            col.appendChild(box);
            grid.appendChild(col);
        });

        const viewHref = query ? '/contacts?q=' + encodeURIComponent(query) : '/contacts';
        return createSection('People', count, viewHref, 'Open Contacts', grid);
    }

    function buildInteractionsSection(items, count, query) {
        const stack = document.createElement('div');
        stack.className = 'd-flex flex-column gap-2';

        items.forEach(function (item) {
            const box = document.createElement('div');
            box.className = 'ppn-search-result-card';

            const top = document.createElement('div');
            top.className = 'd-flex flex-wrap align-items-center justify-content-between gap-2 mb-1';

            const left = document.createElement('div');
            left.className = 'd-flex flex-wrap align-items-center gap-2';

            const typeBadge = document.createElement('span');
            typeBadge.className = 'badge-table';
            typeBadge.textContent = item.type || 'Interaction';

            const summaryEl = document.createElement('strong');
            summaryEl.className = 'text-main';
            summaryEl.textContent = item.summary || item.type || 'Interaction';

            left.appendChild(typeBadge);
            left.appendChild(summaryEl);

            const right = document.createElement('div');
            right.className = 'd-flex align-items-center gap-2';

            if (item.occurred_at_label) {
                const dateSpan = document.createElement('span');
                dateSpan.className = 'text-muted-green small';
                dateSpan.textContent = item.occurred_at_label;
                right.appendChild(dateSpan);
            }

            right.appendChild(createActionLink(item.url || '/interactions', 'bi-journal-text', 'View in Interaction Log', 'View', false));

            top.appendChild(left);
            top.appendChild(right);
            box.appendChild(top);

            if (item.contact && item.contact.full_name) {
                const whoEl = document.createElement('div');
                whoEl.className = 'small fw-semibold text-forest mb-1';
                whoEl.textContent = 'With ' + item.contact.full_name;
                box.appendChild(whoEl);
            }

            if (item.notes) {
                const notesEl = document.createElement('p');
                notesEl.className = 'text-muted-green small mb-1';
                notesEl.textContent = item.notes;
                box.appendChild(notesEl);
            }

            if (item.followup_date) {
                const fuEl = document.createElement('div');
                fuEl.className = 'small text-muted-green';
                fuEl.textContent = 'Follow-up: ' + item.followup_date + (item.followup_note ? ' — ' + item.followup_note : '');
                box.appendChild(fuEl);
            }

            stack.appendChild(box);
        });

        const viewHref = query ? '/interactions?q=' + encodeURIComponent(query) : '/interactions';
        return createSection('Notes & Interactions', count, viewHref, 'Open Interaction Log', stack);
    }

    function buildCirclesSection(circles, count) {
        const grid = document.createElement('div');
        grid.className = 'row g-3';

        circles.forEach(function (circle) {
            const col = document.createElement('div');
            col.className = 'col-md-6';

            const box = document.createElement('div');
            box.className = 'ppn-search-result-card h-100 d-flex align-items-start justify-content-between gap-3';

            const left = document.createElement('div');
            left.className = 'd-flex align-items-start gap-3 min-w-0';

            const swatch = document.createElement('span');
            swatch.className = 'rounded-3 flex-shrink-0 border';
            swatch.style.width = '34px';
            swatch.style.height = '34px';
            swatch.style.backgroundColor = (circle.color || '#072F1F').toUpperCase();

            const info = document.createElement('div');
            info.className = 'min-w-0';

            const titleRow = document.createElement('div');
            titleRow.className = 'd-flex flex-wrap align-items-center gap-2';

            const nameEl = document.createElement('strong');
            nameEl.className = 'text-main';
            nameEl.textContent = circle.name;

            const countBadge = document.createElement('span');
            countBadge.className = 'badge-table';
            countBadge.textContent = circle.contacts_count + ' ' + (circle.contacts_count === 1 ? 'contact' : 'contacts');

            titleRow.appendChild(nameEl);
            titleRow.appendChild(countBadge);

            if (circle.cadence_days) {
                const cadBadge = document.createElement('span');
                cadBadge.className = 'badge-table success';
                cadBadge.textContent = 'Every ' + circle.cadence_days + 'd';
                titleRow.appendChild(cadBadge);
            }

            info.appendChild(titleRow);

            if (circle.description) {
                const descEl = document.createElement('p');
                descEl.className = 'text-muted-green small mb-0 mt-1';
                descEl.textContent = circle.description;
                info.appendChild(descEl);
            }

            left.appendChild(swatch);
            left.appendChild(info);
            box.appendChild(left);
            box.appendChild(createActionLink(circle.url || '/contacts', 'bi-people', 'View contacts in circle', 'Contacts', false));

            col.appendChild(box);
            grid.appendChild(col);
        });

        return createSection('Circles', count, '/circles', 'Manage Circles', grid);
    }

    function buildTagsSection(tags, count) {
        const grid = document.createElement('div');
        grid.className = 'row g-3';

        tags.forEach(function (tag) {
            const col = document.createElement('div');
            col.className = 'col-md-6';

            const box = document.createElement('div');
            box.className = 'ppn-search-result-card h-100 d-flex align-items-start justify-content-between gap-3';

            const left = document.createElement('div');
            left.className = 'min-w-0';

            const top = document.createElement('div');
            top.className = 'd-flex flex-wrap align-items-center gap-2';

            const colorHex = (tag.color || '#072F1F').toUpperCase();
            const badge = document.createElement('span');
            badge.className = 'badge-table';
            badge.style.backgroundColor = colorHex;
            badge.style.color = getContrastTextColor(colorHex);
            badge.textContent = tag.name;

            const countBadge = document.createElement('span');
            countBadge.className = 'badge-table';
            countBadge.textContent = tag.contacts_count + ' ' + (tag.contacts_count === 1 ? 'contact' : 'contacts');

            top.appendChild(badge);
            top.appendChild(countBadge);
            left.appendChild(top);

            if (tag.description) {
                const descEl = document.createElement('p');
                descEl.className = 'text-muted-green small mb-0 mt-1';
                descEl.textContent = tag.description;
                left.appendChild(descEl);
            }

            box.appendChild(left);
            box.appendChild(createActionLink(tag.url || '/contacts', 'bi-people', 'View contacts with tag', 'Contacts', false));

            col.appendChild(box);
            grid.appendChild(col);
        });

        return createSection('Tags', count, '/circles', 'Manage Tags', grid);
    }

    function buildPlacesSection(places, count) {
        const stack = document.createElement('div');
        stack.className = 'd-flex flex-column gap-2';

        places.forEach(function (place) {
            const box = document.createElement('div');
            box.className = 'ppn-search-result-card d-flex flex-wrap align-items-center justify-content-between gap-2';

            const left = document.createElement('div');
            left.className = 'min-w-0';

            const top = document.createElement('div');
            top.className = 'd-flex flex-wrap align-items-center gap-2';

            if (place.label) {
                const labelBadge = document.createElement('span');
                labelBadge.className = 'badge-table';
                labelBadge.textContent = place.label;
                top.appendChild(labelBadge);
            }

            const addrEl = document.createElement('strong');
            addrEl.className = 'text-main';
            addrEl.textContent = place.formatted || [place.city, place.country].filter(Boolean).join(', ') || 'Address';
            top.appendChild(addrEl);
            left.appendChild(top);

            if (place.contact && place.contact.full_name) {
                const whoEl = document.createElement('div');
                whoEl.className = 'text-muted-green small mt-1';
                whoEl.textContent = place.contact.full_name;
                left.appendChild(whoEl);
            }

            const right = document.createElement('div');
            right.className = 'd-flex align-items-center gap-1';
            if (place.map_url) {
                right.appendChild(createActionLink(place.map_url, 'bi-geo-alt', 'Open Map', 'Map', true));
            }
            right.appendChild(createActionLink(place.url || '/contacts', 'bi-people', 'Find contacts at this location', 'Contacts', false));

            box.appendChild(left);
            box.appendChild(right);
            stack.appendChild(box);
        });

        return createSection('Places', count, null, null, stack);
    }

    function buildRelationshipsSection(relationships, count) {
        const stack = document.createElement('div');
        stack.className = 'd-flex flex-column gap-2';

        relationships.forEach(function (rel) {
            const box = document.createElement('div');
            box.className = 'ppn-search-result-card d-flex flex-wrap align-items-center justify-content-between gap-2';

            const left = document.createElement('div');
            left.className = 'min-w-0';

            const top = document.createElement('div');
            top.className = 'd-flex flex-wrap align-items-center gap-2';

            if (rel.category) {
                const catBadge = document.createElement('span');
                catBadge.className = 'badge-table';
                catBadge.textContent = rel.category;
                top.appendChild(catBadge);
            }

            const linkText = document.createElement('strong');
            linkText.className = 'text-main';
            linkText.textContent = (rel.from_name || 'Someone') + ' \u2014 [' + (rel.label || 'Connected') + '] \u2192 ' + (rel.to_name || 'Someone');
            top.appendChild(linkText);
            left.appendChild(top);

            if (rel.note) {
                const noteEl = document.createElement('div');
                noteEl.className = 'text-muted-green small mt-1';
                noteEl.textContent = rel.note;
                left.appendChild(noteEl);
            }

            box.appendChild(left);
            box.appendChild(createActionLink(rel.url || '/network', 'bi-diagram-3', 'Open Network Map', 'Network Map', false));
            stack.appendChild(box);
        });

        return createSection('Relationships', count, '/network', 'Open Network Map', stack);
    }

    function buildAttributesSection(attributes, count) {
        const stack = document.createElement('div');
        stack.className = 'd-flex flex-column gap-2';

        attributes.forEach(function (attr) {
            const box = document.createElement('div');
            box.className = 'ppn-search-result-card d-flex flex-wrap align-items-center justify-content-between gap-2';

            const left = document.createElement('div');
            left.className = 'min-w-0';

            const titleEl = document.createElement('div');
            titleEl.className = 'fw-bold text-main';
            titleEl.textContent = (attr.name || 'Field') + ': ' + (attr.value || '');
            left.appendChild(titleEl);

            if (attr.contact && attr.contact.full_name) {
                const whoEl = document.createElement('div');
                whoEl.className = 'text-muted-green small';
                whoEl.textContent = attr.contact.full_name;
                left.appendChild(whoEl);
            }

            const right = document.createElement('div');
            right.className = 'd-flex align-items-center gap-1';
            right.appendChild(createActionLink(attr.url || '/contacts', 'bi-person', 'View Contact', 'View', false));
            if (attr.contact && attr.contact.id) {
                const editBtn = document.createElement('button');
                editBtn.type = 'button';
                editBtn.className = 'btn-custom btn-custom-light btn-custom-sm';
                editBtn.setAttribute('data-edit-contact-id', String(attr.contact.id));
                const editIcon = document.createElement('i');
                editIcon.className = 'bi bi-pencil';
                editBtn.appendChild(editIcon);
                editBtn.appendChild(document.createTextNode(' Edit'));
                right.appendChild(editBtn);
            }

            box.appendChild(left);
            box.appendChild(right);
            stack.appendChild(box);
        });

        return createSection('Custom Details', count, null, null, stack);
    }

    function renderResults(data) {
        if (!resultsContainer) return;
        while (resultsContainer.firstChild) resultsContainer.removeChild(resultsContainer.firstChild);

        const query = (data && typeof data.query === 'string') ? data.query : '';
        const isEmptyQuery = Boolean(data && data.is_empty_query);
        const total = data && typeof data.total === 'number' ? data.total : 0;
        const counts = (data && data.counts) || {};
        const results = (data && data.results) || {};

        if (totalBadgeEl) {
            totalBadgeEl.textContent = isEmptyQuery
                ? 'Quick Browse'
                : (total + ' ' + (total === 1 ? 'result' : 'results'));
        }

        updateGroupTabs(counts, total);

        const sections = [];
        const people = results.people || [];
        const interactions = results.interactions || [];
        const circles = results.circles || [];
        const tags = results.tags || [];
        const places = results.places || [];
        const relationships = results.relationships || [];
        const attributes = results.attributes || [];

        if ((activeGroup === 'all' || activeGroup === 'people') && people.length) {
            sections.push(buildPeopleSection(people, counts.people || people.length, query));
        }
        if ((activeGroup === 'all' || activeGroup === 'interactions') && interactions.length) {
            sections.push(buildInteractionsSection(interactions, counts.interactions || interactions.length, query));
        }
        if ((activeGroup === 'all' || activeGroup === 'circles') && circles.length) {
            sections.push(buildCirclesSection(circles, counts.circles || circles.length));
        }
        if ((activeGroup === 'all' || activeGroup === 'tags') && tags.length) {
            sections.push(buildTagsSection(tags, counts.tags || tags.length));
        }
        if ((activeGroup === 'all' || activeGroup === 'places') && places.length) {
            sections.push(buildPlacesSection(places, counts.places || places.length));
        }
        if ((activeGroup === 'all' || activeGroup === 'relationships') && relationships.length) {
            sections.push(buildRelationshipsSection(relationships, counts.relationships || relationships.length));
        }
        if ((activeGroup === 'all' || activeGroup === 'attributes') && attributes.length) {
            sections.push(buildAttributesSection(attributes, counts.attributes || attributes.length));
        }

        if (!sections.length) {
            const emptyCard = document.createElement('div');
            emptyCard.className = 'card border-light shadow-sm p-5 text-center';
            const title = document.createElement('h5');
            title.className = 'mb-2';
            title.textContent = query ? 'No matching results found' : 'Start typing to search everything';
            const desc = document.createElement('p');
            desc.className = 'text-muted-green mb-0';
            desc.textContent = query
                ? 'Try a different keyword or switch back to the All category.'
                : 'Search across people, notes, interactions, circles, tags, places, relationships, and custom details.';
            emptyCard.appendChild(title);
            emptyCard.appendChild(desc);
            resultsContainer.appendChild(emptyCard);
            return;
        }

        sections.forEach(function (sec) {
            resultsContainer.appendChild(sec);
        });
    }

    async function runSearch() {
        const seq = ++requestSeq;
        hideAlert();

        if (activeAbortController) {
            activeAbortController.abort();
        }
        activeAbortController = typeof AbortController !== 'undefined' ? new AbortController() : null;

        const query = searchInput ? searchInput.value.trim() : '';
        if (clearBtn) {
            clearBtn.hidden = query === '';
        }
        if (navbarSearchInput && navbarSearchInput.value !== query) {
            navbarSearchInput.value = query;
        }
        syncUrlState(query);

        if (resultsContainer) {
            resultsContainer.setAttribute('aria-busy', 'true');
            resultsContainer.classList.add('opacity-50');
        }

        try {
            const params = new URLSearchParams();
            if (query) params.set('q', query);
            params.set('group', activeGroup);
            params.set('limit', '30');

            const response = await fetch(endpoint + '?' + params.toString(), {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' },
                signal: activeAbortController ? activeAbortController.signal : undefined,
            });
            if (seq !== requestSeq) return;
            if (handleAuthRedirect(response.status)) return;

            const payload = await response.json().catch(function () { return null; });
            if (seq !== requestSeq) return;
            if (!response.ok || !payload || !payload.data) {
                showAlert((payload && payload.message) || 'Unable to load search results.', 'danger');
                return;
            }

            renderResults(payload.data);
        } catch (err) {
            if (err && err.name === 'AbortError') return;
            if (seq !== requestSeq) return;
            showAlert('Network error while searching.', 'danger');
        } finally {
            if (seq === requestSeq && resultsContainer) {
                resultsContainer.removeAttribute('aria-busy');
                resultsContainer.classList.remove('opacity-50');
            }
        }
    }

    if (searchInput) {
        searchInput.addEventListener('input', function () {
            if (clearBtn) {
                clearBtn.hidden = searchInput.value.trim() === '';
            }
            if (searchTimer) clearTimeout(searchTimer);
            searchTimer = setTimeout(runSearch, 200);
        });
    }

    if (clearBtn && searchInput) {
        clearBtn.addEventListener('click', function () {
            searchInput.value = '';
            clearBtn.hidden = true;
            runSearch();
            searchInput.focus();
        });
    }

    if (tabsContainer) {
        tabsContainer.addEventListener('click', function (event) {
            const tabBtn = event.target.closest('[data-search-group]');
            if (!tabBtn) return;
            const nextGroup = tabBtn.getAttribute('data-search-group') || 'all';
            if (!VALID_GROUPS.includes(nextGroup) || nextGroup === activeGroup) return;
            activeGroup = nextGroup;
            runSearch();
        });
    }

    ['ppn:contacts-updated', 'ppn:interactions-updated', 'ppn:circles-updated', 'ppn:tags-updated', 'ppn:relationships-updated']
        .forEach(function (evt) {
            document.addEventListener(evt, runSearch);
        });

    runSearch();
});
