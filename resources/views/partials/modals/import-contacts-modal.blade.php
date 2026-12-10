<!-- START: Import Contacts Modal -->
<div class="modal fade ppn-modal" id="importContactsModal" tabindex="-1" aria-labelledby="importContactsModalTitle"
  aria-hidden="true" data-default-title="Import Contacts" data-edit-title="Import Contacts"
  data-default-submit="Import Contacts" data-edit-submit="Import Contacts">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form id="import-contacts-form" class="modal-content" action="/api/v1/contacts/import"
      data-import-endpoint="/api/v1/contacts/import"
      data-prepare-endpoint="/api/v1/contacts/import/prepare"
      data-batch-endpoint="/api/v1/contacts/import/batches"
      method="POST" enctype="multipart/form-data" novalidate>
      @csrf

      <div class="modal-header">
        <div class="d-flex align-items-center gap-2">
          <span class="ppn-modal-icon bg-forest-light text-lime">
            <i class="bi bi-file-earmark-arrow-up-fill"></i>
          </span>
          <div>
            <h5 class="modal-title mb-0" id="importContactsModalTitle">Import Contacts</h5>
            <span class="text-muted-green small">Download a live spreadsheet template (.xlsx / .csv) or upload a vCard (.vcf) export from Apple/Google Contacts.</span>
          </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body">
        <!-- Step 1: Download Template -->
        <div class="ppn-import-template-box mb-3">
          <div class="d-flex flex-wrap align-items-start justify-content-between gap-3">
            <div>
              <h6 class="fw-bold text-main mb-1">1. Download Template</h6>
              <p class="text-muted-green small mb-2">
                Required field: <strong>Full Name *</strong>. All other columns are optional.
                The Excel template includes live dropdowns for your database <strong>Circles</strong> and <strong>Tags</strong>, plus a <strong>(None)</strong> option if you prefer not to assign one.
              </p>
            </div>
            <div class="d-flex flex-wrap gap-2">
              <button type="button" id="import-download-xlsx" class="btn-custom btn-custom-primary btn-custom-sm"
                data-template-url="/api/v1/contacts/import/template?format=xlsx">
                <i class="bi bi-file-earmark-spreadsheet"></i> Download Excel Template (.xlsx)
              </button>
              <button type="button" id="import-download-csv" class="btn-custom btn-custom-light btn-custom-sm"
                data-template-url="/api/v1/contacts/import/template?format=csv">
                <i class="bi bi-filetype-csv"></i> Download CSV Template (.csv)
              </button>
            </div>
          </div>
        </div>

        <div id="import-loading-panel" class="ppn-import-loading d-none mb-3" role="status" aria-live="polite">
          <div class="d-flex align-items-center justify-content-between gap-2">
            <div class="d-flex align-items-center gap-2 min-w-0">
              <span class="spinner-border spinner-border-sm text-forest flex-shrink-0" aria-hidden="true"></span>
              <span id="import-progress-text" class="text-truncate">Uploading file...</span>
            </div>
            <div class="d-flex align-items-center gap-2 flex-shrink-0">
              <span id="import-progress-percent" class="fw-bold small">0%</span>
              <button type="button" id="import-cancel-btn" class="btn-custom btn-custom-light btn-custom-sm text-danger">
                <i class="bi bi-x-circle"></i> Cancel
              </button>
            </div>
          </div>
          <div class="progress ppn-import-progress mt-2">
            <div id="import-progress-bar" class="progress-bar" role="progressbar" style="width: 0%"
              aria-valuenow="0" aria-valuemin="0" aria-valuemax="100"></div>
          </div>
          <div id="import-progress-sub" class="text-muted-green small mt-1"></div>
        </div>

        <div id="import-api-alert" class="alert d-none mb-3" role="alert"></div>
        <div id="import-results-panel" class="d-none mb-3"></div>

        <!-- Step 2: Upload Filled Template -->
        <div class="row g-3">
          <div class="col-12">
            <label for="import-file-input" class="form-label-custom">
              2. Upload Completed Template or vCard (.xlsx, .csv, or .vcf) <span class="text-danger">*</span>
            </label>
            <div class="ppn-dropzone" data-dropzone>
              <input type="file" id="import-file-input" name="import_file"
                accept=".xlsx,.csv,.vcf,text/csv,text/vcard,text/x-vcard,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                class="d-none" data-dropzone-input>
              <i class="bi bi-file-earmark-arrow-up fs-2 text-muted-green d-block mb-1"></i>
              <div class="fw-semibold text-main small">Drop your .xlsx, .csv, or .vcf file here, or click to browse</div>
              <div class="text-muted-green small">Template guidance rows are skipped automatically; .vcf contacts without a name are imported using their phone/email and can be edited anytime afterward</div>
            </div>
            <div class="ppn-file-list mt-2" data-dropzone-list></div>

            <!-- Client-Side vCard (.vcf) Preview -->
            <div id="import-vcf-preview" class="ppn-import-preview d-none mt-3" aria-live="polite">
              <div class="ppn-import-preview-header">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                  <div class="fw-bold text-main small d-flex align-items-center gap-2">
                    <i class="bi bi-person-lines-fill text-forest"></i>
                    <span>Contacts Preview</span>
                  </div>
                  <div id="import-preview-badges" class="d-flex flex-wrap align-items-center gap-1"></div>
                </div>
                <div class="ppn-import-preview-toolbar mt-2">
                  <input type="search" id="import-preview-search" class="form-control-custom ppn-import-preview-search"
                    placeholder="Search preview by name, phone, email, company..." autocomplete="off">
                  <button type="button" id="import-preview-nameless-toggle" class="ppn-chip d-none" aria-pressed="false">
                    <i class="bi bi-tag"></i>
                    <span>No name only</span>
                  </button>
                </div>
              </div>

              <div id="import-preview-status" class="text-muted-green small py-3 px-3 text-center d-none"></div>

              <div class="ppn-import-preview-table-wrap">
                <table class="table-custom ppn-import-preview-table">
                  <thead>
                    <tr>
                      <th>#</th>
                      <th>Contact</th>
                      <th>Phone</th>
                      <th>Email</th>
                    </tr>
                  </thead>
                  <tbody id="import-preview-tbody"></tbody>
                </table>
              </div>

              <div id="import-preview-footer" class="ppn-import-preview-footer d-none">
                <span id="import-preview-range" class="table-pagination-info small"></span>
                <div class="d-flex align-items-center gap-1">
                  <button type="button" id="import-preview-prev" class="btn-custom btn-custom-light btn-custom-sm">
                    <i class="bi bi-chevron-left"></i> Prev
                  </button>
                  <button type="button" id="import-preview-next" class="btn-custom btn-custom-light btn-custom-sm">
                    Next <i class="bi bi-chevron-right"></i>
                  </button>
                </div>
              </div>
            </div>
          </div>

          <div class="col-md-4">
            <label for="import-default-circle" class="form-label-custom">Default Circle (Optional)</label>
            <select id="import-default-circle" name="default_circle_id" class="form-select-custom">
              <option value="">None (use file values only)</option>
            </select>
            <div class="form-text small">Applied only when a row's Circle cell is blank (not when set to (None)).</div>
          </div>

          <div class="col-md-4">
            <label for="import-default-tag" class="form-label-custom">Default Tag (Optional)</label>
            <select id="import-default-tag" name="default_tag_id" class="form-select-custom">
              <option value="">None (use file values only)</option>
            </select>
            <div class="form-text small">Applied only when a row's Tag cell is blank (not when set to (None)).</div>
          </div>

          <div class="col-md-4">
            <label for="import-duplicate-mode" class="form-label-custom">Duplicate Handling</label>
            <select id="import-duplicate-mode" name="duplicate_mode" class="form-select-custom">
              <option value="skip" selected>Skip existing contacts</option>
              <option value="update">Update matching contacts</option>
              <option value="allow">Import anyway (allow duplicates)</option>
            </select>
            <div class="form-text small">Matches existing contacts by email address or full name.</div>
          </div>
        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn-custom btn-custom-light" data-bs-dismiss="modal">Close</button>
        <button type="submit" id="import-submit-btn" class="btn-custom btn-custom-primary">
          <i class="bi bi-cloud-arrow-up-fill"></i> Import Contacts
        </button>
      </div>
    </form>
  </div>
</div>
<!-- END: Import Contacts Modal -->
