<?php

declare(strict_types=1);

namespace Pentiminax\UX\DataTables\Mercure;

use Pentiminax\UX\DataTables\Contracts\MercurePublisherInterface;
use Pentiminax\UX\DataTables\Model\AbstractDataTable;

/**
 * @internal
 */
final class MutationUpdatePublisher
{
    /**
     * @param array<string, mixed> $data
     */
    public static function publish(
        MercurePublisherInterface $publisher,
        MercureTopicResolver $topicResolver,
        string $entityClass,
        ?AbstractDataTable $table,
        array $data,
    ): void {
        $config = $topicResolver->resolveConfig($entityClass, $table);

        if (null === $config) {
            return;
        }

        if ($config->withCredentials) {
            $publisher->publishPrivate($config->topics, $data);

            return;
        }

        $publisher->publish($config->topics, $data);
    }
}
