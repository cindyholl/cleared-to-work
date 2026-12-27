<?php

namespace App\Http\Controllers;

use App\Models\Lesson;
use App\Models\StarterAudioCue;
use App\Models\StarterAudioSection;
use App\Models\StarterLesson;
use App\Support\AudioFileDelivery;
use App\Support\CaptionParser;
use App\Support\LessonUpload;
use App\Support\StarterPathSync;
use App\Support\TranscriptSanitizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class StarterAudioController extends Controller
{
    public function storeSection(Request $request, StarterLesson $starterLesson): RedirectResponse
    {
        $this->authorizeLesson($starterLesson);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
        ]);

        $position = (int) StarterAudioSection::query()->where('starter_lesson_id', $starterLesson->id)->max('position') + 1;

        StarterAudioSection::query()->create([
            'starter_lesson_id' => $starterLesson->id,
            'position' => $position,
            'title' => $validated['title'],
            'phone_needed' => false,
        ]);

        $this->touch($starterLesson);

        return back();
    }

    public function destroySection(StarterLesson $starterLesson, StarterAudioSection $starterAudioSection): RedirectResponse
    {
        $this->authorizeSection($starterLesson, $starterAudioSection);

        if (StarterAudioSection::query()->where('starter_lesson_id', $starterLesson->id)->count() <= 1) {
            throw ValidationException::withMessages([
                'section' => 'An audio lesson needs at least one section.',
            ]);
        }

        foreach ([$starterAudioSection->audio_path, $starterAudioSection->cover_path, $starterAudioSection->captions_path, $starterAudioSection->background_path] as $path) {
            if (is_string($path) && $path !== '') {
                Storage::disk('local')->delete($path);
            }
        }

        $starterAudioSection->delete();

        StarterAudioSection::query()
            ->where('starter_lesson_id', $starterLesson->id)
            ->orderBy('position')
            ->get()
            ->each(function (StarterAudioSection $section, int $index): void {
                $section->update(['position' => $index + 1]);
            });

        $this->touch($starterLesson);

        return back();
    }

    public function updateSection(Request $request, StarterLesson $starterLesson, StarterAudioSection $starterAudioSection): RedirectResponse
    {
        $this->authorizeSection($starterLesson, $starterAudioSection);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'transcript' => ['nullable', 'string', 'max:50000'],
            'phone_needed' => ['sometimes', 'boolean'],
        ]);

        $starterAudioSection->update([
            'title' => $validated['title'],
            'transcript' => TranscriptSanitizer::saved($validated['transcript'] ?? null),
            'phone_needed' => $request->boolean('phone_needed'),
        ]);

        $this->touch($starterLesson);

        return back();
    }

    public function upload(Request $request, StarterLesson $starterLesson, StarterAudioSection $starterAudioSection): RedirectResponse
    {
        $this->authorizeSection($starterLesson, $starterAudioSection);

        $request->validate([
            'audio' => ['nullable', 'file', 'max:40960', 'extensions:mp3'],
            'cover' => ['nullable', 'file', 'max:5120', 'extensions:jpg,jpeg,png,webp'],
            'captions' => ['nullable', 'file', 'max:1024', 'extensions:vtt,srt'],
        ]);

        $folder = 'starter-audio/'.$starterLesson->id.'/'.$starterAudioSection->id;

        if ($request->hasFile('audio')) {
            $file = $request->file('audio');

            if (! $file instanceof UploadedFile) {
                throw ValidationException::withMessages(['audio' => 'The audio file could not be saved.']);
            }

            [$path, $duration] = LessonUpload::replaceAudio($file, $folder, $starterAudioSection->audio_path);

            $starterAudioSection->update([
                'audio_path' => $path,
                'audio_original_name' => $file->getClientOriginalName(),
                'duration_ms' => $duration,
            ]);
        }

        if ($request->hasFile('cover')) {
            $file = $request->file('cover');

            if (! $file instanceof UploadedFile) {
                throw ValidationException::withMessages(['cover' => 'The cover image could not be saved.']);
            }

            $extension = $file->getClientOriginalExtension() ?: 'jpg';
            $path = LessonUpload::store($file, $folder, 'cover.'.$extension, 'cover', 'The cover image could not be saved.');
            LessonUpload::forgetPrevious($starterAudioSection->cover_path, $path);

            $starterAudioSection->update(['cover_path' => $path]);
        }

        if ($request->hasFile('captions')) {
            $file = $request->file('captions');

            if (! $file instanceof UploadedFile) {
                throw ValidationException::withMessages(['captions' => 'The caption file could not be saved.']);
            }

            $contents = $file->get();

            if (! is_string($contents) || CaptionParser::parse($contents) === []) {
                throw ValidationException::withMessages(['captions' => 'Upload a caption file with timed lines.']);
            }

            $extension = strtolower($file->getClientOriginalExtension() ?: 'vtt');
            $path = $file->storeAs($folder, 'captions.'.$extension, 'local');

            if (! is_string($path) || $path === '') {
                throw ValidationException::withMessages(['captions' => 'The caption file could not be saved.']);
            }

            if (is_string($starterAudioSection->captions_path) && $starterAudioSection->captions_path !== $path) {
                Storage::disk('local')->delete($starterAudioSection->captions_path);
            }

            $starterAudioSection->update([
                'captions_path' => $path,
                'captions_original_name' => $file->getClientOriginalName(),
            ]);
        }

        $this->touch($starterLesson);

        return back();
    }

    public function saveCues(Request $request, StarterLesson $starterLesson, StarterAudioSection $starterAudioSection): RedirectResponse
    {
        $this->authorizeSection($starterLesson, $starterAudioSection);

        $validated = $request->validate([
            'cues' => ['required', 'array', 'max:200'],
            'cues.*.start_ms' => ['required', 'integer', 'min:0'],
            'cues.*.end_ms' => ['required', 'integer', 'min:0'],
            'cues.*.type' => ['required', Rule::in([StarterAudioCue::TYPE_WORDS, StarterAudioCue::TYPE_IMAGE, StarterAudioCue::TYPE_CAPTION])],
            'cues.*.content' => ['nullable', 'string', 'max:500'],
        ]);

        StarterAudioCue::query()->where('starter_audio_section_id', $starterAudioSection->id)->delete();

        foreach (array_values($validated['cues']) as $index => $cue) {
            if ((int) $cue['end_ms'] < (int) $cue['start_ms']) {
                throw ValidationException::withMessages(['cues' => 'Each cue needs an end time after its start time.']);
            }

            StarterAudioCue::query()->create([
                'starter_audio_section_id' => $starterAudioSection->id,
                'start_ms' => $cue['start_ms'],
                'end_ms' => $cue['end_ms'],
                'type' => $cue['type'],
                'content' => $cue['content'] ?? null,
                'position' => $index + 1,
            ]);
        }

        $this->touch($starterLesson);

        return back();
    }

    public function file(StarterLesson $starterLesson, StarterAudioSection $starterAudioSection, string $kind): Response
    {
        $this->authorizeSection($starterLesson, $starterAudioSection);
        abort_unless(in_array($kind, ['audio', 'cover', 'background'], true), 404);

        $path = match ($kind) {
            'audio' => $starterAudioSection->audio_path,
            'cover' => $starterAudioSection->cover_path,
            default => $starterAudioSection->background_path,
        };

        abort_unless(is_string($path) && $path !== '' && Storage::disk('local')->exists($path), 404);

        $mime = match ($kind) {
            'audio' => 'audio/mpeg',
            'background' => str_ends_with($path, '.webm') ? 'video/webm' : 'video/mp4',
            default => match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
                'png' => 'image/png',
                'webp' => 'image/webp',
                default => 'image/jpeg',
            },
        };

        return AudioFileDelivery::response(Storage::disk('local')->path($path), $mime);
    }

    private function authorizeLesson(StarterLesson $lesson): void
    {
        abort_unless($lesson->type === Lesson::TYPE_AUDIO, 404);
    }

    private function authorizeSection(StarterLesson $lesson, StarterAudioSection $section): void
    {
        $this->authorizeLesson($lesson);
        abort_unless($section->starter_lesson_id === $lesson->id, 404);
    }

    private function touch(StarterLesson $lesson): void
    {
        $lesson->bumpContentVersion();
        StarterPathSync::pushIfPublished();
    }
}
