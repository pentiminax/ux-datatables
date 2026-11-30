import { afterEach, describe, expect, it, vi } from 'vitest'
import { modalAdapters } from '../src/core.js'

vi.mock('bootstrap', () => ({
    Modal: class {
        constructor(private readonly element: HTMLElement) {}

        show(): void {}

        hide(): void {
            this.element.dispatchEvent(new Event('hidden.bs.modal'))
        }

        dispose(): void {}
    },
}))

describe('copied Bootstrap modal adapter', () => {
    const createAdapter = async () => {
        await import('../../src/Install/stubs/bootstrapModalAdapter.js')

        return (await modalAdapters.get('bs5')?.()) as any
    }

    afterEach(() => {
        document.body.innerHTML = ''
        vi.restoreAllMocks()
    })

    it('renders the modal, submits the form, replaces the body, and cleans up on hide', async () => {
        const adapter = await createAdapter()
        const onSubmit = vi.fn().mockResolvedValue(undefined)

        await adapter.show(
            `
                <div data-ux-datatables-modal>
                    <div data-ux-datatables-modal-body>
                        <form id="ux-datatables-edit-form">
                            <input name="product[name]" value="Desk" />
                        </form>
                    </div>
                    <button type="button" data-ux-datatables-submit>Save</button>
                </div>
            `,
            { onSubmit }
        )

        expect(adapter.isOpen()).toBe(true)
        expect(document.querySelector('[data-ux-datatables-modal]')).not.toBeNull()

        const submitButton = document.querySelector<HTMLButtonElement>(
            '[data-ux-datatables-submit]'
        )

        submitButton?.click()
        await Promise.resolve()

        expect(onSubmit).toHaveBeenCalledWith({ name: 'Desk' })

        adapter.replaceBody(`
            <form id="ux-datatables-edit-form">
                <input name="product[name]" value="Chair" />
            </form>
        `)

        expect(document.querySelector('[data-ux-datatables-modal-body]')?.innerHTML).toContain(
            'Chair'
        )

        await adapter.hide()

        expect(adapter.isOpen()).toBe(false)
        expect(document.querySelector('[data-ux-datatables-modal]')).toBeNull()
    })

    it('shows the translated saving label next to the spinner while submitting', async () => {
        const adapter = await createAdapter()
        let spinner = false
        let text = ''

        await adapter.show(
            `
                <div data-ux-datatables-modal>
                    <div data-ux-datatables-modal-body>
                        <form id="ux-datatables-edit-form"></form>
                    </div>
                    <button type="button" data-ux-datatables-submit data-ux-datatables-saving="Enregistrement...">Enregistrer</button>
                </div>
            `,
            {
                onSubmit: async () => {
                    const button = document.querySelector('[data-ux-datatables-submit]')
                    spinner = button?.querySelector('.spinner-border') !== null
                    text = button?.textContent?.trim() ?? ''
                },
            }
        )

        document.querySelector<HTMLButtonElement>('[data-ux-datatables-submit]')?.click()
        await Promise.resolve()

        expect(spinner).toBe(true)
        expect(text).toBe('Enregistrement...')
    })
})
