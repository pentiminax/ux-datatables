import { isRecord } from './htmlUtils.js';
export function rowActionUrl(payload, name) {
    const url = payload.rowActionUrls?.[name];
    if (typeof url !== 'string' || url.length === 0) {
        throw new Error(`The payload has no "${name}" row action URL.`);
    }
    return url;
}
export function forwardedQuery(payload) {
    return isRecord(payload.forwardedQuery) ? payload.forwardedQuery : {};
}
export function createMutationHeaders(csrfToken) {
    const headers = {
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    };
    if (csrfToken) {
        headers['X-CSRF-Token'] = csrfToken;
    }
    return headers;
}
async function postRowRequest(url, headers, body, fallback) {
    const response = await fetch(url, { method: 'POST', headers, body: JSON.stringify(body) });
    const parsed = await response.json().catch(() => fallback);
    return { ...parsed, response };
}
export function fetchRowHtml({ url, ...payload }) {
    return postRowRequest(url, createMutationHeaders(), payload, {
        success: false,
        html: '',
    });
}
export function submitEditForm(payload) {
    const { csrfToken, url, ...body } = payload;
    return postRowRequest(url, createMutationHeaders(csrfToken), body, {
        success: false,
    });
}
export async function deleteEntity({ dataTable, id, csrfToken, query, url, }) {
    return await fetch(url, {
        method: 'DELETE',
        headers: createMutationHeaders(csrfToken),
        body: JSON.stringify({ dataTable, id, query }),
    });
}
export async function toggleBooleanValue({ id, rowId, field, newValue, url, method = 'PATCH', dataTable, csrfToken, query, }) {
    const body = {
        id,
        rowId,
        field,
        newValue,
        dataTable,
        query,
    };
    return await fetch(url, {
        method,
        headers: createMutationHeaders(csrfToken),
        body: JSON.stringify(body),
    });
}
