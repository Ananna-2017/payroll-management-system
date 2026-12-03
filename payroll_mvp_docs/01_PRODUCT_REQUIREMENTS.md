# Product Requirements — Payroll Management Software MVP

## 1. Product overview
A secure, simple, responsive payroll system for a single small business in Bangladesh (approximately 10–50 employees). It manages employee records, salary structures, attendance, leave, monthly payroll, tax calculations, payslips, reports, user access and audit history.


## 2. MVP objectives
- Reduce manual payroll calculation and spreadsheet dependency.
- Provide transparent gross pay, deductions, tax and net pay breakdowns.
- Ensure payroll is reviewed before finalization and is immutable after finalization.
- Protect confidential employee and salary data through permissions and auditing.
- Keep the app usable on desktop, tablet and mobile browsers.

## 3. Scope
### 3.1 Must-have modules (priority order)
1. Employee Management
2. Salary Structure Setup
3. Attendance Tracking
4. Leave Management
5. Payroll Processing
6. Income Tax Calculation
7. Payslip Generation
8. Payroll Reports
9. Roles & Permissions
10. Audit Trail

### 3.2 Post-MVP / excluded from initial release
- Employee self-service portal beyond any explicitly required employee login/payslip access
- Native mobile app; responsive web only
- Loan and salary advance installment management (basic payroll deduction input may be supported, but full loan ledger is excluded)
- Overtime/bonus workflow (keep data model extensible; configurable payroll earning lines may support future use)
- Email/SMS notifications
- Bank file export
- Accounting integrations
- Statutory filing automation
- Multi-company and multi-currency
- Biometric-device/API integrations

## 4. Roles
### Super Admin
- Full access to application settings, user management, role/permission assignment, tax configuration and company settings.
- Can access all employee and payroll data.
- Can configure and manage payroll periods and audit access.

### HR Manager
- Manage employee profiles, departments/designations, attendance, leave and payroll operations.
- Cannot edit system-level tax rules or security settings unless explicitly granted.
- Payroll visibility should be permission-controlled, not assumed from role name.

### Payroll Officer (optional MVP role; recommended to implement)
- View payroll inputs and run/review payroll, generate payslips and reports.
- Cannot create/edit employee master records or change tax settings.
- Access only the payroll-related permissions assigned.

### Employee (post-MVP unless employee login is explicitly included)
- Self-service only: own payslips, leave requests and attendance.
- Cannot view another employee's records.

## 5. Functional requirements

### 5.1 Employee management
- Create, view, edit, deactivate and search employee profiles.
- Fields: employee code (unique), full name, optional first/last name, email, phone, address, department, designation, joining date, employment status, optional national ID/bank details only if business-approved and protected.
- Department and designation must be managed through reference data.
- Deactivated employees remain available in historical payroll and reports.
- Validate duplicate employee codes and email where applicable.

**Acceptance criteria:** employee code uniqueness is enforced by database; inactive employees cannot be included in new payroll unless the payroll policy permits a final/partial salary calculation.

### 5.2 Salary structure
- Define employee salary effective dates and status.
- Components support earning, deduction, taxable/non-taxable flags, calculation type (fixed amount or percentage), and ordering.
- Suggested earning components: basic salary, house rent, medical, conveyance, other allowance.
- Suggested deductions: fixed deductions and recurring deductions.
- Store the salary structure version/effective period used by each payroll run.
- Prevent overlapping active salary structures for one employee.

**Acceptance criteria:** salary changes must not alter previously finalized payroll; effective dates select the correct structure for each payroll period.

### 5.3 Attendance
- Monthly calendar or date-based grid to record Present, Absent, Late, Half-day, Holiday, Weekly Off and Leave (configurable statuses).
- Manual entry and CSV import/export.
- CSV import preview, validation, error report and confirmation before committing.
- Attendance records unique by employee/date.
- Attendance cutoff and missing attendance warnings before payroll.
- Late marks are informational in MVP unless a configured policy explicitly applies a deduction.

**Acceptance criteria:** import errors are shown by row and field; invalid rows are not silently imported; duplicate employee/date rows are rejected or clearly resolved.

### 5.4 Leave management
- Configure leave types (e.g., casual, sick, annual) and whether they are paid/unpaid.
- Maintain optional leave entitlement and balance by employee, leave type and leave year.
- Employee/HR can create leave records; authorized manager can approve/reject.
- Leave statuses: Draft/Pending, Approved, Rejected, Cancelled.
- Approved leave can be reflected in attendance; avoid double-counting leave and absence.
- MVP may allow HR-entered leave records without employee self-service.

**Acceptance criteria:** only authorized users approve; approval changes are audited; payroll can identify unpaid leave days.

### 5.5 Payroll processing
- Monthly payroll period with configurable start/end and cutoff.
- Payroll run workflow: Create/Draft → Calculate → Review → Confirm/Finalize → Published (optional separate publish state).
- Include eligible active employees; allow documented exclusions.
- Calculate salary prorating when employee joins/leaves during period according to configured policy.
- Calculate gross earnings, unpaid absence/leave deductions, recurring deductions, tax, other approved deductions and net pay.
- Show employee-level breakdown and totals; warn about missing attendance, missing salary structure, negative net pay, duplicate run and unusual values.
- Payroll run preview and review screen; require confirmation before finalization.
- Finalized run and line items are read-only. Changes require a new adjustment/reversal workflow.
- Prevent multiple finalized payroll runs for the same company and period unless an explicit adjustment run is created.

**Acceptance criteria:** payroll is deterministic for the same inputs and rule versions; finalization snapshots all inputs and results; calculations are covered by tests.

### 5.6 Income tax
- Bangladesh tax calculation module must be configurable and versioned by tax year/fiscal year and effective dates.
- Tax slabs, thresholds, exemptions, rebates and rules are data/configuration, not constants embedded in code.
- Provide tax breakdown per employee and indicate which rule set was used.
- Allow tax override only with permission, mandatory reason and audit record.
- Tax calculations must be validated by a qualified payroll/tax reviewer before production use.
- Tax rules are not represented as legal advice; the system should show configuration version and calculation explanation.

### 5.7 Payslips
- Generate PDF for each employee and payroll month.
- Include company and employee identifiers, payroll period, earnings, deductions, tax, gross and net pay, payment date/status if entered.
- Only authorized users may download payslips; employee role (when enabled) can access only their own.
- PDF should be generated from finalized payroll snapshot, not live salary structure.
- Provide print-friendly layout and consistent currency formatting (BDT).

### 5.8 Reports
- Monthly salary register / payroll summary
- Department-wise payroll cost
- Earnings and deductions summary
- Tax liability summary
- Attendance summary
- Leave summary/balance report
- Payment status report (manual status in MVP)
- CSV export; Excel-compatible CSV is acceptable for MVP
- Apply filters for month, department, employee and status where appropriate
- Report access must be permission-controlled and logged for sensitive exports

### 5.9 Roles and permissions
- Permission checks must be enforced server-side on every route/action.
- UI should hide actions the user cannot perform, but UI hiding is not security.
- Permission examples: employee.view/create/update/deactivate; salary.view/update; attendance.view/update/import; leave.view/create/approve; payroll.create/calculate/finalize; payslip.view/download; reports.view/export; tax.configure; users.manage; audit.view.

### 5.10 Audit trail
Log sensitive actions: employee changes, salary structure changes, attendance import/updates, leave approval/rejection, tax configuration, payroll calculation/finalization, payroll reversal/adjustment, report export and user/role/permission changes.
Each event: actor, action, target type/id, timestamp, request context (where safe), before/after values (redact secrets), reason if required. Audit records must be append-only to ordinary application users.

## 6. Non-functional requirements
- PHP 8.3+, CodeIgniter 4, MySQL 8, Bootstrap 5.3, jQuery.
- Responsive, accessible, keyboard-friendly forms and tables.
- Server-side validation; client validation is supplementary.
- Secure authentication, CSRF protection, session hardening and password hashing.
- Pagination, filtering and server-side sorting for lists.
- No raw SQL concatenation from user input.
- Database transactions for payroll finalization and bulk imports.
- Backups and restore procedure documented.
- Useful error messages without exposing stack traces or secrets.
- Time zone configurable; Bangladesh default (`Asia/Dhaka`); store timestamps consistently.
- BDT currency presentation with explicit rounding rules.

## 7. MVP success measures
- A payroll officer can complete a monthly payroll without spreadsheet calculations.
- Every payroll item has a traceable calculation breakdown.
- Payroll cannot be finalized without review/confirmation.
- Finalized payroll values remain unchanged when employee salary data changes later.
- Unauthorized users cannot view salary, tax, payslip or payroll reports.
- Attendance import reports errors clearly and avoids duplicate records.
