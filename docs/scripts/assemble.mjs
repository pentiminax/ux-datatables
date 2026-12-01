/**
 * Assembles the per-version builds into the one site GitHub Pages serves.
 *
 *   node scripts/assemble.mjs <outDir> 1.x=<dist of 1.x> 2.x=<dist of 2.x>
 *
 * Writes <outDir>/<version>/ for each build, the root redirect to the default
 * version, the root 404.html, a sitemap index, and one redirect stub per page
 * of the legacy version at its old, unversioned URL.
 */
import { cpSync, mkdirSync, readdirSync, rmSync, writeFileSync, existsSync } from 'node:fs'
import { dirname, join, relative } from 'node:path'
import { siteBase } from '../src/site.ts'
import { defaultVersion, legacyVersion } from '../src/versions.ts'

export const siteOrigin = 'https://pentiminax.github.io'

const redirectPage = (target) => {
  const url = `${siteOrigin}${target}`

  return `<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8" />
    <title>Redirecting</title>
    <link rel="canonical" href="${url}" />
    <meta http-equiv="refresh" content="0;url=${target}" />
    <script>
      location.replace(${JSON.stringify(target)} + location.hash)
    </script>
  </head>
  <body>
    <a href="${target}">Redirecting to ${url}</a>
  </body>
</html>
`
}

/** Every `**\/index.html` of a build, as a path like `build-tables/filters/`. */
function pagePaths(dist, directory = dist) {
  return readdirSync(directory, { withFileTypes: true }).flatMap((entry) => {
    const path = join(directory, entry.name)

    if (entry.isDirectory())
      return ['pagefind', '_astro'].includes(entry.name) ? [] : pagePaths(dist, path)
    if (entry.name !== 'index.html' || directory === dist) return []

    return [`${relative(dist, dirname(path))}/`]
  })
}

function write(file, contents) {
  mkdirSync(dirname(file), { recursive: true })
  writeFileSync(file, contents)
}

export function assemble(out, builds) {
  const dists = Object.fromEntries(builds)

  for (const [role, version] of [
    ['default', defaultVersion],
    ['legacy', legacyVersion],
  ]) {
    if (!dists[version]) throw new Error(`The ${role} version ${version} has no build to assemble.`)
  }

  rmSync(out, { recursive: true, force: true })

  for (const [version, dist] of builds) {
    if (!existsSync(dist)) throw new Error(`Build output for ${version} not found: ${dist}`)
    cpSync(dist, join(out, version), { recursive: true })
  }

  const home = `${siteBase}/${defaultVersion}/`
  write(join(out, 'index.html'), redirectPage(home))
  cpSync(join(dists[defaultVersion], '404.html'), join(out, '404.html'))

  write(
    join(out, 'sitemap-index.xml'),
    `<?xml version="1.0" encoding="UTF-8"?>
<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
${builds
  .map(
    ([version]) =>
      `  <sitemap><loc>${siteOrigin}${siteBase}/${version}/sitemap-index.xml</loc></sitemap>`
  )
  .join('\n')}
</sitemapindex>
`
  )

  for (const path of pagePaths(dists[legacyVersion])) {
    write(join(out, path, 'index.html'), redirectPage(`${siteBase}/${legacyVersion}/${path}`))
  }
}

if (import.meta.url === `file://${process.argv[1]}`) {
  const [out, ...pairs] = process.argv.slice(2)
  const builds = pairs.map((pair) => pair.split(/=(.*)/s).slice(0, 2))

  if (!out || builds.length === 0 || builds.some(([, dist]) => !dist)) {
    console.error('Usage: assemble.mjs <outDir> <version>=<distDir>...')
    process.exit(1)
  }

  assemble(out, builds)
}
