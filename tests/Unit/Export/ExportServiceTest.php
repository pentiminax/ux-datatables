<?php

declare(strict_types=1);

namespace Pentiminax\UX\DataTables\Tests\Unit\Export;

use Pentiminax\UX\DataTables\Column\ActionColumn;
use Pentiminax\UX\DataTables\Column\BooleanColumn;
use Pentiminax\UX\DataTables\Column\ColumnResolver;
use Pentiminax\UX\DataTables\Column\MoneyColumn;
use Pentiminax\UX\DataTables\Column\TextColumn;
use Pentiminax\UX\DataTables\Contracts\ColumnInterface;
use Pentiminax\UX\DataTables\Contracts\DataProviderInterface;
use Pentiminax\UX\DataTables\Contracts\RowMapperInterface;
use Pentiminax\UX\DataTables\DataProvider\ArrayDataProvider;
use Pentiminax\UX\DataTables\DataProvider\DoctrineDataProvider;
use Pentiminax\UX\DataTables\DataTableRequest\DataTableRequest;
use Pentiminax\UX\DataTables\Enum\ExportFormat;
use Pentiminax\UX\DataTables\Export\ExporterRegistry;
use Pentiminax\UX\DataTables\Export\ExportService;
use Pentiminax\UX\DataTables\Model\AbstractDataTable;
use Pentiminax\UX\DataTables\Model\Actions;
use Pentiminax\UX\DataTables\Model\DataTable;
use Pentiminax\UX\DataTables\Model\DataTableResult;
use Pentiminax\UX\DataTables\Model\Extensions\Button;
use Pentiminax\UX\DataTables\Security\AuthorizationChecker;
use Pentiminax\UX\DataTables\Tests\Fixtures\Count\CountCustomer;
use Pentiminax\UX\DataTables\Tests\Support\BuildsEntityManager;
use Pentiminax\UX\DataTables\Tests\Support\BuildsRuntime;
use Pentiminax\UX\DataTables\Tests\Support\CollectsDeprecations;
use Pentiminax\UX\DataTables\Tests\Support\ConfigurableDataTable;
use Pentiminax\UX\DataTables\Tests\Support\RecordingExporter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @internal
 */
#[CoversClass(ExportService::class)]
final class ExportServiceTest extends TestCase
{
    use BuildsEntityManager;
    use BuildsRuntime;
    use CollectsDeprecations;

    #[Test]
    public function it_exports_exportable_columns_in_table_order(): void
    {
        $csv     = new RecordingExporter();
        $service = new ExportService(new ExporterRegistry([$csv]), columnResolver: new ColumnResolver(new AuthorizationChecker()), runtime: self::buildRuntime());

        $response = $service->export($this->table(), $this->exportRequest());
        $this->send($response);

        $this->assertSame('text/csv; charset=UTF-8', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('users.csv', (string) $response->headers->get('Content-Disposition'));
        $this->assertSame(['email', 'name'], array_map(
            static fn (ColumnInterface $column): string => $column->getName(),
            $csv->columns,
        ));
        $this->assertSame([
            ['email' => 'a@example.com', 'secret' => 'hidden', 'name' => 'Ada'],
            ['email' => 'b@example.com', 'secret' => 'hidden', 'name' => 'Bob'],
        ], $csv->rows);
    }

    #[Test]
    #[DataProvider('dispositions')]
    public function it_builds_a_valid_content_disposition_for_any_filename(string $filename, string $expected): void
    {
        $table = new ConfigurableDataTable(
            [TextColumn::new('email')],
            configureTable: static fn (DataTable $table): DataTable => $table->buttons([
                Button::csv(serverSide: true)->filename($filename),
            ]),
            dataProvider: $this->provider(),
        );

        $response = $this->service()->export($table, $this->exportRequest());

        $this->assertSame($expected, $response->headers->get('Content-Disposition'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function dispositions(): iterable
    {
        yield 'ascii is unchanged' => ['users', 'attachment; filename=users.csv'];
        yield 'non-ascii keeps the utf-8 name' => ['résumé', "attachment; filename=r__sum__.csv; filename*=utf-8''r%C3%A9sum%C3%A9.csv"];
        yield 'percent' => ['100%', "attachment; filename=100_.csv; filename*=utf-8''100%25.csv"];
        yield 'path separators are stripped' => ['a/b', 'attachment; filename=b.csv'];
    }

    #[Test]
    public function it_writes_what_the_table_displays_and_translates_the_headings(): void
    {
        $csv        = new RecordingExporter();
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(
            static fn (string $id): string => ['order.total' => 'Total', 'export.boolean.true' => 'Yes'][$id] ?? $id,
        );

        $this->send((new ExportService(new ExporterRegistry([$csv]), columnResolver: new ColumnResolver(new AuthorizationChecker()), runtime: self::buildRuntime(), translator: $translator))
            ->export($this->priceTable(Button::csv(serverSide: true)), $this->exportRequest()));

        $this->assertSame(['Total (EUR)', 'active'], array_map(
            static fn (ColumnInterface $column): ?string => $column->getTitle(),
            $csv->columns,
        ));
        $this->assertSame([['price' => 25.0, 'active' => 'Yes']], $csv->rows);
    }

    #[Test]
    public function it_writes_the_mapped_values_when_raw_values_are_requested(): void
    {
        $csv = new RecordingExporter();

        $this->send((new ExportService(new ExporterRegistry([$csv]), columnResolver: new ColumnResolver(new AuthorizationChecker()), runtime: self::buildRuntime()))
            ->export($this->priceTable(Button::csv(serverSide: true)->rawValues()), $this->exportRequest()));

        $this->assertSame([['price' => 2500, 'active' => true]], $csv->rows);
        $this->assertSame(['order.total', 'active'], array_map(
            static fn (ColumnInterface $column): ?string => $column->getTitle(),
            $csv->columns,
        ));
    }

    #[Test]
    public function it_skips_hidden_columns(): void
    {
        $csv     = new RecordingExporter();
        $service = new ExportService(new ExporterRegistry([$csv]), columnResolver: new ColumnResolver(new AuthorizationChecker()), runtime: self::buildRuntime());

        $table = new ConfigurableDataTable(
            [TextColumn::new('email'), TextColumn::new('name')->visible(false)],
            configureTable: static fn (DataTable $table): DataTable => $table->buttons([
                Button::csv(serverSide: true),
            ]),
            dataProvider: $this->provider(),
        );

        $this->send($service->export($table, $this->exportRequest()));

        $this->assertSame(['email'], array_map(
            static fn (ColumnInterface $column): string => $column->getName(),
            $csv->columns,
        ));
    }

    /**
     * Purging the denied values was not enough: the exporter still wrote the heading,
     * so every export carried an empty column named after data the user may not see.
     */
    #[Test]
    public function it_omits_denied_columns_from_export_headings(): void
    {
        $csv = new RecordingExporter();

        $inner = $this->createStub(AuthorizationCheckerInterface::class);
        $inner->method('isGranted')->willReturnCallback(static fn (string $attribute): bool => 'ROLE_HR' !== $attribute);

        $service = new ExportService(
            new ExporterRegistry([$csv]),
            new ColumnResolver(permissionChecker: $checker = new AuthorizationChecker($inner)),
            self::buildRuntime(checker: $checker),
        );

        $table = new ConfigurableDataTable(
            [TextColumn::new('email'), TextColumn::new('salary')->permission('ROLE_HR')],
            configureTable: static fn (DataTable $table): DataTable => $table->buttons([
                Button::csv(serverSide: true),
            ]),
            dataProvider: $this->provider(),
        );

        $this->send($service->export($table, $this->exportRequest()));

        $this->assertSame(['email'], array_map(
            static fn (ColumnInterface $column): string => $column->getName(),
            $csv->columns,
        ));
    }

    #[Test]
    public function it_selects_the_exporter_matching_the_requested_button(): void
    {
        $csv     = new RecordingExporter();
        $xlsx    = new RecordingExporter(ExportFormat::XLSX);
        $service = new ExportService(new ExporterRegistry([$csv, $xlsx]), columnResolver: new ColumnResolver(new AuthorizationChecker()), runtime: self::buildRuntime());

        $table = new ConfigurableDataTable(
            [TextColumn::new('email')],
            configureTable: static fn (DataTable $table): DataTable => $table->buttons([
                Button::csv(serverSide: true),
                Button::excel(serverSide: true),
            ]),
            dataProvider: $this->provider(),
        );

        $response = $service->export($table, $this->exportRequest('xlsx'));
        $this->send($response);

        $this->assertSame(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            $response->headers->get('Content-Type'),
        );
        $this->assertStringContainsString('configurable-data-table.xlsx', (string) $response->headers->get('Content-Disposition'));
        $this->assertCount(2, $xlsx->rows);
        $this->assertSame([], $csv->rows);
    }

    #[Test]
    public function it_refuses_a_search_builder_criterion_on_an_unknown_column_before_streaming(): void
    {
        $table = new ConfigurableDataTable(
            [TextColumn::new('email')],
            configureTable: static fn (DataTable $table): DataTable => $table->buttons([Button::csv(serverSide: true)]),
            dataProvider: $this->doctrineProvider(),
        );
        $request = $this->exportRequest();
        $request->request->set('searchBuilder', ['criteria' => [
            ['origData' => 'secret', 'condition' => '=', 'type' => 'string', 'value' => ['x']],
        ]]);

        $this->expectException(BadRequestHttpException::class);

        (new ExportService(new ExporterRegistry([new RecordingExporter()]), columnResolver: new ColumnResolver(new AuthorizationChecker()), runtime: self::buildRuntime()))->export($table, $request);
    }

    #[Test]
    public function it_refuses_a_search_builder_criterion_on_a_column_the_user_cannot_see(): void
    {
        $inner = $this->createStub(AuthorizationCheckerInterface::class);
        $inner->method('isGranted')->willReturnCallback(static fn (string $attribute): bool => 'ROLE_HR' !== $attribute);
        $checker  = new AuthorizationChecker($inner);
        $provider = $this->doctrineProvider();

        $table = new ConfigurableDataTable(
            [TextColumn::new('email'), TextColumn::new('salary')->permission('ROLE_HR')],
            configureTable: static fn (DataTable $table): DataTable => $table->buttons([Button::csv(serverSide: true)]),
            dataProvider: $provider,
        );
        $request = $this->exportRequest();
        $request->request->set('searchBuilder', ['criteria' => [
            ['origData' => 'salary', 'condition' => '=', 'type' => 'string', 'value' => ['1']],
        ]]);

        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('SearchBuilder cannot search the column "salary".');

        (new ExportService(new ExporterRegistry([new RecordingExporter()]), new ColumnResolver($checker), self::buildRuntime(checker: $checker)))->export($table, $request);
    }

    /**
     * Select's checkbox column is unshifted with name/data null. flattenFormValues used to
     * omit those keys, and Column::fromArray() TypeError'd before the download started.
     */
    #[Test]
    public function it_exports_when_the_payload_includes_a_checkbox_column_without_name_or_data(): void
    {
        $csv     = new RecordingExporter();
        $service = new ExportService(new ExporterRegistry([$csv]), columnResolver: new ColumnResolver(new AuthorizationChecker()), runtime: self::buildRuntime());

        $response = $service->export($this->table(), Request::create('/datatables/ajax/export', 'POST', [
            'draw'      => 4,
            'start'     => 0,
            'length'    => 0,
            'exportKey' => 'csv',
            'columns'   => [
                ['searchable' => 'false', 'orderable' => 'false'],
                ['data' => 'email', 'name' => 'email', 'searchable' => 'true', 'orderable' => 'true'],
            ],
        ]));
        $this->send($response);

        $this->assertCount(2, $csv->rows);
    }

    #[Test]
    public function it_exposes_forwarded_post_parameters_on_the_query_bag(): void
    {
        $table = new QueryScopedExportTable();

        $this->send($this->service()->export($table, Request::create('/datatables/ajax/export?table=token', 'POST', [
            'draw'      => 1,
            'start'     => 0,
            'length'    => 10,
            'exportKey' => 'csv',
            'pending'   => '1',
            'tenantIds' => ['1', '2'],
        ])));

        $this->assertSame('1', $table->captured->pending);
        $this->assertSame(['1', '2'], $table->captured->tenantIds);
    }

    #[Test]
    public function it_refuses_to_export_criteria_the_provider_cannot_apply(): void
    {
        $request = $this->exportRequest();
        $request->request->set('searchBuilder', ['logic' => 'AND', 'criteria' => [['condition' => '=', 'origData' => 'name', 'type' => 'string', 'value' => ['Ada']]]]);

        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('SearchBuilder criteria are not supported by ArrayDataProvider.');

        $this->send($this->service()->export($this->table(), $request));
    }

    #[Test]
    public function it_rejects_a_table_without_a_server_side_export_button(): void
    {
        $table = new ConfigurableDataTable(
            [TextColumn::new('email')],
            dataProvider: $this->provider(),
        );

        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('No server-side export button is configured on this table.');

        $this->service()->export($table, $this->exportRequest());
    }

    #[Test]
    public function it_rejects_an_unknown_export_key(): void
    {
        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('No server-side export button is configured on this table.');

        $this->service()->export($this->table(), $this->exportRequest('nope'));
    }

    #[Test]
    public function it_rejects_an_invalid_datatables_payload(): void
    {
        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('Invalid DataTables request.');

        $this->service()->export(
            $this->table(),
            Request::create('/datatables/ajax/export', 'POST'),
        );
    }

    #[Test]
    public function it_rejects_a_table_without_any_exportable_column(): void
    {
        $table = new ConfigurableDataTable(
            [TextColumn::new('secret')->exportable(false)],
            configureTable: static fn (DataTable $table): DataTable => $table->buttons([
                Button::csv(serverSide: true),
            ]),
            dataProvider: $this->provider(),
        );

        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('This table has no exportable column.');

        $this->service()->export($table, $this->exportRequest());
    }

    #[Test]
    public function it_rejects_a_table_without_a_data_provider(): void
    {
        $table = new ConfigurableDataTable(
            [TextColumn::new('email')],
            configureTable: static fn (DataTable $table): DataTable => $table->buttons([
                Button::csv(serverSide: true),
            ]),
        );

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('has no data provider');

        $this->service()->export($table, $this->exportRequest());
    }

    #[Test]
    public function it_rejects_a_format_whose_writer_is_unavailable(): void
    {
        $service = new ExportService(new ExporterRegistry([new RecordingExporter(available: false)]), columnResolver: new ColumnResolver(new AuthorizationChecker()), runtime: self::buildRuntime());

        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('openspout/openspout');

        $service->export($this->table(), $this->exportRequest());
    }

    #[Test]
    public function it_leaves_the_table_columns_untouched_so_a_second_export_starts_clean(): void
    {
        $csv   = new RecordingExporter();
        $table = $this->priceTable(Button::csv(serverSide: true));

        $service = new ExportService(new ExporterRegistry([$csv]), columnResolver: new ColumnResolver(new AuthorizationChecker()), runtime: self::buildRuntime());
        $this->send($service->export($table, $this->exportRequest()));
        $this->send($service->export($table, $this->exportRequest()));

        $this->assertSame('order.total (EUR)', $csv->columns[0]->getTitle());
        $this->assertSame('order.total', array_values(self::definitionOf($table)->table->getColumns())[0]->getTitle());
    }

    private function service(): ExportService
    {
        return new ExportService(new ExporterRegistry([new RecordingExporter()]), columnResolver: new ColumnResolver(new AuthorizationChecker()), runtime: self::buildRuntime());
    }

    private function send(StreamedResponse $response): void
    {
        ob_start();

        try {
            $response->sendContent();
        } finally {
            ob_end_clean();
        }
    }

    private function table(): ConfigurableDataTable
    {
        return new ConfigurableDataTable(
            [
                TextColumn::new('email'),
                TextColumn::new('secret')->exportable(false),
                ActionColumn::fromActions('actions', 'Actions', new Actions()),
                TextColumn::new('name'),
            ],
            configureTable: static fn (DataTable $table): DataTable => $table->buttons([
                Button::csv(serverSide: true)->filename('users'),
            ]),
            dataProvider: $this->provider(),
        );
    }

    private function priceTable(Button $button): ConfigurableDataTable
    {
        return new ConfigurableDataTable(
            [MoneyColumn::new('price', 'order.total'), BooleanColumn::new('active')],
            configureTable: static fn (DataTable $table): DataTable => $table->buttons([$button]),
            dataProvider: new ArrayDataProvider(
                [['price' => 2500, 'active' => true]],
                new class implements RowMapperInterface {
                    public function map(mixed $row): array
                    {
                        return (array) $row;
                    }
                },
            ),
        );
    }

    private function provider(): DataProviderInterface
    {
        return new ArrayDataProvider(
            [
                ['email' => 'a@example.com', 'secret' => 'hidden', 'name' => 'Ada'],
                ['email' => 'b@example.com', 'secret' => 'hidden', 'name' => 'Bob'],
            ],
            new class implements RowMapperInterface {
                public function map(mixed $row): array
                {
                    if (\is_array($row)) {
                        return $row;
                    }

                    return \is_object($row) ? (array) $row : [];
                }
            },
        );
    }

    private function doctrineProvider(): DoctrineDataProvider
    {
        return new DoctrineDataProvider(
            em: $this->createEntityManager(CountCustomer::class),
            entityClass: CountCustomer::class,
            rowMapper: new class implements RowMapperInterface {
                public function map(mixed $row): array
                {
                    return [];
                }
            },
        );
    }

    private function exportRequest(string $exportKey = 'csv'): Request
    {
        return Request::create('/datatables/ajax/export', 'POST', [
            'draw'      => 4,
            'start'     => 10,
            'length'    => 25,
            'exportKey' => $exportKey,
        ]);
    }
}

/**
 * Mirrors the documented customizeQueryBuilder() pattern that reads forwarded page
 * parameters from getHttpRequest()?->query, which Auto-Ajax GET puts on the query
 * string and the POST export endpoint puts in the body.
 *
 * @internal
 */
final class QueryScopedExportTable extends AbstractDataTable
{
    public \stdClass $captured;

    public function __construct()
    {
        $this->captured = new \stdClass();
    }

    public function configureColumns(): iterable
    {
        yield TextColumn::new('email');
    }

    public function configureDataTable(DataTable $table): DataTable
    {
        return $table->buttons([Button::csv(serverSide: true)]);
    }

    protected function createDataProvider(): DataProviderInterface
    {
        return new class($this) implements DataProviderInterface {
            public function supports(\Pentiminax\UX\DataTables\Enum\DataSourceFeature $feature): bool
            {
                return true;
            }

            public function __construct(private QueryScopedExportTable $table)
            {
            }

            public function fetchData(DataTableRequest $request): DataTableResult
            {
                return new DataTableResult(1, 1, $this->iterateRows($request));
            }

            public function iterateRows(DataTableRequest $request): iterable
            {
                $this->table->capturePending();

                return [['email' => 'ada@example.com']];
            }
        };
    }

    public function capturePending(): void
    {
        $request = $this->getHttpRequest();
        $pending = $request?->query->get('pending');

        $this->captured->pending   = \is_string($pending) ? $pending : null;
        $this->captured->tenantIds = array_values(array_filter($request?->query->all('tenantIds') ?? [], \is_string(...)));
    }
}
