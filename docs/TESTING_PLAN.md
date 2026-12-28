# Testing Plan

## Tooling

| Layer | Tool | Location |
|---|---|---|
| Architecture rules | Pest Arch (`preset()->php()`, `preset()->security()`, module dependency rules) | `tests/Arch` |
| Brand & independence guards | Source scan: no hardcoded brand strings, no publisher names in code | `tests/Arch/BrandIndependenceTest.php` |
| Unit | Pest | `tests/Unit` |
| Feature / HTTP / authorization | Pest + Laravel testing, `RefreshDatabase` | `tests/Feature/{Module}` |
| Database constraints & locking | Pest against **MySQL 8.4** (`phpunit.mysql.xml`, CI service) | CI step "Tests on MySQL 8.4" |
| Concurrency (parallel OS processes) | Pest, MySQL only; commits real data, no `RefreshDatabase` | `tests/Concurrency` (suite listed only in `phpunit.mysql.xml`; skipped on SQLite) |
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
5. Concurrency-sensitive code (public ID allocation) is tested on MySQL with parallel processes.
6. Tests are only reported as passing after they have actually been run, with output quoted in `PROJECT_PROGRESS.md`.

## ROR sync tests (Phase 3)

These use a small fixture dump committed to the repo, a faked Zenodo response and no network:

- No new release: nothing is downloaded or changed.
- Wrong checksum, broken JSON, a missing field or a sharp fall in the record count: the live copy is unchanged and staff are alerted.
- New major schema version: not imported, staff alerted. New minor version: imported.
- Failure during import: the last good copy still answers autocomplete.
- Swap: readers see the old copy or the new one, never a mix (MySQL suite).
- Successors: one, a chain, several, none, a loop, and one that already has its own page.
- Unclaimed organizations update. Claimed ones get a prompt and change only when the representative accepts, or staff do after 60 days. Reminder at 30 days. A verified ROR ID is never moved automatically.
- Running the same import twice changes nothing the second time.
- Autocomplete makes no HTTP request.
- The summary email is sent for every run, including failures.

## Coverage map (PRD Part 21 acceptance criteria → phase)

| PRD acceptance area | Phase | Status |
|---|---|---|
| Brand configurable, no hardcoded identity | 0 | ✅ tested |
| Individual membership (register, verify, roles, number, certificate, QR, profile, visibility) | 1–2 | ✅ (ID allocation, lifecycle, PDF + QR, /verify privacy rules; QR decoded once by hand) |
| Organization membership (register, claim, review, representatives, SEO metadata) | 1–2, 4 | ✅ incl. evidence-based claims, domain checks, invitations; SEO metadata Phase 4 |
| Scholarly identity (ORCID link, add/claim publications) | 3 | ✅ tested with recorded answers |
| Search (find each entity type, filters, pagination, no private leaks) | 4 | ✅ tested |
| SEO (SSR, unique metadata, canonicals, sitemaps, noindex private, JSON-LD, redirects, status codes) | 4 | ✅ tested |
| Networking (follow, connect, block, report, collaboration, private messages) | 5a / 5c | ✅ 5a tested; private messages come in 5c |
| Administration (permissions, verification review, moderation, audit logs, exports, suspension) | 1–2, 5 | ✅ permissions, audit logs, suspension, verification review, membership lifecycle, moderation |
| Security (cross-account access, uploads, rate limits, private documents, secrets, backup restore) | 1–2, launch | ✅ cross-account, uploads (incl. PDF active content), rate limits, encrypted private documents, signed URLs; backup restore at launch |
| Privacy (data export, account deletion) | 2 | ✅ ZIP export with signed link, 14-day cooling-off, anonymisation keeps number reserved |

## Phase 2 notes

- `tests/TestCase.php` fakes the `private_documents` disk for every test, so certificates, evidence and exports never reach the real disk.
- The test configs set `memory_limit=512M`: DomPDF makes the full suite exceed PHP's 128 MB default.
- `issuedMember()` (tests/Helpers.php) creates a member with an issued membership; with the sync queue the certificate PDF is rendered too.
- One-time codes and invitation tokens are read back from faked notifications (`Notification::fake()`), never from the database (only hashes are stored).
- `tests/Concurrency/AllocatorConcurrencyTest.php` starts 6 worker processes (`allocate-worker.php`) that each issue 20 memberships at once, then checks every ID is unique and valid. It runs twice: with the real generator, and with all workers drawing from 400 IDs so that collisions are certain. It also checks the UNIQUE and CHECK constraints. It needs MySQL 8.4 and runs in CI.
- Not automated: visual review of the PDF (checked once by rendering to PNG and decoding the QR code with macOS CoreImage), real e-mail delivery, browser E2E.
