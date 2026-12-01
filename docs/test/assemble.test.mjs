import assert from 'node:assert/strict'
import { execFileSync } from 'node:child_process'
import { existsSync, mkdirSync, mkdtempSync, readFileSync, writeFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { dirname, join } from 'node:path'
import test from 'node:test'
import { fileURLToPath } from 'node:url'

const script = join(dirname(fileURLToPath(import.meta.url)), '../scripts/assemble.mjs')

function fakeBuild(root, version, pages) {
  const dist = join(root, `dist-${version}`)

  for (const page of ['404.html', 'index.html', ...pages.map((page) => `${page}index.html`)]) {
    mkdirSync(dirname(join(dist, page)), { recursive: true })
    writeFileSync(join(dist, page), `<html>${version} ${page}</html>`)
  }
  mkdirSync(join(dist, 'pagefind'))
  writeFileSync(join(dist, 'pagefind/index.html'), 'not a page')

  return dist
}

test('assembling two builds serves both, redirects the root and the legacy URLs', () => {
  const root = mkdtempSync(join(tmpdir(), 'assemble-'))
  const out = join(root, 'site')
  const legacy = fakeBuild(root, '1.x', ['build-tables/filters/', 'guide/filters/'])
  const current = fakeBuild(root, '2.x', ['build-tables/filters/'])

  execFileSync('node', [script, out, `1.x=${legacy}`, `2.x=${current}`])

  const read = (path) => readFileSync(join(out, path), 'utf8')

  assert.match(read('index.html'), /url=\/ux-datatables\/2\.x\//)
  assert.match(read('404.html'), /2\.x 404\.html/)
  assert.match(read('1.x/build-tables/filters/index.html'), /1\.x/)
  assert.match(read('2.x/build-tables/filters/index.html'), /2\.x/)

  for (const legacy of ['build-tables/filters', 'guide/filters']) {
    const stub = read(`${legacy}/index.html`)

    assert.match(stub, new RegExp(`url=/ux-datatables/1\\.x/${legacy}/`))
    assert.match(
      stub,
      /rel="canonical" href="https:\/\/pentiminax\.github\.io\/ux-datatables\/1\.x\//
    )
    assert.match(stub, /location\.hash/)
  }

  assert.equal(existsSync(join(out, 'pagefind/index.html')), false, 'search bundles are not pages')
  assert.match(read('sitemap-index.xml'), /ux-datatables\/2\.x\/sitemap-index\.xml/)
})

test('assembling without the default or the legacy version fails', () => {
  const root = mkdtempSync(join(tmpdir(), 'assemble-'))
  const builds = { '1.x': fakeBuild(root, '1.x', []), '2.x': fakeBuild(root, '2.x', []) }

  for (const [missing, kept] of [
    ['2.x', '1.x'],
    ['1.x', '2.x'],
  ]) {
    assert.throws(
      () =>
        execFileSync('node', [script, join(root, 'site'), `${kept}=${builds[kept]}`], {
          stdio: 'pipe',
        }),
      missing
    )
  }
})
