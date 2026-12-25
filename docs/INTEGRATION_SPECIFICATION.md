# Integration Specification

## 1. Layering

```mermaid
flowchart LR
  subgraph Domain
    PUB[Publications] ; ORG[Organizations] ; ID[Identity]
  end
  subgraph Integrations module
    REG[IntegrationRegistry<br/>is_enabled? mode? terms reviewed?]
    subgraph Ports[Contracts]
      WM[WorkMetadataSource]
      OR[OrganizationRegistry]
      IDP[IdentityProvider]
    end
    subgraph Adapters
      ORC[OrcidAdapter]
      CR[CrossrefAdapter]
      ROR[RorAdapter]
      OA[OpenAlexAdapter]
      DC[DataCiteAdapter]
    end
    MAP[Mappers → DTOs<br/>WorkDTO, AuthorDTO, OrgDTO]
    MERGE[MergeService<br/>dedupe + conflict records]
    HTTP[Http client w/ retry, backoff,<br/>per-provider rate limiter, UA + mailto]
  end
  PUB & ORG & ID -->|dispatch jobs| REG
  REG --> Ports --> Adapters --> HTTP
  Adapters --> MAP --> MERGE --> PUB & ORG
```

- Domain modules depend only on **contracts** (`WorkMetadataSource::findByDoi()`), never on a concrete provider. A disabled provider resolves to a `NullAdapter`, so the application works with every integration off.
- All calls run in **queued jobs** (`imports` queue) with `RateLimited` middleware per provider, `tries=5`, exponential backoff, `retryUntil`, and circuit breaking (open after N consecutive failures and surface it in Admin → Integrations).
- User-facing "lookup DOI" is the only near-synchronous path. It dispatches a job and the UI polls (Inertia v3 polling) for up to about 10 seconds, so the request thread never blocks on the provider.
- Each call logs to `integration_sync_logs` (pruned). Raw payloads are kept 180 days in `publication_sources.raw_payload` for debugging/re-mapping.
- HTTP User-Agent: `{brand.short_name}/{version} (+{APP_URL}; mailto:{contact.integration_contact_email})`, built from settings. It is never IORO's address.

## 2. Data principles (PRD 6.4)

Every imported row stores provider, external ID, source URL, imported_at, last_synced_at, provenance, consent (where applicable) and verification status.

**Conflict policy:**
- Member-entered fields are **never overwritten**. Provider values that differ create a `field_conflicts` entry (entity, field, member value, provider value, provider). The member sees "Crossref says the volume is 12; keep yours or accept?".
- Fields that were imported and never edited may auto-update on sync. This is tracked per field by a `field_sources` map (`publication_field_sources(publication_id, field, source, updated_at)`).
- Dedupe keys: DOI (normalised lower-case) > provider IDs (`publication_sources` UQ) > fuzzy title + year + first-author family name, which only produces a *merge suggestion* for staff and is never automatic.

## 3. Provider adapters

### ORCID: built, **disabled by default** (D8)

| Item | Detail |
|---|---|
| Uses | OAuth `/authenticate` (proves iD control → Level 1), read public record (works, employments, educations) with consent, optional write-back (later) |
| Terms risk | ORCID Public API licence is **non-commercial only**: no use "in connection with any revenue-generating product or service". ORCID says commercial service providers must be ORCID members in their own right. Our PRD allows future paid services, so plan for **ORCID membership (Member API)**. |
| Before enabling in prod | 1) Legal entity exists. 2) Review current ORCID terms and record the version and date in `integrations.terms_reviewed_at`. 3) Join ORCID or document a non-commercial basis in writing. 4) Register the client; secrets in env. 5) Pass the sandbox test suite. 6) Record the approved use cases. |
| Flow | Settings → "Connect ORCID" → OAuth (state + PKCE) → callback stores the iD (`linked_identifiers.status = verified`, `source = oauth`) and tokens encrypted in `integration_tokens` → consent screen "Import my works/affiliations?" → `ImportOrcidRecord` job → suggestions the member confirms → Level 1 claim auto-approved. |
| Disconnect | Revoke tokens, keep the iD as self-declared only if the member chooses, and remove the authenticated badge. |
| Without ORCID enabled | Members can type their ORCID iD. It shows as "self-reported", is not used for auto-linking, and has no badge. |

### Crossref
- **Uses:** DOI lookup (`/works/{doi}`), works by ORCID (as matching *hints*), journal (`/journals/{issn}`), member/publisher (`/members/{id}`).
- **Access:** public REST API with `mailto` (polite pool). An optional Metadata Plus token can go in env later.
- **Abstracts:** stored only if Crossref provides them, and displayed with attribution when the licence permits. Otherwise the record shows "Abstract available at publisher".
- **Not built:** DOI deposit/registration. That is out of scope per PRD §N.

### ROR
- **Uses:** organisation search/autocomplete during org registration and affiliation entry; store the `ror` identifier; import name, aliases, types, country, links and relationships (parent/child).
- **Data:** CC0. Option to load the full ROR data dump monthly (scheduled job) into a staging table, so autocomplete is local with no live API calls.

### OpenAlex
- **Uses:** work discovery for "Suggested publications" (by ORCID / name + institution), topic taxonomy seed (D9), institution matching backup.
- **Access:** check current API key requirements and limits at Phase 3 start (their access model has been changing). Key in env, aggressive caching, nightly batch only. Data is CC0.

### DataCite
- **Uses:** dataset/software DOIs (`/dois/{doi}`) when Crossref returns 404 (the DOI registration agency is detected via `doi.org/ra/{prefix}`).

### Google Scholar
- **Never scraped.** Members add a profile URL (`linked_identifiers.type = google_scholar`), shown as a link only.

## 4. Author matching (PRD 6.2)

| Signal | Effect |
|---|---|
| ORCID on the work == member's **authenticated** ORCID | Auto-link `confirmed`, `link_method = orcid_auth` |
| ORCID on the work == member's *self-declared* ORCID | `suggested` (high confidence) |
| Name variant match + affiliation match + co-author already confirmed | `suggested` (medium) |
| Name match only | Not suggested (or only in an opt-in "possible matches" list) |
| Member claims a slot | `claimed`. Visible immediately as "claimed by member", becomes `confirmed` when another signal agrees or a co-author confirms. Disputes go to staff. |
| Member rejects | `rejected` for that profile; never re-suggested |

## 5. Admin → Integrations

Per provider: enabled flag, mode (sandbox/production), terms reviewed date and version, approved use cases text, secret *references* (env var names) with a "present?" indicator (never values), last success/failure, 24-hour call counts, circuit state, sync job list, retry button.
