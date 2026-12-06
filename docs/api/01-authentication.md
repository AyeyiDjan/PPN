# PPN Authentication API Reference (v1)

> **SRS Alignment:** NFR-01 (Single-User Lockdown), NFR-02 (Strong Password Policy & Configurable Automatic Session Timeouts).
> **Database:** MySQL (`ppn` database configured in `.env`).

---

## 1. Overview & Base URL

- **Base URL:** `http://localhost:8000/api/v1` (configurable via `{{base_url}}/{{api_prefix}}` in Postman)
- **Content-Type & Accept:** `application/json`
- **Authentication Scheme:** `Authorization: Bearer <token>` (opaque bearer tokens formatted as `{id}|{plain_secret}`, stored SHA-256 hashed in `api_tokens`). For browser access to the dashboard and web pages, `POST /api/v1/auth/login` also sets an `HttpOnly`, `SameSite=Lax` cookie (`ppn_access_token`), which is cleared on `logout` and `logout-all`. Postman and external API clients continue using `Authorization: Bearer <token>`.
- **Authentication Method:** Email & Password only (no 2FA).
- **Public Sign-Up:** **Disabled (NFR-01).** There are no `/register` or public account creation endpoints. Only the pre-provisioned single owner account can authenticate.

---

## 2. Setting Your Custom Owner Email & Password

You can provision or update your single private owner account at any time using either method below:

### Option A — Interactive Artisan Command (Recommended)

```bash
php artisan ppn:set-owner
```

Or pass flags directly:

```bash
php artisan ppn:set-owner --name="Your Name" --email="you@yourdomain.com" --password="YourStrong#Password123"
```

### Option B — `.env` + Seeder

Add your custom values to `.env`:

```env
PPN_OWNER_NAME="Your Name"
PPN_OWNER_EMAIL="you@yourdomain.com"
PPN_OWNER_PASSWORD="YourStrong#Password123"
PPN_SESSION_TIMEOUT_MINUTES=30
```

Then run:

```bash
php artisan db:seed
```

---

## 3. Password Policy (NFR-02)

All owner passwords (CLI provisioning, password update, and password reset) must satisfy:

- Minimum **12 characters**
- At least one **uppercase** and one **lowercase** letter
- At least one **number**
- At least one **symbol**

---

## 4. Standard Response Envelope & Error Codes

### Success Envelope

```json
{
  "status": "success",
  "message": "Human-readable status message.",
  "data": {}
}
```

### Error Envelope

```json
{
  "status": "error",
  "message": "Human-readable error description.",
  "error_code": "MACHINE_READABLE_CODE",
  "errors": {
    "field": ["Validation error message."]
  }
}
```

> `errors` is included on `422` validation failures.

### Common Error Codes

| HTTP Status | `error_code` | Meaning |
|---|---|---|
| `401` | `UNAUTHENTICATED` | Missing, malformed, or revoked bearer token. |
| `401` | `INVALID_CREDENTIALS` | Wrong email or password on login or unlock. |
| `401` | `TOKEN_EXPIRED` | Hard token lifetime exceeded. |
| `401` | `SESSION_TIMEOUT` | Sliding inactivity timeout (`session_timeout_minutes`) exceeded. |
| `404` | `NOT_FOUND` | Endpoint or target session ID does not exist. |
| `405` | `METHOD_NOT_ALLOWED` | Wrong HTTP method for the route. |
| `422` | `VALIDATION_ERROR` | Payload failed field or password policy validation. |
| `422` | `INVALID_CURRENT_PASSWORD` | Current password check failed. |
| `422` | `INVALID_RESET_TOKEN` | Password reset token is invalid or expired. |
| `423` | `SESSION_LOCKED` | Session is locked; only `/auth/me`, `/auth/unlock`, `/auth/logout` are allowed. |
| `429` | `RATE_LIMITED` | Rate limit exceeded (`5/min` login, `3/min` password reset). |

---

## 5. Postman Import Instructions

1. Open Postman and click **Import**.
2. Import `docs/postman/ppn.postman_environment.json` and select **PPN Local Environment** in the top-right environment selector.
3. Import `docs/postman/01-authentication.postman_collection.json`.
4. Set `owner_email` and `owner_password` in the environment (matching the account created with `php artisan ppn:set-owner`), then run **Login**. Postman test scripts automatically store `token` and `session_id`.

---

## 6. Endpoints

### 6.1 Health Check

- **Method & Path:** `GET /api/v1/health`
- **Auth:** Public
- **Function:** Verifies the API service is online and returns current server timestamp.

**Sample Response (`200 OK`):**

```json
{
  "status": "success",
  "message": "Service healthy.",
  "data": {
    "app": "PPN",
    "version": "v1",
    "timestamp": "2026-12-05T22:00:00+00:00"
  }
}
```

---

### 6.2 Login

- **Method & Path:** `POST /api/v1/auth/login`
- **Auth:** Public (Rate limit: `5/min` per IP + email)
- **Function:** Authenticates the single owner account via email and password and issues a bearer access token. When `remember` is `true`, sets a persistent 30-day `HttpOnly` cookie and bypasses the short inactivity timeout; when `remember` is `false`, sets a browser-session cookie (`24h` max lifetime + sliding inactivity timeout).

**Request Payload:**

```json
{
  "email": "you@yourdomain.com",
  "password": "YourStrong#Password123",
  "remember": false,
  "device_name": "Chrome on Windows"
}
```

**Sample Response (`200 OK`):**

```json
{
  "status": "success",
  "message": "Authenticated successfully.",
  "data": {
    "token": "1|9f8e7d6c5b4a3f2e1d0c9b8a7f6e5d4c3b2a1f0e9d8c7b6a5f4e3d2c1b0a9f8e",
    "token_type": "Bearer",
    "expires_at": "2026-12-06T22:00:00+00:00",
    "session": {
      "id": 1,
      "name": "Chrome on Windows",
      "ip_address": "127.0.0.1",
      "user_agent": "PostmanRuntime/7.43.0",
      "remember": false,
      "is_locked": false,
      "locked_at": null,
      "last_used_at": "2026-12-05T22:00:00+00:00",
      "expires_at": "2026-12-06T22:00:00+00:00",
      "created_at": "2026-12-05T22:00:00+00:00",
      "is_current": true
    },
    "user": {
      "id": 1,
      "name": "Sylvester Eredire",
      "email": "you@yourdomain.com",
      "session_timeout_minutes": 30,
      "last_login_at": "2026-12-05T22:00:00+00:00",
      "last_login_ip": "127.0.0.1"
    }
  }
}
```

**Sample Error (`401 Unauthorized`):**

```json
{
  "status": "error",
  "message": "Invalid email or password.",
  "error_code": "INVALID_CREDENTIALS"
}
```

---

### 6.3 Forgot Password

- **Method & Path:** `POST /api/v1/auth/forgot-password`
- **Auth:** Public (Rate limit: `3/min` per IP + email)
- **Function:** Dispatches an API password reset token to the owner's email address (logged to `storage/logs/laravel.log` when `MAIL_MAILER=log`). Returns a uniform `200` message to avoid disclosing account details.

**Request Payload:**

```json
{
  "email": "you@yourdomain.com"
}
```

**Sample Response (`200 OK`):**

```json
{
  "status": "success",
  "message": "If that email matches the owner account, a password reset token has been sent.",
  "data": null
}
```

---

### 6.4 Reset Password

- **Method & Path:** `POST /api/v1/auth/reset-password`
- **Auth:** Public (Rate limit: `3/min` per IP + email)
- **Function:** Validates the reset `token`, updates the owner password (enforcing the 12-char strong password policy), and revokes all existing API tokens.

**Request Payload:**

```json
{
  "email": "you@yourdomain.com",
  "token": "reset-token-from-email",
  "password": "NewStrong#Password456",
  "password_confirmation": "NewStrong#Password456"
}
```

**Sample Response (`200 OK`):**

```json
{
  "status": "success",
  "message": "Password has been reset successfully. Please sign in with your new password.",
  "data": null
}
```

**Sample Error (`422 Unprocessable Entity`):**

```json
{
  "status": "error",
  "message": "This password reset token is invalid.",
  "error_code": "INVALID_RESET_TOKEN"
}
```

---

### 6.5 Current User & Session (`/me`)

- **Method & Path:** `GET /api/v1/auth/me`
- **Auth:** Bearer Token (`allow-locked` — works even when session is locked)
- **Function:** Returns the authenticated owner profile and current token session state (including `is_locked`).

**Sample Response (`200 OK`):**

```json
{
  "status": "success",
  "message": "Authenticated user profile.",
  "data": {
    "user": {
      "id": 1,
      "name": "Sylvester Eredire",
      "email": "you@yourdomain.com",
      "session_timeout_minutes": 30,
      "last_login_at": "2026-12-05T22:01:00+00:00",
      "last_login_ip": "127.0.0.1"
    },
    "session": {
      "id": 1,
      "name": "Chrome on Windows",
      "ip_address": "127.0.0.1",
      "user_agent": "PostmanRuntime/7.43.0",
      "remember": false,
      "is_locked": false,
      "locked_at": null,
      "last_used_at": "2026-12-05T22:02:00+00:00",
      "expires_at": "2026-12-06T22:01:00+00:00",
      "created_at": "2026-12-05T22:01:00+00:00",
      "is_current": true
    }
  }
}
```

---

### 6.6 Lock Screen

- **Method & Path:** `POST /api/v1/auth/lock`
- **Auth:** Bearer Token (unlocked)
- **Function:** Marks the current session as locked (`is_locked = true`). Subsequent calls to protected endpoints return `423 SESSION_LOCKED` until `/auth/unlock` is called.

**Sample Response (`200 OK`):**

```json
{
  "status": "success",
  "message": "Session locked.",
  "data": {
    "session": {
      "id": 1,
      "name": "Chrome on Windows",
      "ip_address": "127.0.0.1",
      "user_agent": "PostmanRuntime/7.43.0",
      "remember": false,
      "is_locked": true,
      "locked_at": "2026-12-05T22:05:00+00:00",
      "last_used_at": "2026-12-05T22:05:00+00:00",
      "expires_at": "2026-12-06T22:01:00+00:00",
      "created_at": "2026-12-05T22:01:00+00:00",
      "is_current": true
    }
  }
}
```

---

### 6.7 Unlock Screen

- **Method & Path:** `POST /api/v1/auth/unlock`
- **Auth:** Bearer Token (`allow-locked`)
- **Function:** Verifies the owner's password and clears `is_locked` on the current session.

**Request Payload:**

```json
{
  "password": "YourStrong#Password123"
}
```

**Sample Response (`200 OK`):**

```json
{
  "status": "success",
  "message": "Session unlocked.",
  "data": {
    "session": {
      "id": 1,
      "name": "Chrome on Windows",
      "ip_address": "127.0.0.1",
      "user_agent": "PostmanRuntime/7.43.0",
      "remember": false,
      "is_locked": false,
      "locked_at": null,
      "last_used_at": "2026-12-05T22:06:00+00:00",
      "expires_at": "2026-12-06T22:01:00+00:00",
      "created_at": "2026-12-05T22:01:00+00:00",
      "is_current": true
    },
    "user": {
      "id": 1,
      "name": "Sylvester Eredire",
      "email": "you@yourdomain.com",
      "session_timeout_minutes": 30,
      "last_login_at": "2026-12-05T22:01:00+00:00",
      "last_login_ip": "127.0.0.1"
    }
  }
}
```

---

### 6.8 Logout (Current Session)

- **Method & Path:** `POST /api/v1/auth/logout`
- **Auth:** Bearer Token (`allow-locked`)
- **Function:** Permanently revokes the current bearer token.

**Sample Response (`200 OK`):**

```json
{
  "status": "success",
  "message": "Logged out successfully.",
  "data": null
}
```

---

### 6.9 Logout All Sessions

- **Method & Path:** `POST /api/v1/auth/logout-all`
- **Auth:** Bearer Token (unlocked)
- **Function:** Revokes all access tokens for the owner (or all *other* tokens if `keep_current` is `true`).

**Request Payload:**

```json
{
  "keep_current": true
}
```

**Sample Response (`200 OK`):**

```json
{
  "status": "success",
  "message": "Sessions revoked successfully.",
  "data": {
    "revoked_count": 2
  }
}
```

---

### 6.10 Update Profile

- **Method & Path:** `PUT /api/v1/auth/profile`
- **Auth:** Bearer Token (unlocked)
- **Function:** Updates the owner's `name` and/or `email`. Requires `current_password` whenever `email` is changed.

**Request Payload:**

```json
{
  "name": "Sylvester Eredire",
  "email": "new-email@yourdomain.com",
  "current_password": "YourStrong#Password123"
}
```

**Sample Response (`200 OK`):**

```json
{
  "status": "success",
  "message": "Profile updated successfully.",
  "data": {
    "user": {
      "id": 1,
      "name": "Sylvester Eredire",
      "email": "new-email@yourdomain.com",
      "session_timeout_minutes": 30,
      "last_login_at": "2026-12-05T22:01:00+00:00",
      "last_login_ip": "127.0.0.1"
    }
  }
}
```

---

### 6.11 Change Password

- **Method & Path:** `PUT /api/v1/auth/password`
- **Auth:** Bearer Token (unlocked)
- **Function:** Updates the owner's password after verifying `current_password` and strong password policy, then revokes all other active sessions.

**Request Payload:**

```json
{
  "current_password": "YourStrong#Password123",
  "password": "UpdatedStrong#Password789",
  "password_confirmation": "UpdatedStrong#Password789"
}
```

**Sample Response (`200 OK`):**

```json
{
  "status": "success",
  "message": "Password updated successfully.",
  "data": {
    "revoked_other_sessions": 1
  }
}
```

---

### 6.12 Update Automatic Session Timeout

- **Method & Path:** `PUT /api/v1/auth/session-timeout`
- **Auth:** Bearer Token (unlocked)
- **Function:** Configures the automatic sliding inactivity timeout (`5` to `1440` minutes, NFR-02).

**Request Payload:**

```json
{
  "session_timeout_minutes": 45
}
```

**Sample Response (`200 OK`):**

```json
{
  "status": "success",
  "message": "Session timeout updated.",
  "data": {
    "user": {
      "id": 1,
      "name": "Sylvester Eredire",
      "email": "you@yourdomain.com",
      "session_timeout_minutes": 45,
      "last_login_at": "2026-12-05T22:01:00+00:00",
      "last_login_ip": "127.0.0.1"
    }
  }
}
```

---

### 6.13 List Active Sessions

- **Method & Path:** `GET /api/v1/auth/sessions`
- **Auth:** Bearer Token (unlocked)
- **Function:** Lists all active access token sessions for the owner, ordered by most recently used.

**Sample Response (`200 OK`):**

```json
{
  "status": "success",
  "message": "Active sessions retrieved.",
  "data": {
    "sessions": [
      {
        "id": 1,
        "name": "Chrome on Windows",
        "ip_address": "127.0.0.1",
        "user_agent": "PostmanRuntime/7.43.0",
        "remember": false,
        "is_locked": false,
        "locked_at": null,
        "last_used_at": "2026-12-05T22:08:00+00:00",
        "expires_at": "2026-12-06T22:01:00+00:00",
        "created_at": "2026-12-05T22:01:00+00:00",
        "is_current": true
      }
    ]
  }
}
```

---

### 6.14 Revoke Specific Session

- **Method & Path:** `DELETE /api/v1/auth/sessions/{id}`
- **Auth:** Bearer Token (unlocked)
- **Function:** Revokes a specific session by ID. Returns `404` if not found.

**Sample Response (`200 OK`):**

```json
{
  "status": "success",
  "message": "Session revoked successfully.",
  "data": null
}
```
