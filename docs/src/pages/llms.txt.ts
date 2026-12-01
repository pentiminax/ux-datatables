import type { APIRoute } from 'astro'
import { getDocsNavSections, withBase } from '../nav'

export const GET: APIRoute = async ({ site }) => {
  const groups = await getDocsNavSections()
  const absolute = (slug: string) => new URL(withBase(`${slug}/`), site).href

  const lines = [
    '# UX DataTables',
    '',
    '> A Symfony UX bundle that renders DataTables.net tables from a PHP class, with client-side and Doctrine server-side processing.',
    '',
    ...groups.flatMap(({ section, items }) => [
      `## ${section.title}`,
      '',
      ...items.map((item) => `- [${item.title}](${absolute(item.slug)}): ${item.description}`),
      '',
    ]),
  ]

  return new Response(lines.join('\n'), {
    headers: { 'Content-Type': 'text/plain; charset=utf-8' },
  })
}
