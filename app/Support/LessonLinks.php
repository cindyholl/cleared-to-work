<?php

namespace App\Support;

class LessonLinks
{
    public static function videoProvider(?string $url): ?string
    {
        if (! is_string($url) || $url === '') {
            return null;
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $host = preg_replace('/^www\./', '', $host) ?? '';

        if (in_array($host, ['youtube.com', 'm.youtube.com', 'youtu.be'], true)) {
            return 'youtube';
        }

        if (in_array($host, ['vimeo.com', 'player.vimeo.com'], true)) {
            return 'vimeo';
        }

        return null;
    }
}
