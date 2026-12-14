<?php

namespace App\Tests\Twig;

use App\Twig\Extension\TypoExtension;
use PHPUnit\Framework\TestCase;

final class TypoExtensionTest extends TestCase
{
    public function testAttributesAreNotModified(): void
    {
        $output = (new TypoExtension())->typoHtml('<a href="https://example.com/?a=1">Lien : ici</a>');

        self::assertSame('<a href="https://example.com/?a=1">Lien&nbsp;: ici</a>', $output);
    }

    public function testCodeAndPreAreNotModified(): void
    {
        $output = (new TypoExtension())->typoHtml('<pre>a: b ?</pre><p><code>c: d ?</code> Question ?</p>');

        self::assertSame('<pre>a: b ?</pre><p><code>c: d ?</code> Question&nbsp;?</p>', $output);
    }

    public function testFrenchQuotes(): void
    {
        self::assertSame('<p>«&nbsp;citation&nbsp;»</p>', (new TypoExtension())->typoHtml('<p>« citation »</p>'));
    }

    public function testEmptyString(): void
    {
        self::assertSame('', (new TypoExtension())->typoHtml(''));
    }
}
