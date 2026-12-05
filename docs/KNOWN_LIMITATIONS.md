# Known Limitations

These are deliberate MVP boundaries or accepted residual risks. They do not
represent hidden unfinished work; each is recorded so operators and reviewers can
plan around it.

## Payroll and tax

- **No verified Bangladesh tax values are shipped.** The tax rule set seeder
  creates an inactive placeholder with no slabs. Payroll income tax remains zero
  until an authorized reviewer configures and activates rules appropriate to the
  tax year.
- Income tax is separate from `total_deductions`. Reports and payslips display
  both explicitly.
- Payment status supports only `unpaid` and `paid` plus an optional payment date.
  Partial payments, bank/EFT integration and payment batches are not implemented.
- Payroll processing is monthly and single-currency (BDT).
- A payroll period can have only one finalized/published run at a time. The
  reversal flow records a reason but does not automatically create a replacement
  run.
- Salaries are calculated from effective-dated structures and attendance/leave
  snapshots. Complex statutory allowances, gratuity, bonuses and final settlement
  are out of scope.

## Administration

- There is no user and role management screen. Accounts and role assignments are
  provisioned by seeders or direct administrative database work. The sidebar
  marks **Users & Roles** as a later item.
- Company settings expose BDT only, and the display timezone is informational;
  the application timezone comes from deployment configuration.
- The company logo field exists but logo upload is not implemented.
- No two-factor authentication, SSO or password reset email flow.
- No email delivery for payslips; users view or download them from the app.

## Security and operations

- No Content-Security-Policy is enabled. The UI currently relies on inline
  scripts/styles, so a meaningful CSP requires a front-end refactor.
- Backup scheduling and off-host retention are operational responsibilities, not
  app features. The dump/restore procedure has been tested manually.
- No application-level encryption of payroll rows beyond transport and session
  protections; database-at-rest encryption is a hosting responsibility.
- No audit-log export or retention policy UI. The table is append-only and grows
  indefinitely until an operator archives it.
- No built-in reverse-proxy, WAF or DDoS protection.

## Reporting and data

- Reports cover payroll, attendance and leave summaries; there is no custom report
  builder or scheduled report delivery.
- CSV export is the only export format. Excel/PDF report exports are not provided.
- Employee self-service is limited to own payslips and own leave records.
- No document management, performance reviews, recruitment or training modules.

## Browser support

- Current Chromium, Firefox and Safari versions are the target. Legacy Internet
  Explorer is unsupported.
- JavaScript is required for the collapsible navigation, dropdowns, loading
  states and password visibility toggle. Core forms still submit without it, but
  the experience degrades.
