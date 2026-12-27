<?php

namespace App\Support;

class LessonBody
{
    public static function isHtml(?string $body): bool
    {
        if ($body === null || $body === '') {
            return false;
        }

        return preg_match('/<(p|br|strong|b|em|i|ul|ol|li|h1|h2|h3|h4|a|div|span|section|article|header|footer|main|table|blockquote|hr|img|style)\b/i', $body) === 1;
    }

    public static function editorHtml(?string $body): string
    {
        if ($body === null || trim($body) === '') {
            return '';
        }

        if (self::isHtml($body)) {
            return $body;
        }

        $escaped = htmlspecialchars($body, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $paragraphs = preg_split("/\n{2,}/", $escaped) ?: [$escaped];

        return collect($paragraphs)
            ->map(fn (string $paragraph) => '<p>'.nl2br($paragraph, false).'</p>')
            ->implode('');
    }
}
