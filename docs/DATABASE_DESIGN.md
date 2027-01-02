# Database Design

MySQL 8.4, InnoDB, `utf8mb4` / `utf8mb4_0900_ai_ci`, strict mode. All times are UTC `TIMESTAMP`/`DATETIME(6)`. User-facing time zones are stored separately.

## 0. Conventions

| Convention | Rule |
|---|---|
| Primary key | `id BIGINT UNSIGNED AUTO_INCREMENT`. Internal only, never in URLs or the API. |
| Public ID | `ulid CHAR(26) UNIQUE` on every entity exposed publicly or via the API. |
| Slugs | `slug VARCHAR(191) UNIQUE` (per type). Old slugs go to `slug_history` and produce a 301. |
| Timestamps | `created_at`, `updated_at` on all tables except pure pivots and append-only logs (`created_at` only). |
| Soft deletes | `deleted_at` on user-owned content and core entities (marked **SD**). Never on logs, the public ID register or audit tables. |
| Status | MySQL `VARCHAR(32)` backed by PHP enums (not DB ENUM), so adding states doesn't need an `ALTER`. |
| FKs | Always declared. `ON DELETE RESTRICT` by default. `CASCADE` only for pure child/pivot rows. `SET NULL` for optional references. |
| Visibility | `visibility VARCHAR(16)` = `public / members / connections / private`. |
| Provenance | `source VARCHAR(32)` (`member`, `orcid`, `crossref`, `ror`, `openalex`, `datacite`, `admin`), `source_record_id`, `imported_at`, `last_synced_at`. |
| JSON | Only for genuinely free-form data: provider raw payloads, template layout config, audit diffs. Never for relations. |
| Demo data | Seedable tables carry `is_demo TINYINT(1) DEFAULT 0`. Production refuses to seed demo data. |

Legend: **PK** primary key · **UQ** unique · **FK→** foreign key · **IX** index · **FT** fulltext · **SD** soft deletes · `?` nullable.

---

## 1. Identity & accounts

```mermaid
erDiagram
  users ||--o| individual_profiles : has
  users ||--o{ user_academic_roles : holds
  academic_roles ||--o{ user_academic_roles : ""
  users ||--o{ model_has_roles : "admin roles (spatie)"
  roles ||--o{ role_has_permissions : ""
  permissions ||--o{ role_has_permissions : ""
  users ||--o{ linked_identifiers : links
  users ||--o{ user_consents : gives
  users ||--o{ user_preferences : sets
  users ||--o{ user_sessions : ""
  users ||--o{ blocks : blocks
```

```
users  (SD)
  id PK · ulid UQ
  email varchar(254) UQ            -- private, never public
  email_verified_at ?
  password varchar(255)            -- argon2id/bcrypt via Hash
  has_password bool default true   -- false: joined with Google or ORCID; the password is a random one that nobody knows
  two_factor_secret ? (encrypted) · two_factor_recovery_codes ? (encrypted) · two_factor_confirmed_at ?
  account_type varchar(16)         -- individual | organization_rep (all orgs are managed by individual users)
  status varchar(16) IX            -- active | suspended | deactivated | pending_deletion | anonymized
  suspended_until ? · suspension_reason ?
  locale varchar(10) · timezone varchar(64)
  date_of_birth_confirmed_adult tinyint  -- age attestation flag (we do NOT store DOB unless required)
  last_login_at ? · last_login_ip_hash ?  -- keyed hash; cleared after 90 days
  registration_ip_hash ? (cleared after 90 days) · registration_risk_score ?
  remember_token ?
  is_demo · timestamps · deleted_at

academic_roles                     -- the 28 PRD roles; admin-editable reference data
  id PK · code varchar(48) UQ · name · role_group varchar(16) IX   -- researcher | educator | student | editorial | professional | other
  sort_order · is_active · timestamps

user_academic_roles                -- multi-role pivot
  user_id FK→users CASCADE · academic_role_id FK→academic_roles
  is_primary tinyint · started_at ? · timestamps
  PK(user_id, academic_role_id) · IX(academic_role_id)

roles / permissions / model_has_roles / model_has_permissions / role_has_permissions
  -- spatie/laravel-permission, guard "web"; PLATFORM admin roles only (see 04)

linked_identifiers                 -- Phase 3 (PRD 6.5). Replaces profile_links; types and checks live in config/identifiers.php
  id PK · ulid UQ · user_id ? FK→users CASCADE · organization_id ? FK CASCADE   -- exactly one is set
  type varchar(32) · value varchar(500) (normalised) · label ? · sort_order
  status varchar(16)               -- self_reported | imported (page made from the registry; no verified mark) | verified | staff_reviewed | disputed (another holder; hidden) | rejected (hidden)
  visibility · source varchar(32)  -- member | oauth | registry | staff
  verified_at ? · verified_by ? FK→users · review_note ? (why staff declined it)
  exclusive_key varchar(64) ? UQ   -- "orcid:…", "ror:…", "issn:…" or "lei:…" once imported, verified or staff-reviewed, else NULL
  timestamps
  UQ(user_id, type, value_hash) · UQ(organization_id, type, value_hash)         -- value_hash = SHA-256 of value
  -- The UNIQUE exclusive_key gives each ORCID, ROR, ISSN and LEI one owner (print and online ISSN share the key).
  -- ROR values are stored as full URLs (https://ror.org/…).

sign_in_accounts                   -- user_id FK, provider (google), subject; UQ(provider, subject), UQ(provider, user_id). Only the account number is kept
email_changes                      -- ulid, user_id FK, old_email, new_email, status (pending|confirmed|cancelled|undone), expires_at (24 h), undo_until (7 days),
                                   -- confirmed_at?, undone_at?. Deleted 30 days after undo_until. The old address stays reserved until undo_until
user_consents                      -- append-only
  id PK · user_id FK→users · consent_type varchar(48)   -- terms, privacy, marketing_email, orcid_import, indexing
  document_version varchar(32) · granted tinyint · ip_hash ? · user_agent_hash · created_at
  -- ip_hash is a keyed hash, cleared after 90 days (the only update allowed). Date and policy version stay.

user_preferences
  user_id PK/FK · indexing_opt_in tinyint DEFAULT 0 · messaging_policy varchar(16)  -- everyone|members|connections|none
  show_in_directories tinyint · default_visibility · timestamps

user_sessions                      -- Laravel DB/Redis sessions; table if DB driver used
password_reset_tokens · personal_access_tokens (Sanctum) · failed_jobs · job_batches  -- framework tables
```

## 2. Membership & certificates

```mermaid
erDiagram
  membership_types ||--o{ memberships : classifies
  users ||--o| memberships : "individual member"
  organizations ||--o| memberships : "org member"
  public_ids ||--o| memberships : "reserves ID"
  public_ids ||--o| membership_certificates : "reserves ID"
  memberships ||--o{ membership_certificates : issues
  certificate_templates ||--o{ membership_certificates : renders
  memberships ||--o{ membership_status_history : logs
  membership_certificates ||--o{ certificate_verifications : "verified by public"
```

```
membership_types
  id PK · code varchar(8) UQ       -- RS, ED, ST, PR (individual categories) | UN, CO, SC, RI, JR, PB, SO, OR (org)
  name · holder_type varchar(16)   -- individual | organization
  description · is_active · sort_order · timestamps

public_ids                         -- Platform module; append-only register of every ID ever issued (D3)
  id PK · value varchar(16) UQ     -- uppercase, no dashes
  kind varchar(16) IX              -- organization | person | credential
  format_version tinyint · created_at

memberships  (SD-not used: never deleted, only anonymized)
  id PK · ulid UQ
  holder_type varchar(16) · user_id ? FK→users UQ · organization_id ? FK→organizations UQ
  CHECK (exactly one of user_id / organization_id)
  membership_type_id FK            -- category; follows the primary role / organization type (D3)
  public_id varchar(16) UQ         -- immutable once set; NULL while pending
  status varchar(16) IX            -- pending | active | suspended | revoked | expired | closed
  activated_at ? · expires_at ? (NULL for free tier) · closed_at ?
  display_name_snapshot ?          -- name at time of issue (anonymized on deletion)
  linkedin_reminders · linkedin_reminded_at ? · linkedin_reminder_ended_at ?   -- the LinkedIn popup on Home: at most 3 times, 14 days apart
  timestamps

membership_status_history          -- append-only, audit
  id PK · membership_id FK · from_status ? · to_status · reason_code · reason_text ?
  actor_user_id ? FK→users · created_at

certificate_templates
  id PK · ulid · name · holder_type · membership_type_id ? FK
  version int · layout json        -- blocks, fonts, colours; brand values resolved at render
  body_text text                   -- with placeholders {member_name} {id_label} {member_id} {issue_date}
  disclaimer_text text             -- PRD 4.5 disclaimer; required, non-empty
  is_active · created_by FK→users · timestamps

membership_certificates
  id PK · ulid UQ (internal) · public_id varchar(16) UQ (printed on the PDF and in the QR)
  revision int                     -- raised by a rebuild; ID and issue date stay
  membership_id FK · certificate_template_id FK
  issued_at · status varchar(16) IX  -- valid | superseded | revoked
  revoked_at ? · revoke_reason ?
  pdf_path ? (private disk) · pdf_sha256 ? · generated_at ?
  name_on_certificate · category_on_certificate · roles_snapshot json   -- what was printed
  timestamps
  IX(membership_id, status)

certificate_verifications          -- lightweight log of public lookups (rate-limit + abuse analytics)
  id PK · membership_id ? FK · certificate_id ? FK · lookup_key_hash · via varchar(8) (web|api)
  result varchar(16) · ip_hash · created_at   -- retained 90 days
```

**Allocation algorithm** (inside `IssueMembership` action):
```
DB::transaction:
  repeat (max 20): id = random well-formed ID; INSERT IGNORE INTO public_ids; stop when 1 row was inserted
  membership.public_id = id
  membership.status = active; save  -- UQ constraint is the final guard
  history row; audit row
after commit: dispatch GenerateCertificate job
```
The unique index decides who gets an ID. The transaction retries on a deadlock (up to 5 times), which two processes drawing the same ID can cause on MySQL. An ID is never reused.

## 3. Organizations

```mermaid
erDiagram
  organization_types ||--o{ organizations : types
  organizations ||--o{ organizations : "parent_of"
  organizations ||--o{ linked_identifiers : has
  organizations ||--o{ organization_domains : owns
  organizations ||--o{ organization_departments : contains
  organizations ||--o{ organization_members : "representatives"
  users ||--o{ organization_members : ""
  organizations ||--o{ organization_claims : "claimed via"
  users ||--o{ organization_claims : submits
  organizations ||--o{ organization_affiliations : "people affiliated"
  users ||--o{ organization_affiliations : ""
  organizations ||--o{ organization_relations : relates
  organizations ||--o| journals : "venue profile"
  organizations ||--o| publishers : "publisher profile"
```

```
organization_types
  id PK · code UQ (university, college, school, research_institute, research_center, laboratory, academic_society,
  professional_association, scholarly_association, academic_journal, journal_publisher, publishing_house,
  research_organization, educational_organization, conference_organization, consortium, think_tank, other)
  name · schema_org_type (CollegeOrUniversity|EducationalOrganization|ResearchOrganization|Organization|...)
  profile_sections json            -- which type-specific sections render (flexible config, OK as JSON)
  timestamps

organizations  (SD)
  id PK · ulid UQ · slug UQ
  official_name varchar(300) · short_name ? · organization_type_id FK IX
  parent_organization_id ? FK→organizations SET NULL   -- faculty under university, lab under institute
  description text ? · country_code char(2) IX · region ? · city ?
  website_url ? · address ? · established_year smallint ?
  logo_media_id ? FK→media
  status varchar(16) IX            -- draft | unclaimed | claimed | active | suspended
  verification_status varchar(16) IX  -- unverified | pending | verified | revoked
  verified_at ? · created_via varchar(16)  -- registration | ror_import | admin · merged_into_id ? FK→organizations  -- set on a soft-deleted duplicate
  ror_values json ?                -- what ROR said when last applied or offered
  source/provenance columns · is_demo · timestamps · deleted_at
  FT(official_name, short_name, description)

organization_domains
  id PK · organization_id FK CASCADE · domain varchar(191) UQ
  verification_method varchar(16) (dns_txt|email|admin) · verified_at ? · is_primary
  timestamps
  -- freemail domains (gmail.com…) rejected by a blocklist table: email_domain_blocklist(domain UQ)
  -- shared/free hosting domains (github.io, wixsite.com…) rejected by a list in config

organization_affiliation_domains   -- Phase 3 (PRD 5.1): accepted for work email, proves nothing about control of the page
  id PK · ulid UQ · organization_id FK CASCADE · domain varchar(191) IX · status varchar(16) (pending|approved|declined)
  decided_by ? FK→users · decided_at ? · timestamps
  UQ(organization_id, domain)
  -- Separate from organization_domains, whose UNIQUE domain would let a ROR import block a real claim.
  -- Domains in ROR are read from ror_records, so one removed there stops working at once. They are not copied here.
  -- ROR lists some domains for more than one organization, so domain alone is not unique.

affiliation_domain_requests        -- members waiting for the staff answer; emptied once they have it
  affiliation_domain_id FK CASCADE · user_id FK CASCADE · PK(both)

ror_records                        -- Phase 3: local copy of the ROR dump, replaced monthly by an atomic swap
  ror_id varchar(64) PK (full URL) · status IX (active|inactive|withdrawn) · name · names_search text (FT)
  types json · country_code char(2) IX · city ? · domains json · links json · relationships json · record_hash
  -- ror_records_staging and ror_records_previous have the same shape. No foreign keys point here, so the swap is safe.

crossref_journals                  -- local copy of Crossref's title list, replaced monthly by an atomic swap
  id PK (Crossref's number) · title(300) IX FULLTEXT · publisher ? · issn_print ? IX · issn_online ? IX
  -- crossref_journals_staging has the same shape. For suggestions and ISSN checks only: it never creates a page.

ror_imports                        -- one row per run
  id PK · version · schema_version · checksum · status (no_change|imported|failed|blocked_schema)
  counts json · error ? · started_at · finished_at ?

ror_update_proposals               -- "ROR update available" prompts and staff review items
  id PK · ulid UQ · organization_id FK CASCADE · audience (representative|staff) · kind (fields|moved|successor|retired) · changes_hash
  changes json · status (pending|accepted|declined|superseded) IX · decided_by ? FK→users · decided_at ? · asked_at · reminded_at ? · escalated_at ? · timestamps

organization_members               -- authorised representatives (org-scoped roles)
  id PK · organization_id FK CASCADE · user_id FK CASCADE
  role varchar(16)                 -- owner | admin | editor | viewer
  granted_via varchar(16) (claim|invite|admin) · granted_by ? FK→users · claim_id ? FK
  status (active|revoked) · timestamps
  UQ(organization_id, user_id)

organization_claims
  id PK · ulid · organization_id ? FK (NULL = request to create new org) · claimant_user_id FK
  proposed_org_data json ?         -- only for "create new" claims before org row exists
  claimant_position · claimant_work_email ? · work_email_verified_at ?
  verification_request_id FK→verification_requests   -- evidence & review handled by Verification module
  status (submitted|under_review|more_info|approved|rejected|withdrawn) · decided_at ?
  timestamps

organization_departments           -- lightweight sub-units without full profiles
  id PK · ulid · organization_id FK CASCADE · parent_department_id ? FK self
  kind varchar(16) (faculty|school|department|centre|lab|program) · name · slug · description ?
  timestamps · UQ(organization_id, slug)

organization_affiliations          -- person ↔ org (current/past), the thing Level-2 verifies
  id PK · ulid · user_id FK · organization_id ? FK · department_id ? FK
  organization_name_text ?         -- free text when org not in DB yet
  position_title · employment_type ? · start_date ? · end_date ? · is_current
  visibility · verification_status (self_declared|pending|confirmed|revoked) · verified_claim_id ? FK
  timestamps · IX(organization_id, is_current) · IX(user_id)

organization_relations
  id PK · from_org_id FK · to_org_id FK · relation (partner|member_of|affiliated|publishes) · timestamps
  UQ(from_org_id, to_org_id, relation)

organization_programs (Phase 4+)   -- academic programs: org_id, department_id?, name, level, url
organization_announcements (Phase 6) -- org news: org_id, title, body, published_at, status, SD
```

`organization_profiles` from the PRD is merged into `organizations` + type-specific extension tables (`journals`, `publishers`). Type-specific sections are configured in `organization_types.profile_sections`.

## 4. Verification (claim-specific)

```mermaid
erDiagram
  verification_requests ||--o{ verification_claims : contains
  verification_claims ||--o{ verification_evidence : "supported by"
  verification_claims ||--o{ verification_reviews : "decided by"
  verification_claims ||--o{ verification_events : "history"
  users ||--o{ verification_requests : submits
```

```
verification_requests
  id PK · ulid UQ · requester_user_id FK · subject_type (user|organization) · subject_id
  kind varchar(24)                 -- identity_link | affiliation | credential | organization | journal | publisher
  status (draft|submitted|under_review|more_info_requested|decided|withdrawn) IX
  submitted_at ? · assigned_reviewer_id ? FK→users · sla_due_at ?
  timestamps

verification_claims                -- ONE specific assertion each
  id PK · ulid · verification_request_id FK CASCADE
  claim_type varchar(32)           -- email_domain, orcid_control, affiliation, appointment, degree, professional_cert,
                                   -- org_existence, org_representative_authority, journal_issn, publisher_identity
  claimable_type · claimable_id    -- polymorphic target: organization_affiliations, academic_qualifications, organizations, journals...
  claim_summary varchar(300)       -- human-readable "Assistant Professor, Dept X, Univ Y, 2021–present"
  status (pending|approved|rejected|more_info|revoked|expired) IX
  level tinyint                    -- 0..3 per PRD 5.1 (org claims use 'O')
  scope_note ?                     -- what exactly was confirmed (PRD "set verification scope")
  approved_at ? · review_due_at ? · expires_at ? · revoked_at ?
  timestamps · IX(claimable_type, claimable_id)

verification_evidence              -- files and non-file evidence
  id PK · ulid · claim_id FK CASCADE · evidence_type (document|work_email|dns_txt|official_url|rep_confirmation|orcid_oauth)
  file_path ? (private disk, encrypted) · original_name_enc ? · mime · size · sha256
  scan_status ? (waiting|clean|infected; empty = not scanned) · scanned_at ?
  url ? · note ?
  uploaded_by FK→users · purge_after date ? · purged_at ?
  timestamps

verification_reviews
  id PK · claim_id FK · reviewer_user_id FK · decision (approve|reject|request_info|revoke)
  reason_code · public_reason ? (shown to member) · internal_note ? (staff only)
  created_at

verification_events                -- append-only timeline incl. system events (email verified, evidence viewed)
  id PK · claim_id FK · event · actor_user_id ? · meta json ? · created_at

verification_reason_codes          -- admin-managed list of reasons (replaces PRD "verification_statuses")
  id PK · code UQ · applies_to · label · is_active
```

**Badge derivation** is computed per claim, never per user. A profile shows e.g. "Affiliation confirmed: Univ Y (2026-03)" next to *that* affiliation only.

## 5. Profiles & academic information

```mermaid
erDiagram
  users ||--|| individual_profiles : ""
  individual_profiles ||--o{ profile_section_visibility : ""
  individual_profiles ||--o{ profile_contacts : ""
  individual_profiles ||--o{ name_variants : ""
  users ||--o{ academic_qualifications : ""
  users ||--o{ professional_experiences : ""
  users ||--o{ professional_certifications : ""
  users ||--o{ awards : ""
  users ||--o{ professional_memberships : ""
  users ||--o{ profile_subjects : ""
  subject_areas ||--o{ profile_subjects : ""
  subject_areas ||--o{ subject_areas : parent
  users ||--o{ profile_research_interests : ""
  research_interests ||--o{ profile_research_interests : ""
```

```
individual_profiles  (SD)
  id PK · user_id FK UQ · ulid UQ
  username varchar(64) UQ          -- = public slug; reserved list enforced
  given_name · family_name ? · display_name · name_order (western|eastern) · honorific ?
  headline varchar(220) ? · bio text ?
  photo_media_id ? FK→media
  country_code char(2) ? IX · city ? · primary_language char(2) ?
  current_position ? · current_affiliation_id ? FK→organization_affiliations SET NULL
  completeness_score tinyint       -- computed; drives indexability threshold
  is_indexable tinyint IX          -- computed: public + opt-in + complete + aged + no open reports + membership active
  indexable_since ? · published_at ?
  timestamps · deleted_at
  FT(display_name, headline, bio)

name_variants                      -- for search & author matching
  id PK · profile_id FK CASCADE · variant varchar(255) · script varchar(8) ? · kind (alias|transliteration|maiden|initials)
  IX(variant)

profile_section_visibility
  profile_id FK CASCADE · section varchar(32) (contact, experience, qualifications, publications, affiliations, awards, …)
  visibility · PK(profile_id, section)

profile_contacts
  id PK · profile_id FK · type (email|phone|website|office) · value_encrypted · visibility · is_verified

-- Built in story 10: profile_projects (title, role, organization, funder, dates, url, description),
--   profile_patents (title, status applied|granted|ended, number, office, year, url),
--   profile_supervised_theses (title, degree_level, role supervisor|co_supervisor, institution, year, is_current; never the student's name)

academic_qualifications  (SD)
  id PK · ulid · user_id FK · degree_level (doctorate|masters|bachelors|diploma|other) · degree_name · field_of_study ?
  institution_id ? FK→organizations · institution_name_text ? · country_code ? · start_year ? · end_year ? · thesis_title ?
  visibility · verification_status · verified_claim_id ? · timestamps

professional_experiences  (SD)     -- employment, teaching, research, supervision, editorial (PRD lists them separately)
  id PK · ulid · user_id FK · experience_type (employment|teaching|research|supervision|editorial|reviewing|consulting)
  title · organization_id ? FK · organization_name_text ? · start_date ? · end_date ? · is_current · description ?
  visibility · verification_status · timestamps · IX(user_id, experience_type)

professional_certifications (SD)  -- user_id, name, issuer, issued_on, expires_on?, credential_url?, visibility, verification_status
awards (SD)                        -- user_id, title, awarding_body, year, description?, visibility
professional_memberships (SD)      -- user_id, organization_id?, body_name_text?, role?, since?, visibility

-- Built in story 9 (2026-12-25), smaller than the plan below:
--   subject_areas          parent_id, level (1 domain, 2 field, 3 subfield, 4 topic), name, slug UQ, source_record_id UQ, is_active
--   profile_subjects       user_id, subject_area_id, sort_order (0 = main); at most 5
--   publication_subjects   publication_id, subject_area_id, sort_order; from OpenAlex, at most 3
--   publication_dismissals user_id, doi: "not mine", never suggested again
subject_areas                      -- hierarchical taxonomy (D9: OpenAlex domains→fields→subfields→topics)
  id PK · ulid · parent_id ? FK self · level tinyint · name · slug UQ · source · source_record_id ?
  is_active · timestamps · IX(parent_id)
  (PRD "subject_area_hierarchies" not needed: adjacency list + level; closure table added only if queries demand)

research_interests                 -- free-form, normalised keywords
  id PK · name · slug UQ · subject_area_id ? FK · usage_count · is_approved

profile_subjects                   -- user_id, subject_area_id, is_primary, PK(user_id, subject_area_id)
profile_research_interests         -- user_id, research_interest_id, sort_order, PK(user_id, research_interest_id)
academic_specializations           -- merged into profile_subjects (is_specialization flag) to avoid two parallel lists

media                              -- all uploads metadata
  id PK · ulid · disk (public_media|private_documents) · path · mime · size · width ? · height ? · sha256
  owner_user_id ? FK · variants json ? · alt_text ? · created_at
```

## 6. Publications, journals & publishers

```mermaid
erDiagram
  publications ||--o{ publication_authors : "author list"
  individual_profiles ||--o{ publication_authors : "linked author (optional)"
  publications ||--o{ publication_identifiers : ""
  publications ||--o{ publication_subjects : ""
  publications }o--o| journals : "published in"
  publications }o--o| publishers : ""
  journals }o--o| publishers : "published by"
  journals ||--o{ journal_issns : ""
  journals ||--o{ journal_editors : "editorial board"
  journals |o--o| organizations : "claimed profile"
  publishers |o--o| organizations : "claimed profile"
  publications ||--o{ publication_claims : ""
  publications ||--o{ publication_corrections : ""
  publications ||--o{ publication_sources : provenance
```

```
-- Built in story 7 (2026-12-26), smaller than the plan below:
--   publications         no soft delete; container and publisher as text; short_id in the address; licence only if Creative Commons;
--                        is_retracted; source and synced_at instead of publication_sources
--                        doi is null and source is 'member' when a member typed the details (story 10); only then url is used
--   publication_authors  position, name, orcid. No profile_id: the link is in publication_claims
--   publication_claims   publication_id, publication_author_id, user_id, status (self_reported|confirmed|disputed|rejected; the last two are hidden),
--                        confirmed_author_id ? UQ (one confirmed member per author), note ?; UQ(publication_id, user_id)
--   publication_reports  publication_id, publication_claim_id ?, reporter_user_id, kind (details|not_author), message, status (open|resolved|dismissed),
--                        decision_note ?, decided_by ?, decided_at ?. Built in story 8 instead of publication_corrections
-- The other tables are added when a story needs them.

publications  (SD)
  id PK · ulid UQ · slug varchar(191)   -- URL = /publication/{ulid-short}-{slug} (titles aren't unique)
  title varchar(1000) · subtitle ? · abstract mediumtext ? · abstract_license ? (only shown if licence permits)
  publication_type varchar(24) IX     -- journal_article, review_article, conference_paper, proceedings, book, book_chapter,
                                      -- report, thesis, preprint, working_paper, dataset, software, patent, other
  journal_id ? FK · publisher_id ? FK · container_title_text ?   -- for venues not in DB
  published_date ? · published_year smallint ? IX · volume ? · issue ? · pages ? · article_number ?
  doi varchar(191) ? UQ (lower-cased) · isbn ? · url ? · license ? (SPDX/CC) · language ?
  metadata_status (member_entered|imported|imported_member_confirmed|disputed|admin_verified)
  visibility · is_indexable · source/provenance columns · timestamps · deleted_at
  FT(title, abstract)

publication_authors                 -- ordered author list; linking is explicit
  id PK · publication_id FK CASCADE · position smallint · raw_name varchar(300) · given ? · family ?
  orcid ? IX · affiliation_text ?
  profile_id ? FK→individual_profiles SET NULL
  link_status (unlinked|suggested|claimed|confirmed|rejected) · link_method (orcid_auth|member_claim|coauthor_confirm|admin)
  linked_at ? · timestamps
  UQ(publication_id, position) · IX(profile_id, link_status)

publication_identifiers             -- pmid, pmcid, arxiv, handle, openalex, isbn-13 alternatives…
  id PK · publication_id FK CASCADE · scheme · value · UQ(scheme, value)

publication_subjects                -- publication_id, subject_area_id, source, PK(publication_id, subject_area_id)
publication_keywords                -- publication_id, keyword varchar(191), IX(keyword)

publication_sources                 -- provenance per provider record (one publication may merge several)
  id PK · publication_id FK · provider · external_id · source_url · imported_at · last_synced_at
  raw_payload json ? (compressed, pruned after 180 days) · UQ(provider, external_id)

publication_claims                  -- "this is me" / "this isn't me"
  id PK · publication_author_id FK · profile_id FK · action (claim|reject) · status (pending|accepted|disputed|rejected)
  evidence_note ? · decided_by ? · timestamps · UQ(publication_author_id, profile_id)

publication_corrections             -- member reports of wrong metadata
  id PK · ulid · publication_id FK · reporter_user_id FK · field · proposed_value text · reason
  status (open|accepted|rejected) · resolved_by ? · timestamps

publication_import_logs             -- per batch: user_id, provider, requested_at, found, created, merged, skipped, errors json

journals  (SD)                      -- bibliographic venue; may be claimed (D5)
  id PK · ulid UQ · slug UQ · title · alt_titles json? → better: journal_titles table (title, kind)
  publisher_id ? FK · organization_id ? FK UQ (claimed profile)
  website_url ? · country_code ? · subject_areas via journal_subjects
  aims_scope text ? · frequency ? · open_access_model ? (diamond|gold|hybrid|subscription|unknown)
  peer_review_policy text ? · ethics_policy_url ? · apc_amount ? · apc_currency ? · apc_notes ?
  claim_status (unclaimed|claimed|verified) · is_indexable
  provenance columns · timestamps · deleted_at
journal_issns                       -- journal_id, issn char(9) UQ, kind (print|electronic|linking), is_verified
journal_indexing_claims             -- journal_id, index_name, claimed_by, evidence_url, status (claimed|verified|rejected)
                                    -- NEVER displayed as fact unless verified (PRD 3.5)
journal_editors                     -- journal_id, profile_id? FK, name_text?, role (editor_in_chief|associate|board|reviewer), status, verified_claim_id?
journal_subjects                    -- journal_id, subject_area_id

publishers  (SD)
  id PK · ulid · slug UQ · name · publisher_type ? (commercial|university_press|society|nonprofit|other)
  organization_id ? FK UQ · website_url ? · country_code ? · crossref_member_id ? · description ?
  claim_status · is_indexable · provenance · timestamps · deleted_at

journal_publisher_links             -- history of journal ownership: journal_id, publisher_id, from_year?, to_year?
```

## 7. Networking (Phase 5)

```
follows                  follower_id FK, user_id FK? or organization_id FK? (journals are organizations), created_at; UQ(follower,user), UQ(follower,organization)   (built)
connection_requests      ulid, requester_id, recipient_id, reason (from a list, no free text), status (pending|declined|withdrawn|ended), asked_at, answered_at?; UQ(requester,recipient); deleted 90 days after asked_at   (built)
connections              user_low_id, user_high_id (ordered pair), connected_at; PK(user_low_id,user_high_id)   (built)
blocks                   blocker_id, blocked_id, created_at; PK(blocker_id, blocked_id)   (built)
collaboration_requests   ulid, user_id, type, title, description, expertise?, mode (remote|in_person|hybrid), country_code?, deadline?,
                         visibility (public|members), status (pending|open|closed|returned), staff_note?, adult_confirmed_at,
                         published_at?, expires_at?                                               (built; deleted a year after the end)
collaboration_request_subjects  (collaboration_request_id, subject_area_id, sort_order)           (built)
collaboration_trusted_authors   user_id PK, since: posts appear without a check                   (built)
collaboration_replies    ulid, collaboration_request_id, user_id, message, status (sent|accepted|declined|withdrawn), adult_confirmed_at, answered_at?, timestamps; UQ(request,user)   (built)
mentorship_profiles      user_id UQ, is_available, capacity, expertise via pivot, languages via pivot, bio
mentorship_requests      ulid, mentee_id, mentor_id, topic, message, status, timestamps
mentorship_sessions      ulid, mentorship_request_id, scheduled_at, duration_min, meeting_url_enc, status, notes_enc (participants only)
mentorship_feedback      session_id, author_id, rating tinyint, comment, moderation_status   -- never emitted as schema.org Review
conversations            ulid, type (direct|group), created_by, last_message_at
conversation_members     conversation_id, user_id, role, state (request|active|left|blocked), last_read_at; PK(conversation_id,user_id)
messages                 ulid, conversation_id, sender_id, body_enc (encrypted cast), created_at, edited_at?, deleted_at; IX(conversation_id, created_at)
message_attachments      message_id, media_id
notifications            Laravel notifications table (uuid PK, notifiable, type, data json, read_at)
notification_preferences user_id, notification_type, channel (mail|database|push), enabled; PK(user_id,type,channel)
```

## 8. Community (Phase 5b)

```
research_groups          ulid, slug UQ, name, description, kind (topic|discipline|project|institution|interdisciplinary),
                         organization_id?, visibility (public|members|private), join_policy (open|request|invite), status, SD
research_group_members   group_id, user_id, role (owner|admin|member), status (requested|active|banned), PK(group_id,user_id)
research_group_posts     ulid, group_id, author_id, title?, body, status, SD
research_group_resources ulid, group_id, added_by, title, url?, media_id?, SD
research_projects        ulid, slug, title, description, lead_user_id, organization_id?, start/end, status, visibility, SD
research_project_members project_id, user_id, role, PK
questions                ulid, slug, author_id, title, body, subject_area_id?, status (pending|published|closed|removed),
                         accepted_answer_id?, score, answer_count, is_indexable, SD; FT(title, body)
question_tags            question_id, research_interest_id, PK
answers                  ulid, question_id, author_id, body, score, status, SD
comments                 ulid, commentable_type (answer|question|discussion), commentable_id, author_id, body, status, SD
                         (replaces separate answer_comments / discussion_comments with one polymorphic table)
votes                    user_id, votable_type, votable_id, value tinyint (±1); PK(user_id, votable_type, votable_id)
discussions              ulid, slug, author_id, group_id?, title, body, status, is_indexable, SD
content_reports          case_id, reporter_id?, reason, details, snapshot json, created_at; UQ(case_id, reporter_id)       (built, Moderation module)
moderation_cases         ulid, user_id (the member), status (open|closed), is_urgent, outcome (none|warn|hide|suspend), reason, member_note,
                         internal_note, decided_by?, decided_at, lifted_at                                               (built; a subject type follows with collaboration posts)
moderation_appeals       case_id UQ, statement, status (open|accepted|rejected), note, decided_by?, decided_at             (built)
individual_profiles.hidden_at   set by staff; only the member then sees the profile                                       (built)
```

## 9. Events & opportunities (Phase 6)

```
events                   ulid, slug UQ, title, description, event_type, organizer_org_id?, organizer_user_id?, starts_at, ends_at, timezone,
                         venue_name?, venue_address?, country_code?, is_online, online_url?, registration_url?, registration_deadline?,
                         image_media_id?, contact_email_enc?, visibility, approval_status (draft|pending|approved|rejected), SD
event_organizers         event_id, organization_id?, user_id?, role
event_subjects           event_id, subject_area_id
event_registrations      ulid, event_id, user_id, status (registered|cancelled|attended), created_at; UQ(event_id,user_id)
opportunity_categories   code UQ (reviewer, editorial_board, research_assistantship, phd, postdoc, faculty, collaboration,
                         scholarship, grant, fellowship, internship, call_for_papers), name
opportunities            ulid, slug UQ, category_id, organization_id?, posted_by_user_id, title, description, eligibility,
                         location?, country_code?, is_remote, deadline?, expires_at, application_mode (external|internal),
                         external_url?, approval_status, source_reviewed_at?, SD
opportunity_skills       opportunity_id, research_interest_id
opportunity_applications ulid, opportunity_id, applicant_id, cover_note, attachment_media_id?, status, timestamps   (internal mode only; post-launch)
calls_for_papers         opportunity_id PK/FK (extension), event_id?, journal_id?, submission_deadline, topics text
```

## 10. Integrations, SEO & system

```
integrations             code UQ (orcid, crossref, ror, openalex, datacite, gleif), is_enabled, mode (sandbox|production),
                         terms_reviewed_at?, terms_version?, approved_use_cases text, secret_refs json (env var NAMES only), timestamps
integration_accounts     user_id, integration_id, external_id, scopes, consent_given_at, revoked_at?; UQ(integration_id, external_id)
integration_tokens       integration_account_id, access_token_enc, refresh_token_enc?, expires_at   -- encrypted cast
integration_sync_jobs    ulid, integration_id, subject_type, subject_id, job_type, status, attempts, scheduled_for, started_at, finished_at
integration_sync_logs    sync_job_id, level, message, context json, created_at   (pruned 90 days)
api_logs                 token_id?, route, status, duration_ms, ip_hash, created_at  (sampled; pruned 30 days)
webhook_logs             provider, event, payload_hash, status, created_at

audit_logs               id, ulid, actor_user_id?, actor_type (user|system|admin), action, auditable_type, auditable_id,
                         changes json (diff, PII-redacted), user_agent_hash, created_at; IX(auditable_type, auditable_id), IX(actor_user_id, created_at)
                         append-only (no UPDATE/DELETE grants for the app DB user on this table in production)
audit_log_ips            audit_log_id PK, ip_hash, created_at IX   -- Phase 3: moved out of audit_logs so hashes can be
                         deleted after 90 days while audit_logs stays append-only
platform_settings        key UQ, group, type, value (text), is_public, updated_by, timestamps
page_versions            page, version (0 = draft) UQ together, content (json), legal_draft, note, revision, edited_by, published_at, timestamps
email_templates          type UQ, subject, body, updated_by, timestamps (only types that staff changed)
brand_assets             kind UQ (logo_light, logo_dark, mark, favicon, og_default, certificate_seal), media_id, timestamps
seo_metadata             seoable_type, seoable_id, title?, description?, canonical_override?, og_title?, og_description?,
                         og_image_media_id?, robots? (index,follow|noindex,…), schema_overrides json?, UQ(seoable_type, seoable_id)
seo_route_defaults       route_name UQ, title_template, description_template, robots
slug_history             sluggable_type, sluggable_id, old_slug, created_at; UQ(sluggable_type, old_slug)
redirects                source_path UQ, target_path, status_code (301|302|410), hits, last_hit_at, created_by, timestamps
sitemap_generations      ulid, started_at, finished_at, status, files json, url_counts json, error?
seo_audits               run_at, check, entity_type, entity_id?, url, severity, message   (dashboard source)
support_tickets          ulid, user_id?, email_enc?, subject, body, category, status, assigned_to?, timestamps
data_export_requests     ulid, user_id, status, file_path?, expires_at?, timestamps
account_deletion_requests ulid, user_id, reason?, status (requested|cooling_off|processing|completed|cancelled), status_before (the account returns to it when cancelled), scheduled_for, completed_at?
lead_imports             ulid, label, method (file|text|single), basis (asked|contact|personal), reason? (shown in the invitation), counts json, added_by?, timestamps
invite_links             user_id UQ, code UQ, reminded_at     -- a member's own link for colleagues (/i/{code}); one reminder ever
invited_members          user_id UQ (the new member), invited_by FK→users   -- the inviter sees only how many; Super Administrators see the number for each inviter; named in public only with user_preferences.thank_publicly
leads                    ulid, email UQ, email_domain, name?, affiliation?, country_code?, status (new|joined), domain_check? (ok|no_mail), lead_import_id?,
                         added_by? FK→users, referrer_id? FK→users (member referrals, later), joined_at?, invites_sent, last_invited_at?, invite_queued_at?, invite_failed_at?,
                         user_id? FK→users (account made through the invitation link), timestamps. Deleted after 12 months
lead_suppressions        email_hash PK (keyed), created_at   -- never add this address again
email_domain_blocklist   domain UQ, kind (freemail|disposable)
reserved_slugs           slug UQ, reason
countries / languages    ISO reference tables (code PK, name)
analytics_daily          date, metric, dimension?, value; UQ(date, metric, dimension)   -- Reporting rollups
search_documents         entity_type (person|organization|publication), entity_id, audience (public|members), kind?, country_code?, year?,
                         title, body, indexed_at; UQ(entity_type, entity_id, audience); FULLTEXT(title, body)
                         -- a copy for searching: one row per audience, with only what that audience may see. Rebuilt nightly (search:rebuild)
search_facets            search_document_id, facet (role|subject|organization), value; PK(all three)
search_queries           query_hash, query_text (truncated, no PII), result_count, scope, created_at  (pruned 90 days)
```

## 11. Cross-cutting rules

- **Ownership:** every user-owned row has `user_id` (or `organization_id`). Policies check ownership or org role. Admins act through explicit permissions and are always audited.
- **Audit required on:** users (status, email), memberships, certificates, verification_*, organization_members, organization_claims, publication_authors (link changes), moderation_*, platform_settings, redirects, integrations.
- **Encrypted columns** (Laravel `encrypted` cast): contact values, 2FA secrets, OAuth tokens, message bodies, evidence filenames, session notes.
- **Index strategy:** FK columns indexed. Every directory filter column (`country_code`, `organization_type_id`, `status`, `verification_status`, `published_year`, `publication_type`) indexed. Composite `(is_indexable, updated_at)` on all sitemap-eligible tables. FULLTEXT on directory search fields until Meilisearch.
- **Constraint tests:** Pest tests assert UQ/FK/CHECK behaviour on MySQL 8.4 (duplicate public ID, concurrent allocation, double-claimed DOI).
- **Approximate table count:** about 135 including framework and reference tables. Phase 1–4 need about 75 of them.
