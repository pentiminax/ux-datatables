<?php

declare(strict_types=1);

namespace Pentiminax\UX\DataTables\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class AssetsPackageManifestTest extends TestCase
{
    /**
     * Flex copies the enabled controllers' autoimports into controllers.json, and AssetMapper fails
     * when one is not in importmap.php. Only the package's own files and the symfony.importmap
     * entries are there on a fresh install.
     */
    #[Test]
    public function it_only_enables_autoimports_a_fresh_install_can_resolve(): void
    {
        $symfony = json_decode((string) file_get_contents(__DIR__.'/../../assets/package.json'), true, flags: \JSON_THROW_ON_ERROR)['symfony'];

        $unresolvable = [];
        foreach ($symfony['controllers'] as $name => $controller) {
            if (!($controller['enabled'] ?? false)) {
                continue;
            }

            foreach (array_keys(array_filter($controller['autoimport'] ?? [])) as $path) {
                $package = 1 === preg_match('#^(@[^/]+/[^/]+|[^/]+)#', $path, $match) ? $match[1] : $path;

                if ('@pentiminax/ux-datatables' !== $package && !isset($symfony['importmap'][$package])) {
                    $unresolvable[] = $name.': '.$path;
                }
            }
        }

        $this->assertSame([], $unresolvable);
    }
}
