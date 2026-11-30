import { escapeHtml } from '../functions/htmlUtils.js';
import { resolveModalAdapter } from '../modal/resolveModalAdapter.js';
import { BOOTSTRAP_FRAMEWORKS } from '../types/styleFramework.js';
let confirmCount = 0;
export async function confirmAction(request) {
    const modal = await resolveModalAdapter(request.adapterKey ?? null, request.framework);
    if (!modal) {
        return confirm(request.message);
    }
    return await new Promise((resolve) => {
        let answered = false;
        const answer = async (value, adapter) => {
            if (answered) {
                return;
            }
            answered = true;
            if (value) {
                await adapter.hide();
            }
            resolve(value);
        };
        void modal
            .show(buildHtml(request), {
            onSubmit: async () => {
                await answer(true, modal);
            },
            onCancel: () => {
                void answer(false, modal);
            },
        })
            .then(() => {
            if (!answered && !modal.isOpen()) {
                answered = true;
                resolve(confirm(request.message));
            }
        });
    });
}
function buildHtml(request) {
    const message = escapeHtml(request.message);
    const confirmLabel = escapeHtml(request.confirmLabel);
    const cancelLabel = escapeHtml(request.cancelLabel);
    const messageId = `ux-datatables-confirm-message-${++confirmCount}`;
    const body = `<form id="ux-datatables-edit-form"><p class="dt-bulk-confirm__message" id="${messageId}">${message}</p></form>`;
    if (BOOTSTRAP_FRAMEWORKS.includes(request.framework)) {
        return `<div class="modal fade" tabindex="-1" aria-hidden="true" aria-labelledby="${messageId}" data-ux-datatables-modal>
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-body" data-ux-datatables-modal-body>${body}</div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" data-ux-datatables-cancel>${cancelLabel}</button>
                <button type="button" class="btn btn-primary" data-ux-datatables-submit>${confirmLabel}</button>
            </div>
        </div>
    </div>
</div>`;
    }
    return `<dialog class="dt-modal" aria-labelledby="${messageId}" data-ux-datatables-modal>
    <div class="dt-modal-body" data-ux-datatables-modal-body>${body}</div>
    <div class="dt-modal-footer">
        <button type="button" class="dt-button" data-ux-datatables-cancel>${cancelLabel}</button>
        <button type="button" class="dt-button dt-button-primary" data-ux-datatables-submit>${confirmLabel}</button>
    </div>
</dialog>`;
}
