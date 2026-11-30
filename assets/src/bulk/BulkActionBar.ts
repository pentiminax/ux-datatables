import { applyFeatureLayout } from '../functions/featureLayout.js'
import { renderLucideIcon } from '../functions/lucideIcons.js'
import { createPopover, type Popover } from '../functions/popover.js'
import { runBulkAction } from '../functions/runBulkAction.js'
import type { DataTableView } from '../types/dataTableView.js'
import type { StyleFramework } from '../types/styleFramework.js'
import { confirmAction } from './confirmModal.js'
import { type SelectionSnapshot, SelectionStore } from './selectionStore.js'

export interface BulkActionDefinition {
    name: string
    label: string
    className?: string
    icon?: string
    lucideIcon?: string
    confirm?: string
    confirmButton?: string
    successMessage?: string
    deselectAfterCompletion?: boolean
}

export interface BulkActionLabels {
    trigger?: string
    selected?: string
    selectAllMatching?: string
    allMatchingSelected?: string
    clear?: string
    confirm?: string
    cancel?: string
    processed?: string
    skipped?: string
    failed?: string
}

export interface BulkActionsConfig {
    actions: BulkActionDefinition[]
    selectCurrentPageOnly?: boolean
    /** Property stamped as DT_RowId on client-side API Platform rows. */
    idField?: string
    url?: string | null
    labels?: BulkActionLabels
    position?: string
}

interface IconSource {
    icon?: string
    lucideIcon?: string
}

const BOOTSTRAP_FRAMEWORKS: StyleFramework[] = ['bs5']

const KEBAB_ICON =
    '<svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true" class="dt-bulk-trigger__icon">' +
    '<circle cx="10" cy="4" r="1.6" /><circle cx="10" cy="10" r="1.6" />' +
    '<circle cx="10" cy="16" r="1.6" /></svg>'

export function hasBulkActions(payload: DataTableView): boolean {
    const config = payload?.bulkActions

    return (
        config !== null &&
        typeof config === 'object' &&
        Array.isArray(config.actions) &&
        config.actions.length > 0
    )
}

export function getBulkActionsConfig(payload: DataTableView): BulkActionsConfig {
    return payload.bulkActions as BulkActionsConfig
}

/**
 * The bulk action trigger, its dropdown, and the selection band below the toolbar row.
 *
 * The bar only reports what the user picked; the server re-authorizes every row before the handler
 * sees it, so a forged selection buys nothing.
 */
export class BulkActionBar {
    private readonly config: BulkActionsConfig
    private readonly labels: BulkActionLabels
    private readonly wrapper: HTMLDivElement
    private readonly trigger: HTMLButtonElement
    private readonly menu: HTMLDivElement
    private readonly summary: HTMLDivElement
    private readonly summaryCount: HTMLSpanElement
    private readonly selectAllButton: HTMLButtonElement
    private readonly clearButton: HTMLButtonElement
    private readonly dataTable: string
    private readonly csrfToken?: string
    private readonly mutationsEnabled: boolean
    private readonly modalAdapterKey: string | null
    private popover: Popover | null = null
    private store: SelectionStore | null = null
    private api: any = null
    private running = false
    private resultMessage: string | null = null

    constructor(
        payload: DataTableView,
        private readonly framework: StyleFramework,
        private readonly dispatch: (
            name: string,
            detail: Record<string, unknown>
        ) => void = () => {},
        private readonly currentParams: () => Record<string, unknown> = () => ({})
    ) {
        this.config = getBulkActionsConfig(payload)
        this.labels = this.config.labels ?? {}
        this.dataTable = typeof payload.dataTable === 'string' ? payload.dataTable : ''
        this.csrfToken =
            typeof payload.csrfToken === 'string' && payload.csrfToken.length > 0
                ? payload.csrfToken
                : undefined
        this.mutationsEnabled = payload.mutationsEnabled === true
        this.modalAdapterKey =
            typeof payload.editModal?.adapter === 'string' ? payload.editModal.adapter : null

        this.wrapper = document.createElement('div')
        this.wrapper.className = 'dt-bulk'

        this.trigger = document.createElement('button')
        this.trigger.type = 'button'
        this.trigger.className = this.buttonClass('dt-bulk-trigger')
        this.trigger.disabled = true
        this.trigger.setAttribute('aria-haspopup', 'menu')
        this.trigger.setAttribute('aria-expanded', 'false')
        this.trigger.innerHTML = KEBAB_ICON
        this.trigger.appendChild(document.createTextNode(this.labels.trigger ?? 'Bulk actions'))

        this.menu = document.createElement('div')
        this.menu.className = 'dt-bulk-menu'
        this.menu.setAttribute('role', 'menu')
        this.menu.hidden = true

        this.wrapper.append(this.trigger, this.menu)

        this.summary = document.createElement('div')
        this.summary.className = 'dt-layout-row dt-layout-full dt-bulk-summary'
        this.setSummaryEmpty(true)

        this.summaryCount = document.createElement('span')
        this.summaryCount.className = 'dt-bulk-summary__count'
        this.summaryCount.setAttribute('role', 'status')

        this.selectAllButton = this.createLink(
            this.labels.selectAllMatching ?? 'Select all {count}',
            'dt-bulk-summary__select-all'
        )
        this.selectAllButton.hidden = true

        this.clearButton = this.createLink(
            this.labels.clear ?? 'Deselect all',
            'dt-bulk-summary__clear'
        )

        const summaryActions = document.createElement('div')
        summaryActions.className = 'dt-bulk-summary__actions'
        summaryActions.append(this.selectAllButton, this.clearButton)

        this.summary.append(this.summaryCount, summaryActions)
    }

    closePopover(): void {
        this.popover?.close()
    }

    render(api: any): HTMLElement {
        this.api = api
        this.store = new SelectionStore(api)

        for (const action of this.config.actions) {
            this.menu.appendChild(this.createMenuItem(action))
        }

        this.popover = createPopover({
            wrapper: this.wrapper,
            panel: this.menu,
            toggle: this.trigger,
        })

        this.trigger.addEventListener('click', () => this.popover?.toggle())
        this.selectAllButton.addEventListener('click', () => this.store?.selectAllMatching())
        this.clearButton.addEventListener('click', () => this.store?.clear())

        this.store.attach((snapshot, changedByUser) => this.update(snapshot, changedByUser))

        // The feature runs while DataTables builds the layout, so the wrapper has no parent yet.
        queueMicrotask(() => this.mountSummary())

        return this.wrapper
    }

    /**
     * Put the selection band directly above the table, below every toolbar row.
     *
     * DataTables sorts a `full` layout row *above* the `topStart`/`topEnd` row of the same number,
     * so the layout option cannot place the band under the toolbar; the DOM can.
     */
    private mountSummary(): void {
        if (this.summary.isConnected) {
            return
        }

        const container =
            this.wrapper.closest('.dt-container') ??
            (this.api?.table?.().container?.() as HTMLElement | null | undefined)

        // The table row does not exist while the features render, so the mount happens on the
        // microtask queued at render time or, failing that, on the draw that follows.
        const tableRow = container?.querySelector('.dt-layout-table')

        tableRow?.parentNode?.insertBefore(this.summary, tableRow)
    }

    /**
     * The outcome of the last run stays in the band until the user changes the selection: the
     * redraw that follows a run re-applies the selection without replacing what the run reported.
     */
    private update(snapshot: SelectionSnapshot, changedByUser = false): void {
        if (changedByUser) {
            this.resultMessage = null
        }

        this.mountSummary()
        this.trigger.disabled = snapshot.count === 0 || !this.canRun()

        if (snapshot.count === 0) {
            this.popover?.close()
        }

        this.setSummaryEmpty(snapshot.count === 0 && this.resultMessage === null)
        this.summaryCount.textContent = this.resultMessage ?? this.countLabel(snapshot)

        this.selectAllButton.hidden =
            this.config.selectCurrentPageOnly === true ||
            snapshot.allMatching ||
            snapshot.count === 0 ||
            snapshot.count >= snapshot.totalCount
        this.selectAllButton.textContent = (
            this.labels.selectAllMatching ?? 'Select all {count}'
        ).replace('{count}', String(snapshot.totalCount))

        this.clearButton.hidden = snapshot.count === 0
    }

    /**
     * Reserve the band's height while it has nothing to say.
     *
     * The `hidden` attribute cannot do this: Tailwind's preflight declares `display: none` on it
     * with `!important`, so the band would leave the flow and resize the table on every selection.
     */
    private setSummaryEmpty(empty: boolean): void {
        this.summary.classList.toggle('dt-bulk-summary--empty', empty)
    }

    private countLabel(snapshot: SelectionSnapshot): string {
        const template = snapshot.allMatching
            ? (this.labels.allMatchingSelected ?? '{count} records selected across every page')
            : (this.labels.selected ?? '{count} records selected')

        return template.replace('{count}', String(snapshot.count))
    }

    private canRun(): boolean {
        return this.mutationsEnabled && !!this.config.url
    }

    private createMenuItem(action: BulkActionDefinition): HTMLButtonElement {
        const item = this.createButton(
            action.label,
            `dt-bulk-menu__item ${action.className ?? ''}`.trim(),
            action
        )
        item.dataset.bulkAction = action.name
        item.setAttribute('role', 'menuitem')

        if (!this.canRun()) {
            item.disabled = true

            return item
        }

        item.addEventListener('click', () => {
            this.popover?.close()
            void this.execute(action)
        })

        return item
    }

    private async execute(action: BulkActionDefinition): Promise<void> {
        if (this.running || !this.store || !this.config.url) {
            return
        }

        const snapshot = this.store.snapshot()

        if (snapshot.count === 0) {
            return
        }

        // Lock before confirm: confirmAction awaits the adapter (Bootstrap also dynamic-imports)
        // with no backdrop yet, so a second menu click could start another run.
        this.running = true
        this.trigger.setAttribute('aria-busy', 'true')
        this.trigger.disabled = true

        try {
            if (action.confirm) {
                const confirmed = await confirmAction({
                    message: action.confirm.replace('{count}', String(snapshot.count)),
                    confirmLabel: action.confirmButton ?? this.labels.confirm ?? 'Confirm',
                    cancelLabel: this.labels.cancel ?? 'Cancel',
                    framework: this.framework,
                    adapterKey: this.modalAdapterKey,
                })

                if (!confirmed) {
                    return
                }
            }

            this.dispatch('bulk:start', { action: action.name, selection: snapshot })

            const result = await runBulkAction({
                url: this.config.url,
                dataTable: this.dataTable,
                action: action.name,
                ids: snapshot.ids,
                allMatching: snapshot.allMatching,
                deselectedIds: snapshot.deselectedIds,
                query: this.currentParams(),
                csrfToken: this.csrfToken,
            })

            this.dispatch(result.success ? 'bulk:success' : 'bulk:error', {
                action: action.name,
                result,
            })

            if (result.success && action.deselectAfterCompletion !== false) {
                this.store.clear()
            }

            this.showResult(
                result.success
                    ? this.summarize(action, result.processed, result.skipped)
                    : this.failureMessage(result.message)
            )
            this.reload()
        } catch (error) {
            this.dispatch('bulk:error', { action: action.name, error })
            this.showResult(this.failureMessage())
            this.reload()
        } finally {
            this.running = false
            this.trigger.removeAttribute('aria-busy')
            this.trigger.disabled = this.store.snapshot().count === 0 || !this.canRun()
        }
    }

    private showResult(message: string): void {
        this.resultMessage = message
        this.setSummaryEmpty(false)
        this.summaryCount.textContent = message
    }

    /**
     * A run that failed part-way may still have committed its earlier chunks, which is why the
     * table reloads either way; the message only says the run did not complete.
     */
    private failureMessage(serverMessage?: string): string {
        return serverMessage ?? this.labels.failed ?? 'The bulk action could not be completed.'
    }

    private summarize(action: BulkActionDefinition, processed: number, skipped: number): string {
        const parts = [
            action.successMessage ??
                (this.labels.processed ?? '{count} rows processed').replace(
                    '{count}',
                    String(processed)
                ),
        ]

        if (skipped > 0) {
            parts.push(
                (this.labels.skipped ?? '{count} rows skipped').replace('{count}', String(skipped))
            )
        }

        return parts.join(' ')
    }

    private reload(): void {
        this.api?.ajax?.reload?.(null, false)
    }

    private createButton(label: string, className: string, icon?: IconSource): HTMLButtonElement {
        const button = document.createElement('button')
        button.type = 'button'
        button.className = className

        // The controller loads Lucide before the feature renders whenever a bulk action declares
        // an icon from the enum; a name outside the set renders nothing rather than a broken glyph.
        const lucide = icon?.lucideIcon
            ? renderLucideIcon(icon.lucideIcon, {
                  width: '1em',
                  height: '1em',
                  'aria-hidden': 'true',
              })
            : null

        if (null !== lucide) {
            button.insertAdjacentHTML('afterbegin', lucide)
        } else if (icon?.icon) {
            const iconElement = document.createElement('i')
            iconElement.className = icon.icon
            button.appendChild(iconElement)
        }

        button.appendChild(document.createTextNode(label))

        return button
    }

    private createLink(label: string, className: string): HTMLButtonElement {
        return this.createButton(label, `dt-bulk-summary__link ${className}`)
    }

    private buttonClass(className: string): string {
        return BOOTSTRAP_FRAMEWORKS.includes(this.framework)
            ? `btn btn-sm btn-outline-secondary ${className}`
            : `dt-button ${className}`
    }
}

const registeredOn = new WeakSet<object>()

export function registerBulkActionsFeature(DataTable: any): void {
    if (registeredOn.has(DataTable)) {
        return
    }
    registeredOn.add(DataTable)

    DataTable.feature.register('bulkActions', (settings: any, opts: any): HTMLElement => {
        const instance = opts?.instance as BulkActionBar | undefined

        if (!instance) {
            return document.createElement('div')
        }

        return instance.render(new DataTable.Api(settings))
    })
}

/**
 * Wire the bulk action bar into a table payload: its layout cell and the `bulkActions` DataTables
 * feature. The feature is registered even for a table without bulk actions, because the server
 * keeps the layout marker when the user may run none of them.
 */
export function installBulkActionBar(
    payload: DataTableView,
    DataTable: any,
    framework: StyleFramework,
    dispatch: (name: string, detail: Record<string, unknown>) => void,
    currentParams: () => Record<string, unknown>
): BulkActionBar | null {
    registerBulkActionsFeature(DataTable)

    if (!hasBulkActions(payload)) {
        return null
    }

    const bulkBar = new BulkActionBar(payload, framework, dispatch, currentParams)

    applyFeatureLayout(
        payload,
        'bulkActions',
        { bulkActions: { instance: bulkBar } },
        { position: payload.bulkActions?.position ?? 'topEnd' }
    )

    return bulkBar
}
