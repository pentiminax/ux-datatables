import { escapeHtml, isAllowedUrlProtocol, isUnsafeUrl, withDefaultProtocol, } from '../functions/htmlUtils.js';
export const urlColumnRenderer = {
    matches(column) {
        const opts = (column?.customOptions ?? {});
        return (true === opts.isUrl ||
            opts.target !== undefined ||
            opts.displayValue !== undefined ||
            true === opts.showExternalIcon ||
            opts.defaultProtocol !== undefined ||
            opts.allowedProtocols !== undefined);
    },
    configure(column) {
        const { target, displayValue, showExternalIcon, defaultProtocol, allowedProtocols, renderEmptyAsAnchor, hasUrlResolver, } = (column.customOptions ?? {});
        column.render = (data, type, row) => {
            if (type !== 'display') {
                return data;
            }
            const key = column.data ?? column.name;
            const resolvedHref = typeof key === 'string' ? row.__ux_datatables_urls?.[key] : undefined;
            const rawHref = resolvedHref
                ? resolvedHref
                : true === hasUrlResolver
                    ? ''
                    : typeof data === 'string'
                        ? data
                        : '';
            if ('' === rawHref && true !== renderEmptyAsAnchor) {
                return escapeHtml(String(displayValue ?? data ?? ''));
            }
            const href = withDefaultProtocol(rawHref, defaultProtocol);
            if (isUnsafeUrl(href) || !isAllowedUrlProtocol(href, allowedProtocols)) {
                return escapeHtml(String(data ?? ''));
            }
            const escapedHref = escapeHtml(href);
            const text = escapeHtml(String(displayValue ?? data ?? href));
            const attrs = [`href="${escapedHref}"`];
            if (target) {
                attrs.push(`target="${escapeHtml(target)}"`);
            }
            if (target === '_blank') {
                attrs.push('rel="noopener noreferrer"');
            }
            let html = `<a ${attrs.join(' ')}>${text}</a>`;
            if (showExternalIcon) {
                html += ' <span aria-label="external link">&#x2197;</span>';
            }
            return html;
        };
    },
};
//# sourceMappingURL=urlColumnRenderer.js.map