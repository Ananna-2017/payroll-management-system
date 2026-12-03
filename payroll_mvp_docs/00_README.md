# Payroll Management Software MVP — Development Documentation Pack

This documentation pack is a development blueprint for a single-company, responsive payroll web application targeting small businesses (initially 10–50 employees) in Bangladesh.

## Technology stack
- PHP 8.3+ (prefer PHP 8.3)
- CodeIgniter 4 (recommended framework for this MVP)
- MySQL 8.0+
- Bootstrap 5.3
- jQuery 3.x
- AJAX for interactive forms and tables
- Server-side PDF generation for payslips (select and document a maintained library before implementation)
- CSV import/export for attendance and reports

## Documents
1. `01_PRODUCT_REQUIREMENTS.md` — scope, features, roles, workflows, acceptance criteria
2. `02_ARCHITECTURE.md` — application architecture, conventions, module boundaries
3. `03_DATABASE_DESIGN.md` — proposed relational model and constraints
4. `04_API_AND_ROUTES.md` — route map and request/response conventions
5. `05_UI_UX_SPEC.md` — screens, navigation, form and dashboard requirements
6. `06_SECURITY_AND_PRIVACY.md` — security baseline, sensitive payroll controls, audit requirements
7. `07_IMPLEMENTATION_ROADMAP.md` — incremental build plan and Definition of Done
8. `08_ANTIGRAVITY_MASTER_PROMPT.md` — ready-to-use project prompt for Antigravity


## Product boundary
MVP includes employee profiles, salary components, attendance, leave, monthly payroll, Bangladesh tax configuration/calculation, payslips, reports, role-based access, and audit logs. Post-MVP features are explicitly excluded unless requested.


## Important implementation notes
- Do not hard-code tax slabs, fiscal year rules, or allowance exemptions. Store versioned, effective-dated rules and require authorized configuration/review.
- Payroll runs must be reproducible and locked once finalized. Corrections should be handled by a documented reversal/re-run or adjustment process, never by silently editing finalized payroll.
- Employee and payroll records must use soft deletion or status-based deactivation where historical records must remain intact.
- The supplied ER diagram is a conceptual reference. Use the database design document as the refined MVP schema; do not copy the diagram literally.
