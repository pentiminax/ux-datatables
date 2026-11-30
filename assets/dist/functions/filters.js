import { BOOTSTRAP_FRAMEWORKS } from '../types/styleFramework.js';
import { applyFeatureLayout } from './featureLayout.js';
import { isRecord } from './htmlUtils.js';
import { createPopover } from './popover.js';
function isBootstrap(framework) {
    return BOOTSTRAP_FRAMEWORKS.includes(framework);
}
function inputClass(framework) {
    return isBootstrap(framework) ? 'form-control' : 'dt-filter-input';
}
function selectClass(framework) {
    return isBootstrap(framework) ? 'form-select' : 'dt-filter-input';
}
function optionEntries(options) {
    if (Array.isArray(options)) {
        return options.filter((pair) => Array.isArray(pair) && typeof pair[0] === 'string' && typeof pair[1] === 'string');
    }
    return Object.entries(options ?? {});
}
export function hasFilters(payload) {
    return Array.isArray(payload?.filters) && payload.filters.length > 0;
}
const RANGE_KEYS = ['from', 'to', 'min', 'max'];
const DECIMAL_NUMBER = /^[+-]?(\d+(\.\d*)?|\.\d+)$/;
function plainDecimal(value) {
    return DECIMAL_NUMBER.test(value.trim()) ? value.trim() : '';
}
function isFilledString(value) {
    return typeof value === 'string' && value.trim() !== '';
}
function normalizeValue(value) {
    if (typeof value === 'string')
        return isFilledString(value) ? value : null;
    if (Array.isArray(value)) {
        const items = value
            .filter((item) => typeof item === 'string' || typeof item === 'number')
            .map(String);
        return items.length === 0 ? null : items;
    }
    if (!isRecord(value))
        return null;
    const range = {};
    for (const key of RANGE_KEYS) {
        const bound = value[key];
        if (isFilledString(bound))
            range[key] = bound;
    }
    return Object.keys(range).length === 0 ? null : range;
}
const FUNNEL_ICON = '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" ' +
    'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
    '<path d="M3 4h14l-5.5 6.5V16l-3 1.5v-7L3 4z" /></svg>';
const ROTATE_CCW_ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" ' +
    'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
    '<path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8" />' +
    '<path d="M3 3v5h5" /></svg>';
export class FilterBar {
    framework;
    definitions;
    labels;
    controls = [];
    wrapper;
    popover;
    toggle;
    badge;
    headerResetButton = null;
    applied = {};
    reload = () => { };
    popoverController = null;
    constructor(payload, framework) {
        this.framework = framework;
        this.definitions = payload.filters ?? [];
        this.labels = payload.filterLabels ?? {};
        this.wrapper = document.createElement('div');
        this.wrapper.className = 'dt-filters';
        this.toggle = document.createElement('button');
        this.toggle.type = 'button';
        this.toggle.className = 'dt-filters-toggle';
        this.toggle.setAttribute('aria-expanded', 'false');
        this.toggle.setAttribute('aria-label', this.labels.title ?? 'Filters');
        this.toggle.innerHTML = FUNNEL_ICON;
        this.badge = document.createElement('span');
        this.badge.className = 'dt-filters-badge';
        this.badge.textContent = '0';
        this.toggle.appendChild(this.badge);
        this.wrapper.appendChild(this.toggle);
        if (payload.showHeaderResetButton === true) {
            this.headerResetButton = document.createElement('button');
            this.headerResetButton.type = 'button';
            this.headerResetButton.className = 'dt-filters-header-reset';
            this.headerResetButton.setAttribute('aria-label', this.labels.reset ?? 'Reset');
            this.headerResetButton.title = this.labels.reset ?? 'Reset';
            this.headerResetButton.innerHTML = ROTATE_CCW_ICON;
            const textSpan = document.createElement('span');
            textSpan.textContent = this.labels.reset ?? 'Reset';
            this.headerResetButton.appendChild(textSpan);
            this.headerResetButton.hidden = true;
            this.headerResetButton.addEventListener('click', () => this.resetFilters());
            this.wrapper.appendChild(this.headerResetButton);
        }
        this.popover = document.createElement('div');
        this.popover.className = 'dt-filters-popover';
        this.popover.hidden = true;
        this.wrapper.appendChild(this.popover);
    }
    collectValues() {
        return this.applied;
    }
    snapshot() {
        const out = {};
        for (const control of this.controls) {
            const value = normalizeValue(control.getValue());
            if (value !== null) {
                out[control.definition.name] = value;
            }
        }
        return out;
    }
    restoreValues(values) {
        if (!isRecord(values)) {
            return;
        }
        const definitionsByName = new Map(this.definitions.map((def) => [def.name, def]));
        this.applied = {};
        for (const [key, val] of Object.entries(values)) {
            const def = definitionsByName.get(key);
            if (!def) {
                continue;
            }
            const norm = normalizeValue(val);
            if (norm === null) {
                continue;
            }
            const validated = this.validateValueForDefinition(def, norm);
            if (validated !== null) {
                this.applied[key] = validated;
            }
        }
        for (const control of this.controls) {
            const val = this.applied[control.definition.name] ?? null;
            control.setValue(val);
        }
        this.updateBadge();
    }
    validateValueForDefinition(definition, value) {
        switch (definition.type) {
            case 'select': {
                const validKeys = new Set(optionEntries(definition.options).map(([key]) => key));
                if (definition.multiple === true) {
                    if (Array.isArray(value)) {
                        const filtered = value.filter((v) => validKeys.has(v));
                        return filtered.length > 0 ? filtered : null;
                    }
                    if (typeof value === 'string' && validKeys.has(value)) {
                        return [value];
                    }
                    return null;
                }
                if (typeof value === 'string' && validKeys.has(value)) {
                    return value;
                }
                return null;
            }
            case 'ternary': {
                if (value === 'true' || value === 'false') {
                    return value;
                }
                return null;
            }
            case 'checkbox': {
                if (value === '1' || value === 'true') {
                    return '1';
                }
                return null;
            }
            case 'dateRange':
                return isRecord(value) ? value : null;
            case 'numberRange': {
                if (!isRecord(value) || Array.isArray(value))
                    return null;
                const record = value;
                const range = {};
                for (const key of ['min', 'max']) {
                    const bound = record[key];
                    if (typeof bound === 'string' && DECIMAL_NUMBER.test(bound.trim())) {
                        range[key] = bound.trim();
                    }
                }
                return Object.keys(range).length === 0 ? null : range;
            }
            default:
                return typeof value === 'string' ? value : null;
        }
    }
    render(reload) {
        this.reload = reload;
        this.popover.appendChild(this.buildHeader());
        const body = document.createElement('div');
        body.className = 'dt-filters-popover__body';
        for (const definition of this.definitions) {
            const { wrapper, control } = this.buildControl(definition);
            if (this.applied[definition.name] !== undefined) {
                control.setValue(this.applied[definition.name]);
            }
            this.controls.push(control);
            body.appendChild(wrapper);
        }
        this.popover.appendChild(body);
        this.popover.appendChild(this.buildFooter());
        this.popoverController = createPopover({
            wrapper: this.wrapper,
            panel: this.popover,
            toggle: this.toggle,
        });
        this.toggle.addEventListener('click', () => this.popoverController?.toggle());
        this.updateBadge();
        return this.wrapper;
    }
    buildHeader() {
        const header = document.createElement('div');
        header.className = 'dt-filters-popover__header';
        const title = document.createElement('span');
        title.className = 'dt-filters-popover__title';
        title.textContent = this.labels.title ?? 'Filters';
        const reset = document.createElement('button');
        reset.type = 'button';
        reset.className = 'dt-filters-reset';
        reset.textContent = this.labels.reset ?? 'Reset';
        reset.addEventListener('click', () => this.resetFilters());
        header.appendChild(title);
        header.appendChild(reset);
        return header;
    }
    buildFooter() {
        const footer = document.createElement('div');
        footer.className = 'dt-filters-popover__footer';
        const apply = document.createElement('button');
        apply.type = 'button';
        apply.className = 'dt-filters-apply';
        apply.textContent = this.labels.apply ?? 'Apply filters';
        apply.addEventListener('click', () => this.applyFilters());
        footer.appendChild(apply);
        return footer;
    }
    applyFilters() {
        this.applied = this.snapshot();
        this.updateBadge();
        this.popoverController?.close();
        this.reload();
    }
    closePopover() {
        this.popoverController?.close();
    }
    resetFilters() {
        for (const control of this.controls) {
            control.reset();
        }
        this.applied = {};
        this.updateBadge();
        this.reload();
    }
    updateBadge() {
        const count = Object.keys(this.applied).length;
        this.badge.textContent = String(count);
        this.toggle.classList.toggle('dt-filters-toggle--active', count > 0);
        if (this.headerResetButton) {
            this.headerResetButton.hidden = count === 0;
        }
    }
    buildControl(definition) {
        const wrapper = document.createElement('div');
        wrapper.className = 'dt-filter';
        if (definition.type === 'checkbox') {
            return { wrapper, control: this.buildCheckbox(definition, wrapper) };
        }
        const label = document.createElement('label');
        label.className = isBootstrap(this.framework) ? 'form-label' : 'dt-filter-label';
        label.textContent = definition.label ?? definition.name;
        wrapper.appendChild(label);
        const control = this.buildField(definition, wrapper);
        return { wrapper, control };
    }
    buildField(definition, wrapper) {
        switch (definition.type) {
            case 'select':
                return this.buildSelect(definition, wrapper);
            case 'ternary':
                return this.buildTernary(definition, wrapper);
            case 'dateRange':
                return this.buildDateRange(definition, wrapper);
            case 'numberRange':
                return this.buildNumberRange(definition, wrapper);
            default:
                return this.buildText(definition, wrapper);
        }
    }
    buildText(definition, wrapper) {
        const input = document.createElement('input');
        input.type = 'search';
        input.className = inputClass(this.framework);
        input.name = `filters[${definition.name}]`;
        if (definition.placeholder)
            input.placeholder = definition.placeholder;
        wrapper.appendChild(input);
        return {
            definition,
            getValue: () => input.value,
            setValue: (value) => {
                input.value = typeof value === 'string' ? value : '';
            },
            reset: () => {
                input.value = '';
            },
        };
    }
    buildSelect(definition, wrapper) {
        const select = document.createElement('select');
        select.className = selectClass(this.framework);
        select.name = `filters[${definition.name}]`;
        select.multiple = definition.multiple === true;
        if (!select.multiple) {
            const empty = document.createElement('option');
            empty.value = '';
            empty.textContent = definition.placeholder ?? this.labels.all ?? 'All';
            select.appendChild(empty);
        }
        for (const [value, optLabel] of optionEntries(definition.options)) {
            const option = document.createElement('option');
            option.value = value;
            option.textContent = optLabel;
            select.appendChild(option);
        }
        wrapper.appendChild(select);
        return {
            definition,
            getValue: () => select.multiple
                ? [...select.selectedOptions].map((o) => o.value).filter((v) => v !== '')
                : select.value,
            setValue: (value) => {
                if (select.multiple && Array.isArray(value)) {
                    for (const opt of Array.from(select.options)) {
                        opt.selected = value.includes(opt.value);
                    }
                }
                else if (typeof value === 'string') {
                    select.value = value;
                }
                else {
                    select.selectedIndex = select.multiple ? -1 : 0;
                }
            },
            reset: () => {
                select.selectedIndex = select.multiple ? -1 : 0;
            },
        };
    }
    buildTernary(definition, wrapper) {
        const select = document.createElement('select');
        select.className = selectClass(this.framework);
        select.name = `filters[${definition.name}]`;
        const optionsMap = [
            ['', definition.placeholder ?? this.labels.all ?? 'All'],
            ['true', definition.trueLabel ?? 'Yes'],
            ['false', definition.falseLabel ?? 'No'],
        ];
        for (const [value, optLabel] of optionsMap) {
            const option = document.createElement('option');
            option.value = value;
            option.textContent = optLabel;
            select.appendChild(option);
        }
        wrapper.appendChild(select);
        return {
            definition,
            getValue: () => select.value,
            setValue: (value) => {
                select.value = typeof value === 'string' ? value : '';
            },
            reset: () => {
                select.selectedIndex = 0;
            },
        };
    }
    buildDateRange(definition, wrapper) {
        const group = document.createElement('div');
        group.className = isBootstrap(this.framework)
            ? 'dt-filter-range d-flex gap-1'
            : 'dt-filter-range';
        const from = document.createElement('input');
        from.type = 'date';
        from.className = inputClass(this.framework);
        from.name = `filters[${definition.name}][from]`;
        const to = document.createElement('input');
        to.type = 'date';
        to.className = inputClass(this.framework);
        to.name = `filters[${definition.name}][to]`;
        group.appendChild(from);
        group.appendChild(to);
        wrapper.appendChild(group);
        return {
            definition,
            getValue: () => ({ from: from.value, to: to.value }),
            setValue: (value) => {
                if (value && typeof value === 'object' && !Array.isArray(value)) {
                    from.value = value.from ?? '';
                    to.value = value.to ?? '';
                }
                else {
                    from.value = '';
                    to.value = '';
                }
            },
            reset: () => {
                from.value = '';
                to.value = '';
            },
        };
    }
    buildNumberRange(definition, wrapper) {
        const group = document.createElement('div');
        group.className = isBootstrap(this.framework)
            ? 'dt-filter-range d-flex gap-1'
            : 'dt-filter-range';
        const label = definition.label ?? definition.name;
        const buildInput = (bound, fallback, placeholder) => {
            const input = document.createElement('input');
            input.type = 'number';
            input.step = 'any';
            input.className = inputClass(this.framework);
            input.name = `filters[${definition.name}][${bound}]`;
            input.placeholder = placeholder ?? fallback;
            input.setAttribute('aria-label', `${label} (${input.placeholder})`);
            group.appendChild(input);
            return input;
        };
        const min = buildInput('min', 'Min', definition.minPlaceholder);
        const max = buildInput('max', 'Max', definition.maxPlaceholder);
        wrapper.appendChild(group);
        return {
            definition,
            getValue: () => ({ min: plainDecimal(min.value), max: plainDecimal(max.value) }),
            setValue: (value) => {
                const range = isRecord(value) && !Array.isArray(value) ? value : {};
                min.value = typeof range.min === 'string' ? range.min : '';
                max.value = typeof range.max === 'string' ? range.max : '';
            },
            reset: () => {
                min.value = '';
                max.value = '';
            },
        };
    }
    buildCheckbox(definition, wrapper) {
        wrapper.classList.add('dt-filter--checkbox');
        const label = document.createElement('label');
        label.className = 'dt-filter-checkbox-label';
        const input = document.createElement('input');
        input.type = 'checkbox';
        input.className = isBootstrap(this.framework) ? 'form-check-input' : 'dt-filter-checkbox';
        input.name = `filters[${definition.name}]`;
        input.value = '1';
        const text = document.createElement('span');
        text.textContent = definition.label ?? definition.name;
        label.appendChild(input);
        label.appendChild(text);
        wrapper.appendChild(label);
        return {
            definition,
            getValue: () => (input.checked ? '1' : ''),
            setValue: (value) => {
                input.checked = value === '1' || value === 'true';
            },
            reset: () => {
                input.checked = false;
            },
        };
    }
}
const registeredOn = new WeakSet();
function hasAjaxSource(settings) {
    return Boolean(settings?.ajax || settings?.oFeatures?.bServerSide);
}
export function registerFilterFeature(DataTable) {
    if (registeredOn.has(DataTable)) {
        return;
    }
    registeredOn.add(DataTable);
    DataTable.feature.register('filters', (settings, opts) => {
        const instance = opts?.instance;
        if (!instance) {
            return document.createElement('div');
        }
        if (!hasAjaxSource(settings)) {
            console.warn('[ux-datatables] Filters require an Ajax source; enable serverSide() to use them.');
            return document.createElement('div');
        }
        const api = new DataTable.Api(settings);
        return instance.render(() => api.ajax.reload(null, true));
    });
}
function chainFilterState(payload, filterBar) {
    const userStateSaveParams = payload.stateSaveParams;
    payload.stateSaveParams = (settings, data) => {
        if (typeof userStateSaveParams === 'function') {
            userStateSaveParams(settings, data);
        }
        data.uxFilters = filterBar.collectValues();
    };
    const userStateLoaded = payload.stateLoaded;
    payload.stateLoaded = (settings, data) => {
        if (typeof userStateLoaded === 'function') {
            userStateLoaded(settings, data);
        }
        if (data?.uxFilters) {
            filterBar.restoreValues(data.uxFilters);
        }
    };
}
export function installFilterBar(payload, DataTable, framework) {
    registerFilterFeature(DataTable);
    if (!hasFilters(payload)) {
        return null;
    }
    const filterBar = new FilterBar(payload, framework);
    applyFeatureLayout(payload, 'filters', { filters: { instance: filterBar } }, { position: 'topEnd', before: ['search'] });
    if (payload.stateSave) {
        chainFilterState(payload, filterBar);
    }
    return filterBar;
}
