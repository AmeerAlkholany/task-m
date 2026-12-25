# TaskFlow — REST API Specification

Version: v1
Base URL: `https://api.taskflow.example/api/v1`
Auth: Laravel Sanctum personal access tokens
Transport: HTTPS, JSON
Date: 2026-12-25

## 1. Conventions

### 1.1 Headers

Request headers:
```
Accept: application/json
Content-Type: application/json
Authorization: Bearer <token>
```

### 1.2 Date Format

All dates use ISO 8601 in UTC: `2026-12-25T14:30:00Z`. Date-only values are not used in the API.

### 1.3 Pagination

List endpoints use `page` (default 1) and `per_page` (default 15, max 100).
Pagination meta:
```json
"meta": {
  "current_page": 1,
  "per_page": 15,
  "total": 42,
  "last_page": 3
}
```

### 1.4 IDs

All IDs are integers (BIGINT). The API treats IDs as numbers, not strings.

## 2. Response Envelope

### 2.1 Success (single item)

```json
{
  "success": true,
  "message": "Task retrieved.",
  "data": { }
}
```

### 2.2 Success (list)

```json
{
  "success": true,
  "message": "Tasks retrieved.",
  "data": [ ],
  "meta": { "current_page": 1, "per_page": 15, "total": 0, "last_page": 1 }
}
```

### 2.3 Error

```json
{
  "success": false,
  "message": "The given data was invalid.",
  "code": "VALIDATION_ERROR",
  "errors": {
    "title": ["The title field is required."]
  }
}
```

`errors` appears only for validation errors. `code` is a stable machine string.

## 3. HTTP Status Codes

| Code | When | Code string |
|------|------|-------------|
| 200 | Read or update success | `OK` |
| 201 | Resource created | `CREATED` |
| 422 | Validation or business rule failure | `VALIDATION_ERROR` |
| 401 | Missing or bad token | `UNAUTHENTICATED` |
| 403 | Authenticated but not allowed | `FORBIDDEN` |
| 404 | Resource does not exist or belongs to another user | `NOT_FOUND` |
| 429 | Too many requests | `TOO_MANY_REQUESTS` |
| 500 | Server error | `SERVER_ERROR` |
| 405 | Method not allowed | `METHOD_NOT_ALLOWED` |

Rules:
- A resource owned by another user returns `404`, not `403`. This hides who owns what.
- `403` is reserved for cases where the user knows the route but is not allowed.
- Delete returns `200` with `{ "success": true, "message": "Task deleted.", "data": null }`.

## 4. Resources

### 4.1 User

```json
{
  "id": 1,
  "name": "Ameer",
  "email": "ameer@example.com",
  "created_at": "2026-12-25T10:00:00Z"
}
```

### 4.2 Project

```json
{
  "id": 3,
  "name": "Work",
  "color": "#3B82F6",
  "is_archived": false,
  "tasks_count": 4,
  "created_at": "2026-12-25T10:05:00Z",
  "updated_at": "2026-12-25T10:05:00Z"
}
```

`tasks_count` is present only on the project detail and project list.

### 4.3 Task

```json
{
  "id": 10,
  "title": "Write the report",
  "description": "Quarterly report for the team.",
  "status": "todo",
  "priority": "high",
  "due_at": "2026-12-28T12:00:00Z",
  "completed_at": null,
  "project": { "id": 3, "name": "Work", "color": "#3B82F6" },
  "created_at": "2026-12-25T10:10:00Z",
  "updated_at": "2026-12-25T10:10:00Z"
}
```

`project` is `null` when the task has no project. Only `id`, `name`, and `color` are included.

## 5. Endpoints

### 5.1 Health

`GET /up` — Laravel health route. Returns `200` when the app is up. Not in the envelope.

### 5.2 Auth

#### POST `/auth/register` — Public
Request:
```json
{
  "name": "Ameer",
  "email": "ameer@example.com",
  "password": "secret123",
  "password_confirmation": "secret123",
  "device_name": "Pixel 8"
}
```
Rules: `name` required, max 100. `email` required, valid email, unique, max 255. `password` required, min 8, confirmed. `device_name` optional, max 100, default `mobile`.
Response `201`:
```json
{
  "success": true,
  "message": "Account created.",
  "data": {
    "user": { "id": 1, "name": "Ameer", "email": "ameer@example.com" },
    "token": "1|abc...",
    "token_type": "Bearer"
  }
}
```

#### POST `/auth/login` — Public, rate limited
Request:
```json
{ "email": "ameer@example.com", "password": "secret123", "device_name": "Pixel 8" }
```
Response `200`: same shape as register.
Failure `422` with message `The provided credentials are incorrect.` and `code: VALIDATION_ERROR`.

#### POST `/auth/logout` — Auth
Revokes the current token. Response `200`:
```json
{ "success": true, "message": "Logged out.", "data": null }
```

#### GET `/auth/me` — Auth
Returns the current user in `data`.

#### PATCH `/auth/me` — Auth
Updates `name` and/or `email`. Response `200` with the updated user.

### 5.3 Projects — All require auth

| Method | Path | Action | Success |
|--------|------|--------|---------|
| GET | `/projects` | List projects | `200` list |
| POST | `/projects` | Create project | `201` project |
| GET | `/projects/{project}` | Get project | `200` project |
| PATCH | `/projects/{project}` | Update project | `200` project |
| DELETE | `/projects/{project}` | Delete project | `200` null |

Query filters for `GET /projects`: `is_archived` (`true`/`false`/`1`/`0`, default `false`), `search` (matches name), `sort` (`name`, `-name`, `created_at`, `-created_at`, default `name`), `page`, `per_page` (default 15, max 100).

Create / update body:
```json
{ "name": "Work", "color": "#3B82F6", "is_archived": false }
```
Rules:
- `name` required on create, sometimes on update; string, max 100; unique per user.
- `color` sometimes; pattern `^#[0-9A-Fa-f]{6}$`; default `#3B82F6`.
- `is_archived` sometimes, boolean.

### 5.4 Tasks — All require auth

| Method | Path | Action | Success |
|--------|------|--------|---------|
| GET | `/tasks` | List tasks | `200` list |
| POST | `/tasks` | Create task | `201` task |
| GET | `/tasks/{task}` | Get task | `200` task |
| PATCH | `/tasks/{task}` | Update task | `200` task |
| DELETE | `/tasks/{task}` | Delete task | `200` null |

Query parameters for `GET /tasks`:

| Name | Type | Notes |
|------|------|-------|
| status | string | One of `todo`, `in_progress`, `done` |
| priority | string | One of `low`, `medium`, `high` |
| project_id | integer | Filter by project. `0` means tasks with no project |
| search | string | Matches title or description |
| due_from | date (ISO 8601) | `due_at >= due_from` |
| due_to | date (ISO 8601) | `due_at <= due_to` |
| sort | string | `due_at`, `-due_at`, `created_at`, `-created_at`, `updated_at`, `-updated_at`, `priority`, `-priority`. Default: `due_at asc` with nulls last |
| page | integer | Default 1 |
| per_page | integer | Default 15, max 100 |

Create body:
```json
{
  "title": "Write the report",
  "description": "Quarterly report.",
  "status": "todo",
  "priority": "high",
  "due_at": "2026-12-28T12:00:00Z",
  "project_id": 3
}
```
Create rules:
- `title` required, string, max 255.
- `description` nullable, string, max 5000.
- `status` sometimes, enum, default `todo`.
- `priority` sometimes, enum, default `medium`.
- `due_at` nullable, valid date. It must be in the future on create, unless omitted.
- `project_id` nullable, integer; must exist and belong to the user.

Update rules: same fields, all `sometimes`. On update, `due_at` may be past.
Status rule: when `status` changes to `done` and `completed_at` is null, set `completed_at` to now (UTC). When `status` changes from `done` to another value, set `completed_at` to null. A task created with `status: done` also gets `completed_at` set to now. The client cannot send `completed_at`; if sent, it is ignored.

Validation notes:
- `due_to` must be after or equal to `due_from`.
- `project_id` must be an existing project owned by the current user. Otherwise the API returns `422` with an error on `project_id`.
- `per_page` over 100 returns `422`.

## 6. Error Response Examples

Validation error `422`:
```json
{
  "success": false,
  "message": "The given data was invalid.",
  "code": "VALIDATION_ERROR",
  "errors": { "title": ["The title field is required."] }
}
```

Unauthenticated `401`:
```json
{ "success": false, "message": "Unauthenticated.", "code": "UNAUTHENTICATED" }
```

Not found `404`:
```json
{ "success": false, "message": "Resource not found.", "code": "NOT_FOUND" }
```

Rate limit `429`:
```json
{ "success": false, "message": "Too many attempts. Try again later.", "code": "TOO_MANY_REQUESTS" }
```

## 7. Versioning and Compatibility

- The version is in the path (`/api/v1`).
- New optional fields and new endpoints do not break the version.
- Removing or renaming a field needs `/api/v2`.
- Unknown query parameters are ignored.

## 8. Security Notes

- Auth routes are rate limited: 10 requests per minute per IP.
- Tokens do not expire in the MVP. The client revokes on logout. Expiry can be added with `expires_at`.
- Every route except register and login needs `auth:sanctum`.
- The server removes token values (the hidden part) from all logs.
