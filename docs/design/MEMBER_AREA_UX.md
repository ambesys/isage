# Member area: audit and proposed structure

Status: **approved 2026-12-28, being built in five steps** (see the end). Written 2026-12-27.

The screenshots use made-up data. They show each page at 1280 px and 375 px wide. Very long pages are cut off.

## 1. Main findings

1. **"Profile" in the menu opens the editor.** There is no direct way to see your own page from the Me menu.
2. **The profile is spread over many places.** The editor is one long page (about 3,550 px on a computer, 5,300 px on a phone), 11 kinds of entry have a page each, publications are elsewhere, and verification is only in the Me menu.
3. **Visibility is in three places:** the basic form, a table at the bottom of the editor, and Settings → Privacy.
4. **ORCID is in two places:** the profile's links and Settings → Security.
5. **Network notifications are in two places:** Network → Notifications and Settings.
6. **The organization workspace is one long page** (about 3,600 px on a phone). Affiliation requests and the certificate are on separate pages, reached from a small box at the side.
7. **The menus differ** between member pages and public pages, and so do the two phone bars.
8. **Two pages are hard to find.** "Decisions about your account" is in no menu, and nothing links to help.

## 2. Pages today

> Changed on 2027-01-01: members edit on their own public page, in popups. `/app/profile/basics`, `/affiliations`, `/linked-ids` and the older addresses now lead to `/app/profile/edit/{part}`.

| Page | Address | Reached from |
|---|---|---|
| Home | `/app` | Top bar |
| Notifications | `/app/notifications` | Bell |
| Decisions, and an appeal | `/app/decisions`, `/app/decisions/{id}/appeal` | Notification only |
| Profile editor | `/app/profile` | Top bar "Profile" |
| Entries: affiliations, projects, patents, theses, experience, qualifications, certifications, awards, memberships, links, contact | `/app/profile/{section}` | Editor |
| Preview | `/app/profile/preview` | Editor |
| Publications: list, add by hand, edit, report | `/app/publications`, `/manual`, `/{id}/edit`, `/{id}/report` | Editor, public page |
| Verification: list, new, one request | `/app/verification`, `/new`, `/{id}` | Me menu, entries |
| Membership, certificate, card | `/app/membership` and its PDFs | Top bar |
| Network: connections, following, collaborations, blocked, notifications | `/app/network/…` | Top bar |
| Collaboration: new, edit, replies, reply | `/app/network/collaborations/…` | Network, public list |
| Connect, block, report a member | `/app/network/connect/{name}`, `/app/network/block/{name}`, `/app/report/{name}` | Public profile |
| Organizations: mine, claim, register | `/app/organizations`, `/claim`, `/propose` | Top bar |
| Organization workspace | `/app/org/{id}` | Organizations |
| Affiliation requests, organization membership | `/app/org/{id}/affiliations`, `/membership` | Workspace |
| Invitation to represent an organization | `/app/invitations/{code}` | E-mail |
| Settings: privacy, security, notifications, your data | `/app/settings/…` | Me menu |

Screenshots:

| | Computer | Phone |
|---|---|---|
| Home and profile | [open](member-area/today/1-home-and-profile-desktop.webp) | [open](member-area/today/1-home-and-profile-phone.webp) |
| Publications, verification, membership | [open](member-area/today/2-publications-verification-membership-desktop.webp) | [open](member-area/today/2-publications-verification-membership-phone.webp) |
| Network | [open](member-area/today/3-network-desktop.webp) | [open](member-area/today/3-network-phone.webp) |
| Organizations | [open](member-area/today/4-organizations-desktop.webp) | [open](member-area/today/4-organizations-phone.webp) |
| Settings | [open](member-area/today/5-settings-desktop.webp) | [open](member-area/today/5-settings-phone.webp) |

Without a screenshot, because the test data has no example: an appeal, editing a publication, reporting a publication, an invitation, and a collaboration's edit and reply pages.

## 3. Proposed structure

![Menus](member-area/wireframes/menus.png)

> **Changed on 2026-12-28:** the top bar has the same public places for everybody, and "Home" became "Dashboard" on the right. The current menus are in [NAVIGATION_AND_PERMISSIONS.md](../NAVIGATION_AND_PERMISSIONS.md).

**Top bar:** Members, Institutions, Journals, Publications, Membership, About, then Notifications (bell), Dashboard and Me. The lists that belong together (such as Researchers and Educators) are on the left of each search page. Search stays as an icon. The same bar is used on public pages and in the member area. On a phone, the same five places form the bottom bar.

- **Browse** (phones) lists researchers, educators, reviewers and experts, publications, topics and collaborations.
- **Organizations** opens the public lists of institutions, journals and companies. The ones a member manages are under Me → Organizations I manage.

**Me menu:** View profile, Edit profile, Membership & certificates, My network, Organizations I manage, Privacy & settings, Help & support, Sign out. Staff also see "Staff area".

**Edit profile**, with "View profile" beside the title on every tab:

| Tab | Contains |
|---|---|
| Basics | Photo, name, headline, about, country and city, language, roles, subjects, interests, contact, profile address |
| Affiliations | Current affiliations, experience, qualifications, certifications, awards, professional memberships |
| Linked IDs | ORCID and links to other profiles |
| Publications | Publications, projects, patents, theses |
| Visibility | Who sees the profile and each section, search engines, directories, "find me as a reviewer or expert" |
| Verification | All requests for a check, and their status |

> **Changed on 2026-12-28:** on computers, the parts of Edit profile are a list on the left. Phones keep the tabs. New members get the same forms as optional steps (`/app/profile/setup`).

![Edit profile, Basics](member-area/wireframes/edit-profile-basics.png)
![Edit profile, Affiliations](member-area/wireframes/edit-profile-affiliations.png)

**Settings:**

| Tab | Contains |
|---|---|
| Account | E-mail address, password, two-factor sign-in, Google and ORCID sign-in, decisions about the account |
| Privacy | Who may ask to connect, blocked members |
| Notifications | Every notification, including Network |
| Your data | Download, delete the account |

![Settings, Account](member-area/wireframes/settings-account.png)

**Organizations I manage → one organization:**

| Tab | Contains |
|---|---|
| Overview | What needs doing, iSage ID and certificate, a summary |
| Edit page | Details, logo, departments, identifiers |
| Affiliation requests | Requests to confirm, and earlier decisions |
| Representatives | People and invitations |
| ROR updates | New details from ROR, to accept or decline |
| Settings | Replace the certificate, leave the organization |

Each representative sees only the tabs their role allows, as today.

![Organization, Overview](member-area/wireframes/organization-overview.png)

## 4. Old to new

Every old address keeps working through a permanent redirect, because it is in e-mails and notifications already sent. Addresses that receive forms can move without a redirect.

| Today | New | Redirect |
|---|---|---|
| `/app`, `/app/notifications` | Same | – |
| `/app/profile` | `/app/profile/basics` | Yes |
| `/app/profile/affiliations` | Same address, now the whole tab | – |
| `/app/profile/experience`, `/qualifications`, `/certifications`, `/awards`, `/memberships` | `/app/profile/affiliations#…` | Yes |
| `/app/profile/links` | `/app/profile/linked-ids` | Yes |
| `/app/publications` | `/app/profile/publications` | Yes |
| `/app/publications/manual`, `/{id}/edit` | `/app/profile/publications/new`, `/{id}/edit` | Yes |
| `/app/publications/{id}/report` | Same | – |
| `/app/profile/projects`, `/patents`, `/theses` | `/app/profile/publications#…` | Yes |
| `/app/profile/contact` | `/app/profile/basics#contact` | Yes |
| `/app/profile/preview` | Same, opened from "How others see it" | – |
| `/app/verification`, `/new`, `/{id}` | `/app/profile/verification`, `/new`, `/{id}` | Yes |
| `/app/membership` and its PDFs | Same | – |
| `/app/network/connections`, `/following`, `/collaborations…` | Same | – |
| `/app/network/blocked` | `/app/settings/privacy#blocked` | Yes |
| `/app/network/notifications` | `/app/settings/notifications#network` | Yes |
| Connect, block, report a member | Same | – |
| `/app/organizations`, `/claim`, `/propose` | Same | – |
| `/app/org/{id}` | Same, now Overview | – |
| Parts of the workspace | `/app/org/{id}/edit`, `/representatives`, `/ror`, `/settings` | New |
| `/app/org/{id}/affiliations` | Same | – |
| `/app/org/{id}/membership` | `/app/org/{id}` (certificate) and `/settings` (replace it) | Yes, to Overview |
| `/app/invitations/{code}` | Same | – |
| `/app/settings/security` | `/app/settings/account` | Yes |
| `/app/settings/privacy` | Same. Since January 2027 it also holds everything that was under Edit profile → Visibility | – |
| `/app/settings/notifications`, `/data` | Same | – |
| `/app/decisions` | `/app/settings/account/decisions` | Yes |
| Google and ORCID return addresses | **Never change.** They are registered with Google and ORCID | – |

Two details for the build:

- The part of an address after `#` never reaches the server. Old links such as `/app/profile#h-basics` therefore open the right tab, but only jump to the right place if the new tab keeps those names.
- A link to one profile entry must open the tab with that entry ready to edit.

## 5. Rules

1. Each item has one place. Other pages link to it and never repeat the form.
2. "View" is beside "Edit", on the profile and on organization pages.
3. Every tab has its own address, works with the back button, and shows how many items wait.
4. The completeness meter is on Home and beside every Edit profile tab. Only the member sees it.
5. One badge everywhere, with the same shape and wording. It says what was checked and when. "Self-reported" is plain text, not a badge.
6. Two columns, about 2/3 and 1/3, and one column on a phone. The side column always holds something useful.
7. On a phone the tabs scroll sideways in one row, and the current tab is always visible.
8. Moving between tabs with unsaved changes asks first.

## 6. Questions for the owner

**Approved as proposed, 2026-12-28, to be built before launch.**

1. **Network** was not in the list. Proposal: "My network" in the Me menu, with open requests on Home.
2. **Verification** was not in the list. Proposal: a sixth tab under Edit profile, and "Ask for a check" beside each entry.
3. **Security** was not in the list. Proposal: part of Settings → Account. This replaces the decision to keep all sign-in connections at `/app/settings/security`; the old address redirects.
4. **Search engine and directory choices** move from Privacy to Visibility, so that everything about who sees the profile is together. Is that right?
5. **Help** needs a page. Proposal: a short list of links to the pages we have, and the contact form.

## 7. Building it, after approval

Each step is a separate pull request and leaves the site working.

1. One top bar, Me menu and phone bar for all pages, and the Help page. **Built 2026-12-28.**
2. Edit profile with its tabs. **Built 2026-12-28.** Old addresses redirect; forms still send to the addresses they had.
3. Settings with its tabs. **Built 2026-12-28.** The Me menu opens Privacy, because Account asks for the password first.
4. Organization workspace with its tabs. **Built 2026-12-28.**
5. Icons, motion and a last look at each page (backlog, "Look and navigation"). **Built 2026-12-28.** Home and the membership page open with one panel (`MemberPass`): photo, name, ID, seal, certificate, card and Share (public profile, verification link, Add to LinkedIn).

Each step tests every redirect, and that each form and permission works as before.
