# Project Overview

> **Document map.** Cross-references like "02 §4" or "see 05" refer to the original Phase 0 architecture pack numbering:
> 00 → PROJECT_OVERVIEW · 01/02 → SYSTEM_ARCHITECTURE · 03 → DATABASE_DESIGN (+ DATABASE_ERD) · 04 → NAVIGATION_AND_PERMISSIONS ·
> 05 → MEMBERSHIP_AND_VERIFICATION_WORKFLOWS · 06 → SEO_IMPLEMENTATION_PLAN · 07 → INTEGRATION_SPECIFICATION ·
> 08 → SECURITY_PLAN + DEPLOYMENT_GUIDE · 09 → MODULE_IMPLEMENTATION_PLAN · 10/11 → reference/


**Status:** APPROVED by owner on 2026-11-27 (all recommendations D1–D12 accepted). Phase 0 started.
**Date:** 2026-11-27
**Brand:** iSage, "The Global Society of Scholars" (decided 2026-12-24). Domain isage.org. Every brand value is DB-driven (see `02_SYSTEM_ARCHITECTURE.md §4`) and entered in admin. Config keeps the placeholders **"Academic Network (Placeholder)"** and **"ACNET"**.

## Documents in this pack

| # | File | Covers request item |
|---|------|---------------------|
| 00 | `00_README_AND_DECISIONS.md` | Environment report, decisions needed, conflicts & risks |
| 01 | `01_VERSIONS_AND_ENVIRONMENT.md` | (1) Recommended Laravel/PHP versions, full stack |
| 02 | `02_SYSTEM_ARCHITECTURE.md` | (2) Application architecture, (4) module dependency diagram, branding |
| 03 | `03_DATABASE_DESIGN.md` | (3) ER diagrams + detailed table structure |
| 04 | `04_NAVIGATION_AND_PERMISSIONS.md` | (5) Public sitemap, member/admin navigation, (6) roles & permission matrix |
| 05 | `05_MEMBERSHIP_AND_VERIFICATION_WORKFLOWS.md` | (7) Membership & certificate workflow, (8) verification workflow |
| 06 | `06_SEO_ARCHITECTURE.md` | (9) SEO architecture & indexing policy |
| 07 | `07_INTEGRATION_ARCHITECTURE.md` | (10) External integrations |
| 08 | `08_SECURITY_AND_DEPLOYMENT.md` | (11) Security & deployment plan |
| 09 | `09_DEVELOPMENT_SCHEDULE.md` | (12) Phase-by-phase schedule |
| 10 | `10_COMPETITOR_NOTE_OPENSCHOLAR.md` | Reference review of openscholar.ai (what to borrow / avoid) |
| 11 | `11_COMPETITOR_NOTE_SCHOLAR9.md` | Reference review of scholar9.com (closest comparable; trust positioning) |

When the project repo is created, these will be split/renamed into the 12 documents the PRD lists in Part 22 §D (`PROJECT_OVERVIEW.md`, `DATABASE_DESIGN.md`, …) and kept in sync with the code.

---

## A. Environment inspection (this Mac)

| Item | Found | Assessment |
|---|---|---|
| Project repo | None. `tbd/` contains only `requirement-plan.md` | Greenfield. Nothing to preserve. |
| Location | `~/Projects/academic-network` | Its own repository, outside the IORO workspace: the PRD requires independence from IORO. |
| PHP CLI | 8.2.29 (Homebrew `php@8.2` linked) | **Blocker.** Laravel 13 needs ≥ 8.3. |
| PHP 8.4 | 8.4.10 installed (`php`), running as a brew service, not the CLI default | Use it. Run the project via `/opt/homebrew/opt/php@8.4/bin/php` or a per-project PATH; do **not** relink globally (IORO is on Laravel 10 / PHP 8.2). |
| PHP extensions | bcmath, gd, intl, mbstring, pdo_mysql, sodium, zip, exif, fileinfo, opcache present. **Missing: `redis`, `imagick`** | Use `predis/predis` locally (or `pecl install redis` for 8.4). GD is enough for image resizing. |
| Composer | 2.8.6 | OK |
| MySQL | 9.3.0 (Innovation release), service **stopped** | Works for development, but production target is **8.4 LTS**. Recommend `brew install mysql@8.4` on a separate port, to avoid version-drift bugs. |
| Redis | 8.2.1, running | OK (cache, queues, rate limits). |
| Node / npm | 26.11.1 / 11.1.0 | OK for Vite. |
| Meilisearch | Not installed | Not needed until Phase 4b (start on DB search). |
| Docker | Not installed | Not required; native Homebrew stack is fine. |
| ImageMagick | 7.1 (binary, no PHP ext) | Not required. |

**Production (from PRD):** Linux VPS, Oracle Cloud compatible, modest resources. It shares one Always Free VM with ioro.org, isolated from it (D11 as amended 2026-12-24).

---

## B. Decisions I need from you (essential only)

Each one has a recommendation. You can reply "approve all recommendations" or override by number.

| # | Decision | Recommendation | Why it matters |
|---|---|---|---|
| D1 | Public-page rendering | **Hybrid:** Blade server-rendered public pages (with small Vue islands), Inertia + Vue 3 for the member dashboard and admin. | The PRD requires server-rendered public pages. Inertia SSR would need a Node SSR process kept alive on the VPS. If it crashes, crawlers get empty shells. Blade needs no extra process, makes full-page caching trivial, and shares the same Tailwind tokens so the UI stays coherent. |
| D2 | Admin panel | **Custom admin built with Inertia + Vue** on the same component kit | Keeps one stack and one look. Alternative: Filament (Livewire). It is faster to build, but it is a second frontend stack and harder to make feel like one application. |
| D3 | Public IDs (amended 2026-12-24 and 2026-12-28) | **Random, permanent IDs that carry no meaning.** New IDs use 2-9 and A-Z without B, I, L, O, S, U and Z, so nothing in them is easily misread; older ones used all of Crockford Base32 and stay valid. Uppercase, stored without dashes; the last character is a Luhn mod 32 check. Person 3-3-3, organization 4-4, credential 4-4-4-4. At least 2 letters and 2 digits, an offensive-word blocklist, never reused or changed. Person IDs never start with 0, because ROR IDs do and have the same length. Type and category are fields; the category follows the primary role or organization type, and changes are audited. | Sequential numbers let anyone walk through `/verify` and see how many members exist. **Accepted gap:** the check character misses one kind of typo, swapping a neighbouring 0 and Z, which only older IDs contain. |
| D4 | Verification page privacy (amended 2026-12-24) | `/verify/{ID}` covers people, organizations and credentials. A person's ID shows the name only if they allow it, and never reveals their credential IDs. A credential ID shows the name printed on it. A replaced credential shows "replaced" only. Any case or dashes get a 301 to the canonical address. Rate-limited. | Random IDs stop scraping, but IDs are printed and shared, so the privacy rule stays. |
| D5 | Journals & publishers model | `journals` / `publishers` are **bibliographic venue records** (ISSN-keyed, importable from Crossref). A venue can be **claimed** and linked 1:1 to a verified `organization` profile. | Imported publications reference thousands of venues that will never register. The PRD lists journals as both an organization type and a table. |
| D6 | Unclaimed venue pages | Exist for linking, but are **`noindex` and excluded from sitemaps** until claimed (tightened 2026-12-25: linked content no longer makes them indexable). | Avoids "mass-generated low-value pages" (PRD 10.7). |
| D7 | Minimum age | **16+** to register (configurable). Messaging with members under 18 is disabled. | The PRD includes undergraduate and school-level students. GDPR/COPPA exposure. |
| D8 | ORCID access model | Build the adapter **disabled by default**. Launch with ORCID as a *self-declared, unverified* link. Apply for ORCID **membership (Member API)** before enabling OAuth, because the platform plans future revenue. | ORCID's Public API terms forbid use "in connection with any revenue-generating product or service". See `07 §3`. |
| D9 | Subject taxonomy | Seed from **OpenAlex domains → fields → subfields → topics** (CC0). Admins can add aliases. | The PRD requires a hierarchy but doesn't name a source. Building one by hand is a project in itself. |
| D10 | Launch scope ("initial production release") | **Phases 0–4 + Phase 5a** (follow, connect, block, report, collaboration requests, notifications). Messaging, Q&A, discussions, groups, mentorship, events and opportunities come after launch. | The PRD's own §O list of 12 launch criteria doesn't need them. They carry the highest abuse/moderation load. |
| D11 | Repo & hosting | New git repo `~/Projects/academic-network`; separate domain, mail sender and storage bucket from IORO. **Amended 2026-12-24:** same Oracle Always Free VM as ioro.org, with its own Linux user, database, PHP 8.4 (in containers), `.env`/APP_KEY, Redis, TLS certificate and backups. | PRD Part 1.2 independence; one VM uses the whole free A1 allowance. |
| D12 | Placeholder brand values | Name "Academic Network (Placeholder)", short "ACNET", generic SVG monogram logo. All editable in Admin → Branding. | You asked for a dummy placeholder. |

**Not a code decision, but needed before launch:** the legal entity that owns and operates the platform (data controller for GDPR, signatory for ORCID/Crossref membership, owner of the privacy policy and terms). Independence from IORO is a legal question as well as a technical one.

---

## C. Conflicting, missing or technically risky requirements

### C1. Conflicts inside the PRD

| # | Conflict | Resolution proposed |
|---|---|---|
| 1 | "Vue 3 + Inertia" vs "server-side rendered public pages / avoid client-side rendering" | D1 (hybrid). |
| 2 | Membership number encodes a category (`RS`, `ED`) vs multiple roles and permanent numbers | D3: IDs carry no category. |
| 3 | Public `/verify/{membership-number}` + sequential numbers vs "do not expose unnecessary personal information" | D3 and D4: random IDs plus the name rule. |
| 4 | Journals/publishers are both "organization types" (2.2) and their own tables (12.6) | D5. |
| 5 | `/profile/{username}` **and** `/researchers/{username}` (10.2) produce duplicate content | Single canonical `/profile/{username}`. `/researchers` and `/educators` are directories only. Any `/researchers/{username}` hit gets a 301 to `/profile/…`. |
| 6 | "Featured researchers/institutions" on the homepage vs "no preferential visibility" | Featured = transparent rule-based rotation (complete public profile + at least one verified claim, random daily seed), never paid. The rule is shown in a tooltip. Admin curation only for editorial "spotlights", which are labelled. |
| 7 | "Platform statistics from real records" at launch (near-zero numbers look bad) | Real counts only. Each stat block hides itself until it passes an admin-set threshold. Never fake. |
| 8 | "Expired" membership status vs "initial free membership must not expire" | Status exists in the enum. `memberships.expires_at` stays null. A policy flag controls it. |
| 9 | "Never reuse membership number" vs GDPR erasure | On deletion, anonymise the membership row (name removed, status `deleted`) but keep the number and certificate ID so they're never reissued. `/verify` returns "not valid (record closed)". |
| 10 | Immutable audit logs vs right to erasure | Audit logs store actor/subject IDs, not names or emails. Erasure removes the identity. Logs stay. |
| 11 | "Membership number must not reveal private info" vs sequential numbers that reveal registration order/volume | Resolved by random IDs (D3). |
| 12 | Directories `/universities`, `/colleges`, `/research-organizations` vs `/institutions` | All are filtered views of one organizations index. `/universities` = `/institutions?type=university` with its own canonical, title and H1 (curated landing pages, not crawl traps). |

### C2. Missing from the PRD

1. **Legal operator entity** (see above).
2. **Internationalisation from day 1.** The PRD defers languages to Phase 7, but the platform is international. All UI strings go through `__()` from the start; content stays single-language for now; `hreflang` later.
3. **Name handling.** Non-Latin scripts, transliterations, name variants and family-name-first order. These matter for author matching, slugs (`/profile/{username}` needs transliteration rules) and search. The design adds `name_variants`.
4. **Reserved usernames/slugs** (`admin`, `verify`, `api`, brand words, impersonation of institutions).
5. **Reference data sources:** countries (ISO 3166), languages (ISO 639), time zones (IANA), subject taxonomy (D9), licences (SPDX/CC).
6. **Email provider.** Transactional email deliverability (SPF/DKIM/DMARC on the new domain) is needed before launch. Recommend Amazon SES, Postmark or Resend. Credentials go in env only.
7. **Age policy** (D7).
8. **Retention schedule.** How long verification documents are kept after a decision. Proposed: 90 days after final decision, then purged. Keep the decision record, not the document.
9. **Appeal workflow** for rejected verification and moderation decisions (the PRD mentions appeals only under moderation).
10. **Impersonation/takedown process** for someone else's name or an institution's name, and a DMCA/copyright contact.
11. **Content licence** for user-generated Q&A and discussions (e.g. CC BY-SA) and for abstracts imported from Crossref (some abstracts are copyrighted; store/display only where the licence allows).
12. **Account merge.** Duplicate-account detection exists in the PRD, but there is no merge workflow.
13. **Organization hierarchy.** University → faculty → department → lab. The design covers it with `organization_departments` + `parent_organization_id`.

### C3. Technically risky

| Risk | Impact | Mitigation |
|---|---|---|
| **ORCID terms** (D8) | The PRD's Level 1 verification and import features may not be legally usable under the Public API | Adapter behind a feature flag. Membership application budgeted before Phase 3 goes live. |
| **OpenAlex API access/limits** | Their access model has been changing (API keys / usage tiers) | Re-check the current terms at Phase 3 start. Store the key in env. Cache aggressively. Background jobs only. |
| **Crossref polite pool** | Needs a contact `mailto`. Must be the *new platform's* address, never IORO's | Read from DB branding config (`integration_contact_email`). |
| **Scope** | Around 130 tables and 7 phases. Full PRD scope is 9–12 months for a small team | D10 cuts launch scope to about 5 months. |
| **Author matching false positives** | Wrong publications on someone's profile damages credibility | Never auto-link on name alone. Auto-link only on an ORCID-authenticated match. Everything else is a *suggestion* the member must confirm. |
| **Spam/SEO abuse** | Public UGC plus indexable profiles invite spam profiles that target search engines | New profiles are `noindex` until complete **and** aged ≥ N days **and** have no open reports. Links are `rel="ugc nofollow"`. Rate limits. |
| **Verification document storage** | Holds identity and qualification documents | Private bucket, encrypted at rest + app-level encryption, signed URLs (5 min), access logged, retention purge. |
| **Modest VPS + Meilisearch + PDF + queues** | Memory pressure | MySQL FULLTEXT first (Scout `database` engine), Meilisearch only when justified. DomPDF (no headless Chrome). One queue worker with priorities. |
| **Local MySQL 9.3 vs prod 8.4** | Behaviour drift | Install `mysql@8.4` locally; CI pinned to 8.4. |
| **Inertia v3 is recent (Mar 2026)** | Some ecosystem packages lag | Only used for the dashboard/admin. Minimal third-party Vue deps. |

---

## D. What happens after approval

1. Create the independent repo and scaffold Laravel 13 / PHP 8.4 (Phase 0 build items in `09`).
2. Commit this pack as `/docs` in the 12-file structure.
3. Implement Phase 1 module by module, running tests after each, and report in the format PRD Part 22 §M requires.
