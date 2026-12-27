<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class LessonUpload
{
    public static function store(UploadedFile $file, string $folder, string $name, string $field, string $message): string
    {
        $path = $file->storeAs($folder, $name, 'local');

        if (! is_string($path) || $path === '') {
            throw ValidationException::withMessages([$field => $message]);
        }

        return $path;
    }

    /**
     * @return array{0: string, 1: int}
     */
    public static function replaceAudio(UploadedFile $file, string $folder, ?string $previous): array
    {
        $incoming = self::store($file, $folder, 'section-incoming.mp3', 'audio', 'The audio file could not be saved.');
        $duration = Mp3Duration::milliseconds(Storage::disk('local')->path($incoming));

        if ($duration === null || $duration < 500) {
            Storage::disk('local')->delete($incoming);

            throw ValidationException::withMessages(['audio' => 'Upload an MP3 file that can be played.']);
        }

        $contents = Storage::disk('local')->get($incoming);

        if (! is_string($contents) || $contents === '') {
            Storage::disk('local')->delete($incoming);

            throw ValidationException::withMessages(['audio' => 'The audio file could not be saved.']);
        }

        $path = $folder.'/section.mp3';
        Storage::disk('local')->put($path, $contents);
        Storage::disk('local')->delete($incoming);
        self::forgetPrevious($previous, $path);

        return [$path, $duration];
    }

    public static function forgetPrevious(?string $previous, string $kept): void
    {
        if (is_string($previous) && $previous !== '' && $previous !== $kept) {
            Storage::disk('local')->delete($previous);
        }
    }
}
