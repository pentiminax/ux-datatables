import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import {
    deleteEntity,
    fetchRowHtml,
    forwardedQuery,
    submitEditForm,
    toggleBooleanValue,
} from '../rowRequests.js'

function sentBody(): Record<string, unknown> {
    const init = (fetch as any).mock.calls[0][1] as RequestInit

    return JSON.parse(init.body as string)
}

describe('forwarded query on single-row calls', () => {
    const payload = {
        forwardedQuery: { project: '7' },
        ajax: { data: { project: '7', search: 'x' } },
    }

    beforeEach(() => {
        vi.stubGlobal(
            'fetch',
            vi.fn().mockResolvedValue({ ok: true, json: async () => ({ success: true }) })
        )
    })

    afterEach(() => {
        vi.unstubAllGlobals()
    })

    it('reads only the forwarded parameters from the payload', () => {
        expect(forwardedQuery(payload)).toEqual({ project: '7' })
        expect(forwardedQuery({})).toEqual({})
    })

    it.each([
        [
            'deleteEntity',
            () =>
                deleteEntity({
                    url: '/u',
                    dataTable: 't',
                    id: '1',
                    query: forwardedQuery(payload),
                }),
        ],
        [
            'toggleBooleanValue',
            () =>
                toggleBooleanValue({
                    url: '/u',
                    id: '1',
                    field: 'active',
                    newValue: true,
                    dataTable: 't',
                    query: forwardedQuery(payload),
                }),
        ],
        [
            'fetchRowHtml',
            () =>
                fetchRowHtml({
                    url: '/u',
                    dataTable: 't',
                    id: '1',
                    query: forwardedQuery(payload),
                }),
        ],
        [
            'submitEditForm',
            () =>
                submitEditForm({
                    url: '/u',
                    dataTable: 't',
                    id: '1',
                    formData: {},
                    query: forwardedQuery(payload),
                }),
        ],
    ])('%s sends the query field', async (_name, call) => {
        await call()

        expect(sentBody().query).toEqual({ project: '7' })
    })

    it('posts row HTML requests with the plain JSON headers and body', async () => {
        await fetchRowHtml({ url: '/u', dataTable: 't', id: '1', query: { project: '7' } })

        expect(vi.mocked(fetch).mock.calls[0]).toEqual([
            '/u',
            {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: '{"dataTable":"t","id":"1","query":{"project":"7"}}',
            },
        ])
    })

    it('posts the edit form with the CSRF header and without the token in the body', async () => {
        await submitEditForm({ url: '/u', dataTable: 't', id: '1', formData: {}, csrfToken: 'tok' })

        expect(vi.mocked(fetch).mock.calls[0]).toEqual([
            '/u',
            {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-Token': 'tok',
                },
                body: '{"dataTable":"t","id":"1","formData":{}}',
            },
        ])
    })
})
