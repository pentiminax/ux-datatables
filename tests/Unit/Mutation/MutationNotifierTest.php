<?php

declare(strict_types=1);

namespace Pentiminax\UX\DataTables\Tests\Unit\Mutation;

use Pentiminax\UX\DataTables\Attribute\AsDataTable;
use Pentiminax\UX\DataTables\Column\TextColumn;
use Pentiminax\UX\DataTables\Contracts\MercurePublisherInterface;
use Pentiminax\UX\DataTables\Mercure\MercureConfig;
use Pentiminax\UX\DataTables\Mercure\MercureConfigResolver;
use Pentiminax\UX\DataTables\Mercure\MercureHubUrlResolver;
use Pentiminax\UX\DataTables\Mercure\MercureTableConfigResolver;
use Pentiminax\UX\DataTables\Mercure\MercureTopicResolver;
use Pentiminax\UX\DataTables\Model\AbstractDataTable;
use Pentiminax\UX\DataTables\Model\DataTable;
use Pentiminax\UX\DataTables\Mutation\MutationNotifier;
use Pentiminax\UX\DataTables\Runtime\DataTableRuntime;
use Pentiminax\UX\DataTables\Tests\Support\BuildsRuntime;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventDispatcher;

/**
 * @internal
 */
#[CoversClass(MutationNotifier::class)]
#[CoversClass(MercureTopicResolver::class)]
final class MutationNotifierTest extends TestCase
{
    use BuildsRuntime;

    private const DATA = ['type' => 'delete', 'id' => '5'];

    #[Test]
    public function it_publishes_nothing_for_a_table_without_a_mercure_opt_in(): void
    {
        $publisher = new RecordingMercurePublisher();

        $this->publish($publisher, new MutationNoOptInTable());

        $this->assertSame([], $publisher->calls);
    }

    #[Test]
    public function it_publishes_nothing_for_a_table_that_opted_out(): void
    {
        $publisher = new RecordingMercurePublisher();

        $this->publish($publisher, new MutationOptOutTable());

        $this->assertSame([], $publisher->calls);
    }

    #[Test]
    public function it_publishes_privately_when_the_table_subscribes_with_credentials(): void
    {
        $publisher = new RecordingMercurePublisher();

        $this->publish($publisher, new MutationCredentialedTable());

        $this->assertSame([['private', ['/books/{id}']]], $publisher->calls);
    }

    #[Test]
    public function it_publishes_publicly_when_the_table_subscribes_without_credentials(): void
    {
        $publisher = new RecordingMercurePublisher();

        $this->publish($publisher, new MutationPublicTable());

        $this->assertSame([['public', ['/books/{id}']]], $publisher->calls);
    }

    #[Test]
    public function it_keeps_the_credentials_of_an_inline_table_with_a_manual_config(): void
    {
        $publisher = new RecordingMercurePublisher();

        $this->publish($publisher, new MutationInlineCredentialedTable());

        $this->assertSame([['private', ['/books/{id}']]], $publisher->calls);
    }

    #[Test]
    public function it_publishes_nothing_when_the_mutated_entity_is_not_the_tables_entity(): void
    {
        $publisher = new RecordingMercurePublisher();

        $configResolver = $this->createStub(MercureConfigResolver::class);
        $configResolver->method('resolveMercureConfig')->willReturn(new MercureConfig(['/entity/{id}']));

        $resolver = new MercureTopicResolver($this->runtime('https://hub.example/.well-known/mercure'), $configResolver);

        (new MutationNotifier($publisher, $resolver, new EventDispatcher()))->publish(self::class, new MutationPublicTable(), self::DATA);

        $this->assertSame([], $publisher->calls);
    }

    #[Test]
    public function it_falls_back_to_the_entity_resolver_only_without_a_table(): void
    {
        $publisher = new RecordingMercurePublisher();

        $configResolver = $this->createStub(MercureConfigResolver::class);
        $configResolver->method('resolveMercureConfig')->willReturn(new MercureConfig(['/entity/{id}']));

        $resolver = new MercureTopicResolver(self::buildRuntime(), $configResolver);

        (new MutationNotifier($publisher, $resolver, new EventDispatcher()))->publish(\stdClass::class, null, self::DATA);

        $this->assertSame([['public', ['/entity/{id}']]], $publisher->calls);
    }

    #[Test]
    public function it_logs_and_publishes_nothing_when_the_table_config_cannot_be_resolved(): void
    {
        $publisher = new RecordingMercurePublisher();
        $logger    = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning');

        $resolver = new MercureTopicResolver($this->runtime(null), logger: $logger);

        (new MutationNotifier($publisher, $resolver, new EventDispatcher()))->publish(\stdClass::class, new MutationCredentialedTable(), self::DATA);

        $this->assertSame([], $publisher->calls);
    }

    private function publish(RecordingMercurePublisher $publisher, AbstractDataTable $table): void
    {
        $configResolver = $this->createStub(MercureConfigResolver::class);
        $configResolver->method('resolveMercureConfig')->willReturn(new MercureConfig(['/entity/{id}']));

        $resolver = new MercureTopicResolver($this->runtime('https://hub.example/.well-known/mercure'), $configResolver);

        (new MutationNotifier($publisher, $resolver, new EventDispatcher()))->publish(\stdClass::class, $table, self::DATA);
    }

    private function runtime(?string $hubUrl): DataTableRuntime
    {
        $hub = $this->createStub(MercureHubUrlResolver::class);
        $hub->method('resolveHubUrl')->willReturn($hubUrl);

        return self::buildRuntime(mercure: new MercureTableConfigResolver(hubUrlResolver: $hub));
    }
}

final class RecordingMercurePublisher implements MercurePublisherInterface
{
    /**
     * @var list<array{string, string|string[]}>
     */
    public array $calls = [];

    public function publish(string|array $topics, array $data = []): string
    {
        $this->calls[] = ['public', $topics];

        return '';
    }

    public function publishPrivate(string|array $topics, array $data = []): string
    {
        $this->calls[] = ['private', $topics];

        return '';
    }
}

#[AsDataTable(entityClass: \stdClass::class)]
final class MutationNoOptInTable extends AbstractDataTable
{
    public function configureDataTable(DataTable $table): DataTable
    {
        return $table->serverSide();
    }

    public function configureColumns(): iterable
    {
        yield TextColumn::new('id');
    }
}

#[AsDataTable(entityClass: \stdClass::class, mercure: false)]
final class MutationOptOutTable extends AbstractDataTable
{
    public function configureDataTable(DataTable $table): DataTable
    {
        return $table->serverSide();
    }

    public function configureColumns(): iterable
    {
        yield TextColumn::new('id');
    }
}

#[AsDataTable(entityClass: \stdClass::class, mercure: ['topics' => ['/books/{id}'], 'withCredentials' => true])]
final class MutationCredentialedTable extends AbstractDataTable
{
    public function configureDataTable(DataTable $table): DataTable
    {
        return $table->serverSide();
    }

    public function configureColumns(): iterable
    {
        yield TextColumn::new('id');
    }
}

#[AsDataTable(entityClass: \stdClass::class, mercure: ['topics' => ['/books/{id}']])]
final class MutationPublicTable extends AbstractDataTable
{
    public function configureDataTable(DataTable $table): DataTable
    {
        return $table->serverSide();
    }

    public function configureColumns(): iterable
    {
        yield TextColumn::new('id');
    }
}

#[AsDataTable(entityClass: \stdClass::class, mercure: ['topics' => ['/books/{id}'], 'withCredentials' => true])]
final class MutationInlineCredentialedTable extends AbstractDataTable
{
    public function configureDataTable(DataTable $table): DataTable
    {
        return $table->data([['id' => 1]]);
    }

    public function configureColumns(): iterable
    {
        yield TextColumn::new('id');
    }
}
