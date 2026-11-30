import type { DataTableView } from '../types/dataTableView.js';
import type { ColumnConfig } from './apiPlatformAdapter.js';
import type { HighlightConfig } from './highlightUpdates.js';
import type { UrlStateConfig } from './urlState.js';
export declare function hasFilters(payload: DataTableView): boolean;
export declare function hasBulkActions(payload: DataTableView): boolean;
export declare function hasSummaries(payload: DataTableView): boolean;
export declare function isHighlightEnabled(payload: DataTableView): payload is DataTableView & {
    highlight: HighlightConfig;
};
export declare function isPollingEnabled(payload: DataTableView): payload is DataTableView & {
    pollInterval: number;
};
export declare function isApiPlatformAdapterEnabled(payload: DataTableView): boolean;
export declare function resolveColumnDataKey(column: ColumnConfig): string | null | undefined;
export declare function isUrlStateEnabled(payload: DataTableView): UrlStateConfig | null;
