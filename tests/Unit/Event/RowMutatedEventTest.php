<?php

declare(strict_types=1);

namespace Pentiminax\UX\DataTables\Tests\Unit\Event;

use Pentiminax\UX\DataTables\Event\RowMutatedEvent;
use Pentiminax\UX\DataTables\Event\RowMutationType;
use Pentiminax\UX\DataTables\Model\AbstractDataTable;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class RowMutatedEventTest extends TestCase
{
    public function test_edit_has_no_field(): void
    {
        $event = RowMutatedEvent::edit(dataTableClass: AbstractDataTable::class, entity: new \stdClass(), id: 1);

        $this->assertSame(RowMutationType::Edit, $event->type);
        $this->assertNull($event->field);
    }

    public function test_toggle_sets_field(): void
    {
        $event = RowMutatedEvent::toggle(dataTableClass: AbstractDataTable::class, entity: new \stdClass(), id: 'a', field: 'active');

        $this->assertSame(RowMutationType::Toggle, $event->type);
        $this->assertSame('active', $event->field);
    }

    public function test_delete_has_no_field(): void
    {
        $event = RowMutatedEvent::delete(dataTableClass: AbstractDataTable::class, entity: new \stdClass(), id: 1);

        $this->assertSame(RowMutationType::Delete, $event->type);
        $this->assertNull($event->field);
    }
}
