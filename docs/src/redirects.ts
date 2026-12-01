/** Old path to new path, both without the base and with a trailing slash. */
export const redirects: Record<string, string> = {
  '/guide/': '/build-tables/',
  '/guide/security/': '/getting-started/security/',
  '/recipes/filters/': '/build-tables/filters/',
}

for (const page of [
  'usage',
  'configuration',
  'options',
  'client-side-processing',
  'server-side-processing',
  'filters',
  'styling',
  'testing',
  'package-loading',
]) {
  redirects[`/guide/${page}/`] = `/build-tables/${page}/`
}
