<?php

declare(strict_types=1);

namespace Pentiminax\UX\DataTables\Enum;

enum TextMatchMode: string
{
    case Contains   = 'contains';
    case StartsWith = 'starts_with';
    case EndsWith   = 'ends_with';
    case Exact      = 'exact';
}
