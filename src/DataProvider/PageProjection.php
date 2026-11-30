<?php

declare(strict_types=1);

namespace Pentiminax\UX\DataTables\DataProvider;

use Pentiminax\UX\DataTables\RowMapper\RowContext;

/**
 * @internal
 */
final class PageProjection
{
    /**
     * Pairs each source item with its projection. The projector runs once over the whole page and
     * returning null leaves the items unchanged; changing the count is a contract violation.
     *
     * @param list<mixed> $items
     *
     * @return list<mixed> the items, or a {@see RowContext} per item when a projector answered
     */
    public static function contexts(array $items, ?\Closure $pageProjector): array
    {
        $projectedRaw = null !== $pageProjector ? ($pageProjector)($items) : null;

        if (null === $projectedRaw) {
            return $items;
        }

        $projected = array_values($projectedRaw);

        if (\count($projected) !== \count($items)) {
            throw new \LogicException(\sprintf('Page projector returned %d items for a source page containing %d items. Projectors must preserve page size and order.', \count($projected), \count($items)));
        }

        return array_map(static fn (mixed $item, int $index): RowContext => new RowContext($item, $projected[$index]), $items, array_keys($items));
    }
}
