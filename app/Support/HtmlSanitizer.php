<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

class HtmlSanitizer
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
        'h2',
        'h3',
        'a',
    ];

    /**
     * @var list<string>
     */
    private const RICH_TAGS = [
        'div',
        'span',
        'section',
        'article',
        'header',
        'footer',
        'h1',
        'h4',
        'table',
        'thead',
        'tbody',
        'tr',
        'th',
        'td',
        'blockquote',
        'hr',
        'img',
        'main',
    ];

    public static function clean(?string $html, bool $rich = false): ?string
    {
        if ($html === null) {
            return null;
        }

        $html = trim($html);

        if ($html === '') {
            return null;
        }

        if ($rich && preg_match('/<(html|head|body|style|title)\b/i', $html) === 1) {
            return self::cleanDocument($html);
        }

        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML(
            '<?xml encoding="UTF-8"><div id="terms-root">'.$html.'</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $document->getElementById('terms-root');

        if (! $root instanceof DOMElement) {
            return null;
        }

        self::sanitizeNode($root, $rich);

        $clean = '';
        foreach ($root->childNodes as $child) {
            $clean .= $document->saveHTML($child);
        }

        $clean = trim($clean);
        $text = trim(html_entity_decode(strip_tags($clean), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        return $text === '' ? null : $clean;
    }

    public static function hasContent(?string $html): bool
    {
        return self::clean($html) !== null;
    }

    private static function sanitizeNode(DOMNode $node, bool $rich): void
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

            $allowed = self::ALLOWED_TAGS;

            if ($rich) {
                $allowed = array_merge($allowed, self::RICH_TAGS);
            }

            if (! in_array($tag, $allowed, true)) {
                self::unwrap($child);

                continue;
            }

            self::sanitizeAttributes($child, $tag, $rich);
            self::sanitizeNode($child, $rich);
        }
    }

    private static function sanitizeAttributes(DOMElement $element, string $tag, bool $rich): void
    {
        $kept = [];

        if ($tag === 'a') {
            $href = trim($element->getAttribute('href'));
            if (preg_match('/^https?:\/\//i', $href) === 1) {
                $kept['href'] = $href;
                $kept['rel'] = 'noopener noreferrer';
                $kept['target'] = '_blank';
            } elseif ($rich && preg_match('/^tel:/i', $href) === 1) {
                $kept['href'] = $href;
            }
        }

        if ($rich) {
            foreach (['class', 'id', 'title', 'alt'] as $name) {
                $value = trim($element->getAttribute($name));

                if ($value !== '' && preg_match('/^[\w\s\-:.]+$/', $value) === 1) {
                    $kept[$name] = $value;
                }
            }

            $style = self::cleanCss($element->getAttribute('style'));

            if ($style !== '') {
                $kept['style'] = $style;
            }

            if ($tag === 'img') {
                $src = trim($element->getAttribute('src'));

                if (preg_match('/^https:\/\//i', $src) === 1) {
                    $kept['src'] = $src;
                }
            }
        }

        while ($element->attributes->length > 0) {
            $attribute = $element->attributes->item(0);

            if ($attribute === null) {
                break;
            }

            $element->removeAttribute($attribute->name);
        }

        foreach ($kept as $name => $value) {
            $element->setAttribute($name, $value);
        }

        if ($rich && $tag === 'img' && ! isset($kept['src'])) {
            $element->parentNode?->removeChild($element);
        }
    }

    public static function documentTitle(?string $html): ?string
    {
        if (! is_string($html) || trim($html) === '') {
            return null;
        }

        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $titleNode = $document->getElementsByTagName('title')->item(0);
        $heading = $document->getElementsByTagName('h1')->item(0);
        $title = $titleNode instanceof DOMElement && trim($titleNode->textContent) !== ''
            ? $titleNode->textContent
            : ($heading instanceof DOMElement ? $heading->textContent : '');
        $title = trim(preg_replace('/\s+/', ' ', html_entity_decode($title, ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
        $title = trim(preg_replace('/\s*\|\s*Cleared\s*To\s*Work\s*$/i', '', $title) ?? $title);

        if ($title === '') {
            return null;
        }

        return mb_substr($title, 0, 160);
    }

    public static function previewDocument(?string $html): ?string
    {
        if (! is_string($html) || ! str_contains(strtolower($html), '<style')) {
            return $html;
        }

        return '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head><body>'.$html.'</body></html>';
    }

    private static function cleanDocument(string $html): ?string
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $styles = [];
        $title = self::documentTitle($html);

        foreach ($document->getElementsByTagName('style') as $style) {
            $css = self::cleanCss($style->textContent);

            if ($css !== '') {
                $styles[] = $css;
            }
        }

        $body = $document->getElementsByTagName('body')->item(0);

        if (! $body instanceof DOMElement) {
            return null;
        }

        self::sanitizeNode($body, true);

        $content = '';

        foreach ($body->childNodes as $child) {
            $content .= $document->saveHTML($child);
        }

        $content = trim($content);
        $text = trim(html_entity_decode(strip_tags($content), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        if ($text === '') {
            return null;
        }

        $titleBlock = $title === null ? '' : '<title>'.htmlspecialchars($title, ENT_QUOTES | ENT_HTML5, 'UTF-8').'</title>';
        $styleBlock = $styles === [] ? '' : '<style>'.implode("\n", $styles).'</style>';

        return $titleBlock.$styleBlock.$content;
    }

    private static function cleanCss(string $css): string
    {
        $css = preg_replace('/\/\*.*?\*\//s', '', $css) ?? '';
        $css = preg_replace('/@import\b[^;]*;?/i', '', $css) ?? '';
        $css = preg_replace('/expression\s*\(/i', '', $css) ?? '';
        $css = preg_replace('/javascript\s*:/i', '', $css) ?? '';
        $css = preg_replace('/behavior\s*:/i', '', $css) ?? '';
        $css = preg_replace('/-moz-binding\s*:/i', '', $css) ?? '';
        $css = preg_replace_callback('/url\s*\(\s*([\'"]?)(.*?)\1\s*\)/i', function (array $match): string {
            $url = trim($match[2]);

            if (preg_match('/^https:\/\//i', $url) === 1) {
                return 'url('.$match[1].$url.$match[1].')';
            }

            return 'none';
        }, $css) ?? '';

        return trim($css);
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
