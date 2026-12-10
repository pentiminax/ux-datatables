<?php

declare(strict_types=1);

namespace Pentiminax\UX\DataTables\Tests\Unit\Filter;

use Pentiminax\UX\DataTables\Enum\TextMatchMode;
use Pentiminax\UX\DataTables\Filter\TextFilter;
use Pentiminax\UX\DataTables\Tests\Fixtures\Count\CountCustomer;
use Pentiminax\UX\DataTables\Tests\Support\BuildsEntityManager;
use Pentiminax\UX\DataTables\Tests\Support\BuildsFilterQueryBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @internal
 */
#[CoversClass(TextFilter::class)]
final class TextFilterTest extends TestCase
{
    use BuildsEntityManager;
    use BuildsFilterQueryBuilder;

    #[Test]
    public function it_serializes_its_definition(): void
    {
        $filter = TextFilter::new('name')->label('Nom')->placeholder('Search');

        $this->assertSame([
            'name'        => 'name',
            'type'        => 'text',
            'label'       => 'Nom',
            'placeholder' => 'Search',
        ], $filter->jsonSerialize());
    }

    #[Test]
    public function it_translates_label_and_placeholder_keys(): void
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator
            ->method('trans')
            ->willReturnMap([
                ['user.name', [], null, null, 'Nom'],
                ['user.name.placeholder', [], null, null, 'Rechercher'],
            ]);

        $filter = TextFilter::new('name')
            ->label('user.name')
            ->placeholder('user.name.placeholder');

        $filter->translateLabels($translator);

        $this->assertSame([
            'name'        => 'name',
            'type'        => 'text',
            'label'       => 'Nom',
            'placeholder' => 'Rechercher',
        ], $filter->jsonSerialize());
    }

    /**
     * The uuid case matters because PostgreSQL rejects both LOWER(uuid) and
     * uuid LIKE, so a native uuid column must not produce a text condition.
     *
     * @param list<string>         $expectedWhere
     * @param array<string, mixed> $expectedParams
     */
    #[Test]
    #[DataProvider('provideConditions')]
    public function it_applies_a_condition(string $field, string $value, string $fieldType, array $expectedWhere, array $expectedParams): void
    {
        $this->assertFilterProduces(TextFilter::new($field), $value, $expectedWhere, $expectedParams, $fieldType);
    }

    /**
     * @return iterable<string, array{string, string, string, list<string>, array<string, mixed>}>
     */
    public static function provideConditions(): iterable
    {
        yield 'case insensitive like' => [
            'name',
            'John',
            'string',
            ["LOWER(e.name) LIKE :filter_name ESCAPE '!'"],
            ['filter_name' => '%john%'],
        ];

        yield 'value with like wildcards is escaped, not interpreted' => [
            'name',
            '50%_off',
            'string',
            ["LOWER(e.name) LIKE :filter_name ESCAPE '!'"],
            ['filter_name' => '%50!%!_off%'],
        ];

        yield 'uuid field' => ['id', '018f2c3e', 'uuid', [], []];

        yield 'blank value' => ['name', '   ', 'string', [], []];
    }

    #[Test]
    #[DataProvider('provideMatchModes')]
    public function it_builds_the_condition_of_a_match_mode(TextMatchMode $mode, bool $normalized, string $expectedWhere, string $expectedParam): void
    {
        $filter = TextFilter::new('name')->matchMode($mode)->searchNormalization($normalized);

        $this->assertFilterProduces($filter, ' John ', [$expectedWhere], ['filter_name' => $expectedParam]);
    }

    /**
     * @return iterable<string, array{TextMatchMode, bool, string, string}>
     */
    public static function provideMatchModes(): iterable
    {
        yield 'contains' => [TextMatchMode::Contains, true, "LOWER(e.name) LIKE :filter_name ESCAPE '!'", '%john%'];
        yield 'starts with' => [TextMatchMode::StartsWith, true, "LOWER(e.name) LIKE :filter_name ESCAPE '!'", 'john%'];
        yield 'ends with' => [TextMatchMode::EndsWith, true, "LOWER(e.name) LIKE :filter_name ESCAPE '!'", '%john'];
        yield 'exact' => [TextMatchMode::Exact, true, 'LOWER(e.name) = :filter_name', 'john'];
        yield 'contains, not normalized' => [TextMatchMode::Contains, false, "e.name LIKE :filter_name ESCAPE '!'", '%John%'];
        yield 'starts with, not normalized' => [TextMatchMode::StartsWith, false, "e.name LIKE :filter_name ESCAPE '!'", 'John%'];
        yield 'ends with, not normalized' => [TextMatchMode::EndsWith, false, "e.name LIKE :filter_name ESCAPE '!'", '%John'];
        yield 'exact, not normalized' => [TextMatchMode::Exact, false, 'e.name = :filter_name', 'John'];
    }

    /**
     * @param list<string> $expectedNames
     */
    #[Test]
    #[DataProvider('provideMatchedRows')]
    public function it_returns_the_rows_a_match_mode_selects(TextMatchMode $mode, string $value, array $expectedNames): void
    {
        $em = $this->createEntityManager(CountCustomer::class);

        foreach (['Alpha', 'Alphabet', 'Zeta Alpha', 'Beta', '50%_off', '50ab off'] as $id => $name) {
            $em->persist(new CountCustomer($id + 1, $name));
        }

        $em->flush();

        $qb = $em->createQueryBuilder()->select('e.name')->from(CountCustomer::class, 'e')->orderBy('e.id');
        TextFilter::new('name')->matchMode($mode)->apply($qb, $value, 'e');

        $this->assertSame($expectedNames, $qb->getQuery()->getSingleColumnResult());
    }

    /**
     * @return iterable<string, array{TextMatchMode, string, list<string>}>
     */
    public static function provideMatchedRows(): iterable
    {
        yield 'contains' => [TextMatchMode::Contains, 'alpha', ['Alpha', 'Alphabet', 'Zeta Alpha']];
        yield 'starts with' => [TextMatchMode::StartsWith, 'alpha', ['Alpha', 'Alphabet']];
        yield 'ends with' => [TextMatchMode::EndsWith, 'alpha', ['Alpha', 'Zeta Alpha']];
        yield 'exact' => [TextMatchMode::Exact, 'alpha', ['Alpha']];
        yield 'starts with keeps like wildcards literal' => [TextMatchMode::StartsWith, '50%_', ['50%_off']];
    }
}
