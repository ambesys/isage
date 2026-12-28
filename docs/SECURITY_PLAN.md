# Security & Privacy Plan

## 1. Security controls

| Area | Control |
|---|---|
| Passwords | `Hash` (argon2id if available, else bcrypt cost 12). Breached-password check (`Password::uncompromised()`). Min 10 chars. |
| Sessions | Redis, `secure`, `httpOnly`, `SameSite=Lax`. Regenerate on login. Idle timeout 2h for admin. "Log out other sessions". A new password ends every other session (`AuthenticateSession`). |
| 2FA | TOTP via Fortify. **Mandatory** for staff (`admin.access`), optional for members. Admin actions re-confirm the password after 15 min. |
| E-mail address change | Password and, when on, a two-factor code. Nothing changes until the signed link at the new address is confirmed (24 h, same member). The old address gets a "This wasn't me" link (7 days) that restores it, ends all sessions, the password, Google and ORCID sign-in and any two-factor added since. Opening a link does nothing by itself, because mail scanners open links. Taken addresses are not revealed. 5 requests/day/member, 3/day/address, one completed change per 7 days. |
| CSRF / XSS / SQLi | Laravel CSRF. Blade escaping. Vue text binding (no `v-html` except sanitized via HTMLPurifier for rich text). Eloquent/bound queries only, with a lint rule banning raw string concatenation in queries. |
| Rich text | Markdown subset → sanitized HTML server-side. Links `rel="ugc nofollow noopener"`. |
| Authorization | Policies on every model. `authorizeResource` in controllers. API Resources whitelist fields. Feature tests for cross-account access on every write route (generated test matrix). |
| Mass assignment | `$fillable` only, `Model::shouldBeStrict()` in non-prod. |
| Rate limits | sign-in 5/min/IP+email and 30/min/IP · register 5/hour/IP · password link 10/hour/IP · password reset 10/hour/IP · password confirmation 6/min/member · verify page 30/min and 300/day (all three count an IPv6 /64 as one visitor), plus a site-wide cap of 1,000 failed person or organization lookups an hour; certificate lookups are never capped · connection requests 20/day · messages 30/hour (stricter for new accounts) · API 60/min/token · DOI lookup 20/hour/user |
| Bot protection | Cloudflare Turnstile on join/login-after-failures/contact/report. Honeypot fields. Disposable-email blocklist. |
| Uploads | Validate extension + server-side MIME sniff + size. Images re-encoded (strips EXIF/payloads). PDFs for evidence only (max 10 MB; active content, locked files and unreadable object streams are refused by `PdfCheck`). Random storage names. ClamAV scans evidence in memory before it is stored: infected files are refused, and if the scanner does not answer, staff cannot open the file until it has been scanned. |
| File storage | `public_media` (CDN, images only), `private_documents` (bucket with **no** public access, SSE at rest, plus app-level encryption for evidence). Access via 5-min signed URLs after a policy check. Never under `public/`. |
| Secrets | `.env` only (`.env.example` has placeholders). Prod via `php artisan env:encrypt` or the server's secret store. `gitleaks` pre-commit + CI. |
| Headers | Set by `SecurityHeaders` on every answer, error pages included: HSTS (30 days; a year once stable), CSP (scripts only from our own files and Turnstile, no inline scripts), `X-Content-Type-Options`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy`, `frame-ancestors 'none'`. Web server: `nosniff` on files, and uploaded images cannot run anything. |
| Audit | `audit_logs` append-only (DB user lacks UPDATE/DELETE on the table in prod). Admin evidence views logged. |
| Dependencies | `composer audit`, `npm audit`, Dependabot/Renovate. Weekly CI security job. |
| Abuse | Duplicate-account signals (email normalisation, device/IP hash clusters → review flag, never auto-ban). New-account limits. Report → moderation queue. Block is enforced in every policy. |
| Admin surface | `/admin` behind 2FA. Optional IP allowlist / Cloudflare Access. Separate stricter rate limits. |

## 2. Privacy & data protection

- **Data minimisation:** DOB not stored (age attestation only). IP addresses are used only for security and rate limits, never shown to anyone (staff included), and stored in the app only as keyed hashes. People store country and city only. Phone optional and encrypted.
- **Visibility controls:** per section (04 §7). Indexing opt-in **default off**: members choose during onboarding with a clear explanation.
- **Never public:** email, phone, messages, evidence, internal notes, private sections, blocked relationships. Enforced by API Resource whitelists plus a test that scans public JSON/HTML fixtures for seeded secret markers.
- **Data export:** a queued job builds a ZIP (JSON + certificate PDFs + uploaded media). Signed download for 7 days.
- **Deletion:** request → 14-day cooling-off (cancelable) → anonymise (profile removed, user PII nulled, membership `closed` with number retained, authored UGC reassigned to "Former member" or deleted per member choice, evidence purged) → email confirmation. Legal hold flag for disputes.
- **Consent records:** versioned terms/privacy, `user_consents` append-only. Each keeps the date and policy version. Its IP is a keyed hash, cleared after 90 days.
- **Retention schedule:** evidence 90 days post-decision · verification lookup logs 90 days · integration logs 90 days · API logs 30 days · web server logs with full IP addresses 30 days · IP hashes in the app 90 days (audit, sign-up, sign-in, consent) · audit logs 6 years (IDs only, no IP hash after 90 days) · organization invitations 90 days after they ended · failed jobs and unused e-mail codes 30 days · backups 35 days.
- **Policies:** Privacy, Terms, Cookies (essential cookies, and Google Analytics only after "Accept" in the banner; the security header allows Google's addresses only on pages where it runs), Code of conduct and acceptable use, Reports and takedowns, Verification Policy, Accessibility, Independence/Governance statement. Version 1.0 since 2026-12-28, written without a lawyer; their review follows after launch.
- **GDPR:** the operator entity is the controller. Record of processing activities. DPA with email/storage providers. EU-friendly hosting region option.

