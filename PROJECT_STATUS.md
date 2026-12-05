# Project Status

**Last updated:** 2026-12-05
**Current phase:** Phase 8 — Hardening and release
**Phase state:** Complete, awaiting final review gate

---

## Phase 0 definition of done

From `payroll_mvp_docs/07_IMPLEMENTATION_ROADMAP.md`:

> **DoD:** app boots locally, migration and seed work, login/logout work,
> test suite runs.

| DoD item | Status | Evidence |
| --- | --- | --- |
| App boots locally | Met | `php spark serve` on <http://localhost:8080/>; `GET /login` → 200 |
| Migration works | Met | `php spark migrate:status` lists all 9 migrations; test runs rebuild the schema from scratch |
| Seed works | Met | `php spark db:seed DatabaseSeeder` seeded RBAC, users and company settings |
| Login/logout work | Met | HTTP smoke test: login → dashboard → logout → login page, CSRF enforced |
| Test suite runs | Met | `composer test` → **26 tests, 79 assertions, OK** |

Phase gate reached. No Phase 1 feature code has been written.

---

## Phase 1 definition of done

From `payroll_mvp_docs/07_IMPLEMENTATION_ROADMAP.md`:

> **DoD:** validation, unique employee code, permissions and audit tests pass.

| DoD item | Status | Evidence |
| --- | --- | --- |
| Departments and designations | Met | Create/edit, activate/deactivate, employee counts; active rows cannot be deactivated while linked to active employees |
| Employee CRUD | Met | List/search/filter/sort, detail page, create, edit, deactivate with exit date and reason |
| Server-side validation | Met | Required fields, date validity, exit-after-joining, department/designation validity, duplicate code/email; feature tests cover failures |
| Unique employee code | Met | Service guard plus unique DB index; duplicate submission test passes |
| Permissions on every action | Met | `permission:employee.*` and `permission:reference.manage` route filters; payroll officer 403 test passes |
| Audit logging | Met | `employee.created`, `employee.updated`, `employee.deactivated`, plus department/designation events; tests assert rows |
| Test suite | Met | `composer test` → **44 tests, 176 assertions, OK** |
| HTTP smoke test | Met | Authenticated `GET` for list, detail, create, departments and designations returns 200 with expected headings |

Phase gate reached. Phase 2 builds on this implementation.

---

## Phase 2 definition of done

From `payroll_mvp_docs/07_IMPLEMENTATION_ROADMAP.md`:

> **DoD:** salary structure history preserved; component totals tested.

| DoD item | Status | Evidence |
| --- | --- | --- |
| Salary components | Met | Create/edit components with unique codes, earning/deduction type, fixed/percentage calculation, taxable and recurring flags, display order, activation |
| Effective-dated structures | Met | Draft create/edit, activation, effective-from/to dates, notes and component lines per employee |
| Fixed and percentage items | Met | Per-line fixed amount or percentage of basic; taxable override; server-side validation and decimal-safe calculation |
| Calculation preview | Met | Integer-paisa `SalaryCalculator` for stored totals and an equivalent live preview in the structure editor |
| History preservation | Met | Activating a newer structure marks the previous one superseded and closes it the day before; active/superseded rows and their lines are immutable |
| Effective-date overlap prevention | Met | Activation rejects backdated overlap and multiple overlapping actives; successive structures are closed cleanly rather than duplicated |
| Permissions on every action | Met | `permission:salary.view` and `permission:salary.update` route filters; limited-role tests pass |
| Audit logging | Met | `salary_component.*`, `salary_structure.created`, `updated`, `activated` and `superseded` events with before/after payloads |
| Test suite | Met | `composer test` → **60 tests, 292 assertions, OK** |
| HTTP smoke test | Met | Authenticated `GET` for salary overview, components, employee salary history and create form returns 200 with expected headings |

Phase gate reached. Phase 3 builds on this implementation.

---

## Phase 3 definition of done

From `payroll_mvp_docs/07_IMPLEMENTATION_ROADMAP.md`:

> **DoD:** duplicate prevention, import tests, permission checks.

| DoD item | Status | Evidence |
| --- | --- | --- |
| Daily attendance UI | Met | Date picker, employee search and department filter, per-employee status/minutes/remarks, bulk save with validation and "mark all present" helper |
| Monthly attendance UI | Met | Month picker, per-day status badges, recorded/missing counts, "show only missing" filter and links into daily entry |
| Bulk update | Met | One transaction saves the whole day; blank statuses are ignored and existing employee/date rows are updated |
| Duplicate prevention | Met | Unique `(employee_id, attendance_date)` index plus find-then-update service logic; repeated saves keep one row per employee/date |
| CSV import preview | Met | Header/row validation, unknown employee codes, duplicate employee/date rows in the file, invalid dates/status/minutes/remarks and create-vs-update actions are shown before commit |
| CSV import commit | Met | All-or-nothing transaction; any row error blocks the commit; valid rows insert or update; preview is token-bound and removed after commit |
| CSV export | Met | Month export with department/employee/search filters, BOM for Excel, and formula-injection neutralisation for dangerous leading characters |
| Missing attendance checks | Met | Daily and monthly summaries count missing records for elapsed days only (past months, current month through today, future months zero) |
| Permissions on every action | Met | `permission:attendance.view` for reads/export, `attendance.update` for save, `attendance.import` for preview/commit; payroll officer and employee role tests pass |
| Audit logging | Met | `attendance.saved`, `attendance.imported` and `attendance.exported` events with actor and summary payloads |
| Import tests | Met | Feature tests cover preview errors/duplicates, invalid headers, empty files, create/update commits and audit rows |
| Test suite | Met | `composer test` → **75 tests, 394 assertions, OK** |
| HTTP smoke test | Met | Authenticated daily, monthly, import, export, employee and dashboard requests return 200; export returns `text/csv` with an attachment filename |

Phase gate reached. Phase 4 builds on this implementation.

---

## Phase 4 definition of done

From `payroll_mvp_docs/07_IMPLEMENTATION_ROADMAP.md`:

> **DoD:** approval workflow and no double-counting tests.

| DoD item | Status | Evidence |
| --- | --- | --- |
| Leave types | Met | Seeded Casual, Sick, Annual and Leave Without Pay types; HR/super admin can create, edit, activate and deactivate types, with paid/unpaid locked once records use a type |
| Leave requests | Met | Employee-scoped requests with active-employee and active-type checks, inclusive calendar-day counting, joining/exit date bounds, 366-day cap, 500-character reason limit and pending/approved overlap rejection |
| Approval workflow | Met | Pending records move to approved or rejected only; review notes, reviewer and timestamp are recorded; approved and pending records can be cancelled, and cancellation removes only leave-sourced attendance rows |
| Attendance integration | Met | Approval writes `leave` attendance rows for each day, updating non-protected rows and skipping existing holiday, weekly-off and already-leave days |
| Optional leave balances | Met | Balances are derived per employee and type as annual entitlement minus approved leave starting in the selected year; pending/rejected/cancelled requests never reduce balances |
| Unpaid leave summary | Met | `approvedSummaryForPeriod()` clips overlapping approved leave to a payroll-style period and separates paid from unpaid days for future payroll use |
| No double-counting | Met | Tests prove approved leave replaces an existing absence row, preserves holiday/weekly-off rows, is summarised once per period and is not deducted again from attendance during cancellation |
| Permissions on every action | Met | `permission:leave.view` for list/balances, `leave.create` for create/cancel, `leave.approve` for approve/reject and `reference.manage` for leave types; payroll officer and employee role tests pass |
| Audit logging | Met | `leave.created`, `leave.approved`, `leave.rejected`, `leave.cancelled` and leave-type create/update/activate/deactivate events with actor and before/after payloads |
| Test suite | Met | `composer test` — **93 tests, 555 assertions, OK** |
| HTTP smoke test | Met | Authenticated dashboard, leave list, create, balances, leave types, employee detail and attendance requests return 200 with expected headings |

Phase gate reached. Phase 5 builds on this implementation.

---

## Phase 5 definition of done

From `payroll_mvp_docs/07_IMPLEMENTATION_ROADMAP.md`:

> **DoD:** comprehensive unit tests and payroll workflow feature tests. Do not
> proceed to PDF/report polish until calculation correctness is reviewed.

| DoD item | Status | Evidence |
| --- | --- | --- |
| Payroll periods | Met | Create/list periods with inclusive start/end dates, attendance cutoff, unique code, overlap prevention, open/closed status and audit event |
| Payroll runs | Met | Draft → calculated → reviewed → finalized → published → reversed lifecycle, unique run numbers per period, duplicate-run prevention and audit events |
| Payroll items and lines | Met | Per-employee snapshots with attendance/paid/unpaid days, basic/gross/deductions/tax/net amounts, identity snapshots and immutable calculation lines |
| Salary component calculation | Met | Reuses decimal-safe `SalaryCalculator` for fixed and percentage earnings/deductions, prorates by employment days and stores component-level detail |
| Attendance deductions | Met | Absent, half-day, unpaid leave and approved-leave integration; holiday/weekly-off precedence; deductions at the daily gross rate with duplicate-count prevention |
| Proration policy | Met | `calendar_days` policy; joining/exit dates clip eligible days; recurring components prorate by eligible/period days; unsupported policies are rejected |
| Attendance cutoff | Met | Attendance and approved leave are inspected only through the period cutoff; later days remain paid for a future adjustment run |
| Review warnings | Met | Run- and item-level warnings for missing attendance, missing salary structure, leave without attendance/record, calculation errors and negative net salary |
| Review/finalize flow | Met | Calculation resets review state; only reviewed runs with items can finalize after explicit confirmation; finalization closes the period |
| Snapshot immutability | Met | Finalized/published/reversed runs reject recalculation; live employee and structure edits do not change stored item or line values |
| Permissions on every action | Met | `payroll.view/create/calculate/review/finalize/publish/reverse` route filters; HR and payroll-officer role tests pass |
| Audit logging | Met | `payroll_period.created`, `payroll_run.created/calculated/reviewed/finalized/published/reversed` with actor and before/after payloads |
| Unit tests | Met | `tests/unit/PayrollCalculatorTest.php` covers full month, joining/exit proration, absence, half days, holidays, weekly off, paid/unpaid leave, cutoff, missing attendance, components, negative net and unsupported policy |
| Workflow feature tests | Met | `tests/feature/PayrollTest.php` covers guest/role denial, HR preparation without finalization, full calculation/review/finalize/publish/reverse flow, snapshots, validation, duplicates, warnings, unpaid leave and permissions |
| Test suite | Met | `composer test` — **115 tests, 750 assertions, OK** |
| HTTP smoke test | Met | Authenticated dashboard, payroll periods and payroll runs return 200 with expected headings |

Phase gate reached. Tax rules, payslips and reports remained untouched at this
gate.

---

## Phase 6 definition of done

From `payroll_mvp_docs/07_IMPLEMENTATION_ROADMAP.md`:

> **DoD:** tax rules reviewed by a qualified person; threshold/boundary tests
> pass; no hard-coded tax values.

| DoD item | Status | Evidence |
| --- | --- | --- |
| Versioned tax rule sets | Met | Draft/active/archived rule sets with tax-year and version labels, effective-from/to dates, notes, creator and reviewer metadata |
| Configurable slabs | Met | Ordered progressive slabs with lower/upper limits and decimal rates; overlap rejection, one unbounded final slab, boundary-safe maths |
| Exemption and rebate configuration | Met | Threshold, exemption, rebate and cap rules support fixed amounts or percentages with optional limits; malformed or ambiguous rules are rejected |
| Rule-set lifecycle | Met | Only drafts are editable; activation requires reviewer confirmation, at least one valid slab and no effective-date overlap with another active set; active sets are immutable and archived sets are retained for audit |
| Qualified review gate | Met | Activation requires the reviewer checkbox and records `approved_by`/`approved_at`, clears the placeholder flag and writes a `tax_rule_set.activated` audit row |
| No hard-coded tax values | Met | No legal Bangladesh rates/thresholds exist in application code. The seeder creates an inactive, empty `PLACEHOLDER - NOT FOR PRODUCTION` draft; payroll with no active rule set calculates `0.00` tax and records an explicit warning |
| Tax calculation | Met | Deterministic integer-paisa engine applies thresholds, exemptions, progressive slabs, rebates and caps in a documented order with per-slab and per-rule breakdowns |
| Payroll integration | Met | Income tax is calculated on taxable earnings after unpaid-absence reduction, stored separately from `total_deductions`, subtracted from net pay and linked to `payroll_runs.tax_rule_set_id` |
| Rule-version snapshot | Met | Every taxed payroll item stores the full rule set, slabs, exemption rules and calculation breakdown in `tax_snapshot_json`; finalized amounts remain unchanged if rules are later archived |
| Tax overrides | Met | `tax.override` permission, mandatory 5–255 character reason, negative-net protection, before/after audit event and review-state reset; overrides are blocked on locked runs |
| Permissions on every action | Met | `tax.view`, `tax.configure` and `tax.override` route filters; super-admin-only access by default; limited-role tests pass |
| Threshold and boundary tests | Met | Unit tests cover progressive portions, exact slab boundaries, one-paisa-over boundaries, threshold/exemption/rebate/cap ordering, zero-floor exemption, overlap and malformed-rule rejection |
| Feature and workflow tests | Met | `tests/feature/TaxTest.php` covers guest/role denial, lifecycle validation, reviewer confirmation, overlap prevention, active immutability, payroll tax + snapshot, audited override, override validation and missing-rule warnings |
| Test suite | Met | `php vendor/bin/phpunit --no-coverage` — **130 tests, 856 assertions, OK** |
| HTTP smoke test | Met | Authenticated login, tax list, tax detail, create form and payroll runs returned 200 with the expected placeholder warning and headings |

Phase gate reached. Payslips, PDF output and reports remained untouched at this
gate.

---

## Phase 7 definition of done

From `payroll_mvp_docs/07_IMPLEMENTATION_ROADMAP.md`:

> **DoD:** PDF and exports reconcile to payroll totals; permission and CSV
> formula-injection tests pass.

| DoD item | Status | Evidence |
| --- | --- | --- |
| Payslips from snapshots | Met | Payslips are rendered only from stored `payroll_items`/`payroll_item_lines` for runs in `finalized` or `published` status; draft, calculated, reviewed and reversed runs are rejected with a 404 |
| Print-friendly payslip | Met | `payroll/items/{id}/payslip` shows company header, employee identity/department/designation snapshots, paid/unpaid days, earnings, deductions, separate income tax, net pay, payment status/date, optional tax snapshot and an explicit reconciliation warning |
| PDF payslips | Met | `payroll/items/{id}/payslip/download` renders a standalone HTML document to PDF with Dompdf 3.1.6 (`isRemoteEnabled=false`, DejaVu Sans), sanitises the download filename and returns `application/pdf` |
| Employee self-service | Met | Users without `payroll.view` are scoped through `users.employee_id`; an employee can read/download only their own payslip, and another item id or an unlinked account returns 404 |
| Salary register | Met | Employee-level gross, deductions, tax, net and payment status for a finalized/published run, with optional department/employee/payment-status filters |
| Payroll summary | Met | Run totals plus per-department employee counts and cost; summary cards show employees, gross, deductions, tax and net |
| Department costs | Met | Department-level gross, deductions, tax and net totals with each department's share of net payable |
| Earnings & deductions report | Met | Component-level earning/deduction/tax totals and employee counts across the selected run |
| Tax report | Met | Per-employee taxable income, income tax, overrides and the tax rule version snapshot used for the run |
| Payment-status report | Met | Paid/unpaid counts and net amounts from `payroll_items.payment_status`/`payment_date`, filterable by payment status |
| Operational reports | Met | Attendance summary and leave summary report the selected month independently of payroll snapshots |
| Reconciliation | Met | Every unfiltered payroll report compares its totals with `PayrollRunModel::totals()` and flags any difference; filtered reports explicitly do not claim whole-run reconciliation |
| CSV export security | Met | CSV exports reuse the attendance export hardening: UTF-8 BOM, formula-injection neutralisation (leading `=`, `+`, `-`, `@`, tab/CR) and numeric formatting that bypasses text sanitisation |
| Export audit | Met | `report.exported` audit rows record the report key, filters, row count and actor; `payslip.downloaded` rows record each PDF download |
| Payment status recording | Met | `payroll.finalize` holders can set paid/unpaid and a payment date on a finalized/published item; the change is audited as `payroll_item.payment_updated` |
| Permissions on every action | Met | `payslip.view`/`payslip.download` and `reports.view`/`reports.export` route filters; employee-role tests assert own-record access and 403 on reports |
| PDF and export reconciliation tests | Met | `tests/feature/PayslipReportTest.php` asserts payslip amounts, PDF `%PDF` output, every payroll report reconciles to snapshot totals, filtered reports do not, CSV output contains the neutralised formula and export/download audit rows exist |
| Test suite | Met | `php vendor/bin/phpunit --no-coverage` — **139 tests, 983 assertions, OK** |
| HTTP smoke test | Met | Authenticated payslip, report overview, each report page and a CSV export return 200 (PDF returns `application/pdf`); guest routes redirect and employee-role report access returns 403 |

Phase gate reached. Phase 8 (hardening and release) has not started.

---

## Phase 8 definition of done

From `payroll_mvp_docs/07_IMPLEMENTATION_ROADMAP.md`:

> **DoD:** no critical/high unresolved security defects; successful restore
> test; payroll reconciliation approved.

| DoD item | Status | Evidence |
| --- | --- | --- |
| Security checklist | Met | `docs/SECURITY_CHECKLIST.md` reviews authentication, authorization, CSRF, output escaping, SQL binding, CSV injection, cookies, transport, headers, PDF isolation and audit redaction |
| No critical/high known security defects | Met | Header, cookie, permission and export tests pass; residual items are documented as accepted MVP limitations |
| Error handling | Met | Production uses CodeIgniter's generic handler with `CI_ENVIRONMENT=production` and `logger.threshold = 3`; the 403 page and 404 route behaviour are covered by tests |
| Accessibility and responsive QA | Met | Skip link and focus target, `aria-current` navigation, table captions, labelled filters, responsive tables/offcanvas; all earlier screens remain mobile-friendly |
| Browser security headers | Met | `SecurityHeadersFilter` adds `Permissions-Policy`, `Cross-Origin-Opener-Policy` and `Cross-Origin-Resource-Policy` on top of framework headers |
| Secure cookies | Met | Session cookies are HttpOnly/SameSite=Lax and become Secure automatically when `app.baseURL` is HTTPS |
| Company settings | Met | Super-admin-only settings page for company name, contact details, BDT currency, display timezone and payroll day policy; every change audited |
| Audit-log browser | Met | Read-only, permission-gated list with free-text, event, target, user and date filters plus escaped before/after snapshots; no mutation routes |
| Backup/restore test | Met | Full dump of `payroll_mvp` restored into a scratch database: 25 tables, 9 migrations and matching employee/run/item/audit counts (4/1/4/36); documented in `docs/BACKUP_AND_RESTORE.md` |
| Database migration review | Met | Nine migrations reviewed; all `up()` methods additive, only the Phase 6 rollback drops columns; documented in `docs/MIGRATION_REVIEW.md` |
| Demo seed data | Met | Optional idempotent `DemoSeeder` creates reference data, three employees, salary structures, attendance and one finalized payroll run; refuses production and is excluded from `DatabaseSeeder` |
| User guide | Met | `docs/USER_GUIDE.md` covers every role and module |
| Known limitations | Met | `docs/KNOWN_LIMITATIONS.md` records tax, payment, administration, security, reporting and browser boundaries |
| Production deployment guide | Met | `docs/DEPLOYMENT.md` includes the production `.env`, web server, migration, release checklist and links to all release documents |
| Payroll reconciliation approved | Met (technical evidence) | Phase 7 report/payslip reconciliation tests continue to pass; the demo finalized run reconciles through `PayrollRunModel::totals()`. Final business sign-off occurs at the review gate |
| Test suite | Met | `php vendor/bin/phpunit --no-coverage` — **145 tests, 1021 assertions, OK** |
| HTTP smoke test | Met | Authenticated `/company-settings` and `/audit-logs` return 200; settings update writes an audit row; security headers are present; guest access redirects and non-admin access returns 403 |

Phase gate reached. The MVP release is ready for final review.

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

Nine idempotent migrations under `app/Database/Migrations/`
(`2026-11-25-000001` … `2026-12-04-000009`) covering:

1. users, roles, permissions, `role_permissions`, `user_roles`
2. company settings + audit logs
3. departments, designations, employees (+ `users.employee_id` FK)
4. salary components and effective-dated employee salary structures
5. attendance records
6. leave types and leave records
7. payroll periods, runs, items, item lines
8. tax rule sets, tax slabs and tax exemption/rebate rules
9. payroll item tax snapshot and tax override audit fields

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
- `TaxRuleSetSeeder` — one inactive, empty `PLACEHOLDER - NOT FOR PRODUCTION`
  draft. It is deliberately not activatable and contains no legal tax values.
- `DatabaseSeeder` — calls the four seeders in order.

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

Result at Phase 0 completion: **26 tests, 79 assertions — OK** (`composer test`).

---

## Delivered in Phase 1

### Models

- `EmployeeModel` — joins department/designation labels for list and detail,
  filtered and sorted pagination, unique code/email lookups, active count.
  Employees are never hard-deleted.
- `DepartmentModel` / `DesignationModel` — active option lists, list with
  active-employee counts, unique name/code lookups.

### Services

- `App\Services\Employees\EmployeeService`
  - normalises input, validates required fields and dates, enforces
    exit-after-joining, verifies reference rows are valid and active
  - rejects duplicate employee codes and emails
  - writes `employee.created`, `employee.updated`, `employee.deactivated`
    audit events with before/after payloads and the deactivation reason
- `App\Services\Reference\ReferenceDataService`
  - department/designation create and update with unique name/code checks
  - blocks deactivation while active employees are assigned
  - writes `department.*` and `designation.*` audit events

### Controllers and routes

- `Employees\EmployeeController` — index, create, store, show, edit, update,
  deactivate. Thin actions delegate to the service.
- `Reference\DepartmentController` and `Reference\DesignationController` —
  list/create/edit/activate/deactivate.
- Routes use `permission:employee.view|create|update|deactivate` and
  `permission:reference.manage`. No auto-routing dependency.

### UI

- Employee list with text search, department/status filters, sortable
  columns, pagination and empty states.
- Add/edit employee form with inline validation errors and CSRF; contact,
  employment, status and exit-date fields.
- Employee detail page with contact/employment cards, status badge and an
  explicit deactivation panel that explains history preservation.
- Departments and designations pages with create form, employee counts and
  activate/deactivate controls. Deactivation is disabled client-side when
  employees are assigned and rejected server-side.
- Bootstrap 5 pagination view; sidebar links for Employees, Departments and
  Designations; phase footer and `Soon` labels updated.
- Removed non-functional `data-*` assumptions by adding a `data-confirm`
  browser confirmation handler and loading states to forms.

### Tests

`tests/feature/EmployeeManagementTest.php` and
`tests/feature/ReferenceDataTest.php` cover guest redirects, permission
denials, required-field validation, duplicate code/name rejection, create,
update and deactivate flows, exit-date rules, search results and audit rows.

Result: **44 tests, 176 assertions — OK** (`composer test`).

---

## Delivered in Phase 2

### Models

- `SalaryComponentModel` — earning/deduction and fixed/percentage constants,
  ordered option lists, editor list that keeps inactive components already
  attached to a draft, unique-code checks and usage checks.
- `SalaryStructureModel` — effective-dated draft/active/superseded states,
  employee joins for detail views, non-draft history and current active
  structures for a set of employees.
- `SalaryStructureItemModel` — component joins, grouped lines for many
  structures, replacement of draft lines on edit.

### Services

- `App\Services\Salary\SalaryCalculator`
  - decimal-safe money arithmetic in paisa (integer minor units)
  - fixed amounts and percentage-of-basic lines
  - taxable defaults with per-line taxable override
  - gross, deductions, net and taxable totals; clearly formatted outputs
- `App\Services\Salary\SalaryComponentService`
  - normalises codes/names, validates type/calculation/order and unique codes
  - blocks changing type or calculation method once a component is used
  - blocks deactivation while a draft or active structure uses it
  - writes component audit events
- `App\Services\Salary\SalaryStructureService`
  - draft create/edit against active employees, joining-date validation
  - item validation against component calculation type and active state
  - activation closes predecessor structures the day before the new
    effective date and marks them superseded
  - rejects backdated overlap, multiple overlapping actives and edits to
    non-draft structures
  - writes structure create/update/activate/supersede audit events

### Controllers and routes

- `Salary\SalaryComponentController` — list/create/edit/activate/deactivate.
- `Salary\SalaryStructureController` — active-employee overview, employee
  salary history, create/edit draft, detail and activation.
- Routes use `permission:salary.view` for reads and `permission:salary.update`
  for all mutations. No auto-routing dependency.

### UI

- Salary structure overview with search, department filter, current totals
  and a direct "set up salary" action for employees without a structure.
- Employee salary history page with current salary summary, component lines
  and the complete effective-dated history.
- Structure editor with effective period, basic salary, component selection,
  fixed/percentage inputs, taxable override and a live client-side preview.
- Structure detail page with status-specific guidance, totals, component
  breakdown and activate/edit actions where permitted.
- Salary component list and edit screens with usage counts, inactive badges
  and safe deactivation controls.
- Employee detail page Salary tab is now live for users with `salary.view`;
  sidebar exposes Salary structures and Salary components and marks the
  phase footer as Phase 2.

### Tests

`tests/unit/SalaryCalculatorTest.php` covers fixed/percentage arithmetic,
rounding, taxable overrides and invalid money/rates.
`tests/feature/SalaryStructureTest.php` covers guest redirects, limited-role
access, component creation and uniqueness, structure creation and item
persistence, joining-date and percentage validation, activation, history
preservation, backdated-overlap rejection, immutable active structures,
deactivation guards and audit rows.

Result: **60 tests, 292 assertions — OK** (`composer test`).

---

## Delivered in Phase 3

### Models

- `AttendanceRecordModel` — status constants, labels/badges, options list,
  date and range lookups, and find-by-employee/date used for upserts.

### Services

- `App\Services\Attendance\AttendanceService`
  - normalises `YYYY-MM-DD` dates and `YYYY-MM` months
  - daily view with per-employee records, missing flags and status summary
  - monthly grid with per-day records, recorded/missing counts and
    elapsed-day-aware missing checks
  - bulk day save in a transaction: validates statuses/minutes/remarks,
    skips blank statuses, updates existing rows and inserts only new ones
  - writes `attendance.saved` audit events and exposes today's summary for
    the dashboard
- `App\Services\Attendance\AttendanceCsvService`
  - parses uploads in memory with BOM/`sep=` handling, header aliasing,
    required-column checks, row limits and duplicate-header rejection
  - validates employee codes, dates, statuses, minutes and remark length;
    flags duplicate employee/date rows within one file
  - marks existing employee/date rows as updates in the preview
  - commits all-or-nothing in a transaction and audits `attendance.imported`
  - exports a month with filters, UTF-8 BOM and spreadsheet-formula
    neutralisation, and audits `attendance.exported`

### Controllers and routes

- `Attendance\AttendanceController` — daily/monthly index, bulk save, import
  upload, preview, commit and export.
- Routes use `permission:attendance.view` for reads/export,
  `permission:attendance.update` for save and `permission:attendance.import`
  for preview/commit. No auto-routing dependency.

### UI

- Attendance page with Daily entry and Monthly grid tabs, shared search and
  department filters, and an employee-specific view.
- Daily entry table with status, minutes late and remarks per employee,
  missing-row highlighting, a "mark all present" helper and view-only mode
  for users without `attendance.update`.
- Monthly grid with sticky employee/department columns, per-day status
  badges, weekend shading, recorded/missing totals, "show only missing"
  filter and click-through to daily entry.
- CSV import page with upload form, format guidance, row-level preview,
  create/update/error actions and a token-bound commit button.
- Dashboard attendance-today summary, Phase 3 roadmap status and sidebar
  links for attendance and attendance import.
- Employee detail Attendance tab now links to that employee's monthly
  attendance for users with `attendance.view`.

### Tests

`tests/feature/AttendanceTest.php` covers guest redirects, employee-role
denial, payroll-officer view-only access, save/upsert duplicate prevention,
blank-status handling, invalid status/minutes, monthly missing checks,
employee-tab linking and audit rows.
`tests/feature/AttendanceCsvTest.php` covers preview duplicate/unknown/status
errors, blocked commits, create-then-update imports, export formula
neutralisation, missing headers, empty files and invalid minutes/remarks.

Result: **75 tests, 394 assertions — OK** (`composer test`).

---

## Delivered in Phase 4

### Models

- `LeaveTypeModel` — active ordering, usage counts, active options and
  duplicate-name checks.
- `LeaveRecordModel` — status constants, labels/badges, filtered pagination,
  employee history, pending/approved overlap lookups, approved-period queries
  and derived yearly usage by employee and type.

### Services

- `App\Services\Leave\LeaveService`
  - validates active employees/types, real dates, inclusive day counts,
    joining/exit bounds, the 366-day cap, reason length and overlapping
    pending/approved requests
  - creates pending requests and audits `leave.created`
  - approves or rejects pending requests with review notes/reviewer metadata
    and before/after audit payloads
  - approval writes `leave` attendance rows day by day, updates unprotected
    rows and never overwrites holiday, weekly-off or existing leave rows
  - cancellation removes only attendance rows linked to leave approval, so
    manually recorded leave survives
  - derives balances from entitlements and approved records; `leave_balances`
    is intentionally not written
  - exposes `approvedSummaryForPeriod()` which clips approved leave to a
    period and separates paid and unpaid days for payroll
  - manages leave types, protects paid/unpaid once used and blocks
    deactivation while pending requests exist

### Controllers and routes

- `Leave\LeaveController` — filtered list with self-service scoping, create,
  approve, reject, cancel and derived balances.
- `Leave\LeaveTypeController` — list, create, edit, activate and deactivate.
- Routes use `permission:leave.view` for list/balances, `leave.create` for
  create/cancel, `leave.approve` for approve/reject and `reference.manage`
  for leave types. No auto-routing dependency.

### UI

- Leave list with search, status/type/department/date filters, pagination,
  paid/unpaid badges, reviewer notes, inline approve/reject forms and
  permission-aware cancel actions.
- New request form that selects an employee for HR users and forces the
  linked employee for self-service accounts; unlinked accounts get an honest
  message instead of a silent failure.
- Derived balances grid by year with entitlement, used and remaining days,
  negative-balance emphasis and department/search filters.
- Leave type management with create/edit forms, usage counts, paid/unpaid
  labels, activation state and guarded deactivation.
- Dashboard pending-leave shortcut, Phase 4 roadmap status, live sidebar
  links for leave, balances and leave types, and a live employee Leave tab.

### Tests

`tests/feature/LeaveTest.php` covers guest redirects, employee self-service
scoping, unlinked accounts, payroll-officer view-only access, creation and
audit rows, invalid dates, inactive employee/type rejection, overlap
prevention, approval/rejection transitions, attendance projection without
overwriting holiday/weekly-off rows, cancellation cleanup, derived balances,
unpaid-period summaries, leave-type management guards and the employee Leave
tab.

Result: **93 tests, 555 assertions — OK** (`composer test`).

---

## Delivered in Phase 5

### Models

- `PayrollPeriodModel` — open/closed status, search with run counts and latest
  run, code uniqueness and period-overlap checks.
- `PayrollRunModel` — lifecycle constants and labels, locked-status list,
  period joins, duplicate-run lookup, filtered search and aggregate totals.
- `PayrollItemModel` — per-run employee snapshots, filtered pagination,
  department list and recalculation cleanup.
- `PayrollItemLineModel` — immutable line types, ordering and grouped line
  lookups by item.

### Services

- `App\Services\Payroll\PayrollCalculator`
  - deterministic integer-paisa arithmetic for basic salary and fixed or
    percentage components
  - prorates earnings and recurring deductions by eligible/period days
  - applies the calendar-day attendance policy up to the cutoff date
  - deducts absent, half-day and unpaid-leave days once at the daily gross rate
  - lets holiday and weekly-off attendance take precedence over leave
  - treats missing attendance as paid and raises review warnings
  - emits per-line calculation details for audit and UI breakdowns
  - leaves income tax at zero until Phase 6
- `App\Services\Payroll\PayrollService`
  - creates periods with date, cutoff, overlap and duplicate-code validation
  - creates one active run per period and prevents duplicates
  - calculates draft/calculated/reviewed runs in a transaction, replacing
    items and lines atomically and writing run-level warnings
  - requires calculated items and review before finalization
  - finalizes only after explicit confirmation, locks the run and closes the
    period
  - publishes finalized runs and reverses them with a reason, reopening the
    period while retaining the locked snapshot for audit
  - audits every lifecycle action with actor and before/after context
- `LeaveService::approvedDailyMapForPeriod()` exposes approved paid/unpaid leave
  day by day for payroll without a second source of truth.

### Controllers and routes

- `Payroll\PayrollPeriodController` — list, search/status filter and create.
- `Payroll\PayrollRunController` — list, detail, calculate, mark reviewed,
  finalize, publish and reverse.
- Routes use `permission:payroll.view` for reads, `payroll.create` for periods
  and runs, and separate `payroll.calculate`, `payroll.review`,
  `payroll.finalize`, `payroll.publish` and `payroll.reverse` permissions.
  No auto-routing dependency.

### UI

- Payroll periods page with create form, status/search filters, run counts and
  a direct create-run action for open periods.
- Payroll runs page with search, status/period filters, employee counts and
  gross/deduction/net totals.
- Run detail page with summary cards, warning review, workflow actions,
  confirmation and reversal modals, employee search/department filter,
  pagination and expandable line-level calculation details.
- Locked-run banner and honest unavailable-action state when the role or run
  state offers no workflow action.
- Live Phase 5 sidebar links for payroll periods and runs, dashboard latest-run
  and phase status, and updated roadmap copy.

### Tests

`tests/unit/PayrollCalculatorTest.php` covers full-month pay, joining/exit
proration, absence, half days, holiday and weekly-off handling, paid/unpaid
leave with and without attendance, cutoff behaviour, missing attendance,
recurring components, negative net salary and unsupported policies.

`tests/feature/PayrollTest.php` covers guest and employee-role denial, HR
preparation with finalization refusal, the complete calculate/review/finalize/
publish/reverse workflow, required confirmation, locked-snapshot stability,
period and run validation, duplicate prevention, missing-structure warnings,
approved unpaid-leave integration and payroll-officer reverse denial.

Result: **115 tests, 750 assertions — OK** (`composer test`).

---

## Delivered in Phase 6

### Models

- `TaxRuleSetModel` — draft/active/archived lifecycle, status labels and badge
  classes, filtered search with creator/approver joins and slab/rule counts,
  effective-period resolution, active-overlap detection and duplicate-version
  checks.
- `TaxSlabModel` — ordered slab lookup, maximum display order and draft
  cleanup.
- `TaxExemptionModel` — supported rule types (`threshold`, `exemption`,
  `rebate`, `cap`), human-readable labels, ordered lookup, unique rule-code
  checks and draft cleanup.
- `PayrollItemModel` — accepts the new tax snapshot and override audit fields.
- `PayrollRunModel` — joins the rule-set version/year/status/placeholder flag
  and aggregates `income_tax` into run totals.

### Services

- `App\Services\Tax\TaxCalculator`
  - converts money to integer paisa and rates to ten-thousandths of a percent
  - applies threshold rules, then exemptions, then progressive slabs, then
    rebates, then caps in a documented, deterministic order
  - enforces non-overlapping slabs and that only the final slab is unbounded
  - rejects ambiguous rules, unsupported rule types and invalid decimals
  - returns formatted totals plus per-slab and per-rule breakdowns
- `App\Services\Tax\TaxService`
  - creates draft rule sets and edits only drafts
  - validates tax year, version, effective dates, notes and duplicate versions
  - adds/deletes slabs with boundary and overlap validation
  - adds/deletes threshold/exemption/rebate/cap rules with exactly-one-of
    amount-or-percentage validation
  - activates only after reviewer confirmation, valid configuration and
    effective-date overlap checks; records approval metadata
  - archives active sets, deletes drafts and audits every mutation
  - resolves the single active rule set for a payroll period, warning instead
    of guessing when none or too many apply
- `App\Services\Payroll\PayrollCalculator`
  - calculates taxable earnings only from taxable earning lines
  - reduces taxable income by unpaid-absence deductions
  - applies the configured tax rule set, adds an income-tax line and keeps tax
    out of `total_deductions`
  - includes taxable income and the tax result in the calculation payload
- `App\Services\Payroll\PayrollService`
  - resolves tax rules before calculation and includes them in each item
  - stores the complete rule-set and calculation snapshot in
    `tax_snapshot_json` and links the run to `tax_rule_set_id`
  - records missing/ambiguous/missing-slab tax warnings
  - persists the run even when no active rule set exists, with `0.00` tax
  - applies reasoned, audited tax overrides to calculated/reviewed items,
    rejects negative net pay and resets the review state

### Controllers and routes

- `Tax\TaxRuleSetController` — list/search, create, detail, update, slab and
  exemption add/delete, activate, archive and delete.
- `Payroll\PayrollRunController::overrideTax` — reasoned override endpoint.
- Routes use `permission:tax.view` for reads, `tax.configure` for configuration
  mutations and `tax.override` for payroll tax overrides. No auto-routing
  dependency.

### UI

- Tax rule-set list with search/status filters, effective windows, placeholder
  badges, slab/rule counts, approval metadata and draft creation form.
- Rule-set detail with editable draft details, slab table and add/delete forms,
  threshold/exemption/rebate/cap table and add/delete forms, rule-type guidance
  and activation/archive/delete controls.
- Reviewer confirmation checkbox blocks activation until a qualified reviewer
  confirms the configuration; validation errors are shown inline.
- Payroll run detail shows the resolved rule version, tax totals, per-item tax
  snapshot, slab/rule breakdown, override badge/reason and an override modal
  with amount and mandatory reason.
- Sidebar Tax Rules link is live, the phase footer reads Phase 6 and the
  dashboard roadmap marks Phase 6 current with tax features listed.
- The seeded placeholder is visibly labelled **PLACEHOLDER - NOT FOR
  PRODUCTION** and carries an explicit warning.

### Tests

`tests/unit/TaxCalculatorTest.php` covers progressive slab portions, exact and
one-paisa-over boundaries, threshold/exemption/rebate/cap ordering, zero-floor
exemptions, overlapping slabs, multiple unbounded slabs, ambiguous rules,
unknown rule types and an empty slab set.

`tests/feature/TaxTest.php` covers guest and employee-role denial, draft
creation and page rendering, slab overlap/backwards-range validation, rule
validation, reviewer confirmation, activation metadata and audit rows, active
immutability, active-date overlap prevention, payroll tax calculation with a
snapshot, audited override with reason, invalid override rejection, and the
explicit missing-rule-set warning/zero-tax path.

Result: **130 tests, 856 assertions — OK** (`php vendor/bin/phpunit
--no-coverage`).

---

## Delivered in Phase 7

### Models

- `PayrollItemModel` — payment-status constants (`unpaid`, `paid`), labels,
  badge classes and an options helper used by the payslip, run detail and
  payment report.

### Services

- `App\Services\Payslip\PayslipService`
  - loads a payslip only when the parent run is `finalized` or `published`
  - joins employee/department/designation/run/period snapshots and all stored
    item lines, and computes a gross − deductions − tax = net reconciliation
  - scopes non-payroll users to `users.employee_id`; a missing link, another
    employee's item or a non-finalized run is reported as not found
  - lists payslips with run/period, employee, department and search filters
  - renders the standalone PDF view through Dompdf, sanitises the download
    filename and writes `payslip.downloaded` with actor and item context
- `App\Services\Reports\ReportService`
  - eight report definitions: payroll summary, salary register, department
    cost, earnings & deductions, tax summary, payment status, attendance
    summary and leave summary
  - run-scoped reports read only finalized/published snapshots; month-scoped
    operational reports read attendance/leave records
  - department, employee and payment-status filters; summary cards
  - reconciles unfiltered payroll reports against `PayrollRunModel::totals()`
    and returns explicit differences when they do not match
  - exports the current report/filters as CSV with a UTF-8 BOM and
    formula-injection neutralisation, then writes `report.exported`

### Controllers and routes

- `Payslip\PayslipController` — scoped list, print-friendly show and PDF
  download.
- `Reports\ReportController` — overview, per-report page and audited CSV
  export.
- `Payroll\PayrollRunController::updatePaymentStatus` — validates the status
  and date, delegates to `PayrollService::updatePaymentStatus`, and refreshes
  the run view flags.
- `Payroll\PayrollService::updatePaymentStatus` — permits payment updates only
  on finalized/published items, validates dates, and audits the before/after
  status.
- Routes use `permission:payslip.view`/`payslip.download` and
  `permission:reports.view`/`reports.export`; payment updates reuse
  `permission:payroll.finalize`. No auto-routing dependency.

### UI

- Payslip list with run/period, employee and department filters, pagination and
  view/PDF actions; self-service users see only their own records.
- Print-friendly payslip with a print stylesheet, company header, earnings and
  deductions columns, separate income tax, net-pay panel, payment status and a
  visible warning if the snapshot does not reconcile.
- Report overview with the latest finalized payroll summary and cards for all
  eight reports.
- Report page with scope-appropriate filters, summary cards, a reconciliation
  table (snapshot vs report vs difference), a generic data table, CSV export
  and honest empty/error states.
- Payroll run detail now links each item to its payslip and exposes a
  payment-status form for permitted users.
- Sidebar links for Payslips and Reports are live; the dashboard roadmap marks
  Phase 6 complete and Phase 7 current.

### Tests

`tests/feature/PayslipReportTest.php` covers guest redirects, employee-role
payslip access and report denial, finalized-only payslip access, own-vs-other
employee scoping (including downloads), unlinked accounts, PDF content type and
signature, payslip snapshot reconciliation, every payroll report reconciling to
run totals, filtered reports not claiming reconciliation, CSV BOM and formula
neutralisation, `report.exported`/`payslip.downloaded` audit rows, invalid
report 404s, and the audited payment-status update.

Result: **139 tests, 983 assertions — OK** (`php vendor/bin/phpunit
--no-coverage`).

---

## Delivered in Phase 8

### Configuration and hardening

- `App\Config\Cookie` derives `secure = true` when `app.baseURL` uses HTTPS,
  while keeping local HTTP development usable. Session cookies remain HttpOnly
  and SameSite=Lax.
- `App\Filters\SecurityHeadersFilter` extends the framework filter with
  `Permissions-Policy` (camera, microphone, geolocation, payment and USB
  disabled) plus `Cross-Origin-Opener-Policy` and
  `Cross-Origin-Resource-Policy` set to `same-origin`.
- `app/Config/Filters.php` registers the hardened header filter globally.
- Authenticated and standalone layouts now provide a skip link, a focusable
  main-content target and an accessible primary-navigation label. Active sidebar
  links expose `aria-current="page"`.
- Audit tables include a visually hidden caption, labelled filters and escaped
  JSON snapshots.

### Administration

- `App\Services\Settings\CompanySettingsService`
  - loads the single company row with safe defaults
  - validates company name, address, phone, email, BDT currency, timezone and
    payroll day policy
  - writes `company_settings.updated` with before/after values
- `App\Services\Audit\AuditLogQueryService`
  - normalises and bounds free-text, event, target, user and date filters
  - paginates newest-first results with actor joins
  - renders before/after JSON snapshots and exposes distinct filter options
  - has no create, update or delete methods
- `App\Controllers\Administration\CompanySettingsController` — view/update.
- `App\Controllers\Administration\AuditLogController` — read-only filtered list.
- Routes use `settings.manage` and `audit.view`; both are super-admin-only by
  default.
- Sidebar Company Settings and Audit Logs links are live; the footer and
  dashboard roadmap mark Phase 8 as current.

### Release assets

- `app/Database/Seeds/DemoSeeder.php` — optional development data with stable
  codes, idempotent inserts, a linked employee self-service login, one finalized
  demo payroll run and a production guard. It is deliberately not called by
  `DatabaseSeeder`.
- `docs/DEPLOYMENT.md` — production configuration, deployment, release checklist
  and documentation index.
- `docs/SECURITY_CHECKLIST.md` — controls, evidence and residual risks.
- `docs/BACKUP_AND_RESTORE.md` — tested dump/restore procedure and results.
- `docs/MIGRATION_REVIEW.md` — migration inventory and rollback guidance.
- `docs/USER_GUIDE.md` — role-by-role usage guide.
- `docs/KNOWN_LIMITATIONS.md` — accepted MVP boundaries.

### Tests

`tests/feature/AdministrationTest.php` covers guest redirects, non-admin 403s,
settings persistence and validation, no audit mutation routes, filtered audit
browsing, escaped snapshot rendering and the added security headers.

Result: **145 tests, 1021 assertions — OK** (`php vendor/bin/phpunit
--no-coverage`).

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
6. **Existing demo data was preserved.** The local `payroll_mvp` database
   contains four employee rows, four departments and five designations that
   predate the source code, plus six salary components and four active salary
   structures. They are now editable/viewable through the Phase 1 and Phase 2
   screens; the seeders intentionally do not create or overwrite them.
7. **Salary calculations now feed payroll and tax.** The `SalaryCalculator`
   remains the single source of truth for component totals; `PayrollCalculator`
   adds proration, attendance deductions and configured income tax.
8. **PDF payslips depend on Dompdf.** Phase 7 adds `dompdf/dompdf` 3.1.6
   (`isRemoteEnabled=false`, DejaVu Sans, `chroot=ROOTPATH`). Report exports
   are CSV only; Excel/XLSX and bulk payslip ZIP downloads are not implemented.
9. **Payroll consumes attendance and approved leave.** Absent, half-day and
   unpaid-leave days are deducted once; holiday and weekly-off attendance take
   precedence. Days with no attendance record are treated as paid and surfaced
   as review warnings rather than silently deducted.
10. **Missing-day checks assume every elapsed calendar day needs a record.**
    Weekends and public holidays are not auto-exempt; HR records `weekly_off`
    or `holiday` explicitly. The monthly grid footer states this.
11. **CSV previews live in the session.** A preview is token-bound and replaced
    on the next upload, but very large files are capped at 2,000 rows / 2 MB to
    keep session payloads bounded.
12. **Leave balances are derived, not stored.** `leave_balances` remains
    unused by design; every balance view recomputes entitlement minus approved
    requests. Usage is attributed to the calendar year in which a request
    starts, so a request spanning 31 December counts fully against the start
    year.
13. **Leave requests are full-day only.** There is no half-day or hourly
    leave, and approval does not change payroll data by itself; it only
    projects leave into attendance and feeds payroll's approved-day map.
14. **No legal Bangladesh tax values are supplied.** The application ships no
    statutory thresholds, slabs or rebates and makes no legal interpretation.
    A qualified reviewer must configure and activate a rule set. Until then,
    payroll shows `0.00` tax with an explicit missing-rule warning.
15. **Adjustment runs are not implemented.** Reversing a finalized or published
    run retains its snapshot, reopens the period and allows a new run. There is
    no partial adjustment or supplementary-run workflow yet.
16. **Finalization is a hard lock.** Only a user with `payroll.reverse` can
    reverse it, and the reversal reason is mandatory and audited. Editing a
    finalized snapshot directly in the database is outside the application
    boundary and should be prevented by database controls in deployment.
17. **Payroll attendance is cutoff-based.** Attendance after the period cutoff
    is ignored and the day remains paid in this run; a later adjustment run is
    required to reflect it.
18. **Tax is calculated per payroll period, not annualised.** The engine applies
    the configured slabs to the taxable earnings in the run. Annual tax
    projection, investment rebates, carry-forward and year-end reconciliation
    are outside the MVP and must be reviewed before production use.
19. **One active rule set per period.** If active effective-date windows overlap
    or more than one set covers a period, payroll refuses to guess, records a
    warning and uses `0.00` tax until the overlap is resolved.
20. **Tax snapshots are the audit source.** Editing paid/finalized payroll items
    directly in the database bypasses the application controls. Production
    deployments should add database restrictions for locked snapshots.
21. **Overrides are exceptional and review-resetting.** A user with
    `tax.override` can change an item's income tax with a mandatory reason; the
    change is audited and a reviewed run returns to calculated status so it must
    be reviewed again before finalization.
22. **Payslips exist only for locked payroll.** Draft, calculated and reviewed
    runs do not expose payslips, and there is no downloadable payslip pack or
    email delivery. PDFs are generated synchronously on request.
23. **Reports read the selected run only.** Run-scoped reports do not combine
    multiple runs or perform year-to-date aggregation; filtered reports are not
    reconciled against whole-run totals by design.
24. **Payment status is manual.** The application records paid/unpaid and the
    payment date; it does not initiate bank transfers or integrate with a
    payment gateway.
25. **No user/role management UI.** Accounts and role assignments are provisioned
    by seeders or direct administrative database work. The sidebar marks
    **Users & Roles** as a later item.
26. **Company settings are BDT-only and timezone display-only.** The application
    timezone still comes from deployment configuration. Logo upload is not
    implemented even though the database has a logo field.
27. **No Content-Security-Policy.** The UI relies on inline scripts/styles, so a
    meaningful CSP needs a separate front-end refactor. The shipped headers still
    block framing, MIME sniffing, referrer leakage and powerful browser features.
28. **No two-factor authentication, SSO or password-reset email.**
29. **Backups are operational, not scheduled by the app.** The dump/restore
    procedure has been tested manually; retention and off-host storage remain the
    operator's responsibility.
30. **No audit-log retention/export UI.** The append-only table grows until an
    operator archives it according to policy.
31. **Reports are read-only and CSV-only.** There is no custom report builder,
    scheduled delivery or Excel/PDF report export.
32. **No partial payments or payment batches.** Only `unpaid`/`paid` plus an
    optional date is supported.
33. **Payroll is monthly and single-currency (BDT).** Bonuses, final settlement,
    gratuity and annualised tax reconciliation are out of scope.
34. **MariaDB was used for development.** The schema avoids MySQL-8-only
    features, but a real MySQL 8 server has not been certified.
35. **No code-coverage driver.** Xdebug/PCOV is unavailable, so coverage reports
    are not produced; the regression suite itself passes.

---

## How to verify completed phases manually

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

Then confirm the Phase 0 baseline (login, throttling, profile, logout) and the
Phase 1 screens:

- `/employees` lists existing employees; search, department/status filters and
  column sorting work; pagination only appears above 15 rows;
- `/employees/create` rejects missing code/first name/joining date and
  duplicate employee codes, showing inline errors;
- creating an employee redirects to its detail page and writes an
  `employee.created` audit row;
- editing changes the record and writes `employee.updated`;
- deactivating requires an exit date on/after the joining date, preserves the
  row, and writes `employee.deactivated` with the reason;
- payroll officer (`payroll` / `Payroll@123456`) can view employees but gets
  the 403 page for create/edit and all department/designation routes;
- departments/designations create, edit, activate and deactivate; deactivation
  is refused while active employees are assigned.

Then confirm the Phase 2 screens:

- `/salary-components` creates earning/deduction components and rejects a
  duplicate code; deactivating a component used by a draft or active structure
  is refused;
- `/salary-structures` lists active employees with current basic, gross,
  deductions and net totals; search and department filters work;
- an employee salary history page shows the current structure and all prior
  structures; the employee detail Salary tab opens the same history;
- creating a draft with fixed and percentage components redirects to the
  structure page, and the live editor preview matches the stored totals;
- activating a draft makes it active; activating a later draft marks the
  previous structure superseded and sets its effective-to date to the day
  before the new effective date;
- active and superseded structures have no edit action and reject update
  requests;
- validation rejects an effective date before joining, a percentage above
  100, and activation of a backdated structure that would overlap the current
  active period;
- `payroll` / `Payroll@123456` can view salary pages but gets 403 for
  create/edit/activate; a user with the employee role gets 403 on salary
  routes;
- audit rows exist for component and structure actions.

Then confirm the Phase 3 screens:

- `/attendance` opens daily entry for today; changing a status, minutes late
  or remarks and saving redirects back with a success message and writes an
  `attendance.saved` audit row;
- saving the same employee/date again updates the existing row; the database
  still has exactly one row for that employee/date;
- a blank status is ignored rather than deleting an existing record;
- an invalid status or minutes value outside 0–1440 is rejected with inline
  errors and nothing is saved;
- `/attendance?view=month` shows per-day badges, recorded/missing counts and a
  "show only missing" filter; missing counts cover elapsed days only;
- clicking a day badge opens daily entry for that date; the employee detail
  Attendance tab opens that employee's monthly view;
- `/attendance/import` previews a CSV, highlights duplicate employee/date
  rows, unknown employee codes and invalid status/date/minutes values, and
  blocks commit while any row has an error;
- committing a valid file inserts new rows and updates existing ones in one
  transaction, then clears the preview and writes `attendance.imported`;
- `GET /attendance/export?month=YYYY-MM` downloads `text/csv` with a UTF-8 BOM;
  cells beginning with `=`, `+`, `-` or `@` are prefixed with an apostrophe;
- `payroll` / `Payroll@123456` can view and export attendance but gets 403 for
  save/import; a user with the employee role gets 403 on attendance routes.

Then confirm the Phase 4 screens:

- `/leave` lists records; filters combine search, status, leave type,
  department and date range; pagination appears above 20 rows;
- `/leave/create` rejects invalid or reversed dates, inactive employees/types
  and requests overlapping pending or approved leave; a valid request starts
  pending and writes `leave.created`;
- `/leave?status=pending` lets HR approve or reject with optional notes; the
  reviewer and timestamp are stored and `leave.approved` or `leave.rejected`
  is audited;
- approving a request marks each day `leave` in attendance but leaves existing
  `holiday` and `weekly_off` rows unchanged; approving over an `absent` row
  replaces that absence so it is not counted twice;
- cancelling a pending or approved request writes `leave.cancelled` and removes
  only attendance rows linked to leave approval; a manually recorded leave
  row remains;
- `/leave/balances?year=YYYY` shows entitlement minus approved leave only;
  pending/rejected requests do not reduce the balance, and a negative
  remaining value is highlighted;
- `/leave-types` creates and edits paid/unpaid types; paid/unpaid is locked
  once records use a type and deactivation is refused while pending requests
  use it;
- `payroll` / `Payroll@123456` can view leave and balances but gets 403 for
  create, approve and leave-type routes; an employee-role account can view and
  create only its linked employee's leave;
- an employee-role account with no `users.employee_id` sees no other employee's
  leave and receives an honest message instead of a form.

Then confirm the Phase 5 screens:

- `/payroll/periods` creates a period with a unique code, inclusive dates and
  an attendance cutoff inside the period; reversed dates, cutoff outside the
  period, duplicate codes and overlapping periods are rejected;
- an open period offers "Create run"; creating a second non-reversed run for
  the same period is refused with an explanatory error;
- `/payroll/runs/{id}` calculates a draft run, showing employee snapshots,
  gross/deduction/tax/net totals and review warnings; missing attendance and
  employees without an effective salary structure are called out honestly;
- expandable line details show basic, component, recurring-deduction and
  attendance-deduction amounts with calculation context;
- calculating a draft produces one item and line set per eligible employee;
  recalculating before finalization replaces them atomically and clears the
  review state;
- "Mark reviewed" is available only on calculated runs with items; finalizing
  a reviewed run requires the confirmation checkbox; finalization locks the
  items, closes the period and writes `payroll_run.finalized`;
- recalculating a finalized or published run is refused and the stored amounts
  do not change after editing the employee name or salary structure;
- publishing a finalized run writes `payroll_run.published`; reversing it
  requires a 5–500 character reason, writes `payroll_run.reversed`, keeps the
  snapshot and reopens the period;
- `hr` (`Hr@12345678`) can create, calculate and review but gets 403 for
  finalize; `payroll` (`Payroll@123456`) can finalize and publish but gets 403
  for reverse; an employee-role account gets 403 on payroll routes;
- run totals show income tax as `0.00` with the explicit "No active rule set"
  note when no rule set is active — no tax rule is invented.

Then confirm the Phase 6 screens:

- `/tax/rule-sets` lists the seeded **PLACEHOLDER - NOT FOR PRODUCTION** draft
  with an explicit warning that it cannot be activated until reviewed; the
  create form makes a new draft;
- a draft rejects backwards effective dates, duplicate version labels, a slab
  whose upper limit is not above its lower limit, overlapping slabs, invalid
  rates and a rule that supplies both amount and percentage;
- adding a valid slab and threshold/exemption/rebate/cap rule updates the
  detail page; deleting works only on a draft;
- activation without the reviewer checkbox, without a slab, or while another
  active rule set overlaps the effective window is refused with an explanatory
  error;
- successful activation records the approver and timestamp, clears the
  placeholder flag, makes the rule set immutable and writes
  `tax_rule_set.activated`;
- archiving an active rule set leaves existing payroll snapshots unchanged;
- a payroll period covered by an active rule set calculates income tax, adds an
  income-tax line, stores `tax_snapshot_json` and shows the rule version and
  slab/rule breakdown on the run detail page;
- a payroll period with no active rule set calculates `0.00` tax and records a
  `tax_rule_set_missing` warning rather than inventing a rate;
- an authorized user can override an item tax only with a 5–255 character
  reason; the item, net salary and audit log update, the review state resets,
  and a locked/finalized run or a tax that would make net pay negative is
  refused;
- `hr` (`Hr@12345678`), `payroll` (`Payroll@123456`) and employee-role accounts
  get 403 on tax configuration and override routes because only
  `super_admin` has `tax.view`, `tax.configure` and `tax.override` by default.

Then confirm the Phase 7 screens:

- `/payslips` lists payslips from finalized/published runs only; a draft or
  calculated run item returns 404 even when the URL is entered directly;
- `/payslips` filters by run, employee and department and paginates; opening a
  payslip shows the snapshot earnings, deductions, separate income tax, net pay,
  payment status and, when present, the tax snapshot;
- the payslip print button hides navigation and the PDF button downloads a
  valid `application/pdf` file whose filename is derived from safe values;
- an employee-role account linked through `users.employee_id` sees only its own
  payslip in `/payslips` and gets 404 for another employee's item or download;
  an unlinked employee-role account gets 404;
- `/reports` shows the latest finalized payroll summary and cards for payroll
  summary, salary register, department cost, earnings & deductions, tax summary,
  payment status, attendance summary and leave summary;
- each run-scoped report shows summary cards and a reconciliation table with
  snapshot total, report total, difference and OK/Check status; a filtered
  report does not display a whole-run reconciliation claim;
- attendance and leave reports change with the month filter and never include
  draft payroll data;
- the Export CSV button (only for `reports.export` holders) downloads a
  `text/csv` file with a UTF-8 BOM; employee text beginning with `=`, `+`, `-`
  or `@` is prefixed with an apostrophe;
- a `report.exported` audit row is written for each export, including the report
  key and filters; a `payslip.downloaded` row is written for each PDF download;
- on a finalized/published run, a `payroll.finalize` holder can set an item to
  paid or unpaid with an optional payment date; the change appears in the
  payment-status report and writes `payroll_item.payment_updated`;
- `hr` and `payroll` can view/export reports per their permissions; an
  employee-role account gets 403 on `/reports`, `/reports/export/csv` and every
  report page.

Then confirm the Phase 8 screens and release assets:

- `/company-settings` opens for `super_admin`; saving valid values redirects with
  a success message and writes `company_settings.updated`;
- a blank company name or unsupported currency shows inline validation errors and
  does not write an audit row;
- `/audit-logs` lists newest events first and filters by free text, event, target,
  user and date range; before/after snapshots are escaped and readable; there is
  no create/edit/delete control;
- `hr`, `payroll` and employee-role accounts receive 403 on both administration
  pages;
- response headers include `X-Frame-Options`, `X-Content-Type-Options`,
  `Referrer-Policy`, `Permissions-Policy` and `Cross-Origin-Opener-Policy`;
- pressing Tab on any authenticated page reveals a "Skip to main content" link;
  the active sidebar item has `aria-current="page"`;
- `php spark db:seed DemoSeeder` creates sample data and a finalized
  `DEMO-2024-04` run; running it twice does not duplicate rows; it refuses to run
  with `CI_ENVIRONMENT=production`;
- the `employee` demo account can open only its own payslips and cannot reach
  reports or administration;
- the backup/restore, migration review, deployment, security, user guide and
  known-limitations documents exist under `docs/` and match the shipped
  behaviour.

---

## Next phase

**Phase 8 review gate and production release.** Entry criteria:

- Phase 8 reviewed and accepted, including the security checklist, restore test
  and reconciliation evidence.
- Release checklist in `docs/DEPLOYMENT.md` completed for the target environment.
- A qualified reviewer configures and activates tax rules if income tax is to be
  used; the shipped placeholder must never be treated as legal advice.

No post-MVP module (including the Users &amp; Roles screen) starts until this gate
is approved.
