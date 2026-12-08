/* ========================================================================
   Private Personal Network - Data-Entry Forms & Modals Controller
   ======================================================================== */

document.addEventListener('DOMContentLoaded', function () {
    // -----------------------------------------------------------------
    // 1. Flatpickr Date & DateTime Pickers
    // -----------------------------------------------------------------
    if (typeof flatpickr !== 'undefined') {
        function preventModalFocusSteal(fp) {
            if (!fp || !fp.calendarContainer || fp.calendarContainer.dataset.ppnFocusGuarded === '1') return;
            fp.calendarContainer.dataset.ppnFocusGuarded = '1';
            fp.calendarContainer.addEventListener('focusin', function (event) {
                event.stopPropagation();
            });
        }

        function attachYearDropdown(fp) {
            if (!fp || !fp.calendarContainer) return;
            preventModalFocusSteal(fp);
            const currentMonthEl = fp.calendarContainer.querySelector('.flatpickr-current-month');
            const numWrapper = currentMonthEl ? currentMonthEl.querySelector('.numInputWrapper') : null;
            if (!currentMonthEl || currentMonthEl.querySelector('.ppn-flatpickr-year-select')) return;

            if (numWrapper) {
                numWrapper.style.display = 'none';
            }

            const yearSelect = document.createElement('select');
            yearSelect.className = 'ppn-flatpickr-year-select';
            yearSelect.setAttribute('aria-label', 'Year');

            const minYear = 1900;
            const maxYear = new Date().getFullYear() + 20;
            for (let y = minYear; y <= maxYear; y++) {
                const opt = document.createElement('option');
                opt.value = String(y);
                opt.textContent = String(y);
                yearSelect.appendChild(opt);
            }

            function syncYear() {
                const targetYear = String(fp.currentYear);
                if (!yearSelect.querySelector('option[value="' + targetYear + '"]')) {
                    const opt = document.createElement('option');
                    opt.value = targetYear;
                    opt.textContent = targetYear;
                    yearSelect.appendChild(opt);
                }
                yearSelect.value = targetYear;
            }

            yearSelect.addEventListener('mousedown', function (event) {
                event.stopPropagation();
            });
            yearSelect.addEventListener('click', function (event) {
                event.stopPropagation();
            });
            yearSelect.addEventListener('change', function () {
                const parsed = parseInt(yearSelect.value, 10);
                if (!Number.isNaN(parsed)) {
                    fp.changeYear(parsed);
                }
            });

            if (numWrapper && numWrapper.parentNode === currentMonthEl) {
                numWrapper.insertAdjacentElement('afterend', yearSelect);
            } else {
                currentMonthEl.appendChild(yearSelect);
            }

            fp._syncYearSelect = syncYear;
            syncYear();
        }

        function attachTimeDropdowns(fp) {
            if (!fp || !fp.calendarContainer) return;
            const timeWrap = fp.calendarContainer.querySelector('.flatpickr-time');
            if (!timeWrap || timeWrap.querySelector('.ppn-flatpickr-time-selects')) return;

            Array.from(timeWrap.children).forEach(function (child) {
                child.style.display = 'none';
            });

            const container = document.createElement('div');
            container.className = 'ppn-flatpickr-time-selects';

            const hourSelect = document.createElement('select');
            hourSelect.className = 'ppn-flatpickr-time-select';
            hourSelect.setAttribute('aria-label', 'Hour');
            for (let h = 1; h <= 12; h++) {
                const opt = document.createElement('option');
                opt.value = String(h);
                opt.textContent = String(h).padStart(2, '0');
                hourSelect.appendChild(opt);
            }

            const sep = document.createElement('span');
            sep.className = 'ppn-flatpickr-time-sep';
            sep.textContent = ':';

            const minuteSelect = document.createElement('select');
            minuteSelect.className = 'ppn-flatpickr-time-select';
            minuteSelect.setAttribute('aria-label', 'Minute');
            for (let m = 0; m < 60; m++) {
                const opt = document.createElement('option');
                opt.value = String(m);
                opt.textContent = String(m).padStart(2, '0');
                minuteSelect.appendChild(opt);
            }

            const periodSelect = document.createElement('select');
            periodSelect.className = 'ppn-flatpickr-time-select';
            periodSelect.setAttribute('aria-label', 'AM or PM');
            ['AM', 'PM'].forEach(function (period) {
                const opt = document.createElement('option');
                opt.value = period;
                opt.textContent = period;
                periodSelect.appendChild(opt);
            });

            let isSyncingTime = false;

            function syncTimeSelects() {
                const base = fp.selectedDates && fp.selectedDates[0] ? fp.selectedDates[0] : new Date();
                const hour24 = base.getHours();
                const minute = base.getMinutes();
                const period = hour24 >= 12 ? 'PM' : 'AM';
                const hour12 = hour24 % 12 || 12;

                hourSelect.value = String(hour12);
                minuteSelect.value = String(minute);
                periodSelect.value = period;
            }

            function applySelectedTime() {
                if (isSyncingTime) return;
                isSyncingTime = true;
                try {
                    const hour12 = parseInt(hourSelect.value, 10) || 12;
                    const minute = parseInt(minuteSelect.value, 10) || 0;
                    const period = periodSelect.value === 'PM' ? 'PM' : 'AM';

                    let hour24 = hour12 % 12;
                    if (period === 'PM') {
                        hour24 += 12;
                    }

                    const base = fp.selectedDates && fp.selectedDates[0]
                        ? new Date(fp.selectedDates[0].getTime())
                        : new Date();
                    base.setHours(hour24, minute, 0, 0);
                    fp.setDate(base, true);
                } finally {
                    isSyncingTime = false;
                }
            }

            [hourSelect, minuteSelect, periodSelect].forEach(function (sel) {
                sel.addEventListener('mousedown', function (event) {
                    event.stopPropagation();
                });
                sel.addEventListener('click', function (event) {
                    event.stopPropagation();
                });
                sel.addEventListener('change', applySelectedTime);
            });

            container.appendChild(hourSelect);
            container.appendChild(sep);
            container.appendChild(minuteSelect);
            container.appendChild(periodSelect);
            timeWrap.appendChild(container);

            fp._syncTimeSelects = syncTimeSelects;
            syncTimeSelects();
        }

        function syncYearHook(_selectedDates, _dateStr, instance) {
            if (instance && typeof instance._syncYearSelect === 'function') {
                instance._syncYearSelect();
            }
        }

        function syncTimeHook(_selectedDates, _dateStr, instance) {
            if (instance && typeof instance._syncTimeSelects === 'function') {
                instance._syncTimeSelects();
            }
        }

        const yearHooks = {
            onReady: function (_selectedDates, _dateStr, instance) {
                attachYearDropdown(instance);
            },
            onOpen: syncYearHook,
            onYearChange: syncYearHook,
            onMonthChange: syncYearHook,
            onValueUpdate: syncYearHook,
        };

        const dateTimeHooks = {
            onReady: function (_selectedDates, _dateStr, instance) {
                attachYearDropdown(instance);
                attachTimeDropdowns(instance);
            },
            onOpen: function (selectedDates, dateStr, instance) {
                syncYearHook(selectedDates, dateStr, instance);
                syncTimeHook(selectedDates, dateStr, instance);
            },
            onChange: function (selectedDates, dateStr, instance) {
                syncYearHook(selectedDates, dateStr, instance);
                syncTimeHook(selectedDates, dateStr, instance);
            },
            onYearChange: syncYearHook,
            onMonthChange: syncYearHook,
            onValueUpdate: function (selectedDates, dateStr, instance) {
                syncYearHook(selectedDates, dateStr, instance);
                syncTimeHook(selectedDates, dateStr, instance);
            },
        };

        document.querySelectorAll('.ppn-datepicker').forEach(function (el) {
            flatpickr(el, Object.assign({
                dateFormat: 'Y-m-d',
                altInput: true,
                altFormat: 'F j, Y',
                allowInput: true,
            }, yearHooks));
        });

        document.querySelectorAll('.ppn-datetimepicker').forEach(function (el) {
            flatpickr(el, Object.assign({
                enableTime: true,
                dateFormat: 'Y-m-d H:i',
                altInput: true,
                altFormat: 'F j, Y h:i K',
                defaultDate: el.value || new Date(),
                allowInput: true,
            }, dateTimeHooks));
        });
    }

    // -----------------------------------------------------------------
    // 2. Contact Photo Upload Preview & Remove
    // -----------------------------------------------------------------
    const photoInput = document.querySelector('#contact-photo-input');
    const photoPreview = document.querySelector('#contact-photo-preview');
    const photoRemove = document.querySelector('#contact-photo-remove');

    if (photoInput && photoPreview) {
        photoInput.addEventListener('change', function () {
            const file = photoInput.files && photoInput.files[0];
            if (!file) return;
            const reader = new FileReader();
            reader.onload = function (e) {
                photoPreview.src = e.target.result;
            };
            reader.readAsDataURL(file);
        });
    }

    if (photoRemove && photoPreview && photoInput) {
        photoRemove.addEventListener('click', function () {
            photoInput.value = '';
            photoPreview.src = photoPreview.getAttribute('data-default-src') || '';
        });
    }

    // -----------------------------------------------------------------
    // 3. Generic Repeater Controller (Phones, Emails, Addresses, Socials, Custom)
    // -----------------------------------------------------------------
    function updateAddressMapPreview(card) {
        if (!card) return;
        const link = card.querySelector('[data-map-preview]');
        if (!link) return;
        const parts = Array.from(card.querySelectorAll('[data-address-part]'))
            .map(function (input) { return input.value.trim(); })
            .filter(Boolean);
        link.href = 'https://maps.google.com/?q=' + encodeURIComponent(parts.join(', '));
    }

    document.querySelectorAll('[data-address-card]').forEach(updateAddressMapPreview);

    document.addEventListener('input', function (event) {
        if (event.target.matches('[data-address-part]')) {
            updateAddressMapPreview(event.target.closest('[data-address-card]'));
        }
    });

    document.addEventListener('click', function (event) {
        const addBtn = event.target.closest('[data-repeater-add]');
        if (addBtn) {
            const key = addBtn.getAttribute('data-repeater-add');
            const scope = addBtn.closest('form') || document;
            const container = scope.querySelector('[data-repeater="' + key + '"]');
            const tpl = scope.querySelector('template[data-repeater-template="' + key + '"]');
            if (!container || !tpl) return;

            const currentCount = container.querySelectorAll('[data-repeater-item]').length;
            const storedNext = parseInt(container.dataset.repeaterNextIndex || '', 10);
            const nextIndex = Number.isNaN(storedNext) ? currentCount : Math.max(storedNext, currentCount);
            container.dataset.repeaterNextIndex = String(nextIndex + 1);

            const html = tpl.innerHTML.replace(/__INDEX__/g, String(nextIndex));
            const wrapper = document.createElement('div');
            wrapper.innerHTML = html.trim();
            const newNode = wrapper.firstElementChild;
            if (newNode) {
                container.appendChild(newNode);
                const firstInput = newNode.querySelector('input');
                if (firstInput) firstInput.focus();
            }
            return;
        }

        const removeBtn = event.target.closest('[data-repeater-remove]');
        if (removeBtn) {
            const item = removeBtn.closest('[data-repeater-item]');
            const container = item ? item.parentElement : null;
            if (!item || !container) return;
            const minItems = container.getAttribute('data-repeater') === 'wiz_socials' ? 0 : 1;
            if (container.querySelectorAll('[data-repeater-item]').length > minItems) {
                item.remove();
            } else {
                item.querySelectorAll('input').forEach(function (inp) { inp.value = ''; });
                updateAddressMapPreview(item);
            }
        }
    });

    // -----------------------------------------------------------------
    // 4. Interactive Tag Chips (Contact Form)
    // -----------------------------------------------------------------
    const tagInput = document.querySelector('#contact-tag-input');
    const tagAddBtn = document.querySelector('#contact-tag-add-btn');
    const tagChipsWrap = document.querySelector('#contact-tag-chips');

    function notifyContactFormTagsChanged() {
        document.dispatchEvent(new CustomEvent('ppn:contact-form-tags-changed'));
    }

    function hasTagChip(rawValue) {
        if (!tagChipsWrap) return false;
        const val = (rawValue || '').trim().toLowerCase();
        if (!val) return false;
        return Array.from(tagChipsWrap.querySelectorAll('[data-tag-chip]'))
            .some(function (el) {
                return (el.getAttribute('data-tag-chip') || '').toLowerCase() === val;
            });
    }

    function removeTagChip(rawValue) {
        if (!tagChipsWrap) return;
        const val = (rawValue || '').trim().toLowerCase();
        if (!val) return;
        let removed = false;
        Array.from(tagChipsWrap.querySelectorAll('[data-tag-chip]')).forEach(function (el) {
            if ((el.getAttribute('data-tag-chip') || '').toLowerCase() === val) {
                el.remove();
                removed = true;
            }
        });
        if (removed) {
            notifyContactFormTagsChanged();
        }
    }

    function addTagChip(rawValue) {
        if (!tagChipsWrap) return;
        const val = (rawValue || '').trim();
        if (!val) return;

        if (hasTagChip(val)) return;

        const chip = document.createElement('span');
        chip.className = 'ppn-chip active';
        chip.setAttribute('data-tag-chip', val);

        const label = document.createElement('span');
        label.textContent = val;

        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'ppn-chip-remove text-white';
        remove.setAttribute('aria-label', 'Remove tag');
        remove.textContent = '×';

        const hidden = document.createElement('input');
        hidden.type = 'hidden';
        hidden.name = 'tags[]';
        hidden.value = val;

        chip.appendChild(label);
        chip.appendChild(remove);
        chip.appendChild(hidden);
        tagChipsWrap.appendChild(chip);
        notifyContactFormTagsChanged();
    }

    if (tagInput && tagChipsWrap) {
        tagInput.addEventListener('keydown', function (event) {
            if (event.key === 'Enter' || event.key === ',') {
                event.preventDefault();
                addTagChip(tagInput.value.replace(/,$/, ''));
                tagInput.value = '';
                tagInput.dispatchEvent(new Event('input', { bubbles: true }));
            }
        });
    }

    if (tagAddBtn && tagInput) {
        tagAddBtn.addEventListener('click', function () {
            addTagChip(tagInput.value);
            tagInput.value = '';
            tagInput.dispatchEvent(new Event('input', { bubbles: true }));
            tagInput.focus();
        });
    }

    document.addEventListener('click', function (event) {
        const suggestion = event.target.closest('[data-tag-suggestion]');
        if (suggestion) {
            const name = suggestion.getAttribute('data-tag-suggestion');
            if (hasTagChip(name)) {
                removeTagChip(name);
            } else {
                addTagChip(name);
            }
            return;
        }

        const removeChipBtn = event.target.closest('.ppn-chip-remove');
        if (removeChipBtn) {
            const chip = removeChipBtn.closest('[data-tag-chip]');
            if (chip) {
                chip.remove();
                notifyContactFormTagsChanged();
            }
        }
    });

    // -----------------------------------------------------------------
    // 5. Keep-in-Touch Cadence Toggles (Contact Form)
    // -----------------------------------------------------------------
    const cadenceToggle = document.querySelector('#contact-cadence-enabled');
    const cadenceFields = document.querySelector('#contact-cadence-fields');
    const cadenceSelect = document.querySelector('#contact-cadence-select');
    const cadenceCustomWrap = document.querySelector('#contact-cadence-custom-wrap');

    if (cadenceToggle && cadenceFields) {
        cadenceToggle.addEventListener('change', function () {
            cadenceFields.hidden = !cadenceToggle.checked;
        });
    }

    if (cadenceSelect && cadenceCustomWrap) {
        cadenceSelect.addEventListener('change', function () {
            cadenceCustomWrap.hidden = cadenceSelect.value !== 'custom';
        });
    }

    // -----------------------------------------------------------------
    // 6. Drop-Zone File List Previews (Interaction & Import Modals)
    // -----------------------------------------------------------------
    function renderDropzoneFiles(dropzone, files) {
        const listEl = dropzone.parentElement ? dropzone.parentElement.querySelector('[data-dropzone-list]') : null;
        if (!listEl) return;
        while (listEl.firstChild) listEl.removeChild(listEl.firstChild);

        Array.from(files || []).forEach(function (file) {
            const pill = document.createElement('span');
            pill.className = 'ppn-file-pill';

            const icon = document.createElement('i');
            icon.className = 'bi bi-paperclip text-muted-green';

            const name = document.createElement('span');
            name.textContent = file.name;

            pill.appendChild(icon);
            pill.appendChild(name);
            listEl.appendChild(pill);
        });
    }

    document.querySelectorAll('[data-dropzone]').forEach(function (dropzone) {
        const input = dropzone.querySelector('[data-dropzone-input]');
        if (!input) return;

        dropzone.addEventListener('click', function () {
            input.click();
        });

        input.addEventListener('change', function () {
            renderDropzoneFiles(dropzone, input.files);
        });

        dropzone.addEventListener('dragover', function (event) {
            event.preventDefault();
            dropzone.classList.add('dragover');
        });

        dropzone.addEventListener('dragleave', function () {
            dropzone.classList.remove('dragover');
        });

        dropzone.addEventListener('drop', function (event) {
            event.preventDefault();
            dropzone.classList.remove('dragover');
            if (event.dataTransfer && event.dataTransfer.files && event.dataTransfer.files.length) {
                try {
                    input.files = event.dataTransfer.files;
                } catch (e) {
                    // Fallback if browser blocks programmatic FileList assignment
                }
                renderDropzoneFiles(dropzone, event.dataTransfer.files);
            }
        });
    });

    // -----------------------------------------------------------------
    // 7. Interaction Modal Inline Follow-Up Toggle
    // -----------------------------------------------------------------
    const followupSwitch = document.querySelector('#interaction-schedule-followup');
    const followupFields = document.querySelector('#interaction-followup-fields');
    if (followupSwitch && followupFields) {
        followupSwitch.addEventListener('change', function () {
            followupFields.hidden = !followupSwitch.checked;
        });
    }

    // -----------------------------------------------------------------
    // 8. Check-In / Snooze Modal Mode Switcher
    // -----------------------------------------------------------------
    const checkinPanelLog = document.querySelector('#checkin-panel-log');
    const checkinPanelSnooze = document.querySelector('#checkin-panel-snooze');
    const snoozeDuration = document.querySelector('#snooze-duration');
    const snoozeCustomWrap = document.querySelector('#snooze-custom-date-wrap');

    function syncCheckinMode() {
        const selected = document.querySelector('input[name="mode"][data-checkin-mode]:checked');
        const mode = selected ? selected.value : 'checkin';
        if (checkinPanelLog) checkinPanelLog.hidden = mode !== 'checkin';
        if (checkinPanelSnooze) checkinPanelSnooze.hidden = mode !== 'snooze';
    }

    document.querySelectorAll('input[name="mode"][data-checkin-mode]').forEach(function (radio) {
        radio.addEventListener('change', syncCheckinMode);
    });

    if (snoozeDuration && snoozeCustomWrap) {
        snoozeDuration.addEventListener('change', function () {
            snoozeCustomWrap.hidden = snoozeDuration.value !== 'custom';
        });
    }

    // -----------------------------------------------------------------
    // 9. Relationship Modal Live Reciprocal Preview
    // -----------------------------------------------------------------
    const relContactA = document.querySelector('#rel-contact-a');
    const relContactB = document.querySelector('#rel-contact-b');
    const relType = document.querySelector('#rel-type');
    const relCustomFields = document.querySelector('#rel-custom-fields');
    const relCustomForward = document.querySelector('#rel-custom-forward');
    const relCustomReciprocal = document.querySelector('#rel-custom-reciprocal');
    const relPreview = document.querySelector('#rel-reciprocal-preview');

    const reciprocalMap = {
        'Parent': 'Child',
        'Child': 'Parent',
        'Sibling': 'Sibling',
        'Spouse / Partner': 'Spouse / Partner',
        'Cousin': 'Cousin',
        'Aunt / Uncle': 'Niece / Nephew',
        'Niece / Nephew': 'Aunt / Uncle',
        'Grandparent': 'Grandchild',
        'Grandchild': 'Grandparent',
        'In-Law': 'In-Law',
        'Manager': 'Direct Report',
        'Direct Report': 'Manager',
        'Colleague': 'Colleague',
        'Co-Founder': 'Co-Founder',
        'Client': 'Vendor',
        'Vendor': 'Client',
        'Mentor': 'Mentee',
        'Mentee': 'Mentor',
        'Business Partner': 'Business Partner',
        'Friend': 'Friend',
        'Close Friend': 'Close Friend',
        'Roommate': 'Roommate',
        'Neighbor': 'Neighbor',
        'Introduced By': 'Referred By',
        'Referred By': 'Introduced By'
    };

    function updateRelationshipPreview() {
        if (!relContactA || !relContactB || !relType || !relPreview) return;
        const nameA = relContactA.options[relContactA.selectedIndex] ? relContactA.options[relContactA.selectedIndex].text : 'Contact A';
        const nameB = relContactB.options[relContactB.selectedIndex] ? relContactB.options[relContactB.selectedIndex].text : 'Contact B';
        const selectedOption = relType.options[relType.selectedIndex] || null;
        const selectedType = relType.value;

        if (relCustomFields) {
            relCustomFields.hidden = selectedType !== '__custom__';
        }

        if (!relContactA.value || !relContactB.value || !selectedType) {
            relPreview.textContent = 'Select two people and a relationship type to preview the reciprocal link.';
            return;
        }

        if (relContactA.value === relContactB.value) {
            relPreview.textContent = 'Select two different people to create a relationship link.';
            return;
        }

        let reciprocalLabel = (selectedOption && selectedOption.getAttribute('data-reciprocal'))
            || reciprocalMap[selectedType]
            || selectedType;
        if (selectedType === '__custom__') {
            const customRecip = relCustomReciprocal ? relCustomReciprocal.value.trim() : '';
            const customFwd = relCustomForward ? relCustomForward.value.trim() : '';
            reciprocalLabel = customRecip || customFwd || 'Connected Contact';
        }

        relPreview.textContent = nameB + ' will automatically be linked as the ' + reciprocalLabel + ' of ' + nameA + '.';
    }
    window.ppnUpdateRelationshipPreview = updateRelationshipPreview;

    [relContactA, relContactB, relType].forEach(function (el) {
        if (el) el.addEventListener('change', updateRelationshipPreview);
    });
    [relCustomForward, relCustomReciprocal].forEach(function (el) {
        if (el) el.addEventListener('input', updateRelationshipPreview);
    });
    updateRelationshipPreview();

    // -----------------------------------------------------------------
    // 10. Generic Create / Edit Modal Prefill Launcher ([data-open-modal])
    // -----------------------------------------------------------------
    document.addEventListener('click', function (event) {
        const trigger = event.target.closest('[data-open-modal]');
        if (!trigger || typeof bootstrap === 'undefined') return;

        event.preventDefault();
        const selector = trigger.getAttribute('data-open-modal');
        const modalEl = document.querySelector(selector);
        if (!modalEl) return;

        function openTargetModal() {
            const mode = trigger.getAttribute('data-mode') || 'create';
            const form = modalEl.querySelector('form');
            const titleEl = modalEl.querySelector('.modal-title');
            const submitBtn = modalEl.querySelector('[data-modal-submit]');

            if (form) {
                form.reset();
                form.classList.remove('was-validated');
                form.querySelectorAll('input[type="hidden"]').forEach(function (hiddenInput) {
                    if (hiddenInput.name !== '_token' && hiddenInput.name !== '_method') {
                        hiddenInput.value = '';
                    }
                });
                modalEl.querySelectorAll('.alert-danger').forEach(function (alertEl) {
                    alertEl.textContent = '';
                    alertEl.classList.add('d-none');
                });
                modalEl.querySelectorAll('[data-dropzone-list]').forEach(function (listEl) {
                    while (listEl.firstChild) listEl.removeChild(listEl.firstChild);
                });
            }

            if (titleEl) {
                const targetTitle = mode === 'edit'
                    ? modalEl.getAttribute('data-edit-title')
                    : modalEl.getAttribute('data-default-title');
                if (targetTitle) titleEl.textContent = targetTitle;
            }

            if (submitBtn) {
                const targetLabel = mode === 'edit'
                    ? modalEl.getAttribute('data-edit-submit')
                    : modalEl.getAttribute('data-default-submit');
                if (targetLabel) {
                    while (submitBtn.firstChild) submitBtn.removeChild(submitBtn.firstChild);
                    const icon = document.createElement('i');
                    icon.className = 'bi bi-check-lg';
                    submitBtn.appendChild(icon);
                    submitBtn.appendChild(document.createTextNode(' ' + targetLabel));
                }
            }

            const rawFields = trigger.getAttribute('data-fields');
            if (rawFields && form) {
                try {
                    const fields = JSON.parse(rawFields);
                    Object.keys(fields).forEach(function (fieldName) {
                        const value = fields[fieldName];
                        const matches = form.querySelectorAll('[name="' + fieldName + '"]');
                        if (!matches.length) return;

                        matches.forEach(function (control) {
                            if (control.type === 'radio') {
                                control.checked = String(control.value) === String(value);
                            } else if (control.type === 'checkbox') {
                                if (Array.isArray(value)) {
                                    control.checked = value.map(String).includes(String(control.value));
                                } else {
                                    control.checked = Boolean(value);
                                }
                            } else if (control.type === 'color') {
                                control.value = String(value || '#072f1f').toLowerCase();
                            } else {
                                control.value = value;
                                if (control._flatpickr) {
                                    control._flatpickr.setDate(value, true);
                                }
                            }
                            control.dispatchEvent(new Event('change', { bubbles: true }));
                        });
                    });
                } catch (e) {
                    // Ignore malformed preview JSON
                }
            }

            // Sync conditional panels after reset/prefill
            if (followupSwitch && followupFields) {
                followupFields.hidden = !followupSwitch.checked;
            }
            if (snoozeDuration && snoozeCustomWrap) {
                snoozeCustomWrap.hidden = snoozeDuration.value !== 'custom';
            }
            syncCheckinMode();
            updateRelationshipPreview();

            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }

        // Wait for mobile quick-add sheet to finish hiding before opening target modal
        const quickAddSheet = trigger.closest('#mobileQuickAddModal');
        if (quickAddSheet && quickAddSheet.classList.contains('show')) {
            const sheetInstance = bootstrap.Modal.getInstance(quickAddSheet);
            if (sheetInstance) {
                quickAddSheet.addEventListener('hidden.bs.modal', openTargetModal, { once: true });
                sheetInstance.hide();
                return;
            }
        }

        openTargetModal();
    });

    // -----------------------------------------------------------------
    // 11. Contact Query Wizard Modal (#contactWizardModal)
    // -----------------------------------------------------------------
    const wizardModal = document.querySelector('#contactWizardModal');
    if (wizardModal) {
        const wizardForm = wizardModal.querySelector('#contact-wizard-form');
        const wizardBody = wizardModal.querySelector('.modal-body');
        const stepButtons = Array.from(wizardModal.querySelectorAll('[data-wizard-step]'));
        const stepPanels = Array.from(wizardModal.querySelectorAll('[data-wizard-panel]'));
        const progressBar = wizardModal.querySelector('#wiz-progress-bar');
        const stepCounter = wizardModal.querySelector('#wiz-step-counter');

        const btnCancel = wizardModal.querySelector('#wiz-btn-cancel');
        const btnBack = wizardModal.querySelector('#wiz-btn-back');
        const btnSaveNow = wizardModal.querySelector('#wiz-btn-save-now');
        const btnNext = wizardModal.querySelector('#wiz-btn-next');
        const btnSaveAnother = wizardModal.querySelector('#wiz-btn-save-another');
        const btnSubmit = wizardModal.querySelector('#wiz-btn-submit');

        const fullNameInput = wizardModal.querySelector('#wiz-full-name');
        const fullNameError = wizardModal.querySelector('#wiz-full-name-error');

        const wizPhotoInput = wizardModal.querySelector('#wiz-photo-input');
        const wizPhotoPreview = wizardModal.querySelector('#wiz-photo-preview');
        const wizPhotoRemove = wizardModal.querySelector('#wiz-photo-remove');

        const toggleAddressBtn = wizardModal.querySelector('#wiz-toggle-address-btn');
        const addressSection = wizardModal.querySelector('#wiz-address-section');

        const wizTagWidget = wizardModal.querySelector('[data-wiz-tag-widget]');
        const wizTagInput = wizardModal.querySelector('#wiz-tag-input');
        const wizTagAddBtn = wizardModal.querySelector('#wiz-tag-add-btn');
        const wizTagChips = wizardModal.querySelector('#wiz-tag-chips');

        const wizCadenceEnabled = wizardModal.querySelector('#wiz-cadence-enabled');
        const wizCadenceFields = wizardModal.querySelector('#wiz-cadence-fields');
        const wizCadenceSelect = wizardModal.querySelector('#wiz-cadence-select');
        const wizCadenceCustomWrap = wizardModal.querySelector('#wiz-cadence-custom-wrap');

        const reviewSummary = wizardModal.querySelector('#wiz-review-summary');

        const totalSteps = 5;
        let currentStep = 1;
        let skipNextReset = false;

        function clearFullNameError() {
            if (fullNameInput) fullNameInput.classList.remove('is-invalid-custom');
            if (fullNameError) fullNameError.hidden = true;
        }

        function validateStep1() {
            if (!fullNameInput) return true;
            const val = fullNameInput.value.trim();
            if (!val) {
                fullNameInput.classList.add('is-invalid-custom');
                if (fullNameError) fullNameError.hidden = false;
                fullNameInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
                fullNameInput.focus();
                return false;
            }
            clearFullNameError();
            return true;
        }

        if (fullNameInput) {
            fullNameInput.addEventListener('input', function () {
                if (fullNameInput.value.trim()) {
                    clearFullNameError();
                }
            });
        }

        function notifyWizTagsChanged() {
            wizardModal.dispatchEvent(new CustomEvent('ppn:wizard-tags-changed'));
        }

        function hasWizTagChip(rawValue) {
            if (!wizTagChips) return false;
            const val = (rawValue || '').trim().toLowerCase();
            if (!val) return false;
            return Array.from(wizTagChips.querySelectorAll('[data-wiz-tag-chip]'))
                .some(function (el) {
                    return (el.getAttribute('data-wiz-tag-chip') || '').toLowerCase() === val;
                });
        }

        function removeWizTagChip(rawValue) {
            if (!wizTagChips) return;
            const val = (rawValue || '').trim().toLowerCase();
            if (!val) return;
            let removed = false;
            Array.from(wizTagChips.querySelectorAll('[data-wiz-tag-chip]')).forEach(function (el) {
                if ((el.getAttribute('data-wiz-tag-chip') || '').toLowerCase() === val) {
                    el.remove();
                    removed = true;
                }
            });
            if (removed) {
                notifyWizTagsChanged();
            }
        }

        function addWizTagChip(rawValue) {
            if (!wizTagChips) return;
            const val = (rawValue || '').trim();
            if (!val) return;

            if (hasWizTagChip(val)) return;

            const chip = document.createElement('span');
            chip.className = 'ppn-chip active';
            chip.setAttribute('data-wiz-tag-chip', val);

            const label = document.createElement('span');
            label.textContent = val;

            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'ppn-chip-remove text-white';
            remove.setAttribute('aria-label', 'Remove tag');
            remove.textContent = '×';

            const hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = 'tags[]';
            hidden.value = val;

            chip.appendChild(label);
            chip.appendChild(remove);
            chip.appendChild(hidden);
            wizTagChips.appendChild(chip);
            notifyWizTagsChanged();
        }

        if (wizTagInput) {
            wizTagInput.addEventListener('keydown', function (event) {
                if (event.key === 'Enter' || event.key === ',') {
                    event.preventDefault();
                    addWizTagChip(wizTagInput.value.replace(/,$/, ''));
                    wizTagInput.value = '';
                    wizTagInput.dispatchEvent(new Event('input', { bubbles: true }));
                }
            });
        }

        if (wizTagAddBtn && wizTagInput) {
            wizTagAddBtn.addEventListener('click', function () {
                addWizTagChip(wizTagInput.value);
                wizTagInput.value = '';
                wizTagInput.dispatchEvent(new Event('input', { bubbles: true }));
                wizTagInput.focus();
            });
        }

        if (wizTagWidget) {
            wizTagWidget.addEventListener('click', function (event) {
                const suggestion = event.target.closest('[data-wiz-tag-suggestion]');
                if (suggestion) {
                    const name = suggestion.getAttribute('data-wiz-tag-suggestion');
                    if (hasWizTagChip(name)) {
                        removeWizTagChip(name);
                    } else {
                        addWizTagChip(name);
                    }
                    return;
                }

                const removeBtn = event.target.closest('.ppn-chip-remove');
                if (removeBtn) {
                    const chip = removeBtn.closest('[data-wiz-tag-chip]');
                    if (chip) {
                        chip.remove();
                        notifyWizTagsChanged();
                    }
                }
            });
        }

        if (wizPhotoInput && wizPhotoPreview) {
            wizPhotoInput.addEventListener('change', function () {
                const file = wizPhotoInput.files && wizPhotoInput.files[0];
                if (!file) return;
                const reader = new FileReader();
                reader.onload = function (e) {
                    wizPhotoPreview.src = e.target.result;
                };
                reader.readAsDataURL(file);
            });
        }

        if (wizPhotoRemove && wizPhotoPreview && wizPhotoInput) {
            wizPhotoRemove.addEventListener('click', function () {
                wizPhotoInput.value = '';
                wizPhotoPreview.src = wizPhotoPreview.getAttribute('data-default-src') || '';
            });
        }

        if (toggleAddressBtn && addressSection) {
            toggleAddressBtn.addEventListener('click', function () {
                const willShow = addressSection.hidden;
                addressSection.hidden = !willShow;
                toggleAddressBtn.setAttribute('aria-expanded', willShow ? 'true' : 'false');
                toggleAddressBtn.textContent = '';
                const icon = document.createElement('i');
                icon.className = willShow ? 'bi bi-chevron-up' : 'bi bi-geo-alt';
                toggleAddressBtn.appendChild(icon);
                toggleAddressBtn.appendChild(document.createTextNode(willShow ? ' Hide Physical Address' : ' + Add Physical Address'));
            });
        }

        function syncWizCirclePills() {
            wizardModal.querySelectorAll('.ppn-circle-pill').forEach(function (pill) {
                const cb = pill.querySelector('input[type="checkbox"]');
                pill.classList.toggle('is-selected', Boolean(cb && cb.checked));
            });
        }

        wizardModal.addEventListener('change', function (event) {
            if (event.target.matches('.ppn-circle-pill input[type="checkbox"]')) {
                syncWizCirclePills();
            }
        });

        function syncWizCadenceFields() {
            if (wizCadenceEnabled && wizCadenceFields) {
                wizCadenceFields.hidden = !wizCadenceEnabled.checked;
            }
            if (wizCadenceSelect && wizCadenceCustomWrap) {
                wizCadenceCustomWrap.hidden = wizCadenceSelect.value !== 'custom';
            }
        }

        if (wizCadenceEnabled) {
            wizCadenceEnabled.addEventListener('change', syncWizCadenceFields);
        }
        if (wizCadenceSelect) {
            wizCadenceSelect.addEventListener('change', syncWizCadenceFields);
        }

        function createSummarySection(titleText, jumpStep) {
            const section = document.createElement('div');
            section.className = 'ppn-wizard-summary-section';

            const header = document.createElement('div');
            header.className = 'd-flex align-items-center justify-content-between gap-2 mb-2';

            const title = document.createElement('div');
            title.className = 'fw-bold text-main small text-uppercase';
            title.textContent = titleText;

            const editBtn = document.createElement('button');
            editBtn.type = 'button';
            editBtn.className = 'btn-custom btn-custom-light btn-custom-sm';
            editBtn.setAttribute('data-wizard-jump', String(jumpStep));

            const editIcon = document.createElement('i');
            editIcon.className = 'bi bi-pencil';
            editBtn.appendChild(editIcon);
            editBtn.appendChild(document.createTextNode(' Edit'));

            header.appendChild(title);
            header.appendChild(editBtn);
            section.appendChild(header);

            return section;
        }

        function appendSummaryLine(parent, labelText, valueText) {
            const row = document.createElement('div');
            row.className = 'small mb-1';

            const label = document.createElement('span');
            label.className = 'text-muted-green fw-semibold';
            label.textContent = labelText + ': ';

            const val = document.createElement('span');
            val.className = 'text-main';
            val.textContent = valueText;

            row.appendChild(label);
            row.appendChild(val);
            parent.appendChild(row);
        }

        function renderReviewSummary() {
            if (!reviewSummary || !wizardForm) return;
            while (reviewSummary.firstChild) reviewSummary.removeChild(reviewSummary.firstChild);

            const fullName = (wizardForm.querySelector('#wiz-full-name')?.value || '').trim() || 'Unnamed Contact';
            const nickname = (wizardForm.querySelector('#wiz-nickname')?.value || '').trim();
            const jobTitle = (wizardForm.querySelector('#wiz-job-title')?.value || '').trim();
            const company = (wizardForm.querySelector('#wiz-company')?.value || '').trim();
            const bio = (wizardForm.querySelector('#wiz-bio')?.value || '').trim();

            // 1. Identity Card
            const identitySection = createSummarySection('Identity', 1);
            const identityTop = document.createElement('div');
            identityTop.className = 'd-flex align-items-center gap-3';

            const avatarImg = document.createElement('img');
            avatarImg.className = 'ppn-wizard-summary-avatar';
            avatarImg.alt = fullName;
            avatarImg.src = wizPhotoPreview ? wizPhotoPreview.src : '';
            avatarImg.onerror = function () {
                const fallback = wizPhotoPreview ? wizPhotoPreview.getAttribute('data-default-src') : '';
                if (fallback) avatarImg.src = fallback;
            };

            const identityMeta = document.createElement('div');
            identityMeta.className = 'min-w-0';

            const nameEl = document.createElement('div');
            nameEl.className = 'fw-bold text-main';
            nameEl.textContent = nickname ? fullName + ' ("' + nickname + '")' : fullName;

            const roleEl = document.createElement('div');
            roleEl.className = 'small text-muted-green';
            const roleParts = [jobTitle, company].filter(Boolean);
            roleEl.textContent = roleParts.length ? roleParts.join(' · ') : 'No role or company added';

            identityMeta.appendChild(nameEl);
            identityMeta.appendChild(roleEl);
            identityTop.appendChild(avatarImg);
            identityTop.appendChild(identityMeta);
            identitySection.appendChild(identityTop);

            if (bio) {
                const bioEl = document.createElement('div');
                bioEl.className = 'small text-muted-green mt-2';
                bioEl.textContent = bio;
                identitySection.appendChild(bioEl);
            }
            reviewSummary.appendChild(identitySection);

            // 2. Contact Info
            const contactSection = createSummarySection('Contact Information', 2);
            const phones = Array.from(wizardForm.querySelectorAll('[data-repeater="wiz_phones"] [data-repeater-item]'))
                .map(function (row) {
                    const type = row.querySelector('select')?.value || 'Mobile';
                    const num = (row.querySelector('input[type="tel"]')?.value || '').trim();
                    return num ? type + ': ' + num : '';
                })
                .filter(Boolean);
            const emails = Array.from(wizardForm.querySelectorAll('[data-repeater="wiz_emails"] [data-repeater-item]'))
                .map(function (row) {
                    const type = row.querySelector('select')?.value || 'Personal';
                    const addr = (row.querySelector('input[type="email"]')?.value || '').trim();
                    return addr ? type + ': ' + addr : '';
                })
                .filter(Boolean);
            const addresses = Array.from(wizardForm.querySelectorAll('[data-repeater="wiz_addresses"] [data-repeater-item]'))
                .map(function (card) {
                    const label = card.querySelector('select')?.value || 'Home';
                    const parts = Array.from(card.querySelectorAll('[data-address-part]'))
                        .map(function (inp) { return inp.value.trim(); })
                        .filter(Boolean);
                    return parts.length ? label + ': ' + parts.join(', ') : '';
                })
                .filter(Boolean);

            if (!phones.length && !emails.length && !addresses.length) {
                const emptyContact = document.createElement('div');
                emptyContact.className = 'small text-muted-green';
                emptyContact.textContent = 'No phone, email, or physical address added yet.';
                contactSection.appendChild(emptyContact);
            } else {
                if (phones.length) appendSummaryLine(contactSection, 'Phones', phones.join(' · '));
                if (emails.length) appendSummaryLine(contactSection, 'Emails', emails.join(' · '));
                if (addresses.length) appendSummaryLine(contactSection, 'Addresses', addresses.join(' | '));
            }
            reviewSummary.appendChild(contactSection);

            // 3. Circles, Tags & Cadence
            const circleSection = createSummarySection('Circles, Tags & Cadence', 3);
            const circleNamesSeen = new Set();
            const circles = [];
            wizardForm.querySelectorAll('input[name="circle_ids[]"]:checked, input[type="hidden"][name="circle_ids[]"], input[name="circles[]"]:checked')
                .forEach(function (inp) {
                    const name = (inp.dataset.circleName || inp.value || '').trim();
                    if (name && !circleNamesSeen.has(name)) {
                        circleNamesSeen.add(name);
                        circles.push(name);
                    }
                });
            const tags = Array.from(wizardForm.querySelectorAll('#wiz-tag-chips input[name="tags[]"]'))
                .map(function (inp) { return inp.value; });

            let cadenceSummary = 'Disabled';
            if (wizCadenceEnabled && wizCadenceEnabled.checked) {
                const selVal = wizCadenceSelect ? wizCadenceSelect.value : 'circle_default';
                if (selVal === 'circle_default') {
                    cadenceSummary = 'Primary circle default';
                } else if (selVal === 'custom') {
                    const customDays = (wizardForm.querySelector('#wiz-cadence-custom-days')?.value || '').trim();
                    cadenceSummary = customDays ? 'Every ' + customDays + ' days' : 'Custom interval';
                } else {
                    cadenceSummary = 'Every ' + selVal + ' days';
                }
            }

            appendSummaryLine(circleSection, 'Circles', circles.length ? circles.join(', ') : 'None selected');
            appendSummaryLine(circleSection, 'Tags', tags.length ? tags.join(', ') : 'None');
            appendSummaryLine(circleSection, 'Keep in Touch', cadenceSummary);
            reviewSummary.appendChild(circleSection);

            // 4. Dates, Socials & Custom Attributes
            const detailsSection = createSummarySection('Dates, Socials & Details', 4);
            const birthday = (wizardForm.querySelector('#wiz-birthday')?.value || '').trim();
            const anniversary = (wizardForm.querySelector('#wiz-anniversary')?.value || '').trim();
            const socialItems = [];
            const socialNames = {
                linkedin: 'LinkedIn',
                instagram: 'Instagram',
                x: 'X',
                website: 'Website'
            };
            Object.keys(socialNames).forEach(function (key) {
                const val = (wizardForm.querySelector('[name="socials[' + key + ']"]')?.value || '').trim();
                if (val) socialItems.push(socialNames[key] + ': ' + val);
            });
            wizardForm.querySelectorAll('[data-repeater="wiz_socials"] [data-repeater-item]').forEach(function (row) {
                const inputs = row.querySelectorAll('input');
                const platform = (inputs[0]?.value || '').trim() || 'Other';
                const url = (inputs[1]?.value || '').trim();
                if (url) socialItems.push(platform + ': ' + url);
            });

            const customAttrs = Array.from(wizardForm.querySelectorAll('[data-repeater="wiz_custom_attributes"] [data-repeater-item]'))
                .map(function (row) {
                    const inputs = row.querySelectorAll('input');
                    const k = (inputs[0]?.value || '').trim();
                    const v = (inputs[1]?.value || '').trim();
                    return (k && v) ? k + ': ' + v : (k || v);
                })
                .filter(Boolean);

            if (!birthday && !anniversary && !socialItems.length && !customAttrs.length) {
                const emptyDetails = document.createElement('div');
                emptyDetails.className = 'small text-muted-green';
                emptyDetails.textContent = 'No extra dates, social links, or custom attributes added.';
                detailsSection.appendChild(emptyDetails);
            } else {
                if (birthday) appendSummaryLine(detailsSection, 'Birthday', birthday);
                if (anniversary) appendSummaryLine(detailsSection, 'Anniversary', anniversary);
                if (socialItems.length) appendSummaryLine(detailsSection, 'Socials', socialItems.join(' · '));
                if (customAttrs.length) appendSummaryLine(detailsSection, 'Custom Fields', customAttrs.join(' · '));
            }
            reviewSummary.appendChild(detailsSection);
        }

        function goToStep(targetStep) {
            const step = Math.max(1, Math.min(totalSteps, Number(targetStep) || 1));
            if (step > 1 && !validateStep1()) {
                return false;
            }

            currentStep = step;

            stepPanels.forEach(function (panel) {
                const panelNum = Number(panel.getAttribute('data-wizard-panel'));
                panel.hidden = panelNum !== currentStep;
            });

            stepButtons.forEach(function (btn) {
                const btnNum = Number(btn.getAttribute('data-wizard-step'));
                btn.classList.toggle('active', btnNum === currentStep);
                btn.classList.toggle('done', btnNum < currentStep);
                if (btnNum === currentStep) {
                    btn.setAttribute('aria-current', 'step');
                } else {
                    btn.removeAttribute('aria-current');
                }
            });

            if (progressBar) {
                progressBar.style.width = String((currentStep / totalSteps) * 100) + '%';
            }
            if (stepCounter) {
                stepCounter.textContent = 'Step ' + currentStep + ' of ' + totalSteps;
            }

            const isEditMode = Boolean(
                (wizardForm && wizardForm.querySelector('#wiz-contact-id')?.value.trim()) ||
                (wizardModal.dataset.editingContactId || '').trim()
            );

            if (btnCancel) btnCancel.hidden = currentStep !== 1;
            if (btnBack) btnBack.hidden = currentStep === 1;
            if (btnSaveNow) {
                btnSaveNow.hidden = isEditMode
                    ? currentStep === totalSteps
                    : (currentStep === 1 || currentStep === totalSteps);
                btnSaveNow.classList.toggle('btn-custom-primary', isEditMode);
                btnSaveNow.classList.toggle('btn-custom-light', !isEditMode);
            }
            if (btnNext) {
                btnNext.hidden = currentStep === totalSteps;
                btnNext.classList.toggle('btn-custom-secondary', isEditMode);
                btnNext.classList.toggle('btn-custom-primary', !isEditMode);
            }
            if (btnSaveAnother) btnSaveAnother.hidden = isEditMode || currentStep !== totalSteps;
            if (btnSubmit) btnSubmit.hidden = currentStep !== totalSteps;

            if (currentStep === totalSteps) {
                renderReviewSummary();
            }

            if (wizardBody) {
                wizardBody.scrollTop = 0;
            }
            wizardModal.dispatchEvent(new CustomEvent('ppn:wizard-step-changed', { detail: { step: currentStep } }));
            return true;
        }

        function trimRepeaterToSingleRow(key, minRows) {
            const container = wizardModal.querySelector('[data-repeater="' + key + '"]');
            if (!container) return;
            const items = Array.from(container.querySelectorAll('[data-repeater-item]'));
            items.forEach(function (item, idx) {
                if (idx >= minRows) {
                    item.remove();
                } else {
                    item.querySelectorAll('input').forEach(function (inp) { inp.value = ''; });
                    updateAddressMapPreview(item);
                }
            });
            container.dataset.repeaterNextIndex = String(minRows);
        }

        function resetWizard() {
            if (wizardForm) wizardForm.reset();
            clearFullNameError();
            const wizContactId = wizardForm ? wizardForm.querySelector('#wiz-contact-id') : null;
            if (wizContactId) wizContactId.value = '';
            delete wizardModal.dataset.editingContactId;
            const wizRemovePhotoFlag = wizardForm ? wizardForm.querySelector('#wiz-remove-photo-flag') : null;
            if (wizRemovePhotoFlag) wizRemovePhotoFlag.value = '0';

            const wizTitleEl = wizardModal.querySelector('#contactWizardModalTitle');
            if (wizTitleEl) wizTitleEl.textContent = wizardModal.getAttribute('data-default-title') || 'Add New Contact';
            const wizSubtitleEl = wizardModal.querySelector('#wiz-subtitle');
            if (wizSubtitleEl) wizSubtitleEl.textContent = 'Step-by-step profile builder — only a name is required.';
            const wizReviewQ = wizardModal.querySelector('#wiz-review-question');
            if (wizReviewQ) wizReviewQ.textContent = 'Ready to add them to your network?';
            if (btnSubmit) {
                btnSubmit.textContent = '';
                const sIcon = document.createElement('i');
                sIcon.className = 'bi bi-check-lg';
                btnSubmit.appendChild(sIcon);
                btnSubmit.appendChild(document.createTextNode(' Save Contact'));
            }
            if (btnSaveNow) {
                btnSaveNow.textContent = '';
                const nIcon = document.createElement('i');
                nIcon.className = 'bi bi-check2';
                btnSaveNow.appendChild(nIcon);
                btnSaveNow.appendChild(document.createTextNode(' Save Now'));
            }

            const wizApiError = wizardModal.querySelector('#wiz-api-error');
            if (wizApiError) {
                wizApiError.textContent = '';
                wizApiError.classList.add('d-none');
            }

            if (wizPhotoPreview) {
                wizPhotoPreview.src = wizPhotoPreview.getAttribute('data-default-src') || '';
            }
            const wizPhotoUrl = wizardForm ? wizardForm.querySelector('#wiz-photo-url') : null;
            if (wizPhotoUrl) {
                wizPhotoUrl.value = '';
                wizPhotoUrl.classList.remove('is-invalid-custom');
            }
            const wizPhotoUrlErr = wizardForm ? wizardForm.querySelector('#wiz-photo-url-error') : null;
            if (wizPhotoUrlErr) {
                wizPhotoUrlErr.hidden = true;
            }
            if (wizPhotoInput) {
                wizPhotoInput.value = '';
            }

            trimRepeaterToSingleRow('wiz_phones', 1);
            trimRepeaterToSingleRow('wiz_emails', 1);
            trimRepeaterToSingleRow('wiz_addresses', 1);
            trimRepeaterToSingleRow('wiz_socials', 0);
            trimRepeaterToSingleRow('wiz_custom_attributes', 1);

            const wizCircleChips = wizardModal.querySelector('#wiz-circle-chips');
            if (wizCircleChips) {
                while (wizCircleChips.firstChild) wizCircleChips.removeChild(wizCircleChips.firstChild);
            }
            const wizCircleSearch = wizardModal.querySelector('#wiz-circle-search');
            if (wizCircleSearch) {
                wizCircleSearch.value = '';
            }
            if (wizTagChips) {
                while (wizTagChips.firstChild) wizTagChips.removeChild(wizTagChips.firstChild);
            }
            if (wizTagInput) {
                wizTagInput.value = '';
            }

            if (addressSection && toggleAddressBtn) {
                addressSection.hidden = true;
                toggleAddressBtn.setAttribute('aria-expanded', 'false');
                toggleAddressBtn.textContent = '';
                const icon = document.createElement('i');
                icon.className = 'bi bi-geo-alt';
                toggleAddressBtn.appendChild(icon);
                toggleAddressBtn.appendChild(document.createTextNode(' + Add Physical Address'));
            }

            wizardModal.querySelectorAll('.ppn-datepicker').forEach(function (el) {
                if (el._flatpickr) el._flatpickr.clear();
            });

            syncWizCirclePills();
            syncWizCadenceFields();
            notifyWizTagsChanged();
            wizardModal.dispatchEvent(new CustomEvent('ppn:wizard-did-reset'));
            goToStep(1);
        }

        stepButtons.forEach(function (btn) {
            btn.addEventListener('click', function () {
                goToStep(btn.getAttribute('data-wizard-step'));
            });
        });

        if (btnNext) {
            btnNext.addEventListener('click', function () {
                goToStep(currentStep + 1);
            });
        }

        if (btnBack) {
            btnBack.addEventListener('click', function () {
                goToStep(currentStep - 1);
            });
        }

        wizardModal.addEventListener('click', function (event) {
            const jumpBtn = event.target.closest('[data-wizard-jump]');
            if (!jumpBtn) return;
            goToStep(jumpBtn.getAttribute('data-wizard-jump'));
        });

        if (wizardForm) {
            wizardForm.addEventListener('submit', function (event) {
                if (!validateStep1()) {
                    event.preventDefault();
                    goToStep(1);
                }
            });
        }

        wizardModal.addEventListener('ppn:wizard-reset', function () {
            resetWizard();
        });

        wizardModal.addEventListener('ppn:wizard-go-step', function (event) {
            goToStep(event.detail || 1);
        });

        wizardModal.addEventListener('ppn:wizard-add-tag', function (event) {
            if (event.detail) {
                addWizTagChip(event.detail);
            }
        });

        wizardModal.addEventListener('show.bs.modal', function () {
            if (skipNextReset || wizardModal.dataset.skipNextReset === '1') {
                skipNextReset = false;
                delete wizardModal.dataset.skipNextReset;
                return;
            }
            resetWizard();
        });

        wizardModal.addEventListener('shown.bs.modal', function () {
            if (currentStep === 1 && fullNameInput) {
                fullNameInput.focus();
            }
        });

        if (wizardModal.getAttribute('data-open-on-load') === '1' && typeof bootstrap !== 'undefined') {
            skipNextReset = true;
            resetWizard();
            bootstrap.Modal.getOrCreateInstance(wizardModal).show();
        }
    }
});
