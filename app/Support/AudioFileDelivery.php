<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class AudioFileDelivery
{
    /**
     * @param  array<string, string>  $headers
     */
    public static function response(string $absolute, string $mime, array $headers = []): Response
    {
        $headers = [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=0, must-revalidate',
            'Accept-Ranges' => 'bytes',
            ...$headers,
        ];

        if (self::usesAccel()) {
            return response('', 200, [
                ...$headers,
                'X-Accel-Redirect' => self::handoffUri($absolute),
            ]);
        }

        $response = new BinaryFileResponse($absolute, 200, $headers);
        $response->setPrivate();

        return $response;
    }

    public static function usesAccel(): bool
    {
        return (bool) config('audio.x_accel');
    }

    public static function handoffUri(string $absolute): string
    {
        $root = rtrim((string) config('audio.handoff_root'), '/');
        $uri = '/'.trim((string) config('audio.handoff_uri'), '/');

        if ($root === '' || ! is_dir($root) && ! mkdir($root, 0755, true) && ! is_dir($root)) {
            abort(500, 'Audio handoff folder is not available.');
        }

        $extension = strtolower(pathinfo($absolute, PATHINFO_EXTENSION) ?: 'bin');
        $name = hash_hmac('sha256', $absolute.'|'.(string) filemtime($absolute).'|'.(string) filesize($absolute), (string) config('app.key')).'.'.$extension;
        $destination = $root.'/'.$name;

        if (! is_file($destination) || filesize($destination) !== filesize($absolute)) {
            if (! copy($absolute, $destination)) {
                abort(500, 'Audio file could not be prepared.');
            }
        }

        return $uri.'/'.$name;
    }
}
