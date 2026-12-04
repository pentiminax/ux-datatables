<?php

declare(strict_types=1);

namespace Pentiminax\UX\DataTables\Mutation;

use Pentiminax\UX\DataTables\Ajax\AuthorizedRow;
use Pentiminax\UX\DataTables\Ajax\RowActionGate;
use Pentiminax\UX\DataTables\Event\RowMutatedEvent;
use Pentiminax\UX\DataTables\Event\RowMutationType;
use Pentiminax\UX\DataTables\Exception\FieldNotToggleableException;
use Pentiminax\UX\DataTables\Exception\MutationPersistenceException;
use Pentiminax\UX\DataTables\Exception\PropertyNotWritableException;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;

final class EntityMutator
{
    public function __construct(
        private readonly PropertyAccessorInterface $propertyAccessor,
        private readonly MutationNotifier $notifier,
        private readonly MutationFlusher $flusher,
    ) {
    }

    /**
     * Removes a row the {@see RowActionGate} has authorized.
     *
     * @internal
     *
     * @throws MutationPersistenceException
     */
    public function deleteRow(AuthorizedRow $row): void
    {
        $row->context->manager->remove($row->context->entity);
        $this->flusher->flush($row->context->manager);

        $event = new RowMutatedEvent(
            dataTableClass: $row->table->dataTableClass,
            entity: $row->context->entity,
            id: $row->id,
            type: RowMutationType::Delete,
        );

        $this->notifier->rowMutated(
            event: $event,
            entityClass: $row->table->requireEntityClass(),
            table: $row->table->table,
            data: [
                'type' => 'delete',
                'id'   => (string) $row->id,
            ],
        );
    }

    /**
     * Writes the switch field of a row the {@see RowActionGate} has authorized.
     *
     * @internal
     *
     * @throws FieldNotToggleableException
     * @throws MutationPersistenceException
     * @throws PropertyNotWritableException
     */
    public function toggleRow(AuthorizedRow $row, bool $value): void
    {
        $context     = $row->context;
        $entityClass = (string) $row->entityClass;
        $field       = (string) $row->field;
        $metadata    = $context->manager->getClassMetadata($entityClass);

        if (!$metadata->hasField($field) || 'boolean' !== $metadata->getTypeOfField($field)) {
            throw new FieldNotToggleableException($field);
        }

        if (!$this->propertyAccessor->isWritable($context->entity, $field)) {
            throw new PropertyNotWritableException($field);
        }

        $this->propertyAccessor->setValue($context->entity, $field, $value);
        $this->flusher->flush($context->manager);

        $event = new RowMutatedEvent(
            dataTableClass: $row->table->dataTableClass,
            entity: $context->entity,
            id: $row->id,
            type: RowMutationType::Toggle,
            field: $field,
        );

        $this->notifier->rowMutated(
            event: $event,
            entityClass: $entityClass,
            table: $row->table->table,
            data: [
                'type'  => 'edit',
                'id'    => (string) $row->id,
                'field' => $field,
            ],
        );
    }
}
