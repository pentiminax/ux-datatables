<?php

declare(strict_types=1);

namespace Pentiminax\UX\DataTables\ApiPlatform;

/**
 * @internal
 */
final class ApiResourcePath
{
    public static function build(?string $routePrefix, string $uriTemplate): string
    {
        if (null === $routePrefix || '' === $routePrefix) {
            return $uriTemplate;
        }

        return rtrim($routePrefix, '/').'/'.ltrim($uriTemplate, '/');
    }

    public static function withoutFormatSuffix(string $path): string
    {
        foreach (['{._format}', '.{_format}'] as $suffix) {
            if (str_ends_with($path, $suffix)) {
                return substr($path, 0, -\strlen($suffix));
            }
        }

        return $path;
    }
}
