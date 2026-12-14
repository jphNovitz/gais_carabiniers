<?php

namespace App\Twig\Extension;

use Masterminds\HTML5;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

class TypoExtension extends AbstractExtension
{
    public function getFilters(): array
    {
        return [
            new TwigFilter('typo', [$this, 'typo']),
            new TwigFilter('typo_html', [$this, 'typoHtml'], ['is_safe' => ['html']]),
            new TwigFilter('plain_text', [$this, 'plainText']),
            new TwigFilter('tel_href', static fn (?string $number): string => preg_replace('/[^0-9+]/', '', $number ?? '')),
        ];
    }

    public function plainText(?string $html): string
    {
        $withSpaces = preg_replace('~<br\b[^>]*>|</(?:p|div|li|h[1-6]|tr|td|th)\s*>~i', ' ', $html ?? '');
        $text = html_entity_decode(strip_tags($withSpaces), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/[\s\p{Z}]+/u', ' ', $text));
    }

    public function typo(?string $text): string
    {
        if (null === $text || '' === $text) {
            return '';
        }

        // Espace fine insécable avant ? ! ; et après «
        $text = preg_replace('/[ \x{00A0}]*([?!;])/u', "\u{00A0}$1", $text);
        $text = preg_replace('/«[ \x{00A0}]*/u', "«\u{00A0}", $text);

        // Espace insécable (large) avant les deux-points et avant »
        $text = preg_replace('/[ \x{00A0}]*([:»])/u', "\u{00A0}$1", $text);

        return $text;
    }

    /**
     * Apply French spacing to visible text in an already sanitized HTML fragment.
     */
    public function typoHtml(string $html): string
    {
        $parser = new HTML5(['disable_html_ns' => true]);
        $fragment = $parser->loadHTMLFragment($html);
        $xpath = new \DOMXPath($fragment->ownerDocument);

        foreach ($xpath->query('.//text()[not(ancestor::pre or ancestor::code)]', $fragment) as $text) {
            $text->nodeValue = $this->typo($text->nodeValue);
        }

        return $parser->saveHTML($fragment);
    }
}
