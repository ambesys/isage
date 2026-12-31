# To do

**Checked on 2026-12-28** against every document in `docs/`, the code and the live site. This is the only list of open work. When something is finished, delete its line here and describe it in [PROJECT_PROGRESS.md](PROJECT_PROGRESS.md). Rules and details stay in [PRODUCT_REQUIREMENTS.md](PRODUCT_REQUIREMENTS.md) (PRD).

## Where we are

| Part | Status |
|---|---|
| Phases 0 to 4: accounts, profiles, membership, verification, publications, search | Built and live |
| Phase 5a: follow, connect, block, report, collaboration requests | Built and live |
| Launch hardening | Built. The checks in part 1 are open |
| Public launch | **Not yet.** isage.org is online, with sign-ups and search engines closed |
| Phases 5b, 5c, 6 and 7 | Not started, planned for after launch |

## 1. Before launch

**Owner**

- [ ] Google Analytics: switch off automatic collection of user-provided data, and Google signals. Both were still on in the published tag on 2026-12-28. Also set data retention to 2 months and accept the data processing terms. Or launch with the tag switched off
- [ ] Trademark check of the name and logo
- [ ] Uptime monitor that e-mails the owner when the site is down
- [ ] Redirect the old staging address to isage.org (it does not open at the moment)
- [ ] Send one test message with the contact form
- [ ] Check that iSage e-mail arrives in an Outlook inbox
- [ ] Google sign-in: check the app name, logo and policy links, and that the app is published
- [ ] Google Search Console: confirm the domain
- [ ] Ask a few real people to try the site

**Development**

- [ ] Publish the institutions page, the header and the breadcrumbs (#125 and #126, merged) after the owner's yes
- [ ] Security review of everything added since the last one
- [ ] Full tests on GitHub for the version that launches (the last full run was before the latest changes)
- [ ] Load test on the server, at a quiet time
- [ ] On the live site: test a report, an account deletion, a data export, and Google and ORCID sign-in
- [ ] Confirm that the Cloudflare limit for `/verify` is set up
- [ ] Free OpenAlex key, so that subjects and suggestions do not stop at 900 requests a day (the owner creates the key)

**Last step, only after the owner's yes:** open sign-ups, check the form, then allow search engines.

## 2. Soon after launch

- [ ] **High priority, owner:** name the operating entity, with address and governing law, in Admin → Settings → Policy
- [ ] **High priority:** nightly encrypted backups outside the server, one of them restored, and the privacy policy updated first. After that restore the owner locks the retention rule, which cannot be undone
- [ ] Every week, owner: download the encrypted backup
- [ ] Lawyer: all policy pages, data processing agreements, the DBA question and the US copyright contact
- [ ] After 14 days: delete the old staging data, after asking the owner
- [ ] Extra disk, when the server check says "Needed"
- [ ] Every month: security updates and the report on GitHub minutes

## Where we stopped (2026-12-28)

Everything merged up to #147 is live on isage.org. No other code is waiting.

**Owner, first**

- [ ] Post the privacy announcement (Admin → Settings → Announcement). The new privacy and cookie pages are already live
- [ ] Only after that: set the Google tag back to GTM-MM2SF994. The tag set now is empty, so visits are not counted
- [ ] In Google Analytics, check that Google signals and user-provided data are off. Google's published settings still showed them as on
- [ ] Watch ZeptoMail for bounces and complaints while invitations go out. It does not allow bulk mail, and a block would also stop sign-up and password e-mails. To stop: Admin → Settings → Invitations, switch off "Send invitations to leads"
- [ ] Enter a full postal address for the invitations (now only "Texas, USA")
- [ ] Try on the live site: joining with a new Google account and with ORCID, a real LinkedIn PDF, the ORCID import
- [ ] Lawyer: ORCID's non-commercial terms, and the list of countries that get the cookie question

**Decisions still open**

- [ ] Send invitations every minute in smaller batches instead of every 5 minutes?
- [ ] "Ask AI" button and `/llms.txt` (recommended, not approved)
- [ ] New-format IDs for the two admin accounts?

**Parked**

- [ ] New membership card design: branch `isage-membership-card`, only on the owner's Mac. The live card is unchanged
- [ ] A separate sending service for invitations. When the test ends, remove the invitation mail keys from the server settings

## 3. Next to build (suggested order)

1. [ ] **Small gaps** in part 4, mainly journal details and people filters
2. [ ] **Research groups** (5b)
3. [ ] **Questions and answers, discussions** (5b)
4. [ ] **Messages** (5c)
5. [ ] **Events and opportunities** (6)
6. [ ] **Peer review recognition and mentorship** (6)
7. [ ] **Levels, awards, courses, chapters** (7), after the decisions in part 7

## 4. Small gaps in parts already built

**Organizations and journals**
- [ ] Journal details: scope, subjects, frequency, open access, peer review, fees, editorial board (PRD 3.5)
- [ ] University and institute details: programs, research areas, laboratories. Departments are built
- [ ] News and social links on organization pages
- [ ] Choosing the parent organization (the field exists, but no form uses it)
- [ ] Suspending an organization also suspends its membership
- [ ] Notice to staff when the only owner deletes their account
- [ ] Reminder to organizations before a confirmed affiliation expires (only the member gets one)

**Profiles and members**
- [ ] Names in Chinese, Arabic, Indic and similar scripts on certificates. Needs another PDF engine
- [ ] A document with a name change request
- [ ] ORCID's official "unauthenticated" icon (the owner downloads it)
- [ ] Affiliations confirmed through ORCID, and works added to the ORCID record, after ORCID membership (import from the public record is built)
- [ ] Members invite someone they know (the database is ready)
- [ ] Decide whether members must accept again when the terms change

**Search**
- [ ] People filters: verified claim, ORCID, research interest, region
- [ ] Publication filters: author, journal, citations
- [ ] Tolerance for typing mistakes
- [ ] Follow page shows news, such as new publications
- [ ] Titles and descriptions that staff can change per page

**Lead invitations** (sending is off)
- [ ] Separate sending service, automatic removal after a bounce or complaint, and a lawyer's check of the process
- [ ] Import the IORO contacts, after the owner approved the new privacy policy (1.4) and it is live

**Technical**
- [ ] A release never cuts off a request that is still running (one server setting and a test)
- [ ] Warning for slow database queries
- [ ] Detection of duplicate accounts
- [ ] Public API beyond `/api/v1/verify`

## 5. Later phases

**5b Community** (PRD 7.3, 7.4)
- [ ] Research groups: members, discussions, shared files, events. A group opens only with a named lead
- [ ] Questions and answers: votes, accepted answer, reports, search
- [ ] Discussions, and moderation for all of these

**5c Messages** (PRD 7.6)
- [ ] Private messages with requests, limits and reports. Never with members under 18

**6 Events, opportunities, mentorship** (PRD Part 8, 7.5)
- [ ] Events with approval and registration
- [ ] Opportunities: calls for papers, reviewer calls, jobs, grants
- [ ] Mentorship: find a mentor, requests, sessions
- [ ] Peer review recognition at 3, 10 and 25 reviews, each confirmed by the journal
- [ ] Other badges: editor, mentor, speaker or attendee, community contributor
- [ ] Badge list that staff manage, and a public `/credentials` page

**7 Growth** (PRD "Phase 6–7 additions")
- [ ] Senior Member, Fellow and Honorary Fellow, with nominations and a committee
- [ ] Awards and spotlights
- [ ] Chapters
- [ ] Free courses, guides and online talks
- [ ] Open Badges 3.0 export
- [ ] Grants and other partner benefits (partner journals are built: `/partners`)
- [ ] Supporting membership ($50 a year or $595 once): built 2026-12-30 with PayPal links and a check by staff, closed until it is switched on. Still open: payments confirmed by themselves, a supporter mark on the profile, automatic discounts on the partners' own sites
- [ ] Paid plans for institutions and journals, after asking the first organizations what they would pay for
- [ ] Adding many members or organizations at once, with each person's consent
- [ ] More languages, app-like use on phones, a map of projects and events

## 6. Ideas for later (not promised)

- **Growth:** newsletter, "invite a colleague", ambassadors, yearly report, digest e-mails
- **AI answers:** `/llms.txt`, clear question-and-answer sections on public pages, and an "Ask AI" button on general pages only. Proposed 2026-12-28, not approved yet
- **Tools:** UGC API score calculator, badge for other websites, "Sign in with iSage"
- **Signing in:** LinkedIn, a code by e-mail, institutional login (eduGAIN or InAcademia)
- **Display:** members by country, co-author graph, quick facts, brochures, image library in Admin
- **Organizations:** address suggestions, a separate `/companies` page
- **Staff:** bulk actions on more lists, sign-up checks for VPNs (only if abuse appears), statistics from Search Console
- **Backups:** a second provider with hourly copies
- **Journals:** import of a journal's articles, only if its representative asks. Not decided

## 7. Decisions needed from the owner

- [ ] First audience: early-career researchers, reviewers, independent scholars or a region
- [ ] ORCID membership (needed for import and for more use of ORCID)
- [ ] Who sits on the council and the Fellows committee
- [ ] Yearly limit for Fellows (0.5% was suggested)
- [ ] Letters after the name for Senior Members and Fellows

Models to study before designing the levels: IEEE (published requirements), Sigma Xi (nomination and chapters) and Advance HE (teaching).

## 8. Decided: we do not build this

Rankings of members or journals, impact factors, paid badges or placement, gender fields, copied publisher PDFs, scraped contact lists, a journal of our own, a social feed, and AI-written facts that nobody has checked.
