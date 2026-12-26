# SEO / AEO Implementation Plan

## 1. Rendering

- Public pages use Blade SSR, so the full content is in the initial HTML. Vue islands (follow button, autocomplete) are progressive enhancement only and never carry primary content.
- Correct status codes: 200, 301 (slug change, redirects table), 404 (unknown), **410** (deleted entity with tombstone), 403 → rendered as 404 for private profiles to avoid confirming existence, 429, 503 (maintenance with `Retry-After`).
- Full-page cache for anonymous public pages (Redis, 10–60 min, tag-invalidated on entity events). CDN caches with `s-maxage` + `stale-while-revalidate`. Logged-in users bypass.

## 2. SEO service (Seo module)

```php
Seo::for($profile)->resolve()  // → SeoData { title, description, canonical, robots, og*, twitter*, jsonLd[], breadcrumbs[] }
```

Resolution order: per-entity override (`seo_metadata`) → entity-type builder (`ProfileSeoBuilder`, …) → route default (`seo_route_defaults`) → global brand default. One Blade component, `<x-seo :data="$seo"/>`, emits all head tags. Every public controller must return `SeoData`, and a test fails any public route that lacks one.

**Uniqueness:** builders compose from entity facts, e.g. `"{Name} – {Position} at {Institution} | {brand}"`, description from headline + interests + country. Directory pages include filter context and page number (`Researchers in Computer Science, India – Page 3`). The SEO audit job flags duplicates.

## 3. Indexing policy

| Page type | Indexable when | Otherwise |
|---|---|---|
| Individual profile | membership active **and** profile visibility public **and** `indexing_opt_in` **and** completeness ≥ threshold (photo optional; requires headline, ≥1 role, country, ≥1 interest, and affiliation or bio ≥ 200 chars) **and** account age ≥ 7 days **and** no open moderation case | `noindex,follow`. Members-only/private: anonymous users get 404. |
| Organization | claimed + verified. **Unclaimed pages are never indexed** (owner, 2026-12-25) | `noindex`, and left out of sitemaps |
| Journal / publisher | claimed (owner, 2026-12-25) | `noindex` (D6) |
| Publication | metadata_status ≠ disputed **and** ≥ 1 confirmed member author **and** public | `noindex` (pure imports with no member link stay out of the index) |
| Topic page | ≥ N public members or publications (admin threshold) | page returns 404 until then |
| Publications directory and topic pages | never (owner, 2026-12-25): they include members, and works of members, who did not opt in to search engines | `noindex,follow` |
| Research group / Q&A / discussion | public, approved, not reported, ≥ 1 answer (questions) | `noindex` |
| Event / opportunity | approved, not expired. After expiry: stays 200 with "past" label, `noindex` after 90 days | |
| People directories | never (owner, 2026-12-25): they also list members without `indexing_opt_in` | `noindex,follow` |
| Other directory listings | page 1 of unfiltered + curated filtered landing pages (`/universities`, `/researchers?country=in` only if whitelisted) | arbitrary filter combinations: `noindex,follow`, canonical to base |
| Search results, auth, `/app`, `/admin`, `/verify/*` | never (verify configurable) | `noindex` + `X-Robots-Tag` |
| Staging | never | Cloudflare Access login + `noindex` header |

`is_indexable` is **materialised** on each entity, recomputed by listeners on relevant events plus a nightly sweep. Sitemaps, the robots meta tag and search all read this single flag.

**As built (Phase 4 story 6):** each module decides for its own pages: `ProfileSeo`, `OrganizationSeo` and `PublicationSeo` (`indexable()` and `describe()`). The rules are worked out when they are needed, not stored in an `is_indexable` column, so they cannot be out of date. Test data is never indexable. There is no separate Seo module and no per-page override yet. "No open moderation case" has nothing to check until Phase 5. A profile's completeness counts only what visitors can see.

## 4. URL rules

- Stable slugs, lowercase ASCII, transliterated (`Str::slug` + ICU transliterator for non-Latin names), max 80 chars, reserved list checked.
- Username = profile slug. A change goes into `slug_history` → 301. Limited to 2 changes per year.
- Publication / Q&A URLs include a short id (`/publication/01hx3k-deep-learning-for…`). The slug part is cosmetic, and a mismatched slug 301s to the canonical one.
- Trailing-slash and case normalisation middleware (single 301).
- Pagination: `?page=n` with self-referencing canonicals. No `rel=prev/next` dependence.

## 5. Structured data (spatie/schema-org)

| Page | JSON-LD |
|---|---|
| Home | `WebSite` (+ `SearchAction`), `Organization` (the platform: brand from settings) |
| Profile | `ProfilePage` → `mainEntity: Person` (name, jobTitle, affiliation→Organization, sameAs = linked identifiers that are public **and** verified or staff-reviewed, knowsAbout = interests). No email/phone. |
| Organization | `CollegeOrUniversity` / `EducationalOrganization` / `ResearchOrganization` / `Organization` per type; `identifier` (ROR), `url`, `address` if public |
| Journal | `Periodical` (issn, publisher) |
| Publisher | `Organization` |
| Publication | `ScholarlyArticle` / `Book` / `Chapter` / `Dataset` / `SoftwareSourceCode` with `author` (Person, linked to profile URL where confirmed), `datePublished`, `identifier` DOI, `isPartOf` |
| Event | `Event` (+ `eventAttendanceMode`, `location` / `VirtualLocation`) |
| Q&A | `QAPage` → `Question` with `acceptedAnswer` / `suggestedAnswer` (only real content) |
| Discussion | `DiscussionForumPosting` |
| All | `BreadcrumbList` |

Built without a library, in `Modules\Shared\Support\JsonLd`. Nothing is emitted on `noindex` pages. Profiles have no `BreadcrumbList`, because the directory above them is not indexed.

Never emitted: `Review`, `AggregateRating`, invented metrics, unverified indexing claims. A CI test validates JSON-LD against Schema.org shapes for each type using fixtures. The SEO dashboard runs a periodic sample validation.

## 6. Sitemaps

- `/sitemap.xml` is the index. Child files are `/sitemaps/{type}-{n}.xml`, with types: profiles, organizations, journals, publishers, publications, topics, groups, questions, discussions, events, opportunities, static.
- Max 10,000 URLs per file (under Google's 50k / 50 MB limit, which keeps generation memory low). Built by a `low`-queue job that chunks by `id`, streams to storage (`storage/app/sitemaps`) and serves the stored files (gzip).
- Includes only `is_indexable = 1` rows' canonical URLs, with `lastmod = updated_at` of the entity's *public* content (a `public_updated_at` column avoids private edits bumping lastmod).
- Regeneration: nightly full + incremental "dirty type" regeneration every 30 min when entity events marked it dirty. Logged in `sitemap_generations`.

**As built (Phase 4 story 7):** `sitemaps:build` writes every file again each hour at :20. A run writes its own folder on the private disk and then changes one pointer (`sitemaps/current.json`, with the time and the number of addresses). There is no `sitemap_generations` table and no "dirty" tracking. The pages' own `indexable()` rules decide what is listed. Profiles have no `lastmod`, because it would also change with private edits. Topics are left out: they are `noindex`. While the site is hidden, sitemaps return 404. Files are not compressed by the application; the web server or CDN does that.

## 7. robots.txt (generated)

```
User-agent: *
Disallow: /app/
Disallow: /admin/
Disallow: /api/
Disallow: /search
Disallow: /login
Disallow: /join
Disallow: /*?*sort=
Allow: /
Sitemap: https://{APP_URL}/sitemap.xml
```
AI-crawler policy (GPTBot, ClaudeBot, PerplexityBot, Google-Extended, …) is an **admin setting**, since it is a business decision. Two settings: assistants that look pages up are allowed, to support AEO; crawlers that collect pages for training are not (owner, 2026-12-25), because members agree to search engines, not to training; the names are in `config/crawlers.php`. While the site is hidden, `robots.txt` closes nothing, so that crawlers can read `noindex`.

## 8. AEO content patterns

- Every entity page opens with a factual, one-paragraph summary generated from **structured facts only** (template, not LLM). For example: "Dr X is an Associate Professor of Chemistry at University Y (affiliation confirmed March 2026) researching catalysis and green chemistry." Unverified items are phrased as "reports".
- Consistent entity naming, identifiers (ORCID, ROR, ISSN, DOI) visible as text, and in `identifier`. `sameAs` only when public and verified or staff-reviewed (PRD 6.5).
- Internal links: profile ↔ institution ↔ department ↔ publications ↔ co-authors ↔ topics ↔ journals.
- Descriptive `alt` for photos/logos (auto: "Photo of {name}", "Logo of {org}").
- No auto-generated FAQs, no LLM-written filler, no programmatic pages without real records (topic thresholds).

## 9. SEO admin dashboard (data from `seo_audits` + live counts)

Indexable URL counts by type · last sitemap run + status · missing/duplicate titles and descriptions · missing canonicals · redirect chains (> 1 hop) and loops · 404/410 hits from the redirect miss log · JSON-LD validation failures · thin pages excluded (counts by reason). Integrations for Google Search Console and Bing are optional later (credentials by env reference).
