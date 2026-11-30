<?php

declare(strict_types=1);

namespace Pentiminax\UX\DataTables\Form;

use Pentiminax\UX\DataTables\Column\AbstractColumn;
use Pentiminax\UX\DataTables\Model\AbstractDataTable;
use Pentiminax\UX\DataTables\Runtime\DataTableRuntime;

class EditModalTemplateResolver
{
    public function __construct(
        private readonly string $defaultTemplate,
        private readonly string $defaultBodyTemplate,
        private readonly DataTableRuntime $runtime,
    ) {
    }

    public function resolveChromeTemplate(AbstractDataTable $table): string
    {
        $template = $this->runtime->definition($table)->optIns->editModalTemplate;

        if (null !== $template && '' !== trim($template)) {
            return $template;
        }

        return $this->defaultTemplate;
    }

    public function resolveBodyTemplate(): string
    {
        return $this->defaultBodyTemplate;
    }

    /**
     * @return AbstractColumn[]
     */
    public function resolveColumns(AbstractDataTable $table): array
    {
        return array_values($this->runtime->definition($table)->table->getColumns());
    }
}
