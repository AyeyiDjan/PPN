@php
  $contact = $contact ?? [];
  $isEdit = $isEdit ?? false;
  $circlesList = $circlesList ?? [];
  $tagsList = $tagsList ?? [];
  $customSuggestions = $ppn['custom_field_suggestions'] ?? [];

  $defaultAvatar = asset('assets/images/default-avatar.svg');
  $photoUrl = !empty($contact['photo_url'])
      ? $contact['photo_url']
      : (!empty($contact['photo']) ? asset($contact['photo']) : $defaultAvatar);

  $selectedCircleIds = array_map('intval', old('circle_ids', $contact['circle_ids'] ?? []));
  $selectedTags = old('tags', $contact['tags'] ?? []);
  $phones = old('phones', !empty($contact['phones']) ? $contact['phones'] : [['type' => 'Mobile', 'number' => '']]);
  $emails = old('emails', !empty($contact['emails']) ? $contact['emails'] : [['type' => 'Personal', 'address' => '']]);
  $addresses = old('addresses', !empty($contact['addresses']) ? $contact['addresses'] : [['label' => 'Home', 'street' => '', 'city' => '', 'state' => '', 'country' => '', 'postal_code' => '']]);
  $socials = old('socials', $contact['socials'] ?? []);
  $extraSocials = old('extra_socials', $contact['extra_socials'] ?? []);
  $customAttributes = old('custom_attributes', !empty($contact['custom_attributes']) ? $contact['custom_attributes'] : [['name' => '', 'value' => '']]);

  $cadenceEnabled = old('cadence_enabled', $contact['cadence_enabled'] ?? true);
  $cadenceDays = (string) old('cadence_days', $contact['cadence_days'] ?? 'circle_default');
  $cadenceCustomDays = old('cadence_custom_days', $contact['cadence_custom_days'] ?? '');
@endphp

<form action="{{ $formAction }}" method="POST" enctype="multipart/form-data" id="contact-form"
  data-contact-id="{{ $contact['id'] ?? '' }}"
  data-is-edit="{{ $isEdit ? '1' : '0' }}"
  data-redirect-url="{{ route('contacts.index') }}"
  class="pb-2" novalidate>
  <input type="hidden" name="remove_photo" id="contact-remove-photo-flag" value="0">

  <div id="contact-form-error" class="alert alert-danger d-none mb-3" role="alert"></div>

  <div class="row g-4 mb-4">

    <!-- Card 1: Core Identity -->
    <div class="col-12 col-lg-7">
      <div class="card border-light shadow-sm p-4 h-100">
        <div class="card-header mb-3">
          <h5 class="card-title mb-0">Core Identity</h5>
        </div>

        <!-- Profile Photograph -->
        <div class="ppn-avatar-upload mb-4">
          <img src="{{ $photoUrl }}" alt="Contact photograph" class="ppn-avatar-preview"
            id="contact-photo-preview" data-default-src="{{ $defaultAvatar }}"
            onerror="this.src=this.getAttribute('data-default-src')||''">
          <div class="flex-grow-1">
            <label for="contact-photo-url" class="form-label-custom">Profile Image URL</label>
            <div class="input-group-custom mb-1">
              <span class="input-group-text-custom"><i class="bi bi-image"></i></span>
              <input type="url" id="contact-photo-url" name="photo_url" class="form-control-custom"
                value="{{ old('photo_url', $contact['photo_url'] ?? '') }}"
                placeholder="https://example.com/photo.jpg">
              <button type="button" class="btn-custom btn-custom-outline-danger btn-custom-sm rounded-0" id="contact-photo-remove">
                <i class="bi bi-x-lg"></i> Clear
              </button>
            </div>
            <span class="text-muted-green small">Paste an external image URL (http/https) — no file upload needed.</span>
          </div>
        </div>

        <div class="row g-3">
          <div class="col-md-7">
            <label for="contact-full-name" class="form-label-custom">Full Name <span class="text-danger">*</span></label>
            <input type="text" id="contact-full-name" name="full_name"
              class="form-control-custom @error('full_name') is-invalid-custom @enderror"
              value="{{ old('full_name', $contact['full_name'] ?? '') }}"
              placeholder="e.g. Adaeze Okafor" required>
            @error('full_name')
              <div class="form-feedback-custom invalid-custom">
                <i class="bi bi-exclamation-circle-fill"></i> {{ $message }}
              </div>
            @enderror
          </div>

          <div class="col-md-5">
            <label for="contact-nickname" class="form-label-custom">Nickname / Preferred</label>
            <input type="text" id="contact-nickname" name="nickname" class="form-control-custom"
              value="{{ old('nickname', $contact['nickname'] ?? '') }}"
              placeholder="e.g. Ada">
          </div>

          <div class="col-md-4">
            <label for="contact-gender" class="form-label-custom">Gender</label>
            @php $selectedGender = old('gender', $contact['gender'] ?? ''); @endphp
            <select id="contact-gender" name="gender" class="form-select-custom">
              <option value="">Prefer not to say</option>
              <option value="Female" @selected($selectedGender === 'Female')>Female</option>
              <option value="Male" @selected($selectedGender === 'Male')>Male</option>
              <option value="Non-binary" @selected($selectedGender === 'Non-binary')>Non-binary</option>
              <option value="Other" @selected($selectedGender === 'Other')>Other</option>
            </select>
          </div>

          <div class="col-md-4">
            <label for="contact-company" class="form-label-custom">Company / Organization</label>
            <input type="text" id="contact-company" name="company" class="form-control-custom"
              value="{{ old('company', $contact['company'] ?? '') }}"
              placeholder="e.g. Paystack Partners">
          </div>

          <div class="col-md-4">
            <label for="contact-job-title" class="form-label-custom">Role / Title</label>
            <input type="text" id="contact-job-title" name="job_title" class="form-control-custom"
              value="{{ old('job_title', $contact['job_title'] ?? '') }}"
              placeholder="e.g. Product Lead">
          </div>

          <div class="col-md-6">
            <label for="contact-birthday" class="form-label-custom">Birthday</label>
            <div class="input-group-custom">
              <span class="input-group-text-custom"><i class="bi bi-cake2"></i></span>
              <input type="text" id="contact-birthday" name="birthday" class="form-control-custom ppn-datepicker"
                value="{{ old('birthday', $contact['birthday'] ?? '') }}"
                placeholder="Select birthday">
            </div>
          </div>

          <div class="col-md-6">
            <label for="contact-anniversary" class="form-label-custom">Anniversary</label>
            <div class="input-group-custom">
              <span class="input-group-text-custom"><i class="bi bi-calendar-heart"></i></span>
              <input type="text" id="contact-anniversary" name="anniversary" class="form-control-custom ppn-datepicker"
                value="{{ old('anniversary', $contact['anniversary'] ?? '') }}"
                placeholder="Select anniversary">
            </div>
          </div>

          <div class="col-12">
            <label for="contact-bio" class="form-label-custom">Contextual Bio ("How we met")</label>
            <textarea id="contact-bio" name="bio" class="form-control-custom" rows="3"
              placeholder="Where you met, shared context, or key personal details...">{{ old('bio', $contact['bio'] ?? '') }}</textarea>
          </div>
        </div>
      </div>
    </div>

    <!-- Right Column: Circles, Tags & Keep-in-Touch Cadence -->
    <div class="col-12 col-lg-5 d-flex flex-column gap-4">

      <!-- Card 2: Circles & Tags -->
      <div class="card border-light shadow-sm p-4">
        <div class="card-header mb-3">
          <h5 class="card-title mb-0">Circles &amp; Tags</h5>
          <div class="d-flex gap-2">
            <button type="button" class="btn-custom btn-custom-light btn-custom-sm"
              data-open-modal="#circleModal" data-mode="create">
              <i class="bi bi-plus-lg"></i> Circle
            </button>
            <button type="button" class="btn-custom btn-custom-light btn-custom-sm"
              data-open-modal="#tagModal" data-mode="create">
              <i class="bi bi-plus-lg"></i> Tag
            </button>
          </div>
        </div>

        <label for="contact-circle-search" class="form-label-custom">Circles <span class="text-muted-green fw-normal">(select all that apply)</span></label>
        <div class="input-group-custom mb-2">
          <span class="input-group-text-custom"><i class="bi bi-search"></i></span>
          <input type="search" id="contact-circle-search" class="form-control-custom"
            placeholder="Search circles..." autocomplete="off">
        </div>
        <div class="row g-2 mb-2" id="contact-circles-list">
          @forelse ($circlesList as $circle)
            <div class="col-6" data-circle-col data-circle-name="{{ strtolower($circle['name'] ?? '') }}">
              <div class="form-check-custom mb-0">
                <input class="form-check-input-custom" type="checkbox"
                  name="circle_ids[]"
                  value="{{ $circle['id'] }}"
                  id="circle-opt-{{ $circle['id'] }}"
                  @checked(in_array((int) $circle['id'], $selectedCircleIds, true))>
                <label class="form-check-label d-inline-flex align-items-center gap-2" for="circle-opt-{{ $circle['id'] }}">
                  <span class="legend-dot" style="background-color: {{ $circle['color'] }};"></span>
                  <span>{{ $circle['name'] }}</span>
                </label>
              </div>
            </div>
          @empty
            <div class="col-12 text-muted-green small">No circles created yet. Click "+ Circle" above to add one.</div>
          @endforelse
        </div>
        <div class="ppn-overflow-bar mb-4 mt-2" id="contact-circles-overflow" hidden></div>

        <label for="contact-tag-input" class="form-label-custom">Tags</label>
        <div class="input-group-custom mb-2">
          <span class="input-group-text-custom"><i class="bi bi-tags"></i></span>
          <input type="text" id="contact-tag-input" class="form-control-custom"
            placeholder="Search or type a tag and press Enter..." autocomplete="off">
          <button type="button" class="btn-custom btn-custom-secondary btn-custom-sm rounded-0" id="contact-tag-add-btn">
            Add
          </button>
        </div>

        <div class="ppn-chip-group mb-3" id="contact-tag-chips">
          @foreach ($selectedTags as $tag)
            <span class="ppn-chip active" data-tag-chip="{{ $tag }}">
              <span>{{ $tag }}</span>
              <button type="button" class="ppn-chip-remove text-white" aria-label="Remove tag">&times;</button>
              <input type="hidden" name="tags[]" value="{{ $tag }}">
            </span>
          @endforeach
        </div>

        <div>
          <span class="text-muted-green small d-block mb-2">Quick suggestions:</span>
          <div class="ppn-chip-group" id="contact-tag-suggestions">
            @forelse ($tagsList as $suggestion)
              <button type="button" class="ppn-chip border-1" data-tag-suggestion="{{ $suggestion['name'] }}">
                <span class="legend-dot" style="background-color: {{ $suggestion['color'] }};"></span>
                <span>{{ $suggestion['name'] }}</span>
              </button>
            @empty
              <span class="text-muted-green small">No saved tags yet. Type a tag above or click "+ Tag".</span>
            @endforelse
          </div>
          <div class="ppn-overflow-bar mt-2" id="contact-tags-overflow" hidden></div>
        </div>
      </div>

      <!-- Card 3: Keep in Touch Cadence -->
      <div class="card border-light shadow-sm p-4 flex-grow-1">
        <div class="card-header mb-3">
          <h5 class="card-title mb-0">Keep in Touch</h5>
        </div>

        <div class="form-switch-custom mb-3">
          <input class="form-switch-input-custom" type="checkbox" id="contact-cadence-enabled"
            name="cadence_enabled" value="1" @checked($cadenceEnabled)>
          <label class="form-switch-label" for="contact-cadence-enabled">
            Remind me to check in regularly
          </label>
        </div>

        <div id="contact-cadence-fields" @if(!$cadenceEnabled) hidden @endif>
          <div class="mb-3">
            <label for="contact-cadence-select" class="form-label-custom">Check-In Cadence</label>
            <select id="contact-cadence-select" name="cadence_days" class="form-select-custom">
              <option value="circle_default" @selected($cadenceDays === 'circle_default')>Use primary circle default</option>
              <option value="7" @selected($cadenceDays === '7')>Every 7 days (Weekly)</option>
              <option value="14" @selected($cadenceDays === '14')>Every 14 days (Bi-weekly)</option>
              <option value="30" @selected($cadenceDays === '30')>Every 30 days (Monthly)</option>
              <option value="60" @selected($cadenceDays === '60')>Every 60 days (Bi-monthly)</option>
              <option value="90" @selected($cadenceDays === '90')>Every 90 days (Quarterly)</option>
              <option value="180" @selected($cadenceDays === '180')>Every 180 days (Twice a year)</option>
              <option value="custom" @selected($cadenceDays === 'custom')>Custom interval...</option>
            </select>
          </div>

          <div class="mb-3" id="contact-cadence-custom-wrap" @if($cadenceDays !== 'custom') hidden @endif>
            <label for="contact-cadence-custom-days" class="form-label-custom">Custom Interval (Days)</label>
            <input type="number" min="1" max="3650" id="contact-cadence-custom-days" name="cadence_custom_days"
              class="form-control-custom" value="{{ $cadenceCustomDays }}" placeholder="e.g. 45">
          </div>

          <div class="mb-3">
            <label for="contact-next-checkin" class="form-label-custom">Next Check-In Date</label>
            <div class="input-group-custom">
              <span class="input-group-text-custom"><i class="bi bi-calendar4-event"></i></span>
              <input type="text" id="contact-next-checkin" name="next_checkin_date"
                class="form-control-custom ppn-datepicker"
                value="{{ old('next_checkin_date', $contact['next_checkin_date'] ?? '') }}"
                placeholder="Auto-calculated or pick date">
            </div>
          </div>

          <div class="mb-0">
            <label for="contact-next-checkin-time" class="form-label-custom">Check-In Time (Optional)</label>
            <input type="time" id="contact-next-checkin-time" name="next_checkin_time"
              class="form-control-custom"
              value="{{ old('next_checkin_time', $contact['next_checkin_time'] ?? '') }}">
            <div class="form-text text-muted-green fs-xs">Defaults to 10:00 AM if left blank.</div>
          </div>
        </div>
      </div>

    </div>

    <!-- Card 4: Phone Numbers -->
    <div class="col-12 col-lg-6">
      <div class="card border-light shadow-sm p-4 h-100">
        <div class="card-header mb-3">
          <h5 class="card-title mb-0">Phone Numbers</h5>
          <button type="button" class="btn-custom btn-custom-light btn-custom-sm" data-repeater-add="phones">
            <i class="bi bi-plus-lg"></i> Add Phone
          </button>
        </div>

        <div class="d-flex flex-column gap-2" data-repeater="phones">
          @foreach ($phones as $i => $phone)
            <div class="ppn-repeater-row" data-repeater-item>
              <select name="phones[{{ $i }}][type]" class="form-select-custom ppn-repeater-type">
                @foreach (['Mobile', 'WhatsApp', 'Work', 'Home', 'Other'] as $type)
                  <option value="{{ $type }}" @selected(($phone['type'] ?? 'Mobile') === $type)>{{ $type }}</option>
                @endforeach
              </select>
              <div class="input-group-custom flex-grow-1">
                <span class="input-group-text-custom"><i class="bi bi-telephone"></i></span>
                <input type="tel" name="phones[{{ $i }}][number]" class="form-control-custom"
                  value="{{ $phone['number'] ?? '' }}" placeholder="+234 800 000 0000">
              </div>
              <button type="button" class="table-btn-action delete" data-repeater-remove title="Remove phone" aria-label="Remove phone">
                <i class="bi bi-trash"></i>
              </button>
            </div>
          @endforeach
        </div>

        <template data-repeater-template="phones">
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
    </div>

    <!-- Card 5: Email Addresses -->
    <div class="col-12 col-lg-6">
      <div class="card border-light shadow-sm p-4 h-100">
        <div class="card-header mb-3">
          <h5 class="card-title mb-0">Email Addresses</h5>
          <button type="button" class="btn-custom btn-custom-light btn-custom-sm" data-repeater-add="emails">
            <i class="bi bi-plus-lg"></i> Add Email
          </button>
        </div>

        <div class="d-flex flex-column gap-2" data-repeater="emails">
          @foreach ($emails as $i => $email)
            <div class="ppn-repeater-row" data-repeater-item>
              <select name="emails[{{ $i }}][type]" class="form-select-custom ppn-repeater-type">
                @foreach (['Personal', 'Work', 'Other'] as $type)
                  <option value="{{ $type }}" @selected(($email['type'] ?? 'Personal') === $type)>{{ $type }}</option>
                @endforeach
              </select>
              <div class="input-group-custom flex-grow-1">
                <span class="input-group-text-custom"><i class="bi bi-envelope"></i></span>
                <input type="email" name="emails[{{ $i }}][address]" class="form-control-custom"
                  value="{{ $email['address'] ?? '' }}" placeholder="name@example.com">
              </div>
              <button type="button" class="table-btn-action delete" data-repeater-remove title="Remove email" aria-label="Remove email">
                <i class="bi bi-trash"></i>
              </button>
            </div>
          @endforeach
        </div>

        <template data-repeater-template="emails">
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
    </div>

    <!-- Card 6: Physical Addresses -->
    <div class="col-12 col-lg-6">
      <div class="card border-light shadow-sm p-4 h-100">
        <div class="card-header mb-3">
          <h5 class="card-title mb-0">Physical Addresses</h5>
          <button type="button" class="btn-custom btn-custom-light btn-custom-sm" data-repeater-add="addresses">
            <i class="bi bi-plus-lg"></i> Add Address
          </button>
        </div>

        <div class="d-flex flex-column gap-3" data-repeater="addresses">
          @foreach ($addresses as $i => $addr)
            <div class="ppn-repeater-card" data-repeater-item data-address-card>
              <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                <select name="addresses[{{ $i }}][label]" class="form-select-custom form-control-custom-sm" style="max-width: 140px;">
                  @foreach (['Home', 'Work', 'Other'] as $label)
                    <option value="{{ $label }}" @selected(($addr['label'] ?? 'Home') === $label)>{{ $label }}</option>
                  @endforeach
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
                  <input type="text" name="addresses[{{ $i }}][street]" class="form-control-custom" data-address-part
                    value="{{ $addr['street'] ?? '' }}" placeholder="Street address">
                </div>
                <div class="col-md-6">
                  <input type="text" name="addresses[{{ $i }}][city]" class="form-control-custom" data-address-part
                    value="{{ $addr['city'] ?? '' }}" placeholder="City">
                </div>
                <div class="col-md-6">
                  <input type="text" name="addresses[{{ $i }}][state]" class="form-control-custom" data-address-part
                    value="{{ $addr['state'] ?? '' }}" placeholder="State / Region">
                </div>
                <div class="col-md-7">
                  <input type="text" name="addresses[{{ $i }}][country]" class="form-control-custom" data-address-part
                    value="{{ $addr['country'] ?? '' }}" placeholder="Country">
                </div>
                <div class="col-md-5">
                  <input type="text" name="addresses[{{ $i }}][postal_code]" class="form-control-custom" data-address-part
                    value="{{ $addr['postal_code'] ?? '' }}" placeholder="Postal Code">
                </div>
              </div>
            </div>
          @endforeach
        </div>

        <template data-repeater-template="addresses">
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

    <!-- Card 7: Social Media Profiles -->
    <div class="col-12 col-lg-6">
      <div class="card border-light shadow-sm p-4 h-100">
        <div class="card-header mb-3">
          <h5 class="card-title mb-0">Social Media Profiles</h5>
          <button type="button" class="btn-custom btn-custom-light btn-custom-sm" data-repeater-add="socials">
            <i class="bi bi-plus-lg"></i> Add Other
          </button>
        </div>

        <div class="d-flex flex-column gap-2 mb-3">
          <div class="input-group-custom">
            <span class="input-group-text-custom"><i class="bi bi-linkedin"></i></span>
            <input type="url" name="socials[linkedin]" class="form-control-custom"
              value="{{ $socials['linkedin'] ?? '' }}" placeholder="https://linkedin.com/in/username">
          </div>
          <div class="input-group-custom">
            <span class="input-group-text-custom"><i class="bi bi-instagram"></i></span>
            <input type="text" name="socials[instagram]" class="form-control-custom"
              value="{{ $socials['instagram'] ?? '' }}" placeholder="Instagram handle or URL">
          </div>
          <div class="input-group-custom">
            <span class="input-group-text-custom"><i class="bi bi-twitter-x"></i></span>
            <input type="text" name="socials[x]" class="form-control-custom"
              value="{{ $socials['x'] ?? '' }}" placeholder="X (Twitter) handle or URL">
          </div>
          <div class="input-group-custom">
            <span class="input-group-text-custom"><i class="bi bi-facebook"></i></span>
            <input type="text" name="socials[facebook]" class="form-control-custom"
              value="{{ $socials['facebook'] ?? '' }}" placeholder="Facebook profile URL">
          </div>
          <div class="input-group-custom">
            <span class="input-group-text-custom"><i class="bi bi-globe"></i></span>
            <input type="url" name="socials[website]" class="form-control-custom"
              value="{{ $socials['website'] ?? '' }}" placeholder="Personal website URL">
          </div>
        </div>

        <div class="d-flex flex-column gap-2" data-repeater="socials">
          @foreach ($extraSocials as $i => $social)
            <div class="ppn-repeater-row" data-repeater-item>
              <input type="text" name="extra_socials[{{ $i }}][platform]" class="form-control-custom ppn-repeater-type"
                value="{{ $social['platform'] ?? '' }}" placeholder="Platform">
              <input type="text" name="extra_socials[{{ $i }}][url]" class="form-control-custom flex-grow-1"
                value="{{ $social['url'] ?? '' }}" placeholder="Profile URL or handle">
              <button type="button" class="table-btn-action delete" data-repeater-remove title="Remove profile" aria-label="Remove profile">
                <i class="bi bi-trash"></i>
              </button>
            </div>
          @endforeach
        </div>

        <template data-repeater-template="socials">
          <div class="ppn-repeater-row" data-repeater-item>
            <input type="text" name="extra_socials[__INDEX__][platform]" class="form-control-custom ppn-repeater-type" placeholder="Platform">
            <input type="text" name="extra_socials[__INDEX__][url]" class="form-control-custom flex-grow-1" placeholder="Profile URL or handle">
            <button type="button" class="table-btn-action delete" data-repeater-remove title="Remove profile" aria-label="Remove profile">
              <i class="bi bi-trash"></i>
            </button>
          </div>
        </template>
      </div>
    </div>

    <!-- Card 8: Custom Attributes -->
    <div class="col-12">
      <div class="card border-light shadow-sm p-4">
        <div class="card-header mb-3">
          <div>
            <h5 class="card-title mb-0">Custom Attributes</h5>
            <p class="text-muted-green small mb-0">Ad-hoc details like dietary restrictions, alma mater, children's names, or favorite coffee.</p>
          </div>
          <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn-custom btn-custom-light btn-custom-sm"
              data-open-modal="#customFieldModal" data-mode="create">
              <i class="bi bi-sliders"></i> Define Attribute
            </button>
            <button type="button" class="btn-custom btn-custom-light btn-custom-sm" data-repeater-add="custom_attributes">
              <i class="bi bi-plus-lg"></i> Add Custom Field
            </button>
          </div>
        </div>

        <datalist id="ppn-custom-field-suggestions">
          @foreach ($customSuggestions as $field)
            <option value="{{ $field }}">
          @endforeach
        </datalist>

        <div class="d-flex flex-column gap-2" data-repeater="custom_attributes">
          @foreach ($customAttributes as $i => $attr)
            <div class="ppn-repeater-row" data-repeater-item>
              <input type="text" name="custom_attributes[{{ $i }}][name]" class="form-control-custom"
                style="max-width: 260px;" list="ppn-custom-field-suggestions"
                value="{{ $attr['name'] ?? '' }}" placeholder="Field name (e.g. Dietary Restrictions)">
              <input type="text" name="custom_attributes[{{ $i }}][value]" class="form-control-custom flex-grow-1"
                value="{{ $attr['value'] ?? '' }}" placeholder="Value">
              <button type="button" class="table-btn-action delete" data-repeater-remove title="Remove field" aria-label="Remove field">
                <i class="bi bi-trash"></i>
              </button>
            </div>
          @endforeach
        </div>

        <template data-repeater-template="custom_attributes">
          <div class="ppn-repeater-row" data-repeater-item>
            <input type="text" name="custom_attributes[__INDEX__][name]" class="form-control-custom"
              style="max-width: 260px;" list="ppn-custom-field-suggestions"
              placeholder="Field name (e.g. Alma Mater)">
            <input type="text" name="custom_attributes[__INDEX__][value]" class="form-control-custom flex-grow-1"
              placeholder="Value">
            <button type="button" class="table-btn-action delete" data-repeater-remove title="Remove field" aria-label="Remove field">
              <i class="bi bi-trash"></i>
            </button>
          </div>
        </template>
      </div>
    </div>

  </div>

  <!-- Sticky Action Bar -->
  <div class="ppn-sticky-actions">
    <a href="{{ route('contacts.index') }}" class="btn-custom btn-custom-light">
      Cancel
    </a>
    <div class="d-flex flex-wrap gap-2">
      @if (!$isEdit)
        <button type="submit" name="save_and_new" value="1" class="btn-custom btn-custom-secondary">
          <i class="bi bi-person-plus"></i> Save &amp; Add Another
        </button>
      @endif
      <button type="submit" class="btn-custom btn-custom-primary">
        <i class="bi bi-check-lg"></i> {{ $isEdit ? 'Save Changes' : 'Save Contact' }}
      </button>
    </div>
  </div>
</form>
