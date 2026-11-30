<?php

declare(strict_types=1);

namespace Pentiminax\UX\DataTables\Tests\Unit\Mercure;

use Pentiminax\UX\DataTables\Attribute\AsDataTable;
use Pentiminax\UX\DataTables\Column\TextColumn;
use Pentiminax\UX\DataTables\Contracts\DataProviderInterface;
use Pentiminax\UX\DataTables\Mercure\MercureConfig;
use Pentiminax\UX\DataTables\Mercure\MercureConfigResolver;
use Pentiminax\UX\DataTables\Mercure\MercureHubUrlResolver;
use Pentiminax\UX\DataTables\Mercure\MercureTableConfigResolver;
use Pentiminax\UX\DataTables\Mercure\MercureTopicResolver;
use Pentiminax\UX\DataTables\Model\AbstractDataTable;
use Pentiminax\UX\DataTables\Model\DataTable;
use Pentiminax\UX\DataTables\Runtime\DataTableRuntime;
use Pentiminax\UX\DataTables\Runtime\RenderingPreparer;
use Pentiminax\UX\DataTables\Security\AuthorizationChecker;
use Pentiminax\UX\DataTables\Tests\Support\BuildsRuntime;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @internal
 */
#[CoversClass(MercureTopicResolver::class)]
final class MercureTopicResolverTest extends TestCase
{
    use BuildsRuntime;

    /**
     * The topics the bare entity-class resolver produces.
     */
    private const BARE_RESOLVER_TOPICS = ['/server/topic-resolver-fixtures/{id}'];

    private const HUB_URL = 'https://hub.example/.well-known/mercure';

    #[Test]
    public function it_falls_back_to_the_bare_entity_class_resolver_without_a_data_table(): void
    {
        $resolver = new MercureTopicResolver(self::buildRuntime(), $this->resolverReturning(self::BARE_RESOLVER_TOPICS));

        $this->assertSame(self::BARE_RESOLVER_TOPICS, $resolver->resolveConfig(TopicResolverFixture::class)?->topics);
    }

    #[Test]
    public function it_resolves_no_config_when_no_mercure_config_resolver_is_available(): void
    {
        $this->assertNull((new MercureTopicResolver(self::buildRuntime()))->resolveConfig(TopicResolverFixture::class));
    }

    #[Test]
    public function it_uses_the_datatables_own_mercure_topics_whatever_its_service_id(): void
    {
        $configResolver = $this->createMock(MercureConfigResolver::class);
        $configResolver->expects($this->never())->method('resolveMercureConfig');

        $dataProviderSpy = $this->createMock(DataProviderInterface::class);
        $dataProviderSpy->expects($this->never())->method('fetchData');

        $resolver = new MercureTopicResolver($this->runtime(self::HUB_URL), $configResolver);

        $this->assertSame(
            ['/datatable-instance/topic'],
            $resolver->resolveConfig(TopicResolverFixture::class, new TopicResolverServerSideFixtureDataTable($dataProviderSpy))?->topics,
        );
    }

    #[Test]
    public function it_resolves_client_side_datatable_topics_without_hydrating_data(): void
    {
        $dataProviderSpy = $this->createMock(DataProviderInterface::class);
        $dataProviderSpy->expects($this->never())->method('fetchData');

        $resolver = new MercureTopicResolver($this->runtime(self::HUB_URL));

        $this->assertSame(
            ['/client-side/topic'],
            $resolver->resolveConfig(TopicResolverFixture::class, new TopicResolverClientSideFixtureDataTable($dataProviderSpy))?->topics,
        );
    }

    #[Test]
    public function it_does_not_fall_back_to_the_bare_resolver_when_the_table_config_is_unresolvable(): void
    {
        $configResolver = $this->createMock(MercureConfigResolver::class);
        $configResolver->expects($this->never())->method('resolveMercureConfig');

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning');

        $resolver = new MercureTopicResolver($this->runtime(null), $configResolver, $logger);

        $this->assertNull($resolver->resolveConfig(TopicResolverFixture::class, new TopicResolverServerSideFixtureDataTable()));
    }

    /**
     * @param string[] $topics
     */
    private function resolverReturning(array $topics): MercureConfigResolver
    {
        $resolver = $this->createMock(MercureConfigResolver::class);
        $resolver->method('resolveMercureConfig')
            ->with(TopicResolverFixture::class)
            ->willReturn(new MercureConfig(topics: $topics, hubUrl: self::HUB_URL));

        return $resolver;
    }

    private function runtime(?string $hubUrl): DataTableRuntime
    {
        $checker = new AuthorizationChecker();

        return self::buildRuntime(
            checker: $checker,
            mercure: new MercureTableConfigResolver(hubUrlResolver: $this->hubUrlResolver($hubUrl)),
        );
    }

    private function hubUrlResolver(?string $hubUrl): MercureHubUrlResolver
    {
        $hubUrlResolver = $this->createStub(MercureHubUrlResolver::class);
        $hubUrlResolver->method('resolveHubUrl')->willReturn($hubUrl);

        return $hubUrlResolver;
    }
}

final class TopicResolverFixture
{
}

/**
 * A server-side DataTable with a manual Mercure configuration, mirroring
 * exactly what RenderingPreparer::configureMercure() would resolve at
 * render time. Server-side so that getDataTable() never triggers a data
 * fetch (AbstractDataTable::shouldHydrateClientSideData() short-circuits).
 *
 * Constructed with a hub URL resolver returning null, configureMercure()
 * throws a LogicException instead: the topic resolution must swallow it and
 * fall back to the bare entity-class resolver rather than bubbling up.
 */
#[AsDataTable(entityClass: TopicResolverFixture::class, mercure: true)]
final class TopicResolverServerSideFixtureDataTable extends AbstractDataTable
{
    public function __construct(
        private readonly ?DataProviderInterface $dataProviderSpy = null,
    ) {
    }

    public function configureDataTable(DataTable $table): DataTable
    {
        return $table
            ->serverSide()
            ->mercure(topics: ['/datatable-instance/topic']);
    }

    public function configureColumns(): iterable
    {
        yield TextColumn::new('id');
    }

    protected function createDataProvider(): ?DataProviderInterface
    {
        return $this->dataProviderSpy;
    }
}

/**
 * A client-side (NOT server-side) DataTable with a manual Mercure
 * configuration. Rendering it would hydrate rows through the data provider;
 * resolving topics for a mutation must NOT — the resolver skips hydration.
 */
#[AsDataTable(entityClass: TopicResolverFixture::class, mercure: true)]
final class TopicResolverClientSideFixtureDataTable extends AbstractDataTable
{
    public function __construct(
        private readonly ?DataProviderInterface $dataProviderSpy = null,
    ) {
    }

    public function configureDataTable(DataTable $table): DataTable
    {
        return $table
            ->mercure(topics: ['/client-side/topic']);
    }

    public function configureColumns(): iterable
    {
        yield TextColumn::new('id');
    }

    protected function createDataProvider(): ?DataProviderInterface
    {
        return $this->dataProviderSpy;
    }
}
