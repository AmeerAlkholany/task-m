# TaskFlow — Development Roadmap

Version: 1.0 (MVP)
Date: 2026-12-25
Status: Draft for approval — no implementation starts before approval.

Each phase ends with a check. Do not start the next phase before the check passes.

## Phase 0 — Foundations and Environment

Goal: a clean backend and mobile project that talk to each other.

Backend:
- Decide Laravel version (12 or current 13) and set MySQL in `.env`.
- Install Sanctum. Publish its migration.
- Enable `routes/api.php` with the `/api/v1` prefix.
- Add the response envelope helper and the exception renderer.
- Set app time zone to UTC.

Mobile (separate repo `taskflow-mobile`):
- Create the Flutter project. Add `flutter_riverpod`, `dio`, `go_router`, `flutter_secure_storage`.
- Add core folders, theme, Dio client, and router shell.
- Add `API_BASE_URL` via `--dart-define`.

Check:
- `php artisan test` passes on an empty smoke test.
- `GET /up` returns `200`.
- Flutter app builds and shows a placeholder screen that reads the health route.

## Phase 1 — Authentication (Backend + Mobile)

Backend:
- Register, login, logout, get profile, update profile.
- Form requests, resources, `AuthService`.
- Rate limit auth routes.
- Tests: success, wrong password, duplicate email, missing token, logout revokes token.

Mobile:
- Login and Register screens with form validation.
- Token saved in secure storage. Auth interceptor.
- Auth provider and router redirect guard.
- Profile screen with logout.
- On `401`, clear the session and go to Login.

Check:
- User can register in the app, close the app, reopen it, and stay logged in.
- Logout sends the user to Login. The old token returns `401`.

## Phase 2 — Tasks CRUD (Backend + Mobile)

Backend:
- `projects` and `tasks` migrations with indexes.
- Models, enums, relations, factories.
- Task create, list (no filters yet), get, update, delete.
- Ownership policy. Other users get `404`.
- `completed_at` rule on status change.
- Tests for all cases above.

Mobile:
- Task list screen with loading, empty, error, and data states.
- Task create and edit form with title, description, status, priority, due date.
- Task detail screen. Delete with confirmation.
- Task providers and repositories.

Check:
- A user can add, edit, complete, and delete tasks in the app.
- Task list matches the database.

## Phase 3 — Projects

Backend:
- Projects CRUD with archive flag and `tasks_count`.
- Project name unique per user. Color format check.
- Task `project_id` ownership check.
- Delete project sets task `project_id` to null.
- Tests.

Mobile:
- Project list (active / archived), create, edit, archive, delete.
- Project dropdown in the task form.
- Filter tasks by project from the project detail view.

Check:
- Tasks stay after their project is deleted.
- Archived projects hide from the default list.

## Phase 4 — Filters, Search, Sorting, Pagination

Backend:
- Task list query: status, priority, project_id, search, due range.
- Sort options and custom priority order.
- Pagination meta. Limit `per_page` to 100.
- Tests for each filter and sort option, plus combined filters.

Mobile:
- Filter chips on the task list. Search field with debounce.
- Infinite scroll pagination.
- Filter state in a Riverpod provider.

Check:
- Filters and search return correct results in the app.
- Scrolling loads the next page.

## Phase 5 — Polish, Hardening, Release Prep

- Code review pass: layers, naming, no dead code.
- Run the full test suite on MySQL in CI.
- Seeder for local data. API error messages reviewed.
- Mobile: empty and error states on all screens, app icon, splash, app name.
- Basic manual test plan on one Android device and one iOS simulator (if available).
- Backend deployment image: `Dockerfile`, `docker/render-entrypoint.sh`, `.dockerignore`, Render settings. See `ARCHITECTURE.md` section 7.

Check:
- All tests pass.
- A full user flow works on a device: register, project, task, filter, complete, logout.

## Phase 6 — Post-MVP (planned, needs separate approval)

- Password reset by email and email verification.
- Task reminders with local notifications and push.
- Tags and subtasks.
- Recurring tasks.
- Offline cache and sync.
- Attachments via file upload.
- Token expiry and refresh policy.
- Dark mode.

## Milestone Summary

| Phase | Scope | Depends on |
|-------|-------|------------|
| 0 | Foundations | Docs approval |
| 1 | Auth | 0 |
| 2 | Tasks CRUD | 1 |
| 3 | Projects | 2 |
| 4 | Filters and pagination | 3 |
| 5 | Polish and release prep | 4 |
| 6 | Post-MVP | 5 |

## Approval Gate

Decided: mobile app in a separate repo, Projects in the MVP. Reply with approval and answers to the remaining open questions in `ARCHITECTURE.md` before Phase 0 starts.

## Implementation Status (Backend)

All backend phases (0 to 4) are implemented and covered by feature tests. Flutter is not implemented yet.

| Phase | Backend status | Notes |
|-------|----------------|-------|
| 0 | Done | Sanctum 4.5, `/api/v1` routes, `ApiResponse` envelope, `ApiExceptionRenderer`, UTC time zone, health test |
| 1 | Done | Register, login, logout, get and update profile, rate limit `auth` (10/min) |
| 2 | Done | Tasks CRUD, ownership 404, `completed_at` rule |
| 3 | Done | Projects CRUD, archive flag, `tasks_count`, unique name per user, delete keeps tasks |
| 4 | Done | Task filters, search, due range, sort, pagination (max 100) |
| 5 | In progress | Backend verified on MySQL 8.0.46 (Docker). Deployment image for Render added. CI pipeline and release prep are not started. |
| Mobile | Not started | Separate repo `taskflow-mobile` |

Backend checks: `php artisan migrate`, `php artisan db:seed` and `php artisan test` pass on SQLite and on MySQL 8.0.46 (Docker image `mysql:8.0`, 35 tests, 231 assertions).
MySQL run steps are in `DATABASE.md` section 8.1. CI on MySQL is not set up yet.
