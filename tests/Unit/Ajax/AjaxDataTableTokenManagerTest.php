<?php

declare(strict_types=1);

namespace Pentiminax\UX\DataTables\Tests\Unit\Ajax;

use Pentiminax\UX\DataTables\Ajax\AjaxDataTableTokenManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(AjaxDataTableTokenManager::class)]
final class AjaxDataTableTokenManagerTest extends TestCase
{
    #[Test]
    public function it_generates_deterministic_tokens_bound_to_the_table_class(): void
    {
        $manager = new AjaxDataTableTokenManager('test-secret');

        $token = $manager->generateHmacSignature('App\\DataTable\\UserDataTable');

        $this->assertSame($token, $manager->generateHmacSignature('App\\DataTable\\UserDataTable'));
        $this->assertNotSame($token, $manager->generateHmacSignature('App\\DataTable\\AdminDataTable'));
    }

    #[Test]
    public function it_never_exposes_the_table_class_inside_the_token(): void
    {
        $token = (new AjaxDataTableTokenManager('test-secret'))->generateHmacSignature('App\\DataTable\\UserDataTable');

        $this->assertStringNotContainsString('UserDataTable', $token);
        $this->assertStringNotContainsString('App', $token);
    }

    #[Test]
    public function it_rejects_an_empty_secret_when_generating_a_token(): void
    {
        $manager = new AjaxDataTableTokenManager('');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('A non-empty secret is required to generate DataTable Ajax tokens.');

        $manager->generateHmacSignature('App\\DataTable\\UserDataTable');
    }
}
