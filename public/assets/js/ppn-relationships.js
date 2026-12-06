/* ========================================================================
   Private Personal Network - Relationships & Custom Types API Integration
   ======================================================================== */

document.addEventListener('DOMContentLoaded', function () {
    const relModalEl = document.getElementById('relationshipModal');
    const relFormEl = document.getElementById('relationshipModalForm');
    const relErrorEl = document.getElementById('relationship-modal-error');
    const relContactASelect = document.getElementById('rel-contact-a');
    const relContactBSelect = document.getElementById('rel-contact-b');
    const relTypeSelect = document.getElementById('rel-type');
    const relCustomForwardInput = document.getElementById('rel-custom-forward');
    const relCustomReciprocalInput = document.getElementById('rel-custom-reciprocal');
    const relNotesInput = document.getElementById('rel-notes');

    const typeModalEl = document.getElementById('relationshipTypeModal');
    const typeFormEl = document.getElementById('relationshipTypeModalForm');
    const typeErrorEl = document.getElementById('relationship-type-modal-error');
    const customTypesSection = document.getElementById('custom-relationship-types-section');
    const customTypesCount = document.getElementById('custom-relationship-types-count');
    const customTypesList = document.getElementById('custom-relationship-types-list');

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
        const marginClass = el.id === 'network-page-alert'
            ? 'mb-4 '
            : (el.id === 'relationship-modal-error' ? 'mt-3 mb-0 ' : 'mb-3 ');
        el.className = 'alert ' + marginClass + (type === 'danger' ? 'alert-danger' : 'alert-success');
        el.textContent = message;
        el.classList.remove('d-none');
    }

    function hideAlert(el) {
        if (!el) return;
        el.textContent = '';
        el.classList.add('d-none');
    }

    // -----------------------------------------------------------------
    // 1. Live Options Cache (Owner + Contacts + Relationship Types)
    // -----------------------------------------------------------------
    let cachedState = null;
    let cachedPromise = null;

    // Hydrate immediately if embedded on /network
    const embeddedNetworkData = document.getElementById('ppn-network-data');
    if (embeddedNetworkData) {
        try {
            const parsed = JSON.parse(embeddedNetworkData.textContent || '{}');
            if (parsed && (parsed.contacts || parsed.relationship_types)) {
                cachedState = {
                    owner: parsed.owner || { id: 'owner', name: 'Owner' },
                    contacts: Array.isArray(parsed.contacts) ? parsed.contacts : [],
                    relationship_types: Array.isArray(parsed.relationship_types) ? parsed.relationship_types : [],
                };
            }
        } catch (e) {
            cachedState = null;
        }
    }

    async function loadRelationshipOptions(forceRefresh) {
        if (!cachedPromise || forceRefresh) {
            cachedPromise = (async function () {
                const response = await fetch('/api/v1/network/map', {
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json' },
                });
                if (handleAuthRedirect(response.status)) return cachedState;
                const payload = await response.json().catch(function () { return null; });
                if (response.ok && payload && payload.data) {
                    cachedState = {
                        owner: payload.data.owner || { id: 'owner', name: 'Owner' },
                        contacts: Array.isArray(payload.data.contacts) ? payload.data.contacts : [],
                        relationship_types: Array.isArray(payload.data.relationship_types) ? payload.data.relationship_types : [],
                    };
                }
                return cachedState;
            })();
        }
        return cachedPromise;
    }

    function populatePeopleSelect(selectEl, ownerMeta, contacts, preferredValue) {
        if (!selectEl) return;
        const previousValue = preferredValue !== undefined && preferredValue !== null && preferredValue !== ''
            ? String(preferredValue)
            : selectEl.value;

        while (selectEl.firstChild) selectEl.removeChild(selectEl.firstChild);

        const placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.textContent = contacts.length ? 'Select person...' : 'Add a contact first...';
        placeholder.disabled = true;
        selectEl.appendChild(placeholder);

        const ownerOpt = document.createElement('option');
        ownerOpt.value = 'owner';
        ownerOpt.textContent = 'You (' + (ownerMeta && ownerMeta.name ? ownerMeta.name : 'Owner') + ')';
        selectEl.appendChild(ownerOpt);

        contacts.forEach(function (contact) {
            const opt = document.createElement('option');
            opt.value = String(contact.id);
            opt.textContent = contact.circle
                ? contact.name + ' (' + contact.circle + ')'
                : contact.name;
            opt.dataset.searchText = [contact.name, contact.circle, contact.role].filter(Boolean).join(' ');
            selectEl.appendChild(opt);
        });

        const hasMatch = previousValue && Array.from(selectEl.options).some(function (o) {
            return o.value === previousValue;
        });

        if (hasMatch) {
            selectEl.value = previousValue;
        } else {
            placeholder.selected = true;
        }

        if (window.PPNSearchableSelect) {
            window.PPNSearchableSelect.refresh(selectEl);
        }
    }

    function populateTypeSelect(selectEl, types, preferredValue) {
        if (!selectEl) return;
        const previousValue = preferredValue !== undefined && preferredValue !== null && preferredValue !== ''
            ? String(preferredValue)
            : selectEl.value;

        while (selectEl.firstChild) selectEl.removeChild(selectEl.firstChild);

        const categoryOrder = ['Family', 'Professional', 'Social', 'Custom'];
        const grouped = {};
        categoryOrder.forEach(function (cat) { grouped[cat] = []; });

        (types || []).forEach(function (t) {
            const cat = grouped[t.category] ? t.category : 'Custom';
            grouped[cat].push(t);
        });

        categoryOrder.forEach(function (cat) {
            if (!grouped[cat].length) return;
            const groupEl = document.createElement('optgroup');
            groupEl.label = cat;

            grouped[cat].forEach(function (t) {
                const opt = document.createElement('option');
                opt.value = t.forward_label;
                opt.textContent = t.forward_label;
                opt.setAttribute('data-type-id', String(t.id));
                opt.setAttribute('data-reciprocal', t.reciprocal_label);
                opt.setAttribute('data-category', t.category);
                groupEl.appendChild(opt);
            });

            selectEl.appendChild(groupEl);
        });

        const customOpt = document.createElement('option');
        customOpt.value = '__custom__';
        customOpt.textContent = 'Custom Relationship Label…';
        selectEl.appendChild(customOpt);

        const hasMatch = previousValue && Array.from(selectEl.options).some(function (o) {
            return o.value === previousValue;
        });

        if (hasMatch) {
            selectEl.value = previousValue;
        } else if (Array.from(selectEl.options).some(function (o) { return o.value === 'Sibling'; })) {
            selectEl.value = 'Sibling';
        } else if (selectEl.options.length > 0) {
            selectEl.selectedIndex = 0;
        }
    }

    function applyPendingRelationshipDefaults(state, pendingFields) {
        if (!relFormEl || !state) return;

        const contacts = state.contacts || [];
        const firstContactId = contacts.length ? String(contacts[0].id) : '';
        const secondContactId = contacts.length > 1 ? String(contacts[1].id) : '';

        let targetA = pendingFields && pendingFields.contact_a_id !== undefined && pendingFields.contact_a_id !== null
            ? String(pendingFields.contact_a_id)
            : '';
        let targetB = pendingFields && pendingFields.contact_b_id !== undefined && pendingFields.contact_b_id !== null
            ? String(pendingFields.contact_b_id)
            : '';

        if (!targetA) {
            targetA = contacts.length ? 'owner' : '';
        }
        if (!targetB) {
            if (targetA === 'owner') {
                targetB = firstContactId;
            } else {
                targetB = firstContactId && firstContactId !== targetA
                    ? firstContactId
                    : (secondContactId || 'owner');
            }
        }

        populatePeopleSelect(relContactASelect, state.owner, contacts, targetA);
        populatePeopleSelect(relContactBSelect, state.owner, contacts, targetB);

        const preferredType = pendingFields && pendingFields.relationship_type
            ? String(pendingFields.relationship_type)
            : null;
        populateTypeSelect(relTypeSelect, state.relationship_types, preferredType);

        const idInput = relFormEl.querySelector('input[name="relationship_id"]');
        if (idInput) {
            idInput.value = pendingFields && pendingFields.relationship_id ? String(pendingFields.relationship_id) : '';
        }
        if (relCustomForwardInput) {
            relCustomForwardInput.value = pendingFields && pendingFields.custom_forward_label ? String(pendingFields.custom_forward_label) : '';
        }
        if (relCustomReciprocalInput) {
            relCustomReciprocalInput.value = pendingFields && pendingFields.custom_reciprocal_label ? String(pendingFields.custom_reciprocal_label) : '';
        }
        if (relNotesInput) {
            relNotesInput.value = pendingFields && pendingFields.notes ? String(pendingFields.notes) : '';
        }

        if (typeof window.ppnUpdateRelationshipPreview === 'function') {
            window.ppnUpdateRelationshipPreview();
        }
    }

    function renderCustomTypesList(types) {
        if (!customTypesSection || !customTypesList) return;
        const customTypes = (types || []).filter(function (t) { return !t.is_system; });

        if (customTypesCount) customTypesCount.textContent = String(customTypes.length);
        while (customTypesList.firstChild) customTypesList.removeChild(customTypesList.firstChild);

        if (!customTypes.length) {
            customTypesSection.hidden = true;
            return;
        }

        customTypesSection.hidden = false;

        customTypes.forEach(function (t) {
            const row = document.createElement('div');
            row.className = 'border rounded-3 p-2 px-3 d-flex align-items-center justify-content-between gap-2';

            const info = document.createElement('div');
            info.className = 'min-w-0';
            const title = document.createElement('div');
            title.className = 'fw-semibold small text-main text-truncate';
            title.textContent = t.forward_label + ' ↔ ' + t.reciprocal_label;
            const sub = document.createElement('div');
            sub.className = 'text-muted-green small';
            sub.textContent = t.category;
            info.appendChild(title);
            info.appendChild(sub);

            const actions = document.createElement('div');
            actions.className = 'd-flex align-items-center gap-1 flex-shrink-0';

            const editBtn = document.createElement('button');
            editBtn.type = 'button';
            editBtn.className = 'table-btn-action';
            editBtn.title = 'Edit custom type';
            editBtn.setAttribute('aria-label', 'Edit custom type');
            editBtn.addEventListener('click', function () {
                if (!typeFormEl || !typeModalEl) return;
                hideAlert(typeErrorEl);
                const idInput = typeFormEl.querySelector('input[name="type_id"]');
                const catSelect = typeFormEl.querySelector('select[name="category"]');
                const fwdInput = typeFormEl.querySelector('input[name="forward_label"]');
                const recInput = typeFormEl.querySelector('input[name="reciprocal_label"]');
                const titleEl = typeModalEl.querySelector('.modal-title');
                const submitBtn = typeModalEl.querySelector('[data-modal-submit]');

                if (idInput) idInput.value = String(t.id);
                if (catSelect) catSelect.value = t.category || 'Custom';
                if (fwdInput) fwdInput.value = t.forward_label || '';
                if (recInput) recInput.value = t.reciprocal_label || '';
                if (titleEl) titleEl.textContent = typeModalEl.getAttribute('data-edit-title') || 'Edit Relationship Type';
                if (submitBtn) {
                    while (submitBtn.firstChild) submitBtn.removeChild(submitBtn.firstChild);
                    const ic = document.createElement('i');
                    ic.className = 'bi bi-check-lg';
                    submitBtn.appendChild(ic);
                    submitBtn.appendChild(document.createTextNode(' ' + (typeModalEl.getAttribute('data-edit-submit') || 'Update Relationship Type')));
                }
                if (fwdInput) fwdInput.focus();
            });
            const editIcon = document.createElement('i');
            editIcon.className = 'bi bi-pencil';
            editBtn.appendChild(editIcon);

            const delBtn = document.createElement('button');
            delBtn.type = 'button';
            delBtn.className = 'table-btn-action delete';
            delBtn.title = 'Delete custom type';
            delBtn.setAttribute('aria-label', 'Delete custom type');
            delBtn.setAttribute('data-confirm-delete', 'true');
            delBtn.setAttribute('data-confirm-action', '#');
            delBtn.setAttribute('data-api-delete-url', '/api/v1/relationship-types/' + t.id);
            delBtn.setAttribute('data-api-delete-kind', 'relationship_type');
            delBtn.setAttribute('data-confirm-title', 'Delete Relationship Type');
            delBtn.setAttribute(
                'data-confirm-message',
                'Delete custom relationship type "' + t.forward_label + ' / ' + t.reciprocal_label + '"? Existing relationships will keep their labels.'
            );
            delBtn.addEventListener('click', function () {
                if (typeModalEl && typeof bootstrap !== 'undefined') {
                    const inst = bootstrap.Modal.getInstance(typeModalEl);
                    if (inst) inst.hide();
                }
            });
            const delIcon = document.createElement('i');
            delIcon.className = 'bi bi-trash';
            delBtn.appendChild(delIcon);

            actions.appendChild(editBtn);
            actions.appendChild(delBtn);
            row.appendChild(info);
            row.appendChild(actions);
            customTypesList.appendChild(row);
        });
    }

    if (cachedState) {
        applyPendingRelationshipDefaults(cachedState, null);
        renderCustomTypesList(cachedState.relationship_types);
    }

    // -----------------------------------------------------------------
    // 2. Modal Launch Tracking & Fresh Options Sync
    // -----------------------------------------------------------------
    let pendingRelFields = null;

    document.addEventListener('click', function (event) {
        const relTrigger = event.target.closest('[data-open-modal="#relationshipModal"]');
        if (relTrigger) {
            hideAlert(relErrorEl);
            const raw = relTrigger.getAttribute('data-fields');
            pendingRelFields = null;
            if (raw) {
                try {
                    pendingRelFields = JSON.parse(raw);
                } catch (e) {
                    pendingRelFields = null;
                }
            }

            if (cachedState) {
                applyPendingRelationshipDefaults(cachedState, pendingRelFields);
            }

            loadRelationshipOptions(true).then(function (state) {
                if (state) {
                    applyPendingRelationshipDefaults(state, pendingRelFields);
                }
            });
            return;
        }

        const typeTrigger = event.target.closest('[data-open-modal="#relationshipTypeModal"]');
        if (typeTrigger) {
            hideAlert(typeErrorEl);
            if (cachedState) {
                renderCustomTypesList(cachedState.relationship_types);
            }
            loadRelationshipOptions(true).then(function (state) {
                if (state) {
                    renderCustomTypesList(state.relationship_types);
                }
            });
        }
    });

    if (relModalEl) {
        relModalEl.addEventListener('shown.bs.modal', function () {
            if (cachedState) {
                applyPendingRelationshipDefaults(cachedState, pendingRelFields);
            }
        });
    }

    // -----------------------------------------------------------------
    // 3. Relationship Modal Submit (Create / Update)
    // -----------------------------------------------------------------
    if (relModalEl && relFormEl) {
        const submitBtn = document.getElementById('relationship-modal-submit') || relFormEl.querySelector('[data-modal-submit]');
        let isSubmitting = false;

        relFormEl.addEventListener('submit', async function (event) {
            event.preventDefault();
            if (isSubmitting) return;
            hideAlert(relErrorEl);

            const idInput = relFormEl.querySelector('input[name="relationship_id"]');
            const relId = idInput ? idInput.value.trim() : '';
            const isEdit = relId !== '';

            const fromVal = relContactASelect ? relContactASelect.value.trim() : '';
            const toVal = relContactBSelect ? relContactBSelect.value.trim() : '';
            const typeVal = relTypeSelect ? relTypeSelect.value.trim() : '';
            const selectedOption = relTypeSelect && relTypeSelect.selectedIndex >= 0
                ? relTypeSelect.options[relTypeSelect.selectedIndex]
                : null;
            const typeIdAttr = selectedOption ? selectedOption.getAttribute('data-type-id') : null;

            if (!fromVal || !toVal) {
                showAlert(relErrorEl, 'Please select both people for this relationship.', 'danger');
                return;
            }

            if (fromVal === toVal) {
                showAlert(relErrorEl, 'Select two different people to create a relationship link.', 'danger');
                return;
            }

            const body = {
                from: fromVal === 'owner' ? 'owner' : Number(fromVal),
                to: toVal === 'owner' ? 'owner' : Number(toVal),
                note: relNotesInput ? relNotesInput.value.trim() : '',
            };

            if (typeVal === '__custom__') {
                const fwd = relCustomForwardInput ? relCustomForwardInput.value.trim() : '';
                const rec = relCustomReciprocalInput ? relCustomReciprocalInput.value.trim() : '';
                if (!fwd) {
                    showAlert(relErrorEl, 'Please enter a forward label for this custom relationship.', 'danger');
                    if (relCustomForwardInput) relCustomForwardInput.focus();
                    return;
                }
                body.relationship_type = '__custom__';
                body.category = 'Custom';
                body.label = fwd;
                body.reciprocal = rec || fwd;
            } else {
                if (!typeVal) {
                    showAlert(relErrorEl, 'Please choose a relationship type.', 'danger');
                    return;
                }
                body.relationship_type = typeVal;
                if (typeIdAttr) {
                    body.relationship_type_id = Number(typeIdAttr);
                }
            }

            isSubmitting = true;
            let originalNodes = null;
            if (submitBtn) {
                originalNodes = Array.from(submitBtn.childNodes);
                submitBtn.disabled = true;
                submitBtn.textContent = isEdit ? 'Updating...' : 'Saving...';
            }

            try {
                const url = isEdit
                    ? '/api/v1/relationships/' + encodeURIComponent(relId)
                    : '/api/v1/relationships';

                const response = await fetch(url, {
                    method: isEdit ? 'PUT' : 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify(body),
                });

                if (handleAuthRedirect(response.status)) return;

                const payload = await response.json().catch(function () { return null; });
                if (!response.ok) {
                    showAlert(relErrorEl, extractApiError(payload, 'Unable to save relationship.'), 'danger');
                    return;
                }

                pendingRelFields = null;
                if (typeof bootstrap !== 'undefined') {
                    bootstrap.Modal.getOrCreateInstance(relModalEl).hide();
                }

                const pageAlert = document.getElementById('network-page-alert');
                if (pageAlert) {
                    showAlert(
                        pageAlert,
                        (payload && payload.message) || (isEdit ? 'Relationship updated successfully.' : 'Relationship linked successfully.'),
                        'success'
                    );
                }

                document.dispatchEvent(new CustomEvent('ppn:relationships-updated', { detail: payload ? payload.data : null }));
            } catch (err) {
                showAlert(relErrorEl, 'Network error while saving relationship.', 'danger');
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
        });
    }

    // -----------------------------------------------------------------
    // 4. Custom Relationship Type Modal Submit (Create / Update)
    // -----------------------------------------------------------------
    if (typeModalEl && typeFormEl) {
        const submitBtn = document.getElementById('relationship-type-modal-submit') || typeFormEl.querySelector('[data-modal-submit]');
        let isSubmitting = false;

        typeFormEl.addEventListener('submit', async function (event) {
            event.preventDefault();
            if (isSubmitting) return;
            hideAlert(typeErrorEl);

            const idInput = typeFormEl.querySelector('input[name="type_id"]');
            const typeId = idInput ? idInput.value.trim() : '';
            const isEdit = typeId !== '';

            const catSelect = typeFormEl.querySelector('select[name="category"]');
            const fwdInput = typeFormEl.querySelector('input[name="forward_label"]');
            const recInput = typeFormEl.querySelector('input[name="reciprocal_label"]');

            const fwd = fwdInput ? fwdInput.value.trim() : '';
            const rec = recInput ? recInput.value.trim() : '';
            const cat = catSelect ? catSelect.value : 'Custom';

            if (!fwd) {
                showAlert(typeErrorEl, 'Please enter a forward label.', 'danger');
                if (fwdInput) fwdInput.focus();
                return;
            }
            if (!rec) {
                showAlert(typeErrorEl, 'Please enter a reciprocal label.', 'danger');
                if (recInput) recInput.focus();
                return;
            }

            isSubmitting = true;
            let originalNodes = null;
            if (submitBtn) {
                originalNodes = Array.from(submitBtn.childNodes);
                submitBtn.disabled = true;
                submitBtn.textContent = isEdit ? 'Updating...' : 'Saving...';
            }

            try {
                const url = isEdit
                    ? '/api/v1/relationship-types/' + encodeURIComponent(typeId)
                    : '/api/v1/relationship-types';

                const response = await fetch(url, {
                    method: isEdit ? 'PUT' : 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({
                        category: cat,
                        forward_label: fwd,
                        reciprocal_label: rec,
                    }),
                });

                if (handleAuthRedirect(response.status)) return;

                const payload = await response.json().catch(function () { return null; });
                if (!response.ok) {
                    showAlert(typeErrorEl, extractApiError(payload, 'Unable to save relationship type.'), 'danger');
                    return;
                }

                typeFormEl.reset();
                if (idInput) idInput.value = '';

                if (typeof bootstrap !== 'undefined') {
                    bootstrap.Modal.getOrCreateInstance(typeModalEl).hide();
                }

                const pageAlert = document.getElementById('network-page-alert');
                if (pageAlert) {
                    showAlert(
                        pageAlert,
                        (payload && payload.message) || 'Relationship type saved successfully.',
                        'success'
                    );
                }

                document.dispatchEvent(new CustomEvent('ppn:relationship-types-updated', { detail: payload ? payload.data : null }));
            } catch (err) {
                showAlert(typeErrorEl, 'Network error while saving relationship type.', 'danger');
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
        });
    }

    // Refresh dropdown caches when contacts or custom types change
    document.addEventListener('ppn:contacts-updated', function () {
        loadRelationshipOptions(true).then(function (state) {
            if (state && relModalEl && relModalEl.classList.contains('show')) {
                applyPendingRelationshipDefaults(state, pendingRelFields);
            }
        });
    });

    document.addEventListener('ppn:relationship-types-updated', function () {
        loadRelationshipOptions(true).then(function (state) {
            if (state) {
                renderCustomTypesList(state.relationship_types);
                if (relModalEl && relModalEl.classList.contains('show')) {
                    applyPendingRelationshipDefaults(state, pendingRelFields);
                }
            }
        });
    });

    loadRelationshipOptions(false);
});
