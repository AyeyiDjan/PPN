/* ========================================================================
   Private Personal Network - Contacts API Integration
   ======================================================================== */

document.addEventListener('DOMContentLoaded', function () {
    const wizardModalEl = document.getElementById('contactWizardModal');
    const wizardForm = document.getElementById('contact-wizard-form');
    const contactForm = document.getElementById('contact-form');
    const contactsPageEl = document.getElementById('contacts-page');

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
        const marginClass = el.id && el.id.indexOf('wiz-') === 0 ? 'mt-3 mb-0 ' : 'mb-3 ';
        el.className = 'alert ' + marginClass + (type === 'danger' ? 'alert-danger' : 'alert-success');
        el.textContent = message;
        el.classList.remove('d-none');
    }

    function hideAlert(el) {
        if (!el) return;
        el.textContent = '';
        el.classList.add('d-none');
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

    // -----------------------------------------------------------------
    // 1. Live Circles & Tags Loaders (Wizard, Edit Form & Directory Filters)
    // -----------------------------------------------------------------
    async function fetchCircles() {
        const response = await fetch('/api/v1/circles', {
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' },
        });
        if (handleAuthRedirect(response.status)) return [];
        const payload = await response.json().catch(function () { return null; });
        return response.ok && payload && payload.data ? (payload.data.circles || []) : [];
    }

    async function fetchTags() {
        const response = await fetch('/api/v1/tags', {
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' },
        });
        if (handleAuthRedirect(response.status)) return [];
        const payload = await response.json().catch(function () { return null; });
        return response.ok && payload && payload.data ? (payload.data.tags || []) : [];
    }

    function renderWizardCircles(circles, preselectedIds) {
        const grid = document.getElementById('wiz-circles-grid');
        if (!grid) return;

        const checkedIds = preselectedIds
            ? new Set(Array.from(preselectedIds).map(String))
            : new Set(
                Array.from(grid.querySelectorAll('input[name="circle_ids[]"]:checked')).map(function (cb) {
                    return String(cb.value);
                })
            );

        while (grid.firstChild) grid.removeChild(grid.firstChild);

        if (!circles.length) {
            const empty = document.createElement('div');
            empty.className = 'text-muted-green small';
            empty.textContent = 'No circles created yet. You can add circles under Circles & Tags.';
            grid.appendChild(empty);
            return;
        }

        circles.forEach(function (circle) {
            const idStr = String(circle.id);
            const isChecked = checkedIds.has(idStr);

            const label = document.createElement('label');
            label.className = 'ppn-circle-pill' + (isChecked ? ' is-selected' : '');
            label.setAttribute('for', 'wiz-circle-' + idStr);

            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.name = 'circle_ids[]';
            checkbox.value = idStr;
            checkbox.id = 'wiz-circle-' + idStr;
            checkbox.dataset.circleName = circle.name;
            checkbox.checked = isChecked;

            const dot = document.createElement('span');
            dot.className = 'legend-dot';
            dot.style.backgroundColor = circle.color || '#072F1F';

            const nameSpan = document.createElement('span');
            nameSpan.className = 'ppn-circle-pill-name';
            nameSpan.textContent = circle.name;

            const cadenceSpan = document.createElement('span');
            cadenceSpan.className = 'ppn-circle-pill-cadence';
            cadenceSpan.textContent = circle.cadence_days ? circle.cadence_days + 'd' : 'No cadence';

            label.appendChild(checkbox);
            label.appendChild(dot);
            label.appendChild(nameSpan);
            label.appendChild(cadenceSpan);
            grid.appendChild(label);
        });
    }

    function renderWizardTags(tags) {
        const container = document.getElementById('wiz-tag-suggestions');
        if (!container) return;

        while (container.firstChild) container.removeChild(container.firstChild);

        if (!tags.length) {
            const empty = document.createElement('span');
            empty.className = 'text-muted-green small';
            empty.textContent = 'No saved tags yet. Type any new tag above and press Enter.';
            container.appendChild(empty);
            return;
        }

        tags.forEach(function (tag) {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'ppn-chip border-1';
            btn.setAttribute('data-wiz-tag-suggestion', tag.name);

            const dot = document.createElement('span');
            dot.className = 'legend-dot';
            dot.style.backgroundColor = tag.color || '#072F1F';

            const nameSpan = document.createElement('span');
            nameSpan.textContent = tag.name;

            btn.appendChild(dot);
            btn.appendChild(nameSpan);
            container.appendChild(btn);
        });
    }

    function renderEditFormCircles(circles) {
        const list = document.getElementById('contact-circles-list');
        if (!list) return;

        const checkedIds = new Set(
            Array.from(list.querySelectorAll('input[name="circle_ids[]"]:checked')).map(function (cb) {
                return String(cb.value);
            })
        );

        while (list.firstChild) list.removeChild(list.firstChild);

        if (!circles.length) {
            const empty = document.createElement('div');
            empty.className = 'col-12 text-muted-green small';
            empty.textContent = 'No circles created yet. Click "+ Circle" above to add one.';
            list.appendChild(empty);
            return;
        }

        circles.forEach(function (circle) {
            const idStr = String(circle.id);
            const col = document.createElement('div');
            col.className = 'col-6';

            const checkWrap = document.createElement('div');
            checkWrap.className = 'form-check-custom mb-0';

            const input = document.createElement('input');
            input.className = 'form-check-input-custom';
            input.type = 'checkbox';
            input.name = 'circle_ids[]';
            input.value = idStr;
            input.id = 'circle-opt-' + idStr;
            input.checked = checkedIds.has(idStr);

            const label = document.createElement('label');
            label.className = 'form-check-label d-inline-flex align-items-center gap-2';
            label.setAttribute('for', 'circle-opt-' + idStr);

            const dot = document.createElement('span');
            dot.className = 'legend-dot';
            dot.style.backgroundColor = circle.color || '#072F1F';

            const text = document.createElement('span');
            text.textContent = circle.name;

            label.appendChild(dot);
            label.appendChild(text);
            checkWrap.appendChild(input);
            checkWrap.appendChild(label);
            col.appendChild(checkWrap);
            list.appendChild(col);
        });
    }

    function renderEditFormTags(tags) {
        const container = document.getElementById('contact-tag-suggestions');
        if (!container) return;

        while (container.firstChild) container.removeChild(container.firstChild);

        if (!tags.length) {
            const empty = document.createElement('span');
            empty.className = 'text-muted-green small';
            empty.textContent = 'No saved tags yet. Type a tag above or click "+ Tag".';
            container.appendChild(empty);
            return;
        }

        tags.forEach(function (tag) {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'ppn-chip border-1';
            btn.setAttribute('data-tag-suggestion', tag.name);

            const dot = document.createElement('span');
            dot.className = 'legend-dot';
            dot.style.backgroundColor = tag.color || '#072F1F';

            const text = document.createElement('span');
            text.textContent = tag.name;

            btn.appendChild(dot);
            btn.appendChild(text);
            container.appendChild(btn);
        });
    }

    function populateFilterSelect(selectEl, items, defaultLabel) {
        if (!selectEl) return;
        const currentValue = selectEl.value;
        while (selectEl.firstChild) selectEl.removeChild(selectEl.firstChild);

        const defaultOpt = document.createElement('option');
        defaultOpt.value = '';
        defaultOpt.textContent = defaultLabel;
        selectEl.appendChild(defaultOpt);

        items.forEach(function (item) {
            const opt = document.createElement('option');
            opt.value = String(item.id);
            opt.textContent = item.name;
            selectEl.appendChild(opt);
        });

        selectEl.value = currentValue;
    }

    async function refreshWizardCircles() {
        const circles = await fetchCircles();
        renderWizardCircles(circles);
        renderEditFormCircles(circles);
        populateFilterSelect(document.getElementById('contacts-circle-filter'), circles, 'All Circles');
    }

    async function refreshWizardTags() {
        const tags = await fetchTags();
        renderWizardTags(tags);
        renderEditFormTags(tags);
        populateFilterSelect(document.getElementById('contacts-tag-filter'), tags, 'All Tags');
    }

    if (wizardModalEl) {
        wizardModalEl.addEventListener('show.bs.modal', function () {
            hideAlert(document.getElementById('wiz-api-error'));
            hideAlert(document.getElementById('wiz-api-success'));
            if (wizardModalEl.dataset.skipNextFetch === '1') {
                delete wizardModalEl.dataset.skipNextFetch;
                return;
            }
            refreshWizardCircles();
            refreshWizardTags();
        });

        if (wizardModalEl.getAttribute('data-open-on-load') === '1') {
            refreshWizardCircles();
            refreshWizardTags();
        }
    }

    function setWizardValue(selector, value) {
        if (!wizardForm) return;
        const el = wizardForm.querySelector(selector);
        if (!el) return;
        el.value = value || '';
        if (el._flatpickr) {
            if (value) {
                el._flatpickr.setDate(value, true);
            } else {
                el._flatpickr.clear();
            }
        }
    }

    function populateWizardRepeater(key, items, fillRowFn) {
        if (!wizardForm) return;
        const container = wizardForm.querySelector('[data-repeater="' + key + '"]');
        const tpl = wizardForm.querySelector('template[data-repeater-template="' + key + '"]');
        if (!container) return;

        const existingRows = Array.from(container.querySelectorAll('[data-repeater-item]'));
        existingRows.forEach(function (row, idx) {
            if (idx > 0 || (key === 'wiz_socials' && items.length === 0)) {
                row.remove();
            }
        });

        if (!items.length) {
            container.dataset.repeaterNextIndex = key === 'wiz_socials' ? '0' : '1';
            return;
        }

        items.forEach(function (item, idx) {
            let row = container.querySelectorAll('[data-repeater-item]')[idx];
            if (!row && tpl) {
                const wrapper = document.createElement('div');
                wrapper.innerHTML = tpl.innerHTML.replace(/__INDEX__/g, String(idx)).trim();
                row = wrapper.firstElementChild;
                if (row) {
                    container.appendChild(row);
                }
            }
            if (row) {
                fillRowFn(row, item);
            }
        });

        container.dataset.repeaterNextIndex = String(items.length);
    }

    async function openEditContactWizard(contactId) {
        if (!wizardModalEl || !wizardForm || !contactId) return;

        const pageAlert = document.getElementById('contacts-page-alert');

        try {
            const [contactResp, circles, tags] = await Promise.all([
                fetch('/api/v1/contacts/' + encodeURIComponent(contactId), {
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json' },
                }),
                fetchCircles(),
                fetchTags(),
            ]);

            if (handleAuthRedirect(contactResp.status)) return;

            const contactPayload = await contactResp.json().catch(function () { return null; });
            if (!contactResp.ok || !contactPayload || !contactPayload.data || !contactPayload.data.contact) {
                showAlert(pageAlert, extractApiError(contactPayload, 'Unable to load contact for editing.'), 'danger');
                return;
            }

            const contact = contactPayload.data.contact;

            wizardModalEl.dispatchEvent(new CustomEvent('ppn:wizard-reset'));

            const wizContactIdInput = wizardForm.querySelector('#wiz-contact-id');
            if (wizContactIdInput) wizContactIdInput.value = String(contact.id);
            wizardModalEl.dataset.editingContactId = String(contact.id);

            const wizTitleEl = wizardModalEl.querySelector('#contactWizardModalTitle');
            if (wizTitleEl) wizTitleEl.textContent = wizardModalEl.getAttribute('data-edit-title') || 'Edit Contact';
            const wizSubtitleEl = wizardModalEl.querySelector('#wiz-subtitle');
            if (wizSubtitleEl) wizSubtitleEl.textContent = 'Edit any section and click Save Changes at any time.';
            const wizReviewQ = wizardModalEl.querySelector('#wiz-review-question');
            if (wizReviewQ) wizReviewQ.textContent = 'Ready to save your changes?';
            const wizPhotoUrlEl = document.getElementById('wiz-photo-url');
            if (wizPhotoUrlEl) wizPhotoUrlEl.classList.remove('is-invalid-custom');
            const wizPhotoUrlErrEl = document.getElementById('wiz-photo-url-error');
            if (wizPhotoUrlErrEl) wizPhotoUrlErrEl.hidden = true;

            const btnSubmit = document.getElementById('wiz-btn-submit');
            if (btnSubmit) {
                btnSubmit.textContent = '';
                const sIcon = document.createElement('i');
                sIcon.className = 'bi bi-check-lg';
                btnSubmit.appendChild(sIcon);
                btnSubmit.appendChild(document.createTextNode(' Update Contact'));
            }
            const btnSaveNow = document.getElementById('wiz-btn-save-now');
            if (btnSaveNow) {
                btnSaveNow.textContent = '';
                const nIcon = document.createElement('i');
                nIcon.className = 'bi bi-check2';
                btnSaveNow.appendChild(nIcon);
                btnSaveNow.appendChild(document.createTextNode(' Save Changes'));
            }

            // Step 1: Identity & Photo
            const wizPhotoPreview = document.getElementById('wiz-photo-preview');
            if (wizPhotoPreview) {
                wizPhotoPreview.src = contact.photo_url || wizPhotoPreview.getAttribute('data-default-src') || '';
            }
            const photoUrlValue = contact.photo_url && /^https?:\/\//i.test(contact.photo_url)
                ? contact.photo_url
                : '';
            setWizardValue('#wiz-photo-url', photoUrlValue);
            setWizardValue('#wiz-full-name', contact.full_name || '');
            setWizardValue('#wiz-nickname', contact.nickname || '');
            setWizardValue('#wiz-job-title', contact.job_title || '');
            setWizardValue('#wiz-company', contact.company || '');
            setWizardValue('#wiz-gender', contact.gender || '');
            setWizardValue('#wiz-bio', contact.bio || '');

            // Step 2: Phones, Emails, Addresses
            populateWizardRepeater('wiz_phones', contact.phones || [], function (row, phone) {
                const typeSel = row.querySelector('select');
                const numInp = row.querySelector('input[type="tel"]');
                if (typeSel) typeSel.value = phone.type || 'Mobile';
                if (numInp) numInp.value = phone.number || '';
            });

            populateWizardRepeater('wiz_emails', contact.emails || [], function (row, email) {
                const typeSel = row.querySelector('select');
                const addrInp = row.querySelector('input[type="email"]');
                if (typeSel) typeSel.value = email.type || 'Personal';
                if (addrInp) addrInp.value = email.address || '';
            });

            const addresses = contact.addresses || [];
            populateWizardRepeater('wiz_addresses', addresses, function (card, addr) {
                const labelSel = card.querySelector('select');
                const parts = card.querySelectorAll('[data-address-part]');
                if (labelSel) labelSel.value = addr.label || 'Home';
                if (parts[0]) parts[0].value = addr.street || '';
                if (parts[1]) parts[1].value = addr.city || '';
                if (parts[2]) parts[2].value = addr.state || '';
                if (parts[3]) parts[3].value = addr.country || '';
                if (parts[4]) parts[4].value = addr.postal_code || '';
                if (parts[0]) parts[0].dispatchEvent(new Event('input', { bubbles: true }));
            });

            const addressSection = document.getElementById('wiz-address-section');
            const toggleAddressBtn = document.getElementById('wiz-toggle-address-btn');
            if (addressSection && toggleAddressBtn && addresses.length > 0) {
                addressSection.hidden = false;
                toggleAddressBtn.setAttribute('aria-expanded', 'true');
                toggleAddressBtn.textContent = '';
                const upIcon = document.createElement('i');
                upIcon.className = 'bi bi-chevron-up';
                toggleAddressBtn.appendChild(upIcon);
                toggleAddressBtn.appendChild(document.createTextNode(' Hide Physical Address'));
            }

            // Step 3: Circles, Tags & Cadence
            renderWizardCircles(circles, (contact.circles || []).map(function (c) { return c.id; }));
            renderWizardTags(tags);
            (contact.tags || []).forEach(function (tag) {
                wizardModalEl.dispatchEvent(new CustomEvent('ppn:wizard-add-tag', { detail: tag.name }));
            });

            const wizCadenceEnabled = document.getElementById('wiz-cadence-enabled');
            const wizCadenceSelect = document.getElementById('wiz-cadence-select');
            const wizCadenceCustom = document.getElementById('wiz-cadence-custom-days');
            if (wizCadenceEnabled) {
                wizCadenceEnabled.checked = Boolean(contact.cadence_enabled);
                wizCadenceEnabled.dispatchEvent(new Event('change', { bubbles: true }));
            }
            if (wizCadenceSelect) {
                const presets = ['7', '14', '30', '60', '90', '180'];
                if (contact.cadence_mode === 'custom' && contact.cadence_days) {
                    const daysStr = String(contact.cadence_days);
                    if (presets.includes(daysStr)) {
                        wizCadenceSelect.value = daysStr;
                    } else {
                        wizCadenceSelect.value = 'custom';
                        if (wizCadenceCustom) wizCadenceCustom.value = daysStr;
                    }
                } else {
                    wizCadenceSelect.value = 'circle_default';
                }
                wizCadenceSelect.dispatchEvent(new Event('change', { bubbles: true }));
            }
            setWizardValue('#wiz-next-checkin', contact.next_checkin_date || '');

            // Step 4: Dates, Socials & Custom Attributes
            setWizardValue('#wiz-birthday', contact.birthday || '');
            setWizardValue('#wiz-anniversary', contact.anniversary || '');

            const standardKeys = ['linkedin', 'instagram', 'x', 'website'];
            const extraSocials = [];
            const seenStandard = new Set();
            (contact.socials || []).forEach(function (social) {
                const key = String(social.platform || '').toLowerCase();
                if (standardKeys.includes(key) && !seenStandard.has(key)) {
                    seenStandard.add(key);
                    setWizardValue('[name="socials[' + key + ']"]', social.url || '');
                } else {
                    extraSocials.push(social);
                }
            });
            populateWizardRepeater('wiz_socials', extraSocials, function (row, social) {
                const inputs = row.querySelectorAll('input');
                if (inputs[0]) inputs[0].value = social.platform || '';
                if (inputs[1]) inputs[1].value = social.url || '';
            });

            populateWizardRepeater('wiz_custom_attributes', contact.custom_attributes || [], function (row, attr) {
                const inputs = row.querySelectorAll('input');
                if (inputs[0]) inputs[0].value = attr.name || '';
                if (inputs[1]) inputs[1].value = attr.value || '';
            });

            wizardModalEl.dispatchEvent(new CustomEvent('ppn:wizard-go-step', { detail: 1 }));
            wizardModalEl.dataset.skipNextReset = '1';
            wizardModalEl.dataset.skipNextFetch = '1';

            if (typeof bootstrap !== 'undefined') {
                bootstrap.Modal.getOrCreateInstance(wizardModalEl).show();
            }
        } catch (err) {
            showAlert(pageAlert, 'Network error while loading contact details.', 'danger');
        }
    }

    document.addEventListener('click', function (event) {
        const editTrigger = event.target.closest('[data-edit-contact-id]');
        if (!editTrigger) return;
        event.preventDefault();
        openEditContactWizard(editTrigger.getAttribute('data-edit-contact-id'));
    });

    if (wizardModalEl) {
        const initialEditId = (wizardModalEl.getAttribute('data-edit-contact-id') || '').trim();
        if (initialEditId !== '') {
            openEditContactWizard(initialEditId);
        }
    }

    document.addEventListener('ppn:circles-updated', refreshWizardCircles);
    document.addEventListener('ppn:tags-updated', refreshWizardTags);

    // -----------------------------------------------------------------
    // 2. Shared Payload & FormData Builders (Wizard & Create/Edit Form)
    // -----------------------------------------------------------------
    function buildContactPayload(form, isEdit, isWizard) {
        const payload = {};

        const coreFields = [
            'full_name',
            'nickname',
            'photo_url',
            'gender',
            'company',
            'job_title',
            'birthday',
            'anniversary',
            'bio',
            'next_checkin_date',
        ];
        coreFields.forEach(function (field) {
            const input = form.querySelector('[name="' + field + '"]');
            if (input) {
                const trimmed = input.value.trim();
                payload[field] = trimmed === '' ? null : trimmed;
            }
        });

        const cadenceToggle = form.querySelector('input[name="cadence_enabled"]');
        const cadenceSelect = form.querySelector('select[name="cadence_days"]');
        const cadenceCustom = form.querySelector('input[name="cadence_custom_days"]');
        const cadenceEnabled = cadenceToggle ? Boolean(cadenceToggle.checked) : true;

        payload.cadence_enabled = cadenceEnabled;
        if (cadenceEnabled && cadenceSelect) {
            const selVal = cadenceSelect.value;
            if (selVal === 'circle_default') {
                payload.cadence_mode = 'circle_default';
                payload.cadence_days = null;
            } else if (selVal === 'custom') {
                const parsedCustom = cadenceCustom ? parseInt(cadenceCustom.value.trim(), 10) : NaN;
                payload.cadence_mode = 'custom';
                payload.cadence_days = Number.isNaN(parsedCustom) ? null : parsedCustom;
            } else {
                const parsedPreset = parseInt(selVal, 10);
                payload.cadence_mode = 'custom';
                payload.cadence_days = Number.isNaN(parsedPreset) ? null : parsedPreset;
            }
        } else {
            payload.cadence_mode = 'circle_default';
            payload.cadence_days = null;
        }

        const removePhotoInput = form.querySelector('input[name="remove_photo"]');
        if (removePhotoInput && removePhotoInput.value === '1') {
            payload.remove_photo = true;
        }

        const phoneKey = isWizard ? 'wiz_phones' : 'phones';
        const phones = [];
        form.querySelectorAll('[data-repeater="' + phoneKey + '"] [data-repeater-item]').forEach(function (row) {
            const typeEl = row.querySelector('select');
            const numEl = row.querySelector('input[type="tel"]');
            const num = numEl ? numEl.value.trim() : '';
            if (!num) return;
            phones.push({
                type: typeEl ? typeEl.value : 'Mobile',
                number: num,
            });
        });
        payload.phones = phones;

        const emailKey = isWizard ? 'wiz_emails' : 'emails';
        const emails = [];
        form.querySelectorAll('[data-repeater="' + emailKey + '"] [data-repeater-item]').forEach(function (row) {
            const typeEl = row.querySelector('select');
            const addrEl = row.querySelector('input[type="email"]');
            const addr = addrEl ? addrEl.value.trim() : '';
            if (!addr) return;
            emails.push({
                type: typeEl ? typeEl.value : 'Personal',
                address: addr,
            });
        });
        payload.emails = emails;

        const addressKey = isWizard ? 'wiz_addresses' : 'addresses';
        const addresses = [];
        form.querySelectorAll('[data-repeater="' + addressKey + '"] [data-repeater-item]').forEach(function (card) {
            const labelEl = card.querySelector('select');
            const inputs = card.querySelectorAll('[data-address-part]');
            const street = inputs[0] ? inputs[0].value.trim() : '';
            const city = inputs[1] ? inputs[1].value.trim() : '';
            const state = inputs[2] ? inputs[2].value.trim() : '';
            const country = inputs[3] ? inputs[3].value.trim() : '';
            const postal = inputs[4] ? inputs[4].value.trim() : '';

            if (!street && !city && !state && !country && !postal) return;

            addresses.push({
                label: labelEl ? labelEl.value : 'Home',
                street: street,
                city: city,
                state: state,
                country: country,
                postal_code: postal,
            });
        });
        payload.addresses = addresses;

        const socialKeys = ['linkedin', 'instagram', 'x', 'facebook', 'website'];
        const socialsMap = {};
        let hasStandardSocial = false;
        socialKeys.forEach(function (key) {
            const inp = form.querySelector('[name="socials[' + key + ']"]');
            if (!inp) return;
            const val = inp.value.trim();
            if (val) {
                socialsMap[key] = val;
                hasStandardSocial = true;
            }
        });
        payload.socials = hasStandardSocial ? socialsMap : [];

        const socialKey = isWizard ? 'wiz_socials' : 'socials';
        const extraSocials = [];
        form.querySelectorAll('[data-repeater="' + socialKey + '"] [data-repeater-item]').forEach(function (row) {
            const inputs = row.querySelectorAll('input');
            const platform = inputs[0] ? inputs[0].value.trim() : '';
            const url = inputs[1] ? inputs[1].value.trim() : '';
            if (!url) return;
            extraSocials.push({
                platform: platform || 'Other',
                url: url,
            });
        });
        payload.extra_socials = extraSocials;

        const attrKey = isWizard ? 'wiz_custom_attributes' : 'custom_attributes';
        const customAttributes = [];
        form.querySelectorAll('[data-repeater="' + attrKey + '"] [data-repeater-item]').forEach(function (row) {
            const inputs = row.querySelectorAll('input');
            const name = inputs[0] ? inputs[0].value.trim() : '';
            const value = inputs[1] ? inputs[1].value.trim() : '';
            if (!name || !value) return;
            customAttributes.push({
                name: name,
                value: value,
            });
        });
        payload.custom_attributes = customAttributes;

        const circleIds = [];
        form.querySelectorAll('input[name="circle_ids[]"]:checked').forEach(function (cb) {
            const parsed = parseInt(cb.value, 10);
            if (!Number.isNaN(parsed) && parsed > 0) {
                circleIds.push(parsed);
            }
        });
        payload.circle_ids = circleIds;

        const tags = [];
        form.querySelectorAll('input[name="tags[]"]').forEach(function (inp) {
            const tagVal = inp.value.trim();
            if (tagVal) {
                tags.push(tagVal);
            }
        });
        payload.tags = tags;

        return payload;
    }

    function stepForApiErrorKey(fieldKey) {
        const key = String(fieldKey || '').split('.')[0];
        if (['full_name', 'nickname', 'photo_url', 'photo', 'gender', 'company', 'job_title', 'bio'].includes(key)) {
            return 1;
        }
        if (['phones', 'emails', 'addresses'].includes(key)) {
            return 2;
        }
        if (['circle_ids', 'circles', 'tag_ids', 'tags', 'cadence_enabled', 'cadence_mode', 'cadence_days', 'next_checkin_date'].includes(key)) {
            return 3;
        }
        if (['birthday', 'anniversary', 'socials', 'extra_socials', 'custom_attributes'].includes(key)) {
            return 4;
        }
        return null;
    }

    function buildContactFormData(form, isEdit, isWizard) {
        const fd = new FormData();
        if (isEdit) {
            fd.append('_method', 'PUT');
        }

        const coreFields = [
            'full_name',
            'nickname',
            'photo_url',
            'gender',
            'company',
            'job_title',
            'birthday',
            'anniversary',
            'bio',
            'next_checkin_date',
        ];
        coreFields.forEach(function (field) {
            const input = form.querySelector('[name="' + field + '"]');
            if (input) {
                fd.append(field, input.value.trim());
            }
        });

        const cadenceToggle = form.querySelector('input[name="cadence_enabled"]');
        const cadenceSelect = form.querySelector('select[name="cadence_days"]');
        const cadenceCustom = form.querySelector('input[name="cadence_custom_days"]');
        const cadenceEnabled = cadenceToggle ? cadenceToggle.checked : true;

        fd.append('cadence_enabled', cadenceEnabled ? '1' : '0');
        if (cadenceEnabled && cadenceSelect) {
            const selVal = cadenceSelect.value;
            if (selVal === 'circle_default') {
                fd.append('cadence_mode', 'circle_default');
                fd.append('cadence_days', '');
            } else if (selVal === 'custom') {
                fd.append('cadence_mode', 'custom');
                fd.append('cadence_days', cadenceCustom ? cadenceCustom.value.trim() : '');
            } else {
                fd.append('cadence_mode', 'custom');
                fd.append('cadence_days', selVal);
            }
        } else {
            fd.append('cadence_mode', 'circle_default');
            fd.append('cadence_days', '');
        }

        const photoInput = form.querySelector('input[name="photo"]');
        if (photoInput && photoInput.files && photoInput.files[0]) {
            fd.append('photo', photoInput.files[0]);
        }

        const removePhotoInput = form.querySelector('input[name="remove_photo"]');
        if (removePhotoInput && removePhotoInput.value === '1') {
            fd.append('remove_photo', '1');
        }

        const phoneKey = isWizard ? 'wiz_phones' : 'phones';
        let phoneIdx = 0;
        form.querySelectorAll('[data-repeater="' + phoneKey + '"] [data-repeater-item]').forEach(function (row) {
            const typeEl = row.querySelector('select');
            const numEl = row.querySelector('input[type="tel"]');
            const num = numEl ? numEl.value.trim() : '';
            if (!num) return;
            fd.append('phones[' + phoneIdx + '][type]', typeEl ? typeEl.value : 'Mobile');
            fd.append('phones[' + phoneIdx + '][number]', num);
            phoneIdx++;
        });
        if (isEdit && phoneIdx === 0) {
            fd.append('phones', '');
        }

        const emailKey = isWizard ? 'wiz_emails' : 'emails';
        let emailIdx = 0;
        form.querySelectorAll('[data-repeater="' + emailKey + '"] [data-repeater-item]').forEach(function (row) {
            const typeEl = row.querySelector('select');
            const addrEl = row.querySelector('input[type="email"]');
            const addr = addrEl ? addrEl.value.trim() : '';
            if (!addr) return;
            fd.append('emails[' + emailIdx + '][type]', typeEl ? typeEl.value : 'Personal');
            fd.append('emails[' + emailIdx + '][address]', addr);
            emailIdx++;
        });
        if (isEdit && emailIdx === 0) {
            fd.append('emails', '');
        }

        const addressKey = isWizard ? 'wiz_addresses' : 'addresses';
        let addrIdx = 0;
        form.querySelectorAll('[data-repeater="' + addressKey + '"] [data-repeater-item]').forEach(function (card) {
            const labelEl = card.querySelector('select');
            const inputs = card.querySelectorAll('[data-address-part]');
            const street = inputs[0] ? inputs[0].value.trim() : '';
            const city = inputs[1] ? inputs[1].value.trim() : '';
            const state = inputs[2] ? inputs[2].value.trim() : '';
            const country = inputs[3] ? inputs[3].value.trim() : '';
            const postal = inputs[4] ? inputs[4].value.trim() : '';

            if (!street && !city && !state && !country && !postal) return;

            fd.append('addresses[' + addrIdx + '][label]', labelEl ? labelEl.value : 'Home');
            fd.append('addresses[' + addrIdx + '][street]', street);
            fd.append('addresses[' + addrIdx + '][city]', city);
            fd.append('addresses[' + addrIdx + '][state]', state);
            fd.append('addresses[' + addrIdx + '][country]', country);
            fd.append('addresses[' + addrIdx + '][postal_code]', postal);
            addrIdx++;
        });
        if (isEdit && addrIdx === 0) {
            fd.append('addresses', '');
        }

        const socialKeys = ['linkedin', 'instagram', 'x', 'facebook', 'website'];
        let hasStandardSocial = false;
        socialKeys.forEach(function (key) {
            const inp = form.querySelector('[name="socials[' + key + ']"]');
            if (!inp) return;
            const val = inp.value.trim();
            if (val) {
                fd.append('socials[' + key + ']', val);
                hasStandardSocial = true;
            }
        });

        const socialKey = isWizard ? 'wiz_socials' : 'socials';
        let extraSocialIdx = 0;
        form.querySelectorAll('[data-repeater="' + socialKey + '"] [data-repeater-item]').forEach(function (row) {
            const inputs = row.querySelectorAll('input');
            const platform = inputs[0] ? inputs[0].value.trim() : '';
            const url = inputs[1] ? inputs[1].value.trim() : '';
            if (!url) return;
            fd.append('extra_socials[' + extraSocialIdx + '][platform]', platform || 'Other');
            fd.append('extra_socials[' + extraSocialIdx + '][url]', url);
            extraSocialIdx++;
        });
        if (isEdit && !hasStandardSocial && extraSocialIdx === 0) {
            fd.append('socials', '');
            fd.append('extra_socials', '');
        }

        const attrKey = isWizard ? 'wiz_custom_attributes' : 'custom_attributes';
        let attrIdx = 0;
        form.querySelectorAll('[data-repeater="' + attrKey + '"] [data-repeater-item]').forEach(function (row) {
            const inputs = row.querySelectorAll('input');
            const name = inputs[0] ? inputs[0].value.trim() : '';
            const value = inputs[1] ? inputs[1].value.trim() : '';
            if (!name || !value) return;
            fd.append('custom_attributes[' + attrIdx + '][name]', name);
            fd.append('custom_attributes[' + attrIdx + '][value]', value);
            attrIdx++;
        });
        if (isEdit && attrIdx === 0) {
            fd.append('custom_attributes', '');
        }

        const checkedCircles = form.querySelectorAll('input[name="circle_ids[]"]:checked');
        if (checkedCircles.length > 0) {
            checkedCircles.forEach(function (cb) {
                fd.append('circle_ids[]', cb.value);
            });
        } else if (isEdit) {
            fd.append('circle_ids', '');
        }

        const tagInputs = form.querySelectorAll('input[name="tags[]"]');
        if (tagInputs.length > 0) {
            tagInputs.forEach(function (inp) {
                if (inp.value.trim()) {
                    fd.append('tags[]', inp.value.trim());
                }
            });
        } else if (isEdit) {
            fd.append('tags', '');
        }

        return fd;
    }

    // -----------------------------------------------------------------
    // 3. Wizard Form Submission (Create POST / Edit PUT /api/v1/contacts)
    // -----------------------------------------------------------------
    if (wizardForm && wizardModalEl) {
        const wizErrorEl = document.getElementById('wiz-api-error');
        const wizSuccessEl = document.getElementById('wiz-api-success');
        const btnSaveNow = document.getElementById('wiz-btn-save-now');
        const btnSaveAnother = document.getElementById('wiz-btn-save-another');
        const btnSubmit = document.getElementById('wiz-btn-submit');
        const wizRemovePhotoFlag = document.getElementById('wiz-remove-photo-flag');
        const wizPhotoRemoveBtn = document.getElementById('wiz-photo-remove');
        const wizPhotoUrlInput = document.getElementById('wiz-photo-url');
        const wizPhotoUrlErrorEl = document.getElementById('wiz-photo-url-error');
        const wizPhotoPreviewImg = document.getElementById('wiz-photo-preview');
        const wizModalBody = wizardModalEl.querySelector('.modal-body');

        function setPhotoUrlError(show) {
            if (wizPhotoUrlInput) {
                wizPhotoUrlInput.classList.toggle('is-invalid-custom', Boolean(show));
            }
            if (wizPhotoUrlErrorEl) {
                wizPhotoUrlErrorEl.hidden = !show;
            }
        }

        function syncPhotoPreviewFromUrl(urlInput, previewImg, removeFlag) {
            if (!urlInput || !previewImg) return;
            const val = urlInput.value.trim();
            const defaultSrc = previewImg.getAttribute('data-default-src') || '';
            if (val === '') {
                previewImg.src = defaultSrc;
                setPhotoUrlError(false);
            } else if (/^https?:\/\/.+/i.test(val)) {
                previewImg.src = val;
                if (removeFlag) removeFlag.value = '0';
                setPhotoUrlError(false);
            } else {
                previewImg.src = defaultSrc;
                setPhotoUrlError(true);
            }
        }

        if (wizPhotoUrlInput && wizPhotoPreviewImg) {
            wizPhotoUrlInput.addEventListener('input', function () {
                syncPhotoPreviewFromUrl(wizPhotoUrlInput, wizPhotoPreviewImg, wizRemovePhotoFlag);
            });
            wizPhotoUrlInput.addEventListener('change', function () {
                syncPhotoPreviewFromUrl(wizPhotoUrlInput, wizPhotoPreviewImg, wizRemovePhotoFlag);
            });
        }

        if (wizPhotoRemoveBtn) {
            wizPhotoRemoveBtn.addEventListener('click', function () {
                if (wizPhotoUrlInput) wizPhotoUrlInput.value = '';
                if (wizPhotoPreviewImg) {
                    wizPhotoPreviewImg.src = wizPhotoPreviewImg.getAttribute('data-default-src') || '';
                }
                if (wizRemovePhotoFlag) wizRemovePhotoFlag.value = '1';
                setPhotoUrlError(false);
            });
        }

        let isWizardSubmitting = false;

        async function submitContactWizard(triggerBtn) {
            if (isWizardSubmitting) return;
            isWizardSubmitting = true;

            const submitButtons = [btnSaveNow, btnSaveAnother, btnSubmit].filter(Boolean);
            let activeBtn = null;
            let originalBtnNodes = null;

            try {
                hideAlert(wizErrorEl);
                hideAlert(wizSuccessEl);

                const fullNameInput = wizardForm.querySelector('#wiz-full-name');
                const fullNameErrorEl = wizardForm.querySelector('#wiz-full-name-error');
                if (!fullNameInput || !fullNameInput.value.trim()) {
                    if (fullNameInput) fullNameInput.classList.add('is-invalid-custom');
                    if (fullNameErrorEl) fullNameErrorEl.hidden = false;
                    wizardModalEl.dispatchEvent(new CustomEvent('ppn:wizard-go-step', { detail: 1 }));
                    showAlert(wizErrorEl, 'Please enter a full name before saving.', 'danger');
                    if (wizModalBody) wizModalBody.scrollTop = 0;
                    if (fullNameInput) fullNameInput.focus();
                    return;
                }
                if (fullNameInput) fullNameInput.classList.remove('is-invalid-custom');
                if (fullNameErrorEl) fullNameErrorEl.hidden = true;

                if (wizPhotoUrlInput) {
                    const urlVal = wizPhotoUrlInput.value.trim();
                    if (urlVal !== '' && !/^https?:\/\/.+/i.test(urlVal)) {
                        setPhotoUrlError(true);
                        wizardModalEl.dispatchEvent(new CustomEvent('ppn:wizard-go-step', { detail: 1 }));
                        showAlert(
                            wizErrorEl,
                            'Please enter a valid direct image URL starting with http:// or https:// (base64 data: links are not supported).',
                            'danger'
                        );
                        if (wizModalBody) wizModalBody.scrollTop = 0;
                        wizPhotoUrlInput.focus();
                        return;
                    }
                    setPhotoUrlError(false);
                }

                const wizContactIdInput = wizardForm.querySelector('#wiz-contact-id');
                const editContactId = (wizContactIdInput ? wizContactIdInput.value.trim() : '')
                    || (wizardModalEl.dataset.editingContactId || '').trim();
                const isEdit = editContactId !== '';

                const saveAnother = !isEdit && Boolean(triggerBtn && triggerBtn.id === 'wiz-btn-save-another');
                activeBtn = triggerBtn || (btnSubmit && !btnSubmit.hidden ? btnSubmit : btnSaveNow);
                originalBtnNodes = activeBtn
                    ? Array.from(activeBtn.childNodes).map(function (node) { return node.cloneNode(true); })
                    : null;

                submitButtons.forEach(function (btn) { btn.disabled = true; });
                if (activeBtn) {
                    activeBtn.textContent = isEdit ? 'Updating...' : 'Saving...';
                }

                const endpoint = isEdit
                    ? '/api/v1/contacts/' + encodeURIComponent(editContactId)
                    : (wizardForm.getAttribute('action') || '/api/v1/contacts');

                const photoFileInput = wizardForm.querySelector('input[name="photo"]');
                const hasFileUpload = Boolean(photoFileInput && photoFileInput.files && photoFileInput.files[0]);

                const fetchOptions = hasFileUpload
                    ? {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: { 'Accept': 'application/json' },
                        body: buildContactFormData(wizardForm, isEdit, true),
                    }
                    : {
                        method: isEdit ? 'PUT' : 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                        },
                        body: JSON.stringify(buildContactPayload(wizardForm, isEdit, true)),
                    };

                const response = await fetch(endpoint, fetchOptions);

                if (handleAuthRedirect(response.status)) return;

                const payload = await response.json().catch(function () { return null; });
                if (!response.ok) {
                    const errorStep = payload && payload.errors && typeof payload.errors === 'object'
                        ? stepForApiErrorKey(Object.keys(payload.errors)[0])
                        : null;
                    if (errorStep !== null) {
                        wizardModalEl.dispatchEvent(new CustomEvent('ppn:wizard-go-step', { detail: errorStep }));
                    }
                    showAlert(wizErrorEl, extractApiError(payload, 'Unable to save contact.'), 'danger');
                    if (wizModalBody) wizModalBody.scrollTop = 0;
                    if (wizErrorEl && typeof wizErrorEl.scrollIntoView === 'function') {
                        wizErrorEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                    }
                    return;
                }

                const savedName = payload && payload.data && payload.data.contact
                    ? payload.data.contact.full_name
                    : fullNameInput.value.trim();

                document.dispatchEvent(new CustomEvent('ppn:contacts-updated', { detail: payload ? payload.data : null }));

                if (saveAnother) {
                    wizardModalEl.dispatchEvent(new CustomEvent('ppn:wizard-reset'));
                    refreshWizardCircles();
                    refreshWizardTags();
                    showAlert(wizSuccessEl, 'Contact "' + savedName + '" saved! Ready to add another.', 'success');
                } else {
                    delete wizardModalEl.dataset.editingContactId;
                    if (typeof bootstrap !== 'undefined') {
                        bootstrap.Modal.getOrCreateInstance(wizardModalEl).hide();
                    }
                    const pageAlert = document.getElementById('contacts-page-alert');
                    if (pageAlert) {
                        showAlert(
                            pageAlert,
                            isEdit
                                ? 'Contact "' + savedName + '" updated successfully.'
                                : 'Contact "' + savedName + '" created successfully.',
                            'success'
                        );
                        window.scrollTo({ top: 0, behavior: 'smooth' });
                    } else {
                        window.location.href = '/contacts';
                    }
                }
            } catch (err) {
                if (typeof console !== 'undefined' && typeof console.error === 'function') {
                    console.error('[PPN] Save contact failed:', err);
                }
                const message = err && err.message
                    ? 'Error saving contact: ' + err.message
                    : 'Network error while saving contact.';
                showAlert(wizErrorEl, message, 'danger');
                if (wizModalBody) wizModalBody.scrollTop = 0;
                if (wizErrorEl && typeof wizErrorEl.scrollIntoView === 'function') {
                    wizErrorEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                }
            } finally {
                if (activeBtn && originalBtnNodes) {
                    while (activeBtn.firstChild) activeBtn.removeChild(activeBtn.firstChild);
                    originalBtnNodes.forEach(function (node) { activeBtn.appendChild(node); });
                }
                submitButtons.forEach(function (btn) { btn.disabled = false; });
                isWizardSubmitting = false;
            }
        }

        document.addEventListener('click', function (event) {
            const saveBtn = event.target.closest('#wiz-btn-save-now, #wiz-btn-save-another, #wiz-btn-submit');
            if (!saveBtn || !wizardModalEl.contains(saveBtn)) return;
            event.preventDefault();
            submitContactWizard(saveBtn);
        });

        wizardForm.addEventListener('submit', function (event) {
            event.preventDefault();
            submitContactWizard(event.submitter || null);
        });
    }

    // -----------------------------------------------------------------
    // 4. Create / Edit Full Contact Form Submission
    // -----------------------------------------------------------------
    if (contactForm) {
        const formErrorEl = document.getElementById('contact-form-error');
        const removePhotoFlag = document.getElementById('contact-remove-photo-flag');
        const photoRemoveBtn = document.getElementById('contact-photo-remove');
        const photoUrlInput = document.getElementById('contact-photo-url');
        const photoPreviewImg = document.getElementById('contact-photo-preview');

        if (photoUrlInput && photoPreviewImg) {
            photoUrlInput.addEventListener('input', function () {
                const val = photoUrlInput.value.trim();
                const defaultSrc = photoPreviewImg.getAttribute('data-default-src') || '';
                if (/^https?:\/\/.+/i.test(val)) {
                    photoPreviewImg.src = val;
                    if (removePhotoFlag) removePhotoFlag.value = '0';
                } else if (val === '') {
                    photoPreviewImg.src = defaultSrc;
                }
            });
        }

        if (photoRemoveBtn) {
            photoRemoveBtn.addEventListener('click', function () {
                if (photoUrlInput) photoUrlInput.value = '';
                if (photoPreviewImg) {
                    photoPreviewImg.src = photoPreviewImg.getAttribute('data-default-src') || '';
                }
                if (removePhotoFlag) removePhotoFlag.value = '1';
            });
        }

        contactForm.addEventListener('submit', async function (event) {
            event.preventDefault();
            hideAlert(formErrorEl);

            const fullNameInput = contactForm.querySelector('#contact-full-name');
            if (!fullNameInput || !fullNameInput.value.trim()) {
                showAlert(formErrorEl, 'Full name is required.', 'danger');
                if (fullNameInput) fullNameInput.focus();
                return;
            }

            const isEdit = contactForm.dataset.isEdit === '1';
            const submitBtns = Array.from(contactForm.querySelectorAll('button[type="submit"]'));
            submitBtns.forEach(function (btn) { btn.disabled = true; });

            try {
                const photoFileInput = contactForm.querySelector('input[name="photo"]');
                const hasFileUpload = Boolean(photoFileInput && photoFileInput.files && photoFileInput.files[0]);
                const endpoint = contactForm.getAttribute('action') || '/api/v1/contacts';

                const fetchOptions = hasFileUpload
                    ? {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: { 'Accept': 'application/json' },
                        body: buildContactFormData(contactForm, isEdit, false),
                    }
                    : {
                        method: isEdit ? 'PUT' : 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                        },
                        body: JSON.stringify(buildContactPayload(contactForm, isEdit, false)),
                    };

                const response = await fetch(endpoint, fetchOptions);

                if (handleAuthRedirect(response.status)) return;

                const payload = await response.json().catch(function () { return null; });
                if (!response.ok) {
                    showAlert(formErrorEl, extractApiError(payload, 'Unable to save contact changes.'), 'danger');
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                    return;
                }

                window.location.href = contactForm.dataset.redirectUrl || '/contacts';
            } catch (err) {
                showAlert(formErrorEl, 'Network error while saving contact.', 'danger');
            } finally {
                submitBtns.forEach(function (btn) { btn.disabled = false; });
            }
        });
    }

    // -----------------------------------------------------------------
    // 5. Live /contacts Directory Listing & Filtering
    // -----------------------------------------------------------------
    if (!contactsPageEl) return;

    const contactsListEl = document.getElementById('contacts-list');
    const contactsCountEl = document.getElementById('contacts-count');
    const contactsSearchEl = document.getElementById('contacts-search');
    const contactsCircleFilterEl = document.getElementById('contacts-circle-filter');
    const contactsTagFilterEl = document.getElementById('contacts-tag-filter');
    const contactsSortEl = document.getElementById('contacts-sort');
    const contactsPaginationEl = document.getElementById('contacts-pagination');
    const defaultAvatar = contactsPageEl.dataset.defaultAvatar || '/assets/images/default-avatar.svg';
    let currentPage = 1;

    function createQuickActionLink(href, iconClass, title, external) {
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
        return a;
    }

    function renderContacts(contacts, pagination) {
        if (!contactsListEl) return;
        while (contactsListEl.firstChild) contactsListEl.removeChild(contactsListEl.firstChild);

        const total = pagination && typeof pagination.total === 'number' ? pagination.total : contacts.length;
        if (contactsCountEl) {
            contactsCountEl.textContent = String(total);
        }

        if (!contacts.length) {
            const col = document.createElement('div');
            col.className = 'col-12';
            const empty = document.createElement('div');
            empty.className = 'card border-light shadow-sm p-5 text-center';
            const title = document.createElement('h5');
            title.className = 'mb-2';
            title.textContent = 'No contacts found';
            const desc = document.createElement('p');
            desc.className = 'text-muted-green mb-3';
            desc.textContent = 'Add your first contact or adjust your search and filters.';
            const btnWrap = document.createElement('div');
            const addBtn = document.createElement('button');
            addBtn.type = 'button';
            addBtn.className = 'btn-custom btn-custom-primary';
            addBtn.setAttribute('data-open-modal', '#contactWizardModal');
            addBtn.setAttribute('data-mode', 'create');
            addBtn.textContent = 'New Contact';
            btnWrap.appendChild(addBtn);
            empty.appendChild(title);
            empty.appendChild(desc);
            empty.appendChild(btnWrap);
            col.appendChild(empty);
            contactsListEl.appendChild(col);
            renderPagination(null);
            return;
        }

        contacts.forEach(function (contact) {
            const col = document.createElement('div');
            col.className = 'col-md-6 col-xl-4';

            const card = document.createElement('div');
            card.className = 'card border-light shadow-sm h-100';

            const body = document.createElement('div');
            body.className = 'card-body p-4 d-flex flex-column justify-content-between gap-3';

            // Top identity row
            const top = document.createElement('div');
            top.className = 'd-flex align-items-start gap-3';

            const img = document.createElement('img');
            img.src = contact.photo_url || defaultAvatar;
            img.alt = contact.full_name;
            img.className = 'rounded-circle flex-shrink-0 object-fit-cover border';
            img.style.width = '52px';
            img.style.height = '52px';
            img.onerror = function () { img.src = defaultAvatar; };

            const info = document.createElement('div');
            info.className = 'min-w-0 flex-grow-1';

            const nameRow = document.createElement('div');
            nameRow.className = 'd-flex align-items-center justify-content-between gap-2';

            const nameEl = document.createElement('h6');
            nameEl.className = 'mb-0 text-main text-truncate';
            nameEl.textContent = contact.nickname
                ? contact.full_name + ' (' + contact.nickname + ')'
                : contact.full_name;
            nameRow.appendChild(nameEl);

            info.appendChild(nameRow);

            const roleParts = [contact.job_title, contact.company].filter(Boolean);
            if (roleParts.length) {
                const roleEl = document.createElement('div');
                roleEl.className = 'text-muted-green small text-truncate';
                roleEl.textContent = roleParts.join(' · ');
                info.appendChild(roleEl);
            }

            if (contact.addresses && contact.addresses.length) {
                const firstAddr = contact.addresses[0];
                const locParts = [firstAddr.city, firstAddr.country].filter(Boolean);
                const locText = locParts.length ? locParts.join(', ') : (firstAddr.formatted || '');
                if (locText) {
                    const locEl = document.createElement('div');
                    locEl.className = 'text-muted-green small text-truncate mt-1';
                    locEl.textContent = locText;
                    info.appendChild(locEl);
                }
            }

            top.appendChild(img);
            top.appendChild(info);
            body.appendChild(top);

            // Circles & Tags chips
            if ((contact.circles && contact.circles.length) || (contact.tags && contact.tags.length)) {
                const badgesWrap = document.createElement('div');
                badgesWrap.className = 'd-flex flex-wrap gap-1';

                (contact.circles || []).forEach(function (circle) {
                    const pill = document.createElement('span');
                    pill.className = 'badge-table d-inline-flex align-items-center gap-1';
                    const dot = document.createElement('span');
                    dot.className = 'legend-dot';
                    dot.style.backgroundColor = circle.color || '#072F1F';
                    const label = document.createElement('span');
                    label.textContent = circle.name;
                    pill.appendChild(dot);
                    pill.appendChild(label);
                    badgesWrap.appendChild(pill);
                });

                (contact.tags || []).forEach(function (tag) {
                    const tagColor = (tag.color || '#072F1F').toUpperCase();
                    const pill = document.createElement('span');
                    pill.className = 'badge-table';
                    pill.style.backgroundColor = tagColor;
                    pill.style.color = getContrastTextColor(tagColor);
                    pill.textContent = tag.name;
                    badgesWrap.appendChild(pill);
                });

                body.appendChild(badgesWrap);
            }

            // Bottom Actions row
            const footer = document.createElement('div');
            footer.className = 'd-flex align-items-center justify-content-between gap-2 pt-2 border-top';

            const quickWrap = document.createElement('div');
            quickWrap.className = 'd-flex align-items-center gap-1';
            const qa = contact.quick_actions || {};
            if (qa.tel) quickWrap.appendChild(createQuickActionLink(qa.tel, 'bi-telephone', 'Call', false));
            if (qa.whatsapp) quickWrap.appendChild(createQuickActionLink(qa.whatsapp, 'bi-whatsapp', 'WhatsApp', true));
            if (qa.mailto) quickWrap.appendChild(createQuickActionLink(qa.mailto, 'bi-envelope', 'Email', false));
            if (qa.maps) quickWrap.appendChild(createQuickActionLink(qa.maps, 'bi-geo-alt', 'Open Map', true));

            const manageWrap = document.createElement('div');
            manageWrap.className = 'd-flex align-items-center gap-1 ms-auto';

            const editBtn = document.createElement('button');
            editBtn.type = 'button';
            editBtn.className = 'btn-custom btn-custom-light btn-custom-sm';
            editBtn.setAttribute('data-edit-contact-id', String(contact.id));
            const editIcon = document.createElement('i');
            editIcon.className = 'bi bi-pencil';
            editBtn.appendChild(editIcon);
            editBtn.appendChild(document.createTextNode(' Edit'));

            const delBtn = document.createElement('button');
            delBtn.type = 'button';
            delBtn.className = 'btn-custom btn-custom-light btn-custom-sm text-danger';
            delBtn.setAttribute('data-confirm-delete', 'true');
            delBtn.setAttribute('data-confirm-action', '#');
            delBtn.setAttribute('data-api-delete-url', '/api/v1/contacts/' + contact.id);
            delBtn.setAttribute('data-api-delete-kind', 'contact');
            delBtn.setAttribute('data-confirm-title', 'Delete Contact');
            delBtn.setAttribute('data-confirm-message', 'Are you sure you want to delete "' + contact.full_name + '"?');
            const delIcon = document.createElement('i');
            delIcon.className = 'bi bi-trash';
            delBtn.appendChild(delIcon);

            manageWrap.appendChild(editBtn);
            manageWrap.appendChild(delBtn);

            footer.appendChild(quickWrap);
            footer.appendChild(manageWrap);
            body.appendChild(footer);

            card.appendChild(body);
            col.appendChild(card);
            contactsListEl.appendChild(col);
        });

        renderPagination(pagination);
    }

    function renderPagination(pagination) {
        if (!contactsPaginationEl) return;
        while (contactsPaginationEl.firstChild) contactsPaginationEl.removeChild(contactsPaginationEl.firstChild);

        if (!pagination || pagination.last_page <= 1) {
            contactsPaginationEl.classList.add('d-none');
            return;
        }

        contactsPaginationEl.classList.remove('d-none');

        const info = document.createElement('span');
        info.className = 'text-muted-green small';
        info.textContent = 'Page ' + pagination.current_page + ' of ' + pagination.last_page + ' (' + pagination.total + ' contacts)';

        const btns = document.createElement('div');
        btns.className = 'd-flex gap-2';

        const prevBtn = document.createElement('button');
        prevBtn.type = 'button';
        prevBtn.className = 'btn-custom btn-custom-light btn-custom-sm';
        prevBtn.textContent = 'Previous';
        prevBtn.disabled = pagination.current_page <= 1;
        prevBtn.addEventListener('click', function () {
            if (currentPage > 1) {
                currentPage--;
                loadContacts();
            }
        });

        const nextBtn = document.createElement('button');
        nextBtn.type = 'button';
        nextBtn.className = 'btn-custom btn-custom-light btn-custom-sm';
        nextBtn.textContent = 'Next';
        nextBtn.disabled = pagination.current_page >= pagination.last_page;
        nextBtn.addEventListener('click', function () {
            if (currentPage < pagination.last_page) {
                currentPage++;
                loadContacts();
            }
        });

        btns.appendChild(prevBtn);
        btns.appendChild(nextBtn);
        contactsPaginationEl.appendChild(info);
        contactsPaginationEl.appendChild(btns);
    }

    async function loadContacts() {
        const base = contactsPageEl.dataset.contactsEndpoint || '/api/v1/contacts';
        const params = new URLSearchParams();
        const q = contactsSearchEl ? contactsSearchEl.value.trim() : '';
        const circleId = contactsCircleFilterEl ? contactsCircleFilterEl.value : '';
        const tagId = contactsTagFilterEl ? contactsTagFilterEl.value : '';
        const sort = contactsSortEl ? contactsSortEl.value : 'name_asc';

        if (q) params.set('q', q);
        if (circleId) params.set('circle_id', circleId);
        if (tagId) params.set('tag_id', tagId);
        if (sort) params.set('sort', sort);
        params.set('page', String(currentPage));

        const response = await fetch(base + '?' + params.toString(), {
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' },
        });
        if (handleAuthRedirect(response.status)) return;
        const payload = await response.json().catch(function () { return null; });
        if (response.ok && payload && payload.data) {
            renderContacts(payload.data.contacts || [], payload.data.pagination || null);
        }
    }

    if (contactsSearchEl) {
        contactsSearchEl.addEventListener('input', function () {
            currentPage = 1;
            loadContacts();
        });
    }
    [contactsCircleFilterEl, contactsTagFilterEl, contactsSortEl].forEach(function (el) {
        if (el) {
            el.addEventListener('change', function () {
                currentPage = 1;
                loadContacts();
            });
        }
    });

    document.addEventListener('ppn:contacts-updated', loadContacts);

    refreshWizardCircles();
    refreshWizardTags();
    loadContacts();
});
