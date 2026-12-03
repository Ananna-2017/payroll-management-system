# Application Architecture and Development Standards

## 1. Recommended structure
Use CodeIgniter 4 with a modular MVC structure and thin controllers. Keep domain calculations in services, database access in models/repositories, validation in dedicated rules/form requests where practical, and UI templates in views.

Suggested modules/features:
- Auth & Users
- Company Settings
- Reference Data (departments, designations, attendance statuses, leave types)
- Employees
- Salary Structures
- Attendance
- Leave
- Payroll
- Tax Rules
- Payslips
- Reports
- Audit Log

## 2. Folder convention (adapt to CI4 conventions)
```text
app/
  Controllers/
    Auth/ Employees/ Salary/ Attendance/ Leave/ Payroll/ Tax/ Payslips/ Reports/ Admin/
  Models/
  Services/
    Payroll/ PayrollCalculationService.php
    Tax/ TaxCalculationService.php
    Attendance/ AttendanceImportService.php
    Audit/ AuditLogService.php
  Libraries/
  Views/
    layouts/ components/ employees/ salary/ attendance/ leave/ payroll/ payslips/ reports/
  Validation/
  Database/
    Migrations/ Seeds/
public/
  assets/css/ assets/js/ assets/img/
```

## 3. Architectural rules
- Controllers orchestrate HTTP requests; they do not contain payroll arithmetic.
- Payroll calculation service is deterministic, testable and independent of rendering.
- Tax calculation service receives a tax rule snapshot/version and calculation inputs.
- All payroll processing uses transaction boundaries.
- Models/services validate ownership and access scope; never rely only on controller checks.
- Use explicit DTO/arrays for payroll inputs and outputs; avoid ambiguous magic fields.
- Keep configuration (tax rules, payroll policies, attendance deduction rules) in DB and validated settings.
- Use migrations for schema changes; no manual production schema edits.
- Use query builder or parameterized queries; no concatenated user input in SQL.
- Use server-side pagination for tables.
- Use AJAX only where it improves usability; forms must still have robust server validation.

## 4. Naming and coding style
- PHP classes: PascalCase; methods/variables: camelCase; database tables/columns: snake_case.
- Use descriptive names, strict validation and explicit return types where practical.
- Use PHP 8.3 language features responsibly; keep the code approachable for maintainers.
- Follow CodeIgniter 4 conventions and PSR-12-style formatting.
- Avoid duplicate calculation logic and giant controller files.
- Keep dependencies minimal and maintained; document chosen PDF library and its license.

## 5. UI stack
- Bootstrap 5.3 via local assets or CDN according to deployment policy.
- jQuery for AJAX, progressive enhancement and small interactions.
- Use reusable view partials: navbar, sidebar, breadcrumbs, alert, form controls, tables, modal confirmation, pagination.
- Standard UI states: loading, empty, validation error, success, permission denied.
- Do not use inline JavaScript for complex behavior; organize scripts by module.

## 6. Data handling
- Primary keys: BIGINT UNSIGNED or UUID, choose one consistently (recommended BIGINT for single-tenant MVP).
- Money: DECIMAL, never FLOAT/DOUBLE. Define currency and rounding policy.
- Dates: DATE for payroll/attendance/leave business dates; DATETIME/TIMESTAMP for event timestamps.
- Avoid deleting records used by payroll; use status/deactivation and FK restrictions.
- Use transactions for finalization and imports.
- Payroll snapshot tables hold calculated values and inputs used, independent of future employee edits.

## 7. Testing
- Unit tests for attendance deductions, prorating, gross/net, component formulas and tax slabs.
- Feature tests for access control, employee CRUD, imports, leave approval, payroll workflow, PDF access.
- Integration tests against MySQL (not SQLite alone for final validation).
- Tests must include edge cases: zero days, joining mid-month, inactive employees, unpaid leave, rounding, tax thresholds, negative net pay, duplicate run, finalized run mutation attempt.

## 8. Configuration and deployment
- Keep secrets in environment variables, never committed.
- Separate development/test/production environment configuration.
- Provide migration and seed commands; seed only safe sample data.
- Document deployment, backup, restore, cron/scheduled tasks if any, HTTPS and permissions.
