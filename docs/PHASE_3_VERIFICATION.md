# Phase 3 Verification Pack — Attendance

**Date verified:** 7 December 2026
**Phase:** 3 — Daily/monthly attendance and CSV import/export
**Status:** Implemented; verification re-run today

## 1. What Phase 3 does (plain language)

> "Phase 3 records who was present, absent, late or on leave each day. HR can
> enter a whole day at once, view a month as a grid, and import or export
> attendance as CSV. The system prevents duplicate records and blocks a bad
> import instead of saving half of it."

## 2. Definition of done

From `payroll_mvp_docs/07_IMPLEMENTATION_ROADMAP.md`:

> **DoD:** duplicate prevention, import tests, permission checks.

| DoD item | Status | Evidence |
| --- | --- | --- |
| Duplicate prevention | Met | Unique `(employee_id, attendance_date)` index plus find-then-update upsert in `AttendanceService` |
| Import tests | Met | `tests/feature/AttendanceCsvTest.php` covers preview errors, blocked commits, create/update, formula neutralisation |
| Permission checks | Met | `attendance.view`, `attendance.update`, `attendance.import` route filters; payroll-officer read-only and employee 403 tests |
| Daily entry | Met | Bulk save in a transaction; blank statuses skipped; minutes and remarks validated |
| Monthly grid | Met | Per-day statuses, recorded/missing counts, elapsed-day-aware missing checks |
| CSV export | Met | Month export with filters, UTF-8 BOM and spreadsheet-formula neutralisation |
| Audit logging | Met | `attendance.saved`, `attendance.imported`, `attendance.exported` |

## 3. Test evidence (re-run 7 Dec 2026)

Command:

```bash
php vendor/bin/phpunit --no-coverage tests/feature/AttendanceTest.php tests/feature/AttendanceCsvTest.php
```

Result:

```text
OK (15 tests, 102 assertions)
Time: 00:51.386
```

At the end of Phase 3 the full suite was **75 tests, 394 assertions — OK**.

## 4. Where the code is

| Responsibility | File |
| --- | --- |
| Attendance record model, status constants, date lookups | `app/Models/AttendanceRecordModel.php` |
| Daily/monthly logic, bulk save, audit | `app/Services/Attendance/AttendanceService.php` |
| CSV preview, validation, commit, export safety | `app/Services/Attendance/AttendanceCsvService.php` |
| Thin controller and routes | `app/Controllers/Attendance/AttendanceController.php` |
| Screens | `app/Views/attendance/index.php`, `app/Views/attendance/import.php` |
| Table and unique index | `app/Database/Migrations/2026-11-27-000005_CreateAttendanceTables.php` |
| Tests | `tests/feature/AttendanceTest.php`, `tests/feature/AttendanceCsvTest.php` |

Routes (from `php spark routes`):

| Method | URL | Permission |
| --- | --- | --- |
| GET | `attendance` | `attendance.view` |
| POST | `attendance/save` | `attendance.update` |
| GET | `attendance/export` | `attendance.view` |
| GET | `attendance/import` | `attendance.import` |
| POST | `attendance/import/preview` | `attendance.import` |
| POST | `attendance/import/commit` | `attendance.import` |

## 5. How the duplicate prevention works

1. The database has a unique index on `(employee_id, attendance_date)`.
2. The service first looks for an existing row for that employee and date.
3. If it exists, it updates it; otherwise it inserts a new row.
4. The whole day is saved in one transaction, so a failure rolls back all rows.

This is the answer to the most likely question: "What happens if I save the
same day twice?" There is still exactly one row per employee per day.

## 6. How the CSV import works

1. Upload is parsed in memory (BOM and `sep=` handled).
2. Headers are checked; required columns must exist.
3. Each row is validated: employee code, date, status, minutes late, remarks.
4. Duplicate employee/date rows inside the same file are flagged.
5. A preview shows create, update or error for each row.
6. Commit is all-or-nothing: any error blocks the whole import.
7. Export uses UTF-8 BOM for Excel and neutralises leading `=`, `+`, `-`, `@`
   to prevent spreadsheet formula injection.

## 7. Five-minute demo script

Use `http://localhost/partha/public/`.

1. **Log in as HR** (`hr` / `Hr@12345678`).
2. Open **Attendance** (`/attendance`). Pick today. Set one employee to *Late*
   with minutes and a remark, leave others blank, save.
3. Reload the page. *"The row persists and no duplicate was created."*
4. Switch to the **Monthly** tab. Show statuses, recorded/missing counts.
5. Open **Attendance import** (`/attendance/import`). Upload a CSV containing
   one invalid employee code. *"Preview shows the error and commit is blocked."*
6. Fix the row and commit. *"Valid rows insert; existing rows update."*
7. Open **Export** (`/attendance/export?month=YYYY-MM`). *"CSV downloads with a
   safe filename and formula-neutralised cells."*
8. **Log in as payroll** (`payroll` / `Payroll@123456`). Attendance is
   read-only; the import page returns 403. *"Permissions are enforced on the
   server."*
9. **Log in as employee** (`employee` / `Employee@123456`). `/attendance`
   returns 403.

## 8. Report-ready paragraph (adapt, do not copy blindly)

> Attendance is recorded per employee and calendar date. A unique database index
> combined with a find-then-update service prevents duplicate rows when the same
> day is saved repeatedly. Daily entry is transactional, so a validation failure
> does not leave a partially saved day. The monthly grid reports recorded and
> missing days, counting only elapsed dates. CSV import validates the file before
> any write and commits atomically; export applies UTF-8 BOM and formula
> neutralisation to protect spreadsheet users. All saves, imports and exports are
> written to the append-only audit log.

## 9. Likely professor questions

| Question | Short answer |
| --- | --- |
| How do you stop duplicate attendance? | Unique `(employee_id, attendance_date)` index plus find-then-update logic in one transaction. |
| What if one CSV row is wrong? | The preview flags it and the commit is blocked; nothing is partially imported. |
| Why validate on the server if the form also validates? | Browser checks can be bypassed; the server is authoritative. |
| How are missing days counted? | Only elapsed days up to today; future months show zero missing. Weekends/holidays are recorded explicitly. |
| Why the BOM and formula neutralisation? | BOM keeps Excel UTF-8 correct; neutralising `= + - @` prevents CSV formula injection. |
| Who can edit attendance? | Roles with `attendance.update`; payroll officer is read-only, employee role gets 403. |
| Is attendance history deleted? | No. Rows are updated by permission; payroll later copies what it needs into a snapshot. |

## 10. New skills to claim

- Transactional bulk updates and upsert patterns.
- Database-level uniqueness plus service-level duplicate prevention.
- CSV parsing, header aliasing, row-level validation and atomic commit.
- CSV formula-injection defence and UTF-8 BOM handling.
- Permission-tier design (view / update / import).
- Writing audit events for data changes and exports.
