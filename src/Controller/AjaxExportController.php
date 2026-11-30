<?php

declare(strict_types=1);

namespace Pentiminax\UX\DataTables\Controller;

use Pentiminax\UX\DataTables\Ajax\AjaxDataTableRegistry;
use Pentiminax\UX\DataTables\Export\ExportService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AjaxExportController
{
    public function __construct(
        private readonly AjaxDataTableRegistry $registry,
        private readonly ExportService $exportService,
    ) {
    }

    public function __invoke(Request $request): StreamedResponse
    {
        $table = $this->registry->fromRequest($request);

        return $this->exportService->export($table, $request);
    }
}
