# 11 — Reference: Scholar9 (scholar9.com)

Reviewed 2026-11-27 from 7 public pages (home, about, docs, journals, network, FAQ, startup-certificate). No login. Everything below describes what those pages showed on that date. Rendering details were not confirmed from raw HTML.

## What it is

A "scholarly social networking platform" (Sequence Research & Development Pvt Ltd, India) for researchers, journals/publishers and institutions. The FAQ says the platform is "completely free". Journal-side services ("Get Scholar Impact Factor", "Index Your Journal") are offered without visible pricing. Sister products (journal management, conferences, DOI) are on separate sites.

**This is the closest comparable product we've reviewed.** It has profiles, journals and institution directories, Q&A, mentorship, reviewer certificates and verification badges.

## Feature comparison

| Feature | Scholar9 (as shown) | Our design |
|---|---|---|
| Free core | Yes ("completely free") | Yes, and paid services may never gate identity |
| Profile verification | Blue tick = verified email + ≥80% profile + LinkedIn URL match. Green "Verify Profile" = ≥70% + degree upload + admin review | **Claim-specific** badges per item (affiliation, degree, ORCID). No single tick (05 §5) |
| Badge criteria | Thresholds differ across pages (50% / 70% / 80%) | One documented policy page; criteria shown in the badge tooltip |
| Membership number + certificate | No membership numbers found. Per-review signed PDF certificates for reviewers | Membership number, certificate PDF with QR, live `/verify` |
| Journals directory | ~31k journals; cards show publisher, est. year, e-ISSN/p-ISSN, subjects; `/journal/{slug}-{id}` | Same card fields (adopt). Unclaimed venues `noindex` until they have real content (D6) |
| Indexing / impact factor | Indexer logo strip; journal "Scholar Impact Factor" and "Index Your Journal" offered as services | **Never.** No impact factors, no rankings, indexing claims shown only after verification (03 §6 `journal_indexing_claims`) |
| Metrics on profiles | Homepage sample profile shows citations and h-index without a source label | Citation data only from a named source, with attribution, and never used for ranking (PRD 9.3) |
| Public counters | About page and homepage show different figures (e.g. 2,044 researchers vs "125,000+") | Live DB counts only, hidden below a threshold (00 §C1-7) |
| Mentorship ranking | "Top Mentor" tied to paid bookings | Ranking never influenced by payment |
| User-added orgs | Inactive until manual review | Same (proposed orgs not public until claim approved) |
| Networking | Feed, polls, Q&A, mentorship, internal mail | Connections, collaboration requests, groups, Q&A. **No general social feed** (PRD: avoid social-media feel) |

## Borrow

1. **Explicit "free" promise** stated plainly on Membership/FAQ pages.
2. **Journal card fields:** publisher, e-ISSN/p-ISSN, subjects, established year.
3. **Visible verification checklist** in the member dashboard ("3 of 5 steps done → what each badge means").
4. **Reviewer contribution certificates** (Phase 6 idea): a certificate for verified peer-review activity, issued only when the journal confirms it (org rep confirmation), verified through the same `/verify` system.
5. **Clear disclaimer** that listing a journal ≠ endorsement or ownership. Add to journal pages.

## Avoid (credibility positioning)

The trust gaps listed above are where an independent, evidence-based platform can stand out:
- No unlabelled sample/illustrative profiles or metrics on marketing pages. Demo content must be labelled "Example".
- No indexer logos or "indexed in" marks without per-journal verification.
- No selling of impact factors, indexing or badges.
- No conflicting public numbers.
- Social-account matching (e.g. LinkedIn URL) is not treated as verification. It proves nothing about academic claims.

## Design changes this suggests

- Add a public **"How we verify"** page with the exact badge rules (already in sitemap as `/verification-policy`; make it a launch requirement).
- Add a **"What we never do"** section to About/Membership: no paid badges, no impact factors, no rankings, no fabricated counts. This sets the product apart from competitors and supports AEO.
- Add the reviewer-certificate idea to the Phase 6 backlog.
