import { Application } from '@hotwired/stimulus'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { loadDataTableLibrary } from '../src/functions/loadDataTableLibrary.js'
import { createMercureSubscription } from '../src/functions/mercureSubscription.js'

vi.mock('../src/functions/loadDataTableLibrary.js', () => ({
    loadDataTableLibrary: vi.fn(),
}))

vi.mock('../src/functions/mercureSubscription.js', () => ({
    createMercureSubscription: vi.fn(),
}))

vi.mock('../src/functions/rowRequests.js', async (importActual) => ({
    ...(await importActual<typeof import('../src/functions/rowRequests.js')>()),
    deleteEntity: vi.fn(async () => new Response(null, { status: 200 })),
    toggleBooleanValue: vi.fn(async () => new Response(null, { status: 200 })),
}))

import DatatableController from '../src/coreController.js'
import { deleteEntity, toggleBooleanValue } from '../src/functions/rowRequests.js'

type MockInstance = {
    payload: Record<string, any>
    draw: ReturnType<typeof vi.fn>
    destroy: ReturnType<typeof vi.fn>
    on: ReturnType<typeof vi.fn>
}

describe('datatable controller Turbo lifecycle', () => {
    let application: Application
    let loadResolvers: Array<(value: unknown) => void>
    let instances: MockInstance[]
    let initialized: WeakSet<Element>
    let MockDataTable: ReturnType<typeof createMockDataTable>

    beforeEach(() => {
        loadResolvers = []
        instances = []
        initialized = new WeakSet()
        MockDataTable = createMockDataTable(initialized, instances)

        vi.mocked(loadDataTableLibrary).mockImplementation(
            () =>
                new Promise((resolve) => {
                    loadResolvers.push(resolve)
                })
        )

        vi.mocked(createMercureSubscription).mockImplementation(() => {
            return { close: vi.fn() } as unknown as EventSource
        })

        application = Application.start()
        application.register('datatable', DatatableController)
    })

    afterEach(() => {
        application.stop()
        document.body.innerHTML = ''
        vi.clearAllMocks()
    })

    it('builds the table once when a reattach re-enters connect during initialization', async () => {
        const table = mountTable()
        const reconnectEvents = collectEvents(table, 'datatables:reconnect')
        await getController(application, table)

        await detach(table)
        await attach(table)

        for (const resolve of loadResolvers) {
            resolve(MockDataTable)
        }
        await settle()

        expect(loadResolvers).toHaveLength(2)
        expect(instances).toHaveLength(1)
        expect(reconnectEvents).toHaveLength(1)
        expect(reconnectEvents[0].detail.table).toBe(instances[0])
    })

    it('builds the table once when two Stimulus applications control it', async () => {
        const secondApplication = Application.start()
        secondApplication.register('datatable', DatatableController)

        try {
            const table = mountTable()
            const reconnectEvents = collectEvents(table, 'datatables:reconnect')
            await getController(application, table)
            await getController(secondApplication, table)

            for (const resolve of loadResolvers) {
                resolve(MockDataTable)
            }
            await settle()

            expect(loadResolvers).toHaveLength(2)
            expect(instances).toHaveLength(1)
            expect(reconnectEvents).toHaveLength(1)
            expect(reconnectEvents[0].detail.table).toBe(instances[0])
        } finally {
            secondApplication.stop()
        }
    })

    it('keeps the table when Stimulus reports a reparent instead of a detach', async () => {
        const table = mountTable()
        const controller = await getController(application, table)

        loadResolvers[0](MockDataTable)
        await flushTasks()

        controller.disconnect()

        expect(instances[0].destroy).not.toHaveBeenCalled()
    })

    it('reopens the Mercure subscription after a Stimulus reconnect', async () => {
        const table = mountTable({
            ajax: { url: '/datatables/ajax' },
            mercure: { hubUrl: 'https://hub.example/.well-known/mercure', topics: ['/users'] },
        })
        await getController(application, table)

        loadResolvers[0](MockDataTable)
        await settle()

        expect(createMercureSubscription).toHaveBeenCalledTimes(1)
        const firstSource = vi.mocked(createMercureSubscription).mock.results[0]?.value as {
            close: ReturnType<typeof vi.fn>
        }
        expect(firstSource.close).not.toHaveBeenCalled()

        await detach(table)
        await attach(table)
        await settle()

        expect(firstSource.close).toHaveBeenCalledTimes(1)
        expect(createMercureSubscription).toHaveBeenCalledTimes(2)
        const secondSource = vi.mocked(createMercureSubscription).mock.results[1]?.value as {
            close: ReturnType<typeof vi.fn>
        }
        expect(secondSource.close).not.toHaveBeenCalled()
    })

    it('does not open a Mercure subscription for a table detached during setup', async () => {
        const table = mountTable({
            ajax: { url: '/datatables/ajax' },
            mercure: { hubUrl: 'https://hub.example/.well-known/mercure', topics: ['/users'] },
        })
        await getController(application, table)

        loadResolvers[0](MockDataTable)
        await detach(table)
        await settle()

        expect(createMercureSubscription).not.toHaveBeenCalled()
    })

    it('does not bind popstate for a table detached during setup, then binds it on reattach', async () => {
        const addListener = vi.spyOn(window, 'addEventListener')
        const popstateBinds = () =>
            addListener.mock.calls.filter(([type]) => type === 'popstate').length
        const table = mountTable({
            ajax: { url: '/datatables/ajax' },
            urlState: { search: true },
        })
        await getController(application, table)

        loadResolvers[0](MockDataTable)
        await detach(table)
        await settle()

        expect(popstateBinds()).toBe(0)

        await attach(table)
        await settle()

        expect(popstateBinds()).toBe(1)
        addListener.mockRestore()
    })

    it('rebinds popstate when a re-entered connect adopts the table after disconnect()', async () => {
        const addListener = vi.spyOn(window, 'addEventListener')
        const popstateBinds = () =>
            addListener.mock.calls.filter(([type]) => type === 'popstate').length
        const table = mountTable({
            ajax: { url: '/datatables/ajax' },
            urlState: { search: true },
            mercure: { hubUrl: 'https://hub.example/.well-known/mercure', topics: ['/users'] },
        })
        const controller = await getController(application, table)

        await detach(table)
        await attach(table)
        expect(loadResolvers).toHaveLength(2)

        loadResolvers[0](MockDataTable)
        await settle()
        expect(popstateBinds()).toBe(1)

        controller.disconnect()
        loadResolvers[1](MockDataTable)
        await settle()

        expect(popstateBinds()).toBe(2)
        addListener.mockRestore()
    })

    it('keeps pre-init feature modules when a losing connect finishes loading late', async () => {
        const table = mountTable({ ajax: { url: '/datatables/ajax' } })
        table.addEventListener('datatables:pre-init', (event) => {
            ;(event as CustomEvent).detail.config.urlState = { search: true }
        })
        await getController(application, table)
        await detach(table)
        await attach(table)

        loadResolvers[0](MockDataTable)
        await settle()
        loadResolvers[1](MockDataTable)
        await settle()

        window.dispatchEvent(new PopStateEvent('popstate'))

        expect(instances).toHaveLength(1)
        expect(instances[0].draw).toHaveBeenCalledTimes(1)
    })

    it('skips the API Platform transport when a pre-init listener switches it off', async () => {
        const table = mountTable({ ajax: { url: '/api/users' }, apiPlatform: true })
        table.addEventListener('datatables:pre-init', (event) => {
            ;(event as CustomEvent).detail.config.apiPlatformServerSide = true
        })
        await getController(application, table)

        loadResolvers[0](MockDataTable)
        await settle()

        expect(instances[0].payload.ajax.dataFilter).toBeUndefined()
    })

    it('skips the summary footer when a pre-init listener removes the summaries', async () => {
        const table = mountTable({
            ajax: { url: '/datatables/ajax' },
            columns: [{ data: 'price', title: 'Price', summaries: [{ type: 'sum' }] }],
        })
        table.addEventListener('datatables:pre-init', (event) => {
            for (const column of (event as CustomEvent).detail.config.columns) {
                delete column.summaries
            }
        })
        await getController(application, table)

        loadResolvers[0](MockDataTable)
        await settle()

        expect(table.querySelector('tfoot')).toBeNull()
    })

    it('does not duplicate mutation handlers after a reconnect', async () => {
        const table = mountTable({
            dataTable: 'mutation-token',
            mutationsEnabled: true,
            rowActionUrls: { delete: '/datatables/ajax/delete', toggle: '/datatables/ajax/edit' },
        })
        await getController(application, table)

        loadResolvers[0](MockDataTable)
        await flushTasks()

        await detach(table)
        await attach(table)

        // The reconnect must not re-initialize: the table is still a live DataTable, so
        // connect() early-returns without loading the library or binding a second handler.
        expect(loadResolvers).toHaveLength(1)

        const deleteButton = document.createElement('button')
        deleteButton.setAttribute('data-action-type', 'DELETE')
        deleteButton.setAttribute('data-id', '42')
        table.appendChild(deleteButton)
        deleteButton.click()
        await flushTasks()

        expect(deleteEntity).toHaveBeenCalledTimes(1)

        const toggle = document.createElement('input')
        toggle.type = 'checkbox'
        toggle.className = 'boolean-switch-action'
        toggle.dataset.id = '42'
        toggle.dataset.field = 'active'
        toggle.checked = true
        table.appendChild(toggle)
        toggle.dispatchEvent(new Event('change', { bubbles: true }))
        await flushTasks()

        expect(toggleBooleanValue).toHaveBeenCalledTimes(1)
    })

    it('destroys the table when Turbo caches the page', async () => {
        const table = mountTable()
        await getController(application, table)

        loadResolvers[0](MockDataTable)
        await flushTasks()

        document.dispatchEvent(new Event('turbo:before-cache'))

        expect(instances[0].destroy).toHaveBeenCalledTimes(1)
    })

    it('still cleans the snapshot after a reparent-induced reconnect', async () => {
        const table = mountTable()
        await getController(application, table)

        loadResolvers[0](MockDataTable)
        await flushTasks()

        // A reparent is what DataTables' own DOM work does; Stimulus reports it as
        // disconnect + reconnect, which must not leave the listener unregistered.
        const host = document.createElement('div')
        document.body.appendChild(host)
        host.appendChild(table)
        await flushTasks()

        document.dispatchEvent(new Event('turbo:before-cache'))

        expect(instances[0].destroy).toHaveBeenCalledTimes(1)
    })

    it('stops listening once the table is really gone', async () => {
        const table = mountTable()
        await getController(application, table)

        loadResolvers[0](MockDataTable)
        await flushTasks()

        await detach(table)

        document.dispatchEvent(new Event('turbo:before-cache'))

        expect(instances[0].destroy).not.toHaveBeenCalled()
    })

    it('leaves the table untouched when Turbo never caches the page', async () => {
        const table = mountTable()
        await getController(application, table)

        loadResolvers[0](MockDataTable)
        await flushTasks()

        expect(instances[0].destroy).not.toHaveBeenCalled()
        expect(MockDataTable.isDataTable(table)).toBe(true)
    })
})

describe('datatable controller Turbo snapshot cleanup', () => {
    let application: Application
    let initCount: number

    beforeEach(() => {
        initCount = 0
        const initialized = new WeakSet<Element>()
        const built = new WeakMap<Element, MockInstance>()

        function MockDataTable(this: void, element: Element, payload: Record<string, any>) {
            initCount++
            initialized.add(element)

            const container = document.createElement('div')
            container.className = 'dt-container'
            element.parentNode?.insertBefore(container, element)
            container.appendChild(element)

            const instance: MockInstance = {
                payload,
                destroy: vi.fn(() => {
                    initialized.delete(element)
                    container.parentNode?.insertBefore(element, container)
                    container.remove()
                }),
                on: vi.fn(),
            }
            built.set(element, instance)

            return instance
        }

        MockDataTable.feature = { register: vi.fn() }
        MockDataTable.isDataTable = (element: Element) => initialized.has(element)
        // DataTables resolves `new DataTable.Api(node)` to the live instance for that table.
        MockDataTable.Api = class {
            constructor(element: Element) {
                return built.get(element) as object
            }
        }

        vi.mocked(loadDataTableLibrary).mockResolvedValue(MockDataTable)

        application = Application.start()
        application.register('datatable', DatatableController)
    })

    afterEach(() => {
        application.stop()
        document.body.innerHTML = ''
        vi.clearAllMocks()
    })

    it('restores a bare table so the cached snapshot stays clean', async () => {
        const table = mountTable()
        await settle()

        expect(document.querySelectorAll('.dt-container')).toHaveLength(1)

        document.dispatchEvent(new Event('turbo:before-cache'))

        expect(document.querySelector('.dt-container')).toBeNull()
        expect(table.parentElement).toBe(document.body)
    })

    it('keeps a table inside a permanent element mounted on turbo:before-cache', async () => {
        const permanent = document.createElement('div')
        permanent.setAttribute('data-turbo-permanent', '')
        document.body.appendChild(permanent)
        permanent.appendChild(mountTable())
        await settle()

        document.dispatchEvent(new Event('turbo:before-cache'))

        expect(document.querySelectorAll('.dt-container')).toHaveLength(1)
    })

    it('does not rebuild the table before Turbo clones the snapshot', async () => {
        mountTable()
        await settle()

        expect(initCount).toBe(1)

        document.dispatchEvent(new Event('turbo:before-cache'))

        // Turbo clones the DOM one event-loop tick after the event, so anything the
        // reconnect rebuilds here would end up inside the snapshot.
        await settle()

        expect(initCount).toBe(1)
        expect(document.querySelector('.dt-container')).toBeNull()
    })
})

function createMockDataTable(initialized: WeakSet<Element>, instances: MockInstance[]) {
    const built = new WeakMap<Element, MockInstance>()

    function MockDataTable(this: void, element: Element, payload: Record<string, any>) {
        initialized.add(element)
        const instance: MockInstance = {
            payload,
            destroy: vi.fn(() => {
                initialized.delete(element)
            }),
            on: vi.fn(),
            draw: vi.fn(),
        }
        instances.push(instance)
        built.set(element, instance)
        return instance
    }

    MockDataTable.feature = { register: vi.fn() }
    MockDataTable.isDataTable = (element: Element) => initialized.has(element)
    // DataTables resolves `new DataTable.Api(node)` to the live instance for that table.
    MockDataTable.Api = class {
        constructor(element: Element) {
            return built.get(element) as object
        }
    }

    return MockDataTable
}

function mountTable(extraView: Record<string, unknown> = {}): HTMLTableElement {
    const table = document.createElement('table')
    table.setAttribute('data-controller', 'datatable')
    table.setAttribute(
        'data-datatable-view-value',
        JSON.stringify({
            columns: [{ data: 'name', title: 'Name' }],
            styleFramework: 'dt',
            ...extraView,
        })
    )
    document.body.appendChild(table)
    return table
}

async function getController(
    application: Application,
    table: HTMLTableElement
): Promise<InstanceType<typeof DatatableController>> {
    await flushTasks()

    const controller = application.getControllerForElementAndIdentifier(table, 'datatable')
    if (!controller) {
        throw new Error('Controller not connected')
    }

    return controller as InstanceType<typeof DatatableController>
}

function collectEvents(element: Element, type: string): CustomEvent[] {
    const events: CustomEvent[] = []
    element.addEventListener(type, (event) => events.push(event as CustomEvent))
    return events
}

async function detach(table: HTMLTableElement): Promise<void> {
    table.remove()
    await flushTasks()
}

async function attach(table: HTMLTableElement): Promise<void> {
    document.body.appendChild(table)
    await flushTasks()
}

async function flushTasks(): Promise<void> {
    await new Promise((resolve) => setTimeout(resolve, 0))
}

async function settle(): Promise<void> {
    for (let i = 0; i < 20; i++) {
        await new Promise((resolve) => setTimeout(resolve, 0))
    }
}
