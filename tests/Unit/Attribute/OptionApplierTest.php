<?php

declare(strict_types=1);

namespace Pentiminax\UX\DataTables\Tests\Unit\Attribute;

use Pentiminax\UX\DataTables\Attribute\OptionApplier;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(OptionApplier::class)]
final class OptionApplierTest extends TestCase
{
    #[Test]
    public function it_applies_an_option_through_its_bare_fluent_method(): void
    {
        $target = new ApplierTarget();

        (new OptionApplier())->apply($target, ['label' => 'Status']);

        $this->assertSame('Status', $target->label);
    }

    #[Test]
    public function an_alias_wins_over_both_conventions(): void
    {
        $target  = new ApplierTarget();
        $applier = new OptionApplier([
            'title' => static function (ApplierTarget $target, string $value): void {
                $target->title = 'aliased:'.$value;
            },
        ]);

        $applier->apply($target, ['title' => 'Name']);

        $this->assertSame('aliased:Name', $target->title);
    }

    #[Test]
    public function it_rejects_an_option_no_convention_resolves(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Option "unknown" is not supported by');

        (new OptionApplier())->apply(new ApplierTarget(), ['unknown' => true]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideUnsafeOptions(): iterable
    {
        yield 'constructor-like name' => ['new'];
        yield 'getter' => ['getSecret'];
        yield 'predicate' => ['isSecret'];
        yield 'protected method' => ['hidden'];
        yield 'static method' => ['make'];
    }

    #[Test]
    #[DataProvider('provideUnsafeOptions')]
    public function it_only_calls_public_instance_methods_that_are_not_accessors(string $option): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('is not supported by');

        (new OptionApplier())->apply(new ApplierTarget(), [$option => true]);
    }
}

final class ApplierTarget
{
    public function new(mixed $value): void
    {
    }

    public function getSecret(mixed $value): void
    {
    }

    public function isSecret(mixed $value): void
    {
    }

    protected function hidden(mixed $value): void
    {
    }

    public static function make(mixed $value): void
    {
    }

    public ?string $title = null;

    public ?string $label = null;

    public function label(string $label): static
    {
        $this->label = $label;

        return $this;
    }
}
