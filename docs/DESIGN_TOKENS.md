# Design Tokens

Source of truth: `resources/css/app.css` (`@theme`, Tailwind CSS v4). Blade pages and Vue pages use the same tokens, so the public site, member area and admin look like one application.

## Principles

Minimalist, academic and accessible. No decorative gradients, no animation beyond simple state transitions, no social-media visual noise. System fonts only: no web-font requests, which helps privacy and speed.

## Colour

| Token | Default | Use | Runtime-overridable |
|---|---|---|---|
| `--color-brand` | `#1F4E79` | Primary actions, monogram, links in emphasis | **Yes**: `brand.primary_color` (DB) |
| `--color-accent` | `#8A5A00` | Focus ring, highlights | **Yes**: `brand.accent_color` (DB) |
| `--color-ink` | `#1B1F24` | Body text | no |
| `--color-ink-muted` | `#4A5360` | Secondary text | no |
| `--color-ink-subtle` | `#6B7380` | Captions, eyebrow labels | no |
| `--color-paper` | `#FFFFFF` | Surfaces | no |
| `--color-paper-alt` | `#F6F7F9` | Section backgrounds | no |
| `--color-line` | `#DDE1E6` | Borders, dividers | no |
| `--color-ok / warn / bad / info` | `#1E6B3A / #8A5A00 / #A1262A / #1F4E79` | Membership & verification status | no |

Brand colours are validated on save: they must be `#RRGGBB` with **≥ 4.5:1 contrast against white text** (WCAG AA), so an administrator can't pick an inaccessible colour. A unit test checks that every default meets this rule.

## Typography

| Token | Stack | Use |
|---|---|---|
| `--font-serif` | Iowan Old Style, Palatino, Georgia, Noto Serif | Headings (h1–h3), brand wordmark |
| `--font-sans` | system-ui stack | Body, UI |
| `--font-mono` | ui-monospace stack | Identifiers (membership numbers, DOIs, ORCID iDs) |

## Components (utilities)

`container-page` · `btn` · `btn-primary` · `btn-secondary` · `card` · `eyebrow`. Blade components: `<x-brand.logo>`, `<x-layout.header>`, `<x-layout.footer>`, `<x-seo.head>`. Vue: `BrandMark.vue`.

To be added per phase: form fields, badges (membership, verification-per-claim), profile/organization/publication cards, filters, pagination, breadcrumb, modal, notification panel, dashboard widgets.

## Brand assets

Uploaded in Admin → Branding (Phase 1 UI). Stored in `brand_assets`: `logo_light`, `logo_dark`, `mark`, `favicon`, `og_default`, `certificate_seal`. Until a logo is uploaded, a **monogram** is generated from `brand.short_name`.
