import assert from 'node:assert/strict'
import { readFile, readdir } from 'node:fs/promises'
import { existsSync } from 'node:fs'
import test from 'node:test'

const dist = new URL('../dist/', import.meta.url)

async function readDistFile(path) {
  return readFile(new URL(path, dist), 'utf8')
}

/** Every documentation page, in sidebar order. */
const docRoutes = [
  'getting-started/introduction/',
  'getting-started/installation/',
  'getting-started/quick-start/',
  'getting-started/first-server-side-table/',
  'getting-started/security/',
  'getting-started/ai-assisted-development/',
  'features/overview/',
  'features/when-to-use-what/',
  'features/bulk-actions/',
  'recipes/',
  'recipes/client-side-inline/',
  'recipes/doctrine-server-side/',
  'recipes/filters/',
  'recipes/actions-csrf-voter/',
  'recipes/money-column/',
  'recipes/mercure-live-update/',
  'guide/usage/',
  'guide/configuration/',
  'guide/options/',
  'guide/styling/',
  'guide/filters/',
  'guide/client-side-processing/',
  'guide/server-side-processing/',
  'columns/overview/',
  'columns/text-column/',
  'columns/number-column/',
  'columns/money-column/',
  'columns/date-column/',
  'columns/boolean-column/',
  'columns/choice-column/',
  'columns/email-column/',
  'columns/url-column/',
  'columns/image-column/',
  'columns/icon-column/',
  'columns/template-column/',
  'columns/action-column/',
  'extensions/',
  'extensions/buttons/',
  'extensions/col-reorder/',
  'extensions/column-control/',
  'extensions/combining-extensions/',
  'extensions/fixed-columns/',
  'extensions/fixed-header/',
  'extensions/keytable/',
  'extensions/responsive/',
  'extensions/row-group/',
  'extensions/scroller/',
  'extensions/search-builder/',
  'extensions/select/',
  'integrations/api-platform/',
  'integrations/mercure/',
  'reference/abstract-datatable/',
  'reference/datatable/',
  'reference/datatable-request/',
  'reference/filters/',
  'reference/attributes/',
  'reference/edit-modal/',
  'reference/data-providers-row-mappers/',
  'reference/query-filters/',
  'reference/search-strategies/',
  'reference/custom-exporters/',
  'reference/enums/',
  'reference/maker/',
  'reference/profiler/',
]

/** `recipes` and `extensions` are authored hub pages, so they are not generated. */
const sectionRoutes = [
  'getting-started/',
  'features/',
  'guide/',
  'columns/',
  'integrations/',
  'reference/',
]

test('every route is built', async () => {
  assert.equal(existsSync(dist), true, 'run npm run build before npm run test:build')
  assert.equal(docRoutes.length, 64)

  for (const route of [...docRoutes, ...sectionRoutes]) {
    assert.equal(existsSync(new URL(`${route}index.html`, dist)), true, `missing ${route}`)
  }

  assert.equal(existsSync(new URL('404.html', dist)), true)
})

test('the site is addressed from its GitHub Pages sub-path', async () => {
  const sitemap = await readDistFile('sitemap-index.xml')
  const pages = await Promise.all(docRoutes.map((route) => readDistFile(`${route}index.html`)))
  const output = pages.join('\n')

  assert.match(sitemap, /https:\/\/pentiminax\.github\.io\/ux-datatables\//)

  // MDX authors link root-relative; rehypeBaseLinks adds the base at build time.
  assert.doesNotMatch(
    output,
    /href="\/(getting-started|features|recipes|guide|columns|extensions|integrations|reference)\//
  )
})

test('search ships and loads without a Vite preload', async () => {
  const security = await readDistFile('getting-started/security/index.html')
  const pagefindFiles = await readdir(new URL('pagefind/', dist))

  assert.ok(pagefindFiles.includes('pagefind.js'))
  assert.match(security, /<dialog class="search-dialog"/)
  assert.match(security, /data-search-input/)
  assert.match(security, /data-pagefind-body/)
  // Pagefind is imported through a runtime path, so Vite must not have rewritten it.
  assert.match(security, /location\.origin/)
  assert.doesNotMatch(security, /__VITE_PRELOAD__/)
})

test('every documentation page carries the reading chrome', async () => {
  const pages = await Promise.all(docRoutes.map((route) => readDistFile(`${route}index.html`)))

  for (const [i, page] of pages.entries()) {
    const route = docRoutes[i]

    assert.match(page, /aria-label="Breadcrumb"/, `${route} has no breadcrumb`)
    assert.match(page, /<dialog class="docs-drawer"/, `${route} has no mobile drawer`)
    assert.match(page, /aria-label="Documentation navigation"/, `${route} has no nav`)
    assert.match(page, /aria-label="Previous and next pages"/, `${route} has no pager`)
    assert.match(page, /Edit this page on GitHub/, `${route} has no edit link`)
    assert.match(page, /aria-label="Switch to (dark|light) theme"/, `${route} has no theme toggle`)
    // The frontmatter title is the only h1 — no page repeats it in its body.
    assert.equal(page.match(/<h1[\s>]/g).length, 1, `${route} does not have exactly one h1`)
  }

  const first = pages[0]
  const last = pages.at(-1)

  assert.doesNotMatch(first, /pager-prev/, 'the first page must not offer a previous link')
  assert.doesNotMatch(last, /pager-next/, 'the last page must not offer a next link')
})

test('row-group is reachable, not only built', async () => {
  // It shipped as an orphan page: present on disk, absent from the sidebar and
  // skipped by the pager. The navigation is derived from the collection now.
  const rowGroup = await readDistFile('extensions/row-group/index.html')

  assert.match(rowGroup, /pager-prev"[^>]*href="[^"]*extensions\/responsive\//)
  assert.match(rowGroup, /pager-next"[^>]*href="[^"]*extensions\/scroller\//)
  assert.match(rowGroup, /docs-nav[\s\S]*extensions\/row-group\//)
})

test('headings are anchored', async () => {
  const installation = await readDistFile('getting-started/installation/index.html')

  assert.match(installation, /<a class="heading-anchor"[^>]*href="#/)
  assert.match(installation, /aria-label="Link to this section"/)
})

test('section index pages list their own pages', async () => {
  const columns = await readDistFile('columns/index.html')

  assert.match(columns, /<h1>Columns<\/h1>/)
  assert.match(columns, /href="\/ux-datatables\/columns\/money-column\/"/)
  assert.match(columns, /href="\/ux-datatables\/columns\/action-column\/"/)
})

test('the site root lands on the introduction', async () => {
  const index = await readDistFile('index.html')

  assert.match(index, /url=\/ux-datatables\/getting-started\/introduction\//)
  assert.match(
    index,
    /rel="canonical" href="https:\/\/pentiminax\.github\.io\/ux-datatables\/getting-started\/introduction\/"/
  )
})

test('the header carries the logo, search, GitHub and the theme toggle', async () => {
  const page = await readDistFile('guide/usage/index.html')
  const header = page.match(/<header class="site-header">[\s\S]*?<\/header>/)[0]

  assert.match(header, /class="brand" href="\/ux-datatables\/getting-started\/introduction\/"/)
  assert.match(header, /<button class="search-trigger"[^>]*data-search-trigger/)
  assert.match(header, /data-search-shortcut/)
  assert.match(header, /href="https:\/\/github\.com\/pentiminax\/ux-datatables"/)
  assert.match(header, /data-theme-toggle/)
  assert.match(header, /class="header-version"/)
  assert.doesNotMatch(header, /top-nav/)
})

test('the sidebar opens only the section holding the current page', async () => {
  const page = await readDistFile('guide/usage/index.html')
  const open = [
    ...page.matchAll(/<details class="docs-nav-group" open>\s*<summary[^>]*>([^<]+)</g),
  ].map((match) => match[1])

  // The sidebar and the mobile drawer render the same navigation.
  assert.deepEqual(open, ['Guide', 'Guide'])
  assert.match(page, /aria-current="page"[^>]*>Usage</)
})

test('code blocks get a copy button and an optional title bar', async () => {
  const page = await readDistFile('getting-started/quick-start/index.html')

  assert.match(page, /<button class="copy-code" type="button" aria-label="Copy code"/)
  assert.match(page, /<div class="code-title">src\/DataTables\/UsersDataTable\.php<\/div><pre/)
  // Every block is framed, titled or not.
  assert.equal(page.match(/<pre /g).length, page.match(/<div class="code-block">/g).length)
})

test('pages link to their source and show when it last changed', async () => {
  const page = await readDistFile('guide/usage/index.html')

  assert.match(
    page,
    /href="https:\/\/github\.com\/pentiminax\/ux-datatables\/edit\/1\.x\/docs\/src\/content\/docs\/guide\/usage\.mdx"/
  )
  // Only asserted where git history exists: a shallow clone must print nothing.
  if (!page.includes('Last updated')) return
  assert.match(page, /Last updated <time datetime="\d{4}-\d{2}-\d{2}T/)
})

test('the 404 page is a real page', async () => {
  const notFound = await readDistFile('404.html')

  assert.match(notFound, /<h1>/)
  assert.match(notFound, /href="\/ux-datatables\/getting-started\/"/)
})

test('the design tokens ship and no sibling UX package leaked in', async () => {
  const assetFiles = await readdir(new URL('_astro/', dist))
  const css = (
    await Promise.all(
      assetFiles
        .filter((file) => file.endsWith('.css'))
        .map((file) => readDistFile(`_astro/${file}`))
    )
  ).join('\n')

  assert.match(css, /--accent:/)
  // Tailwind is gone: no utility layer, and colors come from tokens only.
  assert.doesNotMatch(css, /--tw-/)
  assert.doesNotMatch(css, /ux-driver|ux-sweet-alert/)
})
