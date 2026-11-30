import type { BulkActionBar } from '../bulk/BulkActionBar.js'
import type { FilterBar } from './filters.js'

/**
 * The `filters` and `bulkActions` layout features are registered for every table, even one with
 * none of them: the server keeps the layout marker when the user may run no bulk action, and an
 * unknown feature would fail the table. Only the bar a table builds needs the heavy module, so
 * the registration stays here and the bar arrives through `opts.instance`.
 */

const filtersRegisteredOn = new WeakSet<object>()
const bulkActionsRegisteredOn = new WeakSet<object>()

function hasAjaxSource(settings: any): boolean {
    return Boolean(settings?.ajax || settings?.oFeatures?.bServerSide)
}

export function registerFilterFeature(DataTable: any): void {
    if (filtersRegisteredOn.has(DataTable)) {
        return
    }
    filtersRegisteredOn.add(DataTable)

    DataTable.feature.register('filters', (settings: any, opts: any): HTMLElement => {
        const instance = opts?.instance as FilterBar | undefined
        if (!instance) {
            return document.createElement('div')
        }

        if (!hasAjaxSource(settings)) {
            console.warn(
                '[ux-datatables] Filters require an Ajax source; enable serverSide() to use them.'
            )
            return document.createElement('div')
        }

        const api = new DataTable.Api(settings)

        return instance.render(() => api.ajax.reload(null, true))
    })
}

export function registerBulkActionsFeature(DataTable: any): void {
    if (bulkActionsRegisteredOn.has(DataTable)) {
        return
    }
    bulkActionsRegisteredOn.add(DataTable)

    DataTable.feature.register('bulkActions', (settings: any, opts: any): HTMLElement => {
        const instance = opts?.instance as BulkActionBar | undefined

        if (!instance) {
            return document.createElement('div')
        }

        return instance.render(new DataTable.Api(settings))
    })
}
