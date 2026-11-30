<?php

declare(strict_types=1);

namespace Pentiminax\UX\DataTables\Tests\Unit\Form;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;

/**
 * @internal
 */
#[CoversNothing]
final class EditModalTemplatesTest extends TestCase
{
    #[Test]
    #[TestWith(['datatables'])]
    #[TestWith(['bs5'])]
    public function it_names_the_dialog_from_its_title_and_translates_the_chrome_texts(string $flavor): void
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(
            static fn (string $id, array $parameters = [], ?string $domain = null): string => 'DataTables' === $domain ? '['.$id.']' : $id
        );

        $twig = new Environment(new ChainLoader([
            new ArrayLoader(['body' => '']),
            new FilesystemLoader(\dirname(__DIR__, 3).'/templates/modal/'.$flavor),
        ]));
        $twig->addExtension(new TranslationExtension($translator));

        $html = $twig->render('edit_modal.html.twig', [
            'title'         => 'Edit',
            'entity_label'  => null,
            'entity'        => null,
            'form'          => null,
            'body_template' => 'body',
        ]);

        $this->assertSame(1, preg_match('/aria-labelledby="([^"]+)"/', $html, $labelledBy));
        $this->assertStringContainsString('id="'.$labelledBy[1].'"', $html);
        $this->assertStringContainsString('aria-label="[edit_modal.close]"', $html);
        $this->assertStringContainsString('>[edit_modal.cancel]<', $html);
        $this->assertStringContainsString('data-ux-datatables-saving="[edit_modal.saving]"', $html);
        $this->assertStringContainsString('>[edit_modal.save]<', $html);
    }
}
