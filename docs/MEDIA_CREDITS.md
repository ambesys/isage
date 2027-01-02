# Media credits

Every image, icon and video on the site is recorded here (rules: PRD Part 19). Third-party work also appears on the public `/credits` page.

## Third-party

| File | Used on | Source URL | Author | Licence | Licence page | Downloaded |
|---|---|---|---|---|---|---|
| `resources/views/components/icon.blade.php`: microscope, school, building-bank, books, circle-check, circle-x, replace, help-circle, user, user-plus, file-text, clipboard-check; since 2026-12-28 also the section, role and link icons of the profile (brand-linkedin, brand-github, brand-x, brand-bluesky, brand-youtube, brand-facebook, brand-instagram, world, map-pin and others) | Home, `/verify`, Join, Register an organization, profiles | <https://github.com/tabler/tabler-icons> (v3.62.0) | Paweł Kuna | MIT | <https://github.com/tabler/tabler-icons/blob/main/LICENSE>, copy in `resources/licenses/tabler-icons.txt` | 2026-12-25 |
| `resources/fonts/certificate/*.ttf` (Source Serif 4, unchanged; the `.ufm` files are measurements made from them) | Certificates | <https://github.com/adobe-fonts/source-serif/tree/release/TTF>; the medium weight from <https://fonts.google.com/specimen/Source+Serif+4> | The Source Serif 4 Project Authors | SIL Open Font License 1.1, copy in `resources/licenses/source-serif.md` | <https://github.com/adobe-fonts/source-serif/blob/release/LICENSE.md> | 2026-12-27 |
| `public/images/orcid/ORCID-iD_icon-vector.svg` (unchanged; only for iDs proven by signing in at ORCID) | Profiles | <https://orcid.figshare.com/articles/online_resource/ORCID_iD_icon_graphics/5008697/4> | ORCID, Inc. | CC0 1.0; ORCID trademark, display guidelines apply | <https://creativecommons.org/publicdomain/zero/1.0/> | 2026-12-27 |
| `public/images/orcid/ORCID-iD_icon-unauthenticated.png` (cut out of ORCID's picture, unchanged; only for iDs that nobody proved) | Profiles | <https://info.orcid.org/documentation/integration-guide/orcid-id-display-guidelines/> | ORCID, Inc. | ORCID trademark, used under its display guidelines | same page | 2026-12-30 |
| `public/images/ror/ror-icon-rgb.svg` (unchanged) | Organization pages, next to a ROR ID | <https://github.com/ror-community/ror-logos> | Research Organization Registry (ROR) | CC BY-ND 4.0 and ROR's display guidelines | <https://creativecommons.org/licenses/by-nd/4.0/> | 2026-12-30 |
| `public/images/google/g.png` (the logo from Google's approved button, cut out unchanged; only inside the "Sign in with Google" button) | Sign in, Sign up | <https://developers.google.com/identity/branding-guidelines> | Google LLC | Google trademark, used under its branding guidelines | <https://developers.google.com/identity/branding-guidelines> | 2026-12-27 |
| Letter shapes in `public/brand/seal.svg` and `share.png` (Source Serif 4, converted to outlines; the font itself is not included) | Certificates, link previews | <https://github.com/adobe-fonts/source-serif> | The Source Serif 4 Project Authors | SIL Open Font License 1.1 | <https://github.com/adobe-fonts/source-serif/blob/release/LICENSE.md> | 2026-12-26 |

| `public/images/news/*-map.png`: flat world map for the news, drawn by us from `world.json` (see the next row) | see next row | see next row | see next row | see next row | see next row |
| `public/images/home/globe.svg`: coastlines from the 1:110m land data, projected and drawn by us; dots and lines are decoration. `public/images/home/world.json`: 1:110m country shapes and 1:50m label points, rounded, for the turning globe | Home | <https://github.com/nvkelso/natural-earth-vector> | Natural Earth | Public domain | <https://www.naturalearthdata.com/about/terms-of-use/> |

## Original

Drawn for this project as SVG on 2026-12-25; no third-party material.

| File | Used on |
|---|---|
| `public/brand/`, `public/favicon.ico` (2026-12-26): symbol redrawn from the owner's logo; icons, sharing image and seal made from it | Every page, e-mails, certificates |
| `resources/views/components/art/certificate.blade.php` | Home, Membership. Placeholder name, IDs that fail the ID check, QR code that opens `/verify` |
| `resources/views/components/art/scene.blade.php` | Home steps, `/verify` steps, How we verify, error pages |
| `resources/views/components/art/picture.blade.php` (2026-12-28): 16 flat pictures in the brand colours; the people are invented | Home, About, sign-in and sign-up pages, Contact, Membership, Get involved, Independent scholars, directories, search, Free tools |
| `resources/js/components/EmptyState.vue` | Empty lists in the member area |
