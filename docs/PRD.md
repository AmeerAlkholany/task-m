# TaskFlow — Product Requirements Document (PRD)

Version: 1.0 (MVP)
Status: Draft for approval
Date: 2026-12-25

## 1. Product Overview

TaskFlow is a personal task management app for one person. A user signs up, creates tasks, groups them in projects, and tracks what is done. The backend is a Laravel REST API. The mobile client is a Flutter app for Android and iOS.

## 2. Problem Statement

People need a simple way to capture tasks, set priorities and due dates, and see what to do next. TaskFlow gives one focused list per user. Data stays private to that user.

## 3. Goals (MVP)

1. A user can register, log in, and log out securely.
2. A user sees only their own tasks and projects.
3. A user can create, read, update, and delete tasks.
4. A user can group tasks in projects.
5. A user can filter tasks by status, priority, project, and search text.
6. The API is versioned, stable, and documented.
7. The mobile app handles loading, empty, and error states.

## 4. Non-Goals (MVP)

- Team or shared projects (personal projects are in the MVP)
- Real-time sync between devices
- Push notifications and reminders
- Attachments and file uploads
- Recurring tasks
- Subtasks and tags
- Web dashboard
- Social login and password reset by email (planned after MVP)

## 5. Target User

One person who manages their own work with a phone. The app holds private data. All data belongs to one user account.

## 6. MVP Scope

### 6.1 Accounts and Auth

- Register with name, email, and password.
- Log in with email and password.
- Log out (revoke the current token).
- View the current user profile.
- Update the profile name and email (optional helper endpoint).
- Each account can hold many tokens (one per device).
- Tokens are issued by Laravel Sanctum. The client sends `Authorization: Bearer <token>`.

### 6.2 Projects

- Create, list, view, update, and delete projects.
- Each project has a name and a color.
- A project can be archived. Archived projects hide from the default list.
- A user can have only one project with the same name (case-insensitive check).

### 6.3 Tasks

- Create, list, view, update, and delete tasks.
- Task fields: title, description, status, priority, due date, project (optional), completion time.
- Status values: `todo`, `in_progress`, `done`.
- Priority values: `low`, `medium`, `high`.
- When status changes to `done`, the API sets `completed_at`. When status leaves `done`, the API clears it.
- A task belongs to one user. A task can belong to zero or one project.
- Deleting a project keeps its tasks and sets `project_id` to `null`.

### 6.4 Task Lists and Filters

- Filter by status, priority, project, and due date range.
- Search in title and description.
- Sort by due date, created date, updated date, or priority.
- Paginate the list.

### 6.5 Mobile App Screens

1. Splash / session check
2. Login
3. Register
4. Task list (home) with filter chips
5. Task create / edit form
6. Task details
7. Project list
8. Project create / edit form
9. Profile with logout

## 7. Functional Requirements

| ID | Requirement |
|----|-------------|
| FR-01 | The API rejects any request without a valid token with `401`. |
| FR-02 | A user cannot read, change, or delete another user's task or project. The API returns `404` in this case. |
| FR-03 | Register returns a token and user data. |
| FR-04 | Login with wrong credentials returns `422` with a clear message. |
| FR-05 | Duplicate email on register returns `422` with field errors. |
| FR-06 | Task title is required and limited to 255 characters. |
| FR-07 | Due date is stored in UTC and shown in the device time zone. |
| FR-08 | The task list supports filters, search, sort, and page size (default 15, max 100). |
| FR-09 | Every response uses the standard envelope defined in `API_SPEC.md`. |
| FR-10 | The mobile app stores the token in secure storage and attaches it to each request. |
| FR-11 | On `401`, the mobile app clears the session and sends the user to Login. |

## 8. Non-Functional Requirements

- **Security:** Password hashing (bcrypt), token auth, HTTPS only in production, rate limit on auth routes (10 requests per minute per IP).
- **Performance:** Task list response under 300 ms at p95 for 1,000 tasks per user. Indexed queries.
- **Reliability:** All write actions run in database transactions where more than one table changes.
- **Maintainability:** Clean layers, typed DTOs, tests for every endpoint.
- **Portability:** Android and iOS from one Flutter code base. Minimum Android 8.0, iOS 14.

## 9. Success Metrics (MVP)

- A new user can register, add a task, and complete it in under 2 minutes.
- All API tests pass.
- No cross-user data access in tests.

## 10. Assumptions and Constraints

- The API serves one app type (mobile). No web session auth is needed.
- The backend runs on PHP 8.3 or newer, Laravel 12, MySQL 8.
- The Flutter app uses Riverpod, Dio, and GoRouter. It lives in a separate repo.
- Email verification and password reset are not in the MVP.

## 11. Risks

| Risk | Impact | Mitigation |
|------|--------|------------|
| Token theft | High | HTTPS, secure storage, token revoke on logout |
| Repo starts on Laravel 13 and SQLite | Medium | Align the skeleton to Laravel 12 + MySQL in Phase 0 (needs approval) |
| Scope growth | Medium | Keep MVP list closed; extra features go to Phase 6 |
| Offline needs | Medium | Not in MVP; design the client so a local cache can be added later |

## 12. Approval Gate

No code is written before this PRD, `ARCHITECTURE.md`, `DATABASE.md`, `API_SPEC.md`, and `ROADMAP.md` are approved.
