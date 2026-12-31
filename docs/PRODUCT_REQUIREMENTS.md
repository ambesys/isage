# INTERNATIONAL ACADEMIC NETWORK PLATFORM

## Product Requirements Document (PRD), Technical Specification & Master Development Prompt

**Document purpose:** Complete product and engineering blueprint for building an independent international academic networking and membership platform.

**Product name:** iSage, "The Global Society of Scholars" (decided 2026-12-24). Domain: isage.org. The formal name, "International Society of Academics for Global Engagement", appears only on legal pages and in the footer. Brand values are stored in the database and entered in Admin → Settings & branding. Do not hardcode them in the application; `config/platform.php` keeps its placeholders.

**Platform type:** International academic community, professional membership network, research discovery and institutional connection platform.

**Primary technology:** PHP, Laravel, MySQL.

**Business model:** Free core membership, with optional future revenue-generating services that must not compromise the free academic identity and networking features.

**Project status:** Greenfield development.

---

# PART 1 — PRODUCT VISION

## 1.1 Vision

Build a global digital platform that connects the academic and research ecosystem in one place.

The platform should enable researchers, research scholars, professors, lecturers, teachers, educators, universities, colleges, academic institutions, research organizations, laboratories, academic societies, journals, publishers and scholarly publications to discover one another, establish professional identities, collaborate and participate in a worldwide academic network.

The platform must be more than a researcher directory or social networking website. It should be an integrated academic identity, membership, discovery and collaboration ecosystem.

Every eligible individual should be able to register for free, create an academic profile, receive a unique iSage ID, generate a verifiable digital membership certificate, list academic achievements and publications, connect with other members and discover relevant organizations.

Institutions, journals and publishers should be able to establish official organizational profiles and connect with researchers, editors, reviewers and academic communities.

## 1.2 Independence and governance

This platform must be an independent organization and product.

It must not be built as a sub-platform, subsidiary or extension of IORO Publications.

Requirements:

- Independent brand identity and domain.
- Independent database and application.
- Independent user accounts and authentication.
- Independent membership policies and governance.
- Independent administration and verification processes.
- Independent privacy policy, terms and community guidelines.
- Independent deployment. The server may be shared with another site only if users, databases, credentials, caches and backups are fully isolated (amended 2026-12-24, D11).
- No automatic data sharing with IORO.
- No preferential search placement or membership status for IORO.
- IORO Publications may participate as an ordinary publisher or journal organization if separately registered and verified.
- Other publishers and journals must receive equivalent treatment.

Do not include IORO-specific branding, journal identifiers, Crossref credentials or business rules in the core application.

## 1.3 Primary objectives

1. Establish a credible international academic membership network.
2. Provide free academic identity and professional profile pages.
3. Connect researchers and educators with academic institutions.
4. Connect universities and organizations with researchers and educators.
5. Improve discovery of publications, journals, publishers and scholarly organizations.
6. Enable collaboration, academic discussions, mentoring and professional opportunities.
7. Establish transparent, evidence-based verification.
8. Provide searchable public academic profiles that are SEO-friendly.
9. Build an extensible platform that can support additional academic services later.

## 1.4 Core product principles

- Free core membership.
- One account per individual, with multiple professional roles.
- Organization profiles are separate from individual profiles.
- Membership does not equal academic qualification.
- Verification must be evidence-based and transparent.
- Self-declared information must be distinguishable from verified information.
- Imported data must retain source attribution.
- No fabricated metrics or academic credentials.
- No misleading institutional accreditation claims.
- No misleading impact factors or journal quality rankings.
- No paid verification badge.
- No preferential visibility for paying organizations.
- Privacy and member control must be built into the architecture.

---

# PART 2 — MEMBERSHIP CATEGORIES

The system must support multiple member categories from the initial architecture.

## 2.1 Individual members

The following are supported professional roles:

1. Research Scholar
2. PhD Scholar / Doctoral Researcher
3. Postdoctoral Researcher
4. Independent Researcher
5. Research Scientist
6. Professor
7. Associate Professor
8. Assistant Professor
9. Lecturer
10. Senior Lecturer
11. Teacher
12. School Educator
13. College Educator
14. University Faculty
15. Academic Administrator
16. Research Supervisor
17. Academic Mentor
18. Journal Editor
19. Editorial Board Member
20. Peer Reviewer
21. Research Consultant
22. Research Professional
23. Librarian / Information Specialist
24. Academic Writer
25. Research Student
26. Graduate Student
27. Undergraduate Student
28. Other Academic Professional

An individual can select multiple roles.

For example, one person may simultaneously be:

- Professor
- Researcher
- Research Supervisor
- Journal Editor
- Peer Reviewer

Do not force users to create multiple accounts for different professional roles.

## 2.2 Organizational members

Support the following organization types:

1. University
2. College
3. School
4. Research Institute
5. Research Center
6. Laboratory
7. Academic Society
8. Professional Association
9. Scholarly Association
10. Academic Journal
11. Journal Publisher
12. Academic Publishing House
13. Research Organization
14. Educational Organization
15. Conference Organization
16. Academic Consortium
17. Think Tank
18. Other Academic Organization
19. Company / Industry Partner (added 2026-12-24; needs its own membership code)

Organizations must have their own registration and claim/verification process.

## 2.3 Publication records

Publications are scholarly output records, not individual membership types.

Support:

- Journal articles
- Review articles
- Conference papers
- Conference proceedings
- Books
- Book chapters
- Research reports
- Theses and dissertations
- Preprints
- Working papers
- Datasets
- Software
- Patents
- Other scholarly outputs

## 2.4 Membership policy

Core membership must remain free.

Free membership should include:

- Account registration.
- Academic profile creation.
- Public profile URL.
- iSage ID.
- Digital membership certificate.
- Certificate verification page.
- Basic publication listing.
- Basic organization affiliation.
- Research interest listing.
- Member directory access.
- Organization directory access.
- Follow/connect functionality.
- Collaboration requests.
- Basic notifications.
- Profile privacy controls.
- Profile editing.
- Data export and account deletion requests.

Do not introduce mandatory payment for these features.

Future optional paid services may include enhanced organization services, event services, professional tools, advanced analytics or other value-added products. These must be separately designed and must not undermine free membership.

Paying organizations never get faster, cheaper or exclusive verification. Confirming staff affiliations is free for every organization; only extras such as reports and event tools may be charged for.

---

# PART 3 — USER EXPERIENCE AND MAIN APPLICATION STRUCTURE

## 3.1 Public website

Create a modern, professional, minimalist academic design.

The design should be comparable in clarity and usability to established academic platforms, university directories and scholarly publishing websites.

Avoid an overly social-media-like design.

Primary navigation:

- Home
- About
- Explore
- Researchers
- Educators
- Institutions
- Journals
- Publishers
- Publications
- Research Groups
- Opportunities
- Events
- Discussions
- Membership
- Contact
- Sign In
- Join Free

Navigation should be responsive and support mobile devices.

## 3.2 Homepage

The homepage should contain:

1. Hero section explaining the platform.
2. Clear Join Free call to action.
3. Search box for researchers, institutions, journals and publications.
4. Membership category overview.
5. Featured researchers.
6. Featured educators.
7. Featured institutions.
8. Featured journals and publishers.
9. Research and collaboration opportunities.
10. Recent academic discussions.
11. Upcoming academic events.
12. Platform statistics.
13. Explanation of membership and verification.
14. Benefits of joining.
15. Footer with policies, contact details and important links.

The hero is a single message with two actions, Join and Verify an ID. No rotating carousel. The search box appears when search is built (Phase 4).

Platform statistics must be calculated from real database records.

Do not display fabricated counters, invented member IDs or placeholder testimonials in production.

## 3.3 Public directory pages

Create separate searchable directories:

- /researchers
- /educators
- /organizations (the old address /institutions leads here)
- /universities
- /colleges
- /research-organizations
- /journals
- /publishers
- /publications
- /research-groups
- /events
- /opportunities

All directory pages should support:

- Search.
- Pagination.
- Relevant filters.
- Sorting.
- SEO-friendly URLs.
- Canonical metadata.
- Appropriate structured data.
- Empty-state handling.

## 3.4 Individual member profile

Suggested URL:

/profile/{username}

Each individual profile should support:

### Identity

- Profile photograph.
- Full name.
- Display name.
- Professional headline.
- Unique username.
- Country.
- City (optional).
- Primary language.
- Public contact options.
- iSage ID.
- Membership category.
- Membership status.

People store country and city only (added 2026-12-25). Both are suggested from the institution's ROR record where possible. There is no street address, no region field and no address lookup.

### Professional information

- Current designation.
- Current institution.
- Department.
- Employment history.
- Academic experience.
- Teaching experience.
- Research experience.
- Areas of specialization.
- Research interests.
- Academic qualifications.
- Professional certifications.
- Awards and achievements.
- Professional memberships.
- Research supervision experience.

### Scholarly information

- ORCID iD.
- Publications.
- Books and chapters.
- Conference presentations.
- Research projects.
- Datasets.
- Patents.
- Theses guided.
- Research profiles on external platforms.
- Citation information where reliable source data is available.

Rules (added 2026-12-25):

- Quick stats use Crossref and OpenAlex only, and each number is labelled with its source.
- Empty sections and rows of zeros are shown to the owner only, with a prompt to fill them in.
- Profile views are visible to the owner only.
- Related profiles (Phase 4) show confirmed co-authors, similar fields and the same organization.
- Gender is not collected.

### Networking

- Follow.
- Connect.
- Send collaboration request.
- Request mentorship.
- View shared research interests.
- View mutual connections.
- Invite to research group.
- Report profile.
- Block member.

### Profile sections

Each section must have independent visibility controls:

- Public.
- Members only.
- Connections only.
- Private.

Members must be able to preview their public profile.

## 3.5 Organization profiles

Suggested URL:

/organization/{slug}

Support organization profile types including universities, colleges, research institutes, societies, journals and publishers.

Common organization fields:

- Official name.
- Logo.
- Organization type.
- Description.
- Country.
- City.
- Website.
- Official email domain.
- Address (optional).
- Established year (optional).
- External identifiers.
- Organization verification status.
- Authorized representatives.
- Departments.
- Related organizations.
- Members.
- Activities.
- News and announcements.
- Events.
- Contact information.
- Social links.

Organization profiles should have different detail sections depending on their type.

### University and college pages

- Faculties.
- Schools.
- Departments.
- Academic programs.
- Faculty directory.
- Research centers.
- Research areas.
- Institutional website.
- Official representatives.

### Research institute pages

- Research areas.
- Laboratories.
- Research projects.
- Principal investigators.
- Researchers.
- Research outputs.
- Collaborations.

### Journal pages

- Journal title.
- ISSN print.
- ISSN online.
- Publisher.
- Journal website.
- Subject areas.
- Aims and scope.
- Publication frequency.
- Open access policy.
- Peer review policy.
- Editorial board.
- Indexing information.
- Publication ethics policy.
- Article processing charges, if applicable.
- Journal identifiers.
- Published works.

Do not automatically label a journal as indexed, accredited, approved or high-impact based only on a member's claim.

### Publisher pages

- Publisher name.
- Description.
- Website.
- Country.
- Publisher type.
- Portfolio of journals.
- Publications.
- Associated organizations.
- Authorized representatives.

---

# PART 4 — MEMBERSHIP MANAGEMENT

## 4.1 Registration

Support:

- Email registration.
- Email verification.
- Password reset.
- Secure login.
- Optional social login.
- Optional ORCID authentication.
- Account suspension and recovery.
- Account deletion request.

Sign-in rules (added 2026-12-25):

- Members sign in with their email address, never with an iSage ID, because IDs are printed on certificates.
- **A member can change the address** (owner, 2026-12-28): password and two-factor code first, then a link to the new address. The old address can undo it for 7 days. An affiliation badge for an e-mail address ends when the domain changes, and comes back only through the normal check of an address at the new domain.
- A code sent by email may be added later as an option. It never replaces two-factor sign-in for staff.
- **Google sign-in is built** (owner, 2026-12-27) and has its own switch. Google always asks which account to use. LinkedIn is backlog.
  - It replaces the password and nothing else: two-factor codes are still asked for.
- **No password for people who join with Google or ORCID** (owner, 2026-12-28). The sign-up form then does not ask for one; they can set one later under Settings → Account.
  - Before something important (new address, first password, closing the account) they sign in again with Google or ORCID, at most 15 minutes earlier.
  - Nobody is locked out: the last connected way to sign in cannot be ended, changed or deleted before a password is set, and "Forgot password" works for every account.
  - If ORCID gives no e-mail address, the member types one and confirms it by e-mail as usual.
- Rules for Google sign-in:
  - An existing account opens only if the member connected Google, or if both sides proved the same address (Gmail or Google Workspace, and confirmed here). Gmail addresses that differ only in dots are the same mailbox. Otherwise the member signs in once and connects it under Settings → Account.
  - New people still fill in the sign-up form, for the roles, the age and the terms. A Gmail or Workspace address needs no second confirmation.
  - Only Google's account number is stored: no address, picture or access token.
- ORCID sign-in is built (owner, 2026-12-27) and uses the same switch as connecting an iD. Google and ORCID are connected and disconnected in one place, Settings → Account, after the password. Using it on the public site still depends on ORCID's terms (D8).

Country pre-fill (added 2026-12-25): the country field starts with Cloudflare's guess (`CF-IPCountry`), and the person can change it. An unknown country (`XX`) or Tor (`T1`) leaves it blank. Only the country the person submits is stored, never the guess.

Registration should ask users for only essential information initially.

Additional academic information should be collected progressively.

## 4.2 Membership application

After registration:

1. User selects individual or organization.
2. Individual selects one or more professional roles.
3. User enters basic information.
4. User confirms terms and privacy policy.
5. Email is verified.
6. Membership record is generated.
7. User completes academic profile.
8. User may submit optional verification evidence.

Organization membership should follow a separate workflow.

## 4.3 Public IDs

Amended 2026-12-24. Replaces prefixed, sequential membership numbers.

| Kind | Format | Issued |
|---|---|---|
| Person | 3-3-3 (8 random characters + check), never starting with 0 | When the member's email is verified |
| Organization (all types) | 4-4 (7 random + check) | On an approved claim or membership, never for unclaimed ROR imports |
| Credential (certificates, badges, recognitions, awards, attendance) | 4-4-4-4 (15 random + check) | With each credential |

- Characters in new IDs (format 3, 2026-12-28): 2-9 and A-Z without B, I, L, O, S, U and Z. That leaves out 0 and 1, and the letters people read as 8, 5 and 2.
- IDs issued before format 3 used all of Crockford Base32 (also 0, 1, B, S and Z). They stay valid and never change.
- The last character is a Luhn mod 32 check over Crockford Base32, the same for both formats.
- Accepted gap, only in IDs from before format 3: the check does not notice a neighbouring 0 and Z being swapped. It catches every other swap of neighbours and every single wrong character.
- Input is accepted in any case, with or without dashes; O is read as 0, and I and L as 1. IDs are stored in uppercase without dashes and shown with dashes.
- At least 2 letters and 2 digits. Candidates containing offensive words are discarded.
- No prefix, category or year. Type, category and membership level are fields and never change the ID.
- The category follows the member's primary role or the organization's type. Changes go in the audit log. Certificates keep the category printed at issue.
- Label: "iSage ID" for people and organizations (the short name comes from the brand settings), "Verification code" for certificates (until 2026-12-27: "Certificate ID").
- ROR, ISSN, ORCID and DOI identifiers are stored alongside and never replaced.
- Profiles are shared by username address (`/profile/{username}`). The iSage ID is for verification.

Strength (usable IDs measured with the real generator, after all rules):

| Kind | Usable IDs | Guesses per hit with 1 million issued | One address at 300 a day |
|---|---|---|---|
| Person | about 190 billion | about 190,000 | about 21 months per hit |
| Organization | about 6.5 billion | about 6,500 | about 3 weeks per hit; organization names are public anyway |
| Credential | about 2.4 × 10^21 | about 2.4 × 10^15 | not practical |

Limits count an IPv6 /64 network as one visitor. Site-wide, after 1,000 failed person or organization lookups in an hour those lookups pause, so even many networks together need about 8 days per hit on a person. Certificate lookups are never paused.

A hit on a person's ID shows the category and status, and the name only if the member allows it (D4).

Requirements:

- Random allocation with a unique index and retry, inside the issuing transaction.
- No duplicates under concurrent registration (tested on MySQL).
- An ID is never reused or changed.
- An ID reveals nothing about its holder.
- Historical membership records must remain auditable.

## 4.4 Digital membership certificates

Every eligible active member should receive a free digital membership certificate.

Certificate contents:

- Platform name and logo.
- Member name or organization name.
- iSage ID of the holder.
- Membership category.
- Date of issue.
- Current status.
- Verification URL.
- QR code.
- Verification code (the public ID of the certificate).
- Signature line, chosen in Admin → Settings: a typed name (the default) or a scanned signature with the name below it, and a title. No line until a name or an image is set. The scan is kept in private storage and has no web address, but it can be copied from any certificate. It needs the consent of the person who signs.

Generate PDF certificates.

Certificate should have a professional, minimalist academic design.

Design rules (owner, 2026-12-27):

- Always one page. Logo and brand name centred at the top, the tagline in gold below. Bottom row: QR code with the verification code below it, seal in the centre, and the signatory on the right. Without a signatory the right side stays empty. Plain navy band with a thick gold line inside it, 9 mm from the edge of the page so that home printers cut nothing off, and a watermark too pale to compete with the text.
- Wording: "This is to certify that" in small gold capitals, the name, then "is a registered member of {brand} in the category", the category on its own line (medium weight, a bit larger), and "and part of its worldwide community of scholars."
- Short names are about three times the size of the text. Long names shrink, then use two lines, never more, and never below 11 pt. A name that still does not fit ends with "…"; the verification page shows it in full.
- The plain name only. Titles and degrees (Dr., Prof., PhD) typed into a name are left out. Names of organizations are never changed. Since 2026-12-31 (owner) a title is a field of its own, chosen from a short list of academic titles and shown only on the profile and in lists of members. A title typed into a name is moved there. There is no field for degrees after a name. The certificate prints the chosen title only while its check stands: "Dr." after staff checked a doctorate, a professor's title after they checked a present position with that rank. If only one part is checked, only that part is printed. The certificate updates itself when it is next opened, with the same IDs; `/verify` drops a title as soon as its check ends. The card, the certificate and `/verify` show the same name. Under Membership, the member can leave a checked title off all of them.
- No details table. The ID and the issue date are in small grey letters under the sentence. Categories are printed in title case. Nothing is said twice, and the disclaimer ends with the address of the verification page, without the code.
- The disclaimer is never smaller than 7 pt.
- Names in scripts the PDF engine cannot draw (Chinese, Arabic, Devanagari and others) are printed in a Latin version that staff approved.
- **The name is locked** (owner, 2026-12-27). A member chooses it on the sign-up form, also when Google filled it in. After that it changes only by request, because it is printed on the certificate and the card.
  - The request holds the new name, a version in Latin letters if the name needs one, and a reason. Staff who decide verifications approve or decline it, and nobody decides their own.
  - Until then the old name stays everywhere. Without an approved Latin version, a certificate that needs one waits.
  - Once approved, the profile, account, certificate and card use the new name. The IDs stay the same. A declined request tells the member why.
  - The audit log records the request, not the names. The export contains the requests, and deleting the account deletes them.

Support configurable templates.

Two actions (2026-12-24, wording changed 2026-12-26):

- **PDFs open in a new window:** certificates, shared certificates and template previews are shown in the browser, never forced as a download. Evidence PDFs stay in the reviewer's panel, because their confidential mark exists only there.
- **Always the latest:** opening a certificate or opening its share link gives the current name, design, logo and colours. If any of them changed, a new PDF is made first. The verification code, issue date and printed category stay, so existing QR codes keep working. There is no button for it.
- **Replace:** new certificate with a new ID, for cancelling copies already shared. Members see it as a small link, "Replace with a new ID". It asks first, and explains that old copies will show "replaced". The old ID then shows "replaced" only, without a link to the new one.

## 4.5 Certificate verification

Public verification route:

/verify/{ID}, for people, organizations and credentials. The kind is detected from the length, and the check character is validated before any lookup. Any case or dashes redirect (301) to uppercase without dashes. ROR IDs, ORCID iDs and ISSNs are recognised and named as such.

Display:

- Valid / inactive / expired / revoked status.
- Member or organization name, subject to privacy policy.
- Membership category.
- ID.
- Issue date.
- Certificate status.
- Verification timestamp.

Important disclaimer:

"Membership confirms registration with this network. It does not independently certify academic qualifications, professional licensing, institutional accreditation or research quality."

Certificate verification must use database records, not merely validate that a PDF exists.

## 4.6 Membership lifecycle

Support:

- Pending.
- Active.
- Suspended.
- Revoked.
- Expired, if a future membership policy requires expiry.
- Deleted or anonymized, subject to legal retention requirements.

The initial free membership should not expire automatically.

Certificate revocation and suspension must be logged.

---

# PART 5 — VERIFICATION SYSTEM

Verification must be layered and claim-specific.

Do not use one generic verified badge to imply that every profile detail is confirmed.

## 5.1 Verification levels

### Level 0 — Registered

- Email verified.
- Account active.
- Membership generated.

### Level 1 — Identity linked

- ORCID authenticated through OAuth, where legally and technically permitted.
- Other supported identity integrations may be added later.

This confirms control of the linked identity, not academic qualifications.

### Level 2 — Affiliation confirmed

Possible evidence:

- Institutional email verification.
- Confirmation from an authorized institutional representative.
- Official institutional directory.
- Other acceptable evidence reviewed by administrators.

**Work email rules** (added 2026-12-25)

- **What it proves:** control of a mailbox at that domain. The badge says "Email at <domain> confirmed" and never names a role or job title.
- **What it doesn't do:** it never verifies the organization's page or gives control of it.
- **Accepted domains** for the institution the member chose:
  1. Domains listed for it in ROR.
  2. Domains confirmed by its representatives.
  3. Domains approved by staff.
- **It works for institutions that have not joined iSage.**
- **No domain in ROR:** staff approve the domain of the institution's website once. It then works for everyone there.
- **Staff approval** uses the Public Suffix List to find the registrable domain. If the institution sits under a larger one's domain, staff approve only its own host name.
- **Never accepted:** public suffixes, shared or free hosting domains (blogspot.com, wixsite.com, sites.google.com, github.io and similar), free webmail and disposable email domains. The shared-hosting blocklist lives in config. It applies to every source, including ROR and representatives.
- **Suffixes owned by one institution:** some universities put their own domain on the Public Suffix List (`rub.de`). An address directly at that domain counts, one at a subdomain does not.
- **Subdomains** count (`name@dept.example.edu`). Alumni subdomains do not.
- **Expiry:** the member confirms again every 12 months.

Enrollment is a separate claim for students, shown by a student email address or an enrollment letter. It expires after one year and can be renewed.

### Level 3 — Academic credentials reviewed

Possible evidence:

- Degree certificate.
- Professional qualification.
- Institutional employment confirmation.
- Academic appointment evidence.

Documents must be securely stored and visible only to authorized reviewers.

### Authorship

- Confirms that a member is an author of a specific publication.
- Never approved on a name match alone. A Crossref or OpenAlex match is only a suggestion the member can claim.
- Confirmed by an authenticated ORCID iD, or by staff review.
- While ORCID is off (D8), staff review is the fallback and the only way to confirm authorship.

### Organization verification

Organization verification must require:

- Evidence that the organization exists.
- Official website or domain.
- Relevant registration or institutional information where appropriate.
- Evidence that the applicant is authorized to represent it.
- Manual review where automated verification is insufficient.

### Journal and publisher verification

Require appropriate evidence such as:

- Official journal website.
- ISSN information.
- Publisher identity.
- Editorial and publishing information.
- Official contact details.
- Evidence of authority to manage the profile.

Do not imply that membership equals quality certification.

## 5.2 Verification administration

Admin must be able to:

- Review applications.
- Request additional documents.
- Approve or reject individual claims.
- Record reasons.
- Add internal reviewer notes.
- Set verification scope.
- Set expiry/review dates where appropriate.
- Revoke previously approved verification.
- View complete audit history.

---

# PART 6 — SCHOLARLY PUBLICATIONS AND EXTERNAL IDENTIFIERS

## 6.1 Publication records

Create a central publication database.

Fields:

- Title.
- Abstract, only if its licence allows it. Otherwise link to the publisher (2026-12-25).
- Publication type.
- Authors.
- Author order.
- Journal or publisher.
- Publication date.
- Volume.
- Issue.
- Page range.
- DOI.
- ISBN.
- ISSN where relevant.
- URL.
- License.
- Language.
- Keywords.
- Subject classifications.
- Source.
- Source record identifier.
- Metadata verification status.

## 6.2 Publication ownership and authorship

Support multiple authors per publication.

Each author may be linked to a member profile.

Do not automatically assign a publication to a person merely because their name matches.

Author matching should use a combination of:

- ORCID.
- DOI metadata.
- Institutional affiliation.
- Name.
- Co-authorship relationships.
- Manual confirmation.

Imported publication records should be marked as imported.

Members should be able to:

- Claim an unlinked publication.
- Reject an incorrect author match.
- Add a missing publication.
- Request correction.
- Report inaccurate metadata.

## 6.3 External integrations

Build an integration layer with separate provider adapters.

### ORCID

Potential functionality:

- OAuth authentication.
- Authenticated ORCID iD collection.
- Read permitted public profile data.
- Import works and affiliations where permitted.
- Synchronize records where authorized.
- Preserve user control and consent.

Critical compliance requirement:

Do not assume the ORCID Public API is suitable for a platform that may generate revenue or be connected to a revenue-generating service.

Before production implementation:

- Review current ORCID terms.
- Determine the correct API access model.
- Obtain appropriate credentials and permissions.
- Test against ORCID sandbox.
- Document approved use cases.
- Store consent and access tokens securely.

Design the application so the ORCID adapter can be disabled or replaced without affecting the rest of the platform.

### Crossref

Potential functionality:

- DOI metadata lookup.
- Publication metadata import.
- Author metadata.
- Journal metadata.
- Publisher information.
- Reference information where available.
- Journal lookup by ISSN.

### ROR

Potential functionality:

- Institution identity lookup.
- ROR identifier storage.
- Organization matching.
- Institution metadata import.
- Email domains for work-email checks (5.1).

The ROR data is imported into a local copy and refreshed monthly (added 2026-12-25):

- Organization autocomplete uses the local copy only, never the live API.
- A failed or suspicious import changes nothing. The last good copy stays in use.
- Unclaimed organizations update automatically. On a claimed organization, the representative sees "ROR update available" and chooses what to accept. They are reminded after 30 days, and staff can decide after 60. Nothing is accepted automatically. After a decline, staff can still see ROR's version.
- When ROR retires a record, references move to its successor and are flagged for staff review.
- Staff receive an email summary of every run.
- An organization page is created only when a member first picks that institution (2026-12-25).
- The import never creates a member or a profile.

The full rules are in `INTEGRATION_SPECIFICATION.md`, section 3.

### OpenAlex

Potential functionality:

- Scholarly works discovery.
- Author and institution matching.
- Research topic discovery.
- Publication metadata enrichment.
- Journal lookup by ISSN.

Observe provider terms, rate limits and attribution requirements.

### DataCite

Potential functionality:

- Dataset metadata.
- DOI records.
- Research software and other research outputs.

### Journals and ISSN

Added 2026-12-25.

- The ISSN check digit is tested offline first. Crossref and OpenAlex are then searched by ISSN.
- The ISSN Portal is a link only, because its API is paid.
- A valid ISSN says nothing about a journal's quality, and the interface must never suggest that it does.

### Companies

Added 2026-12-25.

- Company names come from GLEIF (legal entity identifiers, CC0) and from ROR's company records.
- Many companies are in neither, so free text is always allowed.
- OpenCorporates is not used.

### Google Scholar

Do not scrape Google Scholar automatically.

Allow members to link their Google Scholar profile as an external profile URL.

## 6.4 Integration data principles

Every imported record should retain:

- Provider.
- External ID.
- Source URL.
- Import date.
- Last synchronization date.
- Data provenance.
- Consent status where applicable.
- Verification status.

Do not silently overwrite member-entered data.

Provide conflict resolution and manual correction.

Import publications by DOI and from OpenAlex only. Google Scholar, ResearchGate, Academia.edu and Vidwan are links only and are never scraped.

## 6.5 Linked identifiers

Added 2026-12-25. Linked identifiers are secondary references. The iSage ID is the primary one.

One table, `linked_identifiers`, serves people and organizations. Fields: entity, type, normalized value, status, visibility, source, verified_at and verified_by.

| For | Types at the start |
|---|---|
| People | ORCID, Scopus, ResearcherID, Google Scholar, ResearchGate, Academia.edu, LinkedIn, GitHub, X, Vidwan ID, website. Added 2026-12-28: Bluesky, YouTube, Facebook, Instagram |
| Organizations | ROR, ISSN print, ISSN online (journals only), ISNI, Wikidata, LEI (companies), Crossref member, website |

- **Types are a config list.** A new type needs no migration, and no code unless it needs a new kind of check digit.
- **Checks:** ORCID, ISSN, ROR, ISNI and LEI check digits, and an address pattern for each link type.
- **Status:** self-reported, verified (by OAuth or a registry together with proof of control) or staff-reviewed. A page made from ROR has the status "imported", which never shows a verified mark. A self-reported link never shows a verified mark.
- **A registry match is not verification.** Finding a ROR, ISSN or LEI in its registry proves it exists, not who owns it. A confirmed domain or staff review is also needed.
- **ORCID** stays self-reported until ORCID sign-in is enabled (D8). Staff cannot mark it as reviewed.
- **ISSNs** belong to journal pages only. Publishers connect through their journals (D5).
- **One owner:** a verified or staff-reviewed ORCID, ROR, ISSN or LEI belongs to one entity. A competing claim is hidden and goes to the review queue, and the claimant is not told who holds it.
- **ROR IDs** are stored as full URLs (`https://ror.org/…`).
- **Visibility** is set per link. The stricter of the link's and the section's setting applies.
- The organization's website stays in `organizations.website_url`, because domain checks use it.

---

# PART 7 — ACADEMIC NETWORKING AND COMMUNITY

## 7.1 Connections and follows

Support:

- Follow member.
- Unfollow member.
- Send connection request.
- Accept connection.
- Reject connection.
- Withdraw request.
- Remove connection.
- Block member.
- Report member.

Connection states must be properly managed.

## 7.2 Collaboration requests

Members should be able to post collaboration requests.

Examples:

- Seeking co-author.
- Research collaboration.
- Research methodology assistance.
- Joint grant application.
- Academic supervision.
- Conference collaboration.
- Research group formation.
- Interdisciplinary project.

Fields:

- Title.
- Description.
- Subject area.
- Required expertise.
- Collaboration type.
- Country or location preference.
- Remote / in-person.
- Deadline.
- Visibility.
- Status.

## 7.3 Research groups

Allow members to create groups around:

- Research topics.
- Academic disciplines.
- Projects.
- Institutions.
- Interdisciplinary interests.

Features:

- Group profile.
- Description.
- Membership requests.
- Group administrators.
- Group discussions.
- Shared resources.
- Events.
- Member directory.
- Group visibility settings.

## 7.4 Academic Q&A

Provide a question-and-answer module.

Features:

- Ask question.
- Add description.
- Select discipline.
- Add keywords.
- Answer question.
- Comment.
- Vote/helpful response.
- Mark accepted answer.
- Report content.
- Moderator controls.
- Search and filters.

Use structured URLs and public indexing for approved public questions and answers.

Do not allow spam or automated low-quality content to flood search engines.

## 7.5 Mentorship

Support:

- Mentor profiles.
- Mentor availability.
- Expertise areas.
- Mentorship requests.
- Request acceptance/rejection.
- Session scheduling.
- Session notes visible only to authorized participants.
- Reviews and feedback, with moderation.

The basic mentorship discovery and request feature should be free.

Paid sessions may be introduced later as an optional service.

## 7.6 Messaging

Support private messaging between members.

Requirements:

- Permission-controlled messaging.
- Connection-based messaging option.
- Message requests.
- Block/report.
- Spam protection.
- Notification preferences.
- Secure storage.
- Rate limits.

Do not expose private messages in search engines or public profile pages.

---

# PART 8 — EVENTS AND ACADEMIC OPPORTUNITIES

## 8.1 Events

Allow verified organizations and approved members to create:

- Conferences.
- Webinars.
- Seminars.
- Workshops.
- Faculty development programs.
- Academic meetings.
- Research presentations.
- Training events.

Event fields:

- Event title.
- Description.
- Organizer.
- Start/end date.
- Time zone.
- Venue.
- Online meeting URL.
- Registration URL.
- Subject areas.
- Event image.
- Contact information.
- Registration deadline.
- Visibility.
- Approval status.

## 8.2 Opportunities

Support listings for:

- Reviewer opportunities.
- Editorial board opportunities.
- Research assistantships.
- PhD positions.
- Postdoctoral positions.
- Faculty openings.
- Research collaboration.
- Scholarships.
- Grants.
- Fellowships.
- Academic internships.
- Conference calls for papers.

Each listing must include:

- Listing organization.
- Description.
- Eligibility.
- Required skills.
- Location.
- Deadline.
- External application URL or internal application workflow.
- Approval status.
- Expiry date.

Do not imply that an opportunity is legitimate until its source and listing have been appropriately reviewed.

---

# PART 9 — SEARCH AND DISCOVERY

## 9.1 Global search

Implement a central search experience covering:

- Researchers.
- Educators.
- Institutions.
- Departments.
- Journals.
- Publishers.
- Publications.
- Research groups.
- Events.
- Opportunities.
- Questions and discussions.

## 9.2 Advanced filters

For people:

- Country.
- Academic role.
- Institution.
- Discipline.
- Research interest.
- ORCID linked.
- Verified claim.
- Region (worked out from the country, not stored on the profile).
- Organization type.
- Publication type.
- Research experience.

For organizations:

- Country.
- Organization type.
- Subject area.
- Verification status.
- ROR identifier.

For journals:

- Subject.
- Publisher.
- ISSN.
- Publication model.
- Open access status.
- Country.
- Verification status.

For publications:

- Author.
- DOI.
- Publication type.
- Year.
- Subject.
- Journal.
- Publisher.

## 9.3 Search technology

Start with database-backed search if necessary.

Design an abstraction that allows future integration with Meilisearch or another dedicated search engine.

Search requirements:

- Full-text search.
- Typo tolerance where supported.
- Relevance ranking.
- Filtering.
- Pagination.
- Search indexing jobs.
- Reindexing support.
- Synonyms and aliases where useful.

Never rank profiles purely by publication count or citation count.

Filter rules (added 2026-12-25):

- Publications can also be filtered by citation range, open access and "has DOI", and sorted by relevance, date or citations.
- Filter counts below a minimum are hidden, so small groups cannot be singled out. The minimum is an admin setting (default 10).
- There is no gender filter.
- Directories do not search by iSage ID. That stays on `/verify`, which keeps the name private unless the member allows it (D4).

---

# PART 10 — SEO AND AEO REQUIREMENTS

SEO must be a core architectural requirement, not a plugin added at the end.

The platform should be designed to acquire organic search traffic from genuine academic profiles, institutional pages, journals, publications, research topics and useful public discussions.

## 10.1 Technical SEO

Implement:

- Server-side rendered public pages.
- Human-readable URLs.
- Unique title tags.
- Unique meta descriptions.
- Canonical URLs.
- XML sitemap index.
- Separate sitemap files by content type.
- Robots.txt.
- Open Graph metadata.
- Social sharing metadata.
- Breadcrumbs.
- Clean pagination.
- Correct HTTP status codes.
- Redirect management.
- Image optimization.
- Fast loading.
- Mobile-friendly layout.
- Accessible semantic HTML.
- HTTPS.
- Internal linking.
- Structured data.

Avoid relying entirely on client-side rendering for public pages.

## 10.2 SEO-friendly URLs

Examples:

/profile/john-smith

/researchers/john-smith

/organization/university-of-example

/journal/international-journal-of-example

/publisher/example-academic-publishing

/publication/example-research-paper

/research-groups/artificial-intelligence

/questions/research-methodology-example

/events/international-research-conference

Use stable slugs.

If a slug changes, create a permanent redirect from the old URL.

## 10.3 Metadata management

Create a reusable SEO service.

Every indexable public entity should support:

- SEO title.
- Meta description.
- Canonical URL.
- Open Graph title.
- Open Graph description.
- Open Graph image.
- Robots directives.
- Structured data settings.

Allow administrators to configure global defaults and individual pages to override them.

Prevent duplicate metadata across large directories.

## 10.4 Structured data

Implement appropriate Schema.org structured data where the page content supports it.

Possible types:

- Person.
- Organization.
- EducationalOrganization.
- CollegeOrUniversity.
- ScholarlyArticle.
- Article.
- Book.
- Event.
- DiscussionForumPosting.
- BreadcrumbList.
- WebSite.
- ProfilePage.

Use accurate data only.

`sameAs` lists only linked identifiers that are public and either verified or staff-reviewed (6.5).

Do not add unsupported claims or misleading review/rating markup.

Validate generated structured data.

## 10.5 XML sitemaps

Generate dynamic XML sitemaps for:

- Public researcher profiles.
- Public educator profiles.
- Organizations.
- Universities.
- Journals.
- Publishers.
- Publications.
- Public research groups.
- Public events.
- Approved public questions.

Requirements:

- Include only canonical URLs.
- Exclude private profiles.
- Exclude drafts.
- Exclude suspended or deleted records.
- Exclude thin or incomplete pages.
- Exclude duplicate URLs.
- Use last-modified timestamps where reliable.
- Split sitemaps according to search engine limits.
- Generate a sitemap index.
- Support automatic regeneration or cache invalidation.

## 10.6 Robots and indexing rules

Implement clear indexing policies.

Examples:

- Public complete profiles: indexable if member opts in.
- Private profiles: noindex and inaccessible to anonymous users.
- Admin pages: noindex and protected.
- Login and registration pages: noindex.
- Search-result filter combinations: carefully controlled to avoid crawl traps.
- Draft and pending content: noindex.
- Duplicate pages: canonicalized.
- Public verification pages: indexability configurable; default should avoid exposing unnecessary personal information.

Do not expose private profile details through JSON endpoints or sitemap files.

## 10.7 AEO and answer-engine visibility

Create high-quality, crawlable pages that clearly answer academic identity and research discovery questions.

Examples:

- Researcher profile pages.
- University and institution descriptions.
- Journal scope pages.
- Publisher profiles.
- Publication records.
- Research topic pages.
- Academic event pages.
- Public Q&A pages.

Implement:

- Clear headings.
- Descriptive introductions.
- Accurate entity information.
- Consistent names and identifiers.
- Author and affiliation relationships.
- Structured data.
- Strong internal links.
- Descriptive image alt text.
- Accurate publication metadata.

Do not create mass-generated, low-value SEO pages.

Do not create artificial FAQs or invented statistics simply to target search queries.

## 10.8 SEO administration

Provide an SEO dashboard showing:

- Indexable URL counts.
- Sitemap generation status.
- Pages with missing titles.
- Pages with missing descriptions.
- Duplicate metadata.
- Missing canonical URLs.
- Broken internal links where detectable.
- Redirect chains.
- Pages returning errors.
- Structured data validation status.
- Last sitemap generation time.

Support future integration with:

- Google Search Console.
- Bing Webmaster Tools.
- Analytics platforms.

Store API credentials securely and make integrations optional.

---

# PART 11 — ADMINISTRATION AND GOVERNANCE

Build a complete administration area.

## 11.1 Admin roles

- Super Administrator.
- Platform Administrator.
- Membership Administrator.
- Verification Officer.
- Organization Administrator.
- Content Moderator.
- Community Moderator.
- SEO Manager.
- Event Manager.
- Support Administrator.

Use granular permissions rather than relying only on broad role names.

## 11.2 Admin dashboard

Show:

- Total members.
- Active members.
- Pending members.
- New registrations.
- Individual members by role.
- Organization counts.
- Verified organizations.
- Verification requests.
- Publications.
- Connections.
- Active research groups.
- Questions and answers.
- Upcoming events.
- Opportunities.
- Reports and moderation cases.
- Integration health.
- Queue status.
- System health.

The first panel is "Needs attention": what waits for a decision by the person who is signed in, late items first, each with a link to its queue.

Statistics must be database-driven.

## 11.3 Moderation

Admin must be able to:

- Review reported profiles.
- Review discussions.
- Review questions and answers.
- Review events.
- Review opportunities.
- Suspend accounts.
- Restrict content.
- Remove inappropriate material.
- Handle appeals.
- Maintain audit history.

Use moderation reasons and internal notes.

## 11.4 Organization representatives

An organization may have multiple authorized administrators.

Support:

- Organization owner.
- Organization administrator.
- Editor.
- Read-only representative.

An individual must not gain control of an organization merely by adding its name to their profile.

Require a formal claim and approval process.

- A public page without an owner can be claimed. The page does not change until staff approve.
- One request per page can be approved. After that, the owner invites other representatives.
- Staff can merge two pages of one institution. The representatives of both manage the page that stays. Two institutions with separate active ROR records cannot be merged.
- Staff never decide about, or merge, an organization they represent or asked to manage.

## 11.5 Admin configuration

Added 2026-12-24.

**Done:** footer text and social links in Admin → Settings & branding. Brand images: logo symbol, white symbol, browser tab icon, app and e-mail icon, social sharing image and certificate seal, each with a preview before saving. The first upload of a logo also makes its white version and icons.

**Not needed any more (2026-12-26):** a "regenerate all certificates" button. Certificates update when they are opened. `php artisan membership:regenerate-certificates` still updates all of them at once.

**Before launch (all built):**

| Addition | Requirements |
|---|---|
| Editable info pages and home page (**done**, 2026-12-26) | Draft, preview, publish and version history. Restricted formatting, sanitised on the server. The membership disclaimer cannot be removed. Publishing new terms or privacy text also sets a new `policy_versions` value, so consents stay tied to the text that was accepted. |
| Email templates (**done**, 2026-12-26) | Subject and body per notification type, with a fixed list of placeholders, preview and reset to default. Security and data-request emails can be reworded but not switched off, and their action link cannot be removed. |
| Feature switches (**done**) | Registration open/closed, ORCID, Turnstile. Minimum age already exists as a setting. ORCID and Turnstile cannot be switched on until their keys are set, and ORCID also needs membership (D8). The honeypot and rate limits stay on when Turnstile is off. Every change is audited. |
| Announcements banner (**done**) | One site-wide banner with text, an optional link, and start and end dates. Plain text only. |
| Directory visibility (**done**) | Choose which public directories are open. A closed directory returns 404 and is left out of menus and sitemaps. |
| Formal name (**done**) | Its own setting, used on legal pages and in the footer. The footer text setting stays for anything else. |
| Secrets status (**done**) | Secrets stay in `.env`. Admin shows only "set" or "not set" for each one: never the value, its length or part of it, and no way to edit it. |

---

# PART 12 — DATABASE DESIGN

Use MySQL with InnoDB, appropriate indexes, foreign keys, unique constraints and migrations.

Use UUIDs or ULIDs for internal public-safe identifiers where appropriate.

Use numeric primary keys internally if beneficial for database performance.

Never expose sequential internal IDs as the only public identifier.

The following is the minimum logical schema. Expand it as necessary after preparing the entity relationship diagram.

## 12.1 Identity and accounts

- users
- user_roles
- roles
- permissions
- role_permissions
- individual_profiles
- profile_contacts
- profile_visibility_settings
- linked_identifiers (people and organizations, 6.5)
- user_preferences
- user_consents
- user_sessions

## 12.2 Membership

- membership_types
- memberships
- public_ids
- membership_certificates
- certificate_templates
- certificate_verifications
- membership_status_history

## 12.3 Organizations

- organizations
- organization_types
- organization_domains
- organization_profiles
- organization_members
- organization_roles
- organization_claims
- organization_departments
- organization_affiliations
- organization_verification_requests

## 12.4 Verification

- verification_requests
- verification_claims
- verification_evidence
- verification_reviews
- verification_events
- verification_statuses

## 12.5 Academic information

- academic_qualifications
- professional_experience
- research_interests
- profile_research_interests
- subject_areas
- subject_area_hierarchies
- academic_specializations
- professional_certifications
- awards

## 12.6 Publications

- publications
- publication_authors
- publication_identifiers
- publication_sources
- publication_subjects
- publication_claims
- publication_import_logs
- publication_corrections
- journals
- publishers
- journal_editors
- journal_publisher_links

## 12.7 Research activities

- research_projects
- research_project_members
- research_groups
- research_group_members
- research_group_posts
- research_group_resources

## 12.8 Networking

- follows
- connections
- connection_requests
- collaboration_requests
- collaboration_interests
- mentorship_profiles
- mentorship_requests
- mentorship_sessions
- conversations
- conversation_members
- messages
- message_attachments
- notifications
- notification_preferences

## 12.9 Community

- questions
- question_tags
- answers
- answer_comments
- votes
- discussions
- discussion_comments
- content_reports
- moderation_cases

## 12.10 Events and opportunities

- events
- event_organizers
- event_registrations
- opportunities
- opportunity_categories
- opportunity_applications
- calls_for_papers

## 12.11 Integrations and system

- integrations
- integration_accounts
- integration_tokens
- integration_sync_jobs
- integration_sync_logs
- api_logs
- webhook_logs
- audit_logs
- system_settings
- seo_metadata
- redirects
- sitemap_generations
- support_tickets
- data_export_requests
- account_deletion_requests

## 12.12 Database requirements

For each table, define:

- Primary key.
- Foreign keys.
- Unique constraints.
- Required fields.
- Nullable fields.
- Appropriate indexes.
- Created and updated timestamps.
- Soft deletes where appropriate.
- Status fields.
- Data ownership.
- Audit requirements.

Use pivot tables for many-to-many relationships.

Avoid putting multiple IDs or lists into comma-separated text fields.

Use JSON only for flexible attributes that genuinely need it, not as a substitute for relational database design.

Create an ER diagram and document all major relationships before implementation.

---

# PART 13 — APPLICATION ARCHITECTURE

## 13.1 Technology stack

Preferred stack:

- PHP 8.4.
- Latest stable Laravel release compatible with the production environment.
- MySQL 8.x.
- Laravel Eloquent ORM.
- Laravel queues.
- Redis for caching and queues where available.
- Vue 3.
- Inertia.js.
- Tailwind CSS.
- Vite.
- Meilisearch for advanced search when justified.
- S3-compatible storage or Cloudflare R2 for uploaded documents and images.
- PDF generation library for certificates.
- Laravel scheduler for scheduled operations.
- REST API with versioning.

Claude must verify current framework compatibility before installing dependencies.

Do not use abandoned packages.

## 13.2 Architecture approach

Use a modular monolith.

Do not start with microservices.

Organize the application into clearly separated domains:

1. Identity.
2. Membership.
3. Individual Profiles.
4. Organizations.
5. Verification.
6. Publications.
7. Integrations.
8. Search.
9. Networking.
10. Community.
11. Events.
12. Opportunities.
13. Notifications.
14. SEO.
15. Administration.
16. Reporting.

Use service classes, actions, policies, events, listeners, jobs and repositories only where they add genuine value.

Avoid unnecessary abstraction.

## 13.3 API

Prepare a versioned API:

/api/v1

Potential endpoints:

- /api/v1/members
- /api/v1/profiles
- /api/v1/organizations
- /api/v1/memberships
- /api/v1/publications
- /api/v1/journals
- /api/v1/publishers
- /api/v1/search
- /api/v1/events
- /api/v1/opportunities

API access must use authentication, authorization, throttling and appropriate response validation.

Private information must never be exposed through public API responses.

---

# PART 14 — SECURITY, PRIVACY AND COMPLIANCE

Security is mandatory.

Implement:

- Secure password hashing.
- CSRF protection.
- XSS protection.
- SQL injection prevention.
- Input validation.
- Output escaping.
- Rate limiting.
- Email verification.
- Secure password reset.
- Session security.
- Permission checks.
- File upload validation.
- Private file storage.
- Encrypted secrets.
- Secure token storage.
- Audit logging.
- Admin MFA where practical.
- Backup and recovery.
- Security headers.
- HTTPS enforcement.
- Dependency vulnerability checks.

## 14.1 Privacy

Users must control:

- Profile visibility.
- Contact information.
- Academic history visibility.
- Publication display preferences.
- Organization affiliation display.
- Search-engine indexing preference.
- Notification preferences.

Never expose private email addresses, phone numbers, private messages or verification documents publicly. Since 2026-12-30 (owner), profiles show no contact details to anyone; members can only remove entries they added earlier.

## 14.2 Data protection

Provide:

- Privacy policy.
- Terms of service.
- Cookie policy where applicable.
- Data export.
- Account deletion request.
- Consent records.
- Retention policies.
- Data correction process.

Consider applicable privacy laws, including GDPR where relevant.

### IP addresses

Added 2026-12-25.

- Used only for security and rate limits.
- Never shown to anyone, including staff.
- No city-level lookup and no third-party IP lookup service. The country guess at sign-up comes from Cloudflare (4.1).
- Web server logs keep full addresses for 30 days.
- The app stores only a keyed hash, and clears it after 90 days. This covers audit, sign-up, sign-in and consent records.
- Consent records keep the date and policy version after the hash is cleared.

## 14.3 File management

Support profile photographs, organization logos, verification documents and permitted attachments.

Validate file type, extension, MIME type and size.

Store verification documents in private storage.

Use temporary signed URLs for authorized access.

Never place private verification documents in public web directories.

## 14.4 Abuse prevention

Implement:

- Registration throttling.
- CAPTCHA or equivalent risk-based protection.
- Spam detection.
- Suspicious account monitoring.
- Duplicate account detection.
- Reporting and blocking.
- Message rate limits.
- Moderation queues.

---

# PART 15 — EMAIL AND NOTIFICATIONS

Create reusable email templates.

Required notifications:

- Welcome email.
- Email verification.
- Password reset.
- Membership activated.
- Membership certificate generated.
- Verification submitted.
- Verification approved.
- Verification rejected.
- Additional evidence requested.
- Connection request received.
- Connection accepted.
- Collaboration request received.
- Mentorship request received.
- Message received.
- Event registration confirmation.
- Opportunity application confirmation.
- Moderation notice.
- Security alert.

Support:

- Email.
- In-app notifications.
- Future push notifications.

All notifications should be queue-driven.

Members must be able to manage notification preferences.

---

# PART 16 — PERFORMANCE AND SCALABILITY

Design for gradual growth.

Requirements:

- Database indexing.
- Query optimization.
- Eager loading.
- Pagination.
- Caching.
- Queue processing.
- Background publication imports.
- Background PDF generation.
- Image resizing.
- CDN compatibility.
- Sitemap caching.
- Search indexing.
- Rate limiting.
- Slow query monitoring.
- Queue failure monitoring.

Do not perform large external API calls during normal page rendering.

External integrations must run asynchronously wherever possible.

---

# PART 17 — BACKUP, DEPLOYMENT AND OPERATIONS

Provide deployment instructions for a Linux server, including Oracle Cloud compatibility.

Requirements:

- Nginx.
- PHP-FPM.
- MySQL.
- Redis where available.
- Queue worker management.
- Scheduler configuration.
- SSL.
- Firewall configuration.
- Environment configuration.
- Log rotation.
- Database backups.
- File storage backups.
- Monitoring.
- Health checks.
- Deployment rollback procedure.

Do not assume unlimited server resources.

The application must be able to run on a modest VPS initially and scale as membership increases.

Provide separate local, staging and production environments.

Never commit production credentials or API secrets to Git.

Provide `.env.example` with placeholders only.

---

# PART 18 — ANALYTICS AND BUSINESS INTELLIGENCE

Create an internal analytics dashboard.

Track:

- Registrations.
- Active members.
- Completed profiles.
- Member categories.
- Verified identities.
- Confirmed affiliations.
- Verified organizations.
- Publications linked to members.
- ORCID connections.
- Connections formed.
- Collaboration requests.
- Research group activity.
- Q&A activity.
- Events.
- Opportunities.
- Search usage.
- Member retention.

Do not use publication counts as a proxy for academic quality.

Provide CSV export for authorized administrators.

The site's own statistics share nothing with third parties. Google Analytics counts visits to general public pages only after the visitor accepts (owner, 2026-12-28; see "Visit statistics"). Third-party badges (for example Altmetric or Dimensions) load only when a visitor clicks them. Support Google Search Console.

---

# PART 19 — UI AND DESIGN SYSTEM

The design should feel like a credible international academic network.

Design direction:

- Minimalist.
- Professional.
- Modern.
- Academic.
- Accessible.
- Responsive.
- Fast.
- Consistent.

Avoid excessive gradients, decorative animation, cluttered cards and social-media-style visual noise.

Use:

- Clear typography.
- Strong information hierarchy.
- Consistent spacing.
- Accessible color contrast.
- Professional profile layouts.
- Well-designed data tables.
- Clear forms.
- Helpful empty states.
- Responsive navigation.

Create reusable components:

- Header.
- Footer.
- Sidebar.
- Profile card.
- Organization card.
- Publication card.
- Membership badge.
- Verification indicator.
- Search component.
- Filter component.
- Pagination.
- Modal.
- Form fields.
- Notification panel.
- Breadcrumb.
- Dashboard widgets.

Create a cohesive design system with documented tokens.

## Images, video and animation

Added 2026-12-25.

- **Plan first:** a list of pages and what each one gains, approved before anything is built.
- **Sources:** Unsplash, Pexels, Openverse (CC0 or CC BY only), Wikimedia Commons (each file checked) and open SVG sets. No NC or ND licences.
- **Never:** university or journal logos, photos or AI images presented as real members, or fake testimonials.
- **Self-hosted:** no hotlinking.
- **Credits:** every file is recorded in `docs/MEDIA_CREDITS.md` with its source URL, author and licence. A public `/credits` page carries the CC BY attributions.
- **Formats:** WebP or AVIF with `srcset` and lazy loading. Short muted MP4 or WebM with a poster image instead of GIF.
- **Animation:** CSS or SVG only, with no new JavaScript libraries on public pages. It must explain something, not decorate, and respect `prefers-reduced-motion`.
- **Accessibility:** alt text on every image and captions on any video with speech.
- **Budget:** home page under about 500 KB on first load, and Lighthouse performance and accessibility at 90 or more. Report sizes before and after.

---

# PART 20 — DEVELOPMENT PHASES

> What is still open is listed in [TODO.md](TODO.md). This part holds the rules for each item.

Build in controlled phases. Do not attempt to implement everything in one unreviewed code-generation step.

## Phase 0 — Architecture and project foundation

Deliver:

- Confirmed technology stack.
- Product architecture.
- ER diagram.
- Database schema proposal.
- Module structure.
- UI design direction.
- Security plan.
- Development roadmap.
- Installation and setup documentation.

Do not start large feature development until the architecture is reviewed.

## Phase 1 — Core platform

Implement:

- Laravel project.
- Authentication.
- Email verification.
- User roles.
- Individual registration.
- Organization registration.
- Basic profiles.
- Organization profiles.
- Admin panel.
- Permissions.
- Responsive public website.
- Core navigation.

## Phase 2 — Membership and verification

Implement:

- Membership categories.
- Unique iSage ID.
- Membership lifecycle.
- Certificate generation.
- QR verification.
- Verification requests.
- Evidence upload.
- Admin review.
- Organization claims.

## Phase 3 — Scholarly identity

Implement:

- ORCID integration framework.
- External identity links.
- Publication database.
- DOI lookup.
- Crossref adapter.
- ROR adapter.
- OpenAlex adapter.
- Publication claiming.
- Author matching.
- Data provenance.
- Linked identifiers for people and organizations (6.5), built first because author matching uses ORCID.
- Local ROR copy with a monthly refresh (6.3).
- Work-email rules for institutions that have not joined (5.1).
- Journal lookup by ISSN and company lookup through GLEIF (6.3).
- Country pre-fill (4.1), and removal of the region field from profiles (3.4).
- Clearing of IP hashes after 90 days (14.2). This must work before launch, because the privacy page promises it.
- Profile sections for research projects, patents and theses guided.
- Open-access label on publications.

Enable each provider only after its terms, credentials and permissions are confirmed.

## Phase 4 — Search and SEO

Implement:

- Global search.
- Directory filters.
- Search indexing.
- Public profile pages.
- Organization pages.
- Journal and publisher pages.
- SEO metadata.
- Structured data.
- XML sitemaps.
- Robots.txt.
- Canonical URLs.
- Redirect management.
- Search engine diagnostics.
- Reviewer and expert finder by field, institution and region.
- Quick stats, related profiles and owner-only profile views.
- Completeness score shown to the member only.
- `sameAs` from linked identifiers.

## Phase 5 — Networking and community

Implement:

- Follow.
- Connections.
- Collaboration requests.
- Research groups.
- Q&A.
- Discussions.
- Messaging.
- Notifications.
- Moderation.

## Phase 6 — Events and opportunities

Implement:

- Events.
- Registration.
- Opportunities.
- Reviewer opportunities.
- Calls for papers.
- Mentorship.
- Application workflows.
- Peer Review Recognition: badges at 3, 10 and 25 reviews. Each review must be confirmed by the journal and is never self-claimed. The badge names the journals but never reveals which manuscripts were reviewed. Do not call it "certified".
- Badge catalogue in admin: name, criteria, expiry and who can confirm each badge.
- iSage memberships and recognitions shown on the profile with their credential ID.

## Phase 7 — Growth and optimization

Implement:

- Bulk onboarding by organization representatives, only with each member's consent. Staff never edit a member's profile without it.
- Organization imports.
- Advanced analytics.
- Search optimization.
- PWA capabilities.
- API expansion.
- Additional language support, including an on-page translation option.
- Map of projects, events and opportunities. OpenStreetMap with attribution; map code loads only on that page, and tiles only when the visitor opens the map.
- iSage awards shown on the profile with their credential ID.
- Advanced moderation.
- Performance improvements.
- Admin screens for membership levels (criteria, yearly cap, nomination rounds, committee members), awards and spotlights (categories, rounds, judges, winners, featured profiles), and partners and sponsors (list, logos, sponsored-item labels).

## Launch hardening additions

Added 2026-12-25. See also 11.5.

- Accessibility help page. The skip-to-content link already exists.
- Images, video and animation (Part 19), with media credits.
- Staging ended on 2026-12-28. Every release goes to isage.org, started by hand after the full tests.

- Off-server backups and a tested restore, SPF, DKIM and DMARC passing, and an alert when a disk is 80% full. Added 2026-12-26. **The 50 GB volume is postponed (owner, 2026-12-28).** The public site starts in the existing 15 GB. The volume is added when that space reaches 70% or the server's own disk 85%; the server check reports it.
- Leadership names on the trust pages come from the owner. Until then the pages have placeholders, and the launch blocker below stays open.

## Journal list (approved 2026-12-26)

- A local copy of journal names and ISSNs from Crossref, like the ROR copy. It is used only for suggestions while typing and for ISSN checks.
- The journal directory also searches this copy, and the institution directory the ROR copy (owner, 2026-12-28). Results that have no page here are shown apart, as "Not on … yet", with name, place or publisher, ROR ID or ISSN, and a button to claim or add. They appear as answers to a search, ordered by how well they match, and from A to Z while a directory is still short. They are never indexed.
- Metadata only. No public journal page exists until a member links or claims the journal, and unclaimed pages are never indexed.
- Every publisher is treated the same.
- **Not decided:** importing the articles of a journal. If it is ever built, a journal's representative opts in, on equal terms for any publisher.

## Backlog: affiliation and lookups

Added 2026-12-25.

- Institutional login through eduGAIN or InAcademia.
- ORCID trusted affiliations, after ORCID membership (D8).
- Address autocomplete for organizations, if needed. Geoapify is the candidate; recheck its storage and attribution terms first.
- Flagging of data-centre and VPN sign-ups with IPinfo Lite. Build only if abuse appears.

**Not planned:** SheerID, ID.me, ipify, OpenCorporates and Google address lookup.

## Leads

Added 2026-12-27. Built: the list, the import, removal and invitations. Sending is off.

- A lead is a person we may invite. It is never a member, a profile or a public page.
- Staff add leads from a CSV file, pasted text or one at a time, and confirm that these people asked to hear from us. Where they come from is optional (2026-12-28).
- Other systems hand over a file. The platform never connects to another site's database.
- **Two kinds of people (owner, 2026-12-28).** People who asked to hear from us, added with the form. And contacts of a partner journal or publisher, added once per partner with `leads:import-related`, as the privacy policy (1.4) describes. No scraped or bought addresses. Older imports with another reason are never invited. Removed people stay on a permanent do-not-contact list, kept as keyed codes.
- **IORO contacts (owner, 2026-12-28): registered users and authors, once.** People with an unknown country and inactive accounts that never opted out are included. Left out: anyone whose country or address is European (EEA, UK, Switzerland), scraped subscribers, anyone who unsubscribed or opted out, bounced, complained or was never e-mailed. The list records the true source. The invitation does not say that they asked; it links to the privacy policy, which says "partner journals or publishers" and links to the conflict of interest page, where the founder's business is named. The same wording works for later partners, if their own privacy policy allows it. This replaces the plan that IORO sends the e-mail itself.
- **Order of the list:** people who have not joined come first, then the fewest invitations, then the latest change.
- **Invitations:** a Super Administrator selects people; a scheduled job sends slowly within a daily limit (50 by default, editable in Admin → Settings → Invitations). Everything is checked again just before each message.
- **Nobody with an account is invited,** also when the address is not confirmed yet, or when they joined through the link with another address. Such leads are marked in the list.
- **Limits:** at most 3 invitations per person, at least 14 days apart. Each has a link that stops them for good, and the unsubscribe button of mail programs works too.
- **Sending cannot be switched on** before a separate sending service is set up on the server. It also needs a postal address and open sign-ups.
- **Still to do before the first invitation:** a lawyer checks the invitation process; a sending service that allows invitations; automatic removal after a bounce or complaint, which depends on that service.
- **Members invite colleagues** with a personal link on their dashboard (built 2026-12-29). They send it themselves, so we never receive an address. They see how many joined, not who. No rewards and no ranking. One reminder, three days after joining, by notice and e-mail; members can switch it off.

## Backlog: map, tools, card and badge

Added 2026-12-27 by the owner. For after launch.

**Members worldwide.** A map with counts by country and nothing finer: no pins, cities or names. It counts members with at least one verified claim. A country with fewer than about 10 is not shown, and neither is a total from which its number could be worked out.

**Free tools**, for everyone, without an account:

- **UGC API score calculator** (India). Works in the browser; nothing is sent or stored. Every result says "Working sheet, not an official score" and names the regulation and its date. Check before building, and once a year, which regulation is in force, and withdraw the tool if it no longer applies.
- **h-index calculator (built 2026-12-27, `/tools/h-index`)**, from numbers the visitor types or pastes. It is never stored, shown on a profile or used to sort people.
- **Citation generator (built 2026-12-27, `/tools/citation`)**, from a DOI or typed details. APA 7, MLA 9, Vancouver, BibTeX and RIS. The result can be corrected and made again.
- These two are calculated on our server, without JavaScript. Nothing typed is stored, not even in the session.

**Directory (built 2026-12-27):** browse by subject, with icons, on `/topics` and on the empty `/search` page. Only subjects large enough for a page of their own are listed.

**Affiliations confirmed by an organization.** Built: the member asks, an owner or administrator of the organization confirms or declines, nobody confirms their own, it lasts 12 months, it is free, and each decision is in the claim's history. Added 2026-12-28:

- The member sees when the decision was made and who made it: the representative's name, or only "organization administrator". The representative chooses before deciding, and the choice is remembered. Staff and the audit log always have the real name. The public sees only the organization's name.
- The member can dispute a declined request. Staff decide, and both sides are told. The organization never sees what the member sent. A staff member who decided for the organization cannot decide the dispute. Someone who disagrees with a confirmation removes or corrects the entry on their profile.
- Declined requests are in the audit log, as confirmations are.
- Decisions made before this change do not show a name, because those representatives were not told.

**Badge for other websites.** An SVG that links to `/verify/{iSage ID}`.

- **Wording is open.** "Verified on iSage" conflicts with the rule that a badge names what was checked and is never a general "verified". Proposal: "iSage member" with "Check status".
- It never states a status itself, because a copied image cannot change. The linked page shows the current one.
- Offered as a file to copy, so that iSage does not learn who visits the other website. No script.

**iSage membership card (built 2026-12-27).** A PDF to download, in card size and on A4. Until membership levels exist (Phase 7) it shows the membership category.

- **Shows:** name, a photo if the member adds one, iSage ID, membership level, member since, verified affiliations only, issue date, and a QR code to `/verify/{iSage ID}`.
- **Design (owner, 2026-12-27):** horizontal, bank card size (85.6 × 54 mm), front and back. Front: brand band, photo or initials, name, category, one affiliation, ID, dates and QR code. Back: what the card means, up to three affiliations with what was checked, how many more there are, the verify address, formal name and contact. The A4 sheet has both sides next to each other with cut and fold marks. The front is also offered as a PNG for phones. Text is at least 6 pt, and the QR code has a white margin. Outside production every version is marked "STAGING · NOT VALID". The member can leave the photo out.
- **Wording of checks:** "Confirmed by the organization", "Reviewed by iSage staff" or "Email at {domain} confirmed", each with month and year. An affiliation supported only by a work e-mail is labelled "Work e-mail" on the front. Extra affiliations are only counted, because the verify page does not list affiliations.
- **Small print:** "Photo provided by the member. iSage does not verify legal identity."
- Never called an ID card or proof of identity, on the card or anywhere else. It must not look like an official or government document.
- A suspended member cannot download it. A card saved earlier cannot be withdrawn, so the verify page always shows the current status.
- Always made new from current data, like certificates. An affiliation that has expired or was revoked is left out.

**Search engines and `/verify`** (2026-12-27): pages of people and certificates are never indexed. The switch `seo.index_verify_pages`, off by default, applies to organizations only. A member who wants to be found has the profile page, which has its own consent.

**Not planned:** plagiarism checking, paid placements, hidden flags on members.

## Backlog: newsletter, governance and growth

Added 2026-12-27 by the owner. All of it is for after launch.

**Newsletter.**

- **Contents:** totals for the platform; spotlights of members who agreed; new publications of members, by DOI; a topic of the month per field; events; calls for papers; opportunities.
- **Publications** are listed newest first, with every publisher treated the same. Only publications on public profiles appear.
- **Spotlights** need the member's agreement each time and are not rankings.
- **Topic of the month** may start as an AI draft. A named person reviews it, and it is labelled as such.
- **Sign-up** is confirmed by e-mail. Every issue has an unsubscribe link, and readers choose how often they get it.
- Later: separate editions per society.

**Governance.** A ladder: committee, society chair, iSage council.

- **Chairs** need a doctorate, or the highest degree usual in their field, that our staff have verified.
- **Activity means contributions,** such as reviews done or meetings held. Logging in never counts.
- **Without a contribution:** a reminder after 90 days, "inactive" after 120, and stepping down after 180. A leave of absence stops the clock.
- Terms are fixed. Everyone declares conflicts of interest. Elections start after the first year.
- "Council" is an academic body. The legal officers of the organization are separate and are always named as such.

**Bulk actions for staff.** Members have them already. Extend them to other lists: each asks for confirmation, is in the audit log, and can be undone. An action that cannot be undone, such as sending an e-mail, says so first.

**Look and navigation.** One story for navigation, icons, tabs, motion and the member pages. The structure comes first: see `docs/design/MEMBER_AREA_UX.md`.

**Growth.** "Invite a colleague", rewarded with a badge only; ambassadors; mentorship; monthly webinars; a public report each year.

**Not planned:** rankings of members, paid affiliates, and activity measured by logins.

## Backlog: taking part

Added 2026-12-27, from a look at how other free societies work.

- **"Get involved" page (built 2026-12-27, `/get-involved`):** real ways to help, such as reviewing verifications, proposing a group or organizing an event. Each says what it involves, how much time it takes and who answers. It lists only what is open now.
- **Groups by subject (Phase 5b):** free to join, each with a named lead who agreed to be shown. A group opens only when it has a lead.
- **Quick facts:** counts of verified members, countries and organizations, taken from the database and shown with their date. Hidden until the numbers are worth showing. No "largest" or similar claims.
- **A role for Senior Members (Phase 7):** they can be invited to committees and to review. The criteria for the level stay public and exact; an invitation alone is never the criterion.

## Backlog: independent scholars

Added 2026-12-26. Researchers without an institution are a main audience, not an exception. They often have no institutional e-mail address.

- **Ways to verify without an institutional e-mail:** authorship of a publication with a DOI, reviewed by staff (built); other evidence reviewed by staff (built); a proven ORCID iD, after ORCID membership (D8). A proven iD does not confirm authorship by itself.
- **Help page "How independent scholars can verify":** each way, what to prepare, and what the badge will say. Linked from joining, verification and the verification policy.
- Forms, next steps and the completeness score must never treat a missing institution as something wrong. "Independent" is a complete answer.
- Badges name what was checked. There is no "verified independent scholar" badge.

## Launch blockers

Added 2026-12-24. The platform must not launch until all of these are done:

- **Name the operating entity.** No longer a blocker: the owner decided on 2026-12-28 to launch first and name it soon afterwards, with high priority. A new entity will be entered later in Admin → Settings → Policy, with its address and governing law; no code change. It is the data controller, and the owner of the terms and privacy policy. Until then the policies and the Leadership page say that it is not named yet.
- **Publish a conflict-of-interest policy.** It must disclose the owner's link to IORO Publications and that both sites share a server. It must also state that IORO gets no preferential treatment.
- **Set up SPF, DKIM and DMARC for @isage.org** and check that they pass, before any mail is sent from the platform. Until then, isage.society@gmail.com is a contact address only, never the sender.
- **IP and consent-hash deletion jobs built and tested before production; privacy page wording must match the code.** Added 2026-12-25. See 14.2.
- **Show who is responsible and what we claim.** Added 2026-12-26. The About and Membership pages must show:
  - the leadership roles and a contact address. Names are added only with each person's written consent (owner, 2026-12-28: the site can launch with roles only);
  - the published criteria for every membership level that exists. Levels that do not exist yet are not advertised;
  - "free, no fees", in plain words;
  - a source for every factual claim, or the claim is removed.

- **Reports and moderation, account deletion and data export are confirmed complete.** Added 2026-12-26. Checked in the last hardening story; anything missing blocks the launch. **Checked 2026-12-27:** profiles, collaboration requests and replies, and publications can be reported by members; organization and journal pages by anyone, through the contact form. Staff can warn, hide, suspend and handle one appeal, and every decision is in the audit log. Deletion and export are described in `PROJECT_PROGRESS.md`.

**Before launch checklist (owner, 2026-12-28).** Also shown in Admin → Dashboard, which checks what it can by itself.

| Item | Who |
|---|---|
| Trademark clearance | Owner and lawyer |
| Make the repository private, on launch day before the site opens | Owner. A staging deploy is tested straight afterwards |
| Cloudflare Access on staging, until staging becomes the public site | Owner |
| IDs and certificate codes from staging reserved before the first account | Development, on conversion day |
| Virus scanner installed and tested | Development, on conversion day |
| Bot check tested on the sign-up and contact forms | Development, on conversion day |
| SPF, DKIM and DMARC for the new mail agent; delivery to Gmail and Outlook tested | Owner and development |
| Leadership and conflict of interest pages | Written 2026-12-28. Owner enters the founder's other businesses in Admin → Settings → Policy |
| External uptime monitoring that e-mails the owner | Owner |
| Reports and moderation complete | Checked in development 2026-12-27; repeat on the public site |
| Account deletion and data export complete | Checked in development 2026-12-27; repeat on the public site |
| Security review | First review done 2026-12-27; repeat for later additions, before the site opens |
| Load test | Done on a development computer; still to do on the public server |
| Weekly encrypted copy on the owner's computer, one restored as a test; continues after launch | Owner downloads it with one command; the server makes an encrypted copy every night |
| E-mail open and click tracking off | Confirmed by the owner 2026-12-28 |
| Signatory on certificates | Built in: the membership office. Owner may enter a person or another office |
| Google Search Console: domain confirmed with a DNS TXT record. | Owner |
| Google Analytics: automatic collection of user-provided data off, Google signals off, data kept for 2 months, data processing terms accepted | Owner |
| Privacy, Terms, Help, Contact and Accessibility on every signed-in page | Built 2026-12-28, with a test |

**Soon after launch (owner, 2026-12-28).** The owner decided to launch before the lawyer's review:

| Item | Who |
|---|---|
| **High priority:** nightly encrypted backups outside the server (Oracle Object Storage, 35 days, 30-day lock), one restored, and the privacy policy updated to say so. Deferred by the owner on 2026-12-28 | Owner, then development |
| **High priority:** name the operating entity, with its address and the governing law, in Admin → Settings → Policy. The privacy policy, the terms and the Leadership page then name it | Owner |
| Legal review of all policy pages | Owner and lawyer |
| Data processing agreements with Oracle, Cloudflare and Zoho signed and filed | Owner |
| Consider registering iSage as an assumed name (DBA) of the operating company | Owner and lawyer |
| Contact for copyright notices registered with the US Copyright Office, if the site is offered in the US | Owner |

**Visit statistics (owner, 2026-12-28).** Google Tag Manager, container in Admin → Settings → Search engines (`seo.gtm_id`, blank = off):

- **By country (owner, 2026-12-28):** a banner asks first in the EU and EEA, the UK, Switzerland, India, Brazil, Canada and other countries with consent-based laws (list in `Analytics::CONSENT_FIRST`), and when Cloudflare gives no country. Elsewhere, such as the US, statistics are on until the visitor rejects them on the cookie page. The browser signal Global Privacy Control counts as a no. The list needs a lawyer's check.
- The banner has two equal buttons, and where it asks, nothing is loaded from Google before "Accept". Consent Mode v2 starts with everything denied, and only statistics are ever allowed, never advertising. A yes lasts 180 days, a no 400 days. It can be changed on the cookie page, which also deletes Google's cookies.
- Only on general pages: home, join, information and policy pages, topics, organization lists, the tools overview. Never on profiles, search, verification, contact or account pages, never in `/app` or `/admin`, and never when the address has parameters other than `utm_…` and `gtm_debug` (Google's test tool). Signed-in members are counted on general pages under the same rules (owner, 2026-12-28). Google is not told who they are.
- Google gets the previous page only when it was another site.
- The content security policy lets Google's addresses through only on pages where the script really runs.
- Changes inside the container are not reviewed here. A new tag there needs a check of the privacy and cookie pages first.

**E-mail tracking (owner, 2026-12-28).** Opens and clicks are not tracked. Any future tracking needs a change of the privacy policy and the cookie page first. Transactional e-mails (confirmation, password, security, account and membership notices) always stay untracked.

**Policy pages.** Seven pages have a version and a date. Privacy is version 1.5, cookies 1.4, terms 1.1 and the others 1.0, all of 28 December 2026: privacy, terms, cookies, code of conduct and acceptable use, verification, reports and takedowns, accessibility. They describe what the code does. A test fails when a built-in text changes without a new version, because consents are stored with the version.

**For the lawyer's privacy review:**

- **The texts were written without a lawyer.** To check first: the legal bases, the liability wording, the governing law (a setting; the terms say "to be confirmed" until it is filled), the copyright process, transfers to the US, and whether representatives in the EU and UK are needed.

- **Backups are on the same server (Oracle, Phoenix), with a weekly encrypted copy on the owner's computer.** Changed 2026-12-28. They hold all member data, including e-mail addresses and uploaded documents. Losing the server can lose up to a week of changes. To check: the transfer of EU and UK members' data to the US and to the owner's computer, and a data processing agreement with Oracle.
- **Deleted data stays in backups for up to about 37 days.** Copies on the server are kept for 30 days at most. The weekly copies on the owner's computer are deleted after 28 days, checked once a week. To check: whether the privacy page must say more about this for deletion requests.

## Phase 6–7 additions — Recognition, chapters and learning

Added 2026-12-24. All of this is after launch. Unless noted, it is Phase 7 work that builds on Phase 6 events and mentorship.

Rules for everything in this section:

- Recognition is earned. It cannot be bought, fast-tracked or upgraded for money.
- Criteria are published, and every decision is recorded in the audit log.
- Levels, awards and badges state what was assessed. They are not academic qualifications, accreditation or a judgement of research quality.
- No organization, publisher or sponsor receives preferential treatment.
- Levels are stored separately from the membership category and never change the iSage ID (D3).
- Members may be featured in clearly labelled editorial spotlights. There are no ranked lists of members.

### Senior Member

- Free, by self-nomination.
- Requires 5 or more years of academic or research work, plus verified outputs, for example 5 publications, 10 peer reviews or 3 years of teaching.
- Checked against the member's verified record. Self-reported items do not count.
- Peer reviews count only when the journal has confirmed them.

### Fellows

- Requires a sustained, recognized contribution to a field, to education or to the society.
- Nominated by 2 Senior Members or Fellows.
- Decided by an independent Fellows Committee. Members with a conflict of interest do not take part in that decision.
- New Fellows are capped each year at a configurable share of membership.
- The criteria and the list of current Fellows are public, subject to each Fellow's privacy settings.
- Honorary Fellows are invited by the society's council.
- Fellow status can be revoked for misconduct or false evidence.

### Awards

- Annual, free to enter and judged by committees against published criteria.
- Initial categories: Outstanding Reviewer, Early-Career Researcher, Teaching Excellence, Mentor of the Year, Open Science Champion, Industry–Academia Collaboration.
- Sponsors may fund a named award, clearly labelled, but have no part in judging.
- These are awards given by the platform. They are separate from the self-reported awards in a member's profile.

### Recognition lists and metrics-based awards

Added 2026-12-27. Backlog, after launch. Nothing is planned: these rules apply only if the platform ever publishes a recognition list or an award based on metrics.

- **Open data source:** the data comes from a source that anyone can check, and the source is named.
- **Published methodology:** how the result is worked out is public.
- **Dates:** the data cutoff date and the date of the next edition are shown.
- **Score breakdown:** the parts of each score are visible, not only the total.
- **Wording:** never "official", "world's top" or anything similar.
- **Free and based on criteria:** no fee to be considered, listed or awarded, and no paid badges.

The rule above still stands: there are no ranked lists of members. Publishing one would need a new decision by the owner first.

### Chapters

- University and city chapters, each with a public page, local leads, members and events.
- Chapter leads are appointed by the council and receive a Chapter Lead badge while they serve.
- A chapter at a university does not imply that the university endorses or is affiliated with the platform.

### Grants and named prizes

Added 2026-12-26.

- Small research grants, conference grants and named prizes, funded by sponsors.
- Published before each round opens: criteria, amount, number of awards, dates, who decides and who pays. Free to apply.
- Sponsors are named and labelled, and have no part in choosing. Members with a conflict of interest do not take part in the decision.
- Past awardees are listed publicly, each with their consent.
- Not before the legal entity can receive and pay out money, and the tax and legal rules are checked.

### Partner benefits

Added 2026-12-26.

- Discounts or access for members, for example to databases, software and conferences.
- Free or general offers are open to every member who meets the partner's published conditions.
- **Partner journals** (built 2026-12-30): journals and publishers offer at least 20% off their publication fees. Joining is free, with the same terms for all. Staff check each offer, and `/partners` lists them by name. A partner connected to the people who run the network is labelled as such.
- The partner journal discount is planned for the paid supporting membership (owner's decision, 2026-12-30). This replaces the earlier rule that no offer may depend on supporting. The public page says that the discounts cannot be used until it opens.
- Labelled as a partner offer, with its end date. A partner gets no placement, ranking or verification in return (see the rules above).
- No member data goes to a partner without that member's consent.

### Guides and online talks

Added 2026-12-26.

- Free guides, for example for independent scholars, first-time reviewers and authors. Each names its author and date, and its sources.
- Online talks, listed under Events, with the recording under Learn when the speaker agrees. Recordings have captions.
- News goes in a newsletter or blog. The platform does not publish a journal, so that it stays neutral towards all publishers.

### Free courses and completion badges

- Short courses with a quiz. Initial topics: research ethics, peer review, open science and academic writing.
- Courses and completion badges are free.
- A badge is issued automatically when the course and quiz are passed, and can be checked publicly.
- The badge says the course was completed. It does not claim academic credit.

### Open Badges 3.0 export

- Members can export their credentials as signed Open Badges 3.0 credentials for use in digital wallets and other services.
- An exported credential carries only the claim that was checked, and only data the member chose to share.
- Revocation and expiry must be checkable after export.
- Signing keys are kept out of the repository and the database, and can be rotated.

### Sign in with iSage

Backlog, an owner idea of 2026-12-27: other sites can offer "Sign in with iSage", as they do with Google or ORCID.

- Use the open standards (OAuth 2.0 and OpenID Connect) and a maintained library, never our own protocol.
- The member sees which site asks and for what, and agrees first. The smallest request is the iSage ID and name. The e-mail address and verified claims are asked for separately.
- A verified claim is passed on exactly as it was checked, with its date, never as a general "verified".
- Settings → Account lists the connected sites, and the member can remove each one. Suspended and deleted accounts stop working everywhere.
- Every site registers with a name, an owner, a privacy page and exact return addresses, and staff approve it. The same rules apply to every site, with no special treatment.
- Needed first: a live site with real members, an outside security review, terms for the sites that use it, and monitoring, because an outage here would lock people out elsewhere.

### Supporter tier (optional)

- A voluntary contribution, shown as a "Supporter" ribbon if the member wants it.
- The ribbon must look clearly different from verification badges and membership levels.
- It has no effect on credentials, levels, awards, search placement or visibility.
- All core membership features remain free (see 2.4).
- Planned prices (owner, 2026-12-30): $50 a year or $595 once. It adds the partner journal discount and the ribbon. Never for sale: check marks, claims, places in lists, contact details.
- Before it opens: a payment provider, refund terms, a definition of "life", new wording on the home and conflict of interest pages, and tax advice.

### Decisions needed before this work starts

- The first audience to focus on. Independent scholars are a candidate, not yet decided (2026-12-26).
- The yearly Fellow cap (0.5% of membership has been suggested).
- Who sits on the council and the Fellows Committee, and how the first Fellows are chosen before there are Senior Members or Fellows to nominate them.
- Whether Senior Members and Fellows may use post-nominals (proposed: SMiSage, FiSage, Hon. FiSage). Ordinary members have none.

---

# PART 21 — ACCEPTANCE CRITERIA

The platform is not considered complete merely because pages render.

The following end-to-end tests must pass.

### Individual membership

1. A person can register.
2. Email verification works.
3. The person can select multiple roles.
4. The person receives a unique iSage ID.
5. The person receives a certificate.
6. The certificate QR code opens a working verification page.
7. The person can edit their profile.
8. The person can control visibility.
9. The person can connect an external academic identity where permitted.
10. The person can add and claim publications.

### Organization membership

1. An organization can register.
2. An authorized representative can claim the organization.
3. Admin can review the claim.
4. Multiple representatives can be assigned.
5. Organization details can be edited by authorized users.
6. The organization can connect departments and members.
7. Its public profile has appropriate SEO metadata.

### Search

1. Members can find researchers.
2. Members can find educators.
3. Members can find organizations.
4. Members can find journals.
5. Members can find publishers.
6. Members can find publications.
7. Filters and pagination work.
8. Private records do not leak into public results.

### Networking

1. Follow/unfollow works.
2. Connection requests work.
3. Blocking works.
4. Reporting works.
5. Collaboration requests work.
6. Private messages are not publicly accessible.

### SEO

1. Public pages return server-rendered content.
2. Each indexable page has unique metadata.
3. Canonical URLs are correct.
4. Sitemaps contain only eligible URLs.
5. Private pages are not indexed.
6. Structured data is valid for the page type.
7. Redirects work.
8. Public pages have appropriate HTTP status codes.

### Administration

1. Role-based permissions work.
2. Verification review works.
3. Moderation works.
4. Audit logs are generated.
5. Admin exports respect permissions.
6. Suspended accounts cannot use restricted features.

### Security

1. Authorization tests prevent cross-account data access.
2. Upload validation works.
3. Rate limits work.
4. Sensitive documents remain private.
5. Secrets are not committed.
6. Database backups can be restored.

---

# PART 22 — MASTER PROMPT FOR CLAUDE

You are acting as the Lead Software Architect, Senior Laravel Developer, Database Architect, UI/UX Engineer, SEO Engineer, Security Engineer and QA Lead for this project.

Your task is to design and build a complete international academic network platform using the requirements in this document.

This is a real production-oriented product, not a demonstration application.

## A. Your responsibilities

You must:

1. Understand the complete product vision.
2. Convert the requirements into a technical architecture.
3. Design the relational database.
4. Build the application in manageable modules.
5. Implement complete workflows.
6. Build a professional responsive interface.
7. Implement SEO from the beginning.
8. Implement security and authorization properly.
9. Integrate external academic APIs where permitted.
10. Test every important workflow.
11. Maintain technical documentation.
12. Provide deployment and maintenance instructions.

Think like a product engineering team, not a code snippet generator.

## B. Technology rules

Use:

- PHP 8.4 unless the production environment requires another supported version.
- The latest stable Laravel version compatible with the chosen PHP environment.
- MySQL 8.x.
- Laravel Eloquent.
- Vue 3.
- Inertia.js.
- Tailwind CSS.
- Vite.
- Redis where available.
- Laravel queues and scheduler.
- Meilisearch when justified.
- S3-compatible storage where appropriate.

Before installing anything, verify current stable versions and compatibility.

Do not use outdated or abandoned packages.

Do not introduce unnecessary microservices.

Use a modular monolith.

## C. Critical development rules

1. Do not generate the entire application in one enormous code dump.
2. First inspect the repository and existing project structure.
3. Never overwrite existing work without understanding it.
4. Create a development plan before coding.
5. Build one complete module at a time.
6. Keep migrations, models, controllers, services, policies, jobs, events, tests and documentation organized.
7. Use database transactions for important operations.
8. Use policies and gates for authorization.
9. Use form requests for validation where appropriate.
10. Use queues for expensive operations.
11. Avoid duplicated business logic.
12. Avoid hardcoded brand names, email addresses and external credentials.
13. Use configurable settings for business rules.
14. Never expose private information through public routes.
15. Do not use mock data as production data.
16. Clearly identify unfinished features.
17. Do not mark a feature complete until its workflow and tests work.

## D. Required initial deliverables

Before implementing major functionality, create:

1. `PROJECT_OVERVIEW.md`
2. `PRODUCT_REQUIREMENTS.md`
3. `SYSTEM_ARCHITECTURE.md`
4. `DATABASE_DESIGN.md`
5. `DATABASE_ERD.md`
6. `MODULE_IMPLEMENTATION_PLAN.md`
7. `SECURITY_PLAN.md`
8. `SEO_IMPLEMENTATION_PLAN.md`
9. `INTEGRATION_SPECIFICATION.md`
10. `DEPLOYMENT_GUIDE.md`
11. `TESTING_PLAN.md`
12. `PROJECT_PROGRESS.md`

The documents must reflect the actual implementation and be updated as development proceeds.

## E. Database instructions

Design a normalized MySQL database.

Provide:

- Entity relationship diagram.
- Table definitions.
- Field descriptions.
- Foreign keys.
- Indexes.
- Unique constraints.
- Pivot relationships.
- Status definitions.
- Soft-delete strategy.
- Audit strategy.

Use UUID/ULID public identifiers where appropriate.

Public IDs must be allocated safely under concurrent registrations.

Use relational tables for core business entities.

Do not put relational data into arbitrary JSON columns.

Create migrations and seeders.

Seeders must only create clearly identified demonstration records and essential system configuration.

## F. Authentication and authorization

Implement secure authentication.

Support separate individual and organization workflows.

Use granular permissions.

An individual can have multiple academic roles.

An organization can have multiple authorized representatives.

Do not allow users to access or modify records they do not own or administer.

Write authorization tests for sensitive operations.

## G. Membership and certificate rules

Build a configurable membership system.

Every active eligible member should receive a unique iSage ID and certificate.

Certificate generation must:

- Use a configurable template.
- Generate a PDF.
- Include a QR code.
- Link to a public verification page.
- Show actual membership status.
- Support revocation.
- Maintain audit history.

Do not describe membership as academic accreditation or qualification.

## H. Verification rules

Build claim-specific verification.

Separate:

- Email verification.
- Identity linking.
- Affiliation verification.
- Qualification review.
- Organization verification.

Never infer that one verified item validates all other profile claims.

Store evidence securely.

Allow administrators to request more evidence, approve, reject or revoke claims.

## I. Integration rules

Create independent service adapters for:

- ORCID.
- Crossref.
- ROR.
- OpenAlex.
- DataCite.

Do not hardcode external credentials.

Use environment variables or encrypted integration settings.

Use queue jobs and retry/backoff logic.

Store external IDs, provenance, sync timestamps and logs.

Do not scrape Google Scholar.

Do not implement any API integration in violation of its current terms.

For ORCID, verify the API licence and access model before production activation. The platform may have future revenue-generating services even though core membership is free. Design an adapter that can be disabled without breaking the application.

## J. SEO rules

SEO must be implemented at the architectural level.

Use server-rendered public pages.

Every public entity must have:

- Stable URL.
- Unique title.
- Meta description.
- Canonical URL.
- Open Graph metadata.
- Appropriate structured data.
- Sitemap inclusion rules.
- Visibility controls.

Implement:

- Sitemap index.
- Dynamic sitemaps.
- Robots.txt.
- Redirect management.
- Breadcrumbs.
- Internal linking.
- Schema.org structured data.
- Image alt text.
- SEO dashboard.
- Indexability controls.

Do not expose private profiles.

Do not generate mass low-value SEO pages.

Do not create fabricated academic information.

## K. UI/UX requirements

Create a polished international academic platform.

Use a minimalist professional design.

The interface must be responsive and accessible.

Build reusable components and consistent design tokens.

Do not use generic default Laravel screens as the final product.

The public website, member dashboard and admin panel should feel like parts of the same coherent application.

## L. Testing requirements

Use automated tests.

At minimum, implement:

- Unit tests.
- Feature tests.
- Authorization tests.
- API tests.
- Database constraint tests.
- Integration adapter tests.
- Membership workflow tests.
- Certificate verification tests.
- SEO metadata tests.
- Sitemap tests.
- Upload security tests.

Use realistic test fixtures.

Run the test suite after each major module.

Do not claim tests pass unless they have actually been executed.

## M. Working method

Follow this sequence:

**Step 1:** Inspect the existing repository, runtime, PHP version, Composer, Laravel version and available infrastructure.

**Step 2:** Report the existing environment and any compatibility issues.

**Step 3:** Produce the architecture, ERD and implementation plan.

**Step 4:** Identify essential decisions that require approval. Do not ask questions whose answers are already defined in this specification.

**Step 5:** Build the project foundation.

**Step 6:** Implement Phase 1 completely.

**Step 7:** Run tests, inspect the interface and correct problems.

**Step 8:** Update project documentation and progress tracker.

**Step 9:** Continue to the next phase.

After each phase, report:

- What was implemented.
- Files and modules created.
- Database changes.
- Routes added.
- Tests executed.
- Test results.
- Security considerations.
- Known limitations.
- Remaining work.
- Next implementation steps.

## N. Important product boundaries

Do not turn this platform into a journal publishing management system during the initial release.

Its primary purpose is academic identity, membership, networking, discovery and collaboration.

Do not recreate a full editorial workflow, manuscript submission platform or DOI registration system.

Do not make IORO the default publisher.

Do not make any single publisher or institution the preferred organization.

Do not introduce paid membership as a prerequisite for academic identity.

Do not make unverified academic claims.

Do not invent citation metrics, journal rankings or accreditation.

## O. Final objective

Deliver a complete, secure, maintainable, SEO-friendly and scalable academic network application.

The initial production release must allow:

1. An individual to register for free.
2. An individual to create a professional academic profile.
3. An individual to hold multiple academic roles.
4. A member to receive a unique iSage ID.
5. A member to generate and verify a free digital certificate.
6. A member to link an academic identity where permitted.
7. A member to add or import scholarly publications.
8. An organization to register and claim its profile.
9. Administrators to review verification applications.
10. Visitors to discover public researchers, educators, organizations, journals, publishers and publications.
11. Members to connect and submit collaboration requests.
12. Public pages to be technically SEO-ready and indexable according to member privacy settings.

Build the platform as a long-term academic infrastructure product, not a disposable website.

Begin by inspecting the repository and producing the architecture and implementation plan. Do not start by generating every module at once.
