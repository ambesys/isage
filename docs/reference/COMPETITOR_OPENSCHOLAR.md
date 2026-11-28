# 10 — Reference: OpenScholar (openscholar.ai)

Reviewed 2026-11-27 from public pages only (home, Publithon, AIED community home/map/lib/evidence). Tech signals are inferred from page assets.

## What it is

An **AI-assisted evidence/literature workspace** for review teams, policy groups and institutions: plain-language search, AI screening against criteria, extraction tables with confidence scores, Zotero, CSV/JSON/Excel export. It has **"Evidence Communities"**, which are branded topic hubs on subdomains (e.g. AI in Education) fed by nightly OpenAlex sync, with "suggest papers" and "join this team". **Publithon** is a DOI-for-reports flow where AI extracts metadata from the PDF. Built by OpenDevEd / eKitabu. Stack signals: Next.js, Supabase storage, Clerk auth, PostHog. Community library and map pages are mostly client-rendered.

## Overlap vs. our platform

| | OpenScholar | Our platform |
|---|---|---|
| Core | Literature/evidence tooling | Academic **identity**, membership, verification, networking, discovery |
| Profiles, membership numbers, certificates, verification | Not visible | Core |
| Topic communities | Yes (subdomain hubs) | Research groups + topic pages |
| OpenAlex ingestion | Nightly per community | Suggestions + taxonomy, member-confirmed |
| DOI registration | Yes (Publithon) | **Out of scope** (PRD §N) |
| SEO | Server-rendered marketing/community home; client-rendered library | Server-rendered everything public |

They are not direct competitors. OpenScholar's identity layer is thin (Clerk accounts), and that is where our platform sits.

## Ideas worth adopting (proposed, not yet in scope)

1. **Topic hubs** (`/topics/{slug}`) that aggregate members, groups, publications and events per field, with a "suggest a publication" intake. These are our AEO-friendly topic pages (06 §8) with real-content thresholds. *Fits Phase 4/5b.*
2. **"Show your work" provenance:** every imported fact links back to its source record. This is already in the design (provenance + source URL), so make it visible in the UI.
3. **Digests:** weekly email of new members, publications and opportunities in a member's interests (opt-in). *Phase 5a/6.*
4. **Comparison/alternative landing pages** for SEO. Only when factual and maintained. Low priority.

## Not adopting

- AI-extracted metadata without human review (conflicts with our "no unverified academic claims" rule). AI assist could later *pre-fill* forms the member confirms.
- Client-rendered directories (bad for our SEO goals).
- A third-party auth SaaS (Clerk). We keep auth in-app for independence and data control.
