<?php

declare(strict_types=1);

namespace Pentiminax\UX\DataTables\Tests\Unit\Event;

use Pentiminax\UX\DataTables\Event\RowMutatedEvent;
use Pentiminax\UX\DataTables\Event\RowMutationType;
use Pentiminax\UX\DataTables\Model\AbstractDataTable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(RowMutatedEvent::class)]
final class RowMutatedEventTest extends TestCase
{
    #[Test]
    public function it_builds_an_edit_event_without_field(): void
    {
        $event = RowMutatedEvent::edit(dataTableClass: AbstractDataTable::class, entity: new \stdClass(), id: 1);

        $this->assertSame(RowMutationType::Edit, $event->type);
        $this->assertNull($event->field);
    }

    #[Test]
    public function it_builds_a_toggle_event_with_its_field(): void
    {
        $event = RowMutatedEvent::toggle(dataTableClass: AbstractDataTable::class, entity: new \stdClass(), id: 'a', field: 'active');

        $this->assertSame(RowMutationType::Toggle, $event->type);
        $this->assertSame('active', $event->field);
    }

    #[Test]
    public function it_builds_a_delete_event_without_field(): void
    {
        $event = RowMutatedEvent::delete(dataTableClass: AbstractDataTable::class, entity: new \stdClass(), id: 1);

        $this->assertSame(RowMutationType::Delete, $event->type);
        $this->assertNull($event->field);
    }
}
