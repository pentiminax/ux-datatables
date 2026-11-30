import type { StyleFramework } from '../types/styleFramework.js';
import { requiredExportPackages } from './layoutButtons.js';
export { requiredExportPackages };
export declare function loadButtonsLibrary(DataTable: {
    Buttons: {
        jszip: (jszip: unknown) => void;
        pdfMake: (pdfMake: unknown) => void;
    };
}, framework: StyleFramework, layout: unknown): Promise<void>;
