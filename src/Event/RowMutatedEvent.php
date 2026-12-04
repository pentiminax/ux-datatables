<?php

declare(strict_types=1);

namespace Pentiminax\UX\DataTables\Event;

use Pentiminax\UX\DataTables\Model\AbstractDataTable;

/**
 * Dispatched after a row mutation was flushed successfully.
 *
 * $field is set only for {@see RowMutationType::Toggle}.
 *
 * On Delete the entity is detached and its generated identifier may be null, so $id is the source of truth.
 */
final class RowMutatedEvent
{
    private function __construct(
        public readonly string $dataTableClass,
        public readonly object $entity,
        public readonly int|string $id,
        public readonly RowMutationType $type,
        public readonly ?string $field = null,
    ) {
    }

    /**
     * @param class-string<AbstractDataTable> $dataTableClass
     */
    public static function edit(string $dataTableClass, object $entity, int|string $id): self
    {
        return new self($dataTableClass, $entity, $id, RowMutationType::Edit);
    }

    /**
     * @param class-string<AbstractDataTable> $dataTableClass
     */
    public static function toggle(string $dataTableClass, object $entity, int|string $id, string $field): self
    {
        return new self($dataTableClass, $entity, $id, RowMutationType::Toggle, $field);
    }

    /**
     * @param class-string<AbstractDataTable> $dataTableClass
     */
    public static function delete(string $dataTableClass, object $entity, int|string $id): self
    {
        return new self($dataTableClass, $entity, $id, RowMutationType::Delete);
    }
}
