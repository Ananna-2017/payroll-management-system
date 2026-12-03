# Project Status

**Last updated:** 2026-12-03
**Current phase:** Phase 0 — Repository foundation
**Phase state:** Complete, awaiting review gate for Phase 1

---

## Phase 0 definition of done

From `payroll_mvp_docs/07_IMPLEMENTATION_ROADMAP.md`:

> **DoD:** app boots locally, migration and seed work, login/logout work,
> test suite runs.

| DoD item | Status | Evidence |
| --- | --- | --- |
| App boots locally | Met | `php spark serve` on <http://localhost:8080/>; `GET /login` → 200 |
| Migration works | Met | `php spark migrate:status` lists all 8 baseline migrations; test runs rebuild the schema from scratch |
| Seed works | Met | `php spark db:seed DatabaseSeeder` seeded RBAC, users and company settings |
| Login/logout work | Met | HTTP smoke test: login → dashboard → logout → login page, CSRF enforced |
| Test suite runs | Met | `composer test` → **26 tests, 79 assertions, OK** |

Phase gate reached. No Phase 1 feature code has been written.

---

## Environment verified

| Item | Value |
| --- | --- |
| CLI PHP | 8.3.37 (XAMPP) |
| Apache PHP | 8.4.28 (XAMPP) |
| CodeIgniter | 4.7.6 |
| Composer | 2.11.3 |
| Database server | MariaDB 10.11.19 (XAMPP) |
| App URL (dev) | `http://localhost:8080/` |
| Apache URL | `http://localhost/partha/public/` |
| Timezone | `Asia/Dhaka` |

Both PHP binaries satisfy the `>= 8.3` requirement. The Apache module is one
minor version ahead of the CLI, so CLI-only checks (`php -l`, `spark`,
PHPUnit) use 8.3 while browser requests use 8.4. Keep this in mind when
diagnosing environment-specific errors.

---

## Delivered in Phase 0

### Configuration and foundation

- `.env` + `.env.example` (database groups, session, cookies, logger,
  app timezone, baseURL, seeding notes). `.env` is git-ignored.
- `app/Config/App.php` — `Asia/Dhaka` timezone.
- `app/Config/Security.php` — CSRF token `csrf_token`, redirect on failure.
- `app/Config/Filters.php` — `auth`, `guest`, `permission:<code>` aliases;
  global `invalidchars` + `secureheaders`; CSRF enabled outside `testing`.
- `app/Config/Routes.php` — login (GET/POST), logout (POST), dashboard,
  profile, profile password (POST). No auto-routing dependency.
- `app/Config/Services.php` — `auth`, `audit` service factories.
- `app/Config/Autoload.php` — global `auth`, `app` helpers so filters and
  standalone error views can render safely.
- `composer.json` — project name, PHP `^8.3`, App/Config PSR-4 mapping,
  `test` and `test:coverage` scripts.

### Local front-end assets (no CDN dependency)

`public/assets/vendor/` contains Bootstrap 5.3 CSS/JS bundle, Bootstrap Icons
1.11.3 (CSS + woff/woff2) and jQuery 3.x. Application styling and behaviour
live in `public/assets/css/app.css` and `public/assets/js/app.js`.

### Database

Eight idempotent baseline migrations under `app/Database/Migrations/`
(`2026-11-25-000001` … `2026-12-02-000008`) covering:

1. users, roles, permissions, `role_permissions`, `user_roles`
2. company settings + audit logs
3. departments, designations, employees (+ `users.employee_id` FK)
4. salary components and effective-dated employee salary structures
5. attendance records
6. leave types and leave records
7. payroll periods, runs, items, item lines
8. tax rule sets and tax slabs

**Reconciliation note:** the local `payroll_mvp` database already contained a
fully populated schema and demo data whose source code was missing. The
migration versions and class names were written to match the versions
recorded in the `migrations` table, so `php spark migrate` is a no-op against
the existing database while a fresh database (including the test database)
builds the identical schema from scratch. A pre-seed dump was taken to
`%TEMP%\opencode\backup_payroll_mvp_before_phase0.sql` (not committed).

### Seeders

- `RbacSeeder` — 31 permissions, 4 roles (`super_admin`, `hr_manager`,
  `payroll_officer`, `employee`) and idempotent role mappings.
- `UserSeeder` — demonstration accounts; development/testing passwords are
  reset to the documented values on each run, production never resets an
  existing password and requires `SEED_ADMIN_PASSWORD`.
- `CompanySettingsSeeder` — single settings row, never overwrites.
- `DatabaseSeeder` — calls the three seeders in order.

### Authentication, authorization and audit

- `App\Services\Auth\AuthService`
  - session login/logout, user cache, inactive-user rejection
  - role and permission resolution with `super_admin` bypass
  - 5 attempts / 60 s throttling keyed by login + IP; success clears the key
  - password rehash on login; generic failure message
  - `auth.login` / `auth.logout` audit entries
- `App\Filters\AuthFilter` — redirects guests, JSON 401 for AJAX, stores
  intended URL for GET requests.
- `App\Filters\GuestFilter` — bounces signed-in users to the dashboard.
- `App\Filters\PermissionFilter` — HTML 403 page, JSON 403 for AJAX.
- `App\Services\Audit\AuditLogService` — append-only writer with recursive
  redaction of password/token/secret keys.
- Models: `UserModel` (login lookup, roles, permissions), `AuditLogModel`
  (read + filtered listing), `CompanySettingModel`.
- Helpers: `auth_user()`, `auth_id()`, `auth_check()`, `auth_can()`,
  `auth_permissions()`, `initials()`, `role_label()`, `nav_active()`,
  `company_setting()`, `bdt()`, `app_date()`, `app_datetime()`,
  `now_local()`.

### UI

- Responsive authenticated layout with permission-aware sidebar, user menu,
  flash messages and footer.
- Standalone auth layout; login page and 403 page.
- Dashboard with real counts from the database (active employees, pending
  leave, active departments, open payroll period, latest payroll run).
- Profile page with account details, effective permissions and
  password change.
- Unbuilt modules appear as clearly disabled `Soon` items — no fake links or
  placeholder success messages.

### Tests

`tests/feature/AuthTest.php`, `tests/feature/PermissionFilterTest.php`,
`tests/unit/AuthorizationServiceTest.php`, `tests/unit/AuditLogTest.php`,
`tests/unit/CsrfProtectionTest.php`.

Result: **26 tests, 79 assertions — OK** (`composer test`).

---

## Known limitations and risks

1. **MariaDB, not MySQL 8.** Development uses MariaDB 10.11.19. The schema
   avoids MySQL-8-only features, but MySQL 8 compatibility has not been
   verified on a real MySQL server yet.
2. **No code coverage driver.** Xdebug/PCOV is not installed; `composer test`
   therefore runs with `--no-coverage`. `composer test:coverage` will warn
   until a driver is enabled.
3. **CSRF is disabled under `testing`.** Feature tests build requests
   in-process and skip the filter. A dedicated unit test verifies token
   acceptance/rejection. Do not weaken CSRF in development or production.
4. **Demo credentials are weak by design** and only exist outside production.
   Production seeding requires `SEED_ADMIN_PASSWORD`.
5. **Bootstrap Icons were added after the initial asset download**; they are
   present locally now, but no build step/version lock file tracks vendor
   assets. Record versions when upgrading.
6. **Existing demo data was preserved.** Employee/payroll sample rows in the
   local database predate the source code and do not yet have CRUD screens.
   They are read-only evidence for the dashboard until later phases.
7. **No PDF/export library yet** — intentionally deferred to Phase 7.

---

## How to verify this phase manually

```bash
# 1. Schema and data
php spark migrate:status
php spark db:seed DatabaseSeeder

# 2. Static checks
php -l app/Controllers/Dashboard.php   # repeat for changed files

# 3. Tests (recreates the test database schema)
composer test

# 4. Boot
php spark serve
# open http://localhost:8080/login and sign in as admin / Admin@123456
```

Then confirm:

- wrong password shows a generic error;
- 6 rapid failures trigger the throttle message;
- dashboard counts render and the sidebar hides the modules your role
  cannot access;
- profile → change password updates the hash and writes an audit row;
- logout returns to the login page and the dashboard becomes inaccessible.

---

## Next phase

**Phase 1 — Reference data and employee management.** Entry criteria:

- Phase 0 reviewed and accepted.
- Departments/designations CRUD, employee list/search/detail/create/edit,
  unique employee code, status transitions and audit logging.
- Server-side validation and permission tests for every action.

No Phase 1 work starts until this gate is approved.
