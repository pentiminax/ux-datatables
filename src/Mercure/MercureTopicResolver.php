<?php

declare(strict_types=1);

namespace Pentiminax\UX\DataTables\Mercure;

use Pentiminax\UX\DataTables\Model\AbstractDataTable;
use Pentiminax\UX\DataTables\Runtime\DataTableRuntime;
use Psr\Log\LoggerInterface;

/**
 * Resolves the authoritative Mercure config for a mutated entity, server-side.
 *
 * Injected into the mutation services so that delete/edit/edit-form/bulk mutations never trust
 * client-supplied topics. When the mutation comes from a resolved table, its Mercure configuration
 * is final: exactly what the render path serialized to the browser, and `null` means do not
 * publish. The bare entity-class resolver is used only when there is no table.
 *
 * The config resolver is optional: without Mercure installed there is nothing to resolve and
 * mutations keep working.
 */
class MercureTopicResolver
{
    public function __construct(
        private readonly DataTableRuntime $runtime,
        private readonly ?MercureConfigResolver $configResolver = null,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    public function resolveConfig(string $entityClass, ?AbstractDataTable $table = null): ?MercureConfig
    {
        if (null === $table) {
            return $this->configResolver?->resolveMercureConfig($entityClass);
        }

        // A column may mutate a related entity: the table's topics would carry the wrong ids.
        if ($this->runtime->definition($table)->entityClass() !== $entityClass) {
            return null;
        }

        try {
            // No data-provider query is triggered as a side effect of the mutation.
            return $this->runtime->mercureConfig($table);
        } catch (\Throwable $exception) {
            // The mutation has already committed: report the failure, never fail the request.
            $this->logger?->warning('Could not resolve the Mercure config of "{table}"; no update was published.', [
                'table'     => $table::class,
                'exception' => $exception,
            ]);

            return null;
        }
    }
}
