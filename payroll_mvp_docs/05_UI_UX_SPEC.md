# UI/UX Specification

## 1. Layout
- Responsive Bootstrap 5.3 admin interface.
- Desktop: collapsible left navigation, top header, page title/breadcrumbs, main content area.
- Mobile: compact header and off-canvas navigation.
- Use a consistent spacing, typography, color and status-label system.
- Avoid excessive dashboard cards; prioritize useful metrics and action shortcuts.


## 2. Navigation
1. Dashboard
2. Employees
   - Employee List
   - Add Employee
   - Departments
   - Designations
3. Salary
   - Salary Components
   - Salary Structures
4. Attendance
   - Daily/Monthly Attendance
   - Import Attendance
5. Leave
   - Leave Records
   - Leave Types
   - Leave Balances
6. Payroll
   - Periods
   - Payroll Runs
   - Payslips
7. Reports
8. Administration (permission-gated)
   - Users & Roles
   - Tax Rules
   - Company Settings
   - Audit Logs

## 3. Screens and requirements
### Login
- Username/email and password.
- Clear generic authentication error.
- Optional show-password toggle.
- Session security and login throttling.

### Dashboard
- Current payroll period and status.
- Employee headcount (active/inactive).
- Attendance status summary for selected date/period.
- Pending leave approvals.
- Latest payroll run status.
- Quick links based on permission.

### Employee list
- Search by code/name; filter by department, status.
- Server-side pagination and sort.
- Add/edit/deactivate actions based on permissions.
- Employee detail page tabs: Profile, Salary History, Attendance, Leave, Payroll History (permissions apply).

### Employee form
- Required fields clearly marked.
- Department/designation selectors.
- Joining date, employment status, contact details.
- Sensitive identity/bank fields should be optional and excluded until a business need and access policy are approved.

### Salary components and structure
- Component list with type, fixed/percentage calculation, taxable flag, active flag.
- Salary structure editor with effective date, basic salary, earning and deduction items.
- Show calculated preview and total earning/deduction.
- Warn about effective-date overlap and missing required component.

### Attendance
- Month selector and employee/department filter.
- Calendar/table grid with clear status values.
- Bulk update with confirmation.
- CSV import: upload → preview → validation summary → commit.
- Display errors and warnings before commit.

### Leave
- List with status/date/type/employee filters.
- Leave request or HR entry form.
- Approval/rejection action and optional comment.
- Balance view by employee and type.

### Payroll period and run
- Create/open payroll period and cutoff.
- Payroll run page displays workflow status and allowed actions.
- Calculation summary: employees, gross, deductions, tax, net totals.
- Employee table with filters and row-level calculation details.
- Review warnings (missing attendance, salary structure, anomalies, negative net).
- Finalization confirmation modal with period, employee count and total net pay.
- Once finalized, show locked/read-only state.

### Payslip
- Print/PDF layout with company logo/name, employee code/name, department/designation, period, earning breakdown, deduction breakdown, tax, gross and net.
- PDF is based on finalized snapshot.

### Reports
- Filters at top; export button gated by permission.
- Summary cards only where meaningful; tables are primary.
- CSV export must respect current filters and permission.

### Users, roles, tax rules, company settings
- Admin-only or explicit permission.
- Permission editor should show a matrix of permission codes grouped by module.
- Tax rule form should show fiscal year, effective dates, version, slab ranges, rate, exemptions and approval/activation status.

## 4. Interaction standards
- Use jQuery AJAX for asynchronous actions only where appropriate.
- Every form: loading state, success feedback, inline validation, error summary.
- Confirm destructive or irreversible actions.
- Never rely on color alone for status; include text labels/icons.
- Tables: responsive, keyboard-accessible, accessible headings and action labels.
- Avoid giant modal forms; use dedicated pages for employee/salary structure/payroll review.
- Maintain consistent BDT formatting and date display; store business dates as ISO/database dates.
