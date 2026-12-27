<?php

namespace App\Support;

class CaptionParser
{
    /**
     * @return list<array{start_ms: int, end_ms: int, speaker: string|null, content: string}>
     */
    public static function parse(string $contents): array
    {
        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents) ?? $contents;
        $contents = str_replace(["\r\n", "\r"], "\n", $contents);
        $blocks = preg_split("/\n{2,}/", trim($contents)) ?: [];
        $captions = [];

        foreach ($blocks as $block) {
            $lines = preg_split("/\n/", trim($block)) ?: [];

            if ($lines === [] || str_starts_with(strtoupper($lines[0]), 'WEBVTT') || str_starts_with(strtoupper($lines[0]), 'NOTE')) {
                continue;
            }

            if (isset($lines[0]) && preg_match('/^\d+$/', $lines[0]) === 1) {
                array_shift($lines);
            }

            $timing = array_shift($lines);

            if (! is_string($timing) || preg_match('/^\s*(\d{1,2}:)?\d{1,2}:\d{2}[.,]\d{3}\s+-->\s+(\d{1,2}:)?\d{1,2}:\d{2}[.,]\d{3}/', $timing) !== 1) {
                continue;
            }

            if (preg_match('/^\s*((?:\d{1,2}:)?\d{1,2}:\d{2}[.,]\d{3})\s+-->\s+((?:\d{1,2}:)?\d{1,2}:\d{2}[.,]\d{3})/', $timing, $match) !== 1) {
                continue;
            }

            $start = self::milliseconds($match[1]);
            $end = self::milliseconds($match[2]);
            $text = trim(html_entity_decode(strip_tags(implode("\n", $lines)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

            if ($text === '' || $end < $start) {
                continue;
            }

            [$speaker, $spoken] = self::splitSpeaker($text);

            $captions[] = [
                'start_ms' => $start,
                'end_ms' => $end,
                'speaker' => $speaker,
                'content' => $spoken,
            ];
        }

        return $captions;
    }

    /**
     * @return list<array{start_ms: int, end_ms: int, speaker: string|null, content: string}>
     */
    public static function fromDisk(?string $path): array
    {
        if (! is_string($path) || $path === '' || ! \Illuminate\Support\Facades\Storage::disk('local')->exists($path)) {
            return [];
        }

        $contents = \Illuminate\Support\Facades\Storage::disk('local')->get($path);

        return is_string($contents) ? self::parse($contents) : [];
    }

    /**
     * @return array{0: string|null, 1: string}
     */
    private static function splitSpeaker(string $text): array
    {
        $flat = trim(preg_replace('/\s+/', ' ', $text) ?? $text);

        if (str_starts_with($flat, '[') && str_ends_with($flat, ']')) {
            return [null, $text];
        }

        if (preg_match('/^([A-Za-z][A-Za-z0-9 .\'-]{0,40}):\s*(.+)$/s', $text, $match) !== 1) {
            return [null, $text];
        }

        $spoken = trim($match[2]);

        if ($spoken === '') {
            return [null, $text];
        }

        return [strtoupper($match[1]), $spoken];
    }

    private static function milliseconds(string $timestamp): int
    {
        $timestamp = str_replace(',', '.', $timestamp);
        $parts = explode(':', $timestamp);
        $seconds = (float) array_pop($parts);
        $minutes = (int) (array_pop($parts) ?? 0);
        $hours = (int) (array_pop($parts) ?? 0);

        return (int) round((($hours * 3600) + ($minutes * 60) + $seconds) * 1000);
    }
}
