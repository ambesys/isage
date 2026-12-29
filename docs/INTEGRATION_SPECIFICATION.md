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
      GL[GleifAdapter]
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
| Uses | OAuth `openid` (same rights as `/authenticate`; proves iD control → Level 1), read public record (works, employments, educations) with consent, optional write-back (later) |
| Terms risk | ORCID Public API licence is **non-commercial only**: no use "in connection with any revenue-generating product or service". ORCID says commercial service providers must be ORCID members in their own right. Our PRD allows future paid services, so plan for **ORCID membership (Member API)**. |
| Before enabling in prod | 1) Legal entity exists. 2) Review current ORCID terms and record the version and date in `ORCID_TERMS_REVIEWED_ON`. 3) Join ORCID or document a non-commercial basis in writing. 4) Register the client; secrets in env. 5) Pass the sandbox test suite. 6) Record the approved use cases. 7) Set `ORCID_ENVIRONMENT=production`, both keys, and `ORCID_TERMS_REVIEWED_ON`, then `php artisan config:cache`, and switch it on in Admin → Settings → Services. The live site refuses the sandbox. 8) Register the exact callback address, `https://<domain>/app/orcid/callback`. 9) Update the privacy page (what we receive and keep) and \"Identity linked\" on the verification policy page. 10) Follow ORCID's display guidelines: official icons, full address, and \"(unauthenticated)\" after iDs that members typed. |
| Flow (built in story 11, off) | Profile → Identifiers → "Connect ORCID" → ORCID sign-in with a one-time state (10 minutes, tied to the member) → the server exchanges the code with the client secret → the iD is stored (`status = verified`, `source = oauth`) → the `orcid_control` claim is approved (level 1). Scope `openid` with `prompt=login`: the iD only, and ORCID always asks who is signing in, so a session left open on a shared computer is never used silently (2026-12-27). **The access token and the name are not stored.** PKCE is not used, because ORCID does not document it (checked 2026-12-25). |
| Not built | Importing works and affiliations, and write-back. Suggested publications already use the iD (OpenAlex). |
| Sign in and sign up (2026-12-27) | "Sign in with ORCID" on `/login` uses the same callback address and the same one-time state. Only an iD that is connected and proven opens an account; a typed one never does. Two-factor sign-in still follows. If no account has the iD and sign-ups are open, the visitor gets the normal sign-up form, and the iD is connected when the account is created. ORCID gives us no e-mail address, so the form is still needed. |
| One owner | A proven iD belongs to one account. Others who typed it are hidden and told to check it; they show again when the proof ends. A second account that proves the same iD is refused. |
| Authorship | A proven iD does not confirm authorship by itself, because publishers sometimes record a wrong iD. Staff see that the iD is proven. Automatic confirmation is an open decision. |
| Disconnect | The member can keep the iD as self-reported or remove it. The badge ends at once. There is no token to revoke; the member can also remove the platform in their ORCID account settings. Disconnecting works while ORCID is off. |
| Fill a profile (2026-12-28) | Only for a member with a proven iD, and only when they ask: `GET pub.orcid.org/v3.0/{iD}/record`, no token, public items only. The result goes to the review page of `/app/profile/import` and is not stored. A ROR ID in the record links the institution. |
| Without ORCID enabled | Members can type their ORCID iD. It shows as "self-reported", is not used for auto-linking, and has no badge. |

### Crossref
- **Uses:** DOI lookup (`/works/{doi}`), works by ORCID (as matching *hints*), journal lookup by ISSN (`/journals/{issn}`), member/publisher (`/members/{id}`).
- **Access:** public REST API with `mailto` (polite pool). An optional Metadata Plus token can go in env later.
- **Built (story 7):** `PublicationRegistry` asks Crossref, then DataCite if Crossref does not know the DOI. It runs in the request with a 6-second limit per registry, not in a queued job as section 2 describes. Only the fields that are used are cached, for 7 days.
- **Abstracts:** not imported by default. An abstract is stored and shown, with attribution, only if its licence clearly allows it. Otherwise the record links to the publisher. Crossref's CC0 statement does not cover abstracts.
- **Not built:** DOI deposit/registration. That is out of scope per PRD §N.

### ROR
- **Uses:** organisation autocomplete during org registration and affiliation entry; work-email domains (PRD 5.1); store the `ror` identifier; import name, aliases, types, country, city, domains, links and relationships.
- **Data:** CC0. The full dump is imported into a local copy and refreshed monthly.
- **Identifier format:** always the full URL (`https://ror.org/…`). Organization pages show it in full, linked to its ROR record. The organization's name is never the link to ROR. If the ROR icon is used, it is an unaltered official file at least 16 px high.
- **Text:** ror.org's own site text is CC BY 4.0. Do not copy it.
- **Autocomplete** reads the local copy only, never the live API.
- **Search order:** an exact name, alias or acronym first, then matches in the main name, then other names. Within each group, institutions with the most related ones come first.
- **Live API (not built yet):** only a fallback for one ROR ID that is missing from the local copy, in a queued job.
- **Client ID:** ROR has paused registration (checked 2026-12-25). Send the `Client-Id` header once registration reopens and we have one. The value lives in `.env`.

#### Monthly ROR sync (Phase 3)

A scheduled command (`php artisan ror:sync`, on the 20th of each month), one run at a time. It runs as its own process because it takes longer than a queued job may. Built in the Integrations module; step 6 is `FollowRorChanges` in Organizations.

An organization page is created only when a member first picks that institution. All records are searchable without one. No import ever creates a member or a profile.

1. **Check for a release.** Ask Zenodo for the latest version of the ROR dataset (DOI `10.5281/zenodo.6347574`, which always points to the newest). If it is the version already imported, stop.
2. **Download** to private storage and verify it:
   - The checksum matches the one Zenodo publishes (currently MD5).
   - The JSON parses, and every record has an ID, a status and a name.
   - The record count is plausible. A fall of more than 5% (a config value) stops the import.
3. **Check the schema version** on the records. A new major version (today 2.x) is not imported, and staff are alerted. A new minor version is imported and noted in the summary.
4. **Import** into a staging table.
5. **Swap** staging and live in one atomic step (`RENAME TABLE` on MySQL). Keep the previous copy for rollback (`php artisan ror:rollback`). The schedule does not import a rolled-back release again.
6. **Update linked organizations** (table below), in the same process so that the summary can report it. It also runs when there is no new release, which makes good an earlier failure. Running it twice changes nothing the second time.
7. **Email staff a summary:** version, records added, changed and retired, references moved, items for review, and any error. A run that finds no new release also sends one.

**If any step before the swap fails,** the live copy is untouched, staging is emptied and staff are alerted.

| Case | What happens |
|---|---|
| Unclaimed organization | Updates automatically. Fields edited by staff are kept, and the difference is recorded as a conflict (section 2). |
| Claimed organization | Nothing changes. The representative sees "ROR update available", compares the fields and accepts or declines each one. A declined value is not offered again until ROR changes it. After 30 days without a decision they get one reminder. After 60 days it also goes to the staff queue; representatives can still answer. **Nothing is ever accepted automatically on a claimed page.** After a decline, ROR's version is kept next to the organization's own, visible to staff only. |
| Retired record (inactive or withdrawn), one successor | Follow the links until an active record is reached. Move the references, keep the old ROR ID in the history and flag the change for review. |
| Retired record, several successors | Do not guess. Staff choose. |
| Retired record, no successor, or a chain that loops or ends in a retired record | Keep the reference, mark it "retired in ROR" and flag it for review. |
| Verified or staff-reviewed ROR ID on a claimed organization | Never moved automatically. The representative is prompted and staff review it. |
| Successor already has its own organization page | Never merged automatically. Staff can merge the two pages in Admin → Organizations. |
| Email domain removed from ROR | No new confirmations with it. Existing ones run to their normal expiry. |

These cases are real. In release v2.17 (2026-12-14), 3,955 of 153,858 records are inactive or withdrawn: 2,522 have one successor, 52 have several and 1,381 have none. For 81 of the 2,522, the successor is itself retired.

**Email domains in ROR:** about a third of active records list one (56% of education records). Some domains sit under another organization's domain, so match against the institution the member chose and never guess the institution from the email alone.

### OpenAlex
- **Uses:** journal lookup by ISSN; work discovery for "Suggested publications" (by ORCID / name + institution), topic taxonomy seed (D9), institution matching backup.
- **Access:** free API key in `.env`, aggressive caching, nightly batches, and a daily spending stop inside the free allowance ($1 a day with a key when checked on 2026-12-25). Rechecked at story 9: about 1,000 list requests a day without a key and 10,000 with a free key; looking up one work by DOI is free. `OPENALEX_PER_DAY` stops us at 900 by default. Data is CC0.

### DataCite
- **Uses:** dataset/software DOIs (`/dois/{doi}`) when Crossref returns 404 (the DOI registration agency is detected via `doi.org/ra/{prefix}`).

### Journals by ISSN
1. Test the ISSN check digit offline. Stop if it is wrong.
2. Look it up in the local copy of Crossref's title list. If it is not there, or two titles share it, ask Crossref, then OpenAlex.
3. Show a link to the ISSN Portal. Its API is paid, so it is never called.

A match proves that the ISSN exists. It says nothing about who owns the journal or how good it is.

**Local journal list** (`Modules\Integrations\Journals`). `journals:sync` runs monthly. It downloads Crossref's title file (`titleFile.csv`, about 55 MB, renewed by Crossref every day), keeps the title, publisher and ISSNs of journals with a valid ISSN (about 142,000 of 186,000 on 2026-12-26), and swaps the tables. A broken file, other columns or a fall of more than 5% leaves the old copy in use and tells staff. It serves title suggestions and ISSN checks only: it creates no pages, and results are ordered by how well the title matches, never by publisher.

**Built (story 6)** in `Modules\Integrations\Registries`. A lookup outside runs only when a person presses the button, with a 6-second limit per registry. If one registry does not answer and the other does not know the ISSN, the member sees "did not answer", never "not found".

### GLEIF
- **Uses:** company search during organization registration (built, story 6). Not during affiliation entry yet. Store the `lei` identifier after an offline check-digit test (ISO 7064 mod 97-10).
- **Access:** public API, no key, CC0. Stay under 60 requests a minute and cache results.
- **Sole traders** (category `SOLE_PROPRIETOR`) are never shown: those records are about a person.
- **Alongside:** ROR's company records, from the local copy. Free text is always allowed.

### Cloudflare country
- **Uses:** pre-fills the country at sign-up from the `CF-IPCountry` header (PRD 4.1).
- **Trust:** the main Nginx passes the header only for connections that come from Cloudflare. `XX` and `T1` count as unknown.
- **Stored:** nothing. It never blocks a sign-up.

### Backlog
- **eduGAIN or InAcademia:** institutional login.
- **ORCID trusted affiliations:** after ORCID membership (D8).
- **Geoapify:** address autocomplete for organizations. Recheck the storage and attribution terms first.
- **IPinfo Lite:** flagging data-centre and VPN sign-ups. Build only if abuse appears.

### Google sign-in
- **OpenID Connect**, scopes `openid email profile` only, with state, nonce, PKCE and `prompt=select_account`. No access token is kept.
- **Address to register at Google:** `{APP_URL}/login/google/callback`, one for each address. For the public site: `https://isage.org/login/google/callback`, with a new secret.
- **Keys:** `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET` in `.env`, then the switch in Admin → Settings.
- **Before launch:** at Google, set the app name, logo, home page, privacy page and terms page, and publish the app. Until then only listed test users can sign in.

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
