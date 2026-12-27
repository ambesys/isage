# Handoff: iSage (Academic Network Platform)

Last updated: 2026-12-24 (after Phase 2; planning decisions and admin additions). Summarises the planning and build sessions so far. Paste or attach this file at the start of a new session.

## 1. What this project is

An **independent international academic network**: free membership, academic profiles, public IDs and certificates, claim-specific verification, organization/journal/publisher profiles, publications, networking, and SEO-friendly public directories.

- Full requirements: `docs/PRODUCT_REQUIREMENTS.md` (original PRD; also at `~/Projects/ioro-workspace/tbd/requirement-plan.md`).
- **Must stay independent from IORO Publications**: no IORO branding, data, credentials or preferential treatment. An automated test fails if "IORO" appears in application code.
- **Brand: iSage**, "The Global Society of Scholars" (decided 2026-12-24). Domain isage.org. The formal name, "International Society of Academics for Global Engagement", is for legal pages and the footer only. The owner enters these values in admin. All branding (name, short name, tagline, colours, logo, contact e-mails, e-mail sender) is **stored in the database** and edited in Admin → Settings & branding. Config keeps the placeholders: "Academic Network (Placeholder)", "ACNET", `*@example.invalid` e-mails. Placeholder strings may appear **only** in `config/platform.php` (enforced by a test).

## 2. Working rules agreed with the owner

- Build in phases. Report after each phase (implemented, files, DB changes, routes, tests, security, limitations, next steps), then **wait for approval** before the next phase.
- Never ask for passwords or API secrets in chat. Secrets live only in `.env`, which the owner edits.
- Do not commit unless the owner asks. **Current state:** Phase 0 + 1 are committed on `phase-1-core-platform` (538efcd) and Phase 2 on `phase-2-membership-verification` (b6ff8a5). Both are pushed to the private repo `github.com/ambesys/isage`. The 2026-12-24 docs and admin additions belong on `isage-brand-admin` (from Phase 2), not on `phase-3-scholarly-identity`. Push only when the owner says so. `main` still holds only the Laravel skeleton.
- Don't claim tests pass without running them.
- The owner skims: lead with action items and keep reasoning short.

## 3. Approved architecture decisions (D1–D12, all accepted)

| # | Decision |
|---|---|
| D1 | Public pages are **Blade, server-rendered** (only 0.25 kB JS). Member area `/app` and admin `/admin` use **Inertia v3 + Vue 3**. **Inertia SSR is off** (no Node process in production). |
| D2 | Custom admin built with Inertia + Vue (not Filament). |
| D3 | **Amended 2026-12-24.** Random, permanent public IDs (Crockford Base32 + Luhn mod 32 check): person 3-3-3, organization 4-4, credential 4-4-4-4. No prefix, category or year. Category is a field that follows the primary role. Never reused. |
| D4 | **Amended 2026-12-24.** `/verify/{ID}` shows a person's name only if they allow it; a credential ID shows the name printed on it; a replaced credential shows "replaced" only. Rate-limited. |
| D5 | Journals and publishers are bibliographic venue records (ISSN-keyed) that can be *claimed* and linked to an organization profile. |
| D6 | Unclaimed venue pages are noindex and kept out of sitemaps. |
| D7 | Minimum age 16 (configurable). No messaging with under-18s. |
| D8 | ORCID adapter built but **off by default**. The Public API is non-commercial only, so ORCID membership is needed before enabling it. |
| D9 | Subject taxonomy seeded from OpenAlex (domains → fields → subfields → topics). |
| D10 | Launch scope = Phases 0–4 + 5a (follow, connect, block, report, collaboration requests, notifications). |
| D11 | Separate repo `~/Projects/academic-network`. **Amended 2026-12-24:** hosted on the same Oracle Always Free VM as ioro.org, fully isolated (own Linux user, DB, PHP 8.4, `.env`/APP_KEY, Redis, TLS, backups), in containers. See `docs/DEPLOYMENT_SHARED_VM.md`. |
| D12 | Placeholder brand values as listed in section 1. |

Phase 2 decisions (2026-11-28, owner said "continue" to the recommended defaults):
- Certificates fall back to an optional Latin-script name when a name uses a script DomPDF can't shape.
- The MySQL 8.4 concurrency test runs in CI only.
- One admin queue for organization claims and verification.
- The "show my name on /verify" setting is off by default.
- Evidence is encrypted with `Crypt` (APP_KEY plus APP_PREVIOUS_KEYS).
- Laravel Boost: **not installed, awaiting the owner's choice.** The repo's `CLAUDE.md` is the generic Boost bootstrap that asks for it.

Decisions of 2026-12-24: the owner approved 17 recommendations on the iSage platform plan. See `docs/PROJECT_PROGRESS.md` (top) and the PRD. Most relevant to Phase 3: authorship is never confirmed by name match, and staff review is the fallback while ORCID is off.

**Launch blockers:**
- Decide the legal entity (needed for GDPR, ORCID and legal pages), then correct the About page.
- Publish a conflict-of-interest policy that discloses the owner's link to IORO.
- Set up SPF, DKIM and DMARC for @isage.org before any mail is sent.

Still open (not code): logo and colours; email provider (Phase 2 mail works but is untested against a real provider).

## 4. Environment (owner's Mac)

- **PHP 8.5.13** is the Mac-wide default (`brew link php@8.5`). The PHP-FPM brew service runs php@8.5 on 127.0.0.1:9000.
- `php@8.2` is kept, unlinked, for IORO (Laravel 10). The owner will upgrade IORO separately. Run IORO with `/opt/homebrew/opt/php@8.2/bin/php`.
- The old brew `php` 8.4.10 was removed: a `net-snmp` upgrade broke it.
- Composer 2.11.3 at `/usr/local/bin/composer`. **Don't `brew install composer`**: it pulls in PHP 8.6 and hijacks the links.
- MySQL 9.3 is installed locally but stopped. Production target is **MySQL 8.4 LTS**. Local dev uses SQLite. CI tests MySQL 8.4.
- Redis 8.2 running. Node 26. No Docker, no Meilisearch.
- Production target: the Oracle VM shared with ioro.org, isolated, at `/var/www/isage.org` (`docs/DEPLOYMENT_SHARED_VM.md`). PHP 8.4, MySQL 8.4. CI tests PHP 8.4 and 8.5. `composer.json` has `config.platform.php = 8.4.10`.

## 5. Stack (installed and verified)

Laravel 13.44 · barryvdh/laravel-dompdf 3.1.2 (dompdf 3.1.6) · bacon/bacon-qr-code 3.1.1 · Fortify 1.44 (back end only; our own Blade screens; passkeys disabled) · spatie/laravel-permission 8.5 · Inertia v3.8 / @inertiajs/vue3 3.11 · Vue 3.5 · Tailwind v4 (tokens in `resources/css/app.css`, system fonts only) · Vite 8 · symfony/intl (countries and languages) · Pest 4.7 + arch plugin · Larastan 3.15 (level 6) · Pint.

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
  Notifications/             BrandedNotification/PlatformNotice, preferences, in-app centre, account/security/data-request listeners
  Membership/                types, category sync, lifecycle, certificates (DomPDF + QR), /verify + API
  Verification/              requests/claims/evidence/reviews/events, encrypted evidence, work-email + rep-confirmation paths,
                             review actions, badges (ClaimBadges binding), maintenance + purge
  Admin/                     dashboard, members, memberships, certificate templates, verification queue/review,
                             organizations, settings & branding, audit viewer
resources/views/             Blade: layouts, auth screens, components (form field, flash, seo head, header/footer, logo)
resources/js/                Inertia: layouts (AppLayout, AdminLayout), components (Field, OrgPicker, Pagination…), pages/App/*, pages/Admin/*
docs/                        12 PRD documents + NAVIGATION_AND_PERMISSIONS, MEMBERSHIP_AND_VERIFICATION_WORKFLOWS, DESIGN_TOKENS, reference/ competitor notes
```

Each module's folders: `Database/Migrations`, `Database/Seeders` (capitalised: PSR-4 on Linux), `routes/{web,app,admin}.php` (app = `/app` + Inertia, admin = `/admin` + Inertia), `resources/views` (namespace = module name).

**Module dependency rules** (enforced by `tests/Arch/ArchitectureTest.php`):
- Shared → nothing
- Platform → Shared
- Identity → Platform
- Notifications → Identity, Platform
- Organizations → Notifications, Identity
- Profiles → Organizations, Notifications, Identity
- Membership → Organizations, Notifications, Identity (not Profiles)
- Verification → Profiles, Organizations, Notifications, Identity (not Membership)
- Admin → all of the above

Anything else goes through domain events or contracts. Note **Profiles → Organizations**, a Phase 1 amendment: affiliations live in Profiles.

Cross-module seams added in Phase 2:
- Identity events: `PasswordChanged`, `DataRequestUpdated`; Notifications sends the messages.
- `OrganizationClaimSubmitted` → Verification opens a request.
- `Profiles\Contracts\ClaimBadges` is bound by Verification.
- `Shared\Contracts\PersonalDataContributor` is tagged `personal-data` in each module; Identity's export and deletion iterate over it.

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
- Every page is `noindex` unless production **and** setting `seo.allow_indexing`. Profiles also need the member's opt-in. `/verify` pages of organizations also need `seo.index_verify_pages`; those of people and certificates are never indexed.
- Notifications: modules send `new PlatformNotice($type, $title, $lines, $actionText, $url)`. Types live in `NotificationTypes`; required types can't be switched off.
- Membership status only changes through `ChangeMembershipStatus`. Numbers are only allocated inside a transaction (`MembershipNumberAllocator` refuses otherwise).
- Private files (certificates, evidence, exports) go on the `private_documents` disk. They are streamed by controllers or short-lived signed URLs, never served directly.
- Badges are per claim (`ClaimType::badge()`). Never add a generic "verified" badge.
- Homepage stats are real counts, hidden below `home.stats_threshold`.

**Gotchas learned**
- Add middleware for Fortify routes via `config/fortify.php` → `middleware`. `pushMiddlewareToGroup` at boot gets overwritten by the HTTP kernel at request time.
- The 2FA settings page sits behind `password.confirm`. Links to `/app/settings/security` and `/admin` must be plain `<a>`, not Inertia `<Link>`, because the redirect goes to a Blade page.
- Larastan needs module migration paths in `phpstan.neon` (`databaseMigrationsPath`).
- Tailwind can't see dynamic class names: no `grid-cols-{{ n }}`.
- Profile items guard `user_id`. In tests, create them with `forceFill([...])->save()`.
- Pint may rewrite fully-qualified names into imports. Re-read a file before patching it by exact text.
- DomPDF: avoid bottom-anchored absolute positioning (use `top:`), and keep `isFontSubsettingEnabled` on (880 kB → 28 kB).
- Tests fake the `private_documents` disk globally (`tests/TestCase.php`). The suite needs `memory_limit=512M` (set in phpunit configs).
- `RefreshDatabase` wraps each test in a transaction, so "must run in a transaction" guards can't be tested in Feature tests.

## 8. Status

| Phase | Status |
|---|---|
| 0 Architecture & foundation | Done and approved |
| 1 Core platform | Done and approved |
| 2 Membership & verification | **Done, awaiting owner review** (not yet reviewed in a browser) |
| 3 Scholarly identity (ORCID framework, publications, Crossref/ROR/OpenAlex/DataCite, taxonomy) | Planned |
| 4 Search & SEO (directories, Scout, JSON-LD, sitemaps, redirects manager, SEO dashboard) | Planned |
| 5a Networking core → launch hardening → 5b community, 5c messaging, 6 events/opportunities/mentorship, 7 growth | Planned |

Last verified run (2026-12-24): **Pest 292 passed (1439 assertions)**, Larastan level 6 with 0 errors, Pint clean, `npm run build` OK. `composer audit` and `npm audit` were last clean on 2026-11-28.

Not yet verified:
- The MySQL 8.4 suite, including `tests/Concurrency` (parallel allocator): CI only.
- Live Turnstile.
- Real e-mail delivery.
- Visual browser review of the Phase 1 and Phase 2 screens and the new settings screen.
- Production deployment, off-server backups, real email and live Turnstile keys. Staging has run at https://staging.isage.org since 2026-12-25 (`docs/DEPLOYMENT_SHARED_VM.md`).

The certificate PDF was checked once by eye, and its QR code decoded.

Known limitations (details in `docs/PROJECT_PROGRESS.md`, Phase 2):
- PDF active-content check is pattern-based (add qpdf/ClamAV before launch).
- PDF evidence has an on-screen watermark only.
- Organization suspension doesn't suspend its membership.
- Usernames of deleted accounts are not reserved.
- Claiming an existing organization arrives with ROR imports in Phase 3.
- Directory links still 404 until Phase 4.

## 9. Phase 3 scope (next, after owner approval)

ORCID framework (adapter built, off by default, D8); publications (manual, DOI import, claims, corrections); Crossref/ROR/OpenAlex/DataCite adapters with recorded test fixtures; subject taxonomy seeded from OpenAlex (D9); ROR-imported unclaimed organizations (noindex, D6) and "claim existing organization". Also approved on 2026-12-25: monthly ROR sync into a local copy, work-email domains for institutions that have not joined, journal and company lookups, country pre-fill, and clearing IP hashes after 90 days (PRD 5.1, 6.3, 14.2). Design references: `docs/DATABASE_DESIGN.md` §6 and §10, `docs/INTEGRATION_SPECIFICATION.md`.

## 10. Commands

```bash
cd ~/Projects/academic-network
composer check                          # Pint + Larastan + Pest
php artisan migrate:fresh --seed        # local SQLite; seeds settings, academic roles, staff roles, org types
npm run build                           # or npm run dev
php artisan serve                       # http://localhost:8000
php artisan staff:grant you@example.org super_admin   # then enable 2FA, then /admin
php artisan queue:work                  # certificates, exports and notifications are queued (QUEUE_CONNECTION=database)
php artisan schedule:work               # verification:maintain, accounts:process-data-requests, log pruning
php artisan membership:backfill         # issue IDs to members verified before Phase 2
php artisan membership:regenerate-certificates   # after a brand/logo change; keeps IDs and issue dates
vendor/bin/pest --configuration=phpunit.mysql.xml # MySQL 8.4 suite incl. tests/Concurrency (needs DB_* in env)
```

Local email goes to `storage/logs/laravel.log` (`MAIL_MAILER=log`).

## 11. Side notes

- `docs/reference/ISAGE_PLATFORM_PLAN.md` is the owner's platform plan. It predates the 17 approved recommendations; where they differ, the approved decisions in the PRD and `PROJECT_PROGRESS.md` win.
- Competitor reviews: `docs/reference/COMPETITOR_OPENSCHOLAR.md` (AI evidence tool, little overlap) and `COMPETITOR_SCHOLAR9.md` (closest match; we position against its paid "impact factor"/indexing services, unsourced metrics and weak badges). This led to the "What we never do" homepage section and Peer Review Recognition (Phase 6), confirmed by journals.
- The original planning pack (pre-repo) is in `~/Projects/ioro-workspace/tbd/architecture/00–11*.md`. The repo's `docs/` is now the source of truth.
