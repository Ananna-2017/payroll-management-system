# Payroll MVP

A payroll management application for a single company, built with
**CodeIgniter 4.7**, **PHP 8.3+**, **MySQL/MariaDB**, **Bootstrap 5.3** and
**jQuery**. Payroll is built vertically, one phase at a time, with
server-side validation and authorization on every action.

> **Current status: Phase 5 - Payroll calculation and finalization complete.**
> Authentication, roles, audit logging, departments, designations, employee
> management, salary components, effective-dated salary structures, daily and
> monthly attendance, attendance CSV import/export, leave requests with an
> approval workflow and derived balances, and payroll periods/runs with
> calculation, review, finalization, publish and reversal are implemented.
> Configurable tax rules, payslips and reports are **not** implemented yet.
> See [`PROJECT_STATUS.md`](PROJECT_STATUS.md).

## Requirements

| Component | Version |
| --- | --- |
| PHP | 8.3 or newer (`intl`, `mbstring`, `mysqli` extensions) |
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
[`docs/DEPLOYMENT.md`](docs/DEPLOYMENT.md).

## Demo accounts

Seeded in `development` and `testing` only. Passwords are hashed with
`PASSWORD_DEFAULT` and are documented here for local development only.

| Username | Email | Password | Role |
| --- | --- | --- | --- |
| `admin` | `admin@payroll.local` | `Admin@123456` | Super Admin |
| `hr` | `hr@payroll.local` | `Hr@12345678` | HR Manager |
| `payroll` | `payroll@payroll.local` | `Payroll@123456` | Payroll Officer |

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

## Security baseline

- Session authentication with `regenerate(true)` on login.
- Login throttling: 5 failed attempts per 60 seconds per login/IP pair.
- Passwords hashed with `PASSWORD_DEFAULT`; rehashed automatically on login
  when PHP's default algorithm changes.
- Generic login failure message (never reveals whether an account exists).
- CSRF protection enabled globally outside the `testing` environment.
- `SecureHeaders` and `InvalidChars` filters applied globally.
- Server-side RBAC via the `permission:<code>` route filter and
  `AuthService::can()`; UI checks are cosmetic only.
- Append-only audit log with automatic redaction of password/token fields.

## Project structure

```
app/
  Config/          Routes, filters, services, security, app settings, pager
  Controllers/     Thin controllers (Auth, Dashboard, Profile, Employees,
                   Reference, Salary, Attendance, Leave, Payroll)
  Database/
    Migrations/    Baseline schema (RBAC, employees, salary, attendance,
                   leave, payroll, tax)
    Seeds/         RBAC, users, company settings, leave types
  Filters/         AuthFilter, GuestFilter, PermissionFilter
  Helpers/         auth_helper.php, app_helper.php
  Models/          UserModel, AuditLogModel, CompanySettingModel,
                   EmployeeModel, DepartmentModel, DesignationModel,
                   SalaryComponentModel, SalaryStructureModel,
                   SalaryStructureItemModel, AttendanceRecordModel,
                   LeaveTypeModel, LeaveRecordModel, PayrollPeriodModel,
                   PayrollRunModel, PayrollItemModel, PayrollItemLineModel
  Services/        Auth\AuthService, Audit\AuditLogService,
                   Employees\EmployeeService, Reference\ReferenceDataService,
                   Salary\SalaryCalculator, Salary\SalaryComponentService,
                   Salary\SalaryStructureService,
                   Attendance\AttendanceService, Attendance\AttendanceCsvService,
                   Leave\LeaveService, Payroll\PayrollCalculator,
                   Payroll\PayrollService
  Views/           Layouts, components, auth, dashboard, profile, employees,
                   reference, salary, attendance, leave, payroll, pager, errors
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
| 6 | Configurable Bangladesh tax rules | Next |
| 7 | Payslips, PDF and reports | Not started |
| 8 | Hardening and release | Not started |

Navigation entries for unbuilt modules are shown as disabled
`Soon` items, never as working links.

## License

Proprietary. All rights reserved.
