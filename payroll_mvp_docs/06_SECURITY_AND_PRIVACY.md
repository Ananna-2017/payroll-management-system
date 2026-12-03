# Security, Privacy and Sensitive Payroll Controls

Payroll information is highly confidential. Treat security requirements as MVP acceptance criteria, not optional enhancements.


## 1. Authentication
- Use framework-supported session authentication and secure password hashing (PHP `password_hash`/`password_verify` or CI-supported equivalent).
- Enforce login throttling and generic authentication error messages.
- Regenerate session ID after login and privilege changes.
- Configure cookies as Secure (HTTPS), HttpOnly and appropriate SameSite.
- Session timeout and logout invalidation.
- Do not store plaintext passwords or secrets.

## 2. Authorization
- RBAC permissions enforced server-side on every route and action.
- Default-deny sensitive modules.
- Separate employee master-data permissions from salary-data permissions.
- Separate payroll calculate/review/finalize permissions where feasible.
- Employee access (if enabled) must be scoped to the linked employee record.
- Report and export authorization must be enforced independently.
- Avoid exposing salary or tax values in autocomplete, dashboard or API responses to unauthorized users.

## 3. Application protections
- CSRF protection for state-changing requests.
- Validate and normalize input on server-side.
- Escape output to prevent XSS.
- Parameterized queries/query builder to prevent SQL injection.
- Restrict file upload type, size, filename, storage path and access; parse CSV safely.
- Prevent path traversal and unsafe PDF filename construction.
- Rate-limit authentication and sensitive actions.
- Do not expose stack traces, database credentials, session tokens or secrets in logs/UI.
- Use HTTPS in production.
- Keep PHP, CI4 and dependencies patched.

## 4. Payroll integrity
- Use transactions for calculation/finalization and attendance import commit.
- Finalized payroll is immutable through normal UI/API.
- Capture input and rule snapshots for calculation traceability.
- Require confirmation before finalization.
- If correction is needed, create a controlled adjustment/reversal workflow with reason, actor and audit log.
- Detect duplicate period runs and prevent accidental double processing.
- Validate negative or unusually high net salary and require review.
- Restrict tax override and salary editing; record reason and before/after data.

## 5. Audit
- Audit high-risk actions including salary edits, employee changes, tax-rule edits, attendance import, leave approvals, payroll run transitions, report export, role changes and user actions.
- Audit logs must not be editable by ordinary users.
- Capture actor, event, target, timestamp, reason and safe before/after snapshots.
- Avoid logging passwords, authentication tokens, full bank account numbers or unnecessary personal information.
- Define retention and access policy.

## 6. Privacy
- Collect only employee data needed for payroll.
- Avoid national ID and bank details in MVP unless payment/export requirements need them.
- Restrict data access by job role.
- Protect backups and exports; avoid public or guessable download URLs.
- Document data retention, deletion/deactivation and backup handling.

## 7. CSV import safeguards
- Upload into temporary staging/preview; do not write final attendance immediately.
- Validate headers, dates, employee codes, status values, duplicates and row limits.
- Show preview, row-level errors and warnings.
- Commit valid rows only after user confirmation; define whether mixed valid/invalid imports are permitted.
- Audit import summary and actor.

## 8. Security test checklist
- Unauthorized user cannot access direct URL or AJAX endpoint.
- User with employee-edit permission but no salary-view permission cannot see salary fields.
- Employee user cannot access another employee's payslip by changing ID.
- CSRF rejection on unsafe request without token.
- Stored/reflected XSS and SQL injection checks.
- Upload validation and CSV formula injection handling on exports (prefix or neutralize dangerous spreadsheet formula cells).
- Payroll finalized run cannot be edited/deleted.
- Audit log captures sensitive changes and cannot be altered by regular user.
- Session invalidated after logout and role changes.
