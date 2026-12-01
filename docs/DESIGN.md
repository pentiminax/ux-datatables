---
name: UX DataTables Documentation
description: The documentation site for a Symfony bundle that renders DataTables.net grids from a PHP class.
colors:
  accent: '#4a46c4'
  accent-hover: '#3c39a3'
  accent-surface: '#eff0fb'
  accent-border: '#c2c2ef'
  page: '#ffffff'
  surface-sunken: '#f4f4f5'
  border: '#e0e0e3'
  text: '#18181b'
  text-muted: '#52525a'
  text-subtle: '#686870'
  code-ground: '#fafafa'
  accent-dark: '#9e9ee5'
  page-dark: '#0e0e10'
  surface-dark: '#18181b'
  border-dark: '#27272a'
  text-dark: '#ececef'
typography:
  headline:
    fontFamily: "'Source Sans 3', ui-sans-serif, system-ui, sans-serif"
    fontSize: '1.625rem'
    fontWeight: 600
    lineHeight: 1.3
    letterSpacing: '-0.012em'
  body:
    fontFamily: "'Source Sans 3', ui-sans-serif, system-ui, sans-serif"
    fontSize: '1.0625rem'
    fontWeight: 400
    lineHeight: 1.7
  code:
    fontFamily: "'JetBrains Mono', ui-monospace, 'SF Mono', monospace"
    fontSize: '0.875rem'
    fontWeight: 400
    lineHeight: 1.7
rounded:
  sm: '0.25rem'
  md: '0.5rem'
  lg: '0.75rem'
  full: '999px'
---

# Design System: UX DataTables Documentation

## Overview

A sober reading surface in the manner of n8n's nod docs: monochrome neutrals, one accent (indigo),
one text family, and nothing that does not serve reading. Light and dark are both first-class;
the site follows `prefers-color-scheme` until the reader picks a theme with the header toggle.

The source of truth is `src/styles/tokens.css`. Components read semantic tokens (`--bg`,
`--text`, `--accent`, ...), never the gray or indigo primitives, so a theme change is a
one-file change. CSS layers are declared in `src/styles/global.css` as
`tokens, base, layout, components, prose`; a later layer wins, so a rule in `components` overrides
the same selector in `layout` regardless of specificity.

## Colors

- **Neutrals** carry the whole interface: `--bg`, `--surface-sunken`, `--border`, `--border-strong`,
  `--text`, `--text-muted`, `--text-subtle`. Gray primitives have no hue.
- **Accent** is indigo and appears only on the current page (sidebar, table of contents), links,
  focus rings, the pager title, and the brand mark. `--accent` is `indigo-600` in light and
  `indigo-300` in dark.
- **Callout tones** (`--note-*`, `--tip-*`, `--warning-*`, `--danger-*`) exist only for the `Aside`
  component. They are the one place hue other than indigo is allowed.
- **Dark theme** is declared twice in `tokens.css` on purpose: inside
  `@media (prefers-color-scheme: dark)` guarded by `:root:not([data-theme='light'])`, and under
  `:root[data-theme='dark']`. Keep the two blocks identical.

### Named Rules

- **One accent.** No second brand color, no decorative amber or crimson.
- **Tokens only.** A raw hex outside `tokens.css` is a bug.

## Typography

One family for every piece of text, headings included: **Source Sans 3** (400, 600, 700). Code is
**JetBrains Mono** (400, 500). Both load from Google Fonts in `Layout.astro`.

- Page title `--text-3xl` (fluid, up to 2.375rem), section `--text-2xl`, subsection `--text-xl`,
  body `--text-md` (1.0625rem) at line height 1.7, lede `--text-lg`.
- Headings are weight 600 with `-0.012em` tracking; there are no uppercase eyebrow labels.
- Code blocks use `--text-sm` at the prose line height; inline code is `0.875em` on a sunken ground.

## Layout

The shell uses the whole viewport width; there is no centered container around it.

- **Home** (`src/pages/index.astro`): the version root, in the same shell but splash-style like nod's
  docs home. No sidebar, table of contents, or pager; `.home` is centered at 72rem. It
  holds a hero (title, one-line tagline, Install and "What is UX DataTables?" buttons), a titled PHP
  example (no screenshot exists, so no image), a "Start here" 2x2 grid of hand-picked links
  (`.home-card`), and an "Explore the docs" grid generated from `sections` in `src/nav.ts`
  (`.home-link-card`, real links with the global focus ring). Below 900px the docs bar and drawer
  still give access to the full navigation. The logo links to the docs root.
- **Header** (`.site-header`): sticky, full width, 3.5rem. A three-column grid so the search trigger
  stays centered: logo plus the version switcher (`.header-version`) on
  the left, the search trigger (`⌘K` on Apple platforms, `Ctrl K` elsewhere) in the middle, the
  GitHub link and the theme toggle on the right. No section links.
- **Sidebar** (`.doc-sidebar`): fixed to the left edge, 17rem, scrolls independently, shown from
  900px. Below that, a sticky section bar under the header opens the same navigation in a
  `<dialog>` drawer.
- **Table of contents** (`.doc-toc`): fixed to the right edge, 15rem, shown from 1200px and hidden
  below.
- **Reading column** (`.doc-article`): capped at `--prose-max` (50rem) and centered in the space the
  fixed columns leave, because `.doc-shell` reserves their width as padding.
- **Gutters** are 16px on narrow screens. Nothing may scroll the page horizontally: wide content
  scrolls inside its own container (`.table-scroll`, `pre`).
- The page footer is the prev/next pager plus an "Edit this page on GitHub" link and a
  "Last updated" date. The site has no global footer.

## Elevation & Depth

Flat. Structure comes from 1px borders. The only shadow is `--shadow-popover`, used by the search
dialog, the mobile drawer, and the skip link. Scrims use `--scrim`.

## Shapes

Radii are small: `--radius-sm` 0.25rem (kbd, inline code), `--radius-md` 0.5rem (buttons, blocks,
callouts, pager), `--radius-lg` 0.75rem (search dialog).

## Components

- **Header search trigger**: a sunken, bordered button with a magnifier, the word "Search", and a
  `<kbd>`. It opens the Pagefind `SearchDialog`; below 900px it collapses to an icon.
- **Version switcher** (`VersionSwitcher`): a native `<details>` next to the logo, labelled with the
  current version. The menu lists every version from `src/versions.ts`, each linking to the same
  page path in that version (a missing page lands on the 404). The current one has
  `aria-current` and a check; versions flagged `dev` carry a "dev" tag. Escape or a click outside
  closes it.
- **Version banner** (`.version-banner`): a slim accent-surface strip under the header on every page
  (404 included) of a version flagged `dev` in `src/versions.ts` ("in development") or of any older
  release that is not the default ("a previous version"). It links to the same page in the default
  version.
  Stable versions render nothing.
- **Theme toggle**: persists `light` or `dark` in `localStorage` (access wrapped in `try/catch`).
  An inline script in `<head>` applies the stored choice before first paint.
- **Sidebar (`DocsNav`)**: one native `<details>` per section from `src/nav.ts`; only the section
  holding the current page is open. Each group starts with a "Section index" link. The current
  page has an accent surface and a 1px accent left rule.
- **Table of contents (`Toc`)**: `h2` and `h3` of the page; the heading nearest the top is marked
  `aria-current`.
- **Code blocks**: emitted by the Shiki transformer in `astro.config.mjs`, which wraps each block
  in `.code-block` with a copy button and, when the fence has `title="..."`, a `.code-title` bar.
  The button is hidden until the page script reveals it, copies the block's text, and announces
  "Copied" in a `role="status"` element. Shiki's light and dark palettes are both emitted as custom
  properties and picked per theme; the ground is `--code-bg`.
- **Pager**: bordered previous/next links; the border turns accent on hover.
- **Edit link and last updated**: `src/site.ts` holds the repository URL and the edit branch
  (`editBranch`, the version being built, since each version's content lives on its own branch). The date is `git log -1 --format=%cI` per source file at build
  time and is omitted when git is unavailable or the clone is shallow.
- **Asides**: tinted surface, 1px border, icon, and a sentence-case title.
- **Tables, tabs, steps**: neutral borders; table header row on `--surface-sunken`; no zebra.

## Do's and Don'ts

### Do

- Link internal pages root-relative in MDX (`/build-tables/filters/`); `rehypeBaseLinks` adds the base.
- Put a `title="path/to/File.php"` on code fences that show a whole file.
- Check both themes and a 375px viewport before shipping a visual change.

### Don't

- Add a second typeface, a second accent, gradients, or decorative motion.
- Hand-edit colors outside `tokens.css`.
- Wrap the shell in a max-width container; only the reading column is capped.

## Versions

The site serves several documentation versions, listed in `src/versions.ts` (`versions`,
`defaultVersion`). Each version's content lives on the git branch of the same name (`1.x`, `2.x`);
the shell code is identical on every branch.

- **Build one version locally.** `DOCS_VERSION=1.x npm run build` (default `2.x`) builds with base
  `/ux-datatables/1.x`. `DOCS_OUT_DIR=dist-1x` writes it elsewhere, and the same variables apply to
  `npm run test:build`. `npm run dev` also honors `DOCS_VERSION`.
- **Deploy.** `.github/workflows/docs.yaml` builds every version from its branch and runs
  `scripts/assemble.mjs`, which copies each build under `<version>/`, adds the root redirect to the
  default version's home, the root `404.html` (which picks the version from the URL), a root
  `sitemap-index.xml`, and a redirect stub for every old unversioned URL.
- **Default and legacy versions.** `defaultVersion` (`2.x`) is served at the root and carries no
  banner. `legacyVersion` (`1.x`) is the version the site served before URLs were versioned: the
  stubs for old unversioned URLs are built from its pages and point at it.
- **Add a future 3.x as dev.** Add `{ id: '3.x', dev: true }` to `versions` (the switcher lists them
  in order) and add the `3.x` branch to the docs workflow. Its pages get the dev banner linking to
  the default version. At its release, move it to the default and drop its `dev` flag.
