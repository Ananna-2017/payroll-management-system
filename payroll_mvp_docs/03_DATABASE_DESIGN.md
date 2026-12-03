# Proposed Database Design (MVP)

This is a refined MVP schema based on the supplied ER diagram and scope. It separates salary structure history from finalized payroll snapshots and supports roles/permissions. Names and fields can be adjusted during implementation, but preserve the constraints and relationships.


## Conventions
- InnoDB; utf8mb4.
- Monetary fields use `DECIMAL(12,2)` (or wider where needed), never floating-point.
- Use `created_at`, `updated_at`; add `deleted_at` only where soft deletion is appropriate.
- IDs are `BIGINT UNSIGNED` auto-increment.
- Keep historical employee data; use `employment_status` and/or `is_active` rather than hard deletion.

## Tables

### `users`
- `id` PK
- `employee_id` nullable FK employees.id (for employee-linked login)
- `username` unique
- `email` unique
- `password_hash`
- `is_active`
- `last_login_at` nullable
- timestamps

### `roles`
- `id` PK
- `name` unique (super_admin, hr_manager, payroll_officer, employee)
- `description`

### `permissions`
- `id` PK
- `code` unique (e.g. `payroll.finalize`)
- `description`

### `role_permissions`
- `role_id` FK roles
- `permission_id` FK permissions
- composite unique/PK (`role_id`, `permission_id`)

### `user_roles`
- `user_id` FK users
- `role_id` FK roles
- composite PK

### `departments`
- `id` PK
- `department_code` unique nullable
- `department_name`
- `is_active`
- timestamps

### `designations`
- `id` PK
- `designation_name`
- `is_active`
- timestamps

### `employees`
- `id` PK
- `employee_code` unique
- `first_name`, `last_name`, `full_name` (choose one consistent strategy; avoid storing redundant full_name if derivable)
- `email`, `phone`, `address` nullable
- `department_id` FK departments nullable
- `designation_id` FK designations nullable
- `joining_date`
- `employment_status` (active, inactive, resigned, terminated, etc.; define allowed values)
- `exit_date` nullable
- `created_at`, `updated_at`

### `salary_components`
- `id` PK
- `component_code` unique
- `component_name`
- `component_type` (`earning` or `deduction`)
- `calculation_type` (`fixed` or `percentage`)
- `taxable` boolean
- `is_recurring` boolean
- `is_active`
- `display_order`

### `employee_salary_structures`
- `id` PK
- `employee_id` FK employees
- `effective_from`, `effective_to` nullable
- `basic_salary` DECIMAL(12,2)
- `status` (`draft`, `active`, `superseded`)
- `created_by` FK users
- timestamps
- Constraint/application validation: no overlapping active effective ranges per employee.

### `employee_salary_structure_items`
- `id` PK
- `salary_structure_id` FK employee_salary_structures
- `salary_component_id` FK salary_components
- `amount` DECIMAL(12,2) nullable
- `percentage` DECIMAL(7,4) nullable
- `calculation_base` nullable (e.g. basic salary, gross; explicitly validate supported bases)
- `taxable_override` nullable
- unique (`salary_structure_id`, `salary_component_id`)

### `attendance_records`
- `id` PK
- `employee_id` FK employees
- `attendance_date`
- `status` (present, absent, late, half_day, holiday, weekly_off, leave; configurable reference list if needed)
- `minutes_late` nullable
- `remarks` nullable
- `source` (manual, csv_import)
- `created_by` FK users nullable
- timestamps
- unique (`employee_id`, `attendance_date`)

### `leave_types`
- `id` PK
- `name`
- `is_paid`
- `annual_entitlement_days` nullable
- `is_active`

### `leave_records`
- `id` PK
- `employee_id` FK employees
- `leave_type_id` FK leave_types
- `start_date`, `end_date`
- `days_requested` DECIMAL(5,2)
- `status` (pending, approved, rejected, cancelled)
- `reason` nullable
- `reviewed_by` FK users nullable
- `reviewed_at` nullable
- timestamps

### `leave_balances` (optional if balance is computed; choose and document one approach)
- `id` PK
- `employee_id` FK employees
- `leave_type_id` FK leave_types
- `leave_year`
- `opening_balance`, `earned_days`, `used_days`, `adjustment_days`, `closing_balance`
- unique (`employee_id`, `leave_type_id`, `leave_year`)

### `payroll_periods`
- `id` PK
- `period_code` unique (e.g. 2026-11)
- `period_start`, `period_end`, `attendance_cutoff_date`
- `status` (open, closed)
- `created_by` FK users
- timestamps

### `payroll_runs`
- `id` PK
- `payroll_period_id` FK payroll_periods
- `run_number` (allow additional adjustment run if policy supports it)
- `run_type` (regular, adjustment)
- `status` (draft, calculated, reviewed, finalized, published, reversed)
- `calculated_at`, `reviewed_by`, `reviewed_at`, `finalized_by`, `finalized_at`
- `tax_rule_set_id` FK tax_rule_sets nullable
- `notes` nullable
- unique (`payroll_period_id`, `run_number`)

### `payroll_items`
- `id` PK
- `payroll_run_id` FK payroll_runs
- `employee_id` FK employees
- `salary_structure_id` nullable FK employee_salary_structures
- `attendance_days`, `paid_days`, `unpaid_days` DECIMAL(6,2)
- `basic_salary_snapshot` DECIMAL(12,2)
- `gross_earnings` DECIMAL(12,2)
- `total_deductions` DECIMAL(12,2)
- `income_tax` DECIMAL(12,2)
- `net_salary` DECIMAL(12,2)
- `payment_status` (unpaid, pending, paid, failed; manual MVP)
- `payment_date` nullable
- unique (`payroll_run_id`, `employee_id`)

### `payroll_item_lines`
- `id` PK
- `payroll_item_id` FK payroll_items
- `line_type` (earning, deduction, tax, attendance_deduction, adjustment)
- `component_code_snapshot`, `component_name_snapshot`
- `amount` DECIMAL(12,2)
- `taxable_snapshot` boolean
- `calculation_details` JSON nullable (explain formula and inputs; avoid secrets)

### `tax_rule_sets`
- `id` PK
- `country_code` (BD)
- `tax_year` / fiscal-year label
- `effective_from`, `effective_to`
- `version_label`
- `status` (draft, active, archived)
- `approved_by` FK users nullable
- timestamps

### `tax_slabs`
- `id` PK
- `tax_rule_set_id` FK tax_rule_sets
- `lower_limit` DECIMAL(12,2)
- `upper_limit` DECIMAL(12,2) nullable (null = no upper bound)
- `rate_percent` DECIMAL(7,4)
- `display_order`

### `tax_exemptions` (configurable rule records; define rule engine scope carefully)
- `id` PK
- `tax_rule_set_id` FK tax_rule_sets
- `rule_code`, `description`
- `rule_type` (exemption, rebate, threshold, cap; constrain supported MVP types)
- `amount` DECIMAL(12,2) nullable
- `percentage` DECIMAL(7,4) nullable
- `limit_amount` DECIMAL(12,2) nullable
- `rule_config` JSON nullable

### `company_settings`
- `id` PK (single row for single-tenant MVP)
- `company_name`, `address`, `phone`, `email`, `logo_path`
- `currency_code` default BDT
- `timezone` default Asia/Dhaka
- `payroll_day_policy` / related settings (avoid unstructured JSON where fields are important)
- timestamps

### `audit_logs`
- `id` PK
- `user_id` FK users nullable
- `event_code`, `target_type`, `target_id` nullable
- `description`
- `before_data` JSON nullable
- `after_data` JSON nullable
- `reason` nullable
- `ip_address` nullable (retention and privacy policy required)
- `created_at`
- append-only access policy

## Relationship summary
- Department 1—N Employees
- Designation 1—N Employees
- Employee 1—N Salary Structures; structure 1—N component items
- Employee 1—N Attendance Records
- Employee 1—N Leave Records
- Payroll Period 1—N Payroll Runs; Payroll Run 1—N Payroll Items; Payroll Item 1—N Lines
- User N—M Roles; Role N—M Permissions
- Tax Rule Set 1—N Tax Slabs and configurable exemptions

## Key integrity and workflow constraints
- Employee code unique.
- Attendance employee/date unique.
- Payroll employee/run unique.
- No overlapping effective salary structures for one employee.
- Only approved tax rule sets may be selected for a finalized payroll.
- Finalized payroll rows and lines must not be updated or deleted through normal application operations.
- Payroll calculations must store snapshots of values, component labels, tax settings and calculation details.
- Foreign keys should restrict destructive deletes for referenced history.

## ER diagram guidance
The provided diagram is a useful conceptual starting point. Recommended changes for MVP: replace one Admin table with users/roles/permissions; separate salary structure history from payroll snapshots; add payroll periods and payroll runs; use component tables for configurable earnings/deductions; version tax rules; and add audit logs. Payslip should be generated from payroll items and their snapshot lines rather than be a separate source of payroll truth. Leave balances can be derived or stored, but choose one strategy and test it.
