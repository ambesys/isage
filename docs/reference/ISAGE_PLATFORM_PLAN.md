# iSage platform plan

Dec 24, 2026 · @Dixita Patel

## Summary

**iSage will be a free, verified home for everyone in academia: one profile, one Academic ID and free credentials, with recognition earned by merit rather than bought.** That combination is the gap in today’s market:

- **ORCID** gives a free ID but no community or recognition.
- **ResearchGate and Academia.edu** give networking, but no verification or society-style prestige, and Academia.edu puts features behind a paywall.
- **Scholar9 and ORWave** are small, India-focused platforms that mix profiles with impact factors, certificates and DOI services. That mix is the pattern experts associate with low-quality publishing.

**Positioning:** _iSage: The Global Society of Scholars._ It is free for every individual, with no paid badges or pay-to-be-a-Fellow. Trust comes from verification and transparent criteria, and money comes from institutions, sponsors and optional services, never from selling recognition.

**Three rules that set iSage apart:**

1. **Every credential is earned and verifiable.** Nothing is issued just because someone paid.
2. **Everything is open and portable.** iSage uses DOIs and open registries (Crossref, ROR, OpenAlex), links to ORCID once ORCID membership is in place, and will export badges as Open Badges 3.0, so members own their records.
3. **It stays neutral.** iSage never ranks journals or sells impact factors. IORO benefits as a visible partner publisher, not as a privileged one, which keeps iSage credible as a society.

## Fit with the current build

The site is already being built (handoff of 28 Nov 2026): Laravel, Phases 0–2 done, 284 tests passing. This plan now follows that build.

**1. Brand settings to enter** in Admin → Settings & branding. The brand lives in the database, so no code change is needed:

| Setting                  | Value                                                                                               |
| ------------------------ | --------------------------------------------------------------------------------------------------- |
| Name and short name      | iSage                                                                                               |
| Tagline                  | The Global Society of Scholars                                                                      |
| Formal name              | International Society of Academics for Global Engagement (legal pages and footer only)              |
| Membership prefix        | ISG, giving numbers like ISG-RES-2027-000123 (the middle code comes from the member’s primary role) |
| Contact and sender email | isage.society@gmail.com until @isage.org mail is set up                                             |
| Domain                   | isage.org                                                                                           |

After changing the brand or logo, run `php artisan membership:regenerate-certificates`.

**2. Changed in this plan to match the build:** ORCID stays off until ORCID membership (decision D8); badges are per claim, never a generic “verified”; minimum age is 16; membership numbers use the build’s format; stack and phases are the real ones; Open Badges 3.0 moved to later.

**3. New in this plan, not yet in the build:** Senior Member and Fellows levels, awards, chapters, free courses, Open Badges 3.0 export and a supporter tier. These fit best in Phases 6–7.

**4. Still open:** the legal entity, the email provider, the logo and colours, and whether to install Laravel Boost.

## Competitor landscape

No competitor combines a free verified identity, community networking and merit-based society recognition. The big players each own one piece; the small ones bundle pieces with paid publishing services.

| Platform                                                                                                                                      | What it is                                  | Scale                                                                               | Model                                                                                          | What iSage takes or avoids                                                                                                                                                                          |
| --------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------- | ----------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| [ORCID](https://info.orcid.org/membership)                                                                                                    | Persistent researcher ID and record         | About 14.7 million live accounts ([Wikipedia](https://en.wikipedia.org/wiki/ORCID)) | Free for researchers; organizations pay membership (commercial direct member US$5,975 in 2026) | **Take:** the model of free for individuals, paid by institutions. **Integrate:** link to ORCID rather than compete (needs ORCID membership, because the free Public API is for non-commercial use) |
| [ResearchGate](https://help.researchgate.net/hc/en-us/articles/14292596164753)                                                                | Social network for researchers              | 25+ million members                                                                 | Free; revenue from publisher partnerships, jobs and ads                                        | **Take:** follow, Q&A, co-author feeds. **Avoid:** copyright problems from uploaded papers (publishers sent about 450,000 takedown notices)                                                         |
| [Academia.edu](https://www.academia.edu/ABOUT)                                                                                                | Paper-sharing network                       | 266 million registered users                                                        | Freemium; Premium about $99/yr                                                                 | **Avoid:** paywalling analytics and search, which users resent. Keep core features free                                                                                                             |
| [Web of Science Reviewer Recognition](https://clarivate.com/academia-government/ja/get-recognition-for-your-peer-reviews/) (formerly Publons) | Verified peer-review record                 | Used across 5,000+ journals                                                         | Free to researchers; publishers integrate                                                      | **Take:** publisher-verified review credits that keep anonymity. Offer the same through journal partners                                                                                            |
| [SciProfiles (MDPI)](https://www.mdpi.com/journal/resources/announcements/1703)                                                               | Publisher-run scholar network               | Tied to MDPI’s 400+ journals                                                        | Free; supports the publisher                                                                   | **Lesson:** a publisher-owned network is seen as promotional. Keep iSage neutral                                                                                                                    |
| LinkedIn                                                                                                                                      | General professional network                | Very large                                                                          | Free plus paid tiers                                                                           | **Take:** the job and opportunity feed and the endorsements. **Differ:** academic-specific verification                                                                                             |
| [Scholar9](https://scholar9.com/)                                                                                                             | Free academic network, India-based          | 2,744+ active researchers claimed                                                   | Free; sister services for DOIs, journal management and conferences                             | **Avoid:** its own “Scholar Impact Factor” and uncredited university logos                                                                                                                          |
| [ORWave](https://www.orwave.org/)                                                                                                             | Repository, preprints and journal directory | 5,104 profiles (4,659 from India)                                                   | Free reading; certificates and impact-factor services                                          | **Avoid:** home-made impact factors and certificates, which signal low-quality publishing to experts                                                                                                |

**The opening for iSage:** be the _society_ layer on top of ORCID and the DOI system. It offers identity, verified credentials and recognition, plus a community for students, academics, institutions and industry, all free and standards-based.

## What iSage is: six pillars

iSage is one platform with six connected parts, all free for individuals.

| Pillar             | What members get                                                                                                     | Built on                                                                                          |
| ------------------ | -------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------- |
| **1. iSage ID**    | A permanent, verified academic identity (a membership number such as ISG-RES-2027-000123) with a public profile page | Email, claim-by-claim verification and evidence review; ORCID link once enabled                   |
| **2. Profiles**    | Rich profiles for every role: student, researcher, professor, reviewer, editor, institution and company              | Imports publications by DOI (Crossref, DataCite, OpenAlex); ORCID import later                    |
| **3. Credentials** | Free verified badges and certificates for degrees, roles, reviews, mentoring and courses                             | Per-claim badges and PDF certificates with QR, checkable at /verify; Open Badges 3.0 export later |
| **4. Network**     | Follow, connect, groups by field, Q&A, collaboration requests and mentorship                                         | Feeds and messaging inside iSage                                                                  |
| **5. Directory**   | Searchable directories of scholars, institutions, journals (listed, not ranked), events and opportunities            | Public, SEO-friendly pages                                                                        |
| **6. Recognition** | Membership levels, Fellows chosen by merit, annual awards and spotlights                                             | Transparent criteria and peer nomination                                                          |

**Not part of iSage:** journal impact factors, paid indexing, paid certificates or “guaranteed publication” offers. These are the features that make similar platforms look predatory.

## Profile types

Everyone gets one account. A person can hold several **roles** on it (for example, a professor who is also a reviewer and an editor), so there is no need for separate accounts. Organizations get their own **organization pages**, managed by verified staff.

### Individual roles

| Role                      | Who                                               | Profile shows                                                           | How the role is verified                                                     | What they can do                                                                |
| ------------------------- | ------------------------------------------------- | ----------------------------------------------------------------------- | ---------------------------------------------------------------------------- | ------------------------------------------------------------------------------- |
| **Student**               | Undergraduates, master’s students, PhD candidates | Program, institution, supervisor, projects, skills, theses              | Institutional email or enrollment letter                                     | Find mentors, join groups, earn course and event badges, apply to opportunities |
| **Researcher**            | Postdocs, research staff, independent scholars    | Publications (from ORCID or DOI), datasets, grants, research interests  | A claimed DOI that matches the person; an ORCID link adds proof once enabled | Collaborate, post open calls, get cited-work alerts                             |
| **Educator / Professor**  | Lecturers, professors, teaching staff             | Courses, supervision, publications, academic posts                      | Institutional email, staff page link or appointment letter                   | Mentor, supervise, endorse students, host webinars                              |
| **Reviewer**              | Anyone who peer-reviews                           | Fields, journals reviewed for (names only, never content), review count | Confirmation from the journal or editor                                      | Join the reviewer pool, earn review credentials                                 |
| **Editor**                | Journal editors and editorial board members       | Journals and roles                                                      | Listing on the journal’s editorial board page, confirmed by the journal      | Find reviewers by field, invite them                                            |
| **Industry professional** | R&D staff, consultants, practitioners             | Company, expertise, patents, industry projects                          | Work email or company page                                                   | Post projects, internships and consulting needs                                 |
| **Alumni**                | Graduates staying in academic circles             | Degrees and current role                                                | Degree or alumni email                                                       | Mentor and network                                                              |

### Organization pages

| Page type                      | Examples                                    | What it shows                                                                   | What it can do                                                                |
| ------------------------------ | ------------------------------------------- | ------------------------------------------------------------------------------- | ----------------------------------------------------------------------------- |
| **Institution**                | Universities, colleges, research institutes | Departments, verified staff, programs, research areas                           | Confirm staff affiliations, post jobs and events, view an aggregate dashboard |
| **Company / industry partner** | Firms with R&D, edtech, labs                | Research interests, open projects, internships                                  | Post challenges, sponsor awards, recruit                                      |
| **Journal / publisher**        | IORO journals, university presses           | Scope, ISSN, editorial board, policies (with links to DOAJ or Scopus if listed) | Confirm reviewers and editors. iSage lists journals but never ranks them      |
| **Society / association**      | Professional bodies, student chapters       | Mission, officers, events                                                       | Run a chapter, co-issue credentials                                           |
| **Conference / event**         | Conferences, workshops, webinars            | Dates, speakers, calls for papers                                               | Issue attendance and speaker badges                                           |
| **Affiliate / chapter**        | University or city chapters of iSage        | Local leads, members, events                                                    | Host meetups, recruit members                                                 |

### Profile building blocks (common to all)

- **Header:** name, photo, membership number, claim badges, headline, country
- **About:** short bio, fields (using a standard subject list such as the OECD Fields of Science)
- **Work:** publications, datasets, teaching, talks, imported automatically wherever possible
- **Credentials wallet:** every iSage badge, each with a verify link
- **Activity:** reviews, mentoring, Q&A answers, events
- **Privacy controls:** each section can be public, members-only or private

## Free certifications and verified credentials

Every credential is **free, earned and checkable**. Each badge belongs to one specific claim (affiliation, authorship, enrollment or a role), never a generic “verified” tick. Each member gets a membership number in the format `ISG-{CODE}-{YYYY}-{NNNNNN}` and a PDF certificate with a QR code that opens `isage.org/verify/<number>`. The member’s name shows there only if they allow it, or if the visitor came from the certificate’s QR code. Exporting badges as [Open Badges 3.0](https://www.1edtech.org/1edtech-article/new-open-badges-30-standard-provides-enhanced-security-and-mobility/411060) credentials, so they work on LinkedIn and in digital wallets, comes later.

### Credential catalogue

| Credential                                         | What it proves                                                                          | How it is earned                                                          | Who confirms it                      |
| -------------------------------------------------- | --------------------------------------------------------------------------------------- | ------------------------------------------------------------------------- | ------------------------------------ |
| **iSage Member**                                   | Member of the society, with a membership number and certificate                         | Verified email plus a completed profile                                   | Automatic                            |
| **Affiliation verified**                           | Real person at a real institution                                                       | Institutional email, staff page or document check                         | iSage verification team              |
| **Authorship verified**                            | Has published research                                                                  | At least one claimed DOI that matches the person; ORCID link once enabled | Crossref check plus the review queue |
| **Enrollment verified**                            | Currently enrolled                                                                      | Student email or enrollment letter, renewed every year                    | Automatic or the verification team   |
| **Certified Peer Reviewer** (Bronze, Silver, Gold) | Completed 3, 10 or 25 reviews                                                           | Review records confirmed by the journal                                   | Partner journal editor               |
| **Editor Recognition**                             | Serves on an editorial board                                                            | Board listing confirmed                                                   | Partner journal                      |
| **Mentor**                                         | Mentored students or early-career researchers                                           | Completed mentorships, confirmed by the mentee                            | Mentee plus iSage                    |
| **Course or workshop completion**                  | Finished an iSage learning module (research ethics, peer review, open science, writing) | Short course plus a quiz                                                  | Automatic                            |
| **Event Speaker / Attendee**                       | Spoke at or attended an iSage or partner event                                          | Attendance record                                                         | Event organizer                      |
| **Community Contributor**                          | Helpful Q&A answers or volunteer work                                                   | Activity thresholds plus moderator check                                  | Moderators                           |
| **Chapter Lead / Ambassador**                      | Runs a local or university chapter                                                      | Appointment by the iSage council                                          | iSage council                        |

### Certification rules

- **Never sold.** No credential can be bought, fast-tracked or “upgraded” for money.
- **Wording is honest.** Each badge names the one claim that was checked, such as affiliation with a named institution. It never suggests that iSage judges the quality of someone’s research.
- **Revocable.** Credentials based on fake documents or misconduct are revoked, and the verify page then shows “revoked”.
- **Expiry where it matters.** Student status lasts one year; other credentials are permanent unless revoked.
- **No grades for journals.** iSage does not issue impact factors, journal certificates or “indexed in iSage” badges.

## Membership and recognition

Membership is **free for all, forever**. Higher levels are reached by contribution and peer judgement, not by paying. This is the society layer that LinkedIn, ResearchGate and ORCID do not offer.

| Level               | Post-nominal (optional) | Who qualifies                                                                                                                   | How                                                                                                                                    |
| ------------------- | ----------------------- | ------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------- |
| **Student Member**  | —                       | Any verified student                                                                                                            | Automatic                                                                                                                              |
| **Member**          | MiSage                  | Anyone with a verified profile                                                                                                  | Automatic                                                                                                                              |
| **Senior Member**   | SMiSage                 | 5+ years of academic or research work, plus verified outputs (for example, 5 publications or 10 reviews or 3 years of teaching) | Self-nomination, checked against the verified record                                                                                   |
| **Fellow**          | FiSage                  | Sustained, recognized contribution to a field, education or the society                                                         | Nominated by 2 Senior Members or Fellows; reviewed by an independent Fellows Committee; capped at a small share of membership per year |
| **Honorary Fellow** | Hon. FiSage             | Outstanding global contribution                                                                                                 | Invited by the council                                                                                                                 |

### Annual recognition

- **iSage Awards** (free to enter, judged by committees): Outstanding Reviewer, Early-Career Researcher, Teaching Excellence, Mentor of the Year, Open Science Champion, Industry–Academia Collaboration
- **Monthly spotlights:** featured profiles chosen by editors for quality and variety, not by publication count
- **Top contributors per field:** based on reviews, mentoring and community help, not on raw paper counts (unlike Scholar9’s ranking)

### Why this works without fees

- A Fellowship nobody can buy is more valuable on a CV than a paid membership.
- Committees and caps keep the title scarce.
- The criteria are published, so any member can see why someone became a Fellow.

## Trust and verification safeguards

Free platforms attract fake profiles, spam and credential abuse. These safeguards protect the value of every iSage badge.

**Identity and affiliation**

- Claim-by-claim verification: work email, confirmation by an organization’s representative, or evidence reviewed in one admin queue. ORCID linking joins once ORCID membership is in place.
- Evidence is encrypted, kept in private storage and purged on a schedule after the decision.
- Name matching against Crossref and OpenAlex stops people from claiming others’ papers.

**Content and copyright**

- Members link to papers by DOI or open repositories (Zenodo, arXiv, institutional repositories) instead of uploading publisher PDFs. This avoids ResearchGate-style takedown problems.
- Notice-and-takedown process for copyright (DMCA agent registration in the US).

**Anti-abuse**

- Rate limits and CAPTCHA at sign-up; new accounts cannot message strangers until verified.
- Report button on every profile, post and message; a moderation queue with clear community guidelines.
- Reviewer records only come from journals, never self-claimed, so no one can inflate review counts.

**Neutrality and integrity**

- A public **conflict-of-interest policy**: IORO journals get no special listing, ranking or badges. The codebase enforces this with a test that fails if “IORO” appears in application code.
- No paid placement in directories or search results.
- An independent advisory board (academics from at least three regions) oversees Fellows and awards.

**Privacy and law**

- Privacy policy written for GDPR (EU), the DPDP Act (India) and US state laws.
- Minimum age is 16 (configurable), and members under 18 cannot be messaged.
- Members can export or delete all their data at any time.

## Site map

| Section                    | URL                                                      | What is on it                                                                                                               |
| -------------------------- | -------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------- |
| **Home**                   | `isage.org`                                              | Tagline, join with email (ORCID link later), what members get, live counts (verified only), featured scholars               |
| **About**                  | `/about`                                                 | Mission, governance, advisory board, conflict-of-interest policy, bylaws (formal name appears here)                         |
| **Join**                   | `/join`                                                  | Choose roles, create an account, start verification claims                                                                  |
| **Profiles**               | `/u/<name>` or `/verify/ISG-…`                           | Public profile pages, search-friendly                                                                                       |
| **Directory**              | `/scholars`, `/institutions`, `/companies`, `/journals`  | Search and filters by field, country, role and verification level                                                           |
| **Credentials**            | `/credentials`                                           | The catalogue and how to earn each one                                                                                      |
| **Verify**                 | `/verify`                                                | Enter a membership number or scan a certificate QR code; rate-limited, and the name shows only with the member’s permission |
| **Membership**             | `/membership`                                            | Levels, Fellows criteria, current Fellows list, nomination form                                                             |
| **Awards**                 | `/awards`                                                | Categories, rules, past winners                                                                                             |
| **Community**              | `/groups`, `/questions`                                  | Groups by field, Q&A, discussion                                                                                            |
| **Opportunities**          | `/opportunities`                                         | Calls for papers, reviewer calls, jobs, internships, grants, collaborations                                                 |
| **Events**                 | `/events`                                                | Webinars, conferences (iSage and partner), chapter meetups                                                                  |
| **Learn**                  | `/learn`                                                 | Free short courses with completion badges                                                                                   |
| **Mentorship**             | `/mentors`                                               | Find a mentor, become one                                                                                                   |
| **Chapters**               | `/chapters`                                              | University and city chapters, how to start one                                                                              |
| **Partners**               | `/partners`                                              | Institutions, journals, sponsors; partnership tiers                                                                         |
| **Member dashboard**       | `/app`                                                   | Profile editor, credentials wallet, messages, notifications, privacy and data export                                        |
| **Organization dashboard** | `/app` workspace; staff use `/admin`                     | Verify staff, post opportunities, view aggregate statistics                                                                 |
| **Legal and help**         | `/privacy`, `/terms`, `/guidelines`, `/help`, `/contact` | Policies and support                                                                                                        |

## Admin panel

Everything that might change without a developer is managed in `/admin`. Secrets (API keys, mail passwords, Turnstile keys) stay in `.env`; the admin only shows whether each one is set.

### Already built (Phases 1–2)

- **Settings & branding:** name, short name, tagline, logo, colours (with a contrast check), contact emails, email sender and membership prefix
- **Members and memberships:** search, status changes, membership number formats
- **Certificate templates**
- **Verification queue:** claims, evidence review and organization claims in one queue
- **Organizations**
- **Audit log viewer** and dashboard

### To add

| Area                      | What the admin controls                                                                                      | Phase            |
| ------------------------- | ------------------------------------------------------------------------------------------------------------ | ---------------- |
| **Brand extras**          | Favicon, social share image, formal name, footer text, social links                                          | Now (small)      |
| **Certificates**          | A “regenerate all certificates” button, instead of the artisan command                                       | Now (small)      |
| **Pages and content**     | About, policies, help and homepage sections, edited in admin; homepage stats threshold                       | Now to 4         |
| **Email templates**       | Wording of welcome, verification and certificate emails                                                      | Launch hardening |
| **Feature switches**      | Registration open or closed, ORCID on or off, Turnstile on or off, minimum age, which directories are public | Launch hardening |
| **SEO**                   | Allow indexing, index verify pages, redirects, sitemap status                                                | 4                |
| **Moderation**            | Reports, blocks, suspended accounts, community guidelines text                                               | 5a               |
| **Credentials catalogue** | Badge names, criteria, expiry and who can confirm each one                                                   | 6                |
| **Membership levels**     | Senior Member and Fellow criteria, yearly cap, nomination rounds, committee members                          | 7                |
| **Awards and spotlights** | Categories, rounds, judges, winners, featured profiles                                                       | 7                |
| **Partners and sponsors** | Partner list, logos, sponsored-item labels                                                                   | 7                |
| **Announcements**         | A site-wide banner with start and end dates                                                                  | Any time         |

Staff need two-factor sign-in, and every admin change is written to the audit log.

## How it stays free

Individuals never pay for profiles or credentials. Running costs are paid by organizations and optional extras, which is the same model ORCID uses: free for researchers, with organizations paying membership fees ([ORCID](https://info.orcid.org/membership)).

| Revenue source                     | What is sold                                                      | When              | Rule that protects trust                                |
| ---------------------------------- | ----------------------------------------------------------------- | ----------------- | ------------------------------------------------------- |
| **Institutional partners**         | Dashboard, bulk staff verification, branded chapter, event tools  | After launch      | Partners get tools, never better rankings               |
| **Journal and publisher partners** | Reviewer-recognition integration, reviewer search                 | Phase 6           | Listed equally; no “approved journal” badge             |
| **Industry sponsors**              | Named awards, challenges, internship and job posts                | After launch      | Sponsored items clearly labeled                         |
| **Events**                         | Optional paid tickets for in-person conferences                   | Phase 6           | Online events stay free                                 |
| **Donations and grants**           | Open-science and research-infrastructure grants; member donations | From launch       | Donor names public, no perks for donors                 |
| **Optional supporter tier**        | A “Supporter” ribbon, for those who want to give                  | Phase 7, optional | Changes nothing about credentials, levels or visibility |

**Not allowed:** paid Fellowships, paid badges, paid profile boosts, selling member data, or ads based on personal data.

**Starting costs are low:** the domain (about $25 a year), Oracle Cloud Always Free hosting shared with ioro.org, and email via Cloudflare Email Routing or Zoho. The main cost is people: verification and moderation volunteers, then part-time staff once there is income.

## Build phases and tech

### Phases

| Build phase                              | Status                                  | What it covers                                                                                                                                                       |
| ---------------------------------------- | --------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **0. Architecture and foundation**       | Done                                    | Repository, modules, branding stored in settings, CI                                                                                                                 |
| **1. Core platform**                     | Done                                    | Accounts, academic roles, profiles with per-section visibility, organizations and claims, admin, audit log                                                           |
| **2. Membership and verification**       | Done, awaiting your review in a browser | Membership numbers, PDF certificates with QR, `/verify`, per-claim badges, evidence review queue                                                                     |
| **3. Scholarly identity**                | Next                                    | Publications by DOI; Crossref, ROR, OpenAlex and DataCite; subject taxonomy; universities imported from ROR for claiming; ORCID adapter (off until ORCID membership) |
| **4. Search and SEO**                    | Planned                                 | Public directories, sitemaps, structured data, SEO dashboard                                                                                                         |
| **5a. Networking core**                  | Planned; launch follows                 | Follow, connect, block, report, collaboration requests, notifications                                                                                                |
| **Launch hardening**                     | Planned                                 | Upload scanning (qpdf/ClamAV), real email delivery, live Turnstile, browser review                                                                                   |
| **5b–5c. Community and messaging**       | After launch                            | Groups, Q&A, direct messages                                                                                                                                         |
| **6. Events, opportunities, mentorship** | After launch                            | Includes reviewer certificates confirmed by journals                                                                                                                 |
| **7. Growth**                            | After launch                            | Add from this plan: Senior Member and Fellows, awards, chapters, free courses, Open Badges 3.0 export, partner dashboards, more languages                            |

### Tech stack (as built)

| Layer                 | As built                                                                                     | Note                                                                                                                      |
| --------------------- | -------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------- |
| Public pages          | Laravel 13 + Blade, server-rendered                                                          | Very little JavaScript; good for SEO                                                                                      |
| Member area and admin | Inertia v3 + Vue 3, no server-side rendering                                                 | No Node process in production                                                                                             |
| Database and cache    | MySQL 8.4 LTS (SQLite locally), Redis                                                        |                                                                                                                           |
| Accounts and roles    | Laravel Fortify, spatie/laravel-permission                                                   | Staff need confirmed two-factor sign-in                                                                                   |
| Certificates          | DomPDF + QR codes                                                                            | Stored privately, streamed on request                                                                                     |
| Styling               | Tailwind v4, system fonts                                                                    | Brand colours set in admin                                                                                                |
| Scholarly data        | Crossref, ROR, OpenAlex, DataCite (Phase 3)                                                  | ORCID adapter built, off by default                                                                                       |
| Search                | Laravel Scout (Phase 4)                                                                      |                                                                                                                           |
| Bot protection        | Honeypot + Cloudflare Turnstile                                                              | Turnstile not yet tested live                                                                                             |
| Hosting               | Oracle Cloud Always Free, the same server as ioro.org; PHP 8.4 running beside IORO’s PHP 8.3 | Isolated: own Linux user, database and DB user, PHP-FPM pool, .env and APP_KEY, Redis prefix, TLS certificate and backups |
| Email                 | Not chosen yet                                                                               | Zoho or Resend would work for @isage.org                                                                                  |

Already in place: iSage has its own repository (`~/Projects/academic-network`) and its own database, PHP pool and backups on the shared Oracle server, so member data never mixes with publishing data.

## Risks and open questions

### Risks

| Risk                                   | Why it matters                                            | Mitigation                                                                                                                |
| -------------------------------------- | --------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------- |
| **Looking like a predatory “society”** | Many paid-badge societies exist; academics are suspicious | No fees for credentials, published criteria, named advisory board, no impact factors                                      |
| **Seen as an IORO marketing arm**      | Undermines neutrality                                     | Separate governance, conflict-of-interest policy, equal listing for all journals                                          |
| **Cold start** (empty network)         | A free network with no people has no value                | Start with a niche (reviewers and early-career researchers), seed with chapters and partner journals                      |
| **Verification workload**              | Manual checks don’t scale                                 | Automate via work email, organization representatives and Crossref; volunteer verifiers; document checks only when needed |
| **SAGE Publishing name echo**          | Possible confusion or a trademark dispute                 | Always style as “iSage”, never “SAGE”; get a trademark search before filing                                               |
| **Fake credentials**                   | Damages trust in all badges                               | Rate-limited verify page, certificate QR links, revocation; signed Open Badges later                                      |
| **Privacy and data law**               | Global users, regional laws                               | Data minimization, export and delete tools, legal review before launch                                                    |

### Open questions for you

1. **Legal entity:** run iSage under Ambesys LLC at first, or set up a nonprofit (for example a US 501(c)(3)) so it can receive grants and look like a society?
2. **First niche:** reviewers, early-career researchers, or a region (India, Africa, Latin America)?
3. **Founding advisors:** who are the first 3–5 academics willing to be named publicly?
4. **Fellow caps:** what share of members can become Fellows each year (for example 0.5%)?
5. **IORO’s role:** the build rules out preferential treatment, so IORO can only ever be one partner among several. Should it wait until two or three outside journals have joined?

## Sources

- [Scholar9](https://scholar9.com/) and [ORWave](https://www.orwave.org/): reviewed directly, December 2026. Their figures are self-reported and not independently checked.
- [ORCID membership and fees](https://info.orcid.org/membership); [ORCID 2026 fees (direct members)](https://info.orcid.org/zh-TW/membership/); [ORCID on Wikipedia](https://en.wikipedia.org/wiki/ORCID)
- [ResearchGate: What is ResearchGate?](https://help.researchgate.net/hc/en-us/articles/14292596164753); [The Scientist on publisher takedown notices](https://www.the-scientist.com/springer-nature-and-researchgate-expand-content-sharing-67925)
- [Academia.edu: About](https://www.academia.edu/ABOUT); [EdSurge on Academia Premium pricing](https://edsurge.com/news/2017-05-02-academics-knock-academia-edu-s-premium-account-and-paywalled-search-features)
- [Clarivate: Web of Science Reviewer Recognition](https://clarivate.com/academia-government/ja/get-recognition-for-your-peer-reviews/); [ACM on the service](https://authors.acm.org/author-resources/publons)
- [MDPI: SciProfiles announcement](https://www.mdpi.com/journal/resources/announcements/1703)
- [1EdTech: Open Badges 3.0 release](https://www.1edtech.org/1edtech-article/new-open-badges-30-standard-provides-enhanced-security-and-mobility/411060); [MIT Digital Credentials Consortium](https://support.learn.mit.edu/hc/en-us/articles/45262917914267-What-is-the-Digital-Credentials-Consortium-DCC-and-Open-Badges-3-0)

_This is a planning document, not legal advice. Check trademark, nonprofit and privacy questions with a qualified lawyer before launch._
