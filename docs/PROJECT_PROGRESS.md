# Project Progress

## Status summary

| Phase | Status | Dates |
|---|---|---|
| 0 Architecture & foundation | Complete (approved) | 2026-11-27 |
| 1 Core platform | **Complete, awaiting owner review** | 2026-11-28 |
| 2–7 | Not started | — |


---

## Phase 1: Core platform (2026-11-28)

### Implemented
**Modules added:** Identity, Organizations, Profiles, Admin (plus Platform additions). Dependency rules are enforced by tests (`tests/Arch/ArchitectureTest.php`).

- **Platform**
  - `audit_logs`: append-only; IDs and diffs only.
  - `media` + `ImageUploader`: re-encodes images to WebP, strips EXIF, uses random names.
  - `slug_history`: drives 301 redirects; old slugs are never reassigned.
  - `support_tickets` (contact form; e-mail encrypted).
  - `BotProtection`: honeypot + Cloudflare Turnstile when keys are set.
  - Reserved usernames.
  - Policy and info pages: about, membership, verification policy, privacy*, terms*, community guidelines* (*marked as drafts pending legal review).
  - `/join` and `/join/organization`.
  - Homepage statistics shown only above an admin threshold.
- **Identity**
  - Users reshaped per DATABASE_DESIGN §1. The User model lives at `Modules\Identity\Models\User`.
  - The 28 academic roles (multi-role with a primary role); consent log; preferences.
  - Fortify back end with our own Blade screens: login, register, verify e-mail, forgot/reset password, 2FA challenge, password confirm.
  - Staff roles and the permission matrix (10 roles, 33 permissions; Super Administrator via `Gate::before`).
  - `EnsureAccountActive` (suspended accounts are read-only).
  - `EnsureStaff` (admin needs permission, an active account and **confirmed 2FA**; hidden as 404 otherwise).
  - `staff:grant` command; registration throttle; security and privacy settings.
- **Organizations**
  - 18 types (Schema.org type, Phase 2 membership code, type-specific sections).
  - Proposal flow: stays private, the proposer has no control until approval.
  - Staff approve/reject with a reason; staff can't review their own claims.
  - Owner/admin/editor/viewer representatives (role-ceiling rules; the last owner is protected).
  - Workspace: details, logo, departments, representatives.
  - Public `/organization/{slug}` page with slug-history redirects.
  - Organization lookup (public organizations only).
- **Profiles**
  - All PRD 3.4 sections, driven by one schema (`ProfileSections`): affiliations, experience (employment/teaching/research/supervision/editorial/reviewing/consulting), qualifications, certifications, awards, memberships, external links, contact.
  - One generic, ownership-scoped editor.
  - **Visibility engine** (`ProfileVisibility`): whole-profile + per-section public/members/connections/private. Connections-only acts as private until Phase 5a (`ConnectionChecker`).
  - Hidden profiles return 404, not 403.
  - Preview as visitor/member/connection.
  - Username change (2 per year, 301 from the old address).
  - Research interests as shared normalised terms; photo upload; completeness checklist.
  - Public `/profile/{username}` is server-rendered: `noindex` unless the member opts in; account e-mail never shown; contact private by default.
- **Admin (Inertia)**
  - Dashboard with live counts.
  - Members: search, detail, suspend/restore with a mandatory reason, staff roles (needs `staff.manage`).
  - Organization claims queue.
  - Settings & branding: every DB setting, brand images; brand settings need `settings.brand`.
  - Audit log viewer.
  - The menu is built from permissions; every route is permission-gated.
- **Member area (Inertia)**: dashboard, profile editor, section editors, security (2FA + password), privacy, organizations, organization workspace. Pages are code-split (2–3 kB each).

### Database changes
New tables:
- Platform: `audit_logs`, `media`, `slug_history`, `support_tickets`
- Identity: `academic_roles`, `user_academic_roles`, `user_consents`, `user_preferences`, Spatie permission tables
- Organizations: `organization_types`, `organizations`, `organization_domains`, `organization_members`, `organization_claims`, `organization_departments`
- Profiles: `individual_profiles`, `profile_section_visibility`, `organization_affiliations`, `professional_experiences`, `academic_qualifications`, `professional_certifications`, `awards`, `professional_memberships`, `profile_links`, `profile_contacts`, `research_interests`, `profile_research_interests`

`users` reshaped; `brand_assets.media_id` added.

**Deviations from DATABASE_DESIGN.md (intentional):**
- `organization_affiliations` lives in **Profiles** (owned by the member). The dependency rule is therefore **Profiles → Organizations**, and Organizations doesn't depend on Profiles.
- `academic_specializations` is not a separate table yet; research interests cover it. Subject taxonomy (`subject_areas`, OpenAlex seed) is deferred to Phase 3.
- Countries and languages come from `symfony/intl` (ISO data) instead of reference tables.
- Reserved slugs are in `config/platform.php` instead of a table.
- Per-item visibility was replaced by per-section visibility (meets PRD 3.4; simpler to reason about).
- `name_variants`, `external_identities` and `user_sessions` are deferred to Phase 3 (ORCID / author matching).

### Routes
- **Public:** `/`, `/about`, `/membership`, `/verification-policy`, `/privacy`, `/terms`, `/community-guidelines`, `/contact` (GET/POST), `/join`, `/join/organization`, `/profile/{username}`, `/organization/{slug}`, Fortify auth routes.
- **Member (`/app`, auth + verified + active):** dashboard, `profile/*` (basics, username, roles, interests, visibility, photo, preview, `{section}` CRUD), `settings/{security,password,privacy}`, `organizations` (index, propose, store), `org/{ulid}/*` (workspace), `lookup/organizations`.
- **Admin (`/admin`, staff + 2FA + permission):** dashboard, members, member status, staff roles, organizations + claim approve/reject, settings + brand assets, audit.

### Tests executed (2026-11-28, PHP 8.5.13, SQLite in-memory)
```
Pest      149 passed (617 assertions), 0 failed
Larastan  level 6, 0 errors (module migrations now analysed)
Pint      passed
composer audit / npm audit   no vulnerabilities
```
Coverage includes:
- registration (multi-role, consents, profile, honeypot, throttle, validation matrix)
- suspended read-only mode; staff 2FA gate; 404 for non-staff
- the visibility matrix (4 levels × guest/member/owner); 404 for hidden profiles
- no e-mail or private contact in HTML; preview-as; username redirect and anti-hijack
- cross-account item access (404); pending organizations never linkable
- upload attacks (PHP-as-JPG, SVG with script, PDF, oversize)
- organization proposal → approval/rejection; self-review blocked; role matrix for workspace edits; representative rules
- admin permission boundaries (e-mail visibility, staff management, brand vs general settings, audit)
- WCAG colour validation; encrypted contact tickets; homepage statistics threshold
- a smoke test that opens every member and admin page

Bugs found by the tests and fixed during the phase:
- Registration throttle never ran in real requests: the HTTP kernel resets middleware groups at request time. It's now attached via `fortify.middleware`.
- Validation ran before authorization on organization edits (outsiders saw validation errors instead of 403). Authorization now happens in the form request.

**Not executed:** MySQL 8.4 suite (runs in CI); live Turnstile; real e-mail delivery (local `MAIL_MAILER=log`); visual browser review (pages were checked through HTTP, not by eye).

### Security considerations
- Staff: 2FA mandatory, admin hidden (404), every admin write audited, no self-suspension or self-review, Super Administrator protected from lesser roles.
- Privacy: account e-mail is hidden on the model (`$hidden`); contact values and ticket e-mails are encrypted; IPs stored only as HMAC hashes; date of birth not stored.
- Uploads: GD re-encode to WebP (EXIF/payload stripped), MIME + extension + dimensions validated, random file names; SVG refused.
- Abuse: registration 5/hour/IP; contact 3/hour; organization proposals 10/hour and at most 3 open; honeypot on public forms.

### Known limitations
- No outgoing e-mail beyond Fortify's verification and reset messages. Notifications (claim approved, etc.) come in Phase 2.
- Organization verification is staff approval only. Evidence upload and domain checks are Phase 2.
- Representatives are added directly (must be verified members) without an accept step. Invitations with consent are planned for Phase 2.
- Directories and search links in the navigation still 404 (Phase 4). The organization "people" list is Phase 4.
- Data export and account deletion requests: handled via the contact form until the self-service flow (planned for Phase 2).
- `HomeController` (Platform) counts rows in other modules' tables via the query builder. Acceptable for now; it moves to the Reporting module later.

### Next steps (Phase 2: membership & verification)
Membership types, number formats and a concurrency-safe allocator; lifecycle and history; certificates (DomPDF + QR) and `/verify`; claim-specific verification (requests, claims, private evidence, review screen, reason codes, auto paths); organization claims with evidence; e-mail notifications; data export and deletion requests.

---

## Phase 0: Foundation (2026-11-27)

### Implemented
- Independent repo `academic-network` (separate from any publisher workspace), Laravel **13.44.1** on PHP **8.4**. `composer.json` requires `php ^8.4`.
- Packages: Inertia v3.8 (server) / `@inertiajs/vue3` v3.11, Vue 3.5, Tailwind v4, Vite 8, Fortify 1.44, spatie/laravel-permission 8.5, Pest 4.7 (+ arch, laravel plugins), Larastan 3.15.
- **Modular monolith skeleton:** `modules/` (PSR-4 `Modules\`), `config/modules.php` registry, `Modules\Shared\ModuleServiceProvider` base (auto-loads `Database/Migrations`, `routes/{web,app,admin}.php`, views).
- **Platform module (DB-driven branding):**
  - `platform_settings` + `brand_assets` tables
  - `Settings` service: typed, validated, cached, event on change
  - `settings()` / `brand()` helpers
  - placeholder definitions in `config/platform.php` (the only place they may appear)
  - idempotent `PlatformSettingsSeeder`
  - DB-driven mail sender (`ApplyBrandedSender`)
  - runtime brand colours with WCAG contrast validation
  - monogram logo fallback
- **Rendering split (D1):** public pages are Blade SSR and load only `public.js` (0.25 kB). Member and admin pages are Inertia + Vue (`app.js`). Inertia SSR is disabled (`INERTIA_SSR_ENABLED=false`).
- **Public shell:** header with grouped navigation (keyboard and mobile friendly, no JS required), footer with the membership disclaimer, and a homepage with real content only: no stats, no featured members, no testimonials.
- **Indexing safety:** every page is `noindex` unless the environment is production **and** `seo.allow_indexing` is on (default off).
- **Quality gates:** Pest arch rules (module boundaries, php and security presets), brand and independence source scan, Larastan level 6, Pint, CI workflow (SQLite + MySQL 8.4 suites, audits).
- **Docs:** the 12 PRD documents plus `NAVIGATION_AND_PERMISSIONS.md`, `MEMBERSHIP_AND_VERIFICATION_WORKFLOWS.md`, `DESIGN_TOKENS.md`, `reference/` competitor notes.

### Database changes
- `platform_settings` (key UQ, group IX, type, value, is_public, updated_by FK→users)
- `brand_assets` (kind UQ, disk, path, mime, alt_text, updated_by FK→users)
- Laravel defaults kept for now: `users`, `password_reset_tokens`, `sessions`, `cache`, `jobs`. `users` will be reshaped in Phase 1 to match DATABASE_DESIGN §1.

### Routes
| Route | Purpose |
|---|---|
| `GET /` | Homepage (Blade) |
| `GET /app/ui-kit` | **local/testing only**: Inertia + branding smoke page |
| `GET /up` | Health check |
| Fortify routes (`/login`, `/register`, …) | Registered by the package, **not yet configured**: they get views and flows in Phase 1 |

### Tests executed (2026-11-27, PHP 8.4.10, SQLite in-memory)
```
composer check →
  pint --test                 passed
  phpstan (level 6)           0 errors
  pest                        35 passed (81 assertions)
composer audit                no advisories
npm audit                     0 vulnerabilities
```
Guard tests were checked against deliberate violations: a planted brand string and a forbidden `Shared → Platform` dependency both made the suite fail, as expected.

**Not yet executed:** the MySQL 8.4 suite (`phpunit.mysql.xml`). It runs in CI. Locally it needs a MySQL 8.4 instance and credentials the owner sets in `.env`.

### Security considerations
- No secrets in the repo. `.env.example` has placeholders only, and placeholder e-mails use the undeliverable `.invalid` TLD.
- Brand colours are validated before being injected into a `<style>` tag (blocks CSS injection; tested).
- Only settings flagged `public` reach the browser (tested for HTML and Inertia props).

### Known limitations / deviations from the design
- `brand_assets` stores `disk` + `path` directly. The shared `media` table (DATABASE_DESIGN §5) arrives in Phase 1 with uploads, and `brand_assets` will reference it then.
- Navigation links to directories and pages that don't exist yet (they 404). Each one is built in its phase.
- The `HasPublicUlid` trait was removed until the first model needs it (Phase 1).
- There is no admin UI for branding yet. Settings can be changed via `settings()->set([...])` in tinker until Phase 1 delivers Admin → Settings.
- Audit logging of setting changes is pending. `SettingsUpdated` carries the before/after diff, and the Phase 1 audit module will consume it.

### Environment change (2026-11-27, owner decision)
- The Mac-wide PHP is now **8.5.13** (`php@8.5`, linked). The PHP-FPM service moved to 8.5 on 127.0.0.1:9000. `php@8.2` is kept for the IORO workspace, which will be upgraded separately.
- Side effect handled: installing 8.5 upgraded the shared `net-snmp` library, which broke the old Homebrew `php` 8.4.10 install. That install was removed (its config remains in `/opt/homebrew/etc/php/8.4`).
- The project's `.envrc` PHP pin was removed. CI now tests PHP **8.4 and 8.5**. `config.platform.php = 8.4.10` keeps dependency resolution compatible with the production target.
- Re-verified on PHP 8.5.13: Pint passed, Larastan 0 errors, Pest 35/35 passed, migrations run with no deprecation notices.
- Open item: global Composer is 2.8.6 at `/usr/local/bin` (root-owned) and prints PHP 8.5 deprecation notices. Fix with `sudo composer self-update` (owner action).

### Next steps (Phase 1)
Auth flows (Fortify views, email verification, 2FA for staff, Turnstile) · registration wizard with multi-role · `academic_roles` reference data · profiles + per-section visibility · organization proposal flow · admin shell (staff roles/permissions, members, Settings/Branding UI) · `audit_logs` · `media` + uploads.
