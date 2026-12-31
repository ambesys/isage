# Membership, Certificate & Verification Workflows

## 1. Individual registration → membership

```mermaid
sequenceDiagram
  actor U as Visitor
  participant W as /join (Blade)
  participant I as Identity
  participant M as Membership
  participant Q as Queue
  U->>W: Choose "Individual"
  W->>U: Step 1: name, email, password, country, age attestation (≥ min_age), Turnstile
  U->>W: Step 2: pick 1..n academic roles, mark primary
  U->>W: Step 3: accept Terms + Privacy (versioned)
  W->>I: RegisterIndividual action (transaction)
  I->>I: create user(status=active, email unverified), profile(draft, username suggested), roles, consents
  I->>M: create membership(status=pending, type = derived from primary role group)
  I-->>Q: send verification email (high queue)
  U->>I: Clicks signed verification link
  I->>M: EmailVerified → IssueMembership (random ID, unique index)
  M->>M: status=active, public ID issued, history row, audit row
  M-->>Q: GenerateCertificate job → PDF to private disk
  M-->>Q: One notification: welcome, with the ID and the membership page
  U->>U: Guided profile completion (progressive; nothing else mandatory)
```

**Primary role → membership type code** (follows the primary role, D3)

| Primary role group | Code |
|---|---|
| researcher (scholar, PhD, postdoc, scientist, independent, consultant, professional) | RS |
| educator (professor ranks, lecturer, teacher, faculty, administrator, supervisor, mentor, librarian) | ED |
| editorial (journal editor, board member, peer reviewer, academic writer) | PR (Publishing & Review) |
| student (research/graduate/undergraduate) | ST |
| other | AP (Academic Professional) |

Codes and mappings live in `membership_types` / `academic_roles.role_group` and are editable. When a member changes their primary role, or an organization its type, the category follows and the change is audited (`membership.category_changed`). The ID never changes, and certificates keep the category printed at issue.

### Organization registration

```mermaid
flowchart TD
  A[Signed-in member clicks Register / Claim organization] --> B{Org already in DB?<br/>search name / ROR / domain}
  B -- yes, unclaimed --> C[Claim existing]
  B -- yes, claimed --> C2[Request to join as representative<br/>→ existing owner/admin approves]
  B -- no --> D[Propose new org<br/>name, type, country, website, ROR lookup]
  C & D --> E[Verification request kind=organization<br/>claims: org_existence + representative_authority]
  E --> F[Work-email check on org domain<br/>auto evidence if domain matches website]
  F --> G[Upload evidence: authorisation letter, official listing, etc.]
  G --> H[Staff review]
  H -- approve --> I[Org status active, verification_status verified,<br/>claimant = owner, org membership issued UN/CO/JR/PB…, certificate]
  H -- more info --> G
  H -- reject --> J[Reason shown, appeal possible; org stays unclaimed]
```

Until approved, a proposed org is **not public**. An unclaimed org imported from ROR is public but `noindex`, with one line saying that its details come from ROR, and has no public ID. **Organizations only get an ID after an approved claim** (`membership:backfill` skips unclaimed imports).

## 2. Membership lifecycle

```mermaid
stateDiagram-v2
  [*] --> pending: registered
  pending --> active: email verified (individual) / claim approved (org)
  active --> suspended: moderation / admin (reason required)
  suspended --> active: restored / appeal upheld
  active --> revoked: serious breach (reason required)
  suspended --> revoked
  active --> expired: only if a future policy sets expires_at
  expired --> active: renewed
  active --> closed: account deletion completed
  suspended --> closed
  revoked --> closed
  closed --> [*]
```

Every transition goes through `ChangeMembershipStatus` (transaction + `membership_status_history` + `audit_logs` + event). On `suspended` / `revoked`, all valid certificates get `status = revoked` or a suspended display. `/verify` reflects the change immediately because it reads the DB, not the PDF.

## 3. Certificate generation

1. `GenerateCertificate(membership)` job (`default` queue, 3 retries, backoff 30/120/600s).
2. If a `valid` certificate exists, **rebuild** it: same ID, issue date and category; current name and template; `revision` + 1.
3. Otherwise, or on **replace**, create a `membership_certificates` row with a new public ID and snapshot name, category and roles. A replaced certificate becomes `superseded`.
4. Render the Blade template using the active `certificate_template`, which contains:
   - brand name and logo (from settings at render time), member/org name, public ID, category, issue date
   - current status, verification URL `https://{APP_URL}/verify/{certificate ID}`, QR (SVG) of that URL, certificate ID
   - the **mandatory disclaimer** (PRD 4.5)
5. DomPDF → `private_documents/certificates/{ulid}-{revision}.pdf`, store SHA-256.
6. The member downloads through an authorised controller (stream, not a public URL). An optional public "share" link is a signed 7-day URL.
7. A download, share link or data export first compares `design_hash` with what the PDF would show now (name, brand, colours, logo, template, layout). If it differs, the certificate is rebuilt on the spot, without a message to the member (`LatestCertificate`). If that fails, the previous PDF is served. Members can replace a certificate 3 times per 30 days. All are audited (`certificate.generated`, `.rebuilt`, `.replaced`).

Certificate wording rule: "Member of {brand}". Never "certified", "accredited" or "qualified".

## 4. Public verification (`/verify/{ID}`)

```mermaid
flowchart TD
  R[Request /verify/ID] --> T{Rate limit<br/>30/min, 300/day per IPv4 or IPv6 /64}
  T -- exceeded --> X[429]
  T --> C{Other case, dashes, or O I L?}
  C -- yes, and valid --> RD[301 to uppercase without dashes]
  C -- no --> K{Length and check character}
  K -- ROR, ORCID or ISSN pattern --> F[200: 'This looks like a ROR ID / ORCID iD / ISSN']
  K -- invalid --> I[200: 'This is not a valid ID']
  K -- 9 or 12 --> H[Person or organization]
  K -- 16 --> CR[Credential]
  H & CR -- unknown --> NF[200: 'Nothing found with this ID']
  H --> P[Status, current category, dates<br/>person's name only if they allow it<br/>never any credential ID]
  CR -- valid or revoked --> N[Status, printed name and category, issue date, holder's ID]
  CR -- replaced --> RP['Replaced' only: no name, holder or new ID]
  F & I & NF & P & N & RP --> LOG[certificate_verifications row]
```

- Headers: `X-Robots-Tag: noindex` by default (setting `seo.index_verify_pages`, organizations only). Pages of people and certificates are never indexed.
- Telling "not valid" from "nothing found" reveals nothing: anyone can compute the check character.
- `GET /api/v1/verify?id=` returns the same privacy-filtered payload.

## 5. Verification workflow (claim-specific)

### 5.1 Levels mapped to claims

| PRD level | Claim types | How evidenced | Badge text (shown next to *that* item only) |
|---|---|---|---|
| 0 Registered | — | email verified, membership active | "Registered member" |
| 1 Identity linked | `orcid_control` | ORCID OAuth (when enabled) | "ORCID iD authenticated" |
| 2 Affiliation confirmed | `email_domain`, `affiliation` | work email at an accepted domain (auto, see 5.3), **or** confirmation by that org's representative, **or** staff review of evidence | Work email: "Email at {domain} confirmed · {date}", never a role. Representative or staff: "Affiliation confirmed · {method} · {date}" |
| 3 Credentials reviewed | `degree`, `appointment`, `professional_cert` | uploaded documents + staff review | "Degree reviewed by {brand} staff · {date}" |
| A Authorship confirmed | `authorship` | an explanation or a document + staff review; never a name match | "Authorship reviewed by {brand} staff · {date}" |
| Org | `org_existence`, `org_representative_authority`, `journal_issn`, `publisher_identity` | domain DNS/email, official registry/URL, authorisation letter, ISSN check digit plus Crossref/OpenAlex match, with the ISSN Portal as a link for staff | "Verified organization" / "Verified journal profile (ISSN confirmed)" |

A profile summary may show the **highest** approved level ("Affiliation confirmed"), but the tooltip and profile always list the exact claims. On a profile, a checked item has one check mark. It shows what was checked on hover, tap and keyboard focus. There is no separate list of checks (owner, 2026-12-30). Items without a mark are not labelled one by one: a line below says that the member added them (owner, 2026-12-28). There is no single generic "verified" tick for a person.

### 5.2 Claim state machine

```mermaid
stateDiagram-v2
  [*] --> draft
  draft --> submitted: member submits (evidence attached)
  submitted --> under_review: reviewer picks up / auto-assigned
  under_review --> more_info: request documents (message to member)
  more_info --> under_review: member responds (SLA clock resets)
  more_info --> withdrawn: no response in 30 days (auto) / member withdraws
  under_review --> approved: scope note + optional review_due/expiry
  under_review --> rejected: reason code + public reason
  approved --> revoked: new evidence / complaint / affiliation ended
  approved --> expired: expires_at passed (e.g. affiliation re-check yearly)
  rejected --> submitted: appeal / resubmission with new evidence
```

### 5.3 Auto-verification paths (no staff needed)

| Path | Rule |
|---|---|
| Work email | Member adds `name@dept.university.edu`; the domain, or a parent of it, is accepted for the chosen institution: listed in ROR, confirmed by its representatives or approved by staff (PRD 5.1). The institution need not have joined. Free webmail, disposable, shared-hosting and alumni domains are refused. A 6-digit code is sent. Approves an `email_domain` claim tied to that affiliation. Expires after 12 months (re-confirm). |
| Domain approval (staff, once per institution) | If ROR lists no domain, the request goes to staff with the institution's website. The Public Suffix List gives the registrable domain. Once approved, it works automatically for everyone there. |
| Org representative confirmation | An org admin sees "Pending affiliation confirmations" and clicks confirm. Records `rep_confirmation` evidence. The member sees who decided (name or role, as the representative chooses). If declined, the member can dispute it; staff decide and both sides are told. |
| ORCID OAuth | Successful authenticated iD retrieval approves `orcid_control`. |

Everything else needs staff review.

### 5.4 Review screen (admin)

- Left: claim summary, the target record as the member entered it, member history (prior claims, reports, account age).
- Right: evidence viewer. The document is streamed through a 5-minute signed URL and watermarked "Confidential – {reviewer} – {date}". Each view is logged.
- Actions: Approve (requires a scope note, optional expiry), Reject (reason code + message), Request info (template + free text), Escalate, Reassign. Internal notes are separate from member-visible reasons.
- Conflict-of-interest guard (see 04 §5).

### 5.5 Evidence retention

- Documents are purged **90 days after the final decision** (configurable). `verification_evidence.purged_at` is set, and the review record and hash remain.
- Members can withdraw a claim and request immediate purge.
- Evidence is never visible to org representatives. They only see "member asks you to confirm affiliation X".

## 6. Notifications produced by these workflows

Welcome · email verification · membership activated · certificate generated · verification submitted · more evidence requested · approved · rejected · claim expiring soon (30 days) · claim revoked · membership suspended/revoked/restored · org claim approved/rejected · new representative added (to existing owners) · security alerts (new login, password change, 2FA change).
