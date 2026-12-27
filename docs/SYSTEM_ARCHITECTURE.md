# System Architecture

## 1. Shape: modular monolith

One Laravel application, one MySQL database, one deployable. Code is split into **domain modules** with explicit, test-enforced dependency rules. No microservices.

```mermaid
flowchart LR
  subgraph Clients
    B[Browser - public pages<br/>Blade SSR]
    A[Browser - dashboard/admin<br/>Inertia + Vue 3]
    X[API consumers<br/>/api/v1]
    C[Crawlers / answer engines]
  end
  subgraph Edge
    CF[CDN / Cloudflare<br/>TLS, cache static + public HTML]
    NG[Nginx]
  end
  subgraph App[Laravel 13 app - PHP-FPM 8.4]
    W[Web routes<br/>public + app + admin]
    API[API v1 routes<br/>Sanctum + throttling]
    MOD[Domain modules]
  end
  subgraph Workers
    Q[Queue workers<br/>high / default / imports / low]
    S[Scheduler<br/>sitemaps, sync, purges]
  end
  DB[(MySQL 8.4)]
  R[(Redis<br/>cache, queue, sessions, limits)]
  OS[(Object storage<br/>public_media / private_documents)]
  MS[(Meilisearch<br/>Phase 4b, optional)]
  EXT[ORCID / Crossref / ROR / OpenAlex / DataCite]
  MAIL[Transactional email provider]

  B & C --> CF --> NG --> W
  A --> CF
  X --> CF --> NG --> API
  W & API --> MOD
  MOD --> DB & R & OS
  MOD -- dispatch --> Q
  Q --> EXT & MAIL & OS & MS
  S --> Q
  MOD -. search .-> MS
```

**Golden rules**
- Page rendering never calls an external API. All provider calls happen in queued jobs.
- Public controllers read only **public projections** (`Profile::publicView()` builders that apply visibility). There is no general-purpose "load the whole user" path in public code.
- Anything that changes membership, verification or ownership runs in a DB transaction and writes an audit event.

## 2. Directory layout

```
app/                         # framework glue only (Providers, Http/Kernel bits, Console)
modules/
  Platform/                  # settings, branding, reference data (countries, languages), public IDs, linked identifiers, feature flags
  Identity/                  # users, auth, sessions, consents, admin roles
  Membership/                # membership types, lifecycle, certificates, /verify
  Profiles/                  # individual profiles, sections, visibility, academic history
  Organizations/             # orgs, types, domains, representatives, departments, claims
  Verification/              # requests, claims, evidence, reviews, events (claim-specific)
  Publications/              # publications, authors, venues (journals/publishers), claims, corrections
  Integrations/              # provider adapters, tokens, sync jobs, logs
  Search/                    # the search copy, its visibility rule and the engine interface
  Networking/                # follows, connections, blocks, collaboration requests, mentorship, messaging
  Community/                 # research groups, Q&A, discussions, votes, reports
  Events/                    # events, organizers, registrations
  Opportunities/             # listings, categories, applications, calls for papers
  Notifications/             # channels, preferences, templates
  Seo/                       # metadata resolver, schema.org builders, sitemaps, redirects, robots
  Moderation/                # reports, cases, actions, appeals
  Admin/                     # admin dashboard, admin HTTP layer composing other modules
  Reporting/                 # analytics aggregates, CSV exports
  Shared/                    # tiny kernel: base model traits (HasUlid, Auditable), value objects, enums
resources/
  views/public/...           # Blade public site
  js/app/...                 # Inertia pages (dashboard, admin)
  js/components/...          # shared Vue components
  css/tokens.css             # design tokens (Tailwind v4 @theme)
```

Each module contains `Models/`, `Actions/`, `Http/{Controllers,Requests,Resources}`, `Policies/`, `Events/`, `Listeners/`, `Jobs/`, `Enums/`, `database/{migrations,factories,seeders}`, `routes/{web,app,admin,api}.php`, `tests/`, and a `ModuleServiceProvider`. Autoloaded via PSR-4 `Modules\\` → `modules/`. No third-party module package is needed.

**Pattern policy (avoid ceremony):**
- **Actions** (`IssueMembership`, `ApproveClaim`) are the single home for each business operation. Controllers, API and console all call the same action.
- **Policies** for every model a user can touch. **Form Requests** for validation.
- **Events** only where another module reacts (e.g. `MembershipActivated` → Notifications, Seo).
- **No repository layer.** Eloquent + query scopes are enough. The Search module is the only place with an engine abstraction (`SearchEngine`).

## 3. Module dependency diagram

> **Phase 1 amendment (2026-11-28):** person ↔ organization affiliations are owned by the member, so `organization_affiliations` lives in Profiles and the rule is **Profiles → Organizations** (Organizations must not depend on Profiles). The allowed-dependency matrix is enforced in `tests/Arch/ArchitectureTest.php`.

Arrows mean "may depend on". Cross-module communication outside these arrows goes through **domain events** only. This is enforced by Pest arch tests (`expect('Modules\Membership')->not->toUse('Modules\Community')`).

```mermaid
flowchart TD
  Shared[Shared kernel]
  Platform[Platform<br/>settings, branding, ref data]
  Identity
  Membership
  Profiles
  Organizations
  Verification
  Publications
  Integrations
  Search
  Networking
  Community
  Events
  Opportunities
  Notifications
  Seo
  Moderation
  Reporting
  Admin

  Platform --> Shared
  Identity --> Platform
  Notifications --> Identity
  Membership --> Identity
  Profiles --> Identity
  Profiles --> Membership
  Organizations --> Identity
  Verification --> Profiles
  Verification --> Organizations
  Publications --> Profiles
  Publications --> Organizations
  Integrations --> Identity
  Integrations --> Notifications
  Organizations --> Integrations
  Publications --> Integrations
  Networking --> Profiles
  Community --> Profiles
  Community --> Organizations
  Events --> Organizations
  Events --> Profiles
  Opportunities --> Organizations
  Opportunities --> Profiles
  Moderation --> Identity
  Search --> Profiles
  Search --> Organizations
  Search --> Publications
  Search --> Community
  Search --> Events
  Search --> Opportunities
  Seo --> Profiles
  Seo --> Organizations
  Seo --> Publications
  Seo --> Community
  Seo --> Events
  Seo --> Opportunities
  Reporting --> Membership
  Reporting --> Verification
  Reporting --> Networking
  Admin --> Reporting
  Admin --> Moderation
  Admin --> Verification
  Admin --> Seo
```

Read the diagram bottom-up for build order: **Shared → Platform → Identity → Notifications → Integrations → Organizations → Profiles → Membership → Verification → Publications → Search/Seo → Networking → Community → Events/Opportunities → Reporting/Admin.** Notifications and Moderation are thin early and grow with each phase.

Domain events (examples):

| Event | Emitted by | Consumed by |
|---|---|---|
| `UserRegistered` | Identity | Membership (create pending), Notifications |
| `EmailVerified` | Identity | Membership (activate, allocate number) |
| `MembershipActivated` / `Suspended` / `Revoked` | Membership | Profiles (visibility gate), Search (reindex), Seo (sitemap dirty), Notifications |
| `CertificateIssued` | Membership | Notifications |
| `ClaimApproved` / `ClaimRevoked` | Verification | Profiles, Organizations (grant representative), Search, Notifications |
| `ProfileVisibilityChanged` / `SlugChanged` | Profiles/Orgs | Search, Seo (redirect + sitemap) |
| `ContentReported` | any | Moderation |
| `AccountSuspended` | Moderation/Identity | everything that gates features via `EnsureAccountActive` middleware |

## 4. Branding & platform identity (DB-driven)

Requirement: name, logo, domain-facing text, email display settings and all identity come from the database, editable in the admin, with a dummy placeholder until the name is chosen.

### 4.1 Storage

- `platform_settings`: typed key/value (`key`, `group`, `type` = string|bool|int|json|asset|secret_ref, `value`, `is_public`). Groups: `brand`, `contact`, `membership`, `seo`, `email`, `features`, `policy`.
- `brand_assets`: logo (light/dark), square mark, favicon set, certificate seal, default OG image. Stored on `public_media` with generated variants.
- `certificate_templates`: certificate layout/text per membership class (see 03 §2).
- `email_templates` (Phase 2+): editable subject/intro text per notification; layout pulls brand values.

### 4.2 Keys seeded with placeholder values

| Key | Placeholder | Used in |
|---|---|---|
| `brand.name` | `Academic Network (Placeholder)` | titles, header, footer, emails, PDF, schema.org `WebSite`/`Organization` |
| `brand.short_name` | `ACNET` | compact header, PWA manifest, the "{short name} ID" label |
| `brand.tagline` | `An independent international academic network` | homepage hero, meta defaults |
| `brand_files` | Built-in files in `public/brand/` | header, footer, certificate, emails, icons, OG fallback |
| `brand.primary_color` / `accent_color` | Neutral academic blue / slate | runtime CSS variables (validated for WCAG contrast before save) |
| `contact.public_email` | `contact@example.invalid` | footer, contact page |
| `contact.integration_contact_email` | `api-contact@example.invalid` | Crossref/OpenAlex `mailto` (polite pool) |
| `email.from_name` | `{brand.name}` | outgoing mail display name |
| `email.from_address` | `no-reply@example.invalid` | must be authorised on the mail provider (SPF/DKIM) |
| `seo.title_template` | `%page% · %brand%` | `<title>` |
| `policy.min_age` | `16` | registration |
| `features.orcid_oauth` | `false` | integration flags |

`example.invalid` is deliberately undeliverable (RFC 2606), so placeholder values can't leak real mail.

### 4.3 What must stay in `.env` (not DB)

- `APP_URL` / domain, because routing, signed URLs, cookies and queue workers need it before the DB is read. Changing the domain is a deploy action, and the admin UI shows it read-only.
- All **secrets**: DB, Redis, mail transport credentials, S3 keys, OAuth client secrets, Turnstile secret, API keys. Admin integration settings store a *reference* (`secret_ref = ORCID_CLIENT_SECRET`), never the value. Optional later: encrypted DB secrets using Laravel's `encrypted` cast with a separate key.

### 4.4 Runtime access

```php
brand('name');                      // helper → Platform\Branding service
settings('policy.min_age');
id_label();                         // "{short name} ID"
```
- Cached in Redis as one array (`platform:settings:v{n}`). Saving in admin bumps the version, which invalidates the cache and dispatches `BrandingChanged`. That event triggers OG image regeneration, a sitemap `lastmod` touch, and **regeneration of certificates that are not yet downloaded**. Issued PDFs are snapshots by design, while `/verify` always shows live data.
- Shared to Blade via a view composer and to Inertia via `HandleInertiaRequests::share()` (public keys only, `is_public = 1`).
- Tests assert the codebase contains no literal brand string (an arch test greps for `"ACNET"` / `"Academic Network"` outside the seeder).

## 5. Request layers & route groups

| Group | Prefix | Middleware | Rendering |
|---|---|---|---|
| Public | `/` | `web`, `cache.headers`, `seo.redirects` | Blade |
| Auth | `/login`, `/join`, … | `web`, `guest`, `throttle:auth`, Turnstile | Blade (simple forms, `noindex`) |
| Member app | `/app/*` | `auth`, `verified`, `account.active` | Inertia |
| Org workspace | `/app/org/{org}/*` | + `org.member:{role}` | Inertia |
| Admin | `/admin/*` | `auth`, `admin`, `2fa.confirmed`, `permission:*` | Inertia |
| API | `/api/v1/*` | `api`, `auth:sanctum` (except public read), `throttle:api` | JSON (API Resources) |
| System | `/sitemap*.xml`, `/robots.txt`, `/up`, `/verify/*` | minimal | Blade/XML |

## 6. Cross-cutting concerns

- **Visibility engine** (Profiles): `VisibilityLevel` enum `public | members | connections | private`, applied per section via `ProfileSectionPolicy::canView(viewer, profile, section)`. Used identically by Blade, Inertia, API Resources, Search indexing and Sitemaps. One implementation, tested heavily.
- **Public IDs:** every exposed entity has `ulid` (26-char). Numeric `id` is internal only and never appears in URLs or API.
- **Provenance trait** (`HasProvenance`): `source`, `source_record_id`, `imported_at`, `last_synced_at`, `verification_status` for imported data.
- **Auditable trait:** writes `audit_logs` on create/update/delete for configured models (diffs exclude secrets/PII fields).
- **Queues:** `high` (email verification, password reset), `default` (notifications, certificates), `imports` (provider sync, rate-limited), `low` (sitemaps, reindex, analytics rollups).
- **Feature flags:** `features.*` settings + `Feature::active()` (Laravel Pennant optional). Every integration and every post-launch module is behind a flag.


---

# Appendix: Recommended Versions & Stack

Verified against public sources on 2026-11-27. Re-verify exact minor versions on the day of scaffolding (`composer show -l`, `npm outdated`).

## 1. Core recommendation

| Layer | Recommendation | Reasoning |
|---|---|---|
| **PHP** | **8.4.x** (FPM) | Laravel 13 requires ≥ 8.3. Laravel 14 (expected around Q1 2027) is expected to require **8.4** because Symfony 8 does. Starting on 8.4 makes the Laravel 14 upgrade a framework-only change. PHP 8.5 exists, but extension/package support on server distros lags, so it's not worth the risk at launch. |
| **Laravel** | **13.x** (current major, released March 2026) | Bug fixes until about Q3 2027, security fixes until about Q1 2028. Plan the Laravel 14 upgrade for around Q2 2027 (a normal yearly upgrade). Do not start on 12 (security support ends February 2027). |
| **MySQL** | **8.4 LTS** (InnoDB, utf8mb4, `utf8mb4_0900_ai_ci`) | MySQL 8.0 is end-of-life (April 2026). 8.4 is the current LTS that satisfies "MySQL 8.x". Avoid 9.x Innovation releases in production. |
| **Redis** | 7.2+ / 8.x (or Valkey 8) | Cache, sessions, queues, rate limiters. Fall back to the DB driver if Redis is not available on the VPS. |
| **Node** | 22 LTS or 24 LTS (build only) | Node is only needed at build time with the hybrid rendering choice (D1); no Node process in production. |

## 2. Application packages (first-party preferred)

| Concern | Package | Notes |
|---|---|---|
| Auth scaffolding | **Laravel Fortify** (headless) | Login, registration, email verification, password reset, 2FA (TOTP for admins). Our own UI on top; no default screens. |
| Social / ORCID OAuth | **Laravel Socialite** + custom ORCID provider (or `socialiteproviders/orcid`, if maintained at install time) | Disabled by default (feature flag). |
| API tokens | **Laravel Sanctum** | `/api/v1`, SPA + token auth. |
| Permissions | **spatie/laravel-permission** v7/v8 (supports Laravel 12/13, PHP 8.3+) | Granular permissions, platform-level only. Organization-level roles are our own tables (scoped per org). |
| Frontend (app) | **Inertia.js v3** + **@inertiajs/vue3** v3, **Vue 3.5+** | Member dashboard and admin. |
| Frontend (public) | **Blade** + small Vue islands (search autocomplete, follow button) | SSR without a Node runtime. |
| CSS | **Tailwind CSS v4** (CSS-first `@theme` tokens) | One token file shared by Blade and Vue. |
| Build | **Vite** (current major) + `laravel-vite-plugin` | |
| Search | MySQL full-text behind our own `SearchEngine` interface; **Meilisearch** possible later | Decided 2026-12-26. Scout indexes one text per record, but we need one per audience (guests, members), so nothing hidden can be found. |
| PDF | **barryvdh/laravel-dompdf** (verify maintenance at install) | Pure PHP, no Chromium. Fits a modest VPS. Alternative: `spatie/laravel-pdf` with a Chromium driver if design needs exceed DomPDF. |
| QR codes | **chillerlan/php-qrcode** or `endroid/qr-code` (SVG output) | Embedded as SVG in the PDF. |
| Images | **intervention/image** v3 (GD driver) | Resize, strip EXIF, WebP. |
| Files | Laravel filesystem: `local` (dev), **S3-compatible** (R2 / OCI Object Storage) prod | Two disks: `public_media` and `private_documents`. |
| Activity/audit | Custom `audit_logs` table + model observers (no package) | The audit schema must be ours (claim-specific verification events). |
| Slugs / redirects | Custom (small) | Slug history → `redirects` table. |
| Sitemaps | Custom generator (chunked, streamed, written to storage) | `spatie/laravel-sitemap` is fine for small sites, but our index/split/cache rules are specific. |
| Structured data | `spatie/schema-org` | Typed Schema.org builders. |
| Monitoring | **Laravel Pulse** (self-hosted) + **Horizon** (if Redis) | Slow queries, queues, exceptions. |
| Health | `spatie/laravel-health` or custom `/up` + checks | |
| Backups | `spatie/laravel-backup` | DB + private bucket manifest to off-site storage. |
| Testing | **Pest 4** (+ arch plugin), PHPUnit 12, Laravel Dusk *or* Pest browser plugin for E2E | Arch tests enforce module boundaries. |
| Static analysis | **Larastan** level 6+, **Laravel Pint** | |
| Security | `composer audit`, `npm audit` in CI; Enlightn-style header checks | |
| CAPTCHA | **Cloudflare Turnstile** (privacy-friendly), behind an interface | Keys in env. |

Rule: before each `composer require`, check last release date, open issues and Laravel 13 constraint; record the choice in `docs/DEPENDENCIES.md`.

## 3. Local setup plan (this Mac, no global changes)

```bash
# Use PHP 8.4 for this project only (IORO stays on 8.2)
export PATH="/opt/homebrew/opt/php@8.4/bin:$PATH"   # via direnv .envrc in the repo
pecl install redis            # optional; else use predis
brew install mysql@8.4        # run on port 3307 alongside 9.3, or switch
brew install meilisearch      # only from Phase 4b
```

## 4. Environments

| Env | Purpose | Data |
|---|---|---|
| local | Development | Seeded *demo* records clearly flagged `is_demo = 1` |
| testing | CI / Pest | SQLite in-memory for unit tests; MySQL 8.4 service for feature/constraint tests (FULLTEXT, `FOR UPDATE`) |
| staging | Pre-release, ORCID **sandbox**, Crossref test | Anonymised or demo data only; `noindex` everywhere + Cloudflare Access login |
| production | Live | Real data; `staging:test-data` refuses to run (it only accepts local, testing and staging) |
