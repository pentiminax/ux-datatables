import { readFileSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const SOURCE_ROOT = join(__dirname, '..')
const STATIC_SPECIFIER = /^(?:import|export)(?! type)[^'"]*?\bfrom\s*'(\.[^']+)'/gm

function staticModulesFrom(entry: string): Set<string> {
    const visited = new Set<string>()
    const queue = [join(SOURCE_ROOT, entry)]

    while (queue.length > 0) {
        const file = queue.pop() as string
        if (visited.has(file)) {
            continue
        }
        visited.add(file)

        for (const [, specifier] of readFileSync(file, 'utf8').matchAll(STATIC_SPECIFIER)) {
            queue.push(resolve(dirname(file), specifier.replace(/\.js$/, '.ts')))
        }
    }

    return new Set([...visited].map((file) => file.slice(SOURCE_ROOT.length + 1)))
}

describe('lazy features', () => {
    it('keeps every feature module out of the static graph of the core entry', () => {
        const staticModules = staticModulesFrom('core.ts')

        for (const feature of [
            'functions/filters.ts',
            'bulk/BulkActionBar.ts',
            'functions/apiPlatformAdapter.ts',
            'functions/columnSummaries.ts',
            'functions/urlState.ts',
            'functions/polling.ts',
            'functions/requestParams.ts',
            'functions/serverExport.ts',
            'functions/applyCustomButtonActions.ts',
            'functions/highlightUpdates.ts',
        ]) {
            expect(staticModules, feature).not.toContain(feature)
        }
    })
})
