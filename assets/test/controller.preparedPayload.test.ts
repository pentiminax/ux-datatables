import { Application } from '@hotwired/stimulus'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { loadDataTableLibrary } from '../src/functions/loadDataTableLibrary.js'

vi.mock('../src/functions/loadDataTableLibrary.js', () => ({
    loadDataTableLibrary: vi.fn(),
}))

vi.mock('../src/functions/mercureSubscription.js', () => ({
    createMercureSubscription: vi.fn(() => ({ close: vi.fn() })),
}))

const builtPayloads: any[] = []
const highlighterColumns: unknown[][] = []

vi.mock('../src/functions/highlightUpdates.js', async (importOriginal) => {
    const actual = await importOriginal<typeof import('../src/functions/highlightUpdates.js')>()

    return {
        ...actual,
        UpdateHighlighter: class {
            constructor(_table: unknown, _config: unknown, columns: unknown[]) {
                highlighterColumns.push(columns)
            }
            arm() {}
            diff() {}
            destroy() {}
        },
    }
})

import DatatableController from '../src/coreController.js'

describe('datatable controller prepared payload', () => {
    let application: Application

    beforeEach(() => {
        highlighterColumns.length = 0
        builtPayloads.length = 0
        const initialized = new WeakSet<Element>()
        const built = new WeakMap<Element, object>()

        function MockDataTable(this: void, element: Element, payload: unknown) {
            builtPayloads.push(payload)
            initialized.add(element)
            const instance = { destroy: vi.fn(), on: vi.fn() }
            built.set(element, instance)
            return instance
        }
        MockDataTable.feature = { register: vi.fn() }
        MockDataTable.render = { select: () => () => '' }
        MockDataTable.isDataTable = (element: Element) => initialized.has(element)
        MockDataTable.Api = class {
            constructor(element: Element) {
                return built.get(element) as object
            }
        }

        vi.mocked(loadDataTableLibrary).mockResolvedValue(MockDataTable as never)

        application = Application.start()
        application.register('datatable', DatatableController)
    })

    afterEach(() => {
        application.stop()
        document.body.innerHTML = ''
    })

    it('keeps the checkbox column in the highlighter columns after a reconnect', async () => {
        const table = document.createElement('table')
        table.setAttribute('data-controller', 'datatable')
        table.setAttribute(
            'data-datatable-view-value',
            JSON.stringify({
                columns: [{ data: 'name', title: 'Name' }],
                styleFramework: 'dt',
                select: { withCheckbox: true },
                highlight: {},
                mercure: { hubUrl: 'https://hub.example/.well-known/mercure', topics: ['/u'] },
            })
        )
        document.body.appendChild(table)
        await settle()

        expect(highlighterColumns).toHaveLength(1)
        expect(highlighterColumns[0]).toHaveLength(2)

        table.remove()
        await settle()
        document.body.appendChild(table)
        await settle()

        expect(highlighterColumns).toHaveLength(2)
        expect(highlighterColumns[1]).toHaveLength(2)
    })

    it('closes an open filter popover when the controller disconnects', async () => {
        const table = document.createElement('table')
        table.setAttribute('data-controller', 'datatable')
        table.setAttribute(
            'data-datatable-view-value',
            JSON.stringify({
                columns: [{ data: 'name', title: 'Name' }],
                styleFramework: 'dt',
                filters: [{ name: 'name', type: 'text' }],
            })
        )
        document.body.appendChild(table)
        await settle()

        const bar = JSON.stringify(builtPayloads[0].layout, (_k, v) => v)
        expect(bar).toContain('filters')
        const instance = Object.values<any>(builtPayloads[0].layout)
            .flat()
            .find((entry: any) => entry?.filters)?.filters.instance
        const wrapper: HTMLElement = instance.render(vi.fn())
        document.body.appendChild(wrapper)
        wrapper.querySelector<HTMLElement>('.dt-filters-toggle')?.click()
        const panel = wrapper.querySelector<HTMLElement>('.dt-filters-popover')
        expect(panel?.hidden).toBe(false)

        table.remove()
        await settle()

        expect(panel?.hidden).toBe(true)
    })
})

async function settle(): Promise<void> {
    for (let i = 0; i < 20; i++) {
        await new Promise((resolve) => setTimeout(resolve, 0))
    }
}
