<?php

namespace App\Tests\Twig;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;

final class EditorialSanitizerTest extends KernelTestCase
{
    public function testLongContentIsNotTruncated(): void
    {
        self::bootKernel();
        $twig = self::getContainer()->get(Environment::class);
        $html = str_repeat('<p>Un paragraphe publié avec du texte en français.</p>', 2000)
            . '<p>Dernier paragraphe de l’article.</p>';

        $output = $twig->createTemplate("{{ html|sanitize_html('editorial')|typo_html }}")
            ->render(['html' => $html]);

        self::assertStringEndsWith('<p>Dernier paragraphe de l’article.</p>', $output);
    }

    public function testEditorialFormattingIsPreservedWithoutInlineStylesOrEmbeds(): void
    {
        self::bootKernel();
        $twig = self::getContainer()->get(Environment::class);
        $html = <<<'HTML'
            <p class="intro" style="color:red"><strong>Agenda</strong> <a href="/contact">Contact</a></p>
            <img src="/images/photo.webp" alt="Photo du club">
            <img src="https://example.com/photo.webp" alt="Photo externe">
            <table><tbody><tr><td>Résultats</td></tr></tbody></table>
            <iframe src="https://www.youtube.com/embed/example" title="Vidéo"></iframe>
            HTML;

        $output = $twig->createTemplate("{{ html|sanitize_html('editorial') }}")->render(['html' => $html]);

        self::assertStringContainsString('<strong>Agenda</strong> <a href="/contact">Contact</a>', $output);
        self::assertStringContainsString('src="/images/photo.webp"', $output);
        self::assertStringContainsString('src="https://example.com/photo.webp"', $output);
        self::assertStringContainsString('<table><tbody><tr><td>Résultats</td></tr></tbody></table>', $output);
        self::assertStringNotContainsString('style=', $output);
        self::assertStringNotContainsString('class=', $output);
        self::assertStringNotContainsString('<iframe', $output);
    }
}
