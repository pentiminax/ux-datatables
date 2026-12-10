<?php

declare(strict_types=1);

namespace Pentiminax\UX\DataTables\Filter;

use Doctrine\ORM\QueryBuilder;
use Pentiminax\UX\DataTables\Enum\TextMatchMode;
use Pentiminax\UX\DataTables\Query\LikeValueEscaper;
use Pentiminax\UX\DataTables\Query\RelationFieldResolver;

/**
 * Free-text filter applying a LIKE condition, %value% unless matchMode() says otherwise, or an
 * = condition in TextMatchMode::Exact. Both sides are lowercased unless searchNormalization(false).
 *
 * Fields whose Doctrine type cannot be used with LIKE, such as native uuid columns,
 * are skipped: PostgreSQL rejects both LOWER(uuid) and uuid LIKE.
 */
final class TextFilter extends AbstractFilter
{
    private TextMatchMode $matchMode = TextMatchMode::Contains;

    private bool $searchNormalized = true;

    public function matchMode(TextMatchMode $mode): static
    {
        $this->matchMode = $mode;

        return $this;
    }

    /**
     * false compares the raw column with the trimmed value, without LOWER(), so an index on the
     * column stays usable; case handling is then left to the column's collation.
     */
    public function searchNormalization(bool $normalized = true): static
    {
        $this->searchNormalized = $normalized;

        return $this;
    }

    protected function getType(): string
    {
        return 'text';
    }

    protected function doApply(QueryBuilder $qb, mixed $value, string $alias): void
    {
        if (!\is_string($value) || '' === trim($value)) {
            return;
        }

        if (!RelationFieldResolver::supportsTextSearch($qb, $this->resolvedField())) {
            return;
        }

        $expr = $this->resolveExpression($qb, $alias);
        if (null === $expr) {
            return;
        }

        $param  = $this->parameterName();
        $needle = trim($value);

        if ($this->searchNormalized) {
            $expr   = \sprintf('LOWER(%s)', $expr);
            $needle = mb_strtolower($needle);
        }

        if (TextMatchMode::Exact === $this->matchMode) {
            $qb->andWhere(\sprintf('%s = :%s', $expr, $param));
            $qb->setParameter($param, $needle);

            return;
        }

        $pattern = LikeValueEscaper::pattern(
            value: $needle,
            anyBefore: TextMatchMode::StartsWith !== $this->matchMode,
            anyAfter: TextMatchMode::EndsWith    !== $this->matchMode,
        );

        $qb->andWhere(\sprintf("%s LIKE :%s ESCAPE '%s'", $expr, $param, LikeValueEscaper::ESCAPE_CHARACTER));
        $qb->setParameter($param, $pattern);
    }
}
