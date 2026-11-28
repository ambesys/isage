# Handoff: Academic Network Platform

Last updated: 2026-11-28. Summarises the planning and build session so far. Paste or attach this file at the start of a new session.

## 1. What this project is

An **independent international academic network**: free membership, academic profiles, membership numbers and certificates, claim-specific verification, organization/journal/publisher profiles, publications, networking, and SEO-friendly public directories.

- Full requirements: `docs/PRODUCT_REQUIREMENTS.md` (original PRD; also at `~/Projects/ioro-workspace/tbd/requirement-plan.md`).
- **Must stay independent from IORO Publications**: no IORO branding, data, credentials or preferential treatment. An automated test fails if "IORO" appears in application code.
- **Brand name is undecided.** All branding (name, short name, tagline, colours, logo, contact e-mails, e-mail sender, membership prefix) is **stored in the database** and edited in Admin → Settings & branding. Placeholders: "Academic Network (Placeholder)", "ACNET", prefix "NET", `*@example.invalid` e-mails. Placeholder strings may appear **only** in `config/platform.php` (enforced by a test).

## 2. Working rules agreed with the owner

- Build in phases. Report after each phase (implemented, files, DB changes, routes, tests, security, limitations, next steps), then **wait for approval** before the next phase.
- Never ask for passwords or API secrets in chat. Secrets live only in `.env`, which the owner edits.
- Do not commit unless the owner asks. **Current state: only one commit exists (the untouched Laravel skeleton). All Phase 0 and Phase 1 work is uncommitted.** The owner was asked whether to commit and hasn't answered yet.
- Don't claim tests pass without running them.
- The owner skims: lead with action items and keep reasoning short.

## 3. Approved architecture decisions (D1–D12, all accepted)

| # | Decision |
|---|---|
| D1 | Public pages are **Blade, server-rendered** (only 0.25 kB JS). Member area `/app` and admin `/admin` use **Inertia v3 + Vue 3**. **Inertia SSR is off** (no Node process in production). |
| D2 | Custom admin built with Inertia + Vue (not Filament). |
| D3 | Membership number `{PREFIX}-{CODE}-{YYYY}-{NNNNNN}`. Category code is frozen at issuance from the primary role; one global yearly sequence; never reused. |
| D4 | `/verify/{number}` shows the name only if the member allows it, or if the visitor arrived via the certificate QR (`?c={certificate_ulid}`). Rate-limited. |
| D5 | Journals and publishers are bibliographic venue records (ISSN-keyed) that can be *claimed* and linked to an organization profile. |
| D6 | Unclaimed venue pages are noindex and kept out of sitemaps. |
| D7 | Minimum age 16 (configurable). No messaging with under-18s. |
| D8 | ORCID adapter built but **off by default**. The Public API is non-commercial only, so ORCID membership is needed before enabling it. |
| D9 | Subject taxonomy seeded from OpenAlex (domains → fields → subfields → topics). |
| D10 | Launch scope = Phases 0–4 + 5a (follow, connect, block, report, collaboration requests, notifications). |
| D11 | Separate repo `~/Projects/academic-network` and separate hosting from IORO. |
| D12 | Placeholder brand values as listed in section 1. |

Still open (not code): the legal entity that operates the platform (needed for GDPR, ORCID and legal pages); final brand name, domain and logo; email provider (needed by Phase 2).

## 4. Environment (owner's Mac)

- **PHP 8.5.13** is the Mac-wide default (`brew link php@8.5`). The PHP-FPM brew service runs php@8.5 on 127.0.0.1:9000.
- `php@8.2` is kept, unlinked, for IORO (Laravel 10). The owner will upgrade IORO separately. Run IORO with `/opt/homebrew/opt/php@8.2/bin/php`.
- The old brew `php` 8.4.10 was removed: a `net-snmp` upgrade broke it.
- Composer 2.11.3 at `/usr/local/bin/composer`. **Don't `brew install composer`**: it pulls in PHP 8.6 and hijacks the links.
- MySQL 9.3 is installed locally but stopped. Production target is **MySQL 8.4 LTS**. Local dev uses SQLite. CI tests MySQL 8.4.
- Redis 8.2 running. Node 26. No Docker, no Meilisearch.
- Production target: Linux VPS (Oracle Cloud compatible), PHP 8.4, MySQL 8.4. CI tests PHP 8.4 and 8.5. `composer.json` has `config.platform.php = 8.4.10`.

## 5. Stack (installed and verified)

Laravel 13.44 · Fortify 1.44 (back end only; our own Blade screens; passkeys disabled) · spatie/laravel-permission 8.5 · Inertia v3.8 / @inertiajs/vue3 3.11 · Vue 3.5 · Tailwind v4 (tokens in `resources/css/app.css`, system fonts only) · Vite 8 · symfony/intl (countries and languages) · Pest 4.7 + arch plugin · Larastan 3.15 (level 6) · Pint.

## 6. Code layout

```
modules/                     PSR-4 Modules\, registered in config/modules.php (order matters)
  Shared/                    ModuleServiceProvider base, HasPublicUlid, Visibility enum
  Platform/                  settings + branding, audit log, media/ImageUploader, slugs + history,
                             BotProtection (honeypot + Turnstile), contact/support tickets, public info pages, home
  Identity/                  User model (Modules\Identity\Models\User), academic roles, consents, preferences,
                             RegisterIndividual (Fortify), staff roles/permissions, middleware, staff:grant command, settings
  Organizations/             types, organizations, claims (proposal → review), representatives, departments,
                             workspace, public page, lookup
  Profiles/                  individual profiles, section registry (ProfileSections), ProfileItems service,
                             ProfileVisibility engine, ViewerContext, presenter, completeness, public page, editor
  Admin/                     dashboard, members, organization claims, settings & branding, audit viewer
resources/views/             Blade: layouts, auth screens, components (form field, flash, seo head, header/footer, logo)
resources/js/                Inertia: layouts (AppLayout, AdminLayout), components (Field, OrgPicker, Pagination…), pages/App/*, pages/Admin/*
docs/                        12 PRD documents + NAVIGATION_AND_PERMISSIONS, MEMBERSHIP_AND_VERIFICATION_WORKFLOWS, DESIGN_TOKENS, reference/ competitor notes
```

Each module's folders: `Database/Migrations`, `Database/Seeders` (capitalised: PSR-4 on Linux), `routes/{web,app,admin}.php` (app = `/app` + Inertia, admin = `/admin` + Inertia), `resources/views` (namespace = module name).

**Module dependency rules** (enforced by `tests/Arch/ArchitectureTest.php`):
- Shared → nothing
- Platform → Shared
- Identity → Platform
- Organizations → Identity
- Profiles → Organizations, Identity
- Admin → all of the above

Anything else goes through domain events. Note **Profiles → Organizations**, a Phase 1 amendment: affiliations live in Profiles.

## 7. Conventions and decisions inside the code

- Public IDs are ULIDs (`HasPublicUlid`, route key `ulid`). Numeric IDs stay internal.
- `settings('key')` / `brand('name')` helpers read cached DB settings. Definitions live in `config/platform.php`. Writing via `settings()->set([...])` validates (hex colours need ≥ 4.5:1 contrast with white), fires `SettingsUpdated` and is audited.
- Inertia shared props: `platform.settings` (public only, nested e.g. `settings.brand.name`), `platform.assets`, `auth` (name, ulid, active, staff, permissions for staff), `flash`.
- Hidden or private resources return **404, not 403**. `/admin` returns 404 for non-staff.
- Staff need `admin.access`, an active account **and confirmed 2FA** (`EnsureStaff`). Super admin gets everything via `Gate::before`.
- Suspended users: GET allowed, writes blocked (`account.active` middleware).
- Profile visibility is whole-profile plus per-section (public / members / connections / private). "Connections" acts as private until Phase 5a binds a real `ConnectionChecker`.
- Profile sections are driven by the `ProfileSections` schema: one generic editor and endpoint, `/app/profile/{section}`.
- Image uploads are re-encoded to WebP with GD (EXIF stripped); SVG is refused.
- Audit log is append-only and stores IDs and diffs, never names or emails.
- Every page is `noindex` unless production **and** setting `seo.allow_indexing`. Profiles also need the member's opt-in.
- Homepage stats are real counts, hidden below `home.stats_threshold`.

**Gotchas learned**
- Add middleware for Fortify routes via `config/fortify.php` → `middleware`. `pushMiddlewareToGroup` at boot gets overwritten by the HTTP kernel at request time.
- The 2FA settings page sits behind `password.confirm`. Links to `/app/settings/security` and `/admin` must be plain `<a>`, not Inertia `<Link>`, because the redirect goes to a Blade page.
- Larastan needs module migration paths in `phpstan.neon` (`databaseMigrationsPath`).
- Tailwind can't see dynamic class names: no `grid-cols-{{ n }}`.

## 8. Status

| Phase | Status |
|---|---|
| 0 Architecture & foundation | Done and approved |
| 1 Core platform | **Done, awaiting owner review** (owner hasn't reviewed in a browser yet) |
| 2 Membership & verification | Next |
| 3 Scholarly identity (ORCID framework, publications, Crossref/ROR/OpenAlex/DataCite, taxonomy) | Planned |
| 4 Search & SEO (directories, Scout, JSON-LD, sitemaps, redirects manager, SEO dashboard) | Planned |
| 5a Networking core → launch hardening → 5b community, 5c messaging, 6 events/opportunities/mentorship, 7 growth | Planned |

Last verified run (PHP 8.5.13): **Pest 149 passed (617 assertions)**, Larastan level 6 with 0 errors, Pint clean, `composer audit` and `npm audit` clean.

Not yet verified: the MySQL 8.4 test suite (CI only), live Turnstile, real email delivery, visual browser review.

Known Phase 1 limitations (details in `docs/PROJECT_PROGRESS.md`):
- No notification emails yet.
- Organization verification is staff approval only (no evidence yet).
- Representatives are added directly, without an invitation the person accepts.
- Directory links in the navigation return 404 until Phase 4.
- Data export and account deletion go through the contact form for now.

## 9. Phase 2 scope (next)

Membership types and number formats, a concurrency-safe allocator (`SELECT … FOR UPDATE`, tested on MySQL), lifecycle and status history; certificate templates, DomPDF + QR, private storage, `/verify` with the D4 privacy rules; claim-specific verification (requests, claims, private encrypted evidence with signed URLs and a purge job, review screen, reason codes, auto paths for work email and representative confirmation); organization claims with evidence; email notifications (queued); data export and account deletion requests; representative invitations with consent. Design references: `docs/DATABASE_DESIGN.md` §2 and §4, `docs/MEMBERSHIP_AND_VERIFICATION_WORKFLOWS.md`.

## 10. Commands

```bash
cd ~/Projects/academic-network
composer check                          # Pint + Larastan + Pest
php artisan migrate:fresh --seed        # local SQLite; seeds settings, academic roles, staff roles, org types
npm run build                           # or npm run dev
php artisan serve                       # http://localhost:8000
php artisan staff:grant you@example.org super_admin   # then enable 2FA, then /admin
```

Local email goes to `storage/logs/laravel.log` (`MAIL_MAILER=log`).

## 11. Side notes

- Competitor reviews: `docs/reference/COMPETITOR_OPENSCHOLAR.md` (AI evidence tool, little overlap) and `COMPETITOR_SCHOLAR9.md` (closest match; we position against its paid "impact factor"/indexing services, unsourced metrics and weak badges). This led to the "What we never do" homepage section and a Phase 6 idea for reviewer certificates confirmed by journals.
- The original planning pack (pre-repo) is in `~/Projects/ioro-workspace/tbd/architecture/00–11*.md`. The repo's `docs/` is now the source of truth.
