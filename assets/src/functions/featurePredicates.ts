import type { DataTableView } from '../types/dataTableView.js'
import type { ColumnConfig } from './apiPlatformAdapter.js'
import type { HighlightConfig } from './highlightUpdates.js'
import type { UrlStateConfig } from './urlState.js'

/**
 * Payload checks that decide whether a feature module is loaded at all. They live apart from the
 * features because importing a predicate from a feature file would load the whole feature.
 */

export function hasFilters(payload: DataTableView): boolean {
    return Array.isArray(payload?.filters) && payload.filters.length > 0
}

export function hasBulkActions(payload: DataTableView): boolean {
    const config = payload?.bulkActions

    return (
        config !== null &&
        typeof config === 'object' &&
        Array.isArray(config.actions) &&
        config.actions.length > 0
    )
}

export function hasSummaries(payload: DataTableView): boolean {
    return (
        Array.isArray(payload?.columns) &&
        (payload.columns as Array<{ summaries?: unknown[] }>).some(
            (column) => (column?.summaries?.length ?? 0) > 0
        )
    )
}

export function isHighlightEnabled(
    payload: DataTableView
): payload is DataTableView & { highlight: HighlightConfig } {
    return typeof payload?.highlight === 'object' && payload.highlight !== null
}

export function isPollingEnabled(
    payload: DataTableView
): payload is DataTableView & { pollInterval: number } {
    return typeof payload?.pollInterval === 'number' && payload.pollInterval > 0
}

/**
 * Whether the browser queries the API Platform collection itself.
 *
 * A table whose collection is read server-side is an ordinary server-side table by the time it
 * reaches the browser: rows already carry rendered templates, actions and URLs, keyed by column
 * name. Rewriting its ajax transport or its column accessors here would break both.
 */
export function isApiPlatformAdapterEnabled(payload: DataTableView): boolean {
    return true === payload?.apiPlatform && true !== payload?.apiPlatformServerSide
}

/**
 * Template columns are rendered server-side under their own `data ?? name` key, so the `field`
 * override must stay reserved for nested relation columns.
 */
export function resolveColumnDataKey(column: ColumnConfig): string | null | undefined {
    if (column.customOptions?.templatePath) {
        return column.data ?? column.name
    }

    return column.field ?? column.data
}

export function isUrlStateEnabled(payload: DataTableView): UrlStateConfig | null {
    const cfg = payload?.urlState

    if (!cfg || typeof cfg !== 'object') return null

    if (!cfg.search && !cfg.order && !cfg.page && !cfg.pageLength) return null

    return {
        search: !!cfg.search,
        order: !!cfg.order,
        page: !!cfg.page,
        pageLength: !!cfg.pageLength,
        prefix: typeof cfg.prefix === 'string' ? cfg.prefix : '',
    }
}
