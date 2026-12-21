# CLAUDE.md — DholpurFresh

Dairy management system for **Bhole Baba Milk Food Industries (Dholpur) Pvt Ltd**: milk collection
reports, sales reports, asset and fixed-inventory tracking, milk van timetables, and the people who
run it (Super Admin → Admin → Sub Admin → Supervisor → Vendor).

It was migrated from **React + Node/Express + MongoDB** (kept untouched in `DholpurFresh/`) to
**Laravel + React + MySQL**, and re-skinned with the **Skote** admin theme (`Staterkit/`).

---

## 1. Stack

| Layer | Technology (installed version) |
|---|---|
| Backend | PHP 8.5 (the locked packages need 8.4.1+), Laravel 13.39, Laravel Sanctum 4.3 (Bearer tokens), Spatie Laravel Permission 8.3 |
| Sign-in security | spatie/laravel-passkeys 1.8 (web-auth/webauthn-lib 5.3), pragmarx/google2fa 9.1, bacon/bacon-qr-code 3.1; `@simplewebauthn/browser` 14 on the client |
| Excel | PhpOffice PhpSpreadsheet 5.10 |
| Database | MySQL 8.0 (Eloquent, migrations, seeders) |
| Frontend | React 19.3, React Router 7, TypeScript 5.7, Vite 6 + `laravel-vite-plugin` |
| HTTP client | axios 1.21 via the central client `resources/js/lib/api.ts` |
| Styling | Skote theme only = Bootstrap 5.3.8 + Skote SCSS (compiled with `sass`); no Tailwind |
| Charts | ApexCharts (`react-apexcharts`) |
| Icons | Boxicons (`bx bx-*`) and Material Design Icons (`mdi mdi-*`) from the theme |
| Tests | Pest 5 against a real MySQL test database |

There is **no jQuery**: the theme's jQuery plugins (metisMenu, RWD-Table, DataTables, …) are re-implemented in React.

---

## 2. Repository layout

```
app/
  Console/Commands/         vendors:disable-inactive, vendors:enable-all, permissions:reset, mongo:import
  Enums/Role.php            SuperAdmin | Admin | SubAdmin | Supervisor | Vendor
  Exceptions/ApiException   business-rule errors -> JSON {message, error, ...extra}
  Http/
    Controllers/Api/        AuthController, ProfileController, HistoryController,
                            Admin/*, SuperAdmin/*, SubAdmin/*, Supervisor/*, Vendor/*
    Middleware/             EnsureAccountActive, BlockDuringMaintenance, LogApiAccess
    Requests/               FormRequests (base ApiRequest: 400 + {message, error, errors})
    Resources/              API Resources producing the legacy JSON shape (see §4.3)
  Models/                   Eloquent models (User, MilkReport, SalesReport, AssetsReport, …)
  Policies/                 UserPolicy, UploadedReportPolicy (record ownership)
  Services/                 business logic (OtpService, MilkReportService, AssetInventoryService, …)
    MongoImport/            read-only MongoDB -> MySQL importer
  Support/                  Permissions catalogue, AssetFields map, RouteValue, Json date helpers
docs/                       DOCUMENTATION.md (+ PDF): setup, server guide, ER diagrams; generated: openapi.json, API-ENDPOINTS.md, DATABASE-TABLES.md
config/dholpur.php          app settings (OTP, vendor inactivity, uploads, super admin seed)
database/migrations/        all tables (see §5)
database/seeders/           DatabaseSeeder, RolesAndPermissionsSeeder, DemoUsersSeeder (local only),
                            AdminUsersSeeder, SubAdminUsersSeeder, SupervisorUsersSeeder, VendorUsersSeeder (the real
                            accounts; run on demand in this order, existing emails/IDs are skipped). Vendors come from
                            data/vendors.csv; supervisor = same Sub Admin + route, fewest routes wins, none = unassigned
routes/api.php              every API endpoint (paths match the old Node API)
routes/web.php              catch-all -> resources/views/app.blade.php (the React SPA)
resources/
  views/app.blade.php       SPA shell (loads Poppins + Vite entry)
  js/                       React app (moved from DholpurFresh/Dairy-Management/src)
    main.tsx, App.tsx       entry + routes
    lib/api.ts              API client (base URL, Bearer token per area, 401/423 handling)
    skote/                  Skote React layer: shell, menus, DataTable, widgets, sign-in
    layout/                 per-area AppLayout (auth check) -> renders SkoteShell
    pages/                  AdminPages, SubAdminPages, Supervisor, SuperAdmin
    components/             shared UI (restyled to Skote: card, button, alert, badge, table, inputs, modal)
  skote/scss/               Skote SCSS copied from Staterkit + DholpurFresh additions
public/skote/               theme fonts and images
tests/Feature/              Pest feature tests; tests/Support/Xlsx.php builds Excel fixtures
DholpurFresh/               ORIGINAL Node/Mongo/React project — reference only, do not modify
Staterkit/                  Skote theme sources (src/) and compiled demo (dist/) — reference only
```

---

## 3. Running locally

```bash
composer install
npm install
cp .env.example .env && php artisan key:generate   # then fill DB_* and MAIL_*
php artisan migrate --seed                         # roles, permissions, maintenance flag, optional Super Admin
php artisan db:seed --class=DemoUsersSeeder        # local only: one user per role

php artisan serve          # http://localhost:8000
npm run dev                # Vite dev server (or `npm run build` for public/build)
php artisan queue:work     # only needed with OTP_MAIL_CONNECTION=database
php artisan schedule:work  # daily vendors:disable-inactive and logs:prune (optional locally)
```

After any frontend change either keep `npm run dev` running or run `npm run build`, otherwise Laravel
serves the last built bundle from `public/build`.

**Demo accounts** (created by `DemoUsersSeeder`, `APP_ENV=local` only). With `OTP_FIXED_CODE=123456`
in `.env` these accounts (`@dholpurfresh.test`) accept OTP `123456` and are never emailed; everyone else gets a random code by email
(with `MAIL_MAILER=log` it is written to that day's `mail.log`, see §4.5):

| Role | Email | Sign in at |
|---|---|---|
| Super Admin | superadmin@dholpurfresh.test | /admin/signin |
| Admin | admin@dholpurfresh.test | /admin/signin |
| Sub Admin | subadmin@dholpurfresh.test | /sub-admin/signin |
| Supervisor | supervisor@dholpurfresh.test | API / mobile only (`/api/auth/vendor-supervisor-*`) |
| Vendor | vendor@dholpurfresh.test | API only (`/api/auth/vendor-supervisor-*`) |

For the demo accounts `OTP_FIXED_CODE` works only when `APP_ENV=local`; for Supervisors and Vendors it works in **every** environment (they are never emailed while it is set).

**Email**: `MAIL_*` in `.env`; code emails go out right after the response (`OTP_MAIL_CONNECTION=deferred`). Templates: `resources/views/emails/`
(`layout` = shared frame, `otp` + `otp-text`).

**Tests:** `php artisan test` (Pest; `--parallel --processes=4` is faster). `phpunit.xml` points at the MySQL database `dhoolpurfresh_test`
(credentials from `.env`); tests use `RefreshDatabase` and seed roles/permissions in `tests/Pest.php`.
**Frontend checks:** `npx tsc -b` (type check), `npm run build`, `npm run lint`.

---

## 4. Backend

### 4.1 Authentication

Every successful sign-in ends in a **Sanctum personal access token** (Bearer). The web panels
(Admin/Super Admin and Sub Admin only; `Rules\WebPanelRole` refuses Supervisor/Vendor, who use the mobile app) offer the methods the Super Admin enabled; the Admin
screen sends `role: "Admin"`, which also matches Super Admins.

| Method | Endpoints | Notes |
|---|---|---|
| Password (default) | `POST /api/auth/signin-password {email, password, role}` | bcrypt; same error for unknown email / wrong password |
| Email OTP | `POST /api/auth/signin {email, role}` → `POST /api/auth/verify-account {email, role, otp}` | `OtpService`: 6 digits, hashed, 10 min, 60 s resend, 5 sends then 15 min lock, 5 wrong guesses burn it |
| Passkey (WebAuthn) | `POST /api/auth/passkey/options` → `POST /api/auth/passkey/signin {challengeId, credential, role}` | `PasskeyService` on spatie/laravel-passkeys; skips 2FA |
| Forgot password | `POST /api/auth/forgot-password {email, role}` → `POST /api/auth/reset-password {email, role, otp, password, password_confirmation}` | emailed code; reset revokes all tokens |
| Mobile (vendor/supervisor) | `POST /api/auth/vendor-supervisor-signin` → `…-verify-account` | **always OTP**, never 2FA, not affected by the settings; fixed code `OTP_FIXED_CODE` (all environments), **no email sent** (empty = random emailed code) |

- **Two-factor (TOTP, `TwoFactorService`)**: if the account has 2FA and it is enabled globally, a password
  or OTP sign-in returns `{twoFactorRequired: true, challengeToken}` (no token); then
  `POST /api/auth/two-factor-challenge {challengeToken, code}` with an app code or a recovery code.
  Challenge: 5 min, 5 attempts. Secret encrypted at rest, 8 recovery codes stored hashed and shown once,
  each TOTP code usable once. `LoginService::finish()` decides token vs challenge for every method.
- **Login settings** (`login_settings`, `LoginSetting::current()`): password / OTP / passkey / 2FA on-off and
  the default method (`password` or `otp`). Public `GET /api/auth/login-options`; Super Admin
  `GET|PUT /api/super-admin/login-settings` (`login-settings.manage`, locked). Password or OTP must stay on.
- **Self-service** (`security.manage`, all web roles), shown in My Profile → Security:
  `GET /api/auth/security`, `POST|DELETE /api/auth/security/two-factor` (delete needs a code),
  `…/two-factor/confirm`, `…/two-factor/recovery-codes`, `POST /api/auth/security/passkeys/options`,
  `POST /api/auth/security/passkeys {challengeId, credential, name}`, `DELETE /api/auth/security/passkeys/{id}`.
  Set/change password: `send-set-password-otp` + `set-or-update-password` (min 8, letters + numbers).
- **Passkeys**: WebAuthn challenges are cached under a one-time `challengeId` (the API has no session).
  Relying-party id = `PASSKEY_RP_ID` or the host of `APP_URL` — browse the app on that host
  (`http://localhost:8000`, not `127.0.0.1`). Plain HTTP is accepted only for `localhost` in local/testing
  (`App\Support\PasskeyCeremonyFactory`); production must use HTTPS.
- Rate limits: `throttle:otp` (per email + IP) on password/OTP/2FA/reset routes, `throttle:login` (per IP) on passkey sign-in.
- Tokens expire after `SANCTUM_EXPIRATION` minutes (default 30 days). Logout deletes the token.
- `POST /api/auth` = session check; returns `{user, permissions}` and **423** for Sub Admins during maintenance.
- `POST /api/auth/verify-password` is the "Unlock Manage Assets" guard.
- Disabled/deleted accounts: refused at sign-in and on every request (`EnsureAccountActive`, 403).

### 4.2 Authorisation

- Roles and permissions live in MySQL (Spatie). Catalogue + defaults: `app/Support/Permissions.php`.
  `users.role` holds the account type; the model syncs the Spatie role on save. `role` and
  `onboarded_by` are **not mass assignable** — never accept them from a request.
- Every API route has `auth:sanctum`, `active`, `log.access` and a `permission:` middleware.
- Record ownership is enforced by policies/query scopes (denials return **404**, like the old app):
  - Admin / Super Admin may change every record.
  - Sub Admin manages only vendors/supervisors with `onboarded_by = self`.
  - Milk/sales reports can be edited/deleted only by their uploader or an Admin (`UploadedReportPolicy`).
  - Supervisor sees only the vendors under them (see Hierarchy, §4.4).
  - Vendor sees only rows whose VLC code equals their `vendor_id`.
- Super Admin manages Admin accounts and the permission matrix (`/api/super-admin/*`). It always keeps
  `admins.manage` and `permissions.manage` (locked). `php artisan permissions:reset --force` restores defaults.

| Role | Can do (default permissions) |
|---|---|
| Super Admin | everything Admin can + manage Admins + edit role permissions + login settings |
| Admin | dashboard, maintenance, routes, zones, onboard/edit Sub Admins, onboard/edit vendors & supervisors of any Sub Admin, all milk/sales/asset reports, timetables, issued assets, fixed inventory, full history; enable/disable, delete and restore in every section |
| Sub Admin | dashboard, own vendors & supervisors, routes (view), milk/sales reports, VLC assets, own issued assets, fixed inventory usage, milk van timetable, own history, password |
| Supervisor | dashboard, vendors under them, their milk/sales/asset reports |
| Vendor | own profile, milk, sales and issued-asset reports (API) |

### 4.3 API contract (important when changing endpoints)

Paths, payloads and response keys **match the old Node API** so the React screens and the vendor
mobile client keep working. Conventions:

- Records keep Mongoose-style keys: `_id` (now an **integer**), camelCase fields, nested `address`,
  `history` arrays, ISO dates (`2025-09-08T10:15:00.000Z`), calendar dates as `YYYY-MM-DD`.
- Purely numeric route values are returned as **JSON numbers** (`RouteValue::present`); stored as strings.
- Validation errors: **HTTP 400** `{message, error, errors}` (first message in `message`/`error`).
- Business-rule errors: `ApiException` → `{message, error, ...extra}` (e.g. `detailedErrors`, `conflicts`).
- Some historic quirks are preserved on purpose, e.g. Admin `get-all-supervisors` returns the list under
  the key `vendors`.
- Report list endpoints page on the server and return `totalReports` (milk: `pagination.totalReports`).

### 4.4 Domain services

| Service | Responsibility |
|---|---|
| `UserManagementService` | onboard/update/enable/disable/soft-delete users; uniqueness + route existence rules |
| `UserImportService` | bulk onboarding from CSV/XLS/XLSX (header = first non-empty row, flexible column names); each row validated with the matching onboarding FormRequest rules, then `UserManagementService::onboard()`; per-row result report; max `USER_IMPORT_MAX_ROWS` (1000) |
| `MilkReportService` | MCC Milk Register import (header on row 6), manual entry, edit with history, bulk delete, search |
| `SalesReportService` | sales Excel import (header on row 5), add/edit/delete with history |
| `AssetInventoryService` | per-VLC asset records (VLC Code + RT No) within issued − used stock; Excel upload; transactions + row locks |
| `IssuedAssetService` | Admin issues assets to a Sub Admin; can't go below already-used quantities |
| `FixedInventoryService` | master list upload, issue quantities, record usage |
| `MilkVanTimetableService` | upload/merge by RT NO, edit/delete rows |
| `VendorActivityService` | disable vendors without milk for `VENDOR_INACTIVE_DAYS` (dashboard, button, daily schedule); a vendor enabled again gets that many days first (`users.enabled_at`). Enable all: `php artisan vendors:enable-all [--force]` or `POST /api/super-admin/vendors/enable-all` (`vendors.enable-all`, Super Admin; button on All Vendors) |
| `HistoryLogger` / `LogApiAccess` | audit trail, incl. an ACCESS entry for every authenticated request |
| `SpreadsheetReader` | reads first sheet; uses Excel's cached formula values (does not recalculate) |

Uploaded Excel files are kept on the private disk under `storage/app/private/uploads/…`.

**Bulk user import** (multipart `file`, `.csv/.xls/.xlsx`; returns `{message, summary{total,created,failed}, results[{row,status,name,email,code,message,_id?}]}`,
HTTP 200 even when some rows fail; 400 for an unreadable file or missing required columns):
`POST /api/super-admin/admins/import` (`admins.manage`), `POST /api/admin/import-sub-admins` (`sub-admins.manage`),
`POST /api/sub-admin/import-vendors` (`vendors.manage`), `POST /api/sub-admin/import-supervisors` (`supervisors.manage`; `Routes`
cell holds comma-separated routes). CSV is parsed as text; in Excel files numeric 6-digit codes get their lost leading zeros back.
UI: `skote/UserImportCard.tsx` (template CSV download + results table) on the Admins, Onboard Sub Admin, Onboard Vendor and Onboard Supervisor pages.

**Admin / Super Admin onboarding of vendors & supervisors** (`team.onboard-any`, granted to Admin by default and to existing
databases by migration `2026_12_18_100000_grant_team_onboard_any_permission`): `GET /api/admin/team-onboarding-options`
(active Sub Admins + routes), `POST /api/admin/onboard-vendor` / `onboard-supervisor` (same body as the Sub Admin endpoints
+ required `subAdminId`), `POST /api/admin/import-vendors` / `import-supervisors` (optional `subAdminId` = default owner,
optional `Sub Admin Email` column per row). The chosen Sub Admin becomes `onboarded_by`; history records the Admin as actor.
UI: the Sub Admin pages `OnboardVendor` / `OnboardSupervisor` with `area="admin"` (`skote/TeamOnboarding.tsx`: hook + Sub Admin picker),
routed at `/admin/onboard-vendor` and `/admin/onboard-supervisor`; lists `/admin/all-vendors` and `/admin/all-supervisors`
(`pages/AdminPages/Team/`, `users.view-all`; edit/disable/delete/restore with `vendors.manage` / `supervisors.manage`) with Sub Admin filter. Admin menu "Team" has separate Vendors and Supervisors groups.

**Hierarchy: Sub Admin → Supervisor → Vendor** (form, update and import; Sub Admin and Admin areas)
- A supervisor belongs to a Sub Admin (`onboarded_by`); a vendor belongs to that Sub Admin *and* sits under one supervisor
  (`users.supervisor_user_id`, relation `assignedSupervisor`; API `assignedSupervisorId` / `assignedSupervisor`).
- Creating a vendor requires `assignedSupervisorId`: an active supervisor of the same Sub Admin who has the vendor's route.
  Vendor import has a required `Supervisor ID` column; in Admin imports the supervisor also decides the Sub Admin when none is given.
- A supervisor sees only the vendors under them. Old vendors with no supervisor are still matched by Sub Admin + route
  (`SupervisorPortalController::scope`, `skote/hierarchy.ts`) until one is chosen in the edit form.
- A supervisor with vendors can't be deleted, and can't lose a route those vendors are on (409). Supervisor routes must exist.
- Admin `get-all-vendors` adds `subAdmin` and `supervisors`; `get-all-supervisors` adds `subAdmin` and `vendorCount`.

**Unique user ID** (`users.unique_id`, API `uniqueId`; `App\Support\UniqueUserId`): 32 characters, separate from the primary key,
generated by the `User` `saving` hook and never accepted from a request. Always save users through the model so it stays correct.
- Super Admin / Admin / Sub Admin: `SA|AD|SB` + timestamp(12, `yymmddHHMMSS` of creation) + random(18).
- Supervisor: `SP` + Sub Admin code(6) + timestamp(12) + random(12). Vendor: `VN` + Sub Admin code(6) + supervisor code(6) + timestamp(12) + random(6).
- A code = the last 6 characters of that person's own ID; `000000` = no supervisor chosen yet. When a vendor moves to another
  supervisor only the code part changes. UI: `skote/UniqueId.tsx` (coloured codes), `uniqueIdColumn()` in `personColumns.tsx`.

**Enable/disable, soft delete and restore** (`RecordStateService`, `RecordStateController`; columns from migration `2026_12_20_130000_add_record_state_columns`):
`PATCH /api/records/{type}/{id}/enable-disable {disabled}`, `DELETE /api/records/{type}/{id}`, `PATCH /api/records/{type}/{id}/restore`.
Types: `admins, sub-admins, supervisors, vendors, routes, zones, milk-reports, sales-reports, assets-reports, timetable-rows, issued-assets, fixed-inventory-items`.
- Nothing is hard deleted (models use `Models\Concerns\HasRecordState`; `users` keep their own `deleted` flag). Only Admins restore; Sub Admins act on their own records.
- Admin lists leave deleted records out; `?deleted=1` (Admins only) returns only the deleted ones.
- Delete is refused with 409 while the record is in use (Sub Admin with a team, supervisor with vendors, route/zone in use, used stock).
- Disabled milk/sales/asset records are hidden from supervisors and vendors and left out of milk totals. Disabled routes/zones can't be newly chosen. Disabled people can't sign in.
- UI: `useRecordActions` + `recordStatusColumn` (`skote/recordActions.tsx`): buttons, confirmation, toast, "Show deleted". Use it for every new list.

**Admin working for a Sub Admin**: Admins use the same `/api/sub-admin/*` endpoints with the header `X-Sub-Admin-Id` (`ResolveSubAdmin`).
Without it, lists show every Sub Admin and writes that need an owner return 400. In controllers use `$this->subAdmin($request)` /
`subAdminOrAll($request)`, never `$request->user()`, for the owner; the signed-in user stays the actor in history. UI: `skote/ActingSubAdmin.tsx`
wraps the Sub Admin pages under `/admin/...` with a Sub Admin picker; `lib/api.ts` adds the header.

**Zones**: master list managed by Admins (`zones.manage`, page `/admin/manage-zones`): `GET /api/admin/get-all-zones` (also
`sub-admins.manage`), `POST add-zone`, `PUT edit-zone/{id}`, `DELETE delete-zone/{id}` (409 while in use). The only rule is that a
Sub Admin has **at least one** zone; zones can be shared. Requests send `zoneIds: []`; responses have `zones [{_id,name}]` and
`zone` (names joined, "1, 2"). Sub Admin import: `Zones` column, comma-separated names that must already exist.

### 4.5 System logs (`app/Logging`)

Files: `storage/logs/{year}/{month}/{date}/{module}.log`, e.g. `storage/logs/2026/12/2026-12-20/milk-reports.log`.
- `LogRequests` (global middleware) writes one line per API request to the module's file: method, path, status, time, user, acting Sub Admin, IP,
  controller action, input, import summary, and the error message for 4xx/5xx. `LogModules` maps paths to modules:
  **add a pattern there for a new area** (`SystemLogTest` fails for an unmapped route). `HistoryLogger` events are written to the same file.
- Also: `errors.log` (exceptions with stack trace), `system.log` (other `Log::` calls), `mail.log`, `jobs.log`, `console.log` (artisan commands),
  `slow.log` (requests over `LOG_SLOW_REQUEST_MS` 2000, queries over `LOG_SLOW_QUERY_MS` 500).
- Every request has an ID, returned as `X-Request-Id` and written in each entry: `grep -r <id> storage/logs/2026/12/2026-12-20`.
- `Redactor` hides passwords, OTPs, codes and tokens; extend it when a request gets a new secret field.
- Custom entries: `app(SystemLog::class)->event('message', [...])` (current module) or `->write('module', 'info', 'message', [...])`.
- Needs `LOG_STACK=dated` (the default). Days older than `LOG_KEEP_DAYS` (10) are deleted by the scheduled `logs:prune` and when the first entry of a new day is written.
- Super Admin page `/admin/system-logs` (`logs.view`): `GET /api/super-admin/logs?date=`, `GET /api/super-admin/logs/entries?date&module&level&search&page&limit` (`LogFiles`; 6-digit codes in `mail` are masked).

**Queue & Schedule** (Admin + Super Admin, `queue.manage`, `/admin/queue`, `QueueMonitor`): `GET /api/admin/queue` (counts, jobs, failed, tasks, worker/scheduler alive, recent),
`DELETE queue/jobs[/{id}]` (never running jobs), `POST queue/failed/{uuid}/retry`, `POST queue/failed/retry-all`, `DELETE queue/failed/{uuid}`.
Job payloads are never returned (they contain sign-in codes). Give every task in `routes/console.php` a `->description()`: it is the name shown.

### 4.6 API documentation (Swagger)

`/docs/api` (Swagger UI, assets in `public/swagger-ui`) and `/docs/api.json`, built live by `App\OpenApi\ApiDocument` from the routes, middleware and
FormRequests. Open when `APP_ENV=local`; elsewhere 404 unless `API_DOCS_ENABLED=true` and `API_DOCS_PASSWORD` are set (HTTP basic).
- **Every new route needs an entry in `resources/api-docs/operations.php`** (`ApiDocsTest` fails without it).
- Response examples are real answers: add the call to `ApiExamplesTest`, then `UPDATE_API_EXAMPLES=1 php artisan test --filter=ApiExamplesTest`.
- `php artisan docs:generate` rewrites the generated files in `docs/`. The PDF is a snapshot and is not rebuilt by it.

### 4.7 MongoDB data import

`php artisan mongo:import --path=<dir of mongoexport *.json>` or `--uri=<mongodb uri>` (read-only via
`ext-mongodb`). Repeatable (upserts by `legacy_id`), rebuilds embedded histories, maps ObjectId
references to foreign keys, converts `$2b$` bcrypt hashes, and writes a report of failed/skipped
records to `storage/app/private/import-reports/`. It never writes to MongoDB.
Not yet run against the real production data.

---

## 5. Database (MySQL)

Every imported table has `legacy_id` (original ObjectId). Main tables:

- `users` (`unique_id` = public 32-character ID; address flattened into columns; OTPs hashed), `supervisor_routes` (was `supervisorRoutes[]`)
- `routes` (master route list, unique string value; migration `2026_12_20_110000_add_master_routes` adds 1–31 and the 14 "B" routes; tests start with none); `zones` + `sub_admin_zone` (Sub Admin ↔ zone, many-to-many)
- `milk_reports` + `milk_report_histories`, `sales_reports` + `sales_report_histories`
- `issued_assets`, `used_assets`, `assets_reports` (+ `*_histories`): the 19 asset types are columns
  (`AssetFields` maps camelCase API keys ↔ snake_case columns)
- `fixed_inventories` (+ `fixed_inventory_items`, `fixed_inventory_item_histories`; catalog/uploaded rows as JSON)
- `milk_van_timetables` + `milk_van_timetable_rows` (row cells as JSON — columns vary per file)
- `histories` (audit log), `maintenance_settings`, `login_settings`
- `passkeys` (spatie/laravel-passkeys; `authenticatable_id` → users), `users.two_factor_*` columns
- Sanctum `personal_access_tokens`, Spatie permission tables, jobs/cache/sessions

`doc_date` columns are DATE in **Asia/Kolkata** (`APP_TIMEZONE`). Mongo's `expiredTokens` collection
is not needed (Sanctum deletes tokens).

---

## 6. Frontend

### 6.1 Structure

- The SPA is served by Laravel (`routes/web.php` catch-all → `app.blade.php`), routes in `resources/js/App.tsx`.
- Three web areas, each with its own token in localStorage: `admin-token`, `sub-admin-token`,
  `supervisor-token`. Vendors have no web UI. Supervisor website sign-in was removed on request: `/supervisor/*` redirects to the home page and
  `pages/Supervisor`, `layout/Supervisor` are kept but not routed.
- **Always call the API through `@/lib/api`**: `api.get('/api/…')` (axios) or `apiFetch('/api/…')`.
  It adds `Authorization: Bearer <token for the current area>`, prefixes `VITE_API_URL`
  (empty = same origin), redirects to the area's sign-in on 401 and to `/maintenance` on 423.
  Do not add `Authorization` headers or base URLs in pages.
- IDs are numbers now: wrap in `String(...)` before string operations (`.toLowerCase()`, `.includes()`).

### 6.2 Skote theme integration (read before writing markup)

- **Tailwind has been removed.** The only stylesheet is `resources/skote/scss/skote.scss` (imported by
  `main.tsx`): Bootstrap 5.3 + Skote `app.scss` + MDI/Boxicons + the Select2 and bootstrap-datepicker
  CSS from `Staterkit/dist/assets/libs` (copied to `resources/skote/vendor/`) + `_dholpur.scss`.
  No cascade layers; Bootstrap utilities keep their normal `!important`.
- Write **only Bootstrap/Skote classes** (`d-flex`, `mb-4`, `h-100`, `w-100`, `card`, `avatar-xs`,
  `badge bg-success-subtle text-success`, …). Copy markup patterns from `Staterkit/dist/*.html`.
- Anything Skote lacks goes into `_dholpur.scss` as a `df-` class (e.g. `df-stack` = vertical gap
  between page sections, `df-search`, `df-tree`, `df-filter-select`, `df-min-w-0`).
- Dark mode: `ThemeContext` sets `data-bs-theme` on `<html>`; Skote's dark variables do the rest.
- Check for stray non-Skote classes: compile the SCSS and compare `className` tokens against the
  compiled CSS (allow `df-`, `bx`, `mdi`, `select2`, `datepicker`).

### 6.2a Forms — Skote "Form Advanced" components (`@/skote/form`)

The jQuery plugins of `Staterkit/dist/form-advanced.html` are re-implemented in React and render the
plugins' own DOM classes, so Skote's CSS styles them unchanged. Use them for every form:

| Component | Replaces | Notes |
|---|---|---|
| `Select2` | `<select>`, multi-selects | single/`multiple`, search, groups, `allowClear`, async (`onQueryChange` + `loading`) |
| `DatePicker` | `<input type="date">` | bootstrap-datepicker; value `YYYY-MM-DD`, shown as `dd M, yyyy`; `min`/`max` |
| `TouchSpin` | number inputs | − / + buttons, `min`/`max`/`step`/`decimals`, `prefix`/`postfix`; value kept as string |
| `MaxLengthInput` | text inputs / textareas with a limit | bootstrap-maxlength badge |
| `Switch` | on/off toggles | Skote `input[switch]` |
| `FileDropzone` | file inputs | Skote dropzone with preview; bump `resetKey` to clear |
| `FormField`, `IconInput` | label + error / input-group with icon | |

Shared UI: `components/ui/modal` (Bootstrap modal: `title`, `footer`, `size`), `components/ui/button`,
`components/ui/alert`, `skote/Toast`, `skote/Preloader`, `skote/ProfilePage` (header card, personal
information + Security, recent activity; used by all three "My Profile" pages). Public pages follow Skote `pages-404` / `pages-maintenance`.

### 6.3 Shell, menus, widgets

- `skote/SkoteShell.tsx` — layout for all areas (dark sidebar, topbar, footer). Fetches `/api/auth`
  once and exposes `useAccount()` (user + permissions). Sidebar state uses Skote's body classes
  (`vertical-collpsed`, `sidebar-enable`).
- `skote/menus.ts` — sidebar per area; each item has a `permission` and is hidden without it.
  **Add new pages here** (and in `App.tsx`).
- `skote/widgets.tsx` — `StatCard`, `WelcomeCard`, `ActiveInactiveChart`, `DonutChart`,
  `LoadingCard`, `ErrorAlert`, `formatNumber`, `initials`.
- `skote/SignIn.tsx` — the sign-in pages (Admin, Sub Admin) ("Sign in as" switch between the panels, password / email code tabs, passkey button, 2FA step, forgot password).
- `skote/SecurityCard.tsx` — My Profile → Security (password, 2FA setup with QR + recovery codes, passkeys).
- `pages/SuperAdmin/LoginSettings.tsx` — Super Admin → Login & Security.
- `components/common/PageBreadCrumb` = Skote page title bar; `ComponentCard` = Skote card.

### 6.4 Tables — use `DataTable` for every data list

`skote/DataTable.tsx` reproduces Staterkit's **Responsive Table** look (`dist/tables-responsive.html`:
striped rows, horizontal scroll) with the **DataTables** features (*Show N entries*, *Search*, sortable
headers, *Showing x to y of z entries*, numbered pagination). The *Focus* and *Display / Display all*
controls were removed on request: every column is always shown. One controls row holds *Show N
entries* + the page's `toolbar` filters (left) and a Skote `search-box` (right).

```tsx
<DataTable<Row>
  id="unique-table-id"                 // rendered as data-table-id
  rows={rows}
  rowKey={(r) => r._id}
  columns={[
    { key: "name", header: "Name", hideable: false },
    { key: "city", header: "City", priority: 4, value: (r) => r.address?.city },
    { key: "actions", header: "Action", sortable: false, searchable: false, render: (r) => <…/> },
  ]}
  toolbar={<select className="form-select form-select-sm w-auto">…</select>}   // optional filters
  server={{ page, pageSize, total, onPageChange, onPageSizeChange, search, onSearchChange }} // server paging
/>
```

- Client mode (no `server`): search/sort/paging on `rows`. Server mode: the page fetches; sorting is off.
- `priority`, `hideable`, `label` are still accepted but unused (no column hiding any more); keep tables lean instead
  (e.g. one compact Address column rather than four).
- Helpers: `ReportTable` (columns discovered from API records — milk/sales/assets/issued),
  `RecordsTable` (generic records, `compact` for pop-ups such as edit history),
  `HistoryTable` (audit history with filters), `personColumns.tsx` (name/contact/address/status/route).
- Not DataTables on purpose: the two **Tree Formation** tree-grids (hierarchy), the dashboard
  "Account health" summary and the permission matrix.

---

## 7. What was done (status)

**Completed and tested**
- Laravel API for every Node endpoint (94 routes), Sanctum auth with OTP, Spatie RBAC with Super Admin,
  policies, FormRequests, API Resources, services, transactions, audit history, scheduler command.
- MySQL schema + seeders; MongoDB import command (tested on fixture exports).
- React app moved into Laravel; all calls through the central API client.
- Skote redesign of every screen: shell, sign-in, dashboards, profile, all forms
  (Form Advanced components), modals, trees, public pages (home, 404, maintenance, privacy),
  Super Admin pages, dark mode, mobile layout.
- DataTable on all data lists (admins, sub admins, routes, history ×2, issued assets, fixed inventory ×2,
  vendors ×3, supervisors, milk/sales/assets reports for Sub Admin and Supervisor, milk van timetable,
  tree per-route vendor lists, all history pop-ups).
- Bulk import of Admins / Sub Admins / Vendors / Supervisors from CSV or Excel (`UserImportTest`).
- Admin / Super Admin can onboard vendors & supervisors (form + import) for a chosen Sub Admin (`AdminTeamOnboardingTest`).
- Admin / Super Admin full rights, enable/disable + soft delete + restore everywhere (`RecordStateTest`).
- 118 Pest feature tests passing (incl. password/OTP/passkey/2FA/reset/settings in `LoginSecurityTest`) (auth, authorisation matrix, admin, team, reports, assets, inventory,
  timetable, supervisor/vendor scoping, Mongo import, token expiry). The full browser flow (passkey via
  Chrome's virtual authenticator, 2FA, reset) was also run end-to-end.

**Behaviour changes vs the Node app (intentional)**
- Password sign-in (default), passkeys and authenticator-app 2FA added for the web panels, with a
  Super Admin page to enable/disable each method and choose the default. Passwords now need
  at least 8 characters with letters and numbers (was 6). Supervisors can set a password too.
- Vendor/Supervisor sign in with the fixed code `OTP_FIXED_CODE` (like Node's `000000`) and are never emailed; the code is still hashed, expires and is rate limited. Empty `OTP_FIXED_CODE` = random emailed code.
- Tokens expire (30 days) and are revoked on logout.
- Milk, sales, asset, inventory and timetable records are soft deleted (Node removed them) and can be disabled.
- Sub Admins can edit/delete only their own milk/sales reports; Supervisor queries limited to the vendors under them.
- Maintenance mode blocks Sub Admin API calls server-side (423), not only the page check.
- Admin can't lower issued assets below already-used quantities.
- Asset quantities must be whole numbers.
- Supervisor "Uploaded Milk/Sales/Assets Report" endpoints implemented (were commented out in Node).
- Sub Admin dashboard uses the real "today" (Node had a hard-coded date); milk report paging fixed
  (Node page always reset to 1).
- Admin dashboard no longer shows "Active/Inactive Routes" (the API never provided them).
- Sub Admin Tree Formation now lists supervisors (the old page read the wrong response key and was always empty).
- Every page rewritten in Skote/Bootstrap markup; Tailwind, the TailAdmin demo pages (charts, calendar,
  basic tables, UI elements, sign-up), unused legacy pages and the SVG icon set were deleted.

**Not done / known limitations**
- The planned migration documents (`MIGRATION_PLAN.md`, `FEATURE_MAPPING.md`, `API_MAPPING.md`,
  `DATABASE_MAPPING.md`, `ROLE_PERMISSION_MATRIX.md`) have not been written yet; this file is the
  current reference.
- `mongo:import` has not been run against the real MongoDB data.
- Some list endpoints return 404 with an empty list when there are no records (legacy Node behaviour,
  e.g. issued-assets reports); pages treat that as "no data", so the browser console shows a 404.
- `npm run lint` reports existing `no-explicit-any` / `prefer-const` errors from the original code.
- The JS bundle is > 500 kB (Vite warning); route-level code splitting not done.
- Vendor role has API access only (no web screens), as before.

---

## 8. Working rules for this repo

- Never modify `DholpurFresh/` (original app) or `Staterkit/` (theme reference).
- Keep API paths and JSON shapes backward compatible (§4.3); add tests in `tests/Feature` for API changes.
- New endpoint checklist: FormRequest → service → controller → Resource/legacy shape → route with
  `permission:` middleware → policy/scope for ownership → Pest test → entry in `resources/api-docs/operations.php` (§4.6) → menu entry + permission in
  `app/Support/Permissions.php` (then `php artisan db:seed --class=RolesAndPermissionsSeeder`).
- New screens: Skote markup, `PageBreadcrumb`, cards, and `DataTable` for lists; data via `@/lib/api`.
- Secrets only in `.env` (never commit it); `.env.example` documents every variable.
- Run `php artisan test`, `npx tsc -b` and `npm run build` before handing work over.
