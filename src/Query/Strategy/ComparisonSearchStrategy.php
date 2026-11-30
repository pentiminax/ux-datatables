<?php

declare(strict_types=1);

namespace Pentiminax\UX\DataTables\Query\Strategy;

use Doctrine\ORM\QueryBuilder;
use Pentiminax\UX\DataTables\Column\AbstractColumn;
use Pentiminax\UX\DataTables\Contracts\ColumnInterface;
use Pentiminax\UX\DataTables\Contracts\SearchStrategyInterface;
use Pentiminax\UX\DataTables\DataTableRequest\ColumnControlSearch;
use Pentiminax\UX\DataTables\Enum\ColumnControlLogic;
use Pentiminax\UX\DataTables\Query\BooleanSearchTerm;
use Pentiminax\UX\DataTables\Query\DateSearchTerm;
use Pentiminax\UX\DataTables\Query\DayRange;
use Pentiminax\UX\DataTables\Query\LikeValueEscaper;
use Pentiminax\UX\DataTables\Query\NumericSearchTerm;
use Pentiminax\UX\DataTables\Query\RelationFieldResolver;
use Pentiminax\UX\DataTables\Query\UuidSearchTerm;

/**
 * Parameterized search strategy for simple comparison operators.
 *
 * Replaces individual strategy classes (Equal, NotEqual, StartsWith, etc.)
 * that differ only in their SQL operator and parameter wrapping format.
 *
 * The column's declared search joins are applied first, and its
 * {@see AbstractColumn::getSearchField()} override replaces getField() when set.
 * {@see AbstractColumn::buildSearchPredicate()} is deliberately not consulted: each logic
 * here fixes its own comparison shape and parameter format, which an open-ended condition
 * string cannot substitute for.
 *
 * A field the root entity does not map is skipped here rather than in the filter, so a column
 * that builds its own predicate stays searchable on the Contains logic.
 *
 * The LIKE logics (StartsWith, EndsWith, NotContains) lowercase both the column and the term
 * unless the column opts out through {@see AbstractColumn::searchNormalization()}.
 */
final class ComparisonSearchStrategy implements SearchStrategyInterface
{
    public function __construct(
        private readonly ColumnControlLogic $logic,
    ) {
        if (!$this->logic->supportsComparisonStrategy()) {
            throw new \InvalidArgumentException(\sprintf('Logic "%s" is not compatible with %s.', $this->logic->value, self::class));
        }
    }

    public function apply(QueryBuilder $qb, ColumnInterface $column, ColumnControlSearch $search, int $paramIndex, string $alias): void
    {
        if ('' === trim($search->value)) {
            return;
        }

        RelationFieldResolver::applySearchJoins($qb, $column);

        $fieldPath = RelationFieldResolver::resolveSearchField($column);
        if (null === $fieldPath) {
            return;
        }

        if (!RelationFieldResolver::supportsSearchFiltering($qb, $fieldPath)) {
            return;
        }

        $usesLike = $this->logic->usesLikeOperator();

        if ($usesLike && !RelationFieldResolver::supportsTextSearch($qb, $fieldPath)) {
            return;
        }

        [$bindValue, $bindType] = self::resolveBindValue($qb, $fieldPath, $search->value);

        if (null === $bindValue) {
            return;
        }

        $field     = RelationFieldResolver::resolve($qb, $alias, $fieldPath);
        $paramName = \sprintf('column_control_param_%d', $paramIndex);

        $nullCheckField = $field;
        $normalize      = !$column instanceof AbstractColumn || $column->isSearchNormalized();

        if ($usesLike && $normalize && \is_string($bindValue)) {
            $field     = \sprintf('LOWER(%s)', $field);
            $bindValue = mb_strtolower($bindValue);
        }

        $dateType = RelationFieldResolver::resolveDateFieldType($qb, $fieldPath);

        if ($bindValue instanceof \DateTimeImmutable && null !== $dateType && DayRange::appliesTo($dateType)) {
            $this->applyDay($qb, $field, $bindValue, $dateType, $paramName);

            return;
        }

        $condition = \sprintf('%s %s :%s', $field, $this->logic->operator(), $paramName);
        if ($usesLike) {
            $condition .= \sprintf(" ESCAPE '%s'", LikeValueEscaper::ESCAPE_CHARACTER);
        }

        $qb->andWhere($this->keepNulls($condition, $nullCheckField));
        $qb->setParameter(
            $paramName,
            match (true) {
                $bindValue instanceof \DateTimeImmutable => $bindValue,
                \is_bool($bindValue)                     => $bindValue,
                $usesLike                                => \sprintf($this->logic->paramFormat(), LikeValueEscaper::escape($bindValue)),
                default                                  => \sprintf($this->logic->paramFormat(), $bindValue),
            },
            $bindType,
        );
    }

    public function getLogic(): string
    {
        return $this->logic->value;
    }

    private function applyDay(QueryBuilder $qb, string $field, \DateTimeImmutable $value, string $type, string $paramName): void
    {
        [$start, $end] = DayRange::bounds($value);

        $negated  = ColumnControlLogic::NotEqual === $this->logic;
        $operator = $negated ? '=' : $this->logic->operator();

        $condition = DayRange::predicate($field, $operator, $start, $end, DayRange::binder($qb, $type, $paramName, $start));

        $qb->andWhere($negated ? $this->keepNulls(\sprintf('NOT %s', $condition), $field) : $condition);
    }

    /**
     * A negated search keeps rows without a value, as SearchBuilder does.
     */
    private function keepNulls(string $condition, string $field): string
    {
        return match ($this->logic) {
            ColumnControlLogic::NotEqual,
            ColumnControlLogic::NotContains => \sprintf('(%s IS NULL OR %s)', $field, $condition),
            default                         => $condition,
        };
    }

    /**
     * Resolves the value to bind and its Doctrine type hint, or [null, null] when the raw
     * search term cannot be bound to the field's actual column type. LIKE on non-text
     * columns is already skipped above; this normalizes UUID, date, numeric, and boolean
     * values so a garbage term is a no-match instead of a driver error or a coerced 0.
     *
     * @internal
     *
     * @return array{0: string|\DateTimeImmutable|bool|null, 1: ?string}
     */
    public static function resolveBindValue(QueryBuilder $qb, string $fieldPath, string $rawValue): array
    {
        $uuidType = RelationFieldResolver::resolveUuidFieldType($qb, $fieldPath);
        if (null !== $uuidType) {
            return [UuidSearchTerm::normalize($rawValue, $uuidType), $uuidType];
        }

        $dateType = RelationFieldResolver::resolveDateFieldType($qb, $fieldPath);
        if (null !== $dateType) {
            return [DateSearchTerm::normalize($rawValue), $dateType];
        }

        $integerType = RelationFieldResolver::resolveIntegerFieldType($qb, $fieldPath);
        if (null !== $integerType) {
            return [NumericSearchTerm::normalize($rawValue, $integerType), $integerType];
        }

        $floatType = RelationFieldResolver::resolveFloatFieldType($qb, $fieldPath);
        if (null !== $floatType) {
            return [NumericSearchTerm::normalize($rawValue, $floatType), $floatType];
        }

        $booleanType = RelationFieldResolver::resolveBooleanFieldType($qb, $fieldPath);
        if (null !== $booleanType) {
            return [BooleanSearchTerm::normalize($rawValue), $booleanType];
        }

        return [$rawValue, null];
    }
}
