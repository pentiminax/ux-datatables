import { execFileSync } from 'node:child_process'
import { currentVersion } from './versions.ts'

export const repoUrl = 'https://github.com/pentiminax/ux-datatables'

/** Where the whole site is served from; each version lives one level below. */
export const siteBase = '/ux-datatables'

/** Branch the "Edit this page" links point at: each version's content lives on its own branch. */
export const editBranch = currentVersion

/** Where the site root lands; `astro.config.mjs` redirects `/` here. */
export const homeSlug = 'getting-started/introduction'

export function editUrl(filePath: string): string {
  return `${repoUrl}/edit/${editBranch}/docs/${filePath}`
}

function git(args: string[]): string | undefined {
  try {
    return execFileSync('git', args, {
      encoding: 'utf8',
      stdio: ['ignore', 'pipe', 'ignore'],
    }).trim()
  } catch {
    return undefined
  }
}

let shallow: boolean | undefined

/**
 * ISO date of the last commit touching the file, or undefined when git cannot
 * tell. A shallow clone reports its single commit for every file, so it counts
 * as "cannot tell" rather than printing a wrong date.
 */
export function lastUpdated(filePath: string): string | undefined {
  shallow ??= git(['rev-parse', '--is-shallow-repository']) !== 'false'
  if (shallow) return undefined

  return git(['log', '-1', '--format=%cI', '--', filePath]) || undefined
}
