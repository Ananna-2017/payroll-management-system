# Payroll MVP

A payroll management application for a single company, built with
**CodeIgniter 4.7**, **PHP 8.3+**, **MySQL/MariaDB**, **Bootstrap 5.3** and
**jQuery**. Payroll is built vertically, one phase at a time, with
server-side validation and authorization on every action.

> **Current status: Phase 8 - Hardening and release complete.**
> Authentication, roles, audit logging, departments, designations, employee
> management, salary components, effective-dated salary structures, daily and
> monthly attendance, attendance CSV import/export, leave requests with an
> approval workflow and derived balances, payroll periods/runs with
> calculation, review, finalization, publish and reversal, versioned,
> reviewer-approved tax rule sets with snapshots and audited overrides, PDF
> payslips from finalized snapshots, payroll/operational reports with audited
> CSV export, company settings, and a read-only audit-log browser are
> implemented. No legal Bangladesh tax values are shipped. See
> [`PROJECT_STATUS.md`](PROJECT_STATUS.md).

## Requirements

| Component | Version |
| --- | --- |
| PHP | 8.3 or newer (`intl`, `mbstring`, `mysqli`, `dom`, `gd`, `zlib` extensions for PDF output) |
| Database | MySQL 8+ (tested on MariaDB 10.11 via XAMPP) |
| Composer | 2.x |
| Web server | `php spark serve` or Apache/Nginx pointing at `public/` |

## Installation

1. **Install dependencies**

   ```bash
   composer install
   ```

2. **Create the environment file**

   ```bash
   cp .env.example .env
   ```

   Edit `.env` and set:

   - `app.baseURL` (default: `http://localhost:8080/`)
   - `database.default.*` connection details
   - `database.tests.*` — a **separate** database used only by tests
   - `encryption.key` — generate one with:

     ```bash
     php -r "echo 'hex2bin:' . bin2hex(random_bytes(32));"
     ```

3. **Create the databases**

   ```sql
   CREATE DATABASE payroll_mvp CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE DATABASE payroll_mvp_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```

4. **Run migrations and seed baseline data**

   ```bash
   php spark migrate
   php spark db:seed DatabaseSeeder
   ```

   The tax seeder creates only an inactive, empty
   **PLACEHOLDER - NOT FOR PRODUCTION** draft. No legal Bangladesh tax rates,
   slabs or rebates are shipped. A qualified reviewer must configure and
   activate a rule set at `/tax/rule-sets` before payroll applies income tax;
   until then payroll records `0.00` tax and an explicit missing-rule warning.

5. **Start the development server**

   ```bash
   php spark serve
   ```

   Open <http://localhost:8080/>.

   **Apache/XAMPP alternative:** point a virtual host (or use
   `http://localhost/partha/public/`) at the `public/` directory and set
   `app.baseURL` to that URL. `app.indexPage` must stay empty so clean
   URLs work.

For production setup, hardening, backups and rollback, see
[`docs/DEPLOYMENT.md`](docs/DEPLOYMENT.md). The release documentation set also
includes the [security checklist](docs/SECURITY_CHECKLIST.md),
[backup and restore test](docs/BACKUP_AND_RESTORE.md),
[migration review](docs/MIGRATION_REVIEW.md),
[user guide](docs/USER_GUIDE.md) and
[known limitations](docs/KNOWN_LIMITATIONS.md).

### Optional demo data

Baseline seeding creates users, roles, company settings, leave types and the
inactive tax placeholder only. To populate a development database with sample
departments, employees, salary structures, attendance and one finalized payroll
run:

```bash
php spark db:seed DemoSeeder
```

This is idempotent, opt-in and refuses to run in production. It also creates an
`employee` self-service login linked to `DEMO-001`.

## Demo accounts

Seeded in `development` and `testing` only. Passwords are hashed with
`PASSWORD_DEFAULT` and are documented here for local development only.

| Username | Email | Password | Role |
| --- | --- | --- | --- |
| `admin` | `admin@payroll.local` | `Admin@123456` | Super Admin |
| `hr` | `hr@payroll.local` | `Hr@12345678` | HR Manager |
| `payroll` | `payroll@payroll.local` | `Payroll@123456` | Payroll Officer |
| `employee` | `employee@payroll.local` | `Employee@123456` | Employee (only after `DemoSeeder`) |

**Production:** the seeder skips all demo users and creates only the
administrator, using `SEED_ADMIN_PASSWORD`. Set a strong value before the
first production seed, then change it after signing in.

## Tests

The suite uses the `tests` database group and **drops and recreates its
tables** with `DatabaseTestTrait::$refresh`. Never point
`database.tests.*` at development or production data.

```bash
composer test          # fast run, no coverage (requires Xdebug/PCOV for coverage)
composer test:coverage # full coverage reports in build/logs/
```

Covered in Phase 0:

- login validation, throttling, generic error messages, audit logging
- logout and session cleanup
- deactivated users rejected at the filter
- password change (current-password check, hashing, audit)
- RBAC permission filter (HTML 403 and JSON 403 for AJAX)
- super-admin bypass and role mapping
- CSRF token rejection/acceptance at the framework layer
- audit-log redaction of sensitive values

Covered in Phase 1:

- employee list access and permission-gated create/edit/deactivate
- required-field and date validation, exit-after-joining rule
- unique employee code and email enforcement
- employee create/update/deactivate persistence and audit rows
- employee search results
- department/designation create, duplicate rejection and status changes
- reference-data deactivation blocked while employees are assigned

Covered in Phase 2:

- decimal-safe fixed/percentage salary totals, rounding and taxable overrides
- salary component creation, uniqueness and deactivation guards
- effective-dated structure creation, item persistence and audit rows
- joining-date and percentage validation
- activation, predecessor supersession and preserved history
- backdated-overlap rejection and immutable active/superseded structures
- salary view/update permission checks for limited roles

Covered in Phase 3:

- daily bulk save, blank-status handling and duplicate-free employee/date upserts
- attendance status, minutes and remark validation
- monthly grid missing-day checks for elapsed days only
- CSV preview errors: duplicate employee/date rows, unknown employees, bad
  dates/statuses/minutes/remarks, missing headers and empty files
- all-or-nothing CSV commit with insert/update counts and audit rows
- CSV export formula-injection neutralisation and audit rows
- attendance view/update/import permission checks for limited roles

Covered in Phase 4:

- leave types with paid/unpaid treatment and optional annual entitlement
- leave request validation: real dates, inclusive days, joining/exit bounds,
  active employee/type checks and pending/approved overlap prevention
- approve/reject workflow with notes, reviewer metadata and audit rows
- approval projects leave into attendance without overwriting holiday or
  weekly-off rows, so absence is never counted twice
- cancellation removes only attendance rows linked to the leave approval
- derived balances and a payroll-ready approved paid/unpaid leave summary
- self-service scoping through `users.employee_id`, with an honest message for
  unlinked accounts
- leave view/create/approve and leave-type management permission checks for
  limited roles

Covered in Phase 5:

- payroll period creation with unique codes, overlap prevention, inclusive
  dates and an attendance cutoff inside the period
- one active run per period with duplicate prevention and a full draft →
  calculated → reviewed → finalized → published → reversed lifecycle
- proration for joining/exit dates and recurring salary components
- attendance deductions for absence, half days and unpaid leave, with holiday
  and weekly-off precedence and no double-counting of approved leave
- cutoff handling, missing-attendance warnings and excluded employees without
  an effective salary structure
- immutable payroll item and line snapshots after finalization
- required review, explicit finalization confirmation, period closure and
  audited reversal with a mandatory reason
- payroll view/create/calculate/review/finalize/publish/reverse permission
  checks for limited roles

Covered in Phase 6:

- versioned, effective-dated tax rule sets with draft/active/archived lifecycle
- progressive slabs with overlap detection, boundary-safe integer-paisa maths
  and a single unbounded final slab
- threshold, exemption, rebate and cap rules with fixed-amount or percentage
  configuration and optional limits
- reviewer-confirmation activation, approval metadata and effective-date
  overlap prevention
- no shipped legal tax values: the seeder creates an inactive, empty
  **PLACEHOLDER - NOT FOR PRODUCTION** draft
- payroll tax calculation on taxable earnings after unpaid absence, stored
  separately from deductions and netted correctly
- full rule-version and calculation snapshots on every taxed payroll item
- explicit missing/ambiguous rule-set warnings with `0.00` tax
- permission-gated, reasoned, audited tax overrides that reset review state
- tax view/configure/override permission checks for limited roles
- unit boundary tests and feature workflow tests for the full lifecycle

Covered in Phase 7:

- payslips rendered only from finalized or published payroll snapshots, with
  draft, calculated and reversed runs returning 404
- print-friendly payslip details: company header, employee identity snapshots,
  paid/unpaid days, earnings, deductions, separate income tax, net pay,
  payment status/date and the tax-rule snapshot
- PDF download through Dompdf with a sanitised filename, `application/pdf`
  response and a `payslip.downloaded` audit row
- employee self-service scoping through `users.employee_id`, including 404s for
  another employee's item or an unlinked account
- salary register, payroll summary, department cost, earnings & deductions,
  tax summary, payment status, attendance summary and leave summary reports
- run/employee/department/payment filters, summary cards and an explicit
  snapshot-vs-report reconciliation table
- CSV export with UTF-8 BOM and spreadsheet-formula neutralisation, plus a
  `report.exported` audit row
- manual payment-status recording on finalized payroll, audited as
  `payroll_item.payment_updated`
- payslip view/download and report view/export permission checks for limited
  roles

Covered in Phase 8:

- company settings validation, persistence and `company_settings.updated` audit
- settings/audit-log permission denial for non-administrators
- read-only audit-log browsing with event, target, user, date and text filters
- audit snapshot rendering with HTML escaping
- no mutation routes for audit entries
- global security headers (`X-Frame-Options`, `X-Content-Type-Options`,
  `Referrer-Policy`, `Permissions-Policy`, `Cross-Origin-Opener-Policy`)
- optional, idempotent demo seed data that refuses to run in production
- full-suite regression coverage after hardening changes

Current suite: **145 tests, 1021 assertions — OK** (`php vendor/bin/phpunit --no-coverage`).

## Security baseline

- Session authentication with `regenerate(true)` on login.
- Login throttling: 5 failed attempts per 60 seconds per login/IP pair.
- Passwords hashed with `PASSWORD_DEFAULT`; rehashed automatically on login
  when PHP's default algorithm changes.
- Generic login failure message (never reveals whether an account exists).
- CSRF protection enabled globally outside the `testing` environment.
- `SecureHeaders` base headers plus `Permissions-Policy`,
  `Cross-Origin-Opener-Policy` and `Cross-Origin-Resource-Policy`.
- Session/CSRF cookies are `HttpOnly`, `SameSite=Lax`, and become `Secure`
  automatically when `app.baseURL` uses HTTPS.
- `InvalidChars` filter applied globally.
- Server-side RBAC via the `permission:<code>` route filter and
  `AuthService::can()`; UI checks are cosmetic only.
- Append-only audit log with automatic redaction of password/token fields and a
  read-only audit browser.
- No legal Bangladesh tax rates, thresholds or rebates are shipped; the tax
  placeholder remains inactive until reviewed.

## Project structure

```
app/
  Config/          Routes, filters, services, security, app settings, pager
  Controllers/     Thin controllers (Auth, Dashboard, Profile, Employees,
                   Reference, Salary, Attendance, Leave, Payroll, Tax,
                   Payslip, Reports, Administration)
  Database/
    Migrations/    Schema (RBAC, employees, salary, attendance, leave,
                   payroll, tax rules, tax snapshots)
    Seeds/         RBAC, users, company settings, leave types, tax placeholder,
                   optional DemoSeeder
  Filters/         AuthFilter, GuestFilter, PermissionFilter
  Helpers/         auth_helper.php, app_helper.php
  Models/          UserModel, AuditLogModel, CompanySettingModel,
                   EmployeeModel, DepartmentModel, DesignationModel,
                   SalaryComponentModel, SalaryStructureModel,
                   SalaryStructureItemModel, AttendanceRecordModel,
                   LeaveTypeModel, LeaveRecordModel, PayrollPeriodModel,
                   PayrollRunModel, PayrollItemModel, PayrollItemLineModel,
                   TaxRuleSetModel, TaxSlabModel, TaxExemptionModel
  Services/        Auth\AuthService, Audit\AuditLogService,
                   Audit\AuditLogQueryService,
                   Employees\EmployeeService, Reference\ReferenceDataService,
                   Settings\CompanySettingsService,
                   Salary\SalaryCalculator, Salary\SalaryComponentService,
                   Salary\SalaryStructureService,
                   Attendance\AttendanceService, Attendance\AttendanceCsvService,
                   Leave\LeaveService, Payroll\PayrollCalculator,
                   Payroll\PayrollService, Tax\TaxCalculator, Tax\TaxService,
                   Payslip\PayslipService, Reports\ReportService
  Views/           Layouts, components, auth, dashboard, profile, employees,
                   reference, salary, attendance, leave, payroll, tax,
                   payslips, reports, settings, audit, pager, errors
public/assets/     Bootstrap, Bootstrap Icons, jQuery, app CSS/JS
tests/             Unit and feature tests
```

Business logic lives in services; controllers validate input and delegate.
Prefer new migrations over editing applied ones.

## Roadmap

| Phase | Scope | Status |
| --- | --- | --- |
| 0 | Foundation, auth, RBAC, layout, tests | Complete |
| 1 | Employees and reference data | Complete |
| 2 | Salary components and structures | Complete |
| 3 | Attendance and CSV import | Complete |
| 4 | Leave workflow | Complete |
| 5 | Payroll engine | Complete |
| 6 | Configurable Bangladesh tax rules | Complete |
| 7 | Payslips, PDF and reports | Complete |
| 8 | Hardening and release | Complete |

Navigation entries for unbuilt modules are shown as disabled
`Soon` items, never as working links. The remaining post-MVP item is the
Users &amp; Roles management screen.

## License

Proprietary. All rights reserved.
