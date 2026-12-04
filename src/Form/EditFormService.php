<?php

declare(strict_types=1);

namespace Pentiminax\UX\DataTables\Form;

use Pentiminax\UX\DataTables\Ajax\AjaxActionResult;
use Pentiminax\UX\DataTables\Ajax\AuthorizedRow;
use Pentiminax\UX\DataTables\Ajax\ResolvedDataTable;
use Pentiminax\UX\DataTables\Column\ColumnResolver;
use Pentiminax\UX\DataTables\Event\RowMutatedEvent;
use Pentiminax\UX\DataTables\Event\RowMutationType;
use Pentiminax\UX\DataTables\Exception\MutationPersistenceException;
use Pentiminax\UX\DataTables\Model\AbstractDataTable;
use Pentiminax\UX\DataTables\Mutation\MutationContext;
use Pentiminax\UX\DataTables\Mutation\MutationFlusher;
use Pentiminax\UX\DataTables\Mutation\MutationNotifier;
use Symfony\Component\Form\FormInterface;

final class EditFormService
{
    public function __construct(
        private readonly EditFormBuilder $builder,
        private readonly EditModalRenderer $renderer,
        private readonly EditModalTemplateResolver $templateResolver,
        private readonly MutationNotifier $notifier,
        private readonly MutationFlusher $flusher,
        private readonly ColumnResolver $columnResolver,
    ) {
    }

    /**
     * @internal
     */
    public function renderForm(AuthorizedRow $row): AjaxActionResult
    {
        return $this->renderContext($row->table, $row->context);
    }

    /**
     * @internal
     *
     * @param array<string, mixed> $formData
     *
     * @throws MutationPersistenceException when the persistence layer rejects the flush
     */
    public function submitForm(AuthorizedRow $row, array $formData): AjaxActionResult
    {
        return $this->submitContext($row->table, $row->context, $row->id, $formData);
    }

    private function renderContext(ResolvedDataTable $dataTable, MutationContext $context): AjaxActionResult
    {
        return AjaxActionResult::success($this->renderer->render($this->createRenderRequest(
            entity: $context->entity,
            form: $this->buildForm($dataTable, $context),
            table: $dataTable->table,
        )));
    }

    /**
     * @param array<string, mixed> $formData
     */
    private function submitContext(ResolvedDataTable $dataTable, MutationContext $context, int|string $id, array $formData): AjaxActionResult
    {
        $form = $this->buildForm($dataTable, $context);

        $form->submit($formData);

        if (!$form->isValid()) {
            return AjaxActionResult::invalid($this->renderer->renderBody(
                $this->createRenderRequest(
                    entity: $context->entity,
                    form: $form,
                    table: $dataTable->table,
                )
            ));
        }

        $this->flusher->flush($context->manager);

        $event = new RowMutatedEvent(
            dataTableClass: $dataTable->dataTableClass,
            entity: $context->entity,
            id: $id,
            type: RowMutationType::Edit,
        );

        $this->notifier->rowMutated(
            event: $event,
            entityClass: $dataTable->requireEntityClass(),
            table: $dataTable->table,
            data: [
                'type' => 'edit',
                'id'   => $id,
            ],
        );

        return AjaxActionResult::success();
    }

    private function buildForm(ResolvedDataTable $dataTable, MutationContext $context): FormInterface
    {
        $resolvedColumns = $this->templateResolver->resolveColumns($dataTable->table);

        $columns = $this->columnResolver
            ->visibleColumns($resolvedColumns, $dataTable->dataTableClass)
            ->columns;

        $identifierFields = $context->manager
            ->getClassMetadata($dataTable->requireEntityClass())
            ->getIdentifierFieldNames();

        return $this->builder->buildForm(
            entity: $context->entity,
            columns: $columns,
            identifierFields: $identifierFields,
        );
    }

    private function createRenderRequest(
        object $entity,
        FormInterface $form,
        AbstractDataTable $table,
    ): EditModalRenderRequest {
        return new EditModalRenderRequest(
            form: $form,
            entity: $entity,
            templatePath: $this->templateResolver->resolveChromeTemplate($table),
            bodyTemplatePath: $this->templateResolver->resolveBodyTemplate(),
        );
    }
}
