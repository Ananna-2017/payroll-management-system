# Implementation Roadmap and Definition of Done

Build vertically in small, verifiable stages. Antigravity should not generate the entire application in one uncontrolled pass.


## Phase 0 — Repository foundation
- Create Git repository and initial commit.
- Configure CI4, environment, database, migrations, base layout, Bootstrap, jQuery.
- Add coding conventions, README, `.env.example`, and safe error handling.
- Implement authentication, session security and permission middleware/filter.

**DoD:** app boots locally, migration and seed work, login/logout work, test suite runs.

## Phase 1 — Reference data and employee management
- Departments, designations, employee CRUD, search, status and detail page.
- Seed minimal roles and permissions.
- Add audit logging for employee create/update/deactivate.

**DoD:** validation, unique employee code, permissions and audit tests pass.

## Phase 2 — Salary structures
- Salary components and effective-dated employee salary structures.
- Fixed and percentage items; taxable flag; calculation preview.
- Prevent effective-date overlap.

**DoD:** salary structure history preserved; component totals tested.

## Phase 3 — Attendance
- Daily/monthly attendance UI and bulk update.
- CSV import preview, validation and commit; CSV export.
- Missing attendance checks.

**DoD:** duplicate prevention, import tests, permission checks.

## Phase 4 — Leave
- Leave types, records, approval/rejection, optional balances.
- Integration with attendance and unpaid leave calculations.

**DoD:** approval workflow and no double-counting tests.

## Phase 5 — Payroll engine
- Payroll periods, payroll runs, payroll items and item lines.
- Salary component calculation, attendance deduction and proration policy.
- Review warnings and finalize flow.
- Store calculation snapshots and lock finalized runs.

**DoD:** comprehensive unit tests and payroll workflow feature tests. Do not proceed to PDF/report polish until calculation correctness is reviewed.

## Phase 6 — Bangladesh tax rules
- Tax rule set/version, slabs, exemption/rebate configuration and tax service.
- UI for authorized tax configuration.
- Tax breakdown and rule-version snapshot.

**DoD:** rules reviewed by qualified person; threshold/boundary tests; no hard-coded tax values.

## Phase 7 — Payslips and reports
- PDF payslips from finalized payroll snapshot.
- Salary register, payroll summary, department costs, tax and payment status.
- CSV exports and export security.

**DoD:** PDF and exports reconcile to payroll totals; permission and formula injection tests.

## Phase 8 — Hardening and release
- Complete security checklist, error handling, accessibility and responsive QA.
- Backup/restore test, production deployment guide, database migration review.
- Demo seed data, user guide and known limitations.

**DoD:** no critical/high unresolved security defects; successful restore test; payroll reconciliation approved.

## Antigravity working rules
- Read all documentation before coding.
- Inspect the existing repository before changing files; preserve existing working code.
- If repository is empty, initialize clean CI4 project.
- Implement only one phase at a time and stop for review at phase gates.
- Before editing, outline affected files and migration changes.
- Never invent legal tax rules. Use placeholder configuration until verified.
- Run tests and lint after each phase; report actual command results.
- Keep changes small and reviewable; commit at phase completion with descriptive messages.
- Do not claim a feature is complete unless code, tests and UI are implemented and verified.

## Suggested phase commit messages
- `chore: initialize payroll application foundation`
- `feat: add employee and reference data management`
- `feat: implement salary structures`
- `feat: implement attendance tracking and csv import`
- `feat: implement leave workflow`
- `feat: implement payroll calculation and finalization`
- `feat: add configurable Bangladesh tax rules`
- `feat: generate payslips and payroll reports`
- `fix: harden security and release readiness`
