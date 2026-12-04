<?php

declare(strict_types=1);

namespace Pentiminax\UX\DataTables\Tests\Unit\Mutation;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Events;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Pentiminax\UX\DataTables\Ajax\AuthorizedBulk;
use Pentiminax\UX\DataTables\Ajax\ResolvedDataTable;
use Pentiminax\UX\DataTables\Attribute\AsDataTable;
use Pentiminax\UX\DataTables\Column\ColumnResolver;
use Pentiminax\UX\DataTables\Column\TextColumn;
use Pentiminax\UX\DataTables\Contracts\DataProviderInterface;
use Pentiminax\UX\DataTables\Contracts\IdentifierDataProviderInterface;
use Pentiminax\UX\DataTables\Contracts\MercurePublisherInterface;
use Pentiminax\UX\DataTables\DataProvider\ArrayDataProvider;
use Pentiminax\UX\DataTables\DataProvider\DoctrineDataProvider;
use Pentiminax\UX\DataTables\DataTableRequest\DataTableRequest;
use Pentiminax\UX\DataTables\Enum\DataSourceFeature;
use Pentiminax\UX\DataTables\Exception\InvalidBulkSelectionException;
use Pentiminax\UX\DataTables\Exception\MutationNotAllowedException;
use Pentiminax\UX\DataTables\Highlight\HighlightConfig;
use Pentiminax\UX\DataTables\Mercure\MercureConfig;
use Pentiminax\UX\DataTables\Mercure\MercureTopicResolver;
use Pentiminax\UX\DataTables\Model\AbstractDataTable;
use Pentiminax\UX\DataTables\Model\BulkAction;
use Pentiminax\UX\DataTables\Model\BulkActions;
use Pentiminax\UX\DataTables\Model\DataTable;
use Pentiminax\UX\DataTables\Model\DataTableResult;
use Pentiminax\UX\DataTables\Mutation\BulkActionContext;
use Pentiminax\UX\DataTables\Mutation\BulkActionResult;
use Pentiminax\UX\DataTables\Mutation\BulkActionRunner;
use Pentiminax\UX\DataTables\Mutation\BulkRecords;
use Pentiminax\UX\DataTables\Mutation\BulkSelection;
use Pentiminax\UX\DataTables\Mutation\EntityLocator;
use Pentiminax\UX\DataTables\Mutation\MutationFlusher;
use Pentiminax\UX\DataTables\Mutation\RequestQueryHydrator;
use Pentiminax\UX\DataTables\Mutation\RowScopeGuard;
use Pentiminax\UX\DataTables\RowMapper\DefaultRowMapper;
use Pentiminax\UX\DataTables\RowMapper\RowContext;
use Pentiminax\UX\DataTables\Runtime\DataTableCall;
use Pentiminax\UX\DataTables\Runtime\DataTableRuntime;
use Pentiminax\UX\DataTables\Runtime\TableDefinitionBuilder;
use Pentiminax\UX\DataTables\Security\ActionPermissionContext;
use Pentiminax\UX\DataTables\Security\AuthorizationChecker;
use Pentiminax\UX\DataTables\Security\Permission;
use Pentiminax\UX\DataTables\Tests\Fixtures\Count\CountCustomer;
use Pentiminax\UX\DataTables\Tests\Fixtures\Count\CountDocument;
use Pentiminax\UX\DataTables\Tests\Fixtures\Count\CountLine;
use Pentiminax\UX\DataTables\Tests\Fixtures\Count\CountTag;
use Pentiminax\UX\DataTables\Tests\Support\BuildsEntityManager;
use Pentiminax\UX\DataTables\Tests\Support\BuildsRuntime;
use Pentiminax\UX\DataTables\Tests\Support\CollectsDeprecations;
use Pentiminax\UX\DataTables\Tests\Support\ConfigurableDataTable;
use Pentiminax\UX\DataTables\Tests\Support\TestMutationNotifier;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * @internal
 */
#[CoversClass(BulkActionRunner::class)]
final class BulkActionRunnerTest extends TestCase
{
    use BuildsEntityManager;
    use CollectsDeprecations;
    use BuildsRuntime;

    private EntityManagerInterface $em;

    private TableDefinitionBuilder $definitions;

    protected function setUp(): void
    {
        $this->definitions = new TableDefinitionBuilder(new ColumnResolver(new AuthorizationChecker()));
        $this->em          = $this->createEntityManager(CountCustomer::class, CountTag::class);

        foreach (['Alpha', 'Beta', 'Gamma', 'Delta'] as $index => $name) {
            $this->em->persist(new CountCustomer($index + 1, $name));
        }

        $this->em->flush();
        $this->em->clear();
    }

    #[Test]
    public function it_hands_the_selected_entities_to_the_handler_and_persists_their_changes(): void
    {
        $seen   = [];
        $action = BulkAction::new('rename')->handler(function (BulkRecords $records) use (&$seen): void {
            foreach ($records as $customer) {
                $seen[]         = $customer->name;
                $customer->name = strtoupper($customer->name);
            }
        });

        $result = $this->runner()->run($this->resolved($action), $action, new BulkSelection(ids: [1, 3]), new Request());

        $this->assertSame(['Alpha', 'Gamma'], $seen);
        $this->assertSame(2, $result->processed);
        $this->assertSame(0, $result->skipped);

        $this->em->clear();
        $this->assertSame('ALPHA', $this->em->find(CountCustomer::class, 1)->name);
        $this->assertSame('GAMMA', $this->em->find(CountCustomer::class, 3)->name);
        $this->assertSame('Beta', $this->em->find(CountCustomer::class, 2)->name);
    }

    #[Test]
    public function it_walks_the_selection_one_chunk_at_a_time(): void
    {
        $flushes = 0;

        $this->em->getEventManager()->addEventListener(
            Events::postFlush,
            new class($flushes) {
                public function __construct(private int &$flushes)
                {
                }

                public function postFlush(): void
                {
                    ++$this->flushes;
                }
            },
        );

        $action = BulkAction::new('touch')->chunk(2)->handler(static function (BulkRecords $records): void {
            foreach ($records as $ignored) {
            }
        });

        $this->runner()->run(
            $this->resolved($action),
            $action,
            new BulkSelection(ids: [1, 2, 3, 4]),
            new Request(),
        );

        // Two chunks, plus the trailing flush that covers a handler stopping mid-chunk.
        $this->assertSame(3, $flushes);
    }

    #[Test]
    public function it_excludes_and_counts_entities_the_user_may_not_act_on(): void
    {
        $checker = $this->createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturnCallback(
            static fn (string $attribute, mixed $subject = null): bool => !(
                Permission::DT_EXECUTE_ACTION === $attribute
                && $subject instanceof ActionPermissionContext
                && $subject->currentSource instanceof CountCustomer
                && 'Beta' === $subject->currentSource->name
            )
        );

        $seen   = [];
        $action = BulkAction::new('touch')
            ->permission('CUSTOMER_TOUCH', static fn (CountCustomer $c): CountCustomer => $c)
            ->handler(function (BulkRecords $records) use (&$seen): void {
                foreach ($records as $customer) {
                    $seen[] = $customer->name;
                }
            });

        $result = $this->runner(permissionChecker: new AuthorizationChecker($checker))->run(
            $this->resolved($action),
            $action,
            new BulkSelection(ids: [1, 2, 3]),
            new Request(),
        );

        $this->assertSame(['Alpha', 'Gamma'], $seen);
        $this->assertSame(2, $result->processed);
        $this->assertSame(1, $result->skipped);
    }

    #[Test]
    public function it_moves_an_entity_the_handler_declines_from_processed_to_skipped(): void
    {
        $seen   = [];
        $action = BulkAction::new('touch')->handler(function (BulkRecords $records, BulkActionContext $context) use (&$seen): void {
            foreach ($records as $customer) {
                if ('Beta' === $customer->name) {
                    $context->skip();

                    continue;
                }

                $seen[] = $customer->name;
            }
        });

        $result = $this->runner()->run(
            $this->resolved($action),
            $action,
            new BulkSelection(ids: [1, 2, 3]),
            new Request(),
        );

        $this->assertSame(['Alpha', 'Gamma'], $seen);
        $this->assertSame(2, $result->processed);
        $this->assertSame(1, $result->skipped);
    }

    #[Test]
    public function it_counts_a_selected_row_that_no_longer_exists_as_skipped(): void
    {
        $action = BulkAction::new('touch')->handler(static function (BulkRecords $records): void {
            foreach ($records as $ignored) {
            }
        });

        $result = $this->runner()->run(
            $this->resolved($action),
            $action,
            new BulkSelection(ids: [1, 999]),
            new Request(),
        );

        $this->assertSame(1, $result->processed);
        $this->assertSame(1, $result->skipped);
    }

    #[Test]
    public function it_loads_records_by_the_configured_identifier_field(): void
    {
        $seen   = [];
        $action = BulkAction::new('touch')->handler(function (BulkRecords $records) use (&$seen): void {
            foreach ($records as $customer) {
                $seen[] = $customer->name;
            }
        });
        $table = $this->resolved($action, idField: 'name');

        $this->runner()->run($table, $action, new BulkSelection(ids: ['Beta']), new Request());

        $this->assertSame(['Beta'], $seen);
    }

    #[Test]
    public function it_refuses_a_configured_id_field_that_doctrine_cannot_look_up(): void
    {
        $handled = false;
        $action  = BulkAction::new('touch')->handler(function () use (&$handled): void {
            $handled = true;
        });
        $table = $this->resolved($action, idField: 'reference');

        try {
            $this->runner()->run($table, $action, new BulkSelection(ids: ['Beta']), new Request());
            $this->fail('An unmapped id field must be refused.');
        } catch (\LogicException $exception) {
            $this->assertStringContainsString('"reference"', $exception->getMessage());
            $this->assertStringContainsString('idField()', $exception->getMessage());
        }

        $this->assertFalse($handled);
    }

    #[Test]
    public function it_keeps_a_forged_identifier_outside_the_table_scope_away_from_the_handler(): void
    {
        $seen   = [];
        $action = BulkAction::new('touch')->handler(function (BulkRecords $records) use (&$seen): void {
            foreach ($records as $customer) {
                $seen[] = $customer->name;
            }
        });

        $table = $this->resolved($action, scope: static fn (QueryBuilder $qb): QueryBuilder => $qb
            ->andWhere('e.name <> :hidden')
            ->setParameter('hidden', 'Delta'));

        $result = $this->runner()->run($table, $action, new BulkSelection(ids: [1, 4, 3, 99]), new Request());

        $this->assertSame(['Alpha', 'Gamma'], $seen);
        $this->assertSame(2, $result->processed);
        $this->assertSame(2, $result->skipped);
    }

    #[Test]
    public function it_applies_the_table_scope_to_ids_sent_as_strings(): void
    {
        $seen   = [];
        $action = BulkAction::new('touch')->handler(function (BulkRecords $records) use (&$seen): void {
            foreach ($records as $customer) {
                $seen[] = $customer->name;
            }
        });

        $table = $this->resolved($action, scope: static fn (QueryBuilder $qb): QueryBuilder => $qb
            ->andWhere('e.name <> :hidden')
            ->setParameter('hidden', 'Delta'));

        $result = $this->runner()->run($table, $action, new BulkSelection(ids: ['2', '4']), new Request());

        $this->assertSame(['Beta'], $seen);
        $this->assertSame(1, $result->skipped);
    }

    #[Test]
    public function it_checks_the_scope_against_the_configured_identifier_field(): void
    {
        $seen   = [];
        $action = BulkAction::new('touch')->handler(function (BulkRecords $records) use (&$seen): void {
            foreach ($records as $customer) {
                $seen[] = $customer->name;
            }
        });

        $table = $this->resolved($action, scope: static fn (QueryBuilder $qb): QueryBuilder => $qb
            ->andWhere('e.name <> :hidden')
            ->setParameter('hidden', 'Delta'), idField: 'name');

        $result = $this->runner()->run($table, $action, new BulkSelection(ids: ['Beta', 'Delta']), new Request());

        $this->assertSame(['Beta'], $seen);
        $this->assertSame(1, $result->skipped);
    }

    #[Test]
    public function it_reports_every_selected_row_as_skipped_when_none_is_in_scope(): void
    {
        $handled = false;
        $action  = BulkAction::new('touch')->handler(function (BulkRecords $records) use (&$handled): void {
            foreach ($records as $ignored) {
                $handled = true;
            }
        });

        $table = $this->resolved($action, scope: static fn (QueryBuilder $qb): QueryBuilder => $qb
            ->andWhere('e.name = :only')
            ->setParameter('only', 'Alpha'));

        $result = $this->runner()->run($table, $action, new BulkSelection(ids: [2, 3]), new Request());

        $this->assertFalse($handled);
        $this->assertSame(0, $result->processed);
        $this->assertSame(2, $result->skipped);
    }

    #[Test]
    public function it_refuses_the_explicit_selection_when_the_provider_cannot_check_the_scope(): void
    {
        $action = BulkAction::new('touch')->handler(static fn () => $this->fail('The handler must not run.'));

        $this->expectException(MutationNotAllowedException::class);

        $this->runner()->run(
            $this->resolved($action, provider: new IdentifierlessProvider()),
            $action,
            new BulkSelection(ids: [1, 4]),
            new Request(),
        );
    }

    #[Test]
    public function it_keeps_the_explicit_selection_quietly_when_the_table_opts_out_of_the_scope_check(): void
    {
        $action = BulkAction::new('touch')->handler(static function (BulkRecords $records): void {
            foreach ($records as $ignored) {
            }
        });

        $result       = null;
        $deprecations = $this->scopeDeprecationsOf(function () use (&$result, $action): void {
            $result = $this->runner()->run(
                $this->resolved($action, provider: new IdentifierlessProvider(), unscopedMutations: true),
                $action,
                new BulkSelection(ids: [1, 4]),
                new Request(),
            );
        });

        $this->assertSame([], $deprecations);
        $this->assertSame(2, $result->processed);
    }

    #[Test]
    public function it_drops_the_ids_outside_the_scope_through_the_merged_interface_without_a_deprecation(): void
    {
        $provider = new ScopingProvider(declared: [DataSourceFeature::RowScope, DataSourceFeature::IdentifierCollection]);
        $seen     = [];
        $action   = BulkAction::new('touch')->handler(function (BulkRecords $records) use (&$seen): void {
            foreach ($records as $customer) {
                $seen[] = $customer->name;
            }
        });

        $deprecations = $this->scopeDeprecationsOf(fn () => $this->runner()->run(
            $this->resolved($action, provider: $provider),
            $action,
            new BulkSelection(ids: [1, 2, 4]),
            new Request(),
        ));

        $this->assertSame([], $deprecations);
        $this->assertSame(['Alpha', 'Delta'], $seen);
    }

    #[Test]
    public function it_collects_every_matching_id_through_the_merged_interface(): void
    {
        $provider = new ScopingProvider(declared: [DataSourceFeature::RowScope, DataSourceFeature::IdentifierCollection]);
        $action   = BulkAction::new('touch')->handler(static function (BulkRecords $records): void {
            foreach ($records as $ignored) {
            }
        });

        $result = $this->runner()->run(
            $this->resolved($action, provider: $provider),
            $action,
            new BulkSelection(allMatching: true),
            $this->postRequest(),
            query: $this->dataTablesQuery(),
        );

        $this->assertSame(2, $result->processed);
    }

    #[Test]
    public function it_refuses_a_provider_that_does_not_declare_the_row_scope_even_when_it_implements_the_interface(): void
    {
        $action = BulkAction::new('touch')->handler(static fn () => null);

        $this->expectException(MutationNotAllowedException::class);

        $this->runner()->run($this->resolved($action, provider: new ScopingProvider(declared: [])), $action, new BulkSelection(ids: [1, 2]), new Request());
    }

    #[Test]
    #[DataProvider('selectAllQueries')]
    public function it_refuses_a_select_all_on_a_provider_that_collects_identifiers_but_cannot_check_the_scope(array $query): void
    {
        $action   = BulkAction::new('touch')->handler(static fn () => $this->fail('The handler must not run.'));
        $provider = new ScopingProvider(declared: [DataSourceFeature::IdentifierCollection]);

        $this->expectException(MutationNotAllowedException::class);

        $this->runner()->run($this->resolved($action, provider: $provider), $action, new BulkSelection(allMatching: true), $this->postRequest(), query: $query);
    }

    #[Test]
    public function it_refuses_an_explicit_selection_sent_with_a_real_data_tables_query(): void
    {
        $action = BulkAction::new('touch')->handler(static fn () => $this->fail('The handler must not run.'));

        $this->expectException(MutationNotAllowedException::class);

        $this->runner()->run(
            $this->resolved($action, provider: new IdentifierlessProvider()),
            $action,
            new BulkSelection(ids: [1]),
            $this->postRequest(),
            query: $this->dataTablesQuery(),
        );
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function selectAllQueries(): iterable
    {
        yield 'without draw' => [[]];
        yield 'with draw' => [['draw' => '1', 'start' => '0', 'length' => '2']];
    }

    #[Test]
    public function it_refuses_a_provider_whose_supports_throws_an_unhandled_match_error_for_the_row_scope(): void
    {
        $action = BulkAction::new('touch')->handler(static fn () => null);

        $this->expectException(MutationNotAllowedException::class);

        $this->runner()->run($this->resolved($action, provider: new ExhaustiveMatchScopingProvider()), $action, new BulkSelection(ids: [1, 2]), new Request());
    }

    #[Test]
    public function it_publishes_one_mercure_message_for_the_whole_batch(): void
    {
        $publisher = $this->createMock(MercurePublisherInterface::class);
        $publisher->expects($this->once())
            ->method('publish')
            ->with(['/customers'], ['type' => 'bulk', 'action' => 'touch', 'processed' => 3]);

        $topicResolver = $this->createStub(MercureTopicResolver::class);
        $topicResolver->method('resolveConfig')->willReturn(new MercureConfig(['/customers']));

        $action = BulkAction::new('touch')->chunk(1)->handler(static function (BulkRecords $records): void {
            foreach ($records as $ignored) {
            }
        });

        $this->runner(publisher: $publisher, topicResolver: $topicResolver)->run(
            $this->resolved($action),
            $action,
            new BulkSelection(ids: [1, 2, 3]),
            new Request(),
        );
    }

    #[Test]
    public function it_publishes_nothing_when_every_selected_row_was_skipped(): void
    {
        $checker = $this->createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturnCallback(
            static fn (string $attribute, mixed $subject = null): bool => !(
                $subject instanceof ActionPermissionContext && $subject->hasRowContext
            )
        );

        $publisher = $this->createMock(MercurePublisherInterface::class);
        $publisher->expects($this->never())->method('publish');

        $action = BulkAction::new('touch')
            ->permission('CUSTOMER_TOUCH', static fn (CountCustomer $c): CountCustomer => $c)
            ->handler(static function (BulkRecords $records): void {
                foreach ($records as $ignored) {
                }
            });

        $result = $this->runner(
            permissionChecker: new AuthorizationChecker($checker),
            publisher: $publisher,
        )->run($this->resolved($action), $action, new BulkSelection(ids: [1, 2]), new Request());

        $this->assertSame(0, $result->processed);
        $this->assertSame(2, $result->skipped);
    }

    #[Test]
    public function it_reports_the_selected_count_and_the_running_totals_to_the_handler(): void
    {
        $selectedDuringRun = null;
        $processedAtEnd    = null;

        $action = BulkAction::new('touch')->handler(
            static function (BulkRecords $records, BulkActionContext $context) use (&$selectedDuringRun, &$processedAtEnd): void {
                $selectedDuringRun = $records->count();

                foreach ($records as $ignored) {
                }

                $processedAtEnd = $context->processedCount();
            }
        );

        $this->runner()->run($this->resolved($action), $action, new BulkSelection(ids: [1, 2]), new Request());

        $this->assertSame(2, $selectedDuringRun);
        $this->assertSame(2, $processedAtEnd);
    }

    #[Test]
    public function it_rejects_an_empty_selection(): void
    {
        $action = BulkAction::new('touch')->handler(static fn () => null);

        $this->expectException(InvalidBulkSelectionException::class);
        $this->expectExceptionMessage('No row is selected.');

        $this->runner()->run($this->resolved($action), $action, new BulkSelection(ids: []), new Request());
    }

    #[Test]
    public function it_rejects_an_action_without_a_handler(): void
    {
        $action = BulkAction::new('touch');

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Bulk action "touch" must declare a handler.');

        $this->runner()->run($this->resolved($action), $action, new BulkSelection(ids: [1]), new Request());
    }

    #[Test]
    public function it_resolves_every_row_matching_the_displayed_request(): void
    {
        $seen   = [];
        $action = BulkAction::new('touch')->handler(function (BulkRecords $records) use (&$seen): void {
            foreach ($records as $customer) {
                $seen[] = $customer->name;
            }
        });

        $table = $this->resolved($action, withProvider: true);

        $result = $this->runner()->run(
            $table,
            $action,
            new BulkSelection(allMatching: true),
            $this->postRequest(),
            query: $this->dataTablesQuery(),
        );

        $this->assertSame(['Alpha', 'Beta', 'Gamma', 'Delta'], $seen);
        $this->assertSame(4, $result->processed);
    }

    #[Test]
    public function it_forwards_the_displayed_request_to_the_provider_without_its_pagination(): void
    {
        $provider = new class implements DataProviderInterface, IdentifierDataProviderInterface {
            public function filterIdentifiersInScope(DataTableRequest $request, array $ids, string $field): array
            {
                return $ids;
            }

            public function supports(DataSourceFeature $feature): bool
            {
                return true;
            }

            public function iterateRows(DataTableRequest $request): iterable
            {
                return $this->fetchData($request)->data;
            }

            public ?DataTableRequest $seen = null;

            public function fetchData(DataTableRequest $request): DataTableResult
            {
                return new DataTableResult([], 0, 0);
            }

            public ?string $seenField = null;

            public function collectIdentifiers(DataTableRequest $request, ?string $field = null): array
            {
                $this->seen      = $request;
                $this->seenField = $field;

                return [1];
            }
        };

        $action = BulkAction::new('touch')->handler(static function (BulkRecords $records): void {
            foreach ($records as $ignored) {
            }
        });

        $this->runner()->run(
            $this->resolved($action, provider: $provider),
            $action,
            new BulkSelection(allMatching: true),
            $this->postRequest(),
            query: $this->dataTablesQuery(search: 'Beta'),
        );

        $this->assertNotNull($provider->seen);
        $this->assertSame('Beta', $provider->seen->search?->value);
        // withoutPagination(): the batch covers the filtered set, not the page the user was on.
        $this->assertSame(0, $provider->seen->start);
        $this->assertSame(0, $provider->seen->length);
    }

    #[Test]
    public function it_collects_the_identifiers_of_the_field_the_selection_speaks_in(): void
    {
        $provider = new class implements DataProviderInterface, IdentifierDataProviderInterface {
            public function filterIdentifiersInScope(DataTableRequest $request, array $ids, string $field): array
            {
                return $ids;
            }

            public function supports(DataSourceFeature $feature): bool
            {
                return true;
            }

            public function iterateRows(DataTableRequest $request): iterable
            {
                return $this->fetchData($request)->data;
            }

            public ?string $seenField = null;

            public function fetchData(DataTableRequest $request): DataTableResult
            {
                return new DataTableResult([], 0, 0);
            }

            public function collectIdentifiers(DataTableRequest $request, ?string $field = null): array
            {
                $this->seenField = $field;

                return [];
            }
        };

        $action = BulkAction::new('touch')->handler(static fn () => null);

        try {
            $this->runner()->run(
                $this->resolved($action, provider: $provider, idField: 'name'),
                $action,
                new BulkSelection(allMatching: true),
                $this->postRequest(),
                query: $this->dataTablesQuery(),
            );
            $this->fail('An empty identifier answer must abort the run.');
        } catch (InvalidBulkSelectionException $exception) {
            $this->assertSame('No row is selected.', $exception->getMessage());
        }

        $this->assertSame('name', $provider->seenField);
    }

    #[Test]
    public function it_selects_every_matching_row_through_a_configured_id_field(): void
    {
        $seen   = [];
        $action = BulkAction::new('touch')->handler(function (BulkRecords $records) use (&$seen): void {
            foreach ($records as $customer) {
                $seen[] = $customer->name;
            }
        });

        $result = $this->runner()->run(
            $this->resolved($action, withProvider: true, idField: 'name'),
            $action,
            new BulkSelection(allMatching: true, deselectedIds: ['Beta']),
            $this->postRequest(),
            query: $this->dataTablesQuery(),
        );

        $this->assertSame(['Alpha', 'Gamma', 'Delta'], $seen);
        $this->assertSame(3, $result->processed);
    }

    #[Test]
    public function it_resolves_a_select_all_in_the_primary_key_when_id_is_another_field(): void
    {
        $em = $this->createEntityManager(CountDocument::class);
        $em->persist(new CountDocument(1, 10, 'Alpha'));
        $em->persist(new CountDocument(2, 20, 'Beta'));
        $em->persist(new CountDocument(10, 99, 'Gamma'));
        $em->flush();
        $em->clear();

        $seen   = [];
        $action = BulkAction::new('touch')->handler(function (BulkRecords $records) use (&$seen): void {
            foreach ($records as $document) {
                $seen[] = $document->name;
            }
        });

        $result = $this->runner(em: $em)->run(
            $this->resolvedDocument($em, $action),
            $action,
            new BulkSelection(allMatching: true),
            $this->postRequest(),
            query: $this->dataTablesQuery(),
        );

        // Collecting the leftover `id` column would look up pk 10/20/99 and mutate only Gamma.
        $this->assertSame(['Alpha', 'Beta', 'Gamma'], $seen);
        $this->assertSame(3, $result->processed);
        $this->assertSame(0, $result->skipped);
    }

    #[Test]
    public function it_follows_the_highlight_id_field_when_that_is_what_dt_row_id_writes(): void
    {
        $em = $this->createEntityManager(CountDocument::class);
        $em->persist(new CountDocument(1, 10, 'Alpha'));
        $em->persist(new CountDocument(2, 20, 'Beta'));
        $em->persist(new CountDocument(10, 99, 'Gamma'));
        $em->flush();
        $em->clear();

        $provider = new class implements DataProviderInterface, IdentifierDataProviderInterface {
            public function filterIdentifiersInScope(DataTableRequest $request, array $ids, string $field): array
            {
                return $ids;
            }

            public function supports(DataSourceFeature $feature): bool
            {
                return true;
            }

            public function iterateRows(DataTableRequest $request): iterable
            {
                return $this->fetchData($request)->data;
            }

            public ?string $seenField = null;

            public function fetchData(DataTableRequest $request): DataTableResult
            {
                return new DataTableResult(0, 0, []);
            }

            public function collectIdentifiers(DataTableRequest $request, ?string $field = null): array
            {
                $this->seenField = $field;

                return [10, 20];
            }
        };

        $seen   = [];
        $action = BulkAction::new('touch')->handler(function (BulkRecords $records) use (&$seen): void {
            foreach ($records as $document) {
                $seen[] = $document->name;
            }
        });

        $result = $this->runner(em: $em)->run(
            $this->resolvedDocument($em, $action, provider: $provider, highlightIdField: 'id'),
            $action,
            new BulkSelection(allMatching: true),
            $this->postRequest(),
            query: $this->dataTablesQuery(),
        );

        $this->assertSame('id', $provider->seenField);
        $this->assertEqualsCanonicalizing(['Alpha', 'Beta'], $seen);
        $this->assertSame(2, $result->processed);
    }

    #[Test]
    public function it_refuses_a_highlight_id_field_that_doctrine_cannot_look_up(): void
    {
        $em = $this->createEntityManager(CountDocument::class);
        $em->persist(new CountDocument(1, 10, 'Alpha'));
        $em->flush();
        $em->clear();

        $handled = false;
        $action  = BulkAction::new('touch')->handler(function () use (&$handled): void {
            $handled = true;
        });

        try {
            $this->runner(em: $em)->run(
                $this->resolvedDocument($em, $action, highlightIdField: 'reference'),
                $action,
                new BulkSelection(allMatching: true),
                $this->postRequest(),
                query: $this->dataTablesQuery(),
            );
            $this->fail('An unmapped highlight id field must be refused.');
        } catch (\LogicException $exception) {
            $this->assertStringContainsString('"reference"', $exception->getMessage());
        }

        $this->assertFalse($handled);
    }

    /**
     * The row mapper and the runner each resolve the DT_RowId field; this maps a row through the
     * real factory and selects it by the id the browser would send back.
     */
    #[Test]
    #[DataProvider('provideRowIdConfigurations')]
    public function it_looks_rows_up_by_the_field_the_row_mapper_wrote_as_dt_row_id(
        ?string $highlightIdField,
        ?string $bulkIdField,
    ): void {
        $em = $this->createEntityManager(CountDocument::class);
        $em->persist(new CountDocument(1, 10, 'Alpha'));
        $em->persist(new CountDocument(10, 99, 'Gamma'));
        $em->persist(new CountDocument(99, 1, 'Omega'));
        $em->flush();
        $em->clear();

        $seen   = [];
        $action = BulkAction::new('touch')->handler(function (BulkRecords $records) use (&$seen): void {
            foreach ($records as $document) {
                $seen[] = $document->name;
            }
        });
        $table = $this->resolvedDocument($em, $action, highlightIdField: $highlightIdField, bulkIdField: $bulkIdField);
        $row   = $this->runtime($em)->open($table->table)->rowMapper()->map($em->find(CountDocument::class, 10));

        $this->runner(em: $em)->run(
            $table,
            $action,
            new BulkSelection(ids: [$row[HighlightConfig::ROW_ID_KEY]]),
            $this->postRequest(),
        );

        $this->assertSame(['Gamma'], $seen);
    }

    /**
     * @return iterable<string, array{?string, ?string}>
     */
    public static function provideRowIdConfigurations(): iterable
    {
        yield 'default id remapped onto the primary key' => [null, null];
        yield 'highlight id field written as is' => ['id', null];
        yield 'explicit bulk id field' => [null, 'name'];
    }

    /**
     * A composite key leaves the default `id` unmapped: the row mapper writes no DT_RowId from it,
     * and the runner must refuse it rather than hand Doctrine an unknown field.
     */
    #[Test]
    public function it_refuses_the_default_id_on_a_composite_key(): void
    {
        $em = $this->createEntityManager(CountLine::class);
        $em->persist(new CountLine(1, 1, 'Alpha'));
        $em->flush();
        $em->clear();

        $handled = false;
        $action  = BulkAction::new('touch')->handler(function () use (&$handled): void {
            $handled = true;
        });
        $table = new CountLineDataTable($action);

        $row = $this->runtime($em)->open($table)->rowMapper()->map($em->find(CountLine::class, ['orderId' => 1, 'lineNo' => 1]));

        $this->assertArrayNotHasKey(HighlightConfig::ROW_ID_KEY, $row);

        try {
            $this->runner(em: $em)->run(
                new ResolvedDataTable($table, CountLine::class, CountLineDataTable::class, $this->definitions->build($table)),
                $action,
                new BulkSelection(ids: ['1']),
                $this->postRequest(),
            );
            $this->fail('The unmapped default id must be refused on a composite key.');
        } catch (\LogicException $exception) {
            $this->assertStringContainsString('"id" field that idField() writes', $exception->getMessage());
        }

        $this->assertFalse($handled);
    }

    #[Test]
    public function it_subtracts_the_rows_deselected_after_a_select_all(): void
    {
        $seen   = [];
        $action = BulkAction::new('touch')->handler(function (BulkRecords $records) use (&$seen): void {
            foreach ($records as $customer) {
                $seen[] = $customer->name;
            }
        });

        $this->runner()->run(
            $this->resolved($action, withProvider: true),
            $action,
            new BulkSelection(allMatching: true, deselectedIds: ['2', 4]),
            $this->postRequest(),
            query: $this->dataTablesQuery(),
        );

        $this->assertSame(['Alpha', 'Gamma'], $seen);
    }

    #[Test]
    public function it_refuses_a_select_all_on_a_table_restricted_to_the_current_page(): void
    {
        $action = BulkAction::new('touch')->handler(static fn () => null);

        $this->expectException(InvalidBulkSelectionException::class);
        $this->expectExceptionMessage('This table only allows selecting one page at a time.');

        $this->runner()->run(
            $this->resolved($action, withProvider: true, currentPageOnly: true),
            $action,
            new BulkSelection(allMatching: true),
            $this->postRequest(),
            query: $this->dataTablesQuery(),
        );
    }

    #[Test]
    public function it_refuses_a_select_all_on_a_provider_that_cannot_name_its_rows(): void
    {
        $action = BulkAction::new('touch')->handler(static fn () => null);

        $this->expectException(InvalidBulkSelectionException::class);
        $this->expectExceptionMessage('This table cannot resolve a selection across every matching row.');

        $this->runner()->run(
            $this->resolved($action),
            $action,
            new BulkSelection(allMatching: true),
            $this->postRequest(),
            query: $this->dataTablesQuery(),
        );
    }

    #[Test]
    public function it_refuses_a_select_all_over_criteria_the_provider_cannot_apply(): void
    {
        $action   = BulkAction::new('touch')->handler(static fn () => null);
        $provider = new ArrayDataProvider([], new DefaultRowMapper([]));
        $query    = [...$this->dataTablesQuery(), 'searchBuilder' => ['logic' => 'AND', 'criteria' => [['condition' => '=', 'origData' => 'name', 'type' => 'string', 'value' => ['Beta']]]]];

        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('SearchBuilder criteria are not supported by ArrayDataProvider.');

        $this->runner()->run(
            $this->resolved($action, provider: $provider, unscopedMutations: true),
            $action,
            new BulkSelection(allMatching: true),
            $this->postRequest(),
            query: $query,
        );
    }

    private function runner(
        ?AuthorizationChecker $permissionChecker = null,
        ?MutationFlusher $flusher = null,
        ?MercurePublisherInterface $publisher = null,
        ?MercureTopicResolver $topicResolver = null,
        ?EntityManagerInterface $em = null,
    ): AuthorizingBulkRunner {
        $registry = $this->createStub(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($em ?? $this->em);

        $runtime = $this->runtime($em ?? $this->em, $permissionChecker);

        $guard = new RowScopeGuard(new EntityLocator($registry), $runtime);

        return new AuthorizingBulkRunner(
            new BulkActionRunner(
                new EntityLocator($registry),
                $permissionChecker ?? new AuthorizationChecker(),
                $flusher           ?? new MutationFlusher(),
                TestMutationNotifier::make(
                    $publisher     ?? $this->createStub(MercurePublisherInterface::class),
                    $topicResolver ?? $this->createStub(MercureTopicResolver::class),
                ),
                $guard,
            ),
            $guard,
            $runtime,
        );
    }

    private function runtime(EntityManagerInterface $em, ?AuthorizationChecker $permissionChecker = null): DataTableRuntime
    {
        $registry = $this->createStub(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($em);

        return self::buildRuntime(checker: $permissionChecker, definitions: $this->definitions, doctrine: $registry);
    }

    /**
     * @return list<string>
     */
    private function scopeDeprecationsOf(callable $call): array
    {
        return $this->withoutAuthorizationFallback($this->deprecationsOf($call));
    }

    private function resolved(
        BulkAction $action,
        bool $withProvider = false,
        bool $currentPageOnly = false,
        ?DataProviderInterface $provider = null,
        ?string $idField = null,
        ?callable $scope = null,
        ?bool $unscopedMutations = null,
    ): ResolvedDataTable {
        $table = new ConfigurableDataTable(
            columnsConfig: [TextColumn::new('id'), TextColumn::new('name')],
            configureTable: static fn (DataTable $table): DataTable => $table->serverSide()->unscopedMutations($unscopedMutations ?? (null === $provider && !$withProvider && null === $scope)),
            dataProvider: $provider ?? ($withProvider || null !== $scope ? new DoctrineDataProvider(
                em: $this->em,
                entityClass: CountCustomer::class,
                configureBaseQueryBuilder: $scope,
                configureQueryBuilder: $scope,
                rowMapper: new class implements \Pentiminax\UX\DataTables\Contracts\RowMapperInterface {
                    public function map(mixed $row): array
                    {
                        $item = $row instanceof RowContext ? $row->item : $row;

                        return ['id' => $item->id, 'name' => $item->name];
                    }
                },
            ) : null),
            bulkActions: static function (BulkActions $actions) use ($action, $currentPageOnly, $idField): BulkActions {
                $actions
                    ->selectCurrentPageOnly($currentPageOnly)
                    ->add($action);

                return null === $idField ? $actions : $actions->idField($idField);
            },
        );

        return new ResolvedDataTable($table, CountCustomer::class, ConfigurableDataTable::class, $this->definitions->build($table));
    }

    private function resolvedDocument(
        EntityManagerInterface $em,
        BulkAction $action,
        ?DataProviderInterface $provider = null,
        ?string $highlightIdField = null,
        ?string $bulkIdField = null,
    ): ResolvedDataTable {
        $table = new CountDocumentDataTable(
            highlightIdField: $highlightIdField,
            action: $action,
            bulkIdField: $bulkIdField,
            dataProvider: $provider ?? new DoctrineDataProvider(
                em: $em,
                entityClass: CountDocument::class,
                rowMapper: new class implements \Pentiminax\UX\DataTables\Contracts\RowMapperInterface {
                    public function map(mixed $row): array
                    {
                        $item = $row instanceof RowContext ? $row->item : $row;

                        return ['id' => $item->id, 'name' => $item->name];
                    }
                },
            ),
        );

        return new ResolvedDataTable($table, CountDocument::class, CountDocumentDataTable::class, $this->definitions->build($table));
    }

    private function postRequest(): Request
    {
        return Request::create('/datatables/ajax/bulk', 'POST');
    }

    /**
     * @return array<string, mixed>
     */
    private function dataTablesQuery(string $search = ''): array
    {
        return [
            'draw'    => '1',
            'start'   => '0',
            'length'  => '2',
            'columns' => [
                ['data' => 'id', 'name' => 'id', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']],
                ['data' => 'name', 'name' => 'name', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']],
            ],
            'order'  => [['column' => '0', 'dir' => 'asc']],
            'search' => ['value' => $search, 'regex' => 'false'],
        ];
    }
}

/**
 * Keeps the ids 1 and 4 in scope and names the rows 1 and 4, through the merged interface.
 *
 * @internal
 */
final class ScopingProvider implements DataProviderInterface, IdentifierDataProviderInterface
{
    public function iterateRows(DataTableRequest $request): iterable
    {
        return $this->fetchData($request)->data;
    }

    /**
     * @param list<DataSourceFeature> $declared
     */
    public function __construct(private readonly array $declared)
    {
    }

    public function supports(DataSourceFeature $feature): bool
    {
        return \in_array($feature, $this->declared, true);
    }

    public function fetchData(DataTableRequest $request): DataTableResult
    {
        return new DataTableResult(0, 0, []);
    }

    public function collectIdentifiers(DataTableRequest $request, ?string $field = null): array
    {
        return [1, 4];
    }

    public function filterIdentifiersInScope(DataTableRequest $request, array $ids, string $field): array
    {
        return array_values(array_intersect($ids, [1, 4]));
    }
}

/**
 * Answers through an exhaustive match that does not know the row scope.
 *
 * @internal
 */
final class ExhaustiveMatchScopingProvider implements DataProviderInterface, IdentifierDataProviderInterface
{
    public function supports(DataSourceFeature $feature): bool
    {
        return match ($feature) {
            DataSourceFeature::SearchBuilder => true,
        };
    }

    public function iterateRows(DataTableRequest $request): iterable
    {
        return [];
    }

    public function fetchData(DataTableRequest $request): DataTableResult
    {
        return new DataTableResult(0, 0, []);
    }

    public function collectIdentifiers(DataTableRequest $request, ?string $field = null): array
    {
        return [1, 2];
    }

    public function filterIdentifiersInScope(DataTableRequest $request, array $ids, string $field): array
    {
        return $ids;
    }
}

/**
 * @internal
 */
final class IdentifierlessProvider implements DataProviderInterface
{
    public function supports(DataSourceFeature $feature): bool
    {
        return true;
    }

    public function iterateRows(DataTableRequest $request): iterable
    {
        return $this->fetchData($request)->data;
    }

    public function fetchData(DataTableRequest $request): DataTableResult
    {
        return new DataTableResult(0, 0, []);
    }
}

/**
 * @internal
 */
#[AsDataTable(entityClass: CountDocument::class)]
final class CountDocumentDataTable extends AbstractDataTable
{
    public function __construct(
        private readonly ?string $highlightIdField,
        private readonly BulkAction $action,
        private readonly ?string $bulkIdField,
        private readonly DataProviderInterface $dataProvider,
    ) {
    }

    public function configureDataTable(DataTable $table): DataTable
    {
        $table->serverSide();

        return null === $this->highlightIdField ? $table : $table->highlightUpdates(idField: $this->highlightIdField);
    }

    public function configureColumns(): iterable
    {
        return [TextColumn::new('id'), TextColumn::new('name')];
    }

    public function configureBulkActions(BulkActions $actions): BulkActions
    {
        $actions->add($this->action);

        return null === $this->bulkIdField ? $actions : $actions->idField($this->bulkIdField);
    }

    public function createDataProvider(): ?DataProviderInterface
    {
        return $this->dataProvider;
    }
}

/**
 * @internal
 */
#[AsDataTable(entityClass: CountLine::class)]
final class CountLineDataTable extends AbstractDataTable
{
    public function __construct(private readonly BulkAction $action)
    {
    }

    public function configureDataTable(DataTable $table): DataTable
    {
        return $table->unscopedMutations();
    }

    public function configureColumns(): iterable
    {
        return [TextColumn::new('name')];
    }

    public function configureBulkActions(BulkActions $actions): BulkActions
    {
        return $actions->add($this->action);
    }
}

/**
 * Binds a bulk run the way {@see \Pentiminax\UX\DataTables\Ajax\RowActionGate::authorizeBulk()} does.
 */
final class AuthorizingBulkRunner
{
    public function __construct(
        private readonly BulkActionRunner $runner,
        private readonly RowScopeGuard $guard,
        private readonly DataTableRuntime $runtime,
    ) {
    }

    /**
     * @param array<string, mixed> $query the DataTables request the table was displaying
     */
    public function run(ResolvedDataTable $table, BulkAction $action, BulkSelection $selection, Request $request, array $query = []): BulkActionResult
    {
        $this->guard->scopeChecker($table);

        $bulk = new AuthorizedBulk($table, $action, function () use ($table, $request, $query): DataTableCall {
            $displayed = $request->duplicate();
            RequestQueryHydrator::hydrate($displayed, $query);

            return $this->runtime->handle($table->table, $displayed);
        });

        return $this->runner->run($bulk, $selection);
    }
}
