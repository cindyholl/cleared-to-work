<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

class TranscriptSanitizer
{
    /**
     * @var list<string>
     */
    private const ALLOWED_TAGS = [
        'p',
        'br',
        'strong',
        'b',
        'em',
        'i',
        'ul',
        'ol',
        'li',
        'h1',
        'h2',
        'h3',
        'div',
        'span',
    ];

    public static function looksLikeHtml(?string $value): bool
    {
        if ($value === null || $value === '') {
            return false;
        }

        return preg_match('/<(p|br|strong|b|em|i|ul|ol|li|h1|h2|h3|div|span|main|body|html)\b/i', $value) === 1;
    }

    public static function saved(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        if ($value === '') {
            return null;
        }

        if (! self::looksLikeHtml($value)) {
            return $value;
        }

        return self::clean($value);
    }

    public static function html(?string $value): ?string
    {
        if (! self::looksLikeHtml($value)) {
            return null;
        }

        return self::clean($value);
    }

    public static function hasText(?string $value): bool
    {
        if ($value === null) {
            return false;
        }

        $text = trim(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        return $text !== '';
    }

    public static function clean(?string $html): ?string
    {
        if ($html === null) {
            return null;
        }

        $html = trim($html);

        if ($html === '') {
            return null;
        }

        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML(
            '<?xml encoding="UTF-8"><div id="transcript-root">'.self::fragment($html).'</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $document->getElementById('transcript-root');

        if (! $root instanceof DOMElement) {
            return null;
        }

        self::sanitizeNode($root);
        self::renameHeadings($root);

        $clean = '';
        foreach ($root->childNodes as $child) {
            $clean .= $document->saveHTML($child);
        }

        $clean = trim($clean);

        return self::hasText($clean) ? $clean : null;
    }

    private static function fragment(string $html): string
    {
        if (preg_match('/<main\b[^>]*>(.*)<\/main>/is', $html, $match) === 1) {
            $html = $match[1];
        } elseif (preg_match('/<body\b[^>]*>(.*)<\/body>/is', $html, $match) === 1) {
            $html = $match[1];
        }

        $stripped = preg_replace('/<(script|style)\b[^>]*>.*?<\/\1>/is', '', $html);

        return is_string($stripped) ? $stripped : $html;
    }

    private static function sanitizeNode(DOMNode $node): void
    {
        $children = [];
        foreach ($node->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $child) {
            if (! $child instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($child->tagName);

            if (in_array($tag, ['script', 'style'], true)) {
                $child->parentNode?->removeChild($child);

                continue;
            }

            if (! in_array($tag, self::ALLOWED_TAGS, true) || ! self::keepsElement($child, $tag)) {
                self::unwrap($child);

                continue;
            }

            self::sanitizeAttributes($child, $tag);
            self::sanitizeNode($child);
        }
    }

    private static function keepsElement(DOMElement $element, string $tag): bool
    {
        $class = self::keptClass($element, $tag);

        if ($tag === 'div') {
            return $class === 'scene';
        }

        if ($tag === 'span') {
            return $class === 'sound';
        }

        return true;
    }

    private static function sanitizeAttributes(DOMElement $element, string $tag): void
    {
        $class = self::keptClass($element, $tag);

        while ($element->attributes->length > 0) {
            $attribute = $element->attributes->item(0);

            if ($attribute === null) {
                break;
            }

            $element->removeAttribute($attribute->name);
        }

        if ($class !== null) {
            $element->setAttribute('class', $class);
        }
    }

    private static function keptClass(DOMElement $element, string $tag): ?string
    {
        $classes = preg_split('/\s+/', trim($element->getAttribute('class'))) ?: [];

        if ($tag === 'div' && in_array('scene', $classes, true)) {
            return 'scene';
        }

        if (in_array($tag, ['span', 'p'], true) && in_array('sound', $classes, true)) {
            return 'sound';
        }

        if ($tag === 'p' && in_array('about', $classes, true)) {
            return 'about';
        }

        return null;
    }

    private static function renameHeadings(DOMElement $root): void
    {
        $headings = [];
        foreach ($root->getElementsByTagName('h1') as $heading) {
            $headings[] = $heading;
        }

        foreach ($headings as $heading) {
            $replacement = $heading->ownerDocument?->createElement('h2');

            if ($replacement === null) {
                continue;
            }

            while ($heading->firstChild !== null) {
                $replacement->appendChild($heading->firstChild);
            }

            $heading->parentNode?->replaceChild($replacement, $heading);
        }
    }

    private static function unwrap(DOMElement $element): void
    {
        $parent = $element->parentNode;

        if ($parent === null) {
            return;
        }

        while ($element->firstChild !== null) {
            $parent->insertBefore($element->firstChild, $element);
        }

        $parent->removeChild($element);
    }
}
