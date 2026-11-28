# Testing Plan

## Tooling

| Layer | Tool | Location |
|---|---|---|
| Architecture rules | Pest Arch (`preset()->php()`, `preset()->security()`, module dependency rules) | `tests/Arch` |
| Brand & independence guards | Source scan: no hardcoded brand strings, no publisher names in code | `tests/Arch/BrandIndependenceTest.php` |
| Unit | Pest | `tests/Unit` |
| Feature / HTTP / authorization | Pest + Laravel testing, `RefreshDatabase` | `tests/Feature/{Module}` |
| Database constraints & locking | Pest against **MySQL 8.4** (`phpunit.mysql.xml`, CI service) | CI step "Tests on MySQL 8.4" |
| Static analysis | Larastan level 6 (`phpstan.neon`) | `composer analyse` |
| Style | Pint | `composer lint` |
| E2E (from Phase 1) | Pest browser plugin or Dusk | `tests/Browser` |
| Dependencies | `composer audit`, `npm audit` | CI |

`composer check` runs lint, analysis and tests locally. CI (`.github/workflows/ci.yml`) runs everything, including the MySQL suite.

## Rules

1. Every module has tests before it is marked complete (PRD §C17).
2. Every write route gets an **authorization test** proving another account can't perform it.
3. Every public route gets a **leak test**: private markers seeded into a fixture must not appear in HTML/JSON.
4. Integration adapters are tested with **recorded fixtures**. CI makes no live provider calls.
5. Concurrency-sensitive code (membership number allocation) is tested on MySQL with parallel processes.
6. Tests are only reported as passing after they have actually been run, with output quoted in `PROJECT_PROGRESS.md`.

## Coverage map (PRD Part 21 acceptance criteria → phase)

| PRD acceptance area | Phase | Status |
|---|---|---|
| Brand configurable, no hardcoded identity | 0 | ✅ tested |
| Individual membership (register, verify, roles, number, certificate, QR, profile, visibility) | 1–2 | Phase 1 parts ✅ (register, verify, roles, profile, visibility); number/certificate in Phase 2 |
| Organization membership (register, claim, review, representatives, SEO metadata) | 1–2, 4 | ✅ register, review, representatives, edit, departments, basic SEO head; evidence in Phase 2 |
| Scholarly identity (ORCID link, add/claim publications) | 3 | planned |
| Search (find each entity type, filters, pagination, no private leaks) | 4 | planned |
| SEO (SSR, unique metadata, canonicals, sitemaps, noindex private, JSON-LD, redirects, status codes) | 4 | partial (SSR + noindex default tested in Phase 0) |
| Networking (follow, connect, block, report, collaboration, private messages) | 5a / 5c | planned |
| Administration (permissions, verification review, moderation, audit logs, exports, suspension) | 1–2, 5 | ✅ permissions, audit logs, suspension; verification review Phase 2 |
| Security (cross-account access, uploads, rate limits, private documents, secrets, backup restore) | 1–2, launch | ✅ cross-account, uploads, rate limits; private documents Phase 2; backup restore at launch |
