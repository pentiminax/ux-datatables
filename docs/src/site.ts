import { execFileSync } from 'node:child_process'

export const repoUrl = 'https://github.com/pentiminax/ux-datatables'

/** Branch the "Edit this page" links point at. */
export const editBranch = '1.x'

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
