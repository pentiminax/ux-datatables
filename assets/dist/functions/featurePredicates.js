export function hasFilters(payload) {
    return Array.isArray(payload?.filters) && payload.filters.length > 0;
}
export function hasBulkActions(payload) {
    const config = payload?.bulkActions;
    return (config !== null &&
        typeof config === 'object' &&
        Array.isArray(config.actions) &&
        config.actions.length > 0);
}
export function hasSummaries(payload) {
    return (Array.isArray(payload?.columns) &&
        payload.columns.some((column) => (column?.summaries?.length ?? 0) > 0));
}
export function isHighlightEnabled(payload) {
    return typeof payload?.highlight === 'object' && payload.highlight !== null;
}
export function isPollingEnabled(payload) {
    return typeof payload?.pollInterval === 'number' && payload.pollInterval > 0;
}
export function isApiPlatformAdapterEnabled(payload) {
    return true === payload?.apiPlatform && true !== payload?.apiPlatformServerSide;
}
export function resolveColumnDataKey(column) {
    if (column.customOptions?.templatePath) {
        return column.data ?? column.name;
    }
    return column.field ?? column.data;
}
export function isUrlStateEnabled(payload) {
    const cfg = payload?.urlState;
    if (!cfg || typeof cfg !== 'object')
        return null;
    if (!cfg.search && !cfg.order && !cfg.page && !cfg.pageLength)
        return null;
    return {
        search: !!cfg.search,
        order: !!cfg.order,
        page: !!cfg.page,
        pageLength: !!cfg.pageLength,
        prefix: typeof cfg.prefix === 'string' ? cfg.prefix : '',
    };
}
