<?php

declare(strict_types=1);

namespace Pentiminax\UX\DataTables\Event;

use Pentiminax\UX\DataTables\Model\AbstractDataTable;

/**
 * Dispatched after a row mutation was flushed successfully.
 *
 * On Delete the entity is detached and its generated identifier may be null, so $id is the source of truth.
 */
final class RowMutatedEvent
{
    /**
     * @param class-string<AbstractDataTable> $dataTableClass
     * @param string|null                     $field          the toggled field; set only for {@see RowMutationType::Toggle}
     */
    public function __construct(
        public readonly string $dataTableClass,
        public readonly object $entity,
        public readonly int|string $id,
        public readonly RowMutationType $type,
        public readonly ?string $field = null,
    ) {
    }
}
