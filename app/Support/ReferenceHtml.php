<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

class ReferenceHtml
{
    /**
     * @var list<string>
     */
    private const ALLOWED_TAGS = [
        'div',
        'span',
        'section',
        'article',
        'header',
        'footer',
        'main',
        'nav',
        'aside',
        'p',
        'br',
        'strong',
        'b',
        'em',
        'i',
        'u',
        'small',
        'ul',
        'ol',
        'li',
        'h1',
        'h2',
        'h3',
        'h4',
        'h5',
        'h6',
        'a',
        'table',
        'thead',
        'tbody',
        'tfoot',
        'tr',
        'th',
        'td',
        'caption',
        'blockquote',
        'hr',
        'img',
        'figure',
        'figcaption',
        'dl',
        'dt',
        'dd',
        'pre',
        'code',
        'style',
    ];

    /**
     * @var list<string>
     */
    private const DROP_TAGS = [
        'script',
        'iframe',
        'frame',
        'frameset',
        'object',
        'embed',
        'form',
        'input',
        'button',
        'textarea',
        'select',
        'option',
        'link',
        'meta',
        'base',
        'svg',
        'math',
        'video',
        'audio',
        'source',
        'canvas',
        'noscript',
        'template',
    ];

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
            '<?xml encoding="UTF-8">'.$html,
            LIBXML_HTML_NODEFDTD,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $styles = [];

        foreach ($document->getElementsByTagName('style') as $style) {
            if ($style instanceof DOMElement) {
                $css = self::cleanCss($style->textContent);

                if ($css !== '') {
                    $styles[] = $css;
                }
            }
        }

        $body = $document->getElementsByTagName('body')->item(0);

        if (! $body instanceof DOMElement) {
            return null;
        }

        self::sanitizeNode($body);

        $content = '';

        foreach ($body->childNodes as $child) {
            $content .= $document->saveHTML($child);
        }

        $content = trim($content);
        $text = trim(html_entity_decode(strip_tags($content), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $hasImage = str_contains(strtolower($content), '<img');

        if ($text === '' && ! $hasImage) {
            return null;
        }

        $styleBlock = $styles === []
            ? ''
            : '<style>'.implode("\n", $styles).'</style>';

        return '<!DOCTYPE html><html><head><meta charset="utf-8">'.$styleBlock.'</head><body>'.$content.'</body></html>';
    }

    public static function preview(?string $html): string
    {
        $clean = self::clean($html);

        return $clean ?? '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body></body></html>';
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

            if (in_array($tag, self::DROP_TAGS, true) || $tag === 'style') {
                $child->parentNode?->removeChild($child);

                continue;
            }

            if (! in_array($tag, self::ALLOWED_TAGS, true)) {
                self::unwrap($child);

                continue;
            }

            self::sanitizeAttributes($child, $tag);
            self::sanitizeNode($child);
        }
    }

    private static function sanitizeAttributes(DOMElement $element, string $tag): void
    {
        $kept = [];

        foreach (['class', 'id', 'title', 'alt', 'width', 'height', 'colspan', 'rowspan'] as $name) {
            $value = trim($element->getAttribute($name));

            if ($value !== '' && preg_match('/^[\w\s\-:.%]+$/', $value) === 1) {
                $kept[$name] = $value;
            }
        }

        $style = self::cleanCss($element->getAttribute('style'));

        if ($style !== '') {
            $kept['style'] = $style;
        }

        if ($tag === 'a') {
            $href = self::safeHref($element->getAttribute('href'));

            if ($href !== null) {
                $kept['href'] = $href;
                $kept['rel'] = 'noopener noreferrer';
                $kept['target'] = '_blank';
            }
        }

        if ($tag === 'img') {
            $src = self::safeImage($element->getAttribute('src'));

            if ($src !== null) {
                $kept['src'] = $src;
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

        if ($tag === 'img' && ! isset($kept['src'])) {
            $element->parentNode?->removeChild($element);
        }
    }

    private static function safeHref(string $href): ?string
    {
        $href = trim($href);

        if (preg_match('/^(https:\/\/|tel:|mailto:)/i', $href) === 1) {
            return $href;
        }

        return null;
    }

    private static function safeImage(string $src): ?string
    {
        $src = trim($src);

        if (preg_match('/^https:\/\//i', $src) === 1) {
            return $src;
        }

        if (preg_match('/^data:image\/(png|jpeg|jpg|gif|webp);base64,[a-z0-9+\/=]+$/i', $src) === 1) {
            return $src;
        }

        return null;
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

            if (preg_match('/^(https:\/\/|data:image\/)/i', $url) === 1) {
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
