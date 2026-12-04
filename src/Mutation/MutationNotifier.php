<?php

declare(strict_types=1);

namespace Pentiminax\UX\DataTables\Mutation;

use Pentiminax\UX\DataTables\Contracts\MercurePublisherInterface;
use Pentiminax\UX\DataTables\Event\RowMutatedEvent;
use Pentiminax\UX\DataTables\Mercure\MercureTopicResolver;
use Pentiminax\UX\DataTables\Model\AbstractDataTable;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Announces a flushed mutation: Mercure first, then the {@see RowMutatedEvent}.
 *
 * @internal
 */
final class MutationNotifier
{
    public function __construct(
        private readonly MercurePublisherInterface $publisher,
        private readonly MercureTopicResolver $topicResolver,
        private readonly EventDispatcherInterface $eventDispatcher,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public function rowMutated(RowMutatedEvent $event, string $entityClass, ?AbstractDataTable $table, array $data): void
    {
        $this->publish($entityClass, $table, $data);

        $this->eventDispatcher->dispatch($event);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function publish(string $entityClass, ?AbstractDataTable $table, array $data): void
    {
        $config = $this->topicResolver->resolveConfig($entityClass, $table);

        if (null === $config) {
            return;
        }

        if ($config->withCredentials) {
            $this->publisher->publishPrivate($config->topics, $data);

            return;
        }

        $this->publisher->publish($config->topics, $data);
    }
}
