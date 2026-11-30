import type { DataTableView } from '../types/dataTableView.js'
import { isRecord } from './htmlUtils.js'

export type RowActionName = 'delete' | 'toggle' | 'detail' | 'editForm' | 'editFormSubmit'

type FetchRowHtmlPayload = {
    dataTable: string
    id: string
    query?: Record<string, unknown>
    url: string
}

type FetchRowHtmlResponse = {
    success: boolean
    html: string
    response: Response
}

type SubmitEditFormPayload = {
    dataTable: string
    id: string
    formData: Record<string, any>
    csrfToken?: string
    query?: Record<string, unknown>
    url: string
}

type SubmitEditFormResponse = {
    success: boolean
    html?: string
    response: Response
}

type ToggleBooleanPayload = {
    id: string
    rowId?: string
    field: string
    newValue: boolean
    url: string
    method?: string
    dataTable: string
    csrfToken?: string
    query?: Record<string, unknown>
}

export function rowActionUrl(payload: DataTableView, name: RowActionName): string {
    const url = payload.rowActionUrls?.[name]

    if (typeof url !== 'string' || url.length === 0) {
        throw new Error(`The payload has no "${name}" row action URL.`)
    }

    return url
}

export function forwardedQuery(payload: DataTableView): Record<string, unknown> {
    return isRecord(payload.forwardedQuery) ? payload.forwardedQuery : {}
}

export function createMutationHeaders(csrfToken?: string): Record<string, string> {
    const headers: Record<string, string> = {
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    }

    if (csrfToken) {
        headers['X-CSRF-Token'] = csrfToken
    }

    return headers
}

async function postRowRequest<T extends { success: boolean }>(
    url: string,
    headers: HeadersInit,
    body: unknown,
    fallback: T
): Promise<T & { response: Response }> {
    const response = await fetch(url, { method: 'POST', headers, body: JSON.stringify(body) })
    const parsed: T = await response.json().catch(() => fallback)

    return { ...parsed, response }
}

export function fetchRowHtml({
    url,
    ...payload
}: FetchRowHtmlPayload): Promise<FetchRowHtmlResponse> {
    return postRowRequest(url, createMutationHeaders(), payload, {
        success: false,
        html: '',
    })
}

export function submitEditForm(payload: SubmitEditFormPayload): Promise<SubmitEditFormResponse> {
    const { csrfToken, url, ...body } = payload

    return postRowRequest(url, createMutationHeaders(csrfToken), body, {
        success: false,
    })
}

export async function deleteEntity({
    dataTable,
    id,
    csrfToken,
    query,
    url,
}: {
    dataTable: string
    id: string
    csrfToken?: string
    query?: Record<string, unknown>
    url: string
}): Promise<Response> {
    return await fetch(url, {
        method: 'DELETE',
        headers: createMutationHeaders(csrfToken),
        body: JSON.stringify({ dataTable, id, query }),
    })
}

export async function toggleBooleanValue({
    id,
    rowId,
    field,
    newValue,
    url,
    method = 'PATCH',
    dataTable,
    csrfToken,
    query,
}: ToggleBooleanPayload): Promise<Response> {
    const body: Record<string, unknown> = {
        id,
        rowId,
        field,
        newValue,
        dataTable,
        query,
    }

    return await fetch(url, {
        method,
        headers: createMutationHeaders(csrfToken),
        body: JSON.stringify(body),
    })
}
