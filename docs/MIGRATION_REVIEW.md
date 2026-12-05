# Database Migration Review

Reviewed: 2026-12-05

## Current state

`php spark migrate:status` reports all nine application migrations applied:

| Version | Migration | Batch |
| --- | --- | --- |
| 2026-11-25-000001 | `CreateRbacTables` | 1 |
| 2026-11-25-000002 | `CreateCompanySettingsAndAuditLogs` | 1 |
| 2026-11-25-000003 | `CreateReferenceAndEmployeeTables` | 1 |
| 2026-11-27-000004 | `CreateSalaryStructureTables` | 1 |
| 2026-11-27-000005 | `CreateAttendanceTables` | 1 |
| 2026-12-02-000006 | `CreateLeaveTables` | 2 |
| 2026-12-02-000007 | `CreatePayrollTables` | 3 |
| 2026-12-02-000008 | `CreateTaxRuleTables` | 4 |
| 2026-12-04-000009 | `AddTaxSnapshotsAndOverrides` | 5 |

## Review findings

- All migrations are additive for an existing installation. No migration
  rewrites or deletes business rows during `up()`.
- Foreign keys use explicit cascade rules. Employee history is preserved by
  `employment_status` and `exit_date`; payroll snapshots store employee, salary
  and tax data independently of current master data.
- Monetary columns use `DECIMAL`, never floating point.
- Unique constraints protect employee codes, usernames, role permissions,
  payroll period/run numbers, attendance dates and salary structure items.
- The only `dropColumn()` call is in the `down()` method of
  `AddTaxSnapshotsAndOverrides`. It removes the four Phase 6 tax snapshot/override
  columns and their foreign key. Rolling it back destroys tax override metadata,
  so prefer restoring the pre-migration backup instead.
- The earlier `down()` methods drop their tables. These are development/reset
  aids, not production rollback procedures.
- `payroll_items` stores immutable calculation snapshots. Reversing a payroll run
  changes run status and records an audit event; it does not mutate snapshot
  amounts.
- The tax tables intentionally start with an inactive, slab-free placeholder.
  No legal Bangladesh tax values are shipped.

## Deployment guidance

1. Take and verify a full backup first (`docs/BACKUP_AND_RESTORE.md`).
2. Run `php spark migrate` with a deploy user that has the required DDL rights.
3. Confirm `php spark migrate:status` shows no pending migration.
4. Run only the seeders appropriate to the environment. Never run `DemoSeeder`
   in production.
5. Smoke-test login, permissions, payroll lists and one report.
6. For rollback, restore the verified backup and redeploy the previous release.
   Use `migrate:rollback` only when the specific `down()` has been reviewed
   against live data.

## Restore verification

A full dump/restore drill was completed on 2026-12-05. Table count, employee,
payroll-run, payroll-item, audit-log and migration counts all matched the source
database. See `docs/BACKUP_AND_RESTORE.md` for commands and results.
