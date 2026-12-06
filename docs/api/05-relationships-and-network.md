# PPN Relationships & Network Map API Reference (v1)

> **SRS Alignment:** `[FR-2.1]` Bidirectional Contact-to-Contact Linking (and Owner-to-Contact Links), `[FR-2.2]` Connection Pathfinder & Interactive Network Visualization.
> **Auth Required:** All endpoints require an authenticated, unlocked session (`Authorization: Bearer <token>` or `ppn_access_token` cookie).

---

## 1. Endpoints Overview

| Method | Path | Function |
|---|---|---|
| `GET` | `/api/v1/relationship-types` | List built-in and custom relationship types (flat + grouped) |
| `POST` | `/api/v1/relationship-types` | Create a custom bidirectional relationship type |
| `GET` | `/api/v1/relationship-types/{id}` | Retrieve a single relationship type |
| `PUT` / `PATCH` | `/api/v1/relationship-types/{id}` | Update a custom relationship type (system types are protected `403`) |
| `DELETE` | `/api/v1/relationship-types/{id}` | Delete a custom relationship type (preserves existing relationship labels) |
| `GET` | `/api/v1/relationships` | List relationships with search and filters |
| `POST` | `/api/v1/relationships` | Create a bidirectional relationship (contact-to-contact or owner-to-contact) |
| `GET` | `/api/v1/relationships/{id}` | Retrieve a single relationship + graph edge representation |
| `PUT` / `PATCH` | `/api/v1/relationships/{id}` | Update an existing relationship |
| `DELETE` | `/api/v1/relationships/{id}` | Delete a relationship link |
| `GET` | `/api/v1/network/map` | Retrieve the full graph-ready Network Map payload (`owner`, `circles`, `contacts`, `relationships`, `owner_links`, `relationship_types`) |
| `GET` | `/api/v1/network/path` | Compute the shortest relationship path between any two nodes (`from`, `to`) |

---

## 2. Graph-Native Storage Model

Relationships are stored as single bidirectional edge records matching the exact schema consumed by the Network Map (`ppn-network.js`):

- **Contact-to-Contact Edges** (`is_owner_link = false`):
  - `from`: `from_contact_id` (Contact A)
  - `to`: `to_contact_id` (Contact B)
  - `label`: forward label (`A → B`)
  - `reciprocal`: reciprocal label (`B → A`)
  - `category`: `Family`, `Professional`, `Social`, or `Custom`
  - `note`: optional context note
- **Owner-to-Contact Edges** (`is_owner_link = true`):
  - Normalized so the account owner (`'owner'`) is always `from`, and the contact is `to` (`contact_id` in `owner_links`). If submitted with `to: "owner"`, the backend automatically normalizes `from` to `'owner'` and swaps `label` ↔ `reciprocal`.

---

## 3. Relationship Types Catalog

### List Types: `GET /api/v1/relationship-types`

Optional query parameters:
- `category`: `Family`, `Professional`, `Social`, or `Custom`
- `custom_only`: `true` or `false`
- `q`: search across `forward_label`, `reciprocal_label`, `category`

### Create Custom Type: `POST /api/v1/relationship-types`

```json
{
  "category": "Custom",
  "forward_label": "Godparent",
  "reciprocal_label": "Godchild"
}
```

System-seeded types (`is_system: true`) return `403 Forbidden` (`error_code: "SYSTEM_TYPE_PROTECTED"`) on `PUT`/`PATCH`/`DELETE`.

---

## 4. Relationships CRUD

### Create Relationship: `POST /api/v1/relationships`

Supports both graph-native keys (`from`, `to`, `label`, `reciprocal`, `note`) and modal field aliases (`contact_a_id`, `contact_b_id`, `custom_forward_label`, `custom_reciprocal_label`, `notes`).

**Catalog Type Example:**

```json
{
  "from": 1,
  "to": 3,
  "relationship_type": "Colleague",
  "note": "Worked together on the 2023 Lagos Fintech Summit."
}
```

**Owner Link Example:**

```json
{
  "from": "owner",
  "to": 2,
  "relationship_type": "Cousin",
  "note": "Close family cousin in London."
}
```

**Inline Custom Label Example:**

```json
{
  "from": 2,
  "to": 7,
  "relationship_type": "__custom__",
  "category": "Custom",
  "label": "Alumni Chapter Lead",
  "reciprocal": "Alumni Member",
  "note": "London alumni meetup organizers."
}
```

**Sample Response (`201 Created`):**

```json
{
  "status": "success",
  "message": "Relationship linked successfully.",
  "data": {
    "relationship": {
      "id": 1,
      "is_owner_link": false,
      "from": 1,
      "to": 3,
      "relationship_type_id": 13,
      "category": "Professional",
      "label": "Colleague",
      "reciprocal": "Colleague",
      "note": "Worked together on the 2023 Lagos Fintech Summit."
    },
    "graph_edge": {
      "id": 1,
      "from": 1,
      "to": 3,
      "relationship_type_id": 13,
      "category": "Professional",
      "label": "Colleague",
      "reciprocal": "Colleague",
      "note": "Worked together on the 2023 Lagos Fintech Summit."
    }
  }
}
```

---

## 5. Network Map & Pathfinder

### Get Network Map Payload: `GET /api/v1/network/map`

Returns the complete graph payload consumed directly by `ppn-network.js`:
- `owner`: `{ id: "owner", name, first_name, email, avatar, settings_url }`
- `circles`: `[{ id, name, color, cadence_days }]`
- `contacts`: `[{ id, name, nickname, role, circle, circles, location, avatar, phone, whatsapp, email, edit_url }]`
- `relationships`: `[{ id, from, to, relationship_type_id, category, label, reciprocal, note }]`
- `owner_links`: `[{ id: "owner-{id}", relationship_id, contact_id, relationship_type_id, category, label, reciprocal, note }]`
- `relationship_types`: catalog entries

### Connection Pathfinder: `GET /api/v1/network/path`

Query parameters:
- `from`: required (`"owner"` or contact ID)
- `to`: required (`"owner"` or contact ID)
- `include_owner`: optional boolean (default `true`)

**Sample Response (`200 OK`):**

```json
{
  "status": "success",
  "message": "Connection path found.",
  "data": {
    "found": true,
    "hops": 2,
    "nodes": [
      { "id": "owner", "is_owner": true, "name": "Sylvester Eredire", "circle": "Owner" },
      { "id": 1, "is_owner": false, "name": "Adaeze Okafor", "circle": "Close Friends" },
      { "id": 3, "is_owner": false, "name": "Tunde Bakare", "circle": "Work" }
    ],
    "edges": [
      { "edge_id": "owner-1", "relationship_id": 1, "is_owner_link": true, "from": "owner", "to": "1", "category": "Social", "label": "Close Friend" },
      { "edge_id": "rel-2", "relationship_id": 2, "is_owner_link": false, "from": "1", "to": "3", "category": "Professional", "label": "Colleague" }
    ]
  }
}
```
