# PPN Contacts API Reference (v1)

> **SRS Alignment:** `[FR-1.1]` Core Identity, `[FR-1.2]` Contact Information, `[FR-1.3]` One-Tap Browser Actions, `[FR-1.4]` Circles & Tags, `[FR-1.5]` Custom Attributes, `[FR-1.7]` Global Search & Filtering, `[FR-3.2]` Keep in Touch Cadence, `[NFR-03]` Encrypted Photo Storage.
> **Auth Required:** All endpoints require an authenticated, unlocked session (`Authorization: Bearer <token>` or `ppn_access_token` cookie).

---

## 1. Endpoints Overview

| Method | Path | Function |
|---|---|---|
| `GET` | `/api/v1/contacts` | Paginated contact directory with full-text search & multi-criteria filtering |
| `GET` | `/api/v1/contacts/search` | Instant quick search returning grouped matches (`contacts`, `circles`, `tags`) |
| `POST` | `/api/v1/contacts` | Create a new contact (JSON or `multipart/form-data` with optional encrypted photo) |
| `GET` | `/api/v1/contacts/{id}` | Retrieve full contact profile including one-tap `quick_actions` |
| `PUT` / `PATCH` | `/api/v1/contacts/{id}` | Full or partial update of a contact and any provided nested relations |
| `DELETE` | `/api/v1/contacts/{id}` | Delete a contact and its encrypted photo |
| `POST` | `/api/v1/contacts/{id}/photo` | Upload or replace encrypted contact photograph |
| `GET` | `/api/v1/contacts/{id}/photo` | Stream decrypted contact photograph (`Cache-Control: private, no-store`) |
| `DELETE` | `/api/v1/contacts/{id}/photo` | Remove contact photograph |

---

## 2. List & Filter Contacts

- **Method & Path:** `GET /api/v1/contacts`
- **Function:** Returns paginated contacts matching full-text search and multi-criteria filters.

**Query Parameters:**
- `q`: Search across `full_name`, `nickname`, `company`, `job_title`, `bio`, phone numbers, email addresses, address fields (`street`, `city`, `state`, `country`), circle names, tag names, and custom attributes.
- `circle_id`: Single or comma-separated circle IDs (e.g. `1,2`)
- `circle`: Single or comma-separated circle names or slugs (e.g. `Work,Close Friends`)
- `tag_id`: Single or comma-separated tag IDs
- `tag`: Single or comma-separated tag names or slugs (e.g. `Investor,Lagos`)
- `location`: Matches address `city`, `state`, or `country`
- `company`: Matches `company`
- `gender`: Exact match on `gender`
- `favorite`: Boolean (`true` / `false` / `1` / `0`)
- `birthday_month`: Integer `1..12`
- `sort`: `name_asc` (default), `name_desc`, `recent`, `oldest`, `next_checkin`
- `per_page`: `1..100` (default `20`), `page`: page number

**Sample Response (`200 OK`):**

```json
{
  "status": "success",
  "message": "Contacts retrieved.",
  "data": {
    "contacts": [
      {
        "id": 1,
        "full_name": "Adaeze Okafor",
        "nickname": "Ada",
        "photo_url": "/api/v1/contacts/1/photo",
        "gender": "Female",
        "company": "Paystack Partners",
        "job_title": "Product Lead",
        "birthday": "1992-12-05",
        "anniversary": "2020-08-14",
        "bio": "Met at the Lagos Founders Dinner in 2019.",
        "cadence_enabled": true,
        "cadence_mode": "circle_default",
        "cadence_days": null,
        "effective_cadence_days": 30,
        "next_checkin_date": "2027-01-04",
        "last_contacted_at": null,
        "is_favorite": true,
        "quick_actions": {
          "tel": "tel:+2348034128890",
          "mailto": "mailto:adaeze.okafor@example.com",
          "whatsapp": "https://wa.me/2348034128890",
          "maps": "https://maps.google.com/?q=14%20Adeola%20Odeku%20Street%2C%20Lagos%2C%20Nigeria"
        },
        "phones": [
          {
            "id": 1,
            "type": "Mobile",
            "number": "+234 803 412 8890",
            "is_primary": true,
            "tel_url": "tel:+2348034128890",
            "whatsapp_url": "https://wa.me/2348034128890"
          }
        ],
        "emails": [
          {
            "id": 1,
            "type": "Personal",
            "address": "adaeze.okafor@example.com",
            "is_primary": true,
            "mailto_url": "mailto:adaeze.okafor@example.com"
          }
        ],
        "addresses": [
          {
            "id": 1,
            "label": "Home",
            "street": "14 Adeola Odeku Street",
            "city": "Lagos",
            "state": "Lagos State",
            "country": "Nigeria",
            "postal_code": "101241",
            "formatted": "14 Adeola Odeku Street, Lagos, Lagos State, Nigeria, 101241",
            "map_url": "https://maps.google.com/?q=14%20Adeola%20Odeku%20Street%2C%20Lagos%2C%20Lagos%20State%2C%20Nigeria%2C%20101241"
          }
        ],
        "socials": [
          {
            "id": 1,
            "platform": "linkedin",
            "url": "https://linkedin.com/in/adaeze-okafor"
          }
        ],
        "custom_attributes": [
          {
            "id": 1,
            "name": "Favorite Coffee",
            "value": "Iced oat flat white"
          }
        ],
        "circles": [
          {
            "id": 1,
            "name": "Close Friends",
            "slug": "close-friends",
            "color": "#B4F105",
            "cadence_days": 30
          }
        ],
        "tags": [
          {
            "id": 1,
            "name": "Investor",
            "slug": "investor",
            "color": "#22C55E"
          }
        ],
        "created_at": "2026-12-05T22:40:00+00:00",
        "updated_at": "2026-12-05T22:40:00+00:00"
      }
    ],
    "pagination": {
      "current_page": 1,
      "per_page": 20,
      "total": 1,
      "last_page": 1
    }
  }
}
```

---

## 3. Instant Quick Search

- **Method & Path:** `GET /api/v1/contacts/search?q=Ada&limit=10`
- **Function:** Returns compact matching `contacts`, `circles`, and `tags` for navbar quick search. Supports the same filter query parameters as `/contacts`.

**Sample Response (`200 OK`):**

```json
{
  "status": "success",
  "message": "Search results retrieved.",
  "data": {
    "contacts": [
      {
        "id": 1,
        "full_name": "Adaeze Okafor",
        "nickname": "Ada",
        "photo_url": "/api/v1/contacts/1/photo",
        "company": "Paystack Partners",
        "job_title": "Product Lead",
        "primary_phone": "+234 803 412 8890",
        "primary_email": "adaeze.okafor@example.com",
        "location": "Lagos, Nigeria",
        "is_favorite": true,
        "circles": [],
        "tags": []
      }
    ],
    "circles": [],
    "tags": [],
    "total": 1
  }
}
```

---

## 4. Create Contact

- **Method & Path:** `POST /api/v1/contacts`
- **Content-Type:** `application/json` (or `multipart/form-data` if attaching `photo`)
- **Function:** Creates a new contact, attaches phones/emails/addresses/socials/custom attributes/circles/tags, auto-creates any new tag names, and auto-calculates `next_checkin_date` when cadence is enabled.

**Validation Rules:**
- `full_name`: required, string, max `150`
- `birthday`, `anniversary`, `next_checkin_date`: optional/nullable `YYYY-MM-DD`
- `cadence_mode`: optional/nullable `circle_default` or `custom`
- `cadence_days`: optional/nullable integer `1..3650`
- `emails.*.address`: valid email if non-empty
- `circle_ids.*`: existing circle IDs; `circles.*`: circle IDs or existing circle names/slugs
- `tag_ids.*`: existing tag IDs; `tags.*`: tag IDs or tag names (auto-created if new)
- `photo_url`: optional/nullable `http` or `https` external image URL (max `2048` chars) — loaded directly without file upload
- `photo`: optional image (`jpg`, `jpeg`, `png`, `webp`, max `5MB`) — stored AES-encrypted on local private disk.

**Request Payload:**

```json
{
  "full_name": "Adaeze Okafor",
  "nickname": "Ada",
  "photo_url": "https://example.com/adaeze.jpg",
  "gender": "Female",
  "company": "Paystack Partners",
  "job_title": "Product Lead",
  "birthday": "1992-12-05",
  "anniversary": "2020-08-14",
  "bio": "Met at the Lagos Founders Dinner in 2019.",
  "cadence_enabled": true,
  "cadence_mode": "circle_default",
  "is_favorite": true,
  "phones": [
    { "type": "Mobile", "number": "+234 803 412 8890", "is_primary": true },
    { "type": "WhatsApp", "number": "+234 803 412 8890" }
  ],
  "emails": [
    { "type": "Personal", "address": "adaeze.okafor@example.com", "is_primary": true },
    { "type": "Work", "address": "ada@paystackpartners.example" }
  ],
  "addresses": [
    {
      "label": "Home",
      "street": "14 Adeola Odeku Street",
      "city": "Lagos",
      "state": "Lagos State",
      "country": "Nigeria",
      "postal_code": "101241"
    }
  ],
  "socials": {
    "linkedin": "https://linkedin.com/in/adaeze-okafor",
    "x": "@adaezeokafor"
  },
  "extra_socials": [
    { "platform": "GitHub", "url": "https://github.com/adaeze" }
  ],
  "custom_attributes": [
    { "name": "Favorite Coffee", "value": "Iced oat flat white" }
  ],
  "circle_ids": [1],
  "tags": ["Investor", "Lagos"]
}
```

**Sample Response (`201 Created`):**

Returns `{ "status": "success", "message": "Contact created successfully.", "data": { "contact": { ... } } }`.

---

## 5. Get Single Contact

- **Method & Path:** `GET /api/v1/contacts/{id}`
- **Function:** Retrieves full profile details for a single contact, or `404 NOT_FOUND` if missing.

---

## 6. Update Contact

- **Method & Path:** `PUT /api/v1/contacts/{id}` or `PATCH /api/v1/contacts/{id}`
- **Function:** Updates core fields and/or replaces any nested relations explicitly passed in the request. With `PATCH`, omitted fields and omitted relation arrays remain untouched (e.g., sending `{"is_favorite": true}` toggles favorite status without modifying phones or emails). Pass `"remove_photo": true` to delete an existing photo during an update.

**Request Payload (Partial `PATCH` Example):**

```json
{
  "company": "Stripe Partners",
  "is_favorite": false,
  "cadence_mode": "custom",
  "cadence_days": 14
}
```

**Sample Response (`200 OK`):**

Returns `{ "status": "success", "message": "Contact updated successfully.", "data": { "contact": { ... } } }`.

---

## 7. Delete Contact

- **Method & Path:** `DELETE /api/v1/contacts/{id}`
- **Function:** Deletes a contact, its nested records, and any encrypted photo stored on disk.

**Sample Response (`200 OK`):**

```json
{
  "status": "success",
  "message": "Contact deleted successfully.",
  "data": null
}
```

---

## 8. Contact Photo Endpoints (Encrypted at Rest)

### 8.1 Upload / Replace Photo

- **Method & Path:** `POST /api/v1/contacts/{id}/photo`
- **Content-Type:** `multipart/form-data`
- **Field:** `photo` (required image: `jpg`, `jpeg`, `png`, `webp`, max `5MB`)
- **Function:** Encrypts and stores the contact's photograph on private disk (`local`) and updates `photo_url`.

### 8.2 View Decrypted Photo

- **Method & Path:** `GET /api/v1/contacts/{id}/photo`
- **Function:** Decrypts and streams the contact's photograph binary with `Cache-Control: private, no-store, max-age=0`. Returns `404` if no photo exists.

### 8.3 Delete Photo

- **Method & Path:** `DELETE /api/v1/contacts/{id}/photo`
- **Function:** Removes the encrypted photo file and sets `photo_url` to `null`.
