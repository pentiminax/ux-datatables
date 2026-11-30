import { hasBulkActions, hasFilters, hasSummaries, isApiPlatformAdapterEnabled, isPollingEnabled, isUrlStateEnabled, } from './featurePredicates.js';
import { hasButtonsInLayout } from './layoutButtons.js';
const usesRequestParams = (payload) => hasFilters(payload) || hasBulkActions(payload) || isApiPlatformAdapterEnabled(payload);
const usesButtons = (payload) => hasButtonsInLayout(payload.layout);
const FEATURES = {
    filters: { when: hasFilters, load: () => import('./filters.js') },
    bulkActions: { when: hasBulkActions, load: () => import('../bulk/BulkActionBar.js') },
    apiPlatform: {
        when: isApiPlatformAdapterEnabled,
        load: () => import('./apiPlatformAdapter.js'),
    },
    summaries: { when: hasSummaries, load: () => import('./columnSummaries.js') },
    urlState: { when: isUrlStateEnabled, load: () => import('./urlState.js') },
    polling: { when: isPollingEnabled, load: () => import('./polling.js') },
    requestParams: { when: usesRequestParams, load: () => import('./requestParams.js') },
    serverExport: { when: usesButtons, load: () => import('./serverExport.js') },
    customButtonActions: {
        when: usesButtons,
        load: () => import('./applyCustomButtonActions.js'),
    },
};
export async function loadFeatures(payload, loaded = {}) {
    const features = { ...loaded };
    await Promise.all(Object.keys(FEATURES).map(async (name) => {
        if (!features[name] && FEATURES[name].when(payload)) {
            Object.assign(features, { [name]: await FEATURES[name].load() });
        }
    }));
    return features;
}
