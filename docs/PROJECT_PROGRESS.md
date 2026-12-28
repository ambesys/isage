# Project Progress

## Status summary

| Phase | Status | Dates |
|---|---|---|
| 0 Architecture & foundation | Complete (approved) | 2026-11-27 |
| 1 Core platform | Complete (approved) | 2026-11-28 |
| 2 Membership & verification | Complete, live on staging | 2026-11-28 |
| 3 Scholarly identity | Built, live on staging | 2026-12-25 |
| 4 Search & SEO | Built, live on staging | 2026-12-25 |
| 5a Networking core | Built, live on staging | 2026-12-26 |
| Launch hardening | Code merged except the last items below; setup on the server and the owner's items remain | 2026-12-27 |
| 5b, 5c, 6, 7 | Not started, after launch | — |

**Policies and lead rules (2026-12-28).** Seven policy pages with a version and date, two of them new: `/cookies` and `/reports-and-takedowns`. New settings name the legal entity and its address, and the launch list checks them. The lawyer's review moved to "Soon after launch" by the owner's decision. New daily deletions so that the privacy page is true: organization invitations after 90 days, failed jobs and unused e-mail codes after 30. Leads: only people who asked.

---

## Phase 3 stories (approved 2026-12-25)

Each story is its own pull request; story 1 has two. No story ever creates a person profile from public data.

| # | Story | Status |
|---|---|---|
| 1a | ROR sync into a local copy | Live on staging: v2.17 imported 2026-12-25, 153,858 records in 125 seconds |
| 1b | ROR in organizations: search, updates, prompts, successors | Live on staging |
| 2 | Test data for staging: a separate command, never in production | Live on staging |
| 3a | Linked identifiers for people: 11 types, check digits, visibility per link; replaces `profile_links` | Merged |
| 3b | Linked identifiers for organizations: ROR, ISSN, ISNI, Wikidata, LEI, Crossref; one owner and the staff review queue | Live on staging |
| 4 | Claim an existing organization, and merge duplicate pages | Merged |
| 5 | Work email for institutions that have not joined | Merged |
| 6 | Journals and companies: lookups on demand, no bulk import | Merged |
| 7 | Publications by DOI: metadata only | Merged |
| 8 | Authorship: staff checks, one confirmed member per author, reports | Merged |
| 9 | Subjects and suggestions | Merged |
| 10 | More profile sections, and a form for publications without a DOI | Merged |
| 11 | ORCID connection, built but off (D8) | Merged |

- **Owner's choices:** an organization page is created when a member first picks the institution. Unclaimed pages are never indexed. Test data comes from a separate staging command.
- **Story 1a:** Integrations module, `ror:sync` on the 20th of each month, `ror:rollback`, a staff summary for every run, and data sources on `/credits`.
- **Story 1b:** the organization picker also searches ROR. The page is made when the member saves. Unclaimed pages update by themselves; representatives accept changes in their workspace; staff review successors in Admin → Organizations → ROR updates.
- **Unanswered updates on claimed pages** (owner, 2026-12-25): reminder after 30 days, staff queue after 60, never accepted automatically. Staff can see ROR's version after a decline.
- **Story 2:** `staging:test-data` adds 8 made-up members and 3 organizations, all marked "Test" and `is_demo`, with a new password on every run. It runs only on local, testing and staging, gives nobody a staff role, and is never part of a deploy.
- **Story 3b:** staff check ROR IDs, ISSNs and LEIs in Admin → Organizations → Review identifiers. A competing claim is hidden until they decide. A ROR ID held by another page cannot be moved on its own: staff merge the pages (story 4).
- **Left for later in 1b's area:** the live ROR API for an ID missing from our copy, because nobody can enter a ROR ID by hand until story 3 or 4.
- **Story 4, claiming:** any public page without an owner can be claimed, also an institution that only ROR knows. The page stays as it is, and the member gets no control, until staff approve. Only one request per page can be approved; the owner invites the others. Withdrawing a request now also closes the organization claim, so the member can ask again.
- **Story 4, merging** (owner, 2026-12-25): Admin → Organizations → Merge. The kept page keeps its own details; everything else moves, old addresses redirect, and the duplicate is soft-deleted. Refused when ROR has an active record for each. The second membership is closed and its public ID never reused. A registration awaiting review can be merged into an existing page and becomes a request for that page. There is no undo.
- **Story 5:** a work email works for any institution chosen from the list. Accepted domains come from ROR, from verified representatives, or from staff. If none matches but the address fits the institution's website, staff check that domain once in Admin → Organizations → E-mail domains, and the members who asked are told. Nobody gains control of a page this way.
- **Public Suffix List:** an unchanged copy (MPL 2.0, version 2026-12-23) is in `modules/Organizations/resources/data`. Replace the file from publicsuffix.org about once a year. Checked against ROR v2.17: of 49,609 domains, 7 are registry suffixes (such as `gov.uk`) and are refused.
- **Story 6:** when a member registers a journal, "Look up this ISSN" asks Crossref, then OpenAlex. For a company, a search asks GLEIF by legal name or LEI. Nothing is filled in until the member chooses a result, and the form works without any registry. Staff see the numbers with the registration and can ask the registry from Review identifiers. Answers are cached for 7 days ("not found" for 6 hours), and each registry has a site-wide limit and an off switch in `.env`.
- **Story 6, company type:** `company` is the 19th organization type, with membership code `CP`. New companies picked from ROR get it. It arrives by migration, because deploys do not run seeders.
- **Story 6, left out:** GLEIF search when a member adds an affiliation. The ROR list and free text cover it, and picking from GLEIF would need a rule for when a company gets a page. GLEIF's sole traders (about 138,000) are never shown, because those records are about a person.
- **Story 7:** members add publications by DOI at `/app/publications` (new `Publications` module). Details come from Crossref, then DataCite, and are fetched again on the server when saving. The member chooses which author they are; similar names are only marked. Everything shows as "Self-reported". Retracted works say so. Only Creative Commons licences are named.
- **Story 7, public page:** `/publication/{short id}-{title}` exists only for people who may see the publication on at least one profile, and is never indexed until authorship can be confirmed. A record that no member lists is deleted.
- **Story 7, left out:** abstracts; publications without a DOI; editing the details; refreshing them on a schedule (they refresh when another member adds the same DOI). A form for publications without a DOI is part of story 10.
- **Story 8:** a member asks staff to confirm that they are an author, with an explanation or a document. It uses the normal verification queue. A matching name or a typed ORCID iD is shown to staff but decides nothing.
- **Story 8, disputes:** the database allows one confirmed member per author. Others who chose the same author are hidden and told why; they come back if the confirmation ends. A revoked entry stays hidden until staff confirm it.
- **Story 8, reports:** signed-in members can report wrong details or a wrong member. Staff decide under Admin → Publications. Nobody decides about a publication they list themselves.
- **Story 8, search engines:** a publication page may be indexed only with a confirmed author, and only if every member shown to guests allows indexing.
- **Story 9, subjects:** the OpenAlex subject tree (4 domains, 26 fields, 252 subfields, 4,516 topics; CC0; downloaded 2026-12-25) is a file in `modules/Integrations/resources/data`. The migration loads it. For a newer file, replace it and run `subjects:load`. Members choose up to 5; the first is the main one.
- **Story 9, publications:** a queued job asks OpenAlex for up to 3 topics per publication. The page says that OpenAlex worked them out. Members are offered the subjects their publications are mostly about.
- **Story 9, suggestions:** only works with the ORCID iD on the member's profile, only when the member asks, and only as a suggestion. Similar names are never suggested. "Not mine" is remembered.
- **Story 9, limits:** OpenAlex is free up to about 1,000 searches a day without a key. We stop at 900 (`OPENALEX_PER_DAY`). **Before launch:** get a free key (`OPENALEX_API_KEY`) and raise the limit to 9,000.
- **Story 9, left out:** subjects for organizations and journals, aliases, suggestions by name and institution, and topic pages (Phase 4).
- **Story 10, sections:** research projects, patents and theses guided, each with its own visibility. They use the generic section editor. The thesis form has no field for the student and asks members not to name them. Merging two organizations moves projects and theses too.
- **Story 10, no DOI:** at `/app/publications/manual` a member types the details. The record belongs to that member alone and says so. A DOI typed there is refused, so registry details are always preferred. The member can edit it until staff confirm the authorship; an edit ends an open check.
- **Story 10, reports:** staff can hide a typed record with wrong details. The member can correct it and ask for a check.
- **Story 10, left out:** co-authors listing the same typed record (each types their own), ISBN lookup, and joining a typed record to a DOI that appears later (remove it and add the DOI).
- **Story 11:** members can prove an ORCID iD by signing in at ORCID. Off (switch in Admin → Settings) until ORCID membership. Only the iD is kept, never the access token. The checklist for switching it on is in `INTEGRATION_SPECIFICATION.md`. Tested with made-up answers only: a test with ORCID's sandbox needs a client ID.
- **Story 11, authorship (open decision):** a proven iD does not confirm authorship automatically. Publishers sometimes record a wrong iD, so staff still decide.
- **Story 8, left out:** correcting details by hand (they come from the registry), changing the author list after import, and confirmation by a co-author.
- **App shell:** wireframes and the four recommendations are confirmed. **Part 1:** width tokens, one top bar for the public site, member area and admin, phone tab bar, two-column public pages. **Part 2:** member home (three columns), one card per section on profiles and organization pages, member forms at 640 px beside a supporting panel.
- **Backups:** every staging deploy backs up the database first (confirmed 2026-12-25).

## Phase 4 stories (approved 2026-12-26)

| # | Story | Status |
|---|---|---|
| 1 | Search foundation: one rule for who can be found | Merged |
| 2 | People directories: `/researchers`, `/educators` | Merged |
| 3 | Institution directories, and each institution's list of people | Merged |
| 4 | Publications and topics | Merged |
| 5 | Site-wide search | Merged |
| 6 | Search engine pages: titles, descriptions, structured data | Merged |
| 7 | Sitemaps and robots.txt | Merged |
| 8 | Reviewer and expert finder | Merged |
| 9 | Profile extras: related profiles, sourced stats, owner-only views and completeness score | Merged |
| 10 | SEO dashboard for staff | Merged |

- **Decisions:** directories list active members with a public profile; members-only profiles appear only to signed-in members; the search engine setting stays separate. The expert finder is opt-in and for signed-in members only. Journals and publishers stay at `/organization/…`. Search uses MySQL, with no extra service.
- **Story 1:** the `Search` module keeps a copy for guests and one for members, each with only what that audience may see. The same rule (`SearchVisibility`) is applied again when results are shown. Being someone's connection adds nothing in search. Never in the copy: contact details, e-mail addresses, links, the biography and iSage IDs.
- **Story 1, keeping up:** changes reach search through the queue within seconds, and `search:rebuild` runs every night. After the first deploy, run it once or wait for the night.
- **Story 1, bug fixed:** after the first save, later changes to who sees a profile section were silently ignored. Nobody was affected: staging had no saved section settings when this was found (2026-12-26).
- **Story 1, limits:** no tolerance for typing mistakes. A biography is not searched.
- **Story 2:** filters for role, subject, institution and country, plus a text search. 24 people per page, sorted by name, or by the best match when searching. Each card follows that member's section settings. A member with roles in both groups is in both lists. Students and editorial roles have no directory of their own yet; site-wide search (story 5) will find them.
- **Story 2, search engines:** directory pages are `noindex`, because they also list members who did not opt in to search engines. Story 6 must decide what search engines may see.
- **Story 2, limits:** a filter shows its number of results only from 10 (`search.min_filter_count`, an admin setting); these numbers are up to 10 minutes old. The institution filter offers the 100 largest. 60 directory pages a minute per visitor.
- **Story 3:** `/institutions` (everything except journals and publishers), `/universities`, `/colleges`, `/research-organizations`, `/journals` and `/publishers`, with filters for type, country and verified organizations. An ISSN or ROR ID finds its page. Unclaimed pages are listed and say so. `/organization/{slug}/people` lists members who name the organization as a current affiliation, and the organization page shows six of them.
- **Story 3, full lists (2026-12-28):** `/institutions` and `/journals` also search the local ROR and Crossref copies. Entries without a page here come below the results, 24 at most, and lead to the claim or registration form with the details filled in. A filter for type or status leaves them out, because the registries do not know these. A country filter leaves journals out, because Crossref does not give a country.
- **Story 3, start page (2026-12-28):** while a directory has fewer than 24 organizations of its own, it starts with the registry's list from A to Z: educational institutions of the visitor's country (Cloudflare's country header, not stored), or journals by first letter. Choosing a country shows that country. These pages are `noindex`. No logos for entries without a page: ROR has none, and institutions' logos are trademarks. A logo appears when a representative uploads it.
- **Story 3, fuller registry cards (2026-12-28):** entries from the registry also show their type, acronym and website, as ROR gives them. Still no logos without the institution's permission.
- **Story 3, badges:** next to a person, only what was confirmed about the workplace shown there, never a badge for another one.
- **Story 3, search engines:** only the plain first page of an organization directory may be indexed, and only when it is not empty. Lists of people are never indexed.
- **Story 3, left out:** departments as results of their own (their names find the organization), journal details such as publication model and open access (not collected yet), and a separate `/companies` page (companies are a type under `/institutions`).
- **Story 4:** `/publications` lists works that members show on their profiles, with filters for type, subject, year, open licence and DOI. Newest first; with a text, the best match first. The list does not say which members list a work.
- **Story 4, topics:** `/topics` and `/topics/{subject}`. A page exists once 10 public members and publications together belong to the subject (`search.topic_min_items`, an admin setting). Members-only profiles do not count towards it. Topics are linked from `/publications`; the menu follows when there are some.
- **Story 4, search engines:** publications and topics stay `noindex`, like the member directories, until story 6.
- **Story 4, left out:** citation filters and sorting (we collect no citation counts), and filters by journal and publisher (the text search finds both).
- **Story 5:** `/search` covers people, organizations (with journals and publishers) and publications, with the same privacy rules as the directories. It also finds students and editors, who have no directory. A search icon in the top bar opens a field under it, on every page and screen size (changed 2026-12-26; the browser's own popover, no JavaScript). The home page also has a larger box. An iSage ID typed there gets a link to `/verify`; it is never looked up in search, so the limits on ID lookups still hold. Search texts are not stored by the application. The page is `noindex`.
- **Story 5, left out:** departments, research groups, events, opportunities, questions and discussions join the search when they are built.
- **Story 6:** titles, descriptions and Schema.org data for the home page, profiles, organizations, publications and information pages. A profile may be listed only if the member opted in, the membership is active, the account is 7 days old and the public profile says enough. Institutions must be claimed and verified, journals and publishers claimed. What search engines get never depends on who is looking. Lists of members, publications and topics stay out of search engines (owner, 2026-12-25).
- **Story 6, left out:** titles and descriptions that staff can change per page, and a summary sentence at the top of each page.
- **Story 7:** `/sitemap.xml` with files for pages, profiles, organizations, journals, publishers and publications, written again every hour. They list exactly the pages that search engines may index. `/robots.txt` closes the member area, admin, search, sign-in and sorted lists. Two admin settings decide about AI crawlers: assistants may look pages up, collecting for training is off (owner, 2026-12-25). A hidden site, such as staging, has no sitemaps.
- **Story 8:** `/experts` lists members who chose to be found as a peer reviewer or as an expert (two settings, both off by default). Only signed-in members can open it. Filters: open to, subject, institution and world region (worked out from the country, `config/regions.php`). The choice is self-reported, and the page says so. It works only while the member is shown in the directories.
- **Story 8, left out:** asking someone through the site. That needs messages (Phase 5). Review counts wait for confirmation by journals (Phase 6).
- **Story 9:** a profile shows up to four related members with the reason: confirmed co-author, same subject or same organization. Reasons use only what the viewer can see on both profiles. Visitors see only members who allow search engines, because search engines read the same page.
- **Story 9, citations:** counted by OpenAlex, checked monthly (`publications:citations`, daily), and shown with source and date. A profile adds up only publications where staff confirmed the authorship. Citations never affect the order of anything.
- **Story 9, only for the member:** profile views (totals per day, kept for a year, never who looked) and the completeness score. Staff no longer see the score.
- **Story 9, left out:** other numbers such as an h-index, and a filter or sorting by citations.
- **Story 10:** `/admin/seo` for staff with `seo.manage`: whether search engines may list the site, sitemap status, how many pages may be listed and why others are not, pages with the same title or description, addresses without a page, and redirects. `seo:check` runs every night.
- **Story 10, missing addresses:** noted only when a link or a search engine led there. No visitor data is stored, only totals, for 90 days. Missing profiles are never noted, because they can be private.
- **Story 10, left out:** titles and descriptions edited per page, checks of the structured data on live pages (tests cover its shape), and connections to Google Search Console or Bing.

## Phase 5a stories (approved 2026-12-25)

| # | Story | Status |
|---|---|---|
| 1 | Blocking | Merged |
| 2 | Reports and moderation: report button, staff queue, one appeal | Merged |
| 3 | Following members, institutions and journals | Merged |
| 4 | Connections; the "connections only" setting starts working | Merged |
| 5 | My network: requests, connections, following, blocked, notification choices | Merged |
| 6 | Collaboration requests | Merged |
| 7 | Replying to a collaboration request | Merged |

- **Decisions:** connection requests carry a reason from a list, never free text (members can be 16 or 17). Posting or answering a collaboration request needs a confirmation of being 18 or over. Follower and connection counts are shown only to the member. Staff check a member's first collaboration post. Groups, questions and messages come after launch (D10).
- **Story 1:** a block works both ways for signed-in members: no profile, no search results or member lists, no name on publication pages as a member, no related members. New ways of showing members must go through `ViewerContext::for`, `Search::find` or `BlockChecker`. The blocked member is not told, and staff do not see blocks.
- **Story 1, limits:** a blocked member can sign out and see what the profile shows to everyone; the block screen says so. Published author names stay on publication pages, without a link to the member. Numbers next to directory filters can still include a blocked member. Colleagues in the same organization workspace still see each other there.
- **Story 2:** signed-in members report a profile at `/app/report/{username}`, also for a member they blocked. New `Moderation` module. All reports about one member share one open case, with a copy of the name, headline and "About" text the reporter saw. Staff decide at `/admin/moderation`: no action, warning, hidden profile or suspension. Threats, private information and the safety of someone under 18 come first.
- **Story 2, fairness:** the member is told what was decided and why at `/app/decisions`, and can appeal each decision once, also while suspended. Nobody decides about themselves, about a member they reported or about an appeal against their own decision, unless no colleague could do it. The reported member never learns who reported them, and staff do not see that a case about themselves exists. A suspension from Admin → Members is now explained to the member and can be appealed too.
- **Story 2, retention:** closed cases are deleted after two years, unless the profile is still hidden or the account still suspended (`moderation:purge`).
- **Story 2, limits:** visitors without an account use the contact form. Only member profiles can be reported here; publications have their own reports, and organization pages use the contact form.
- **Story 3:** a Follow button on profiles and on organization and journal pages, and `/app/network/following` with the lists. A member is told once in the app, not by e-mail, and sees who follows them. Organizations do not. No public counts. A block removes follows both ways. Followers move along when two organizations are merged.
- **Story 3, limits:** following does not show news yet, such as new publications of the people someone follows.

- **Story 4:** members ask to connect with a reason from a list, at `/app/network/connect/{username}`, and answer at `/app/network/connections`. "Connections only" profile sections now show to connections. A member can turn requests off (`accepts_connection_requests`, on by default). Someone can only ask a member who can see their profile. If both ask, they are connected. A block removes the connection and all requests.
- **Story 4, a "no" stays private:** a declined request looks unanswered to the one who sent it until it ends after 90 days, also in their data export. The same person can be asked again after 90 days. Someone who was removed also waits 90 days; the one who removed them does not. Requests are deleted after 90 days (`connections:purge`).
- **Story 4, limits:** profiles do not show mutual connections yet (PRD 3.4), because that would tell others who is connected.
- **Story 5:** "Network" in the main menu opens one area with four tabs: connections and requests, following, blocked members, and the network part of the notification settings. These pages are no longer listed under Settings.
- **Story 6:** members post what they are looking for at `/app/network/collaborations`; others search and filter at `/collaborations`. The author confirms being 18 or over with every new post. A post shows only while its author's profile may be seen, so blocks, private and hidden profiles and suspensions apply to it. Both pages are kept out of search engines.
- **Story 6, staff check:** `/admin/collaborations`. Staff accept a member's first post; later ones appear straight away. Staff can return a post with a reason, also one that is online. The author can change it and send it again, and is checked again until staff accept one. Staff with `moderation.act` are not checked. A post can be reported; the report keeps a copy of it.
- **Story 6, limits:** a post ends at its deadline or after 180 days, and a member can have five at once. Required expertise is plain text, not tags. The site search does not include these posts.
- **Story 7:** a member replies once to a request with a message, and confirms being 18 or over. The author accepts or declines at `/app/network/collaborations/{ulid}/replies`. After a yes, both see each other's account e-mail address in iSage; both are told this before. The address is never in a notification. The one who replied is told about a no, without a reason.
- **Story 7, safety:** only someone whose profile the author can see may reply. The address disappears when either profile is no longer visible to the other. A block deletes the replies between the two. The author can report a reply; the report keeps a copy. While staff have returned a request, its author cannot accept replies.
- **Rate limits:** each route now counts on its own (`ThrottlePerRoute`). Before, all unnamed limits of a member shared one count, so following ten pages could stop them from reporting someone.

## Launch hardening stories (approved 2026-12-26)

Built in this order. The numbers are those of the list the owner approved.

| Order | Story | What it covers | Status |
|---|---|---|---|
| – | Membership page | Certificates are always the latest when opened; "Replace with a new ID" as a link | Merged |
| 1st | 1 Privacy clean-up | Delete old IP addresses and consent hashes on time; the privacy page matches the code | Merged |
| – | Brand images | Logo, icons, sharing image and certificate seal; logo upload in Admin | Merged |
| 2nd | 2 Safe uploads | Scan uploads for viruses and unsafe PDFs | Merged. The virus scanner still has to be installed on the server |
| 3rd | 3 Admin controls | ORCID, Turnstile and directory switches, announcement banner, formal name, secrets status | Merged |
| 4th | Journal list | Local copy of journal names and ISSNs, for suggestions and checks only (PRD Part 20) | Merged. The first import on staging still has to be run |
| 5th | 7 Backups and server | Off-server backups, tested restore, log limits, updates, SPF/DKIM/DMARC, disk alert at 80%, 50 GB volume (postponed 2026-12-28) | Merged. Backups and the tested restore still have to be set up on the server |
| 6th | 4 Pages and e-mails | Drafts, preview and version history | Merged |
| 7th | 5 Trust pages | Leadership (names from the owner, placeholders until then), criteria, conflict of interest, accessibility, independent scholars | Merged. Leadership names, the conflict of interest details and the legal review are open |
| 8th | 6 Statistics | A simple staff dashboard | Merged |
| 9th | 8 Final checks | Security review, load test, full tests; reports, moderation, account deletion and data export confirmed complete, or they block the launch; production setup | In progress. Done: security review, load test on a development computer, account deletion and data export, reports and moderation; the defects found are fixed. Open: production setup, and a load test on the server |

## Backups and server (launch hardening story 7)

- **In the app:** `server:check` every 15 minutes, with a daily notice to staff who hold `system.health`, and a "Server" panel on the admin dashboard. Disk alert at 80%.
- **For the server, not installed yet:** a nightly encrypted backup off the server, and a restore test.
- **Decided 2026-12-28:** nightly to Oracle Object Storage, kept 35 days and locked for 30, plus a weekly encrypted copy on the owner's computer. A failure can lose up to a day of changes. "Off-server backups" stays open until a real restore has passed. **Deferred to after launch on 2026-12-28, high priority.** Until then: an encrypted copy on the server every night, and the newest one downloaded to the owner's computer every week.
- **Needs the owner:** the bucket, its access key and the encryption key pair.
- **Extra disk (2026-12-28):** the public site starts in the existing 15 GB. The server check reports "Extra disk: Needed" when that space reaches 70% or the server's own disk 85%.
- **Server files moved out of the repository (2026-12-28):** the setup guides, scripts and web server files are in the owner's private operations notes.
- **Staging deploy key replaced (2026-12-28):** it is now an ordinary repository secret, so deploys keep working in a private repository.

## Staging becomes the public site (owner, 2026-12-28)

- **Decision:** no separate production setup. On launch day staging is converted into production on `isage.org`, and `staging.isage.org` leads there. This replaces the plan of 2026-12-27 to run both next to each other.
- **What stays:** the server, folders, Linux user, containers and Cloudflare certificate. **What is new:** an empty database, all files, `APP_KEY`, passwords and service keys.
- **IDs:** every ID and certificate code from staging is reserved first (`public-ids:export`, then `public-ids:reserve` on the empty site). They are never issued again, and `/verify` does not find them.
- **Deploys after launch:** only when the owner starts "Deploy production", never on a merge. It takes a version from `main` that passed CI and the full tests. The tests run on the developer's computer with the server's PHP and MySQL versions and leave the mark `full-tests` on the commit. The repository variable `LAUNCHED` switches staging deploys off and these on.
- **What this gives up:** no online test site after launch. New versions are tried on the developer's computer first.
- **The steps** are in the owner's private operations notes. Each step on the server needs the owner's approval.
- **Journal list on staging:** first import on 2026-12-27: 142,608 journals in 31 seconds, 53.7 MB. 43,802 entries without a valid ISSN were left out. It is one file, downloaded with a contact address.
- **ORCID:** the public site needs a new client secret and the callback address `https://isage.org/app/orcid/callback`. The switch in the settings also needs the date on which the owner reviewed ORCID's terms.

## Admin controls (launch hardening story 3)

All in Admin → Settings & branding, and every change is in the audit log.

- **Services:** switches for Turnstile and ORCID. Neither can be switched on until its keys are in `.env`; ORCID also needs the date of the terms review. `ORCID_ENABLED` is no longer used. The hidden form field and the rate limits stay on without Turnstile.
- **Lists that are open:** one switch per directory (`directories.*`). A closed one answers 404 and is left out of menus, links and sitemaps. Single pages, the site search and an organization's member list still work. New directories need the `directory.open` middleware and a setting; a test checks both.
- **Announcement:** plain text with an optional https link and first and last day (UTC), on public pages and in the member area.
- **Formal name:** footer, About, terms and privacy. The owner sets it.
- **Keys and passwords:** shows only "Set" or "Not set".

## Editable pages (launch hardening story 4, part 1)

- **Admin → Pages:** draft, preview, publish and history for the home page, About, Membership, How we verify, Privacy, Terms and Community guidelines. The credits page stays in code, because licences depend on it.
- **Built-in texts** are Markdown files in `modules/Platform/resources/pages/`. They are shown until staff publish their own text. Changing such a file later does not change a page that staff already published.
- **Safe text only** (`PageRenderer`): headings, lists, bold, links and fixed placeholders. HTML, pictures and unusual links are refused when saving and removed again when shown.
- **Required text:** the membership disclaimer on Membership and Terms; the contact address and the AI training sentence on Privacy.
- **Consents:** a published Terms or Privacy text has its own version, such as `2027-02-03-v1`, stored with each new consent. Existing members are not told or asked again automatically; decide before launch whether they should be.

## E-mail texts (launch hardening story 4, part 2)

- **Admin → E-mails:** subject and surrounding words for each type of e-mail, with a preview and a reset. The message, its heading and its button come from the code and always stay, because one type covers several messages.
- **Not editable:** the e-mails that confirm an address and reset a password. They are sent by the framework, not as a notification type.
- **Security:** everything a member typed is shown as plain text in e-mails (`MailText`), so a name cannot become a link.

## Trust pages (launch hardening story 5)

- **New pages, all editable in Admin → Pages:** `/leadership`, `/conflict-of-interest`, `/accessibility` and `/independent-scholars`. They are linked from the footer, and the last one also from joining, membership, verification and the verification policy.
- **Leadership is a placeholder.** It says that the names are not published yet, and it stays out of search engines and the sitemap until staff publish the real text. Names need written consent.
- **The conflict of interest policy is a draft for legal review.** The disclosure itself is not in the code, because application code never names a publisher. Staff add it in Admin → Pages. This stays a launch blocker.
- **Membership page:** says "no fees" and lists the criteria for the one level that exists. The criteria match the registration code.
- **About page:** no longer says that the network is not part of any commercial group. The owner still has to decide the legal entity.
- **Independent researchers** no longer lose points in the completeness score for having no institution.

## Get involved page (2026-12-27)

- `/get-involved` lists only what people can do today and is editable in Admin → Pages. It says plainly that there is no volunteer programme yet, and that helping gives no badge, level or faster check.
- The contact form has a new topic, "Suggestion or offer to help". `/contact?topic=…` selects a topic; unknown values are ignored.
- When reviewing volunteers, groups or events open, add them to the page in Admin.

## Statistics (launch hardening story 6)

- **Admin → Statistics** (`reports.view`): new accounts by week, ten totals with the change over 30 days, and how many newer members came back. Test accounts are left out.
- **`statistics:record`** keeps the totals once a day in `statistics_daily`. They are totals only, never about one person, so deleting an account does not change them.
- **CSV export** (`reports.export_csv`) is recorded in the audit log.
- **Left out on purpose:** complete profiles, because the completeness score is only for the member; search terms, because searches are not recorded; ORCID, groups, Q&A and events, because they are not switched on or not built.
- Nothing is sent to an analytics company, and no cookie is added.

## Security review (launch hardening story 8)

- **Security headers:** `SecurityHeaders` adds them to every answer, error pages included. The browser runs only scripts that are files of this site (and Turnstile when it is on). Never add an inline script or an `onclick` attribute to a page; a test looks for them.
- **Password reset:** the answer is the same for every address, and the e-mail goes out through the queue, so the time taken says nothing either. The waiting job is encrypted because it holds a working link.
- **Limits:** reset links, reset attempts and sign-ins are limited per visitor as well as per account (numbers in `SECURITY_PLAN.md`).
- **Uploaded images:** the web server tells the browser never to run anything inside them. This is in iSage's own web server file, which a normal deploy does not install.

## ORCID sign-in (owner, 2026-12-27)

"Sign in with ORCID" and "Start with ORCID" are built and use the ORCID switch in Admin → Settings. Only a proven iD opens an account, two-factor sign-in still follows, and new members still fill in the sign-up form. Rules: `INTEGRATION_SPECIFICATION.md`.

**How iDs are shown (2026-12-27):** a proven iD has ORCID's official icon and its full address; a typed one has the full address and "(unauthenticated)". Still open: ORCID also asks for its separate "unauthenticated" icon there. The owner has to download it from ORCID's brand library, because that means accepting ORCID's terms.
**Which account (2026-12-27):** ORCID now always asks who is signing in. The two-factor page shows the name and the masked e-mail address of the account, with a way to start again. The sign-in and password pages link to the sign-up form, or say that sign-ups are closed.

## Affiliation decisions and disputes (2026-12-28)

A member sees who confirmed or declined an affiliation, and can dispute a declined request with staff. Representatives choose whether the member sees their name or only their role; staff always see the name. Rules: PRD, "Affiliations confirmed by an organization".

## Launch check

- **Checklist extended (owner, 2026-12-28):** the table is in the PRD, "Launch blockers". New: a Help page (`/help`, editable) and a slim footer on every signed-in page.
- **Admin → Dashboard → Needs attention** (2026-12-28, `Attention` service): every queue with waiting work, how old the oldest item is, and a link. Staff see only the queues they may open, and never a report about themselves. Order: server problems, urgent reports, late items, then the oldest. Late after (editable in Admin → Settings, "Late after"): urgent reports 24 hours, other reports 2 days, appeals 7 days, verification 14 days, everything else 5 days (owner, 2026-12-28). Requests that wait for the member's answer do not count.
- **Admin → Dashboard → Before launch**, and `php artisan launch:check` on the server: what is ready and what is missing, as far as the application can see it. Below it is a list that only the owner can confirm. The panel disappears once search engines may show the site.
- When a launch blocker is added to the PRD, add it here too: `LaunchReadiness`.
- **Cloudflare Web Analytics must stay off** for this domain. Cloudflare can add its script to pages by itself. The security policy blocks it, but the privacy page names every statistics tool, and this one is not named.

## Load test (launch hardening story 8)

Measured on 2026-12-27 on a development computer, with 20,000 made-up members, 20,000 publications and 500 organizations in MySQL. Each time is for one request, handled inside the application, without the network.

| Page | Time | Database queries |
|---|---|---|
| Home | 0.01 s | 2 |
| Members, publications, organizations | up to 0.2 s | 7 to 20 |
| Site search | 0.4 to 0.5 s | 29 |
| Profile of a member with 2,000 publications | 0.2 s | 66 |
| Organization with 6,700 members | 0.2 s | 18 |
| Staff dashboard and statistics | up to 0.2 s | 16 |

- **Fixed:** the publications list asked the database 129 times for one page, now 12.
- **UTC:** the application now tells MySQL to use UTC. Dates stay the same on a server that already runs in UTC.
- **Search index:** building it again takes about 40 ms for each member or publication, so about 15 minutes for 20,000.
- **Not measured:** many visitors at the same moment on the real server. Do that before the public launch, at a quiet time, because the server is shared.

## Contact messages (defect found in story 8)

- **Defect:** the contact form stored messages, but no staff page showed them. The dashboard only counted them.
- **Admin → Contact messages** (`support.tickets`): open and closed messages, the sender, and "Answer by e-mail", which opens the staff member's own mail app. Closing and reopening are recorded in the audit log.
- **Notice to staff** for each new message, without the sender or the text.
- **Closed messages are deleted after 12 months** (`support:purge`). The privacy page says so. The period is a proposal for the owner and legal review.

## Account deletion and data export, checked (launch hardening story 8)

- **Defects found and fixed.** After a deletion these stayed in the database: the profile itself (it was only hidden), old usernames, contact form messages, finished exports until they expired, position and staff reasons in organization requests, staff notes on verification requests, invitations to the address, and notices to other members that name the person.
- **Migration:** it removes the same leftovers of accounts that were deleted earlier.
- **`DeletionLeavesNothingTest`** fills the tables with a marker, deletes the account and searches every column of the database for it. Encrypted columns cannot be searched, so their rows are checked by hand in the same test file. A new table with member data needs a line there.
- **Audit log:** a username change no longer records the usernames.
- **Export:** now also contains the messages a member sent with the contact form.
- **Side effect:** the username of a deleted account can be chosen again.

## Brand images (owner, 2026-12-26)

- **Built in:** `public/brand/` holds the symbol, its white version, icons, the sharing image and the gold and navy certificate seal. They are listed in `config/platform.php` and used until something is uploaded in Admin → Settings & branding.
- **Header, footer and e-mails** show the symbol with the platform name beside it as normal text.
- **One header for everybody (2026-12-28):** the public places stay when a member signs in; Dashboard, the bell and Me are added on the right. Topic pages and the organization workspace have breadcrumbs.
- **One logo, all versions:** the settings screen makes the white version and the icons in the browser, because PHP on the server cannot draw an SVG. A logo with its own background gets no white version; the screen says so. A new logo replaces all versions of the old one.
- **SVG uploads** are rebuilt from a short list of drawing elements (`SvgCleaner`). Scripts, links and outside files never reach the stored file. Wrapped pictures, live text and style sheets are refused with an explanation. Only brand images may be SVG.
- **The seal** says "The Global Society of Scholars" and "Est. 2026" (the founding year, chosen by the owner) only, so that it does not suggest a degree or accreditation. Its text is part of the drawing: a new tagline needs a new seal and sharing image.
- **Certificate layout:** QR code on the left without a background, a thin line, the details, and the seal on the right. The space around the QR code must stay empty so that it scans.
- **Certificate notice:** members are told about a new certificate only, not when the PDF of the same certificate is made again.

## Certificate design (owner, 2026-12-27)

- Logo and brand name centred at the top, tagline in gold below. Plain navy band 9 mm from the edge of the page (white outside, for home printers), a thick gold line inside it, and a very pale rosette behind the text, drawn from the brand colours (`CertificateArt`), so new colours change them too. This replaced the woven band and corner rosettes of the same day.
- Text uses Source Serif 4, which is stored with the application. The PDF engine only reads that folder.
- Name: 39 pt (text is 12.5 pt), shrinks for long names, then two lines of 26 pt or less, never below 11 pt (`CertificateNameFit`). Tests hold every certificate to one page.
- Plain name only: titles and degrees are left out (`CertificateName::plain`). Printing a verified title is not built, because no verification claim covers a title.
- No details table: the category has its own line in the sentence (medium weight, title case), the ID and issue date are below the sentence, and the verification code (called "Certificate ID" before; same value) under the QR code.
- Signature line: typed name or scanned signature, chosen in Admin → Settings (owner, 2026-12-28). Until one is set, the right side stays empty.
- The standard wording is changed by a migration. Wording that staff changed stays.
- Existing certificates change the next time somebody opens them. Verification code, date and QR code stay the same.
- **Open defect (not new):** names in Chinese, Japanese, Korean, Arabic, Indic and some other scripts cannot be drawn, because the PDF engine has no font for them or cannot shape them. Members with such a name are asked for a Latin version, and that is what is printed. Printing the original needs more fonts and another PDF engine: owner's decision.

## Brand colours (owner, 2026-12-26)

- **Palette:** ink navy, deep sage, soft sage, cream and muted gold. Values and uses are in `DESIGN_TOKENS.md`. Primary, secondary and accent can be changed in Admin → Settings & branding.
- **Gold is never text and not the focus outline**, because its contrast on white is 2.8:1. The outline is navy on light areas and white on the navy bars.
- **Sites that saved their colours before** keep the old ones until someone enters the new ones in Admin. Certificates change when they are rebuilt (`membership:regenerate-certificates`); IDs and dates stay the same.
- **E-mails and the 500/503 pages** use fixed copies of the colours, because they cannot read the settings.

## CI minutes (owner, 2026-12-26)

- **No tests on GitHub.** They took 13 to 21 minutes per run, and they already run locally before each push.
- **Before every pull request, locally:** the full suite on SQLite and on MySQL, including `tests/Concurrency`, plus Larastan, Pint and the build. The pull request states the result.
- **On GitHub, for pull requests and `main`:** the build, code style, static analysis and dependency audit on PHP 8.4, in about a minute. This is the required check "PHP 8.4", and staging deploys only after it passes on `main`.
- **What this gives up:** nothing stops a merge or a deploy when a test fails or was not run. The local MySQL is newer than the server's 8.4, and the local PHP is 8.5.
- **Full tests on GitHub, by hand:** Actions → CI → Run workflow (PHP 8.4 and 8.5, SQLite and MySQL 8.4). Run it before launch, and before larger database changes. One run takes a noticeable part of the monthly allowance once the repository is private.
- **After launch (owner, 2026-12-28):** the private repository has 2,000 free minutes a month. Stay within them, and report the use every month. One merged pull request takes about 4 minutes: its check, the check on `main` and the staging deploy. That allows about 500 a month. From 1,500 minutes on, put small changes together in one pull request.
- **Merging:** GitHub's free plan does not protect `main` in a private repository. Merge only pull requests reported as "Ready to merge: yes".

## Public IDs (2026-12-24, D3/D4 amended)

The MySQL concurrency test passes in CI. This replaces the numbering, `?c=` links and number formats described under Phase 2 below.

- **IDs:** `PublicId` (format, check character) in Shared; `PublicIdGenerator`, `PublicIdAllocator` and the `public_ids` register in Platform. Rules are in PRD 4.3.
- **Lengths changed 2026-12-25 (owner):** person 3-3-3, organization 4-4, credential 4-4-4-4. Person IDs, not organization IDs, now avoid a leading 0 (ROR). `/verify` also recognises ISSNs, which look like 4-4 IDs. Strength table in PRD 4.3.
- **IPv6 gap closed:** lookup, sign-up and sign-in limits count an IPv6 /64 as one visitor (`ClientNetwork`). Failed person and organization lookups have a site-wide cap of 1,000 an hour; certificates are exempt. The Nginx part runs on staging; whether the Cloudflare rule for `/verify` is set up is not confirmed.
- **Certificates:** Rebuild keeps the ID, issue date and category. Replace gives a new ID, and the old one shows "replaced" only. A failed rebuild leaves the old PDF in place.
- **Category:** follows the primary role or organization type, audited as `membership.category_changed`.
- **Fixed:** `membership:backfill` skips unclaimed ROR imports (D6), and issuing to one is refused.
- **Removed:** the `membership.prefix` setting, the number format page, the sequence and format tables. `/api/v1/memberships/verify?number=` is now `/api/v1/verify?id=`.
- **Migration:** existing test records get new IDs. Run `php artisan membership:regenerate-certificates` afterwards. It cannot be reversed.
- **Found by running on MySQL:** two processes drawing the same ID could deadlock, so issuing now retries. The old concurrency worker also exited with success after an error; it now fails.
- **Accepted:** Luhn mod 32 does not catch a swapped neighbouring 0 and Z.

Tests: SQLite 317 passed, 5 skipped (MySQL only). Local MySQL 26.10: 309 passed before the length change, not rerun since. MySQL 8.4 in CI: 324 passed (2026-12-25, with the link fix). Larastan, Pint and build OK.

## Visual polish, part 1 (2026-12-25)

- **Done:** home, `/verify`, error pages (403, 404, 419, 429, 500, 503) and a public `/credits` page. Original SVG artwork plus eight Tabler icons (MIT); see `MEDIA_CREDITS.md`. No video and no new JavaScript library.
- **Accessibility:** `--color-ink-subtle` is slightly darker so that small grey text passes contrast on the light grey background.
- **500 and 503 pages** use no database, settings or built assets, so they work when those are failing. They read the brand name from a small file (PR #13).
- **Part 2, done:** Membership (labelled certificate), How we verify (diagram), About (Pexels photo by Ahmet Polat), Join, Register an organization, and member empty states.
- **Next:** design system story: an app shell for the member area, wireframes approved before any code.

## Staging is live (2026-12-25)

- **https://staging.isage.org** runs in containers on the VM shared with ioro.org. All 43 isolation checks pass, and IORO's files are unchanged.
- **Public for now:** Cloudflare Access is off by the owner's choice. Sign-ups are closed with the new `registration.open` setting, and test accounts come only from the seed command (story 2).
- **Automatic deploys are on:** merge to `main`, CI passes, staging updates.
- **Space:** 15 GB on the VM's boot disk, chosen by the owner for staging instead of the planned 50 GB volume.
- **Fixed after going live:** new certificates and queued emails kept the old brand until the worker restarted (PR #8).
- **Every deploy** backs up the database first (last 7) and keeps only the last 5 releases.
- **Before launch:** Cloudflare Access on staging.isage.org, iSage's own volume, a weekly encrypted copy with a tested restore (off-server backups follow after launch), real email with SPF, DKIM and DMARC, live Turnstile keys, the Cloudflare rule for `/verify`, and an age limit on the internal web server's log (30-day promise on the privacy page).

## Affiliation and lookups approved (2026-12-25)

Rules are in PRD 3.4, 4.1, 5.1, 6.3, 6.5 and 14.2, and `INTEGRATION_SPECIFICATION.md` section 3.

- **Work email** will also work for institutions that have not joined, using ROR, representative or staff-approved domains. The badge says "Email at <domain> confirmed", never a role.
- **ROR** is a local copy, synced monthly from Zenodo. Claimed organizations accept updates themselves.
- **Journals:** ISSN check offline, then Crossref and OpenAlex. **Companies:** GLEIF, ROR or free text.
- **People** store country and city only. The region field goes.
- **IP addresses:** 30 days in web server logs, 90 days as keyed hashes in the app.
- **Built (2026-12-25):** badge wording (PR #11), region field removed and country pre-fill (PR #12), IP hashes deleted after 90 days (PR #10).
- **App shell wireframes** are in `docs/design/wireframes/`. Confirmed by the owner on 2026-12-25.

## Plan re-review and approvals (2026-12-25)

- **Vidwan lessons** from the platform plan are mapped to phases in PRD Part 20.
- **Linked identifiers approved** (PRD 6.5), to be built at the start of Phase 3. One table replaces the planned `external_identities` and `organization_identifiers`, and the existing `profile_links`.
- **Gender** is not collected.
- **Visual polish** is next, starting with a page-by-page list for approval (PRD Part 19).
- **Analytics:** Google Analytics is out; third-party badges load only on click.
- **Packages:** 66 security advisories in 15 PHP packages fixed by updating within the existing ranges.
- **Dead links:** menu links to pages that are not built yet are hidden until their route exists (PR #2).
- **CI:** runs on every pull request, on pushes to `main` and on demand. First results (2026-12-25, PHP 8.4 and 8.5) for the public-ID code: SQLite 319 passed; MySQL 8.4 324 passed, including the concurrency tests; dependency audit clean.
- **Merge history:** #1–#3 were merged before CI ran; main was fixed by PR #4.
- **Old numbering race bug:** the sequential number allocator lost sign-ups under parallel load on MySQL 8.4. In CI only 62 to 77 of 120 members got a number. Fixed by the new random IDs, which retry after a deadlock.

## Decisions and additions (2026-12-24)

- **Brand:** iSage, isage.org. To be entered in admin; `config/platform.php` keeps its placeholders.
- **D11 amended:** same Oracle VM as ioro.org, fully isolated. See "Staging is live" above.
- **Repository:** `github.com/ambesys/isage`. Public until launch day, then private on GitHub's free plan (owner, 2026-12-28; no GitHub Pro for now).
- **Platform plan review:** the owner approved all 17 recommendations. The resulting rules are in PRD 2.2, 2.4, 4.3, 5.1, 11.5 and Part 20. Unchanged:
  - URLs: `/profile/{username}`, `/researchers` and `/educators`. `/verify` stays separate from profiles (D4).
  - The OpenAlex subject taxonomy (D9).
  - Membership is issued once email is verified; a complete profile is encouraged, not required.
  - Work-email and representative confirmations expire after 12 months.
  - No degree certificates. A reviewed degree gets a badge only.
- **Authorship:** staff review is the fallback while ORCID is off (D8). Names alone never confirm authorship. Phase 3 must allow for this review workload.
- **Admin, done:** footer text and social links. Favicon and share image uploads already existed.
- **Admin, before launch:** editable pages, email templates, feature switches, announcements banner, directory visibility switches, formal-name setting, secrets status (PRD 11.5).
- **Admin, later:** badge catalogue (Phase 6); levels and nominations, awards and spotlights, partners and sponsors (Phase 7).
- **Launch blocker added 2026-12-26:** the About and Membership pages show named leadership, criteria for every level that exists, "free, no fees", and a source for every claim.
- **Operating entity (2026-12-28, owner's decision, replaces the one of the same day):** no company is named yet. A new entity will be added later. Its name, address and governing law are entered in Admin → Settings → Policy, never in the code. Until then the policies say that it is not named yet. The site launches publicly without a soft launch; naming the entity follows soon after, with high priority.
- **Visit statistics (2026-12-28):** Google Tag Manager after consent, built. See PRD, "Visit statistics". The conflict of interest page has a public decision record, which staff edit in Admin → Pages.
- **Trust pages (2026-12-28):** the Leadership page gives roles and a contact address, no names. The conflict of interest page (version 1.0) takes the founder's other businesses from the setting `policy.founder_businesses`; the value for iSage is "IORO Publications". Certificates without an entered signatory carry "… Membership Office" and "Issuing office".
- **Launch blockers:** publish a conflict-of-interest policy that discloses the owner's link to IORO; SPF, DKIM and DMARC for @isage.org before any mail is sent.
- **Launch hardening:** Set iSage branding in admin before the first real certificate is issued.
- **Scope:** Peer Review Recognition added to Phase 6. Senior Members, Fellows, awards, chapters, courses, Open Badges and an optional supporter tier added to Phases 6–7.
- **Tests:** 292 passed (1,439 assertions). Larastan, Pint and the build are OK. The MySQL suite and a full browser review have not been run.

### Backlog

- **Backblaze backups with hourly copies** (moved here 2026-12-28): a second provider, and at most an hour of lost changes instead of a day.
- **Production settings to enter and check before launch:** formal name "International Society of Academics for Global Engagement" and public contact contact@isage.org. Both are printed on certificates and membership cards.
- **Name lock (built 2026-12-27):** a name is chosen at sign-up and then changes only when staff approve it (PRD, certificate design rules). Later: let the member add a document to the request; until then staff judge by the reason and by what is already verified.
- **Checked entries and organization names** (2026-12-28, from the repeated security review): a badge covers what was checked. Editing a checked affiliation, position, degree or certification ends its badge, with a notice to the member. A new description or an end date does not. While a check is open, the entry cannot be edited. Representatives can no longer change the official name, type or country of their organization: staff do this under Admin → Organizations → Edit, with an audit entry and a notice to the representatives.
- **E-mail address change built** (2026-12-28): `ChangeEmail` action; Notifications sends the links, Verification ends and restores badges, Profiles ends ORCID sign-in, Leads links both addresses. A new password now also signs out every other device, which did not happen before.
- **Member area:** audit and proposed structure in `docs/design/MEMBER_AREA_UX.md` (2026-12-27). Approved 2026-12-28, to be built before launch in five steps. **Step 1 built:** one top bar, Me menu and phone bar for the whole site (`Navigation` service). **Step 2 built:** Edit profile as six tabs (Basics, Affiliations, Linked IDs, Publications, Visibility, Verification), each with its own address; old addresses redirect (`MovedPageController`). **Step 3 built:** Settings as four tabs (Account, Privacy, Notifications, Your data). **Step 4 built:** one organization as six tabs (Overview, Edit page, Affiliation requests, Representatives, ROR updates, Settings). Other modules add their part through `WorkspacePart`, tagged `organization-workspace`. **Step 5 built:** the same tabs, progress bar, icons and small motions on every member page (off for people who ask for less motion), and the membership panel (`MemberPass`) on Home and the membership page.
- After launch (PRD, "Backlog: newsletter, governance and growth"): newsletter, governance ladder, bulk actions for more staff lists, invitations, ambassadors, mentorship, webinars and a yearly report.
- After launch: rules for any recognition list or metrics-based award (PRD, "Recognition lists and metrics-based awards"). None is planned.
- Phase 7: small research and conference grants and named prizes, partner benefits, guides and online talks (PRD, Phase 6–7 additions). No journal of our own.
- Models to study before designing the levels: IEEE (member, senior member and fellow, with published requirements), Sigma Xi (nomination and chapters), Advance HE (teaching recognition).
- Sign-in code by email, as an option for members.
- Institutional login through eduGAIN or InAcademia.
- ORCID trusted affiliations, after ORCID membership (D8).
- Address autocomplete for organizations (Geoapify; recheck its terms first).
- Data-centre and VPN sign-up flagging with IPinfo Lite. Build only if abuse appears.
- LinkedIn sign-in.
- Co-author network graph, opened on request.
- Brochures.
- Admin media library for hero images and banners, with a required licence field.
- After launch (PRD, "Backlog: map, tools, card and badge"): members by country, free tools, browsing by subject with icons, and a badge for other websites. The membership card is built (2026-12-27): made new from current data each time, never stored, and only while the membership is active.

---

## Phase 2: Membership & verification (2026-11-28)

Branch `phase-2-membership-verification` (from `phase-1-core-platform`, commit 538efcd). Committed as b6ff8a5.

### Implemented
**New modules:** Notifications, Membership, Verification. Provider order: Platform → Identity → Notifications → Organizations → Profiles → Membership → Verification → Admin.

Dependency rules (`tests/Arch/ArchitectureTest.php`):

| Module | May use |
|---|---|
| Notifications | Shared, Platform, Identity |
| Organizations | Shared, Platform, Identity, Notifications |
| Profiles | + Organizations |
| Membership | Shared, Platform, Identity, Notifications, Organizations |
| Verification | Shared, Platform, Identity, Notifications, Organizations, Profiles |
| Admin | all |

How modules talk without breaking these rules:
- Identity fires events (`IndividualRegistered`, `Verified`, `AccountStatusChanged`, `PasswordChanged`, `DataRequestUpdated`), and Membership and Notifications listen.
- Organizations fires `OrganizationClaimSubmitted` and `OrganizationApproved`.
- Profiles defines a `ClaimBadges` contract (no-op default), and Verification binds the real one.
- Shared defines `PersonalDataContributor`. Each module tags its own implementation `personal-data` for export and anonymisation.

- **Notifications**
  - `BrandedNotification` / `PlatformNotice`: queued, sent after commit, branded from the DB when sent.
  - Channels are mail plus in-app (`notifications` table), chosen per member in `notification_preferences`.
  - 11 notification types. Security, account-status, data-request and invitation messages cannot be switched off.
  - In-app centre at `/app/notifications`, with an unread badge in the menu. Only same-site links are followed.
  - Welcome message on e-mail verification.
  - Security alerts: new browser (known-device cookie), password changed or reset, 2FA on or off.
  - Data-request messages: export ready, deletion scheduled, cancelled, completed.
- **Membership**
  - Types (D3): RS/ED/PR/ST/AP map from `role_group`. UN/CO/SC/RI/SO/JR/PB/OR map from `organization_types.membership_code`.
  - The category is frozen at issuance.
  - Versioned number formats: the prefix comes from the `membership.prefix` setting. Changing it, or saving a new pattern, creates a new version. Issued numbers never change.
  - Allocator: `INSERT IGNORE` then `SELECT … FOR UPDATE` on `membership_number_sequences`, inside the issuing transaction. It refuses to run outside a transaction, skips forward if a number already exists, and is backed by a UNIQUE index. MySQL also has a CHECK for exactly one holder.
  - Lifecycle through `ChangeMembershipStatus`: pending → active → suspended / revoked / expired / closed. Transitions are validated, staff need a reason, and each change writes append-only history and an audit row and notifies the member.
  - Revoking or closing a membership revokes its certificates.
  - A pending membership is created at registration and issued on e-mail verification. Organization memberships are issued on claim approval.
  - Suspending or restoring an account syncs the membership. A restore only undoes a suspension caused by the account.
  - `membership:backfill` covers members verified before Phase 2.
- **Certificates**
  - Admin-editable templates. Edits are versioned, and members whose certificate used an older version are offered a new one.
  - The disclaimer is mandatory (at least 80 characters and must name the brand). The body text may not say certified, accredited, qualified, licensed or endorsed. Only known placeholders are allowed.
  - Queued DomPDF job (3 tries, 30/120/600 s backoff) with an SVG QR code linking to `/verify/{number}?c={certificate_ulid}`.
  - Stored on the private disk with a SHA-256 hash. The previous certificate becomes "superseded".
  - Download only through an owner check. Optional signed 7-day share link.
  - Members can regenerate 3 times per 30 days (setting). `membership:regenerate-certificates` is for brand changes.
  - Latin-script fallback (your decision 1): names in scripts DomPDF cannot shape wait for an optional Latin-script name, and `/verify` always shows the real name. Font subsetting keeps PDFs at about 28 kB.
- **/verify**
  - `/verify` form and `/verify/{number}` page apply D4: the name is shown only if the member opted in, or if `?c=` matches one of this membership's certificates. Organization names are always shown; closed memberships never show a name.
  - "Not found" uses the same page and status code.
  - Rate-limited to 30/min and 300/day per IP.
  - Lookups are logged with HMACs only and pruned after 90 days.
  - `noindex` header and meta by default (`seo.index_verify_pages`).
  - `GET /api/v1/memberships/verify` returns the same filtered payload.
- **Verification**
  - Claim-specific requests, claims, evidence, reviews, events (append-only) and reason codes (12 seeded, admin-editable).
  - Evidence: PDF, JPEG or PNG, 10 MB, type sniffed from content. Images are re-encoded with GD. PDFs with active content (JavaScript, launch actions, embedded files, forms, including hex-escaped names) are refused.
  - Evidence is encrypted with `Crypt` before it reaches the disk, and file names are encrypted too.
  - Staff open evidence through a 5-minute signed URL bound to the reviewer. Every view is logged as `evidence_viewed`, and images are watermarked.
  - Evidence is purged 90 days after the decision (`PurgeVerificationEvidence`, daily). Members can withdraw and delete their documents immediately.
  - Automatic paths:
    - **Work e-mail:** a 6-digit code (HMAC stored, 30 minutes, 5 attempts) sent to an address on a verified domain of a verified organization. Freemail and disposable domains are blocked (47 seeded). Only the domain is stored. Approval expires after 12 months.
    - **Representative confirmation:** the organization's owner or admin confirms. They never see evidence. A decline sends the claim to staff and asks the member for documents.
    - **ORCID:** claim type exists but stays disabled (D8).
  - Admin queue (filters, age, overdue SLA) and review screen:
    - Actions: approve (scope note required, optional expiry), reject (reason code plus optional message), request info, revoke, escalate, assign.
    - Internal notes are kept apart from member-visible reasons.
    - Conflict-of-interest guard: own request, own subject, or an organization the reviewer represents.
  - Permission split: organization staff decide organization requests only. New permissions `verification.decide_individual` and `verification.view_queue_all`.
  - Profile badges are per claim and shown next to that item only (for example "Degree reviewed by {brand} staff · Nov 2026"). Other items are marked "Self-reported", and the header shows the highest level reached. There is never a generic "verified" tick.
  - Daily `verification:maintain`: expire claims, warn 30 days ahead, withdraw requests with no response after 30 days, purge evidence.
  - **Organization claims:** every proposal opens a request with `org_existence` and `org_representative_authority` claims.
    - A matching work-e-mail domain is noted as evidence.
    - The claimant can confirm a website-domain address with a code; this adds evidence but never approves automatically.
    - Approval publishes the organization, marks it verified, verifies its domains (method `email` or `admin`) and issues its membership.
    - The Phase 1 org-claims screen was folded into `/admin/verification`.
- **Phase 1 leftovers**
  - **Invitations replace direct add:** the e-mail is encrypted, only an HMAC of it and a hash of the token are stored, and invitations last 14 days and are single-use. Only the member signed in with that verified address can see one (otherwise 404). People without an account get the e-mail. Invitations can be declined or withdrawn, and existing owners are notified when someone accepts.
  - **Data export:** queued ZIP with a README, one JSON file per module, certificate PDFs and profile photo. Signed 7-day link that needs the owner signed in. One per day, also available to restricted accounts. Expired files are removed hourly.
  - **Account deletion:** password plus confirmation; 14-day cooling-off during which the account is read-only and can cancel. Then every module anonymises its own data:
    - profile and items deleted
    - evidence purged
    - representative roles removed
    - notifications deleted
    - user renamed "Former member" with an `@deleted.invalid` address and random password
    - membership closed with its number kept; certificates revoked and their PDFs deleted
    - a confirmation is sent to the original address
    - staff accounts are refused

### Database changes
New tables:
- Notifications: `notifications`, `notification_preferences`
- Membership: `membership_types`, `membership_number_formats`, `membership_number_sequences`, `memberships`, `membership_status_history`, `certificate_templates`, `membership_certificates`, `certificate_verifications`
- Verification: `verification_requests`, `verification_claims`, `verification_evidence`, `verification_reviews`, `verification_events`, `verification_reason_codes`, `verification_email_codes`, `email_domain_blocklist`
- Organizations: `organization_invitations`
- Identity: `data_export_requests`, `account_deletion_requests`

Altered: `users.anonymized_at`; on MySQL, a foreign key from `organization_claims.verification_request_id` and the `memberships_one_holder` CHECK.

New disk: `private_documents` (`storage/app/private_documents`, never served).

New settings:
- `membership.certificate_regenerations_per_30_days`
- `verification.evidence_retention_days`, `verification.work_email_valid_months`, `verification.more_info_timeout_days`
- `privacy.deletion_cooling_off_days`, `privacy.export_link_days`
- `seo.index_verify_pages`

**Deviations from DATABASE_DESIGN.md (intentional):**
- Added `membership_types.role_group`, plus `memberships.certificate_name_latin` and `public_name_on_verify`. The verify-name preference lives in Membership, not Identity.
- Added `membership_certificates.template_version`.
- Added `verification_claims.method`, `decided_at` and `expiry_warned_at`. `level` is a string so `O` works.
- Added `verification_requests.statement` and `more_info_requested_at`.
- Added `verification_email_codes` for the work-e-mail path.
- `organization_invitations` is new (not in the design).

### Routes
- **Public:** `GET /verify`, `GET /verify/{number}`, `GET /certificates/{certificate}/shared` (signed), `GET /api/v1/memberships/verify`.
- **Member (`/app`):**
  - `membership`; `membership/{membership}` (PUT), `…/regenerate`; `membership/certificates/{certificate}/download`, `…/share`; `org/{organization}/membership`
  - `verification` (index, new, store, `work-email`, `organization-confirmation`, `{verification}`, `…/evidence`, `…/work-email`, `…/withdraw`); `verification/claims/{claim}/code`
  - `org/{organization}/affiliations` (+ confirm / decline)
  - `org/{organization}/invitations/{invitation}` (DELETE); `invitations/{token}` (+ accept / decline)
  - `notifications` (+ read, read-all); `settings/notifications`
  - `settings/data` (+ export, signed download, delete, delete/cancel)
- **Admin:**
  - `memberships`, `memberships/{membership}` (+ status, certificate), `certificates/{certificate}/revoke`
  - `membership-formats`, `certificate-templates` (+ update, activate, preview)
  - `verification` (queue, `{verification}`, assign, approve, reject, request-info, escalate), `verification/claims/{claim}/revoke`, `verification/evidence/{evidence}` (+ signed `stream`), `verification/reason-codes`
- **Removed:** `admin/organization-claims/{claim}/approve|reject` (now in the verification queue).
- **Scheduler:** `accounts:process-data-requests` (hourly), `verification:maintain` (daily 03:15), membership lookup-log prune (daily).

### Tests executed (2026-11-28, PHP 8.5.13, SQLite in-memory)
```
composer check
  Pint      passed
  Larastan  level 6, 0 errors
  Pest      284 passed (1419 assertions), 0 failed
composer audit / npm audit   no vulnerabilities
npm run build                OK
```
New coverage, by module:
- Notifications (9): DB brand in e-mails, required types, preference matrix, cross-account reads, external-URL refusal, alerts for password and unknown browser.
- Membership (49):
  - D3 mapping; global sequence; prefix versioning; uniqueness at DB level; pattern validation
  - lifecycle matrix; append-only history; account-suspension sync; organization issuance; backfill
  - real PDF generation; supersede and revoke; Latin-name gate; owner-only download; signed share link expiry; regeneration limit
  - D4 name rules; foreign-certificate probing; replaced and revoked notices; identical "not found"; rate limit; HMAC-only log; API payload; slash-format numbers
- Verification (37):
  - encryption at rest; 5 upload attacks; image payload stripping; ownership; duplicates
  - approve / reject / request-info / response and SLA reset; auto-withdraw; 90-day purge; withdraw and purge now
  - signed evidence URL (reviewer-bound, expiry, logged); evidence access by role; conflict of interest; revoke; expiry and warning
  - organization-staff scope; work-e-mail path (domain rules, attempts, address never stored); representative confirmation (role matrix, decline)
  - organization claims end to end (verified, domain method, membership issued, rejection)
  - no generic "verified" tick
- Organizations (+6 invitations): accept-only grant, people without an account, address binding (404), expiry, decline, withdraw, hashed token, role ceiling.
- Identity (+6 data requests): ZIP contents, signed link, daily limit, suspended access, cooling-off, cancel, full anonymisation, reserved number, final e-mail, staff refusal.
- Admin: membership lifecycle, format and template rules, preview, plus 14 new pages in the smoke test.

Bugs found while testing and fixed:
- The full suite exceeded PHP's 128 MB default once DomPDF was in use (raised to 512M in the test configs).
- Older tests wrote certificate PDFs to the real disk (the private disk is now faked globally).
- QR URLs encoded `/` as `%2F` for slash-format numbers, which many web servers reject (raw number used now).

**Not executed:**
- MySQL 8.4 suite, including `tests/Concurrency`: CI only (local MySQL is 9.3 and stopped).
- Real e-mail delivery (`MAIL_MAILER=log`).
- Browser review of the new screens.

The certificate PDF was rendered and inspected visually once, and its QR code decoded to the correct URL.

### Security considerations
- Evidence: encrypted at rest with the app key, never public, 5-minute reviewer-bound signed URLs, every view logged, watermark on images, purged after 90 days, never shown to organization representatives.
- **`APP_KEY` rotation:** keep the old key in `APP_PREVIOUS_KEYS`, or evidence and encrypted columns become unreadable.
- `/verify`: D4 privacy, no oracle differences between found and not found, rate-limited, noindex, HMAC-only logs.
- Codes and tokens: stored only as HMAC or SHA-256. The code e-mail is sent synchronously so the code never sits in the jobs table. Only e-mail domains are stored.
- Decisions: conflict-of-interest guard, organization-staff scope, a mandatory scope note on approval, internal notes stored encrypted and never shown to members, every decision audited.
- Certificates: wording rule and mandatory disclaimer enforced in code; the PDF engine runs with remote resources and PHP disabled.
- Deletion: staff accounts refused; membership numbers never reused.

### Known limitations
- Uploaded PDFs are checked for active content, including inside compressed object streams (`PdfCheck`). Files that are locked or cannot be read are refused. It is not a full PDF parser, so the virus scanner is the second check. Reviewers open PDFs in the browser's own viewer (`nosniff`, no-referrer).
- **Virus scanner (launch blocker):** the code is ready but off until `CLAMAV_ADDRESS` is set. Once on, files the scanner cannot check wait and staff cannot open them; `verification:scan-evidence` retries every ten minutes and also scans older files.
- PDF evidence carries an on-screen watermark overlay only; images are watermarked in the file itself.
- Representative confirmation and work-e-mail approvals expire after 12 months; nothing reminds the organization to reconfirm (the member gets the 30-day warning).
- Organization suspension does not yet suspend the organization's membership (no event exists for it).
- Account deletion does not yet reserve the old username (a later member could take it); there is no user-generated content to reassign yet.
- An organization whose only owner deletes their account is left without an owner; staff must assign one.
- Claiming an existing (unclaimed, imported) organization arrives with ROR imports in Phase 3.
- The ORCID path is a disabled placeholder (D8).

### Next steps (Phase 3: scholarly identity)
ORCID framework (still off by default), publications, the Crossref/ROR/OpenAlex/DataCite adapters, and the subject taxonomy.

---

## Phase 1: Core platform (2026-11-28)

### Implemented
**Modules added:** Identity, Organizations, Profiles, Admin (plus Platform additions). Dependency rules are enforced by tests (`tests/Arch/ArchitectureTest.php`).

- **Platform**
  - `audit_logs`: append-only; IDs and diffs only.
  - `media` + `ImageUploader`: re-encodes images to WebP, strips EXIF, uses random names.
  - `slug_history`: drives 301 redirects; old slugs are never reassigned.
  - `support_tickets` (contact form; e-mail encrypted).
  - `BotProtection`: honeypot + Cloudflare Turnstile when keys are set.
  - Reserved usernames.
  - Policy and info pages: about, membership, verification policy, privacy*, terms*, community guidelines* (*marked as drafts pending legal review).
  - `/join` and `/join/organization`.
  - Homepage statistics shown only above an admin threshold.
- **Identity**
  - Users reshaped per DATABASE_DESIGN §1. The User model lives at `Modules\Identity\Models\User`.
  - The 28 academic roles (multi-role with a primary role); consent log; preferences.
  - Fortify back end with our own Blade screens: login, register, verify e-mail, forgot/reset password, 2FA challenge, password confirm.
  - Staff roles and the permission matrix (10 roles, 33 permissions; Super Administrator via `Gate::before`).
  - `EnsureAccountActive` (suspended accounts are read-only).
  - `EnsureStaff` (admin needs permission, an active account and **confirmed 2FA**; hidden as 404 otherwise).
  - `staff:grant` command; registration throttle; security and privacy settings.
- **Organizations**
  - 18 types (Schema.org type, Phase 2 membership code, type-specific sections).
  - Proposal flow: stays private, the proposer has no control until approval.
  - Staff approve/reject with a reason; staff can't review their own claims.
  - Owner/admin/editor/viewer representatives (role-ceiling rules; the last owner is protected).
  - Workspace: details, logo, departments, representatives.
  - Public `/organization/{slug}` page with slug-history redirects.
  - Organization lookup (public organizations only).
- **Profiles**
  - All PRD 3.4 sections, driven by one schema (`ProfileSections`): affiliations, experience (employment/teaching/research/supervision/editorial/reviewing/consulting), qualifications, certifications, awards, memberships, external links, contact.
  - One generic, ownership-scoped editor.
  - **Visibility engine** (`ProfileVisibility`): whole-profile + per-section public/members/connections/private. Connections-only acts as private until Phase 5a (`ConnectionChecker`).
  - Hidden profiles return 404, not 403.
  - Preview as visitor/member/connection.
  - Username change (2 per year, 301 from the old address).
  - Research interests as shared normalised terms; photo upload; completeness checklist.
  - Public `/profile/{username}` is server-rendered: `noindex` unless the member opts in; account e-mail never shown; contact private by default.
- **Admin (Inertia)**
  - Dashboard with live counts.
  - Members: search, detail, suspend/restore with a mandatory reason, staff roles (needs `staff.manage`).
  - Organization claims queue.
  - Settings & branding: every DB setting, brand images; brand settings need `settings.brand`.
  - Audit log viewer.
  - The menu is built from permissions; every route is permission-gated.
- **Member area (Inertia)**: dashboard, profile editor, section editors, security (2FA + password), privacy, organizations, organization workspace. Pages are code-split (2–3 kB each).

### Database changes
New tables:
- Platform: `audit_logs`, `media`, `slug_history`, `support_tickets`
- Identity: `academic_roles`, `user_academic_roles`, `user_consents`, `user_preferences`, Spatie permission tables
- Organizations: `organization_types`, `organizations`, `organization_domains`, `organization_members`, `organization_claims`, `organization_departments`
- Profiles: `individual_profiles`, `profile_section_visibility`, `organization_affiliations`, `professional_experiences`, `academic_qualifications`, `professional_certifications`, `awards`, `professional_memberships`, `profile_links`, `profile_contacts`, `research_interests`, `profile_research_interests`

`users` reshaped; `brand_assets.media_id` added.

**Deviations from DATABASE_DESIGN.md (intentional):**
- `organization_affiliations` lives in **Profiles** (owned by the member). The dependency rule is therefore **Profiles → Organizations**, and Organizations doesn't depend on Profiles.
- `academic_specializations` is not a separate table yet; research interests cover it. Subject taxonomy (`subject_areas`, OpenAlex seed) is deferred to Phase 3.
- Countries and languages come from `symfony/intl` (ISO data) instead of reference tables.
- Reserved slugs are in `config/platform.php` instead of a table.
- Per-item visibility was replaced by per-section visibility (meets PRD 3.4; simpler to reason about).
- `name_variants`, `external_identities` (now `linked_identifiers`) and `user_sessions` are deferred to Phase 3 (ORCID / author matching).

### Routes
- **Public:** `/`, `/about`, `/membership`, `/verification-policy`, `/privacy`, `/terms`, `/community-guidelines`, `/contact` (GET/POST), `/join`, `/join/organization`, `/profile/{username}`, `/organization/{slug}`, Fortify auth routes.
- **Member (`/app`, auth + verified + active):** dashboard, `profile/*` (basics, username, roles, interests, visibility, photo, preview, `{section}` CRUD), `settings/{security,password,privacy}`, `organizations` (index, propose, store), `org/{ulid}/*` (workspace), `lookup/organizations`.
- **Admin (`/admin`, staff + 2FA + permission):** dashboard, members, member status, staff roles, organizations + claim approve/reject, settings + brand assets, audit.

### Tests executed (2026-11-28, PHP 8.5.13, SQLite in-memory)
```
Pest      149 passed (617 assertions), 0 failed
Larastan  level 6, 0 errors (module migrations now analysed)
Pint      passed
composer audit / npm audit   no vulnerabilities
```
Coverage includes:
- registration (multi-role, consents, profile, honeypot, throttle, validation matrix)
- suspended read-only mode; staff 2FA gate; 404 for non-staff
- the visibility matrix (4 levels × guest/member/owner); 404 for hidden profiles
- no e-mail or private contact in HTML; preview-as; username redirect and anti-hijack
- cross-account item access (404); pending organizations never linkable
- upload attacks (PHP-as-JPG, SVG with script, PDF, oversize)
- organization proposal → approval/rejection; self-review blocked; role matrix for workspace edits; representative rules
- admin permission boundaries (e-mail visibility, staff management, brand vs general settings, audit)
- WCAG colour validation; encrypted contact tickets; homepage statistics threshold
- a smoke test that opens every member and admin page

Bugs found by the tests and fixed during the phase:
- Registration throttle never ran in real requests: the HTTP kernel resets middleware groups at request time. It's now attached via `fortify.middleware`.
- Validation ran before authorization on organization edits (outsiders saw validation errors instead of 403). Authorization now happens in the form request.

**Not executed:** MySQL 8.4 suite (runs in CI); live Turnstile; real e-mail delivery (local `MAIL_MAILER=log`); visual browser review (pages were checked through HTTP, not by eye).

### Security considerations
- Staff: 2FA mandatory, admin hidden (404), every admin write audited, no self-suspension or self-review, Super Administrator protected from lesser roles.
- Privacy: account e-mail is hidden on the model (`$hidden`); contact values and ticket e-mails are encrypted; IPs stored only as HMAC hashes; date of birth not stored.
- Uploads: GD re-encode to WebP (EXIF/payload stripped), MIME + extension + dimensions validated, random file names; SVG refused.
- Abuse: registration 5/hour/IP; contact 3/hour; organization proposals 10/hour and at most 3 open; honeypot on public forms.

### Known limitations
- No outgoing e-mail beyond Fortify's verification and reset messages. Notifications (claim approved, etc.) come in Phase 2.
- Organization verification is staff approval only. Evidence upload and domain checks are Phase 2.
- Representatives are added directly (must be verified members) without an accept step. Invitations with consent are planned for Phase 2.
- Directories and search links in the navigation still 404 (Phase 4). The organization "people" list is Phase 4.
- Data export and account deletion requests: handled via the contact form until the self-service flow (planned for Phase 2).
- `HomeController` (Platform) counts rows in other modules' tables via the query builder. Acceptable for now; it moves to the Reporting module later.

### Next steps (Phase 2: membership & verification)
Membership types, number formats and a concurrency-safe allocator; lifecycle and history; certificates (DomPDF + QR) and `/verify`; claim-specific verification (requests, claims, private evidence, review screen, reason codes, auto paths); organization claims with evidence; e-mail notifications; data export and deletion requests.

---

## Phase 0: Foundation (2026-11-27)

### Implemented
- Independent repo `academic-network` (separate from any publisher workspace), Laravel **13.44.1** on PHP **8.4**. `composer.json` requires `php ^8.4`.
- Packages: Inertia v3.8 (server) / `@inertiajs/vue3` v3.11, Vue 3.5, Tailwind v4, Vite 8, Fortify 1.44, spatie/laravel-permission 8.5, Pest 4.7 (+ arch, laravel plugins), Larastan 3.15.
- **Modular monolith skeleton:** `modules/` (PSR-4 `Modules\`), `config/modules.php` registry, `Modules\Shared\ModuleServiceProvider` base (auto-loads `Database/Migrations`, `routes/{web,app,admin}.php`, views).
- **Platform module (DB-driven branding):**
  - `platform_settings` + `brand_assets` tables
  - `Settings` service: typed, validated, cached, event on change
  - `settings()` / `brand()` helpers
  - placeholder definitions in `config/platform.php` (the only place they may appear)
  - idempotent `PlatformSettingsSeeder`
  - DB-driven mail sender (`ApplyBrandedSender`)
  - runtime brand colours with WCAG contrast validation
  - monogram logo fallback
- **Rendering split (D1):** public pages are Blade SSR and load only `public.js` (0.25 kB). Member and admin pages are Inertia + Vue (`app.js`). Inertia SSR is disabled (`INERTIA_SSR_ENABLED=false`).
- **Public shell:** header with grouped navigation (keyboard and mobile friendly, no JS required), footer with the membership disclaimer, and a homepage with real content only: no stats, no featured members, no testimonials.
- **Indexing safety:** every page is `noindex` unless the environment is production **and** `seo.allow_indexing` is on (default off).
- **Quality gates:** Pest arch rules (module boundaries, php and security presets), brand and independence source scan, Larastan level 6, Pint, CI workflow (SQLite + MySQL 8.4 suites, audits).
- **Docs:** the 12 PRD documents plus `NAVIGATION_AND_PERMISSIONS.md`, `MEMBERSHIP_AND_VERIFICATION_WORKFLOWS.md`, `DESIGN_TOKENS.md`, `reference/` competitor notes.

### Database changes
- `platform_settings` (key UQ, group IX, type, value, is_public, updated_by FK→users)
- `brand_assets` (kind UQ, disk, path, mime, alt_text, updated_by FK→users)
- Laravel defaults kept for now: `users`, `password_reset_tokens`, `sessions`, `cache`, `jobs`. `users` will be reshaped in Phase 1 to match DATABASE_DESIGN §1.

### Routes
| Route | Purpose |
|---|---|
| `GET /` | Homepage (Blade) |
| `GET /app/ui-kit` | **local/testing only**: Inertia + branding smoke page |
| `GET /up` | Health check |
| Fortify routes (`/login`, `/register`, …) | Registered by the package, **not yet configured**: they get views and flows in Phase 1 |

### Tests executed (2026-11-27, PHP 8.4.10, SQLite in-memory)
```
composer check →
  pint --test                 passed
  phpstan (level 6)           0 errors
  pest                        35 passed (81 assertions)
composer audit                no advisories
npm audit                     0 vulnerabilities
```
Guard tests were checked against deliberate violations: a planted brand string and a forbidden `Shared → Platform` dependency both made the suite fail, as expected.

**Not yet executed:** the MySQL 8.4 suite (`phpunit.mysql.xml`). It runs in CI. Locally it needs a MySQL 8.4 instance and credentials the owner sets in `.env`.

### Security considerations
- No secrets in the repo. `.env.example` has placeholders only, and placeholder e-mails use the undeliverable `.invalid` TLD.
- Brand colours are validated before being injected into a `<style>` tag (blocks CSS injection; tested).
- Only settings flagged `public` reach the browser (tested for HTML and Inertia props).

### Known limitations / deviations from the design
- `brand_assets` stores `disk` + `path` directly. The shared `media` table (DATABASE_DESIGN §5) arrives in Phase 1 with uploads, and `brand_assets` will reference it then.
- Navigation links to directories and pages that don't exist yet (they 404). Each one is built in its phase.
- The `HasPublicUlid` trait was removed until the first model needs it (Phase 1).
- There is no admin UI for branding yet. Settings can be changed via `settings()->set([...])` in tinker until Phase 1 delivers Admin → Settings.
- Audit logging of setting changes is pending. `SettingsUpdated` carries the before/after diff, and the Phase 1 audit module will consume it.

### Environment change (2026-11-27, owner decision)
- The Mac-wide PHP is now **8.5.13** (`php@8.5`, linked). The PHP-FPM service moved to 8.5. `php@8.2` is kept for the IORO workspace, which will be upgraded separately.
- Side effect handled: installing 8.5 upgraded the shared `net-snmp` library, which broke the old Homebrew `php` 8.4.10 install. That install was removed (its config remains in `/opt/homebrew/etc/php/8.4`).
- The project's `.envrc` PHP pin was removed. CI now tests PHP **8.4 and 8.5**. `config.platform.php = 8.4.10` keeps dependency resolution compatible with the production target.
- Re-verified on PHP 8.5.13: Pint passed, Larastan 0 errors, Pest 35/35 passed, migrations run with no deprecation notices.
- Open item: global Composer is 2.8.6 at `/usr/local/bin` (root-owned) and prints PHP 8.5 deprecation notices. Fix with `sudo composer self-update` (owner action).

### Next steps (Phase 1)
Auth flows (Fortify views, email verification, 2FA for staff, Turnstile) · registration wizard with multi-role · `academic_roles` reference data · profiles + per-section visibility · organization proposal flow · admin shell (staff roles/permissions, members, Settings/Branding UI) · `audit_logs` · `media` + uploads.
