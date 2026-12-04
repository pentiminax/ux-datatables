<?php

declare(strict_types=1);

namespace Pentiminax\UX\DataTables\Event;

enum RowMutationType: string
{
    case Edit   = 'edit';
    case Toggle = 'toggle';
    case Delete = 'delete';
}
