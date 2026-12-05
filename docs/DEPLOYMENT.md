# Deployment Guide

Production deployment for the Payroll MVP. All eight delivery phases are
implemented; this guide covers infrastructure, authentication, migrations,
release checks and operational recovery.

## 1. Server requirements

- PHP 8.3+ with `intl`, `mbstring`, `mysqli`, `openssl`, `json`, `fileinfo`
- MySQL 8+ (MariaDB 10.4+ also works)
- Composer 2.x
- Web server (Apache 2.4+ or Nginx) with the document root on `public/`
- HTTPS certificate

Do **not** expose `app/`, `writable/`, `vendor/` or `.env` over HTTP. Only
`public/` is web-accessible.

## 2. Build the release

```bash
composer install --no-dev --optimize-autoloader
```

Exclude from the artifact:

- `.env` (create it on the server)
- `writable/` contents (keep the directory structure and `.gitkeep` files)
- `build/`, `tests/`, `payroll_mvp_docs/` (optional)

## 3. Production `.env`

```dotenv
CI_ENVIRONMENT = production

app.baseURL = 'https://payroll.example.com/'
app.indexPage = ''
app.appTimezone = 'Asia/Dhaka'
app.forceGlobalSecureRequests = true

database.default.hostname = 127.0.0.1
database.default.database = payroll_mvp
database.default.username = payroll_app
database.default.password = '...'
database.default.DBDriver = MySQLi
database.default.port = 3306
database.default.charset = utf8mb4
database.default.DBCollat = utf8mb4_unicode_ci

encryption.key = hex2bin:<64 hex characters>

cookie.secure = true
cookie.samesite = Lax

logger.threshold = 3
```

Generate the encryption key:

```bash
php -r "echo 'hex2bin:' . bin2hex(random_bytes(32)) . PHP_EOL;"
```

Rotating `encryption.key` makes previously encrypted values unreadable.
Back it up with the database.

Set file permissions so the web server can write only to `writable/`:

```bash
chown -R www-data:www-data writable
find writable -type d -exec chmod 775 {} \;
find writable -type f -exec chmod 664 {} \;
```

Database user should have only the privileges the app needs (`SELECT`,
`INSERT`, `UPDATE`, `DELETE`, plus DDL for migrations run by a deploy user).

## 4. Web server

### Apache

```apache
<VirtualHost *:443>
    ServerName payroll.example.com
    DocumentRoot /var/www/payroll/public

    <Directory /var/www/payroll/public>
        AllowOverride All
        Require all granted
    </Directory>

    ErrorLog  ${APACHE_LOG_DIR}/payroll-error.log
    CustomLog ${APACHE_LOG_DIR}/payroll-access.log combined
</VirtualHost>
```

Ensure `mod_rewrite` is enabled. The shipped `public/.htaccess` handles clean
URLs; `app.indexPage` must be empty.

### Nginx + PHP-FPM

```nginx
server {
    listen 443 ssl http2;
    server_name payroll.example.com;
    root /var/www/payroll/public;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php$is_args$args;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    }

    location ~* /\.(?!well-known) { deny all; }
}
```

## 5. Migration and first administrator

```bash
php spark migrate
SEED_ADMIN_PASSWORD='<strong-unique-password>' php spark db:seed DatabaseSeeder
```

In `production` the seeder:

- creates only the `admin` account (demo users are skipped),
- refuses to create the administrator when `SEED_ADMIN_PASSWORD` is unset,
- never resets an existing user's password.

Sign in, change the password, then remove `SEED_ADMIN_PASSWORD` from the
environment.

Verify status before and after:

```bash
php spark migrate:status
```

## 6. Post-deployment checks

- `https://payroll.example.com/login` loads over HTTPS with no mixed content.
- Signing in issues a session cookie marked `Secure` and `HttpOnly`. The app
  derives `Secure` automatically when `app.baseURL` starts with `https://`; the
  explicit `cookie.secure = true` above is still recommended.
- Response headers include `X-Frame-Options`, `X-Content-Type-Options`,
  `Referrer-Policy`, `Permissions-Policy` and `Cross-Origin-Opener-Policy`.
- A wrong password shows the generic error; repeated failures trigger the
  throttle.
- `GET /dashboard` without a session redirects to `/login`.
- A 403 page appears for a route the signed-in role cannot access.
- `writable/logs/` receives application logs; no PHP warnings are emitted.
- `writable/` is not reachable from the browser.
- Company settings save successfully and appear in the audit log.
- The audit log opens for `super_admin` and is denied to other roles.
- A finalized payroll item produces a PDF payslip and a CSV report.
- `php spark migrate:status` shows no pending migration.

## 7. Backups and restore

Take a database dump before every deploy and on a schedule:

```bash
mysqldump --single-transaction --routines --triggers \
  -u payroll_app -p payroll_mvp \
  | gzip > /backups/payroll_$(date +%F_%H%M).sql.gz
```

Store backups encrypted, off-host, and test restores regularly:

```bash
gunzip -c /backups/payroll_2026-12-03_0200.sql.gz | mysql -u payroll_app -p payroll_mvp
```

Back up `.env` and the encryption key separately; a database restore without
the matching key cannot decrypt encrypted values. The tested dump/restore
procedure and results are in `docs/BACKUP_AND_RESTORE.md`.

## 8. Deploying later phases

1. Put the app in maintenance mode or take a load balancer out of rotation.
2. Take a database backup.
3. Deploy code, then run `composer install --no-dev --optimize-autoloader`.
4. Run `php spark migrate`. Migrations are additive; each has a `down()` for
   emergency rollback.
5. Run only the new seeders required by the phase (never re-run demo data in
   production).
6. Smoke-test login, the changed module, and permissions for each role.
7. Clear stale cache/session files if configuration changed:
   `php spark cache:clear`.

**Rollback:** restore the backup and redeploy the previous release. Prefer
`php spark migrate:rollback -b 1` only when the migration's `down()` is
verified safe against live data.

## 9. Logging and monitoring

- Application logs: `writable/logs/log-YYYY-MM-DD.log`
- PHP/server logs: Apache/Nginx error logs and PHP-FPM log
- Audit trail: `audit_logs` table (append-only; reviewed in Phase 8 UI)
- Alert on repeated `auth.login` failures and on 5xx responses.

Never log passwords, session IDs, CSRF tokens or full payroll records.

## 10. Release checklist

Use this list before every production release:

- [ ] Full database backup taken and restore verified in a scratch database.
- [ ] `composer install --no-dev --optimize-autoloader` completed.
- [ ] `php vendor/bin/phpunit --no-coverage` passes in CI.
- [ ] PHP lint/static analysis passes for changed files.
- [ ] `php spark migrate:status` shows no pending migration.
- [ ] `CI_ENVIRONMENT=production`, HTTPS base URL and `forceGlobalSecureRequests`.
- [ ] `cookie.secure = true`, `logger.threshold = 3`, debug toolbar off.
- [ ] Administrator password set through `SEED_ADMIN_PASSWORD`, then removed.
- [ ] Demo seed data absent; `DemoSeeder` never run in production.
- [ ] Company settings reviewed and saved once by the administrator.
- [ ] Tax rule sets reviewed and activated by an authorized reviewer. Placeholder
      rules remain inactive.
- [ ] Smoke test: login, employee list, payroll run, payslip PDF, one report and
      one CSV export for each role.
- [ ] Audit log contains the expected sign-in and smoke-test events.
- [ ] Off-host backup retention and monitoring alerts confirmed.

## 11. Documentation index

- `docs/DEPLOYMENT.md` — this guide.
- `docs/SECURITY_CHECKLIST.md` — reviewed controls and residual risks.
- `docs/BACKUP_AND_RESTORE.md` — tested backup and restore procedure.
- `docs/MIGRATION_REVIEW.md` — migration inventory and rollback guidance.
- `docs/USER_GUIDE.md` — day-to-day usage for each role.
- `docs/KNOWN_LIMITATIONS.md` — accepted MVP boundaries.

