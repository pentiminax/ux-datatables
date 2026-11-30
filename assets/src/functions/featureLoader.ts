import type { DataTableView } from '../types/dataTableView.js'
import {
    hasBulkActions,
    hasFilters,
    hasSummaries,
    isApiPlatformAdapterEnabled,
    isPollingEnabled,
    isUrlStateEnabled,
} from './featurePredicates.js'
import { hasButtonsInLayout } from './layoutButtons.js'

const usesRequestParams = (payload: DataTableView): boolean =>
    hasFilters(payload) || hasBulkActions(payload) || isApiPlatformAdapterEnabled(payload)

const usesButtons = (payload: DataTableView): boolean => hasButtonsInLayout(payload.layout)

/**
 * Feature modules a table pulls in only when its payload asks for them. To make a feature lazy,
 * move its predicate to `featurePredicates.ts` and add it here.
 */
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
}

type FeatureName = keyof typeof FEATURES

/** The loaded modules of a table; a feature its payload does not ask for stays undefined. */
export type Features = {
    [Name in FeatureName]?: Awaited<ReturnType<(typeof FEATURES)[Name]['load']>>
}

/**
 * Loads every feature the payload needs in one parallel round. Pass the result of an earlier call
 * to load only what a listener added to the payload since.
 */
export async function loadFeatures(
    payload: DataTableView,
    loaded: Features = {}
): Promise<Features> {
    const features: Features = { ...loaded }

    await Promise.all(
        (Object.keys(FEATURES) as FeatureName[]).map(async (name) => {
            if (!features[name] && FEATURES[name].when(payload)) {
                Object.assign(features, { [name]: await FEATURES[name].load() })
            }
        })
    )

    return features
}
