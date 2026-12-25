# TaskFlow — Architecture

Version: 1.0 (MVP)
Date: 2026-12-25

## 1. System Overview

```
+-------------------+        HTTPS / JSON        +-------------------------+
|  Flutter mobile   |  ---------------------->   |  Laravel REST API       |
|  (Android / iOS)  |  <----------------------   |  (PHP 8.3+, Laravel 12) |
|  Riverpod          |   Bearer token (Sanctum)  |  Routes -> Controllers  |
|  Dio + GoRouter    |                           |  -> Services -> Eloquent|
+-------------------+                           +-----------+-------------+
                                                             |
                                                             v
                                                     +---------------+
                                                     |    MySQL 8    |
                                                     +---------------+
```

- One backend serves one type of client: the mobile app.
- Auth is token based (Sanctum personal access tokens). No session cookies.
- The API holds all business rules. The app holds UI state and a thin cache only.

## 2. Repository Layout (decided)

The backend and the mobile app use two separate repositories.

Backend repo (this repo):
```
taskflow-api/
├─ app/
├─ database/
├─ docs/
├─ routes/api.php
└─ tests/
```

Mobile repo (separate):
```
taskflow-mobile/
├─ lib/
└─ test/
```

Decision: Projects are in the MVP. The mobile app lives in its own repo.

## 3. Backend Architecture (Laravel)

### 3.1 Layers

Implemented files live in the folders listed in 3.2. Each controller is thin, each service holds the business rules, and `ApiExceptionRenderer` builds every API error.

```
Request -> Route -> Middleware (auth:sanctum, throttle)
        -> FormRequest (validation)
        -> Controller (thin: call a service, return a Resource)
        -> Service / Action (business rules, transactions)
        -> Eloquent Model -> MySQL
        -> API Resource (JSON shape)
        -> Response (standard envelope)
```

Rules:
- Controllers do not hold business logic. They validate, call one service method, and return a response.
- Services hold business rules: ownership check, status/completed_at rule, project ownership check.
- Models hold relations, casts, and scopes only.
- API Resources control the exact JSON shape. They never expose raw models.

### 3.2 Folder Plan

```
app/
├─ Enums/                 TaskStatus.php, TaskPriority.php
├─ Http/
│  ├─ Controllers/Api/V1/ AuthController, ProjectController, TaskController
│  ├─ Requests/Api/V1/    RegisterRequest, LoginRequest, StoreTaskRequest,
│  │                      UpdateTaskRequest, StoreProjectRequest, UpdateProjectRequest
│  ├─ Resources/          UserResource, ProjectResource, TaskResource
│  └─ Middleware/         (default Laravel)
├─ Models/                User, Project, Task
├─ Policies/              ProjectPolicy, TaskPolicy
├─ Services/              AuthService, ProjectService, TaskService
├─ Support/               ApiResponse.php (success/error envelope helpers)
└─ Exceptions/            ApiExceptionRenderer.php
```

### 3.3 Routing

- All API routes are in `routes/api.php` under `Route::prefix('v1')`.
- `bootstrap/app.php` registers the `api` route file (`withRouting(api: ...)`).
- Public routes: `POST /v1/auth/register`, `POST /v1/auth/login`.
- Protected group: `middleware('auth:sanctum')`.
- `bootstrap/app.php` already forces JSON rendering on `api/*`. Keep that.

### 3.4 Auth Flow

1. Register or login creates a Sanctum token with the `device_name`.
2. The API returns the plain token once.
3. The app stores the token in secure storage.
4. Each request sends `Authorization: Bearer <token>`.
5. Logout deletes the current access token.

### 3.5 Error Handling

- One exception renderer in `bootstrap/app.php` (or `ApiExceptionRenderer`) turns exceptions into the standard envelope.
- Validation: `ValidationException` -> `422 VALIDATION_ERROR` with `errors`.
- Auth: `AuthenticationException` -> `401 UNAUTHENTICATED`.
- Model not found: `ModelNotFoundException` -> `404 NOT_FOUND`.
- Throttle: `ThrottleRequestsException` -> `429 TOO_MANY_REQUESTS`.
- Unexpected errors: `500 SERVER_ERROR`. Details show only when `APP_DEBUG=true`.

### 3.6 Transactions and Queries

- Create/update task and project: single-row writes. Use a transaction when a rule checks then writes.
- Queries always scope by `user_id`. Policies add a second check on route-model-bound items.
- Eager load `project:id,name,color` for task lists to avoid N+1.
- `withCount('tasks')` on project lists.
- Indexes as defined in `DATABASE.md`.

### 3.7 Testing

- Pest (already in `composer.json`).
- Feature tests per endpoint: happy path, validation failure, unauthenticated, cross-user access.
- `RefreshDatabase` with SQLite in-memory by default, and MySQL 8 for parity. The full suite passes on both. See `DATABASE.md` section 8.1 for the MySQL command.

### 3.8 Target Version Decision

The repo started as a Laravel 13 skeleton with SQLite. The implementation keeps the Laravel 13 skeleton and adds Sanctum 4.5, which supports Laravel 13. This avoids a full framework downgrade.

Database:
- MySQL 8 is the target. `.env.example` holds the MySQL settings.
- Verified on MySQL 8.0.46 in Docker: all migrations, the seeder, and the full test suite pass with no MySQL-specific code changes.
- SQLite stays the default in `.env` and `phpunit.xml` for quick local runs. Set the `DB_*` values to MySQL to run the API or the tests on MySQL. CI on MySQL is not set up yet.

## 4. Flutter Architecture

### 4.1 Pattern

Feature-first folders with three layers per feature: `data`, `domain` (light), `presentation`.

```
lib/
├─ main.dart
├─ app.dart                  MaterialApp.router + theme
├─ core/
│  ├─ config/                env.dart (baseUrl)
│  ├─ network/               dio_client.dart, auth_interceptor.dart,
│  │                         error_interceptor.dart, api_exception.dart
│  ├─ storage/               secure_storage.dart (token)
│  ├─ router/                app_router.dart (GoRouter, redirect guard)
│  ├─ theme/                 app_theme.dart, app_colors.dart
│  └─ widgets/               app_button, app_text_field, empty_state, error_view
├─ features/
│  ├─ auth/
│  │  ├─ data/               auth_api.dart, auth_repository.dart
│  │  ├─ models/             user.dart, auth_response.dart
│  │  ├─ providers/          auth_provider.dart (AsyncNotifier)
│  │  └─ presentation/       login_screen.dart, register_screen.dart
│  ├─ tasks/
│  │  ├─ data/               task_api.dart, task_repository.dart
│  │  ├─ models/             task.dart, task_filters.dart, paginated.dart
│  │  ├─ providers/          task_list_provider.dart, task_form_provider.dart
│  │  └─ presentation/       task_list_screen.dart, task_form_screen.dart,
│  │                         task_detail_screen.dart, widgets/
│  ├─ projects/              same structure
│  └─ profile/               profile_screen.dart
└─ shared/                   pagination meta, enums (task status/priority)
```

### 4.2 State Management (Riverpod)

- `Provider` for Dio, repository, and storage.
- `AsyncNotifier` / `Notifier` for auth, task list, and project list.
- `ConsumerWidget` / `ConsumerStatefulWidget` in screens.
- Task list state: filters + items + pagination. Changing a filter calls `refresh()`.
- After create, update, or delete: refresh the list or patch the item in state.
- Auth state is a `Notifier<AuthState>` with `unknown`, `authenticated`, `unauthenticated`. The router reads it.

### 4.3 Networking (Dio)

- One `Dio` instance with `baseUrl = https://host/api/v1`, JSON headers, 15s timeouts.
- `AuthInterceptor` adds the Bearer token from secure storage.
- `ErrorInterceptor` maps HTTP errors to `ApiException(message, code, errors)`.
- On `401`: clear the token and set auth state to `unauthenticated`. The router redirects to Login.
- Repository classes parse the envelope: `data`, `meta`, `message`.

### 4.4 Navigation (GoRouter)

Routes:
```
/splash        session check
/login
/register
/home          task list (shell)
/tasks/new
/tasks/:id
/tasks/:id/edit
/projects      project list (shell)
/projects/new
/projects/:id/edit
/profile
```
- `redirect` guard: unauthenticated users go to `/login`; authenticated users on `/login` or `/register` go to `/home`.
- `StatefulShellRoute` with two tabs: Tasks, Projects. Profile is a top-right action on the app bar.
- Task form is a full-screen page over the shell.

### 4.5 Models and Serialization

- Plain Dart classes with `fromJson` / `toJson`, or `freezed` + `json_serializable` if codegen is acceptable.
- Models own the mapping from API JSON. Unknown fields are ignored.
- Dates parse with `DateTime.parse(...).toLocal()` for display.

### 4.6 UI States

Every data screen has four states:
1. Loading (skeleton or spinner)
2. Empty (message + call to action)
3. Error (message + retry button)
4. Data

Forms show field errors from the `errors` map of `422` responses.

### 4.7 Testing (mobile)

- Unit tests for models, filters, and repository parsing.
- Widget tests for the task form validation and list states.

## 5. Cross-Cutting Decisions

| Topic | Decision |
|-------|----------|
| API versioning | Path `/api/v1` |
| Time zone | Store UTC, show local |
| Auth | Sanctum bearer tokens, no cookies |
| Errors | One envelope, stable `code` strings |
| Ownership | Scoped queries + policies; other users get `404` |
| Offline | Not in MVP. Repository layer allows a local cache later |
| Config | `.env` on backend; `--dart-define` for `API_BASE_URL` on mobile |
| Logging | Laravel log, no tokens in logs |

## 6. Security

- HTTPS only in production.
- Passwords hashed with bcrypt. Never return hashes.
- Tokens in `flutter_secure_storage` (Keychain / Keystore), never in shared preferences.
- Rate limit auth endpoints.
- Validate and authorize every input.
- Mass assignment limited with `$fillable` on models.

## 7. Deployment

### 7.1 Container Image

The repo has a `Dockerfile` (multi-stage). It works on Render and on any Docker host.

- Build stage: `serversideup/php:8.5-cli` with Composer 2. `composer install --no-dev --optimize-autoloader` installs production dependencies. PHP 8.5 is used because packages in `composer.lock` need PHP 8.4.1 or newer.
- Runtime stage: `serversideup/php:8.5-fpm-nginx` (NGINX + PHP-FPM, runs as `www-data`). The image listens on `0.0.0.0` and uses `/var/www/html/public` as the web root.
- `.dockerignore` keeps `.env`, `vendor`, `node_modules`, tests and docs out of the image.

### 7.2 Port and Health Check

- Render sets `PORT` (default `10000`) and sends HTTP traffic to it.
- `docker/render-entrypoint.sh` copies `PORT` into `NGINX_HTTP_PORT`, then starts the image. Without `PORT`, NGINX uses `8080`.
- Health check path: `/up` (Laravel health route). It returns `200` and is not in the API envelope.

### 7.3 Startup Tasks

`AUTORUN_ENABLED=true` and `PHP_OPCACHE_ENABLE=1` in the image. On each container start it:

1. Runs `php artisan storage:link`.
2. Waits up to 30 seconds for the database, then runs `php artisan migrate --force`.
3. Runs `php artisan optimize` (config, routes, views, events).

A failed step stops the container before it serves traffic. The step shows in the logs. Do not run the seeder in production.

### 7.4 Trusted Proxies

Render terminates TLS and forwards requests over HTTP with `X-Forwarded-For`.
`bootstrap/app.php` calls `$middleware->trustProxies(at: '*')` so `$request->ip()` returns the real client IP. The auth rate limiter (10 per minute) then limits each client, not the proxy.
Because all proxies are trusted, the service must stay behind a proxy you control and must not be exposed without one.

### 7.5 Render Setup

1. Push the repo to GitHub or GitLab.
2. Create a Web Service: branch `task-api`, Language `Docker`, Dockerfile Path `./Dockerfile`, Health Check Path `/up`.
3. Use the same region as the database.
4. Set the environment variables below.

Required environment variables:

| Name | Value |
|------|-------|
| `APP_NAME` | `TaskFlow` |
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_KEY` | output of `php artisan key:generate --show` |
| `APP_URL` | `https://<service>.onrender.com` |
| `DB_CONNECTION` | `mysql` |
| `DB_HOST` | database host (internal host name on Render) |
| `DB_PORT` | `3306` |
| `DB_DATABASE` | `taskflow` |
| `DB_USERNAME` | database user |
| `DB_PASSWORD` | database password |
| `LOG_CHANNEL` | `stderr` |
| `CACHE_STORE` | `file` |
| `QUEUE_CONNECTION` | `sync` |

### 7.6 Database on Render

Render has no managed MySQL. Two options:

- Render MySQL template (`render-examples/mysql`): a private service with the official MySQL 8 image and a disk at `/var/lib/mysql`. It needs a paid plan. Only services in the same account and region can reach it.
- External MySQL 8: use the public host and port, and allow Render's outbound addresses if the provider uses a firewall.

### 7.7 Local Check of the Image

```sh
docker build -t taskflow-api .
docker run --rm -p 10000:10000 \
  -e PORT=10000 \
  -e APP_ENV=production -e APP_DEBUG=false \
  -e APP_KEY=base64:... \
  -e DB_CONNECTION=mysql -e DB_HOST=host.docker.internal -e DB_PORT=3306 \
  -e DB_DATABASE=taskflow -e DB_USERNAME=root -e DB_PASSWORD=root \
  taskflow-api
```

Then open `http://127.0.0.1:10000/up`.

### 7.8 Mobile

- Android APK/AAB and iOS build with the production API URL.

## 8. Decisions and Open Questions

Decided:
- Mobile app location: separate repo (`taskflow-mobile`).
- Projects: in the MVP.

Decided during implementation:
- Backend: keep the Laravel 13 skeleton, add the MySQL target settings, keep SQLite as the local default, and verify the MySQL 8 target in Docker.
- Task completion: use `status` in `PATCH /tasks/{id}`. No separate complete endpoint.
- Deployment: Docker image with `serversideup/php:8.5-fpm-nginx`, `PORT` mapped to NGINX, `AUTORUN_ENABLED=true` for migrations and caches, `/up` as the health check, and all proxies trusted for the real client IP.
- `routes/web.php` uses `Route::view` instead of a closure, so `php artisan route:cache` works.

Still open (Flutter phase):
1. Codegen in Flutter: plain models or `freezed` + `json_serializable`?
