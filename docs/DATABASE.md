# TaskFlow — Database Design

Version: 1.0 (MVP)
Engine: MySQL 8.0, InnoDB, `utf8mb4` / `utf8mb4_unicode_ci`
ORM: Laravel Eloquent
Date: 2026-12-25

## 1. Conventions

- Table names are plural, snake_case.
- Primary key: unsigned `BIGINT` `id`, auto-increment.
- Foreign keys use `BIGINT UNSIGNED` and an index.
- Every table has `created_at` and `updated_at` (nullable).
- Dates and times are stored in UTC (`timestamp` / `datetime`), with `DATETIME` columns for business dates (`due_at`, `completed_at`).
- Enums are stored as `VARCHAR` with a PHP backed enum and a CHECK rule in the app layer. This keeps migrations simple and allows new values later.
- Soft deletes are not used in the MVP. Deletes are hard deletes with the ownership rules below.

## 2. Entity Relationship Overview

```
users 1 ──── * projects
users 1 ──── * tasks
users 1 ──── * personal_access_tokens
projects 1 ──── * tasks   (tasks.project_id is nullable; on project delete -> SET NULL)
```

- One user has many projects.
- One user has many tasks.
- One project has many tasks.
- A task belongs to zero or one project.
- A task and a project always belong to the same user. The application enforces this.

## 3. Tables

### 3.1 `users`

| Column | Type | Null | Default | Notes |
|--------|------|------|---------|-------|
| id | BIGINT UNSIGNED | NO | auto | PK |
| name | VARCHAR(100) | NO | | Display name |
| email | VARCHAR(255) | NO | | UNIQUE |
| password | VARCHAR(255) | NO | | bcrypt hash |
| created_at | TIMESTAMP | YES | NULL | |
| updated_at | TIMESTAMP | YES | NULL | |

Indexes: `UNIQUE (email)`.
Note: The default Laravel `email_verified_at` column can stay for future use. The MVP does not verify email.

### 3.2 `personal_access_tokens` (Sanctum)

Standard Sanctum table. It holds `tokenable_type`, `tokenable_id`, `name` (device name), `token` (SHA-256 hash, unique), `abilities` (JSON), `last_used_at`, `expires_at`, timestamps.
Indexes: `UNIQUE (token)`, `INDEX (tokenable_type, tokenable_id)`.

### 3.3 `projects`

| Column | Type | Null | Default | Notes |
|--------|------|------|---------|-------|
| id | BIGINT UNSIGNED | NO | auto | PK |
| user_id | BIGINT UNSIGNED | NO | | FK -> users.id, ON DELETE CASCADE |
| name | VARCHAR(100) | NO | | |
| color | VARCHAR(7) | NO | `#3B82F6` | Hex color (`#RRGGBB`) |
| is_archived | TINYINT(1) | NO | 0 | Archived projects hide from the default list |
| created_at | TIMESTAMP | YES | NULL | |
| updated_at | TIMESTAMP | YES | NULL | |

Indexes:
- `INDEX (user_id, is_archived)`
- `UNIQUE (user_id, name)` — names are unique per user. Laravel trims surrounding spaces before validation. On MySQL the check is case-insensitive because the column uses `utf8mb4_unicode_ci`.

### 3.4 `tasks`

| Column | Type | Null | Default | Notes |
|--------|------|------|---------|-------|
| id | BIGINT UNSIGNED | NO | auto | PK |
| user_id | BIGINT UNSIGNED | NO | | FK -> users.id, ON DELETE CASCADE |
| project_id | BIGINT UNSIGNED | YES | NULL | FK -> projects.id, ON DELETE SET NULL |
| title | VARCHAR(255) | NO | | Required |
| description | TEXT | YES | NULL | Optional, max 5,000 characters |
| status | VARCHAR(20) | NO | `todo` | `todo`, `in_progress`, `done` |
| priority | VARCHAR(10) | NO | `medium` | `low`, `medium`, `high` |
| due_at | DATETIME | YES | NULL | UTC, optional |
| completed_at | DATETIME | YES | NULL | UTC, set when status becomes `done` |
| created_at | TIMESTAMP | YES | NULL | |
| updated_at | TIMESTAMP | YES | NULL | |

Indexes:
- `INDEX (user_id, status)`
- `INDEX (user_id, due_at)`
- `INDEX (user_id, priority)`
- `INDEX (project_id)`

Rules enforced by the application:
- `project_id`, when present, must belong to the same `user_id`. A request that points to another user's project returns `422`.
- `completed_at` is set automatically on the transition to `done` and cleared on the transition away from `done`. The client cannot set it directly.
- Sorting by priority uses a custom order (`high` > `medium` > `low`), not the text order.

## 4. Migrations Order

1. `create_users_table` (exists in Laravel skeleton)
2. `create_cache_table` (exists)
3. `create_jobs_table` (exists)
4. `create_personal_access_tokens_table` (Sanctum publish)
5. `create_projects_table`
6. `create_tasks_table`

## 5. PHP Enums

- `App\Enums\TaskStatus`: `Todo = 'todo'`, `InProgress = 'in_progress'`, `Done = 'done'`
- `App\Enums\TaskPriority`: `Low = 'low'`, `Medium = 'medium'`, `High = 'high'`

Models cast these columns to the enums.

## 6. Relationship Summary (Eloquent)

- `User`: `hasMany(Project)`, `hasMany(Task)`, `morphMany(PersonalAccessToken)`
- `Project`: `belongsTo(User)`, `hasMany(Task)`
- `Task`: `belongsTo(User)`, `belongsTo(Project)`

## 7. Data Integrity Rules

- Delete user -> cascade delete their tasks, projects, and tokens.
- Delete project -> set `project_id = NULL` on its tasks. Tasks stay.
- Delete task -> remove only that task.
- All list and detail queries filter by `user_id = auth()->id()` or use ownership checks in policies.

## 8. Seed Data

The seeder creates one test user (`test@example.com`) with one project and five tasks for local development. Factories exist for `User`, `Project`, and `Task` for tests.

## 8.1 Implementation Notes

- Migrations added: `2025_12_25_000001_create_personal_access_tokens_table`, `2025_12_25_000002_create_projects_table`, `2025_12_25_000003_create_tasks_table`.
- Helpers: `AuthService::login` returns the same error for an unknown email and a wrong password.

### MySQL 8 verification

- Verified on MySQL 8.0.46 (Docker image `mysql:8.0`): all 6 migrations run, the seeder runs, and all 35 tests (231 assertions) pass.
- No migration or query changes were needed for MySQL. The schema matches this document: InnoDB tables, `utf8mb4` / `utf8mb4_unicode_ci`, the listed indexes, `tasks.user_id` and `projects.user_id` cascade on delete, and `tasks.project_id` sets null on project delete.
- The seeder test user gets password `password` as expected. Project names are unique per user without regard to letter case on MySQL, because of the column collation. On SQLite the same check is case-sensitive. MySQL is the target database.
- The default `.env` keeps SQLite for local work. `.env.example` holds the MySQL settings.
- `phpunit.xml` defaults to SQLite in-memory. To run the tests on MySQL, pass MySQL values as environment variables. They override `phpunit.xml`:

```bash
docker run -d --name taskflow-mysql \
  -e MYSQL_ROOT_PASSWORD=root -e MYSQL_DATABASE=taskflow \
  -p 127.0.0.1:3306:3306 mysql:8.0
docker exec taskflow-mysql mysql -uroot -proot \
  -e "CREATE DATABASE IF NOT EXISTS taskflow_testing"

DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 \
DB_DATABASE=taskflow_testing DB_USERNAME=root DB_PASSWORD=root \
php artisan test
```

- To run migrations and seed data on MySQL, use the same `DB_*` variables with `DB_DATABASE=taskflow` and run `php artisan migrate --force` and `php artisan db:seed --force`.

## 9. Future Tables (Not in MVP)

`tags` + `task_tag`, `subtasks`, `task_reminders`, `devices` (push tokens), `attachments`. Each future table follows the same conventions and uses `user_id` ownership.
