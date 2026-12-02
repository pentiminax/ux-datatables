const BUTTON_LIST_KEYS = new Set(['buttons', 'prefixButtons', 'postfixButtons', 'split'])

interface LayoutVisitor {
    /** A string naming a button, or the bare `buttons` feature when `isButtonList` is false. */
    name: (value: string, isButtonList: boolean) => void
    /** A button list key (`buttons`, `split`, ...) was found. */
    list: () => void
}

function walkLayout(layout: unknown, visitor: LayoutVisitor): void {
    const walk = (node: unknown, isButtonList: boolean) => {
        if (typeof node === 'string') {
            visitor.name(node, isButtonList)

            return
        }

        if (Array.isArray(node)) {
            for (const item of node) {
                walk(item, isButtonList)
            }

            return
        }

        if (typeof node !== 'object' || node === null) {
            return
        }

        for (const [key, value] of Object.entries(node)) {
            if (key === 'extend' && typeof value === 'string') {
                visitor.name(value, true)
            } else {
                // `paging.buttons` is a page-button count, not a Buttons list.
                const isButtonList =
                    BUTTON_LIST_KEYS.has(key) && typeof value === 'object' && value !== null

                if (isButtonList) {
                    visitor.list()
                }

                walk(value, isButtonList)
            }
        }
    }

    walk(layout, false)
}

export function hasButtonsInLayout(layout: unknown): boolean {
    let found = false

    walkLayout(layout, {
        name: (value, isButtonList) => {
            found ||= isButtonList || value === 'buttons'
        },
        list: () => {
            found = true
        },
    })

    return found
}

export function requiredExportPackages(layout: unknown): { jszip: boolean; pdfmake: boolean } {
    const required = { jszip: false, pdfmake: false }

    const markName = (name: string) => {
        required.jszip ||= name.startsWith('excel')
        required.pdfmake ||= name.startsWith('pdf')
    }

    walkLayout(layout, {
        name: (value, isButtonList) => {
            if (isButtonList) {
                markName(value)
            } else if (value === 'buttons') {
                // DataTables' default button set includes Excel and PDF
                required.jszip = required.pdfmake = true
            }
        },
        list: () => {},
    })

    return required
}
