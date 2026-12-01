import assert from 'node:assert/strict'
import { readFile, readdir } from 'node:fs/promises'
import { existsSync } from 'node:fs'
import test from 'node:test'

import { defaultVersion, versions } from '../src/versions.ts'

const version = process.env.DOCS_VERSION ?? defaultVersion
const isDev = versions.find((candidate) => candidate.id === version).dev === true
const base = `/ux-datatables/${version}/`
const dist = new URL(`../${process.env.DOCS_OUT_DIR ?? 'dist'}/`, import.meta.url)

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
  'recipes/actions-csrf-voter/',
  'recipes/money-column/',
  'recipes/mercure-live-update/',
  'build-tables/usage/',
  'build-tables/configuration/',
  'build-tables/options/',
  'build-tables/styling/',
  'build-tables/filters/',
  'build-tables/client-side-processing/',
  'build-tables/server-side-processing/',
  'build-tables/testing/',
  'build-tables/package-loading/',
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
  'build-tables/',
  'columns/',
  'integrations/',
  'reference/',
]

test('every route is built', async () => {
  assert.equal(existsSync(dist), true, 'run npm run build before npm run test:build')
  assert.equal(docRoutes.length, 65)

  for (const route of [...docRoutes, ...sectionRoutes]) {
    assert.equal(existsSync(new URL(`${route}index.html`, dist)), true, `missing ${route}`)
  }

  assert.equal(existsSync(new URL('404.html', dist)), true)
})

test('the site is addressed from its GitHub Pages sub-path', async () => {
  const sitemap = await readDistFile('sitemap-index.xml')
  const pages = await Promise.all(docRoutes.map((route) => readDistFile(`${route}index.html`)))
  const output = pages.join('\n')

  assert.ok(sitemap.includes(`https://pentiminax.github.io${base}`))

  // MDX authors link root-relative; rehypeBaseLinks adds the base at build time.
  assert.doesNotMatch(
    output,
    /href="\/(getting-started|features|recipes|build-tables|columns|extensions|integrations|reference)\//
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
  assert.match(columns, new RegExp(`href="${base}columns/money-column/"`))
  assert.match(columns, new RegExp(`href="${base}columns/action-column/"`))
})

test('the version root is the docs home, not a redirect', async () => {
  const home = await readDistFile('index.html')

  assert.doesNotMatch(home, /http-equiv="refresh"/)
  assert.equal(home.match(/<h1[\s>]/g).length, 1)
  assert.match(home, /<h1>UX DataTables docs<\/h1>/)
  assert.match(home, new RegExp(`class="button" href="${base}getting-started/installation/"`))
  assert.match(home, new RegExp(`href="${base}getting-started/introduction/"`))
  assert.match(home, /<dialog class="docs-drawer"/)
  assert.doesNotMatch(home, /class="doc-(sidebar|toc)"|pager-|Edit this page/)

  const startHere = home.match(/id="start-here">[\s\S]*?id="explore">/)[0]

  for (const slug of [
    'getting-started/quick-start/',
    'build-tables/filters/',
    'reference/maker/',
  ]) {
    assert.ok(startHere.includes(`href="${base}${slug}"`), `start here lacks ${slug}`)
  }

  const explore = home.slice(home.indexOf('id="explore">'))

  for (const id of [...sectionRoutes, 'recipes/', 'extensions/']) {
    assert.ok(explore.includes(`href="${base}${id}"`), `no card for ${id}`)
  }
})

test('the header carries the logo, search, GitHub and the theme toggle', async () => {
  const page = await readDistFile('build-tables/usage/index.html')
  const header = page.match(/<header class="site-header">[\s\S]*?<\/header>/)[0]

  assert.ok(header.includes(`class="brand" href="${base}"`))
  assert.match(header, /<button class="search-trigger"[^>]*data-search-trigger/)
  assert.match(header, /data-search-shortcut/)
  assert.match(header, /href="https:\/\/github\.com\/pentiminax\/ux-datatables"/)
  assert.match(header, /data-theme-toggle/)
  assert.match(header, /class="header-version"/)
  assert.doesNotMatch(header, /top-nav/)
})

test('the sidebar opens only the section holding the current page', async () => {
  const page = await readDistFile('build-tables/usage/index.html')
  const open = [
    ...page.matchAll(/<details class="docs-nav-group" open>\s*<summary[^>]*>([^<]+)</g),
  ].map((match) => match[1])

  // The sidebar and the mobile drawer render the same navigation.
  assert.deepEqual(open, ['Build tables', 'Build tables'])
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
  const page = await readDistFile('build-tables/usage/index.html')

  assert.ok(
    page.includes(
      `href="https://github.com/pentiminax/ux-datatables/edit/${version}/docs/src/content/docs/build-tables/usage.mdx"`
    )
  )
  // Only asserted where git history exists: a shallow clone must print nothing.
  if (!page.includes('Last updated')) return
  assert.match(page, /Last updated <time datetime="\d{4}-\d{2}-\d{2}T/)
})

test('the 404 page is a real page', async () => {
  const notFound = await readDistFile('404.html')

  assert.match(notFound, /<h1>/)
  assert.ok(notFound.includes(`href="${base}getting-started/"`))
  assert.match(notFound, new RegExp(`data-version-link="current" href="${base}"`))
  // GitHub Pages serves this one file for every version, so it re-aims its links itself.
  assert.match(notFound, /data-version-link="current"/)
  assert.match(notFound, /data-version-link="other"/)
})

test('the version switcher links to the same page in every version', async () => {
  const page = await readDistFile('columns/money-column/index.html')
  const menu = page.match(/<ul class="version-menu">[\s\S]*?<\/ul>/)[0]

  for (const { id, dev } of versions) {
    assert.ok(
      menu.includes(`href="/ux-datatables/${id}/columns/money-column/"`),
      `no link to ${id}`
    )
    if (dev)
      assert.match(
        menu,
        new RegExp(`${id.replace('.', '\\.')}</span><span class="version-tag">dev`)
      )
  }

  assert.match(
    menu,
    new RegExp(`aria-current="true"[^>]*><span>${version.replace('.', '\\.')}</span>`)
  )
})

test('only a development or previous version carries the banner', async () => {
  const page = await readDistFile('columns/money-column/index.html')

  if (!isDev && version === defaultVersion) return assert.doesNotMatch(page, /version-banner/)

  if (!isDev) {
    assert.match(
      page,
      new RegExp(
        `You’re reading UX DataTables ${version.replace('.', '\\.')}, a previous version\\.`
      )
    )
    assert.ok(page.includes(`href="/ux-datatables/${defaultVersion}/columns/money-column/"`))
    return assert.match(
      page,
      new RegExp(`View ${defaultVersion.replace('.', '\\.')} of this page\\.`)
    )
  }

  assert.match(page, /You are reading the docs for 2\.x, which is in development\./)
  assert.ok(page.includes(`href="/ux-datatables/${defaultVersion}/columns/money-column/"`))
  assert.match(
    page,
    new RegExp(`Switch to the stable ${defaultVersion.replace('.', '\\.')} docs\\.`)
  )
})

test('llms.txt lists every page with its absolute URL', async () => {
  const llms = await readDistFile('llms.txt')
  const origin = `https://pentiminax.github.io${base}`

  assert.match(llms, /^# UX DataTables\n\n> /)
  assert.match(llms, /^## Get started$/m)
  assert.ok(llms.match(/^- \[/gm).length >= docRoutes.length)
  assert.match(llms, new RegExp(`^- \\[[^\\]]+\\]\\(${origin}columns/money-column/\\): .+$`, 'm'))
})

test('search is indexed under the versioned base', async () => {
  const entries = await readdir(new URL('pagefind/fragment/', dist))

  assert.ok(entries.length > 0)
  assert.match(
    await readDistFile('columns/money-column/index.html'),
    new RegExp(`data-base-url="${base}"`)
  )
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

async function htmlFiles(directory = dist) {
  const found = []

  for (const entry of await readdir(directory, { withFileTypes: true })) {
    const path = new URL(entry.name + (entry.isDirectory() ? '/' : ''), directory)

    if (entry.isDirectory()) found.push(...(await htmlFiles(path)))
    else if (entry.name.endsWith('.html')) found.push(path)
  }

  return found
}

const isRedirectStub = (html) => /http-equiv="refresh"/.test(html)

test('every internal link and anchor resolves, and none goes through a redirect', async () => {
  const pages = new Map()

  for (const file of await htmlFiles()) {
    pages.set(file.pathname, await readFile(file, 'utf8'))
  }

  const problems = []
  let checked = 0

  const resolve = (path) => {
    const candidates = path.endsWith('/') ? [`${path}index.html`] : [path, `${path}/index.html`]

    return candidates.map((candidate) => new URL(candidate.slice(base.length), dist).pathname)
  }

  for (const [file, html] of pages) {
    if (isRedirectStub(html)) continue

    for (const [, href] of html.matchAll(/\shref="([^"]*)"/g)) {
      const isSamePage = href.startsWith('#') && href.length > 1
      if (!isSamePage && !href.startsWith(base)) continue

      checked++
      if (/\.[a-z0-9]+$/i.test(href.split(/[?#]/)[0]) && !href.includes('.html')) {
        if (!existsSync(new URL(href.split(/[?#]/)[0].slice(base.length), dist))) {
          problems.push(`${file.slice(dist.pathname.length)}: ${href} does not exist`)
        }
        continue
      }
      const [target, fragment] = href.replace(/\?[^#]*/, '').split('#')
      const targetFile = isSamePage ? file : resolve(target).find((path) => pages.has(path))
      const from = file.slice(dist.pathname.length)

      if (!targetFile) {
        problems.push(`${from}: ${href} does not exist`)
        continue
      }

      const targetHtml = pages.get(targetFile)

      if (isRedirectStub(targetHtml)) {
        problems.push(`${from}: ${href} is a redirect`)
      } else if (fragment && !targetHtml.includes(`id="${decodeURIComponent(fragment)}"`)) {
        problems.push(`${from}: ${href} has no matching anchor`)
      }
    }
  }

  assert.ok(checked > 500, `only ${checked} links checked`)
  assert.deepEqual(problems, [])
})

test('moved pages keep redirecting from their old URL', async () => {
  const guide = await readDistFile('guide/index.html')
  const security = await readDistFile('guide/security/index.html')
  const filtersRecipe = await readDistFile('recipes/filters/index.html')

  assert.ok(guide.includes(`url=${base}build-tables/`))
  assert.ok(security.includes(`url=${base}getting-started/security/`))
  assert.ok(filtersRecipe.includes(`url=${base}build-tables/filters/`))
})
