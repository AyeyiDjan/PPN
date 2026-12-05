@php
  $circlesList = $ppn['circles'] ?? [];
@endphp

<!-- START: Import Contacts Modal -->
<div class="modal fade ppn-modal" id="importContactsModal" tabindex="-1" aria-labelledby="importContactsModalTitle"
  aria-hidden="true" data-default-title="Import Contacts" data-edit-title="Import Contacts"
  data-default-submit="Upload & Preview" data-edit-submit="Upload & Preview">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form class="modal-content" action="{{ route('data.import') }}" method="POST" enctype="multipart/form-data">
      @csrf

      <div class="modal-header">
        <div class="d-flex align-items-center gap-2">
          <span class="ppn-modal-icon bg-forest-light text-lime">
            <i class="bi bi-file-earmark-arrow-up-fill"></i>
          </span>
          <div>
            <h5 class="modal-title mb-0" id="importContactsModalTitle">Import Contacts</h5>
            <span class="text-muted-green small">Bulk import from Google Contacts or Apple Contacts (.csv / .vcf).</span>
          </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body">
        <div class="row g-3">
          <div class="col-md-6">
            <label for="import-source" class="form-label-custom">Source Preset</label>
            <select id="import-source" name="source" class="form-select-custom">
              <option value="google">Google Contacts (CSV / vCard)</option>
              <option value="apple">Apple Contacts (vCard .vcf)</option>
              <option value="generic">Generic CSV / vCard</option>
            </select>
          </div>

          <div class="col-md-6">
            <label for="import-default-circle" class="form-label-custom">Default Circle (Optional)</label>
            <select id="import-default-circle" name="default_circle" class="form-select-custom">
              <option value="">Assign during mapping</option>
              @foreach ($circlesList as $circle)
                <option value="{{ $circle['name'] }}">{{ $circle['name'] }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-12">
            <label class="form-label-custom">Contacts File (.csv or .vcf) <span class="text-danger">*</span></label>
            <div class="ppn-dropzone" data-dropzone>
              <input type="file" name="import_file" accept=".csv,.vcf,text/csv,text/vcard" class="d-none" data-dropzone-input required>
              <i class="bi bi-filetype-csv fs-2 text-muted-green d-block mb-1"></i>
              <div class="fw-semibold text-main small">Drop your CSV or vCard (.vcf) file here, or click to browse</div>
              <div class="text-muted-green small">You will preview field mapping and duplicates before saving</div>
            </div>
            <div class="ppn-file-list mt-2" data-dropzone-list></div>
          </div>

          <div class="col-12">
            <label for="import-duplicate-mode" class="form-label-custom">Duplicate Handling</label>
            <select id="import-duplicate-mode" name="duplicate_mode" class="form-select-custom">
              <option value="ask" selected>Ask me for each possible match</option>
              <option value="merge">Merge matching emails/phones automatically</option>
              <option value="skip">Skip duplicate contacts</option>
            </select>
          </div>
        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn-custom btn-custom-light" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn-custom btn-custom-primary" data-modal-submit>
          <i class="bi bi-arrow-right"></i> Upload &amp; Preview
        </button>
      </div>
    </form>
  </div>
</div>
<!-- END: Import Contacts Modal -->
