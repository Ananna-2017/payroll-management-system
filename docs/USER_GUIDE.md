# User Guide

This guide covers the payroll MVP for a single small business. The interface is
responsive and works on desktop, tablet and mobile browsers.

## 1. Signing in

Open the application URL and sign in with your username or email and password.
The login form throttles repeated failures; wait a minute before retrying.

Demo development accounts (created by `DatabaseSeeder`; never use these
passwords in production):

| Role | Username | Password |
| --- | --- | --- |
| Administrator | `admin` | `Admin@123456` |
| HR manager | `hr` | `Hr@12345678` |
| Payroll officer | `payroll` | `Payroll@123456` |
| Employee self-service | `employee` | `Employee@123456` |

The `employee` account is created only by the optional `DemoSeeder` and is
linked to `DEMO-001`.

## 2. Roles at a glance

- **Super administrator** — full access, including company settings and audit
  logs.
- **HR manager** — employees, reference data, attendance, leave and payroll
  preparation. Can view/download payslips and reports, but cannot finalize or
  reverse payroll.
- **Payroll officer** — payroll calculation, review, finalization, publishing,
  payslips, reports and payment status. Cannot manage employees or settings.
- **Employee** — self-service view of their own finalized payslips and PDFs, plus
  their own leave records.

If a page is not permitted, the application shows a 403 page. URL guessing does
not bypass the server-side permission checks.

## 3. Master data

### Employees

Create and edit employees from **Employees**. Each employee has a unique code,
department, designation, joining date and employment status. Deactivating an
employee preserves history; employees are not hard-deleted.

### Departments, designations and salary components

Reference data lives under the People and Payroll navigation groups. Salary
components can be earnings or deductions, fixed or percentage based, and may be
taxable. Inactive items remain available for historical records.

## 4. Salary structures

Open an employee and create an effective-dated salary structure. A structure
contains the basic salary and component amounts. Activating a new structure
supersedes the previous one while keeping history.

Payroll uses the structure in force for the payroll period. Employees without an
effective structure are excluded and shown as review warnings.

## 5. Attendance

Use **Attendance** to record daily status (present, absent, late, half day,
holiday, weekly off, leave) for active employees. Records are unique per employee
and date.

CSV import supports preview and commit with row-level validation. The export
produces a safe CSV. Approved leave creates/updates attendance projections where
applicable.

## 6. Leave

Create leave requests from **Leave**, then approve or reject them from the review
screen. Balances are derived from approved leave and leave types. Pending or
approved requests can be cancelled according to workflow rules.

## 7. Payroll

1. Create a payroll period (**Payroll → Payroll periods**).
2. Create a run for the period.
3. Calculate the run. Review warnings such as missing salary structures or
   attendance gaps.
4. Mark the run reviewed.
5. Confirm totals and finalize. Finalization locks the run and closes the period.
6. Publish if required by your process.
7. Record payment status on each finalized item (unpaid/paid and optional date).

Finalized and published runs are immutable. To correct a run, use the reversal
flow with a reason and create a new run; snapshot amounts are never edited in
place.

## 8. Income tax

Income tax is separate from other deductions. Tax is calculated from the active,
effective-dated rule set. The application ships **no legal Bangladesh tax
values**: the seeded rule set is a placeholder with no slabs and is not active.
An authorized reviewer must configure and activate real rules before payroll tax
is meaningful.

A payroll item tax override requires a reason and is audited.

## 9. Payslips

Open **Payslips** to search finalized payroll snapshots. Each payslip shows
earnings, deductions, income tax, net pay, payment status and a reconciliation
check against the stored snapshot.

- **View** opens a print-friendly page suitable for browser printing.
- **PDF** downloads a server-generated PDF and writes a download audit event.

Draft, calculated, reviewed and reversed runs never appear. Employee accounts
only see their own linked employee records.

## 10. Reports

**Reports** provides:

- Payroll summary
- Salary register
- Department cost
- Earnings and deductions
- Tax summary
- Payment status
- Attendance summary
- Leave summary

Filter by payroll run, month, employee or department where supported. The
reconciliation panel compares report totals with the payroll snapshot. CSV
exports are UTF-8, neutralise spreadsheet formulas, and are audited.

## 11. Administration

### Company settings

Set the company name, address, phone, email, currency (BDT), display timezone and
payroll day policy. These values appear on payslips and PDFs. Every change is
audited.

### Audit logs

The audit log is read-only and records sign-ins, payroll actions, tax overrides,
export/download events and settings changes. Filter by event, target, user, date
or free text. Snapshot values are displayed with HTML escaping.

## 12. Demo data

To populate a development database with sample departments, employees, salary
structures, attendance and one finalized payroll run:

```bash
php spark db:seed DemoSeeder
```

This command refuses to run in production. It is idempotent by stable codes and
does not modify existing records beyond creating missing ones.

## 13. Everyday troubleshooting

- **403 page** — your role lacks the required permission. Ask an administrator.
- **No payslips** — the run may still be draft/calculated/reviewed. Only
  finalized or published runs produce payslips.
- **Employee missing from payroll** — check the joining/exit dates, employment
  status and active salary structure.
- **Tax is zero** — confirm a reviewed tax rule set is active for the period.
- **CSV rejected** — check headers, date format, employee codes and row limits on
  the import preview.
- **PDF does not download** — your role may lack `payslip.download`; own-record
  scoping still applies.
