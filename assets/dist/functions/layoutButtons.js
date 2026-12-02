const BUTTON_LIST_KEYS = new Set(['buttons', 'prefixButtons', 'postfixButtons', 'split']);
function walkLayout(layout, visitor) {
    const walk = (node, isButtonList) => {
        if (typeof node === 'string') {
            visitor.name(node, isButtonList);
            return;
        }
        if (Array.isArray(node)) {
            for (const item of node) {
                walk(item, isButtonList);
            }
            return;
        }
        if (typeof node !== 'object' || node === null) {
            return;
        }
        for (const [key, value] of Object.entries(node)) {
            if (key === 'extend' && typeof value === 'string') {
                visitor.name(value, true);
            }
            else {
                const isButtonList = BUTTON_LIST_KEYS.has(key) && typeof value === 'object' && value !== null;
                if (isButtonList) {
                    visitor.list();
                }
                walk(value, isButtonList);
            }
        }
    };
    walk(layout, false);
}
export function hasButtonsInLayout(layout) {
    let found = false;
    walkLayout(layout, {
        name: (value, isButtonList) => {
            found ||= isButtonList || value === 'buttons';
        },
        list: () => {
            found = true;
        },
    });
    return found;
}
export function requiredExportPackages(layout) {
    const required = { jszip: false, pdfmake: false };
    const markName = (name) => {
        required.jszip ||= name.startsWith('excel');
        required.pdfmake ||= name.startsWith('pdf');
    };
    walkLayout(layout, {
        name: (value, isButtonList) => {
            if (isButtonList) {
                markName(value);
            }
            else if (value === 'buttons') {
                required.jszip = required.pdfmake = true;
            }
        },
        list: () => { },
    });
    return required;
}
