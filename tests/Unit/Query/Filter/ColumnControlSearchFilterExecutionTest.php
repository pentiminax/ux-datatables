<?php

declare(strict_types=1);

namespace Pentiminax\UX\DataTables\Tests\Unit\Query\Filter;

use Doctrine\ORM\EntityManagerInterface;
use Pentiminax\UX\DataTables\Column\TextColumn;
use Pentiminax\UX\DataTables\DataTableRequest\ColumnControl;
use Pentiminax\UX\DataTables\DataTableRequest\ColumnControlSearch;
use Pentiminax\UX\DataTables\Enum\ColumnControlLogic;
use Pentiminax\UX\DataTables\Query\Filter\ColumnControlSearchFilter;
use Pentiminax\UX\DataTables\Query\Strategy\DefaultSearchStrategyRegistry;
use Pentiminax\UX\DataTables\Tests\Fixtures\Count\CountEvent;
use Pentiminax\UX\DataTables\Tests\Support\BuildsEntityManager;
use Pentiminax\UX\DataTables\Tests\Support\BuildsQueryFilterContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Runs ColumnControl criteria against sqlite to prove which rows they keep.
 *
 * @internal
 */
#[CoversClass(ColumnControlSearchFilter::class)]
final class ColumnControlSearchFilterExecutionTest extends TestCase
{
    use BuildsEntityManager;
    use BuildsQueryFilterContext;

    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->em = $this->createEntityManager(CountEvent::class);

        foreach ([
            [1, 'launch', '2026-03-10 08:00:00', 'x'],
            [2, 'review', '2026-03-10 23:30:00', null],
            [3, 'ship', '2026-03-12 12:00:00', ''],
        ] as [$id, $name, $at, $note]) {
            $this->em->persist(new CountEvent($id, $name, new \DateTimeImmutable($at), true, $note));
        }
        $this->em->flush();
        $this->em->clear();
    }

    #[Test]
    #[DataProvider('searches')]
    public function it_keeps_the_expected_rows(string $field, ColumnControlLogic $logic, string $value, array $expected): void
    {
        $control = new ColumnControl(search: new ColumnControlSearch($value, $logic, 'text'));

        $this->assertSame($expected, $this->names($field, $control));
    }

    /**
     * @return iterable<string, array{string, ColumnControlLogic, string, list<string>}>
     */
    public static function searches(): iterable
    {
        yield 'not equal keeps NULL rows' => ['note', ColumnControlLogic::NotEqual, 'x', ['review', 'ship']];
        yield 'does not contain keeps NULL rows' => ['note', ColumnControlLogic::NotContains, 'x', ['review', 'ship']];
        yield 'datetime equal matches the whole day' => ['at', ColumnControlLogic::Equal, '2026-03-10', ['launch', 'review']];
        yield 'datetime not equal keeps other days' => ['at', ColumnControlLogic::NotEqual, '2026-03-10', ['ship']];
        yield 'datetime before excludes the same day' => ['at', ColumnControlLogic::Less, '2026-03-10', []];
        yield 'datetime before or equal includes the same day' => ['at', ColumnControlLogic::LessOrEqual, '2026-03-10', ['launch', 'review']];
        yield 'datetime after excludes the same day' => ['at', ColumnControlLogic::Greater, '2026-03-10', ['ship']];
        yield 'datetime after or equal includes the same day' => ['at', ColumnControlLogic::GreaterOrEqual, '2026-03-10', ['launch', 'review', 'ship']];
    }

    #[Test]
    #[DataProvider('lists')]
    public function it_filters_by_list(string $field, array $values, array $expected): void
    {
        $this->assertSame($expected, $this->names($field, new ColumnControl(list: $values)));
    }

    /**
     * @return iterable<string, array{string, list<string>, list<string>}>
     */
    public static function lists(): iterable
    {
        yield 'datetime list matches the whole day' => ['at', ['2026-03-10'], ['launch', 'review']];
        yield 'list of invalid dates matches nothing' => ['at', ['nope'], []];
        yield 'list of invalid numbers matches nothing' => ['id', ['abc'], []];
    }

    /**
     * @return list<string>
     */
    private function names(string $field, ColumnControl $control): array
    {
        $column  = TextColumn::new($field)->field($field);
        $context = $this->singleColumnContext($column, columnControl: $control);
        $qb      = $this->em->createQueryBuilder()->select('e')->from(CountEvent::class, 'e')->orderBy('e.id');

        (new ColumnControlSearchFilter(new DefaultSearchStrategyRegistry()))->apply($qb, $context);

        return array_map(static fn (CountEvent $row): string => $row->name, $qb->getQuery()->getResult());
    }
}
