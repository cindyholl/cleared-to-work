<?php

namespace App\Support;

class Mp3Duration
{
    /**
     * @var array<int, array<int, int>>
     */
    private const BITRATES = [
        1 => [0, 32, 40, 48, 56, 64, 80, 96, 112, 128, 160, 192, 224, 256, 320],
        2 => [0, 8, 16, 24, 32, 40, 48, 56, 64, 80, 96, 112, 128, 144, 160],
    ];

    /**
     * @var array<int, array<int, int>>
     */
    private const SAMPLE_RATES = [
        3 => [44100, 48000, 32000],
        2 => [22050, 24000, 16000],
        0 => [11025, 12000, 8000],
    ];

    public static function milliseconds(string $path): ?int
    {
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            return null;
        }

        try {
            $header = fread($handle, 10);

            if (! is_string($header) || strlen($header) < 10) {
                return null;
            }

            $offset = 0;

            if (str_starts_with($header, 'ID3')) {
                $size = ((ord($header[6]) & 0x7F) << 21)
                    | ((ord($header[7]) & 0x7F) << 14)
                    | ((ord($header[8]) & 0x7F) << 7)
                    | (ord($header[9]) & 0x7F);
                $offset = 10 + $size;
            }

            if (fseek($handle, $offset) !== 0) {
                return null;
            }

            $frames = 0;
            $sampleRate = 0;
            $samplesPerFrame = 1152;
            $xingFrames = null;

            while (! feof($handle)) {
                $bytes = fread($handle, 4);

                if (! is_string($bytes) || strlen($bytes) < 4) {
                    break;
                }

                $parsed = self::frame($bytes);

                if ($parsed === null) {
                    if (fseek($handle, -3, SEEK_CUR) !== 0) {
                        break;
                    }

                    continue;
                }

                [$frameLength, $sampleRate, $samplesPerFrame, $version] = $parsed;
                $frames++;

                $rest = $frameLength - 4;

                if ($rest > 0) {
                    $body = fread($handle, $rest);

                    if (! is_string($body) || strlen($body) < $rest) {
                        break;
                    }

                    if ($frames === 1) {
                        $xingFrames = self::xingFrames($body, $version);
                    }
                }
            }

            if ($sampleRate <= 0) {
                return null;
            }

            $count = $xingFrames ?? $frames;

            if ($count <= 0) {
                return null;
            }

            return (int) round(($count * $samplesPerFrame / $sampleRate) * 1000);
        } finally {
            fclose($handle);
        }
    }

    /**
     * @return array{0: int, 1: int, 2: int, 3: int}|null
     */
    private static function frame(string $bytes): ?array
    {
        $b1 = ord($bytes[0]);
        $b2 = ord($bytes[1]);
        $b3 = ord($bytes[2]);

        if ($b1 !== 0xFF || ($b2 & 0xE0) !== 0xE0) {
            return null;
        }

        $versionBits = ($b2 >> 3) & 0x03;
        $layerBits = ($b2 >> 1) & 0x03;

        if ($versionBits === 1 || $layerBits !== 1) {
            return null;
        }

        $bitrateIndex = ($b3 >> 4) & 0x0F;
        $sampleIndex = ($b3 >> 2) & 0x03;
        $padding = ($b3 >> 1) & 0x01;

        if ($bitrateIndex === 0 || $bitrateIndex === 15 || $sampleIndex === 3) {
            return null;
        }

        $mpeg1 = $versionBits === 3;
        $bitrate = self::BITRATES[$mpeg1 ? 1 : 2][$bitrateIndex] * 1000;
        $sampleRate = self::SAMPLE_RATES[$versionBits][$sampleIndex] ?? 0;

        if ($bitrate <= 0 || $sampleRate <= 0) {
            return null;
        }

        $samples = $mpeg1 ? 1152 : 576;
        $length = (int) floor((($mpeg1 ? 144 : 72) * $bitrate) / $sampleRate) + $padding;

        if ($length < 4) {
            return null;
        }

        return [$length, $sampleRate, $samples, $versionBits];
    }

    private static function xingFrames(string $body, int $version): ?int
    {
        $offset = $version === 3 ? 32 : 17;
        $tag = substr($body, $offset, 4);

        if ($tag !== 'Xing' && $tag !== 'Info') {
            $offset = $version === 3 ? 17 : 9;
            $tag = substr($body, $offset, 4);
        }

        if ($tag !== 'Xing' && $tag !== 'Info') {
            return null;
        }

        $flags = unpack('N', substr($body, $offset + 4, 4));

        if (! is_array($flags) || (($flags[1] ?? 0) & 0x01) !== 0x01) {
            return null;
        }

        $frames = unpack('N', substr($body, $offset + 8, 4));

        if (! is_array($frames) || ($frames[1] ?? 0) <= 0) {
            return null;
        }

        return (int) $frames[1];
    }
}
