# Sitemap, Navigation, Roles & Permissions

## 1. Public website sitemap (URL map)

Canonical detail URLs are singular entity routes. Directories are plural. Everything is Blade server-rendered.

```
/                                   Home
/about  /membership  /verification-policy  /get-involved  /partners  /supporters  /help  /contact
/privacy  /terms  /cookies  /community-guidelines  /reports-and-takedowns  /accessibility
/explore                            Hub: all directories + topics
/experts                           Reviewer and expert finder (signed-in members only)
/search?q=&type=                    Global search (noindex; canonical to /search)
/tools                              Free tools: /tools/h-index, /tools/citation (no account, nothing stored)

Directories (index, filterable, paginated)          Detail pages (canonical)
/researchers                                         /profile/{username}
/educators                                           /profile/{username}
/organizations                                       /organization/{slug}
  /universities  /colleges  /research-organizations  (curated filtered landing pages, own canonical)
/journals                                            /organization/{slug}
/publishers                                          /organization/{slug}
/publications                                        /publication/{shortid}-{slug}
/topics                                              /topics/{subject-slug}   (only when the topic has enough real members/content)
/research-groups            (Phase 5b)               /research-groups/{slug}
/questions                  (Phase 5b)               /questions/{shortid}-{slug}
/discussions                (Phase 5b)               /discussions/{shortid}-{slug}
/events                     (Phase 6)                /events/{slug}
/opportunities              (Phase 6)                /opportunities/{slug}
/collaborations             (Phase 5a)               /collaborations/{ulid}

Org sub-pages: /organization/{slug}/people  /departments  /publications  /events
Verification: /verify  (lookup form)  ·  /verify/{ID}  (person, organization or credential)

Auth (noindex): /login  /join  /join/individual  /join/organization  /forgot-password  /reset-password/{token}  /email/verify
System: /sitemap.xml (index)  /sitemaps/{type}-{n}.xml  /robots.txt  /up
```

### Menus (as built, 2026-12-28)

One list of menu items for the whole site: `Modules\Platform\Services\Navigation`. The Blade bars (`header`, `tab-bar`) and `TopBar.vue` only draw it. Lists that are closed in the settings, or not built yet, are left out.

| Place | Members | Visitors |
|---|---|---|
| **Top bar** | Directory ▾ · Institutions · Membership · About · search · bell · Dashboard · Me ▾ | Directory ▾ · Institutions · Membership · About · search · Sign in · Join free |
| **Bottom bar on phones** | Dashboard · Directory · Institutions · Alerts · Me | Home · Search · Verify · Membership · Sign in (and "Menu" at the top) |

- **The public places are the same for everybody** (owner, 2026-12-28). Signing in only adds the bell, Dashboard and Me. The logo opens the public home page; Dashboard opens `/app`. There is no second menu bar. On phones the Directory menu also lists Institutions, Membership and About.
- **Breadcrumbs:** on pages below a list (profiles, organizations, publications, topics, information pages) and in the organization workspace (`Breadcrumbs.vue`). Not on top-level pages.
- **Directory:** Researchers, Educators, Reviewers and experts (members only), Publications, Topics, Collaborations.
- **Institutions:** opens the first open list and has that list's name (owner, 2026-12-28). Links at the top lead to universities, colleges, research organizations, journals and publishers.
- **Me:** View profile, Edit profile, Membership & certificates, My network, Organizations I manage, Settings, Help, Staff area (staff only), Sign out.
- The browser itself opens and closes the menus (`popover`), so public pages need no JavaScript for them.

Later modules (discussions, questions, events, opportunities, research groups) join the Directory menu when they are built.

## 2. Member area (`/app`, Inertia)

```
/app                         Dashboard: profile completeness, membership card, verification status, suggestions, notifications
/app/profile/setup/{step}    Setup in six optional steps. Opens once, on a new member's first visit to the dashboard. Same forms as Edit profile
/app/profile/import          Fill the profile from a résumé (.docx, PDF) or LinkedIn's PDF: upload, check, add. The file is deleted once it is read
/app/profile/basics          Edit profile: photo, name, about, address, roles, subjects, interests, contact
/app/profile/affiliations    Affiliations, experience, qualifications, certifications, awards, memberships
/app/profile/linked-ids      ORCID and other links. ORCID is connected under /app/settings/account (when enabled; also `/login/orcid` for visitors)
/app/profile/publications    List · Import by DOI · Suggestions · Add manually (/new) · projects, patents, theses
/app/profile/visibility      Who sees the profile and each section, search engines, directories. One Save button; "All sections" sets every section, but never opens contact details
/app/profile/verification    My claims: status per claim, submit new (/new), respond to "more info"
                             Old addresses (/app/profile, /app/profile/{section}, /app/publications, /app/verification) redirect
/app/profile/name-change     Ask staff to change the name, or withdraw the request (form only)
/app/profile/preview         Preview as: Public / Member / Connection
/app/membership              iSage ID, status, certificate download/rebuild/replace, verification link
/app/membership/linkedin     POST only: the LinkedIn popup on /app was shown, or should not come back
/app/membership/card/{card|a4|phone}  Membership card as a PDF, or its front as a PNG (phone), own membership only and while active
/login/google                Sign in or sign up with Google (when enabled; also `/login/google/callback`, and connected under /app/settings/account)
/app/network                 My network, opens the connections (built)
/app/network/connections     Requests to answer, connections, requests sent (built)
/app/network/following       Following members and organizations, followers (built)
/app/network/connect/{username}  Ask to connect, with a reason (built)
/app/network/block/{username}  Confirm a block (built)
/app/network/collaborations  My collaboration requests: post, edit, close, open again; replies sent (built)
/app/network/collaborations/{ulid}/reply · /replies   Reply to a request · Read and answer replies (built)
/app/messages                (5c)
/app/groups  /app/questions  /app/events  /app/opportunities  /app/mentorship                       (later phases)
/app/notifications
/app/settings/account        E-mail address, two-factor, Google and ORCID sign-in, password. Asks for the password first, or for Google or ORCID from members without one
/app/settings/account/email/{ulid}  Confirm a new e-mail address (signed link, sign-in needed, 24 hours)
/account/email-change/{ulid}  "This wasn't me": undo the change and secure the account (signed link, no sign-in, 7 days)
/app/settings/account/decisions  Staff decisions about the account, and appeals. Also open to suspended members
/app/settings/privacy        Who may ask to connect, blocked members (the Me menu opens this tab)
/app/settings/notifications  Every notification, including Network
/app/settings/data           Download, delete the account
                             Old addresses (/app/settings/security, /app/decisions, /app/network/blocked, /app/network/notifications) redirect
/app/organizations           Orgs I represent · Claim an organization · Register a new organization
/app/org/{org}               One organization, for its representatives. Tabs: Overview (to do, ID, certificate)
/app/org/{org}/edit          Edit page: details, logo, identifiers, units ("Page details", read-only, for viewers)
/app/org/{org}/affiliations  Affiliation requests and earlier decisions (owners and admins)
/app/org/{org}/representatives  People, roles, invitations
/app/org/{org}/ror           New details from ROR, to accept or decline (owners, admins, editors)
/app/org/{org}/partner       Partner offer: discount on publication fees (journals and publishers; owners and admins)
/app/org/{org}/discount-codes  Check a supporter's code, key for the partner's website (partners with a running offer)
/app/supporter               Supporting membership: pay, enter the transaction ID, discount code
/app/org/{org}/settings      Printed name, replace the certificate (owners and admins), leave the organization
                             The old address /app/org/{org}/membership redirects to Overview
                             Later: Events, Opportunities
```

## 3. Admin area (`/admin`, Inertia, 2FA required)

```
/admin                       Dashboard (PRD 11.2 metrics, all DB-driven)
/admin/members               Accounts, with photo: search, view, suspend/restore, roles, membership actions; tick several members for one action (deletion, and deleting spam accounts at once: Super Administrator only)
/admin/memberships           Organization memberships: IDs, lifecycle, certificates. A person's membership is on /admin/members/{member}
/admin/supporters            Supporter payments: confirm, decline, add, end
/admin/organizations/partners  Partner offers: check, approve, decline, remove
/admin/organizations         List, edit name, type and country, merge duplicates, representatives, claims queue
/admin/name-changes          Names that members asked to change: approve or decline. Needs verification.decide_individual
/admin/verification          Queue (filter by kind/age/assignee), claim review screen, reason codes
/admin/publications          Records, merge duplicates, corrections queue, import logs
/admin/venues                Journals, publishers, indexing claims
/admin/moderation            Reports, cases, appeals                                (grows with Phase 5)
/admin/content               Groups, Q&A, discussions, events, opportunities approvals
/admin/seo                   SEO dashboard, metadata overrides, redirects, sitemap runs, robots rules
/admin/integrations          Provider status, flags, sync jobs/logs, terms-review record
/admin/leads                 People we may invite: list, import, invite, remove (leads.manage: Super Administrator only)
/admin/messages              Messages from the contact form (support.tickets)
/admin/statistics            Totals and CSV export (permission-gated, exports logged)
/admin/settings              Branding (name, logo, colours), contact, email display,
                             policies & versions, feature flags, reference data (roles, types, subjects, reserved slugs)
/admin/staff                 Admin users, roles, permissions
/admin/audit                 Audit log explorer
/admin/system                Queue health, failed jobs, scheduler, backups status
```

## 4. Role model (three separate layers)

1. **Academic roles.** These are descriptive (Professor, PhD Scholar …), any number per user, and grant **no** permissions. They drive directories (`role_group`) and filters.
2. **Platform staff roles.** spatie/laravel-permission, granular permissions, assigned only by Super/Platform admins.
3. **Organization roles.** Per org (`organization_members.role`): owner / admin / editor / viewer. They are granted only through an approved claim, an owner invite or an admin. Adding an org name to your own profile grants nothing (PRD 11.4).

Plus resource ownership. Every member can manage their own records, checked by policies.

## 5. Platform permission matrix

Permissions are named `{area}.{action}`. ✔ = granted by default role definition (editable by Super Admin, except `staff.*` and `settings.brand` which only Super Admin holds).

| Permission | Super | Platform | Membership | Verification Officer | Org Admin* | Content Mod | Community Mod | SEO Mgr | Event Mgr | Support |
|---|---|---|---|---|---|---|---|---|---|---|
| admin.access | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ |
| dashboard.view_full | ✔ | ✔ | | | | | | | | |
| members.view | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | | | ✔ |
| members.view_private_fields (email) | ✔ | ✔ | ✔ | | | | | | | ✔ |
| members.suspend / restore | ✔ | ✔ | ✔ | | | | ✔ | | | |
| members.impersonate (logged, read-only) | ✔ | | | | | | | | | |
| memberships.manage_lifecycle | ✔ | ✔ | ✔ | | | | | | | |
| memberships.revoke_certificate | ✔ | ✔ | ✔ | | | | | | | |
| memberships.configure_formats_templates | ✔ | ✔ | | | | | | | | |
| verification.view_queue | ✔ | ✔ | ✔ | ✔ | ✔ | | | | | |
| verification.view_queue_all (see individual requests, read-only) | ✔ | ✔ | ✔ | ✔ | | | | | | |
| verification.decide_individual (individual claims + their evidence) | ✔ | | | ✔ | | | | | | |
| verification.view_evidence | ✔ | | | ✔ | ✔ (org claims) | | | | | |
| verification.decide | ✔ | | | ✔ | ✔ (org claims) | | | | | |
| verification.revoke | ✔ | | | ✔ | | | | | | |
| organizations.manage | ✔ | ✔ | | | ✔ | | | | | |
| organizations.assign_representatives | ✔ | ✔ | | | ✔ | | | | | |
| organizations.merge | ✔ | ✔ | | | ✔ | | | | | |
| publications.manage / merge | ✔ | ✔ | | | | ✔ | | | | |
| publications.resolve_corrections | ✔ | ✔ | | | | ✔ | | | | |
| moderation.view_reports | ✔ | ✔ | | | | ✔ | ✔ | | | ✔ |
| moderation.act (hide/remove) | ✔ | ✔ | | | | ✔ | ✔ | | | |
| moderation.decide_appeals | ✔ | ✔ | | | | | | | | |
| events.approve | ✔ | ✔ | | | | ✔ | | | ✔ | |
| opportunities.approve | ✔ | ✔ | | | | ✔ | | | ✔ | |
| seo.manage_metadata / redirects | ✔ | ✔ | | | | | | ✔ | | |
| seo.run_sitemaps | ✔ | ✔ | | | | | | ✔ | | |
| integrations.manage | ✔ | ✔ | | | | | | | | |
| reports.view | ✔ | ✔ | ✔ | | | | | ✔ | | |
| reports.export_csv | ✔ | ✔ | | | | | | | | |
| support.tickets | ✔ | ✔ | ✔ | | | | | | | ✔ |
| settings.brand / settings.general | ✔ | ✔ (general only) | | | | | | | | |
| staff.manage | ✔ | | | | | | | | | |
| audit.view | ✔ | ✔ | | ✔ (own area) | | | | | | |
| system.health | ✔ | ✔ | | | | | | | | |

\* "Organization Administrator" here is the **platform staff** role that handles org claims, not an org's own representative.

Hard rules:
- Staff cannot decide a verification claim they submitted, or one about an organization they represent (conflict-of-interest check in the policy).
- Evidence viewing produces a `verification_events` row ("evidence viewed by X").
- All admin writes are audited. CSV exports are audited with row counts.
- 2FA is mandatory for any user with `admin.access`.

## 6. Organization role matrix (per org)

| Capability | Owner | Admin | Editor | Viewer |
|---|---|---|---|---|
| View org workspace | ✔ | ✔ | ✔ | ✔ |
| Edit profile, departments, programs | ✔ | ✔ | ✔ | |
| Journal/publisher detail pages | ✔ | ✔ | ✔ | |
| Post events / opportunities (enter approval queue) | ✔ | ✔ | ✔ | |
| Confirm member affiliations (counts toward Level 2) | ✔ | ✔ | | |
| Invite/remove representatives (≤ own level) | ✔ | ✔ (not owners) | | |
| Manage domains / submit org verification | ✔ | ✔ | | |
| Transfer ownership | ✔ | | | |

## 7. Member (resource) permissions, via policies

| Action | Rule |
|---|---|
| View profile section | Visibility engine: public / members / connections / private (+ blocked users see nothing) |
| Edit profile, publications, claims | Owner only |
| Send connection request | Active member, not blocked, rate-limited, recipient accepts requests |
| Message | Per recipient `messaging_policy` + not blocked + both adults if either is under 18 (D7) |
| Post collaboration request | Active member, 18 or over, profile visible to members; staff check the first one |
| Post question | Active member, email verified, account age ≥ N hours (configurable) |
| Create event / opportunity | Verified org representative, **or** member with ≥ Level 2 claim (PRD 8.1 "approved members"), goes to moderation queue |
| Suspended account | Read-only: can log in, see notice, export data, appeal. Cannot post, message, connect or change public profile |
