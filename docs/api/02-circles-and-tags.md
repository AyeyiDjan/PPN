# PPN Circles & Tags API Reference (v1)

> **SRS Alignment:** `[FR-1.4]` Categorization & Circles, `[FR-3.2]` Keep in Touch Cadence.
> **Auth Required:** All endpoints require an authenticated, unlocked session (`Authorization: Bearer <token>` or `ppn_access_token` cookie).

---

## 1. Circles vs. Tags Concept

- **Circles** are primary relationship rings (e.g., *Family*, *Close Friends*, *Work*, *Community*) with a hex colour (`#RRGGBB`), sort order, and an optional default **Keep-in-Touch cadence** (`cadence_days`).
- **Tags** are lightweight, cross-cutting attribute labels (e.g., *Investor*, *Mentor*, *Lagos*, *College*) that slice across any circle and carry a custom hex colour (`#RRGGBB`).

---

## 2. Circles Endpoints

### 2.1 List Circles

- **Method & Path:** `GET /api/v1/circles`
- **Query Params:** `q` (optional search across `name` and `description`)
- **Function:** Retrieves all circles ordered by `sort_order ASC, name ASC`.

**Sample Response (`200 OK`):**

```json
{
  "status": "success",
  "message": "Circles retrieved.",
  "data": {
    "circles": [
      {
        "id": 1,
        "name": "Close Friends",
        "slug": "close-friends",
        "color": "#B4F105",
        "cadence_days": 30,
        "description": "Trusted inner circle friends to catch up with monthly.",
        "sort_order": 0,
        "created_at": "2026-12-05T22:25:00+00:00",
        "updated_at": "2026-12-05T22:25:00+00:00"
      }
    ],
    "total": 1
  }
}
```

---

### 2.2 Create Circle

- **Method & Path:** `POST /api/v1/circles`
- **Function:** Creates a new circle with a unique auto-generated slug.

**Validation Rules:**
- `name`: required, string, max `100`, unique in `circles`
- `color`: optional/nullable, hex colour (`#^#[0-9A-Fa-f]{6}$#`), normalized uppercase, defaults to `#072F1F`
- `cadence_days`: optional/nullable, integer `1..3650`
- `description`: optional/nullable, string, max `1000`
- `sort_order`: optional/nullable, integer `0..65535`, defaults to `0`

**Request Payload:**

```json
{
  "name": "Close Friends",
  "color": "#B4F105",
  "cadence_days": 30,
  "description": "Trusted inner circle friends to catch up with monthly.",
  "sort_order": 1
}
```

**Sample Response (`201 Created`):**

```json
{
  "status": "success",
  "message": "Circle created successfully.",
  "data": {
    "circle": {
      "id": 1,
      "name": "Close Friends",
      "slug": "close-friends",
      "color": "#B4F105",
      "cadence_days": 30,
      "description": "Trusted inner circle friends to catch up with monthly.",
      "sort_order": 1,
      "created_at": "2026-12-05T22:25:00+00:00",
      "updated_at": "2026-12-05T22:25:00+00:00"
    }
  }
}
```

**Sample Validation Error (`422 Unprocessable Entity`):**

```json
{
  "status": "error",
  "message": "Validation failed.",
  "error_code": "VALIDATION_ERROR",
  "errors": {
    "name": ["The name has already been taken."]
  }
}
```

---

### 2.3 Get Single Circle

- **Method & Path:** `GET /api/v1/circles/{id}`
- **Function:** Fetches a single circle by ID. Returns `404 NOT_FOUND` if missing.

**Sample Response (`200 OK`):**

```json
{
  "status": "success",
  "message": "Circle retrieved.",
  "data": {
    "circle": {
      "id": 1,
      "name": "Close Friends",
      "slug": "close-friends",
      "color": "#B4F105",
      "cadence_days": 30,
      "description": "Trusted inner circle friends to catch up with monthly.",
      "sort_order": 1,
      "created_at": "2026-12-05T22:25:00+00:00",
      "updated_at": "2026-12-05T22:25:00+00:00"
    }
  }
}
```

---

### 2.4 Update Circle

- **Method & Path:** `PUT /api/v1/circles/{id}` (or `PATCH /api/v1/circles/{id}`)
- **Function:** Updates a circle's name, hex colour, cadence, description, or sort order. Regenerates `slug` if `name` changed.

**Request Payload:**

```json
{
  "name": "Inner Circle",
  "color": "#22C55E",
  "cadence_days": 14,
  "description": "Closest confidants to check in with every two weeks."
}
```

**Sample Response (`200 OK`):**

```json
{
  "status": "success",
  "message": "Circle updated successfully.",
  "data": {
    "circle": {
      "id": 1,
      "name": "Inner Circle",
      "slug": "inner-circle",
      "color": "#22C55E",
      "cadence_days": 14,
      "description": "Closest confidants to check in with every two weeks.",
      "sort_order": 1,
      "created_at": "2026-12-05T22:25:00+00:00",
      "updated_at": "2026-12-05T22:27:00+00:00"
    }
  }
}
```

---

### 2.5 Delete Circle

- **Method & Path:** `DELETE /api/v1/circles/{id}`
- **Function:** Deletes a circle by ID.

**Sample Response (`200 OK`):**

```json
{
  "status": "success",
  "message": "Circle deleted successfully.",
  "data": null
}
```

---

## 3. Tags Endpoints

### 3.1 List Tags

- **Method & Path:** `GET /api/v1/tags`
- **Query Params:** `q` (optional search across `name` and `description`), `color` (optional exact hex filter `#RRGGBB`)
- **Function:** Retrieves all tags ordered alphabetically by `name`.

**Sample Response (`200 OK`):**

```json
{
  "status": "success",
  "message": "Tags retrieved.",
  "data": {
    "tags": [
      {
        "id": 1,
        "name": "Investor",
        "slug": "investor",
        "color": "#22C55E",
        "description": "Angel or institutional capital contacts.",
        "created_at": "2026-12-05T22:25:00+00:00",
        "updated_at": "2026-12-05T22:25:00+00:00"
      }
    ],
    "total": 1
  }
}
```

---

### 3.2 Create Tag

- **Method & Path:** `POST /api/v1/tags`
- **Function:** Creates a new tag with a unique auto-generated slug.

**Validation Rules:**
- `name`: required, string, max `80`, unique in `tags`
- `color`: optional/nullable, hex colour (`#^#[0-9A-Fa-f]{6}$#`), normalized uppercase, defaults to `#072F1F`
- `description`: optional/nullable, string, max `1000`

**Request Payload:**

```json
{
  "name": "Investor",
  "color": "#22C55E",
  "description": "Angel or institutional capital contacts."
}
```

**Sample Response (`201 Created`):**

```json
{
  "status": "success",
  "message": "Tag created successfully.",
  "data": {
    "tag": {
      "id": 1,
      "name": "Investor",
      "slug": "investor",
      "color": "#22C55E",
      "description": "Angel or institutional capital contacts.",
      "created_at": "2026-12-05T22:25:00+00:00",
      "updated_at": "2026-12-05T22:25:00+00:00"
    }
  }
}
```

---

### 3.3 Get Single Tag

- **Method & Path:** `GET /api/v1/tags/{id}`
- **Function:** Fetches a single tag by ID. Returns `404 NOT_FOUND` if missing.

**Sample Response (`200 OK`):**

```json
{
  "status": "success",
  "message": "Tag retrieved.",
  "data": {
    "tag": {
      "id": 1,
      "name": "Investor",
      "slug": "investor",
      "color": "#22C55E",
      "description": "Angel or institutional capital contacts.",
      "created_at": "2026-12-05T22:25:00+00:00",
      "updated_at": "2026-12-05T22:25:00+00:00"
    }
  }
}
```

---

### 3.4 Update Tag

- **Method & Path:** `PUT /api/v1/tags/{id}` (or `PATCH /api/v1/tags/{id}`)
- **Function:** Updates a tag's name, hex colour, or description. Regenerates `slug` if `name` changed.

**Request Payload:**

```json
{
  "name": "Seed Investor",
  "color": "#072F1F",
  "description": "Active pre-seed and seed backers."
}
```

**Sample Response (`200 OK`):**

```json
{
  "status": "success",
  "message": "Tag updated successfully.",
  "data": {
    "tag": {
      "id": 1,
      "name": "Seed Investor",
      "slug": "seed-investor",
      "color": "#072F1F",
      "description": "Active pre-seed and seed backers.",
      "created_at": "2026-12-05T22:25:00+00:00",
      "updated_at": "2026-12-05T22:28:00+00:00"
    }
  }
}
```

---

### 3.5 Delete Tag

- **Method & Path:** `DELETE /api/v1/tags/{id}`
- **Function:** Deletes a tag by ID.

**Sample Response (`200 OK`):**

```json
{
  "status": "success",
  "message": "Tag deleted successfully.",
  "data": null
}
```
