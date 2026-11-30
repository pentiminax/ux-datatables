<?php

declare(strict_types=1);

namespace Pentiminax\UX\DataTables\Tests\Unit\Form;

use Pentiminax\UX\DataTables\Attribute\AsDataTable;
use Pentiminax\UX\DataTables\Column\TextColumn;
use Pentiminax\UX\DataTables\Contracts\ColumnInterface;
use Pentiminax\UX\DataTables\Form\EditModalTemplateResolver;
use Pentiminax\UX\DataTables\Model\AbstractDataTable;
use Pentiminax\UX\DataTables\Model\DataTable;
use Pentiminax\UX\DataTables\Tests\Support\BuildsRuntime;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(EditModalTemplateResolver::class)]
final class EditModalTemplateResolverTest extends TestCase
{
    use BuildsRuntime;

    #[Test]
    #[DataProvider('chromeTemplateProvider')]
    public function it_resolves_the_chrome_template_of_a_table_instance(string $expected, AbstractDataTable $table): void
    {
        $this->assertSame($expected, $this->createResolver()->resolveChromeTemplate($table));
    }

    public static function chromeTemplateProvider(): \Generator
    {
        yield 'fluent template wins over the attribute' => ['fluent.html.twig', new FluentEditModalDataTable()];
        yield 'blank fluent template falls back to the attribute' => ['attribute.html.twig', new BlankFluentEditModalDataTable()];
        yield 'attribute template without a fluent override' => ['attribute.html.twig', new AttributeEditModalDataTable()];
        yield 'bundle default without any override' => ['@PentiminaxDataTables/modal/datatables/edit_modal.html.twig', new DefaultEditModalDataTable()];
    }

    #[Test]
    public function it_resolves_the_body_template_from_bundle_config(): void
    {
        $resolver = $this->createResolver();

        $template = $resolver->resolveBodyTemplate();

        $this->assertSame('@PentiminaxDataTables/modal/datatables/_form_body.html.twig', $template);
    }

    #[Test]
    public function it_resolves_columns_from_a_table_instance(): void
    {
        $columns = $this->createResolver()->resolveColumns(new ColumnsEditModalDataTable());

        $this->assertSame(['name'], array_map(static fn (ColumnInterface $column): string => $column->getName(), $columns));
    }

    private function createResolver(): EditModalTemplateResolver
    {
        return new EditModalTemplateResolver(
            '@PentiminaxDataTables/modal/datatables/edit_modal.html.twig',
            '@PentiminaxDataTables/modal/datatables/_form_body.html.twig',
            self::buildRuntime(),
        );
    }
}

#[AsDataTable(entityClass: \stdClass::class, editModalTemplate: 'attribute.html.twig')]
final class AttributeEditModalDataTable extends AbstractDataTable
{
    public function configureColumns(): iterable
    {
        return [];
    }
}

#[AsDataTable(entityClass: \stdClass::class, editModalTemplate: 'attribute.html.twig')]
final class FluentEditModalDataTable extends AbstractDataTable
{
    public function configureDataTable(DataTable $table): DataTable
    {
        return $table->editModalTemplate('fluent.html.twig');
    }

    public function configureColumns(): iterable
    {
        return [];
    }
}

#[AsDataTable(entityClass: \stdClass::class, editModalTemplate: 'attribute.html.twig')]
final class BlankFluentEditModalDataTable extends AbstractDataTable
{
    public function configureDataTable(DataTable $table): DataTable
    {
        return $table->editModalTemplate('')->data([]);
    }

    public function configureColumns(): iterable
    {
        return [];
    }
}

final class DefaultEditModalDataTable extends AbstractDataTable
{
    public function configureColumns(): iterable
    {
        return [];
    }
}

#[AsDataTable(entityClass: \stdClass::class)]
final class ColumnsEditModalDataTable extends AbstractDataTable
{
    public function configureColumns(): iterable
    {
        yield TextColumn::new('name', 'Name');
    }
}
