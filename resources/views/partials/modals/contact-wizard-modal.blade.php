@php
  $customSuggestions = $ppn['custom_field_suggestions'] ?? [];
  $defaultAvatar = asset('assets/images/default-avatar.svg');
@endphp

<!-- START: Add New Contact Query Wizard Modal -->
<div class="modal fade ppn-modal" id="contactWizardModal" tabindex="-1" aria-labelledby="contactWizardModalTitle"
  aria-hidden="true" data-default-title="Add New Contact" data-edit-title="Edit Contact"
  data-open-on-load="{{ session('open_contact_wizard') ? '1' : '0' }}"
  data-edit-contact-id="{{ session('edit_contact_id', '') }}">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form class="modal-content" id="contact-wizard-form" action="/api/v1/contacts" method="POST"
      enctype="multipart/form-data" novalidate>
      <input type="hidden" name="contact_id" id="wiz-contact-id" value="">
      <input type="hidden" name="remove_photo" id="wiz-remove-photo-flag" value="0">

      <div class="modal-header">
        <div class="d-flex align-items-center gap-2">
          <span class="ppn-modal-icon bg-forest-light text-lime">
            <i class="bi bi-person-plus-fill"></i>
          </span>
          <div>
            <h5 class="modal-title mb-0" id="contactWizardModalTitle">Add New Contact</h5>
            <span class="text-muted-green small" id="wiz-subtitle">Step-by-step profile builder — only a name is required.</span>
          </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <!-- Wizard Stepper & Progress -->
      <div class="ppn-wizard-top">
        <div class="ppn-wizard-stepper" role="tablist" aria-label="Add Contact Steps">
          <button type="button" class="ppn-wizard-step-btn active" data-wizard-step="1" aria-current="step">
            <span class="ppn-wizard-step-num">1</span>
            <span class="ppn-wizard-step-label">Identity</span>
          </button>
          <button type="button" class="ppn-wizard-step-btn" data-wizard-step="2">
            <span class="ppn-wizard-step-num">2</span>
            <span class="ppn-wizard-step-label">Contact</span>
          </button>
          <button type="button" class="ppn-wizard-step-btn" data-wizard-step="3">
            <span class="ppn-wizard-step-num">3</span>
            <span class="ppn-wizard-step-label">Circles</span>
          </button>
          <button type="button" class="ppn-wizard-step-btn" data-wizard-step="4">
            <span class="ppn-wizard-step-num">4</span>
            <span class="ppn-wizard-step-label">Details</span>
          </button>
          <button type="button" class="ppn-wizard-step-btn" data-wizard-step="5">
            <span class="ppn-wizard-step-num">5</span>
            <span class="ppn-wizard-step-label">Review</span>
          </button>
        </div>
        <div class="ppn-wizard-progress" aria-hidden="true">
          <div class="ppn-wizard-progress-bar" id="wiz-progress-bar" style="width: 20%;"></div>
        </div>
      </div>

      <div class="px-4">
        <div id="wiz-api-error" class="alert alert-danger d-none mt-3 mb-0" role="alert"></div>
        <div id="wiz-api-success" class="alert alert-success d-none mt-3 mb-0" role="alert"></div>
      </div>

      <div class="modal-body">

        <!-- STEP 1: Identity -->
        <div class="ppn-wizard-panel" data-wizard-panel="1">
          <div class="mb-3">
            <h6 class="ppn-wizard-question">Who are you adding?</h6>
            <p class="ppn-wizard-hint">Start with their name and a quick snapshot — you can skip anything you don't know yet.</p>
          </div>

          <div class="ppn-avatar-upload mb-3">
            <img src="{{ $defaultAvatar }}" alt="Contact photograph" class="ppn-avatar-preview"
              id="wiz-photo-preview" data-default-src="{{ $defaultAvatar }}"
              onerror="this.src=this.getAttribute('data-default-src')||''">
            <div class="flex-grow-1">
              <label for="wiz-photo-url" class="form-label-custom">Profile Image URL</label>
              <div class="input-group-custom mb-1">
                <span class="input-group-text-custom"><i class="bi bi-image"></i></span>
                <input type="url" id="wiz-photo-url" name="photo_url" class="form-control-custom"
                  placeholder="https://example.com/photo.jpg">
                <button type="button" class="btn-custom btn-custom-outline-danger btn-custom-sm rounded-0" id="wiz-photo-remove">
                  <i class="bi bi-x-lg"></i> Clear
                </button>
              </div>
              <span class="text-muted-green small">Paste an external image URL (http/https) — no file upload needed.</span>
              <div class="form-feedback-custom invalid-custom mt-1" id="wiz-photo-url-error" hidden>
                <i class="bi bi-exclamation-circle-fill"></i> Please enter a valid direct image URL starting with http:// or https:// (base64 data: links are not supported).
              </div>
            </div>
          </div>

          <div class="row g-3">
            <div class="col-md-7">
              <label for="wiz-full-name" class="form-label-custom">Full Name <span class="text-danger">*</span></label>
              <input type="text" id="wiz-full-name" name="full_name" class="form-control-custom"
                placeholder="e.g. Adaeze Okafor" required>
              <div class="form-feedback-custom invalid-custom" id="wiz-full-name-error" hidden>
                <i class="bi bi-exclamation-circle-fill"></i> Please enter a full name before continuing.
              </div>
            </div>

            <div class="col-md-5">
              <label for="wiz-nickname" class="form-label-custom">Nickname / Preferred</label>
              <input type="text" id="wiz-nickname" name="nickname" class="form-control-custom"
                placeholder="e.g. Ada">
            </div>

            <div class="col-md-4">
              <label for="wiz-job-title" class="form-label-custom">Role / Title</label>
              <input type="text" id="wiz-job-title" name="job_title" class="form-control-custom"
                placeholder="e.g. Product Lead">
            </div>

            <div class="col-md-4">
              <label for="wiz-company" class="form-label-custom">Company / Organization</label>
              <input type="text" id="wiz-company" name="company" class="form-control-custom"
                placeholder="e.g. Paystack Partners">
            </div>

            <div class="col-md-4">
              <label for="wiz-gender" class="form-label-custom">Gender</label>
              <select id="wiz-gender" name="gender" class="form-select-custom">
                <option value="">Prefer not to say</option>
                <option value="Female">Female</option>
                <option value="Male">Male</option>
                <option value="Non-binary">Non-binary</option>
                <option value="Other">Other</option>
              </select>
            </div>

            <div class="col-12">
              <label for="wiz-bio" class="form-label-custom">How did you meet?</label>
              <textarea id="wiz-bio" name="bio" class="form-control-custom" rows="2"
                placeholder="Where you met, shared context, or key personal details..."></textarea>
            </div>
          </div>
        </div>

        <!-- STEP 2: Contact Info -->
        <div class="ppn-wizard-panel" data-wizard-panel="2" hidden>
          <div class="mb-3">
            <h6 class="ppn-wizard-question">How can you reach them?</h6>
            <p class="ppn-wizard-hint">Add phone numbers, WhatsApp, or emails for one-tap browser actions.</p>
          </div>

          <!-- Phone Numbers -->
          <div class="mb-4">
            <div class="d-flex align-items-center justify-content-between mb-2">
              <label class="form-label-custom mb-0">Phone Numbers</label>
              <button type="button" class="btn-custom btn-custom-light btn-custom-sm" data-repeater-add="wiz_phones">
                <i class="bi bi-plus-lg"></i> Add Phone
              </button>
            </div>
            <div class="d-flex flex-column gap-2" data-repeater="wiz_phones">
              <div class="ppn-repeater-row" data-repeater-item>
                <select name="phones[0][type]" class="form-select-custom ppn-repeater-type">
                  <option value="Mobile" selected>Mobile</option>
                  <option value="WhatsApp">WhatsApp</option>
                  <option value="Work">Work</option>
                  <option value="Home">Home</option>
                  <option value="Other">Other</option>
                </select>
                <div class="input-group-custom flex-grow-1">
                  <span class="input-group-text-custom"><i class="bi bi-telephone"></i></span>
                  <input type="tel" name="phones[0][number]" class="form-control-custom" placeholder="+234 800 000 0000">
                </div>
                <button type="button" class="table-btn-action delete" data-repeater-remove title="Remove phone" aria-label="Remove phone">
                  <i class="bi bi-trash"></i>
                </button>
              </div>
            </div>
            <template data-repeater-template="wiz_phones">
              <div class="ppn-repeater-row" data-repeater-item>
                <select name="phones[__INDEX__][type]" class="form-select-custom ppn-repeater-type">
                  <option value="Mobile" selected>Mobile</option>
                  <option value="WhatsApp">WhatsApp</option>
                  <option value="Work">Work</option>
                  <option value="Home">Home</option>
                  <option value="Other">Other</option>
                </select>
                <div class="input-group-custom flex-grow-1">
                  <span class="input-group-text-custom"><i class="bi bi-telephone"></i></span>
                  <input type="tel" name="phones[__INDEX__][number]" class="form-control-custom" placeholder="+234 800 000 0000">
                </div>
                <button type="button" class="table-btn-action delete" data-repeater-remove title="Remove phone" aria-label="Remove phone">
                  <i class="bi bi-trash"></i>
                </button>
              </div>
            </template>
          </div>

          <!-- Email Addresses -->
          <div class="mb-4">
            <div class="d-flex align-items-center justify-content-between mb-2">
              <label class="form-label-custom mb-0">Email Addresses</label>
              <button type="button" class="btn-custom btn-custom-light btn-custom-sm" data-repeater-add="wiz_emails">
                <i class="bi bi-plus-lg"></i> Add Email
              </button>
            </div>
            <div class="d-flex flex-column gap-2" data-repeater="wiz_emails">
              <div class="ppn-repeater-row" data-repeater-item>
                <select name="emails[0][type]" class="form-select-custom ppn-repeater-type">
                  <option value="Personal" selected>Personal</option>
                  <option value="Work">Work</option>
                  <option value="Other">Other</option>
                </select>
                <div class="input-group-custom flex-grow-1">
                  <span class="input-group-text-custom"><i class="bi bi-envelope"></i></span>
                  <input type="email" name="emails[0][address]" class="form-control-custom" placeholder="name@example.com">
                </div>
                <button type="button" class="table-btn-action delete" data-repeater-remove title="Remove email" aria-label="Remove email">
                  <i class="bi bi-trash"></i>
                </button>
              </div>
            </div>
            <template data-repeater-template="wiz_emails">
              <div class="ppn-repeater-row" data-repeater-item>
                <select name="emails[__INDEX__][type]" class="form-select-custom ppn-repeater-type">
                  <option value="Personal" selected>Personal</option>
                  <option value="Work">Work</option>
                  <option value="Other">Other</option>
                </select>
                <div class="input-group-custom flex-grow-1">
                  <span class="input-group-text-custom"><i class="bi bi-envelope"></i></span>
                  <input type="email" name="emails[__INDEX__][address]" class="form-control-custom" placeholder="name@example.com">
                </div>
                <button type="button" class="table-btn-action delete" data-repeater-remove title="Remove email" aria-label="Remove email">
                  <i class="bi bi-trash"></i>
                </button>
              </div>
            </template>
          </div>

          <!-- Optional Collapsible Physical Address -->
          <div>
            <button type="button" class="btn-custom btn-custom-light btn-custom-sm" id="wiz-toggle-address-btn" aria-expanded="false">
              <i class="bi bi-geo-alt"></i> + Add Physical Address
            </button>

            <div id="wiz-address-section" class="mt-3" hidden>
              <div class="d-flex align-items-center justify-content-between mb-2">
                <label class="form-label-custom mb-0">Physical Addresses</label>
                <button type="button" class="btn-custom btn-custom-light btn-custom-sm" data-repeater-add="wiz_addresses">
                  <i class="bi bi-plus-lg"></i> Add Another Address
                </button>
              </div>

              <div class="d-flex flex-column gap-3" data-repeater="wiz_addresses">
                <div class="ppn-repeater-card" data-repeater-item data-address-card>
                  <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                    <select name="addresses[0][label]" class="form-select-custom form-control-custom-sm" style="max-width: 140px;">
                      <option value="Home" selected>Home</option>
                      <option value="Work">Work</option>
                      <option value="Other">Other</option>
                    </select>
                    <div class="d-flex align-items-center gap-2">
                      <a href="https://maps.google.com/?q=" target="_blank" rel="noopener"
                        class="text-decoration-none small fw-semibold text-muted-green" data-map-preview>
                        <i class="bi bi-geo-alt"></i> Preview on map
                      </a>
                      <button type="button" class="table-btn-action delete" data-repeater-remove title="Remove address" aria-label="Remove address">
                        <i class="bi bi-trash"></i>
                      </button>
                    </div>
                  </div>
                  <div class="row g-2">
                    <div class="col-12">
                      <input type="text" name="addresses[0][street]" class="form-control-custom" data-address-part placeholder="Street address">
                    </div>
                    <div class="col-md-6">
                      <input type="text" name="addresses[0][city]" class="form-control-custom" data-address-part placeholder="City">
                    </div>
                    <div class="col-md-6">
                      <input type="text" name="addresses[0][state]" class="form-control-custom" data-address-part placeholder="State / Region">
                    </div>
                    <div class="col-md-7">
                      <input type="text" name="addresses[0][country]" class="form-control-custom" data-address-part placeholder="Country">
                    </div>
                    <div class="col-md-5">
                      <input type="text" name="addresses[0][postal_code]" class="form-control-custom" data-address-part placeholder="Postal Code">
                    </div>
                  </div>
                </div>
              </div>

              <template data-repeater-template="wiz_addresses">
                <div class="ppn-repeater-card" data-repeater-item data-address-card>
                  <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                    <select name="addresses[__INDEX__][label]" class="form-select-custom form-control-custom-sm" style="max-width: 140px;">
                      <option value="Home" selected>Home</option>
                      <option value="Work">Work</option>
                      <option value="Other">Other</option>
                    </select>
                    <div class="d-flex align-items-center gap-2">
                      <a href="https://maps.google.com/?q=" target="_blank" rel="noopener"
                        class="text-decoration-none small fw-semibold text-muted-green" data-map-preview>
                        <i class="bi bi-geo-alt"></i> Preview on map
                      </a>
                      <button type="button" class="table-btn-action delete" data-repeater-remove title="Remove address" aria-label="Remove address">
                        <i class="bi bi-trash"></i>
                      </button>
                    </div>
                  </div>
                  <div class="row g-2">
                    <div class="col-12">
                      <input type="text" name="addresses[__INDEX__][street]" class="form-control-custom" data-address-part placeholder="Street address">
                    </div>
                    <div class="col-md-6">
                      <input type="text" name="addresses[__INDEX__][city]" class="form-control-custom" data-address-part placeholder="City">
                    </div>
                    <div class="col-md-6">
                      <input type="text" name="addresses[__INDEX__][state]" class="form-control-custom" data-address-part placeholder="State / Region">
                    </div>
                    <div class="col-md-7">
                      <input type="text" name="addresses[__INDEX__][country]" class="form-control-custom" data-address-part placeholder="Country">
                    </div>
                    <div class="col-md-5">
                      <input type="text" name="addresses[__INDEX__][postal_code]" class="form-control-custom" data-address-part placeholder="Postal Code">
                    </div>
                  </div>
                </div>
              </template>
            </div>
          </div>
        </div>

        <!-- STEP 3: Circles & Cadence -->
        <div class="ppn-wizard-panel" data-wizard-panel="3" hidden>
          <div class="mb-3">
            <h6 class="ppn-wizard-question">Where do they fit in your network?</h6>
            <p class="ppn-wizard-hint">Group them into circles, add tags, and choose how often to stay in touch.</p>
          </div>

          <!-- Circles Pill Grid -->
          <div class="mb-4" data-wiz-circle-widget>
            <label for="wiz-circle-search" class="form-label-custom">Circles <span class="text-muted-green fw-normal">(select all that apply)</span></label>
            <div class="input-group-custom mb-2">
              <span class="input-group-text-custom"><i class="bi bi-search"></i></span>
              <input type="search" id="wiz-circle-search" class="form-control-custom"
                placeholder="Search circles..." autocomplete="off">
              <button type="button" class="btn-custom btn-custom-light btn-custom-sm rounded-0" id="wiz-circle-search-clear"
                hidden aria-label="Clear circle search">
                <i class="bi bi-x-lg"></i>
              </button>
            </div>
            <div class="ppn-chip-group mb-2" id="wiz-circle-chips"></div>
            <div class="ppn-circle-grid" id="wiz-circles-grid">
              <div class="text-muted-green small">Loading circles from your database...</div>
            </div>
            <div class="ppn-overflow-bar mt-2" id="wiz-circles-overflow" hidden></div>
          </div>

          <!-- Tags -->
          <div class="mb-4" data-wiz-tag-widget>
            <label for="wiz-tag-input" class="form-label-custom">Tags</label>
            <div class="input-group-custom mb-2">
              <span class="input-group-text-custom"><i class="bi bi-tags"></i></span>
              <input type="text" id="wiz-tag-input" class="form-control-custom"
                placeholder="Search or type a tag and press Enter..." autocomplete="off">
              <button type="button" class="btn-custom btn-custom-secondary btn-custom-sm rounded-0" id="wiz-tag-add-btn">
                Add
              </button>
            </div>

            <div class="ppn-chip-group mb-2" id="wiz-tag-chips"></div>

            <div>
              <span class="text-muted-green small d-block mb-2">Quick suggestions:</span>
              <div class="ppn-chip-group" id="wiz-tag-suggestions">
                <span class="text-muted-green small">Loading tags from your database...</span>
              </div>
              <div class="ppn-overflow-bar mt-2" id="wiz-tags-overflow" hidden></div>
            </div>
          </div>

          <!-- Keep in Touch Cadence -->
          <div class="ppn-repeater-card">
            <div class="form-switch-custom mb-3">
              <input class="form-switch-input-custom" type="checkbox" id="wiz-cadence-enabled"
                name="cadence_enabled" value="1" checked>
              <label class="form-switch-label fw-semibold" for="wiz-cadence-enabled">
                Remind me to check in regularly
              </label>
            </div>

            <div id="wiz-cadence-fields" class="row g-3">
              <div class="col-md-6">
                <label for="wiz-cadence-select" class="form-label-custom">Check-In Cadence</label>
                <select id="wiz-cadence-select" name="cadence_days" class="form-select-custom">
                  <option value="circle_default" selected>Use primary circle default</option>
                  <option value="7">Every 7 days (Weekly)</option>
                  <option value="14">Every 14 days (Bi-weekly)</option>
                  <option value="30">Every 30 days (Monthly)</option>
                  <option value="60">Every 60 days (Bi-monthly)</option>
                  <option value="90">Every 90 days (Quarterly)</option>
                  <option value="180">Every 180 days (Twice a year)</option>
                  <option value="custom">Custom interval...</option>
                </select>
              </div>

              <div class="col-md-6">
                <label for="wiz-next-checkin" class="form-label-custom">Next Check-In Date</label>
                <div class="input-group-custom">
                  <span class="input-group-text-custom"><i class="bi bi-calendar4-event"></i></span>
                  <input type="text" id="wiz-next-checkin" name="next_checkin_date"
                    class="form-control-custom ppn-datepicker" placeholder="Auto-calculated or pick date">
                </div>
              </div>

              <div class="col-md-6">
                <label for="wiz-next-checkin-time" class="form-label-custom">Check-In Time (Optional)</label>
                <input type="time" id="wiz-next-checkin-time" name="next_checkin_time" class="form-control-custom">
                <div class="form-text text-muted-green fs-xs">Defaults to 10:00 AM if left blank.</div>
              </div>

              <div class="col-md-6" id="wiz-cadence-custom-wrap" hidden>
                <label for="wiz-cadence-custom-days" class="form-label-custom">Custom Interval (Days)</label>
                <input type="number" min="1" max="3650" id="wiz-cadence-custom-days" name="cadence_custom_days"
                  class="form-control-custom" placeholder="e.g. 45">
              </div>
            </div>
          </div>
        </div>

        <!-- STEP 4: Dates & Extras -->
        <div class="ppn-wizard-panel" data-wizard-panel="4" hidden>
          <div class="mb-3">
            <h6 class="ppn-wizard-question">Any important dates, socials, or personal details?</h6>
            <p class="ppn-wizard-hint">Everything here is optional — birthdays automatically trigger reminders.</p>
          </div>

          <!-- Key Dates -->
          <div class="row g-3 mb-4">
            <div class="col-md-6">
              <label for="wiz-birthday" class="form-label-custom">Birthday</label>
              <div class="input-group-custom">
                <span class="input-group-text-custom"><i class="bi bi-cake2"></i></span>
                <input type="text" id="wiz-birthday" name="birthday" class="form-control-custom ppn-datepicker"
                  placeholder="Select birthday">
              </div>
            </div>

            <div class="col-md-6">
              <label for="wiz-anniversary" class="form-label-custom">Anniversary</label>
              <div class="input-group-custom">
                <span class="input-group-text-custom"><i class="bi bi-calendar-heart"></i></span>
                <input type="text" id="wiz-anniversary" name="anniversary" class="form-control-custom ppn-datepicker"
                  placeholder="Select anniversary">
              </div>
            </div>
          </div>

          <!-- Social Media Profiles -->
          <div class="mb-4">
            <div class="d-flex align-items-center justify-content-between mb-2">
              <label class="form-label-custom mb-0">Social Media Profiles</label>
              <button type="button" class="btn-custom btn-custom-light btn-custom-sm" data-repeater-add="wiz_socials">
                <i class="bi bi-plus-lg"></i> Add Other
              </button>
            </div>
            <div class="row g-2 mb-2">
              <div class="col-md-6">
                <div class="input-group-custom">
                  <span class="input-group-text-custom"><i class="bi bi-linkedin"></i></span>
                  <input type="url" id="wiz-social-linkedin" name="socials[linkedin]" class="form-control-custom"
                    placeholder="https://linkedin.com/in/username">
                </div>
              </div>
              <div class="col-md-6">
                <div class="input-group-custom">
                  <span class="input-group-text-custom"><i class="bi bi-instagram"></i></span>
                  <input type="text" id="wiz-social-instagram" name="socials[instagram]" class="form-control-custom"
                    placeholder="Instagram handle or URL">
                </div>
              </div>
              <div class="col-md-6">
                <div class="input-group-custom">
                  <span class="input-group-text-custom"><i class="bi bi-twitter-x"></i></span>
                  <input type="text" id="wiz-social-x" name="socials[x]" class="form-control-custom"
                    placeholder="X (Twitter) handle or URL">
                </div>
              </div>
              <div class="col-md-6">
                <div class="input-group-custom">
                  <span class="input-group-text-custom"><i class="bi bi-globe"></i></span>
                  <input type="url" id="wiz-social-website" name="socials[website]" class="form-control-custom"
                    placeholder="Personal website URL">
                </div>
              </div>
            </div>

            <div class="d-flex flex-column gap-2" data-repeater="wiz_socials"></div>
            <template data-repeater-template="wiz_socials">
              <div class="ppn-repeater-row" data-repeater-item>
                <input type="text" name="extra_socials[__INDEX__][platform]" class="form-control-custom ppn-repeater-type"
                  placeholder="Platform">
                <input type="text" name="extra_socials[__INDEX__][url]" class="form-control-custom flex-grow-1"
                  placeholder="Profile URL or handle">
                <button type="button" class="table-btn-action delete" data-repeater-remove title="Remove profile" aria-label="Remove profile">
                  <i class="bi bi-trash"></i>
                </button>
              </div>
            </template>
          </div>

          <!-- Custom Attributes -->
          <div>
            <div class="d-flex align-items-center justify-content-between mb-2">
              <label class="form-label-custom mb-0">Custom Attributes</label>
              <button type="button" class="btn-custom btn-custom-light btn-custom-sm" data-repeater-add="wiz_custom_attributes">
                <i class="bi bi-plus-lg"></i> Add Field
              </button>
            </div>
            <datalist id="wiz-custom-field-suggestions">
              @foreach ($customSuggestions as $field)
                <option value="{{ $field }}">
              @endforeach
            </datalist>
            <div class="d-flex flex-column gap-2" data-repeater="wiz_custom_attributes">
              <div class="ppn-repeater-row" data-repeater-item>
                <input type="text" name="custom_attributes[0][name]" class="form-control-custom"
                  style="max-width: 240px;" list="wiz-custom-field-suggestions"
                  placeholder="Field (e.g. Dietary Restrictions)">
                <input type="text" name="custom_attributes[0][value]" class="form-control-custom flex-grow-1"
                  placeholder="Value">
                <button type="button" class="table-btn-action delete" data-repeater-remove title="Remove field" aria-label="Remove field">
                  <i class="bi bi-trash"></i>
                </button>
              </div>
            </div>
            <template data-repeater-template="wiz_custom_attributes">
              <div class="ppn-repeater-row" data-repeater-item>
                <input type="text" name="custom_attributes[__INDEX__][name]" class="form-control-custom"
                  style="max-width: 240px;" list="wiz-custom-field-suggestions"
                  placeholder="Field (e.g. Alma Mater)">
                <input type="text" name="custom_attributes[__INDEX__][value]" class="form-control-custom flex-grow-1"
                  placeholder="Value">
                <button type="button" class="table-btn-action delete" data-repeater-remove title="Remove field" aria-label="Remove field">
                  <i class="bi bi-trash"></i>
                </button>
              </div>
            </template>
          </div>
        </div>

        <!-- STEP 5: Review & Save -->
        <div class="ppn-wizard-panel" data-wizard-panel="5" hidden>
          <div class="mb-3">
            <h6 class="ppn-wizard-question" id="wiz-review-question">Ready to add them to your network?</h6>
            <p class="ppn-wizard-hint">Review what you entered below — click Edit on any section to jump back.</p>
          </div>

          <div id="wiz-review-summary" class="d-flex flex-column gap-3"></div>
        </div>

      </div>

      <div class="modal-footer justify-content-between">
        <div class="d-flex align-items-center gap-2">
          <button type="button" class="btn-custom btn-custom-light" id="wiz-btn-cancel" data-bs-dismiss="modal">Cancel</button>
          <button type="button" class="btn-custom btn-custom-light" id="wiz-btn-back" hidden>
            <i class="bi bi-arrow-left"></i> Back
          </button>
        </div>

        <div class="d-flex flex-wrap align-items-center gap-2">
          <span class="text-muted-green small me-1" id="wiz-step-counter">Step 1 of 5</span>
          <button type="button" class="btn-custom btn-custom-light" id="wiz-btn-save-now" data-wiz-submit="save-now" hidden>
            <i class="bi bi-check2"></i> Save Now
          </button>
          <button type="button" class="btn-custom btn-custom-primary" id="wiz-btn-next">
            Next <i class="bi bi-arrow-right"></i>
          </button>
          <button type="button" name="save_and_new" value="1" class="btn-custom btn-custom-secondary" id="wiz-btn-save-another" data-wiz-submit="save-another" hidden>
            <i class="bi bi-person-plus"></i> Save &amp; Add Another
          </button>
          <button type="button" class="btn-custom btn-custom-primary" id="wiz-btn-submit" data-wiz-submit="submit" hidden>
            <i class="bi bi-check-lg"></i> Save Contact
          </button>
        </div>
      </div>
    </form>
  </div>
</div>
<!-- END: Add New Contact Query Wizard Modal -->
