import type { DataTableView } from '../types/dataTableView.js';
export type RowActionName = 'delete' | 'toggle' | 'detail' | 'editForm' | 'editFormSubmit';
type FetchRowHtmlPayload = {
    dataTable: string;
    id: string;
    query?: Record<string, unknown>;
    url: string;
};
type FetchRowHtmlResponse = {
    success: boolean;
    html: string;
    response: Response;
};
type SubmitEditFormPayload = {
    dataTable: string;
    id: string;
    formData: Record<string, any>;
    csrfToken?: string;
    query?: Record<string, unknown>;
    url: string;
};
type SubmitEditFormResponse = {
    success: boolean;
    html?: string;
    response: Response;
};
type ToggleBooleanPayload = {
    id: string;
    rowId?: string;
    field: string;
    newValue: boolean;
    url: string;
    method?: string;
    dataTable: string;
    csrfToken?: string;
    query?: Record<string, unknown>;
};
export declare function rowActionUrl(payload: DataTableView, name: RowActionName): string;
export declare function forwardedQuery(payload: DataTableView): Record<string, unknown>;
export declare function createMutationHeaders(csrfToken?: string): Record<string, string>;
export declare function fetchRowHtml({ url, ...payload }: FetchRowHtmlPayload): Promise<FetchRowHtmlResponse>;
export declare function submitEditForm(payload: SubmitEditFormPayload): Promise<SubmitEditFormResponse>;
export declare function deleteEntity({ dataTable, id, csrfToken, query, url, }: {
    dataTable: string;
    id: string;
    csrfToken?: string;
    query?: Record<string, unknown>;
    url: string;
}): Promise<Response>;
export declare function toggleBooleanValue({ id, rowId, field, newValue, url, method, dataTable, csrfToken, query, }: ToggleBooleanPayload): Promise<Response>;
export {};
