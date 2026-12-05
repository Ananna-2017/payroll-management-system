# Security Checklist — Phase 8 Review

Reviewed: 2026-12-05

This checklist records the security controls verified before release. It is a
point-in-time review, not a guarantee. Re-run the checks after any significant
change and treat payroll confidentiality as an ongoing operational duty.

## Authentication

| Control | Status | Evidence |
| --- | --- | --- |
| Passwords hashed with `password_hash` / verified with `password_verify` | Pass | `UserSeeder`, `AuthService::attempt()` |
| Login throttling | Pass | 5 attempts per minute per login + IP; `AuthService::attempt()` |
| Generic authentication errors | Pass | Missing account and wrong password both return the same message |
| Timing equalisation for unknown accounts | Pass | Dummy bcrypt hash is verified when no account exists |
| Session ID regenerated on sign-in | Pass | `session()->regenerate(true)` after a successful login |
| Logout invalidates the session | Pass | `AuthService::logout()` removes auth keys and destroys the session |
| Session timeout | Pass | 2 hours (`Config\Session::$expiration`) |
| Session cookie HttpOnly / SameSite | Pass | `Config\Cookie` (`httponly = true`, `samesite = Lax`) |
| Secure cookie in production | Pass | `Config\Cookie` sets `secure = true` when `app.baseURL` is HTTPS; deployment guide also sets `cookie.secure = true` |
| Session ID regeneration interval | Pass | 300 seconds |

## Authorization

| Control | Status | Evidence |
| --- | --- | --- |
| Deny-by-default protected routes | Pass | Every application route is inside the `auth` group |
| Per-route permission checks | Pass | `permission:<code>` filters on every module route |
| Roles and permissions seeded | Pass | `RbacSeeder` |
| Employee self-service scoped to linked employee | Pass | `users.employee_id`; payslip list/show/download return 404 for other employees |
| Report viewing and export authorized separately | Pass | `reports.view` and `reports.export` |
| Administration pages restricted | Pass | `settings.manage` (company settings), `audit.view` (audit log) |
| Tax override requires a reason | Pass | `payroll.finalize`/tax override workflow with audit |
| Payroll finalization/reversal permissions separated | Pass | `payroll.finalize`, `payroll.publish`, `payroll.reverse` |
| Server-side checks are authoritative | Pass | Helpers hide UI only; controllers/services enforce access |

## Request and data protection

| Control | Status | Evidence |
| --- | --- | --- |
| CSRF protection enabled outside tests | Pass | Global `csrf` filter in `Config\Filters` |
| CSRF token on every state-changing form | Pass | `csrf_field()` in forms |
| Output escaped in views | Pass | `esc()` used for user and snapshot data; audit JSON escaped |
| SQL injection resistance | Pass | Query Builder with bound values; validated sort/direction inputs |
| CSV formula-injection protection | Pass | `ReportService::sanitizeCsvCell()` and `AttendanceCsvService` |
| CSV export audited | Pass | `report.exported` audit event |
| Payslip download audited | Pass | `payslip.downloaded` audit event |
| Audit values redacted | Pass | `AuditLogService` redacts passwords/tokens/secrets |
| Audit log append-only in the UI | Pass | Read-only controller and GET-only routes |
| Sensitive data kept out of logs | Pass | Application logs use identifiers and error messages, not passwords or payroll rows |

## Browser and transport hardening

| Control | Status | Evidence |
| --- | --- | --- |
| HTTPS enforced in production | Pass (configuration) | `app.forceGlobalSecureRequests = true` in the deployment guide |
| `X-Frame-Options` | Pass | `SecurityHeadersFilter` (framework base) |
| `X-Content-Type-Options: nosniff` | Pass | `SecurityHeadersFilter` |
| `Referrer-Policy` | Pass | `SecurityHeadersFilter` |
| Restrictive `Permissions-Policy` | Pass | `SecurityHeadersFilter` disables camera, microphone, geolocation, payment and USB |
| Cross-origin isolation headers | Pass | `Cross-Origin-Opener-Policy` and `Cross-Origin-Resource-Policy` set to `same-origin` |
| Debug toolbar disabled in production | Pass (configuration) | `CI_ENVIRONMENT = production`; `logger.threshold = 3` |
| Generic production error page | Pass (framework) | CodeIgniter production error handler |
| PDF rendering cannot fetch remote content | Pass | Dompdf `isRemoteEnabled = false`, `chroot = ROOTPATH` |
| Directory traversal in download names | Pass | Payslip filename is generated and sanitised server-side |

## Privacy and operational controls

| Control | Status | Evidence |
| --- | --- | --- |
| Company branding changes audited | Pass | `company_settings.updated` audit event |
| Payroll and tax actions audited | Pass | Payroll run, item, tax override and export events |
| Backup and restore procedure tested | Pass | See `docs/BACKUP_AND_RESTORE.md` |
| Demo accounts excluded from production seeding | Pass | `UserSeeder` skips demo users in production; `DemoSeeder` refuses production |
| Demo data removed from automated test baseline | Pass | `DemoSeeder` is opt-in; tests still seed only `DatabaseSeeder` |

## Known residual items

These are accepted for the MVP and tracked in `docs/KNOWN_LIMITATIONS.md`:

- No Content-Security-Policy yet. The UI uses inline Bootstrap-oriented scripts
  and styles, so a useful CSP needs a separate refactor.
- No two-factor authentication.
- No user/role management screen; accounts are provisioned by seeders or direct
  administrative database work.
- No automated backup scheduler or off-host retention policy in the app.
- No reverse-proxy/application firewall configuration is shipped.

No critical or high-severity known defect remains open after this review.
