import type { DataTableView } from '../types/dataTableView.js';
import { hasBulkActions, hasFilters, hasSummaries, isApiPlatformAdapterEnabled, isPollingEnabled, isUrlStateEnabled } from './featurePredicates.js';
declare const usesRequestParams: (payload: DataTableView) => boolean;
declare const usesButtons: (payload: DataTableView) => boolean;
declare const FEATURES: {
    filters: {
        when: typeof hasFilters;
        load: () => Promise<typeof import("./filters.js")>;
    };
    bulkActions: {
        when: typeof hasBulkActions;
        load: () => Promise<typeof import("../bulk/BulkActionBar.js")>;
    };
    apiPlatform: {
        when: typeof isApiPlatformAdapterEnabled;
        load: () => Promise<typeof import("./apiPlatformAdapter.js")>;
    };
    summaries: {
        when: typeof hasSummaries;
        load: () => Promise<typeof import("./columnSummaries.js")>;
    };
    urlState: {
        when: typeof isUrlStateEnabled;
        load: () => Promise<typeof import("./urlState.js")>;
    };
    polling: {
        when: typeof isPollingEnabled;
        load: () => Promise<typeof import("./polling.js")>;
    };
    requestParams: {
        when: typeof usesRequestParams;
        load: () => Promise<typeof import("./requestParams.js")>;
    };
    serverExport: {
        when: typeof usesButtons;
        load: () => Promise<typeof import("./serverExport.js")>;
    };
    customButtonActions: {
        when: typeof usesButtons;
        load: () => Promise<typeof import("./applyCustomButtonActions.js")>;
    };
};
type FeatureName = keyof typeof FEATURES;
export type Features = {
    [Name in FeatureName]?: Awaited<ReturnType<(typeof FEATURES)[Name]['load']>>;
};
export declare function loadFeatures(payload: DataTableView, loaded?: Features): Promise<Features>;
export {};
