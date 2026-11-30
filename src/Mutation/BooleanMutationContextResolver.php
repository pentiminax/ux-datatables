<?php

declare(strict_types=1);

namespace Pentiminax\UX\DataTables\Mutation;

use Pentiminax\UX\DataTables\Ajax\AjaxDataTableRegistry;
use Pentiminax\UX\DataTables\Column\BooleanColumn;
use Pentiminax\UX\DataTables\Exception\EntityNotFoundException;
use Pentiminax\UX\DataTables\Exception\InvalidBooleanMutationContextException;
use Pentiminax\UX\DataTables\Exception\MutationNotAllowedException;
use Pentiminax\UX\DataTables\Security\AuthorizationChecker;

final readonly class BooleanMutationContextResolver
{
    public function __construct(
        private AjaxDataTableRegistry $registry,
        private AuthorizationChecker $permissionChecker,
    ) {
    }

    public function resolve(string $dataTableToken, string $field): BooleanMutationContext
    {
        $resolved = $this->registry->resolveAction($dataTableToken);

        foreach ($resolved->definition->table->getColumns() as $column) {
            if (!$column instanceof BooleanColumn || !$column->isRenderedAsSwitch()) {
                continue;
            }

            $effectiveField = $column->getEffectiveField();
            if ('' === $effectiveField || $field !== $effectiveField) {
                continue;
            }

            $permission = $column->getPermission();
            if (null !== $permission && !$this->permissionChecker->isGranted($permission)) {
                throw new MutationNotAllowedException();
            }

            return new BooleanMutationContext(
                entityClass: $column->getEntityClass() ?? $resolved->entityClass ?? throw new EntityNotFoundException(),
                dataTableClass: $resolved->dataTableClass,
                field: $field,
                table: $resolved,
                toggleIdField: $column->getToggleIdField(),
            );
        }

        throw InvalidBooleanMutationContextException::fieldNotSwitchable($field, $resolved->dataTableClass);
    }
}
