# Design Tokens

Source of truth: `resources/css/app.css` (`@theme`, Tailwind CSS v4). Blade pages and Vue pages use the same tokens, so the public site, member area and admin look like one application.

## Principles

Minimalist, academic and accessible. No decorative gradients, no animation beyond simple state transitions, no social-media visual noise. System fonts only: no web-font requests, which helps privacy and speed.

## Colour

| Token | Default | Use | Runtime-overridable |
|---|---|---|---|
| `--color-brand` | `#18284A` ink navy | Headings, top bar, footer, main buttons, monogram, links | **Yes**: `brand.primary_color` (DB) |
| `--color-secondary` | `#4F6F5B` deep sage | Secondary buttons, links under the pointer | **Yes**: `brand.secondary_color` (DB) |
| `--color-accent` | `#B8954A` muted gold | Thin lines, seal rings, award highlights. **Never text on white** (2.8:1) | **Yes**: `brand.accent_color` (DB) |
| `--color-sage-soft` | `#A9BFAE` soft sage | Backgrounds and badges only, never text | no |
| `--color-sage-tint` | `#EAEFEB` | Behind "checked" marks and secondary buttons under the pointer | no |
| `--color-ink` | `#1B1F24` | Body text | no |
| `--color-ink-muted` | `#4A5360` | Secondary text | no |
| `--color-ink-subtle` | `#616975` | Captions, eyebrow labels | no |
| `--color-paper` | `#FFFFFF` | Surfaces | no |
| `--color-certificate` | `#F7F4EC` cream | Certificate paper only | no |
| `--color-paper-alt` | `#EAEFEB` sage | Section backgrounds. With `paper` it is the section tint pair; a test checks text contrast on both | no |
| `--color-line` | `#D3DBD5` | Borders, dividers | no |
| `--color-ok / warn / bad / info` | `#4F6F5B / #8A5A00 / #A1262A / #18284A` | Membership & verification status | no |

Brand colours are validated on save: they must be `#RRGGBB`. The primary and secondary colours also need **≥ 4.5:1 contrast against white** (WCAG AA), so an administrator can't pick an inaccessible colour. The accent colour has no such rule, because it is never used for text. The focus outline is the primary colour on light areas and white on the top bar and footer (`bar-dark`). A unit test checks that every default meets this rule.

## Typography

| Token | Stack | Use |
|---|---|---|
| `--font-serif` | Iowan Old Style, Palatino, Georgia, Noto Serif | Headings (h1–h3), brand wordmark |
| `--font-sans` | system-ui stack | Body, UI |
| `--font-mono` | ui-monospace stack | Identifiers (public IDs, DOIs, ORCID iDs) |

## Page width and layout

| Token | Value | Use |
|---|---|---|
| `--container-shell` | 1,400 px | The one container on every page (`container-page`) |
| `--container-reading` | 720 px | Longest line of running text (`max-w-reading`) |
| `--container-form` | 640 px | Forms (`max-w-form`) |

- **Backgrounds span the screen, content does not.** On ultra-wide screens only the backgrounds grow.
- **Two columns:** `<x-layout.columns>` gives a main column (2/3) and a sidebar (1/3) with useful content: contents, key facts, a next step. One column on phones.
- **Content pages** build "On this page" from their own `<h2>` headings. Add a `facts` section for "Key facts".
- **Top bar:** sticky and the same everywhere. Public pages use `<x-layout.header>` (no JavaScript needed); member and admin pages use `TopBar.vue`. Change both together.
- **Phones:** public pages (`<x-layout.tab-bar>`) and the member area (`TopBar.vue`) have a bottom tab bar. Visitors get Home, Search, Verify, Membership and Sign in. Settings are in the "Me" menu. Admin keeps its side menu.

## Components (utilities)

`container-page` · `btn` · `btn-primary` · `btn-secondary` · `card` · `form-card` (fields stop at 640 px) · `seal-frame` (the certificate's double line) · `mark-ok` / `mark` (checked / self-reported) · `eyebrow`. Blade components: `<x-brand.logo>`, `<x-layout.header>`, `<x-layout.footer>`, `<x-seo.head>`. Vue: `BrandMark.vue`, `TopBar.vue`, `NavIcon.vue`, `InfoCard.vue`, `SettingsMenu.vue`. Member pages put their sidebar in the `aside` slot of `AppLayout.vue`.

To be added per phase: form fields, badges (membership, verification-per-claim), profile/organization/publication cards, filters, pagination, breadcrumb, modal, notification panel, dashboard widgets.

## Brand assets

Uploaded in Admin → Branding (Phase 1 UI). Stored in `brand_assets`: `logo_light`, `logo_dark`, `mark`, `favicon`, `og_default`, `certificate_seal`. Until one is uploaded, the built-in file from `public/brand/` is used (`brand_files` in `config/platform.php`). The platform name beside the symbol is normal text in `--font-serif`.
