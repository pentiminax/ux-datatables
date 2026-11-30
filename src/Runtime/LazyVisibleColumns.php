<?php

declare(strict_types=1);

namespace Pentiminax\UX\DataTables\Runtime;

use Pentiminax\UX\DataTables\Column\VisibleColumns;

/**
 * The permission-filtered columns of one call, resolved on first use and shared by everything that
 * needs them. It holds no reference to the call, so the row pipeline and the table context can keep
 * it without forming a cycle with the call that owns them.
 *
 * @internal
 */
final class LazyVisibleColumns
{
    private ?VisibleColumns $resolved = null;

    /**
     * @param \Closure():VisibleColumns $resolve
     */
    public function __construct(private readonly \Closure $resolve)
    {
    }

    public function get(): VisibleColumns
    {
        return $this->resolved ??= ($this->resolve)();
    }
}
