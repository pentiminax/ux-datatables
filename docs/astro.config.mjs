import { defineConfig } from 'astro/config'
import { unified } from '@astrojs/markdown-remark'
import mdx from '@astrojs/mdx'
import sitemap from '@astrojs/sitemap'
import rehypeAutolinkHeadings from 'rehype-autolink-headings'
import rehypeSlug from 'rehype-slug'
import { homeSlug, siteBase } from './src/site.ts'
import { redirects } from './src/redirects.ts'
import { currentVersion } from './src/versions.ts'

const base = `${siteBase}/${currentVersion}`

/** Depth-first map over every element node, replacing whatever the visitor returns. */
function mapElements(tree, visit) {
  const walk = (node) => {
    if (!Array.isArray(node.children)) return

    node.children = node.children.map((child) => {
      walk(child)

      return child.type === 'element' ? visit(child) : child
    })
  }

  walk(tree)
}

/**
 * Markdown pipe tables render a bare `<table>`, which cannot scroll on narrow
 * viewports. Wrap every one in a labelled scroll container.
 */
function rehypeWrapTables() {
  return (tree) =>
    mapElements(tree, (node) =>
      node.tagName === 'table'
        ? {
            type: 'element',
            tagName: 'div',
            properties: {
              className: ['table-scroll'],
              tabindex: '0',
              role: 'region',
              ariaLabel: 'Table, scrollable',
            },
            children: [node],
          }
        : node
    )
}

/**
 * The site is served from a sub-path on GitHub Pages, but `base` is a build
 * setting no author should have to repeat in prose. Pages link with root-relative
 * hrefs (`/reference/filters/`) and this rewrites them on the way out.
 */
function rehypeBaseLinks() {
  return (tree) =>
    mapElements(tree, (node) => {
      const href = node.properties?.href

      if (
        node.tagName === 'a' &&
        typeof href === 'string' &&
        href.startsWith('/') &&
        !href.startsWith(`${base}/`)
      ) {
        node.properties.href = `${base}${href}`
      }

      return node
    })
}

const element = (tagName, properties, children = []) => ({
  type: 'element',
  tagName,
  properties,
  children,
})

/**
 * Wraps every highlighted block in a frame carrying the copy button and, when
 * the fence meta has one, a title bar: ```php title="src/DataTable/UserTable.php"
 */
const codeBlockTransformer = {
  name: 'code-block-frame',
  root(root) {
    const pre = root.children[0]
    if (pre?.type !== 'element') return

    const meta = this.options.meta
    const raw = typeof meta === 'string' ? meta : (meta?.__raw ?? '')
    const match = /\btitle=(?:"([^"]*)"|'([^']*)')/.exec(raw)
    const title = match ? (match[1] ?? match[2]) : ''

    root.children = [
      element('div', { className: ['code-block'] }, [
        ...(title
          ? [element('div', { className: ['code-title'] }, [{ type: 'text', value: title }])]
          : []),
        pre,
        element('button', {
          className: ['copy-code'],
          type: 'button',
          ariaLabel: 'Copy code',
          hidden: true,
        }),
        element('span', { className: ['copy-status'], role: 'status' }),
      ]),
    ]
  },
}

const rehypePlugins = [
  rehypeSlug,
  [
    rehypeAutolinkHeadings,
    {
      behavior: 'append',
      properties: {
        class: 'heading-anchor',
        ariaLabel: 'Link to this section',
      },
      // The glyph lives in CSS: a text node here would end up inside the heading
      // text Astro hands to the table of contents ("Trusted HTML#").
      content: [],
    },
  ],
  rehypeWrapTables,
  rehypeBaseLinks,
]

export default defineConfig({
  site: 'https://pentiminax.github.io',
  base,
  output: 'static',
  outDir: process.env.DOCS_OUT_DIR ?? 'dist',
  trailingSlash: 'always',
  redirects: {
    '/': `${base}/${homeSlug}/`,
    ...Object.fromEntries(Object.entries(redirects).map(([from, to]) => [from, `${base}${to}`])),
  },
  integrations: [mdx(), sitemap()],
  markdown: {
    shikiConfig: {
      themes: {
        light: 'github-light',
        dark: 'github-dark',
      },
      defaultColor: false,
      transformers: [codeBlockTransformer],
    },
    processor: unified({
      rehypePlugins,
    }),
  },
})
