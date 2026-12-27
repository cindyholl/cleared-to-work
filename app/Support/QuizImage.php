<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class QuizImage
{
    public static function store(UploadedFile $file, string $folder, string $field = 'questions'): string
    {
        $extension = strtolower($file->getClientOriginalExtension() ?: 'jpg');

        if (! in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            throw ValidationException::withMessages([
                $field => 'Upload a JPG, PNG, or WebP photo.',
            ]);
        }

        $path = $file->storeAs($folder, 'question-'.uniqid('', true).'.'.$extension, 'local');

        if (! is_string($path) || $path === '') {
            throw ValidationException::withMessages([
                $field => 'The photo could not be saved.',
            ]);
        }

        return $path;
    }

    public static function copy(?string $source, string $target): ?string
    {
        if (! is_string($source) || $source === '' || ! Storage::disk('local')->exists($source)) {
            return null;
        }

        $contents = Storage::disk('local')->get($source);

        if (! is_string($contents) || $contents === '') {
            return null;
        }

        Storage::disk('local')->put($target, $contents);

        return $target;
    }

    /**
     * @param  array<int, mixed>  $previous
     * @param  list<string>  $kept
     */
    public static function forgetUnused(array $previous, array $kept): void
    {
        foreach ($previous as $path) {
            if (is_string($path) && $path !== '' && ! in_array($path, $kept, true)) {
                Storage::disk('local')->delete($path);
            }
        }
    }
}
