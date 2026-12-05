# Backup and Restore Test

Tested: 2026-12-05 on the local XAMPP stack (MariaDB 10.11.19, Windows).

## Procedure used

1. Dump the live development database with routines and triggers:

   ```powershell
   C:\xampp\mysql\bin\mysqldump.exe --single-transaction --routines --triggers -u root payroll_mvp > payroll_backup.sql
   ```

2. Create an empty scratch database:

   ```sql
   DROP DATABASE IF EXISTS payroll_restore_test;
   CREATE DATABASE payroll_restore_test
     CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```

3. Restore the dump into the scratch database:

   ```powershell
   Get-Content payroll_backup.sql -Raw | C:\xampp\mysql\bin\mysql.exe -u root payroll_restore_test
   ```

4. Compare table counts and critical row counts, then drop the scratch database.

## Result

| Check | Source (`payroll_mvp`) | Restored (`payroll_restore_test`) |
| --- | --- | --- |
| Tables | 25 | 25 |
| `employees` | 4 | 4 |
| `payroll_runs` | 1 | 1 |
| `payroll_items` | 4 | 4 |
| `audit_logs` | 36 | 36 |
| `migrations` | 9 | 9 |
| Dump size | 135,092 bytes | — |

The restored database was then dropped. The restore completed without SQL errors,
and every compared count matched.

## Production procedure

Linux/macOS:

```bash
mysqldump --single-transaction --routines --triggers \
  -u payroll_app -p payroll_mvp | gzip > /backups/payroll_$(date +%F_%H%M).sql.gz
```

Restore into a **new** database first, verify it, and only then cut over:

```bash
gunzip -c /backups/payroll_2026-12-05_0200.sql.gz | mysql -u payroll_app -p payroll_restore_test
```

## Backup set

Keep these together:

- Database dump (schema + data + routines + triggers).
- `.env` file, stored encrypted.
- Application encryption key (`encryption.key`). A database restore without the
  matching key cannot decrypt previously encrypted values.
- Uploaded files under `writable/` if file uploads are enabled in a future phase.

## Retention and restore drills

- Take a dump before every deployment and at least daily in production.
- Store backups encrypted, off-host, with a retention period approved by the
  business.
- Restore at least quarterly into a scratch database and repeat the row-count
  comparison above.
- Record the date, operator, dump size and restore result.
- Never restore over the live database without a second verified backup.
