<?php

namespace App\Support;

use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use ZipArchive;

class ScormPackage
{
    public const MAX_KILOBYTES = 256000;

    private const MAX_FILES = 8000;

    private const MAX_UNCOMPRESSED_BYTES = 536870912;

    /**
     * @var list<string>
     */
    private const BLOCKED_EXTENSIONS = [
        'php',
        'phtml',
        'phar',
        'php3',
        'php4',
        'php5',
        'php7',
        'php8',
        'phps',
        'htaccess',
        'htpasswd',
        'shtml',
        'cgi',
        'exe',
        'sh',
        'bat',
        'cmd',
    ];

    /**
     * @return array{version: string, launch_path: string}
     */
    public static function inspect(string $zipPath): array
    {
        $zip = self::open($zipPath);

        try {
            $manifestName = self::manifestName($zip);
            $manifest = $zip->getFromName($manifestName);

            if (! is_string($manifest) || $manifest === '') {
                throw ValidationException::withMessages([
                    'package' => 'The SCORM package is missing imsmanifest.xml.',
                ]);
            }

            $parsed = self::parseManifest($manifest);
            $prefix = self::manifestPrefix($manifestName);
            $launchPath = self::joinPath($prefix, $parsed['launch_href']);

            if ($zip->locateName($launchPath) === false && $zip->locateName(str_replace('/', '\\', $launchPath)) === false) {
                throw ValidationException::withMessages([
                    'package' => 'The SCORM package launch file could not be found.',
                ]);
            }

            self::assertSafeArchive($zip);

            return [
                'version' => $parsed['version'],
                'launch_path' => $launchPath,
            ];
        } finally {
            $zip->close();
        }
    }

    public static function extract(string $zipPath, int $companyId, int $lessonId): string
    {
        return self::extractTo($zipPath, 'scorm/'.$companyId.'/'.$lessonId);
    }

    public static function extractTo(string $zipPath, string $diskPath): string
    {
        $zip = self::open($zipPath);
        $destination = Storage::disk('local')->path($diskPath);

        File::deleteDirectory($destination);
        File::ensureDirectoryExists($destination);

        try {
            self::assertSafeArchive($zip);

            for ($index = 0; $index < $zip->numFiles; $index++) {
                $name = $zip->getNameIndex($index);

                if (! is_string($name) || $name === '') {
                    continue;
                }

                $relative = self::normalizeEntryName($name);

                if ($relative === null || str_ends_with($relative, '/') || self::isIgnored($relative)) {
                    continue;
                }

                $target = $destination.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
                File::ensureDirectoryExists(dirname($target));

                $contents = $zip->getFromIndex($index);

                if (! is_string($contents)) {
                    throw ValidationException::withMessages([
                        'package' => 'The SCORM package could not be unpacked.',
                    ]);
                }

                File::put($target, $contents);
            }
        } catch (\Throwable $exception) {
            File::deleteDirectory($destination);
            $zip->close();

            throw $exception;
        }

        $zip->close();

        return $diskPath;
    }

    public static function filePath(string $diskPath, string $relativePath): ?string
    {
        $relative = self::normalizeEntryName($relativePath);

        if ($relative === null || $relative === '' || str_ends_with($relative, '/')) {
            return null;
        }

        if (self::isBlocked($relative)) {
            return null;
        }

        $root = Storage::disk('local')->path($diskPath);
        $full = $root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
        $realRoot = realpath($root);
        $realFile = realpath($full);

        if ($realRoot === false || $realFile === false || ! is_file($realFile)) {
            return null;
        }

        if (! str_starts_with($realFile, $realRoot.DIRECTORY_SEPARATOR) && $realFile !== $realRoot) {
            return null;
        }

        return $realFile;
    }

    public static function mimeType(string $path): string
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return match ($extension) {
            'html', 'htm' => 'text/html; charset=UTF-8',
            'js', 'mjs' => 'text/javascript; charset=UTF-8',
            'css' => 'text/css; charset=UTF-8',
            'json' => 'application/json; charset=UTF-8',
            'xml' => 'application/xml; charset=UTF-8',
            'svg' => 'image/svg+xml',
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'ico' => 'image/x-icon',
            'woff' => 'font/woff',
            'woff2' => 'font/woff2',
            'ttf' => 'font/ttf',
            'otf' => 'font/otf',
            'eot' => 'application/vnd.ms-fontobject',
            'mp3' => 'audio/mpeg',
            'mp4' => 'video/mp4',
            'webm' => 'video/webm',
            'ogg' => 'audio/ogg',
            'wav' => 'audio/wav',
            'pdf' => 'application/pdf',
            'txt' => 'text/plain; charset=UTF-8',
            'vtt' => 'text/vtt; charset=UTF-8',
            'wasm' => 'application/wasm',
            'map' => 'application/json; charset=UTF-8',
            default => 'application/octet-stream',
        };
    }

    public static function isFinished(?string $status): bool
    {
        if ($status === null) {
            return false;
        }

        return in_array(strtolower($status), ['completed', 'passed', 'complete'], true);
    }

    private static function open(string $zipPath): ZipArchive
    {
        $zip = new ZipArchive;
        $opened = $zip->open($zipPath);

        if ($opened !== true) {
            throw ValidationException::withMessages([
                'package' => 'Upload a SCORM zip package.',
            ]);
        }

        return $zip;
    }

    private static function manifestName(ZipArchive $zip): string
    {
        $candidates = [];

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = $zip->getNameIndex($index);

            if (! is_string($name)) {
                continue;
            }

            $relative = self::normalizeEntryName($name);

            if ($relative === null) {
                continue;
            }

            if (strtolower(basename($relative)) === 'imsmanifest.xml') {
                $candidates[] = $relative;
            }
        }

        usort($candidates, fn (string $left, string $right) => substr_count($left, '/') <=> substr_count($right, '/'));

        if ($candidates === []) {
            throw ValidationException::withMessages([
                'package' => 'The SCORM package is missing imsmanifest.xml.',
            ]);
        }

        return $candidates[0];
    }

    /**
     * @return array{version: string, launch_href: string}
     */
    private static function parseManifest(string $manifest): array
    {
        $manifest = preg_replace('/^\xEF\xBB\xBF/', '', $manifest) ?? $manifest;
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadXML($manifest);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $loaded) {
            throw ValidationException::withMessages([
                'package' => 'The SCORM manifest could not be read.',
            ]);
        }

        $xpath = new DOMXPath($document);
        $schema = strtolower(trim((string) $xpath->evaluate('string(//*[local-name()="schemaversion"])')));
        $version = str_contains($schema, '2004') || str_contains($schema, 'cam 1.3') ? '2004' : '1.2';

        $defaultOrg = trim((string) $xpath->evaluate('string(//*[local-name()="organizations"]/@default)'));
        $itemQuery = $defaultOrg !== ''
            ? '//*[local-name()="organization"][@identifier="'.$defaultOrg.'"]//*[local-name()="item"][@identifierref]'
            : '//*[local-name()="organization"]//*[local-name()="item"][@identifierref]';
        $identifier = trim((string) $xpath->evaluate('string(('.$itemQuery.')[1]/@identifierref)'));

        if ($identifier === '') {
            $identifier = trim((string) $xpath->evaluate('string((//*[local-name()="item"][@identifierref])[1]/@identifierref)'));
        }

        $href = '';

        if ($identifier !== '') {
            $href = trim((string) $xpath->evaluate('string(//*[local-name()="resource"][@identifier="'.$identifier.'"]/@href)'));
        }

        if ($href === '') {
            $href = trim((string) $xpath->evaluate('string((//*[local-name()="resource"][@href])[1]/@href)'));
        }

        $href = explode('?', str_replace('\\', '/', $href), 2)[0];
        $href = ltrim($href, '/');

        if ($href === '' || self::normalizeEntryName($href) === null) {
            throw ValidationException::withMessages([
                'package' => 'The SCORM package does not name a launch file.',
            ]);
        }

        return [
            'version' => $version,
            'launch_href' => $href,
        ];
    }

    private static function manifestPrefix(string $manifestName): string
    {
        $directory = str_replace('\\', '/', dirname($manifestName));

        return $directory === '.' ? '' : $directory;
    }

    private static function joinPath(string $prefix, string $path): string
    {
        return $prefix === '' ? $path : $prefix.'/'.$path;
    }

    private static function assertSafeArchive(ZipArchive $zip): void
    {
        if ($zip->numFiles > self::MAX_FILES) {
            throw ValidationException::withMessages([
                'package' => 'The SCORM package has too many files.',
            ]);
        }

        $uncompressed = 0;

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = $zip->getNameIndex($index);
            $stat = $zip->statIndex($index);

            if (! is_string($name) || $name === '') {
                continue;
            }

            $relative = self::normalizeEntryName($name);

            if ($relative === null) {
                throw ValidationException::withMessages([
                    'package' => 'The SCORM package contains an unsafe file path.',
                ]);
            }

            if (self::isBlocked($relative)) {
                throw ValidationException::withMessages([
                    'package' => 'The SCORM package contains a file type that cannot be used.',
                ]);
            }

            if (is_array($stat)) {
                $uncompressed += $stat['size'];
            }

            if ($uncompressed > self::MAX_UNCOMPRESSED_BYTES) {
                throw ValidationException::withMessages([
                    'package' => 'The SCORM package is too large after unpacking.',
                ]);
            }
        }
    }

    private static function normalizeEntryName(string $name): ?string
    {
        $normalized = str_replace('\\', '/', $name);
        $normalized = ltrim($normalized, '/');

        if ($normalized === '' || str_contains($normalized, "\0")) {
            return null;
        }

        if (preg_match('#^[a-zA-Z]:/#', $normalized) === 1) {
            return null;
        }

        $parts = [];

        foreach (explode('/', $normalized) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }

            if ($part === '..') {
                return null;
            }

            $parts[] = $part;
        }

        if ($parts === []) {
            return null;
        }

        return implode('/', $parts).(str_ends_with($normalized, '/') ? '/' : '');
    }

    private static function isIgnored(string $relative): bool
    {
        return str_starts_with($relative, '__MACOSX/')
            || strtolower(basename($relative)) === '.ds_store';
    }

    private static function isBlocked(string $relative): bool
    {
        $extension = strtolower(pathinfo($relative, PATHINFO_EXTENSION));

        return in_array($extension, self::BLOCKED_EXTENSIONS, true)
            || strtolower(basename($relative)) === '.htaccess';
    }
}
