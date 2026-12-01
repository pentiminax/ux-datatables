export interface DocsVersion {
  /** Branch name, URL segment and label: `1.x` is served at `/ux-datatables/1.x/`. */
  id: string
  /** Not released yet: its pages carry a banner pointing readers at the stable docs. */
  dev?: boolean
}

export const versions: DocsVersion[] = [{ id: '1.x' }, { id: '2.x', dev: true }]

/** Served at the site root. Switch to '2.x' (and drop its `dev` flag) at the 2.0 release. */
export const defaultVersion = '1.x'

/** Each build documents one version; `DOCS_VERSION=2.x npm run build` builds the other. */
export const currentVersion = process.env.DOCS_VERSION ?? defaultVersion

if (!versions.some((version) => version.id === currentVersion)) {
  throw new Error(
    `Unknown DOCS_VERSION "${currentVersion}" (expected one of ${versions.map((v) => v.id).join(', ')}).`
  )
}
