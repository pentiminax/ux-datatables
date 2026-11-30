const filtersRegisteredOn = new WeakSet();
const bulkActionsRegisteredOn = new WeakSet();
function hasAjaxSource(settings) {
    return Boolean(settings?.ajax || settings?.oFeatures?.bServerSide);
}
export function registerFilterFeature(DataTable) {
    if (filtersRegisteredOn.has(DataTable)) {
        return;
    }
    filtersRegisteredOn.add(DataTable);
    DataTable.feature.register('filters', (settings, opts) => {
        const instance = opts?.instance;
        if (!instance) {
            return document.createElement('div');
        }
        if (!hasAjaxSource(settings)) {
            console.warn('[ux-datatables] Filters require an Ajax source; enable serverSide() to use them.');
            return document.createElement('div');
        }
        const api = new DataTable.Api(settings);
        return instance.render(() => api.ajax.reload(null, true));
    });
}
export function registerBulkActionsFeature(DataTable) {
    if (bulkActionsRegisteredOn.has(DataTable)) {
        return;
    }
    bulkActionsRegisteredOn.add(DataTable);
    DataTable.feature.register('bulkActions', (settings, opts) => {
        const instance = opts?.instance;
        if (!instance) {
            return document.createElement('div');
        }
        return instance.render(new DataTable.Api(settings));
    });
}
