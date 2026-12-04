<?php

declare(strict_types=1);

namespace Pentiminax\UX\DataTables\Tests\Support;

use Pentiminax\UX\DataTables\Contracts\MercurePublisherInterface;
use Pentiminax\UX\DataTables\Event\RowMutatedEvent;
use Pentiminax\UX\DataTables\Mercure\MercureTopicResolver;
use Pentiminax\UX\DataTables\Mercure\NullMercurePublisher;
use Pentiminax\UX\DataTables\Mutation\MutationNotifier;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\EventDispatcher\EventDispatcher;

final class TestMutationNotifier
{
    public static function make(
        ?MercurePublisherInterface $publisher = null,
        ?MercureTopicResolver $topicResolver = null,
        ?EventDispatcherInterface $eventDispatcher = null,
    ): MutationNotifier {
        return new MutationNotifier(
            $publisher       ?? new NullMercurePublisher(),
            $topicResolver   ?? new MercureTopicResolver(TestRuntime::make()),
            $eventDispatcher ?? new EventDispatcher(),
        );
    }

    /**
     * @param list<RowMutatedEvent> $events
     */
    public static function collecting(array &$events): EventDispatcher
    {
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(RowMutatedEvent::class, static function (RowMutatedEvent $event) use (&$events): void {
            $events[] = $event;
        });

        return $dispatcher;
    }
}
