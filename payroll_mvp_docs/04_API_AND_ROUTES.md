# Route and AJAX/API Blueprint

Use CodeIgniter 4 routes grouped by module. Route names below are suggestions; maintain consistent naming and use controller filters for authentication and permission checks.


## Web routes
### Auth
- `GET /login`
- `POST /login`
- `POST /logout`
- `GET /profile`

### Dashboard
- `GET /dashboard`

### Employees
- `GET /employees`
- `GET /employees/create`
- `POST /employees`
- `GET /employees/{id}`
- `GET /employees/{id}/edit`
- `POST /employees/{id}/update`
- `POST /employees/{id}/deactivate`

### Reference data
- `GET/POST /departments`
- `GET/POST /designations`
- `GET/POST /salary-components`
- `GET/POST /leave-types`

### Salary structure
- `GET /employees/{id}/salary-structures`
- `GET/POST /employees/{id}/salary-structures/create`
- `POST /salary-structures/{id}/activate`

### Attendance
- `GET /attendance`
- `POST /attendance/save`
- `GET /attendance/import`
- `POST /attendance/import/preview`
- `POST /attendance/import/commit`
- `GET /attendance/export`

### Leave
- `GET /leave`
- `GET/POST /leave/create`
- `POST /leave/{id}/approve`
- `POST /leave/{id}/reject`
- `POST /leave/{id}/cancel`
- `GET /leave/balances`

### Payroll
- `GET /payroll/periods`
- `POST /payroll/periods`
- `GET /payroll/runs`
- `POST /payroll/runs/create`
- `GET /payroll/runs/{id}`
- `POST /payroll/runs/{id}/calculate`
- `POST /payroll/runs/{id}/mark-reviewed`
- `POST /payroll/runs/{id}/finalize`
- `POST /payroll/runs/{id}/publish`
- `POST /payroll/runs/{id}/reverse` (permission + reason; only if reversal policy implemented)

### Tax settings
- `GET /tax/rule-sets`
- `POST /tax/rule-sets`
- `GET /tax/rule-sets/{id}`
- `POST /tax/rule-sets/{id}/activate`
- `POST /tax/rule-sets/{id}/archive`

### Payslips
- `GET /payroll/items/{id}/payslip`
- `GET /payroll/items/{id}/payslip/download`

### Reports
- `GET /reports/payroll-summary`
- `GET /reports/salary-register`
- `GET /reports/department-cost`
- `GET /reports/tax-summary`
- `GET /reports/attendance-summary`
- `GET /reports/leave-summary`
- `GET /reports/payment-status`
- `GET /reports/export/csv`

### Administration
- `GET/POST /users`
- `GET/POST /roles`
- `POST /roles/{id}/permissions`
- `GET /audit-logs`
- `GET/POST /company-settings`

## AJAX endpoints (examples)
- `GET /ajax/employees/search?q=` — permission-filtered employee lookup
- `GET /ajax/departments/{id}/employees`
- `GET /ajax/attendance/month?month=YYYY-MM`
- `POST /ajax/attendance/bulk-save`
- `POST /ajax/leave/validate-dates`
- `GET /ajax/payroll/runs/{id}/summary`
- `GET /ajax/payroll/runs/{id}/items?page=1`
- `POST /ajax/payroll/runs/{id}/calculate-preview`

## Response conventions
For JSON endpoints use a consistent envelope:
```json
{
  "success": true,
  "message": "Operation completed.",
  "data": {},
  "errors": {}
}
```
- Return appropriate HTTP status codes (200, 201, 400, 401, 403, 404, 409, 422, 500).
- Do not expose exception details or SQL errors.
- Use CSRF tokens for state-changing requests.
- Validate all fields server-side; use explicit allowed fields for mass assignment.
- AJAX calls must handle validation, network failure, session timeout and loading states.
