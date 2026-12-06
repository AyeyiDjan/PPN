# PPN Interactions API Reference (v1)

> **SRS Alignment:** `[FR-2.1]` Interaction Logging (Calls, Meetings, Messages, Favors, Gift Ideas, Life Updates, General Notes), `[FR-2.2]` Follow-Up Scheduling, `[FR-2.3]` Contact Last-Contacted Sync.
> **Auth Required:** All endpoints require an authenticated, unlocked session (`Authorization: Bearer <token>` or `ppn_access_token` cookie).

---

## 1. Endpoints Overview

| Method | Path | Function |
|---|---|---|
| `GET` | `/api/v1/interactions` | Paginated chronological interaction log with search and filtering |
| `POST` | `/api/v1/interactions` | Log a new interaction or note and update the contact's `last_contacted_at` |
| `GET` | `/api/v1/interactions/{id}` | Retrieve a single interaction with its contact summary |
| `PUT` / `PATCH` | `/api/v1/interactions/{id}` | Full or partial update of an interaction |
| `DELETE` | `/api/v1/interactions/{id}` | Delete an interaction and recompute `last_contacted_at` |

---

## 2. List & Filter Interactions

- **Method & Path:** `GET /api/v1/interactions`
- **Function:** Returns paginated interactions ordered newest-first (`latest`) by default.

**Query Parameters:**
- `q`: Search across `summary`, `notes`, `followup_note`, `type`, and linked contact `full_name`, `nickname`, or `company`.
- `contact_id`: Filter by contact ID.
- `type`: Filter by exact type (`Call`, `Meeting`, `WhatsApp / Message`, `Email`, `Favor`, `Gift Idea`, `Life Update`, `General Note`).
- `date_from`: Start date (`YYYY-MM-DD`, inclusive).
- `date_to`: End date (`YYYY-MM-DD`, inclusive).
- `has_followup`: Boolean (`true` / `false` / `1` / `0`) filtering entries with a follow-up date or note.
- `sort`: `latest` (default) or `oldest`.
- `per_page`: `1..100` (default `20`), `page`: page number.

**Sample Response (`200 OK`):**

```json
{
  "status": "success",
  "message": "Interactions retrieved.",
  "data": {
    "interactions": [
      {
        "id": 1,
        "contact_id": 1,
        "type": "Meeting",
        "occurred_at": "2026-12-05T14:30:00+00:00",
        "occurred_at_input": "2026-12-05 14:30",
        "summary": "Coffee catch-up in Victoria Island",
        "notes": "Discussed Q1 product roadmap and shared intro to design lead.",
        "followup_date": "2026-12-12",
        "followup_note": "Send design portfolio links",
        "contact": {
          "id": 1,
          "full_name": "Adaeze Okafor",
          "nickname": "Ada",
          "photo_url": null,
          "company": "Paystack Partners",
          "job_title": "Product Lead"
        },
        "created_at": "2026-12-05T14:35:00+00:00",
        "updated_at": "2026-12-05T14:35:00+00:00"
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

## 3. Log Interaction

- **Method & Path:** `POST /api/v1/interactions`
- **Content-Type:** `application/json`
- **Function:** Logs an interaction against a contact and automatically updates the contact's `last_contacted_at` to the latest interaction timestamp.

**Validation Rules:**
- `contact_id`: required, existing `contacts.id`
- `type`: required, one of `Call`, `Meeting`, `WhatsApp / Message`, `Email`, `Favor`, `Gift Idea`, `Life Update`, `General Note`
- `occurred_at`: required valid date/datetime (e.g. `YYYY-MM-DD HH:MM` or ISO-8601)
- `summary`: optional/nullable string, max `200`
- `notes`: required string, max `10000`
- `schedule_followup`: optional boolean (if `false`, clears `followup_date` and `followup_note`)
- `followup_date`: optional/nullable `YYYY-MM-DD`
- `followup_note`: optional/nullable string, max `255`

**Request Payload:**

```json
{
  "contact_id": 1,
  "type": "Meeting",
  "occurred_at": "2026-12-05 14:30",
  "summary": "Coffee catch-up in Victoria Island",
  "notes": "Discussed Q1 product roadmap and shared intro to design lead.",
  "schedule_followup": true,
  "followup_date": "2026-12-12",
  "followup_note": "Send design portfolio links"
}
```

**Sample Response (`201 Created`):**

Returns `{ "status": "success", "message": "Interaction logged successfully.", "data": { "interaction": { ... } } }`.

---

## 4. Get Single Interaction

- **Method & Path:** `GET /api/v1/interactions/{id}`
- **Function:** Retrieves a single interaction entry with contact metadata, or `404 NOT_FOUND`.

---

## 5. Update Interaction

- **Method & Path:** `PUT /api/v1/interactions/{id}` or `PATCH /api/v1/interactions/{id}`
- **Function:** Updates an interaction entry (`PATCH` preserves omitted fields) and keeps `last_contacted_at` synced on the contact(s).

**Request Payload (`PATCH` Example):**

```json
{
  "summary": "Updated catch-up notes",
  "schedule_followup": false
}
```

**Sample Response (`200 OK`):**

Returns `{ "status": "success", "message": "Interaction updated successfully.", "data": { "interaction": { ... } } }`.

---

## 6. Delete Interaction

- **Method & Path:** `DELETE /api/v1/interactions/{id}`
- **Function:** Deletes the interaction and recomputes the contact's `last_contacted_at`.

**Sample Response (`200 OK`):**

```json
{
  "status": "success",
  "message": "Interaction deleted successfully.",
  "data": null
}
```
