export interface DocsVersion {
  /** Branch name, URL segment and label: `1.x` is served at `/ux-datatables/1.x/`. */
  id: string
  /** Not released yet: its pages carry a banner pointing readers at the default version's docs. */
  dev?: boolean
}

export const versions: DocsVersion[] = [{ id: '2.x' }, { id: '1.x' }]

/** Served at the site root. */
export const defaultVersion = '2.x'

/** The version the site served before URLs were versioned: old unversioned URLs redirect to it. */
export const legacyVersion = '1.x'

/** Each build documents one version; `DOCS_VERSION=1.x npm run build` builds the other. */
export const currentVersion = process.env.DOCS_VERSION ?? defaultVersion

if (!versions.some((version) => version.id === currentVersion)) {
  throw new Error(
    `Unknown DOCS_VERSION "${currentVersion}" (expected one of ${versions.map((v) => v.id).join(', ')}).`
  )
}
