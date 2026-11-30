import { requiredExportPackages } from './layoutButtons.js';
import { defaultExport, packageLoaders } from './packageLoaders.js';
export { requiredExportPackages };
async function loadExportPackage(name, required) {
    if (!required) {
        return null;
    }
    const buttons = name === 'jszip' ? 'Excel' : 'PDF';
    if (!packageLoaders.has(name)) {
        console.warn(`The "${name}" package is not registered, so the ${buttons} buttons are unavailable. Install it and register it with packageLoaders.register('${name}', loader).`);
        return null;
    }
    try {
        return await packageLoaders.load(name);
    }
    catch (error) {
        console.warn(`The "${name}" package failed to load, so the ${buttons} buttons are unavailable.`, error);
        return null;
    }
}
export async function loadButtonsLibrary(DataTable, framework, layout) {
    const required = requiredExportPackages(layout);
    const [, jszip, pdfMake] = await Promise.all([
        packageLoaders.load('buttons', framework),
        loadExportPackage('jszip', required.jszip),
        loadExportPackage('pdfmake', required.pdfmake),
    ]);
    if (jszip) {
        DataTable.Buttons.jszip(defaultExport(jszip));
    }
    if (pdfMake) {
        DataTable.Buttons.pdfMake(defaultExport(pdfMake));
    }
}
//# sourceMappingURL=loadButtonsLibrary.js.map