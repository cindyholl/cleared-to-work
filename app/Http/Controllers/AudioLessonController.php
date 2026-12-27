<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\AudioCue;
use App\Models\AudioSection;
use App\Models\AudioSectionProgress;
use App\Models\Company;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Support\AudioFileDelivery;
use App\Support\AudioProgress;
use App\Support\CaptionParser;
use App\Support\LessonAssignments;
use App\Support\LessonSequence;
use App\Support\LessonUpload;
use App\Support\StarterAccess;
use App\Support\TranscriptSanitizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class AudioLessonController extends Controller
{
    public function storeSection(Request $request, Company $company, Lesson $lesson): RedirectResponse
    {
        $this->authorizeEditor($request, $company, $lesson);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
        ]);

        $position = (int) AudioSection::query()->where('lesson_id', $lesson->id)->max('position') + 1;

        AudioSection::query()->create([
            'company_id' => $company->id,
            'lesson_id' => $lesson->id,
            'position' => $position,
            'title' => $validated['title'],
            'phone_needed' => false,
        ]);

        $lesson->bumpContentVersion();

        return back();
    }

    public function destroySection(Request $request, Company $company, Lesson $lesson, AudioSection $section): RedirectResponse
    {
        $this->authorizeEditor($request, $company, $lesson, $section);

        if (AudioSection::query()->where('lesson_id', $lesson->id)->count() <= 1) {
            throw ValidationException::withMessages([
                'section' => 'An audio lesson needs at least one section.',
            ]);
        }

        foreach ([$section->audio_path, $section->cover_path, $section->captions_path, $section->background_path] as $path) {
            if (is_string($path) && $path !== '') {
                Storage::disk('local')->delete($path);
            }
        }

        $section->delete();

        AudioSection::query()
            ->where('lesson_id', $lesson->id)
            ->orderBy('position')
            ->get()
            ->each(function (AudioSection $remaining, int $index): void {
                $remaining->update(['position' => $index + 1]);
            });

        $lesson->bumpContentVersion();

        return back();
    }

    public function updateSection(Request $request, Company $company, Lesson $lesson, AudioSection $section): RedirectResponse
    {
        $this->authorizeEditor($request, $company, $lesson, $section);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'transcript' => ['nullable', 'string', 'max:50000'],
            'phone_needed' => ['sometimes', 'boolean'],
        ]);

        $section->update([
            'title' => $validated['title'],
            'transcript' => TranscriptSanitizer::saved($validated['transcript'] ?? null),
            'phone_needed' => $request->boolean('phone_needed'),
        ]);

        $lesson->bumpContentVersion();

        return back();
    }

    public function upload(Request $request, Company $company, Lesson $lesson, AudioSection $section): RedirectResponse
    {
        $this->authorizeEditor($request, $company, $lesson, $section);

        $request->validate([
            'audio' => ['nullable', 'file', 'max:40960', 'extensions:mp3'],
            'cover' => ['nullable', 'file', 'max:5120', 'extensions:jpg,jpeg,png,webp'],
            'captions' => ['nullable', 'file', 'max:1024', 'extensions:vtt,srt'],
        ]);

        $folder = 'audio/'.$company->id.'/'.$lesson->id.'/'.$section->id;

        if ($request->hasFile('audio')) {
            $file = $request->file('audio');

            if (! $file instanceof UploadedFile) {
                throw ValidationException::withMessages(['audio' => 'The audio file could not be saved.']);
            }

            [$path, $duration] = LessonUpload::replaceAudio($file, $folder, $section->audio_path);

            $section->update([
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
            LessonUpload::forgetPrevious($section->cover_path, $path);

            $section->update(['cover_path' => $path]);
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

            if (is_string($section->captions_path) && $section->captions_path !== $path) {
                Storage::disk('local')->delete($section->captions_path);
            }

            $section->update([
                'captions_path' => $path,
                'captions_original_name' => $file->getClientOriginalName(),
            ]);
        }

        $lesson->bumpContentVersion();

        return back();
    }

    public function saveCues(Request $request, Company $company, Lesson $lesson, AudioSection $section): RedirectResponse
    {
        $this->authorizeEditor($request, $company, $lesson, $section);

        $validated = $request->validate([
            'cues' => ['required', 'array', 'max:200'],
            'cues.*.start_ms' => ['required', 'integer', 'min:0'],
            'cues.*.end_ms' => ['required', 'integer', 'min:0'],
            'cues.*.type' => ['required', Rule::in([AudioCue::TYPE_WORDS, AudioCue::TYPE_IMAGE, AudioCue::TYPE_CAPTION])],
            'cues.*.content' => ['nullable', 'string', 'max:500'],
        ]);

        AudioCue::query()->where('audio_section_id', $section->id)->delete();

        foreach (array_values($validated['cues']) as $index => $cue) {
            if ((int) $cue['end_ms'] < (int) $cue['start_ms']) {
                throw ValidationException::withMessages(['cues' => 'Each cue needs an end time after its start time.']);
            }

            AudioCue::query()->create([
                'company_id' => $company->id,
                'audio_section_id' => $section->id,
                'start_ms' => $cue['start_ms'],
                'end_ms' => $cue['end_ms'],
                'type' => $cue['type'],
                'content' => $cue['content'] ?? null,
                'position' => $index + 1,
            ]);
        }

        $lesson->bumpContentVersion();

        return back();
    }

    public function file(Request $request, Company $company, Lesson $lesson, AudioSection $section, string $kind): Response
    {
        abort_unless($lesson->company_id === $company->id, 404);
        abort_unless($section->lesson_id === $lesson->id && $section->company_id === $company->id, 404);
        abort_unless($lesson->type === Lesson::TYPE_AUDIO, 404);
        abort_unless($this->canView($request, $company, $lesson), 404);
        abort_unless(! StarterAccess::blocksLesson($company, $lesson), 404);
        LessonSequence::abortIfBlocked($request, $company, $lesson);
        abort_unless(in_array($kind, ['audio', 'cover', 'background'], true), 404);

        $path = match ($kind) {
            'audio' => $section->audio_path,
            'cover' => $section->cover_path,
            default => $section->background_path,
        };

        abort_unless(is_string($path) && $path !== '' && Storage::disk('local')->exists($path), 404);

        $absolute = Storage::disk('local')->path($path);
        $mime = match ($kind) {
            'audio' => 'audio/mpeg',
            'background' => str_ends_with($path, '.webm') ? 'video/webm' : 'video/mp4',
            default => $this->imageMime($path),
        };

        $headers = [];

        if ($request->boolean('download') && $kind === 'audio') {
            $headers['Content-Disposition'] = 'attachment; filename="section-'.$section->id.'.mp3"';
        }

        return AudioFileDelivery::response($absolute, $mime, $headers);
    }

    public function sync(Request $request, Company $company, Lesson $lesson): JsonResponse
    {
        [$assignment, $section] = $this->progressTarget($request, $company, $lesson);

        $validated = $request->validate([
            'position_ms' => ['required', 'integer', 'min:0'],
            'ranges' => ['present', 'array', 'max:100'],
            'ranges.*' => ['array', 'size:2'],
            'ranges.*.0' => ['integer', 'min:0'],
            'ranges.*.1' => ['integer', 'min:0'],
        ]);

        $ranges = [];

        foreach ($validated['ranges'] as $range) {
            $ranges[] = [(int) $range[0], (int) $range[1]];
        }

        abort_if(StarterAccess::blocksLesson($company, $lesson), 404);

        $position = StarterAccess::clampPosition($company, $lesson, $section, (int) $validated['position_ms']);
        $ranges = array_map(
            fn (array $range): array => [
                StarterAccess::clampPosition($company, $lesson, $section, $range[0]),
                StarterAccess::clampPosition($company, $lesson, $section, $range[1]),
            ],
            $ranges,
        );

        $progress = AudioProgress::sync($assignment, $lesson, $section, $position, $ranges);

        return response()->json($this->progressPayload($assignment, $lesson, $progress));
    }

    public function transcript(Request $request, Company $company, Lesson $lesson): JsonResponse
    {
        [$assignment, $section] = $this->progressTarget($request, $company, $lesson);
        abort_if(StarterAccess::blocksCompletion($company, $lesson), 404);
        abort_if(! TranscriptSanitizer::hasText($section->transcript), 422, 'This section has no written text yet.');
        $progress = AudioProgress::confirmTranscript($assignment, $lesson, $section);

        return response()->json($this->progressPayload($assignment, $lesson, $progress));
    }

    public function viewed(Request $request, Company $company, Lesson $lesson): JsonResponse
    {
        [$assignment, $section] = $this->progressTarget($request, $company, $lesson);
        abort_if(StarterAccess::blocksCompletion($company, $lesson), 404);
        abort_unless($section->phone_needed, 404);

        $progress = AudioProgress::markViewed($assignment, $lesson, $section);

        return response()->json($this->progressPayload($assignment, $lesson, $progress));
    }

    private function authorizeEditor(Request $request, Company $company, Lesson $lesson, ?AudioSection $section = null): void
    {
        abort_unless($request->user()?->isPlatformOwner(), 404);
        abort_unless($lesson->company_id === $company->id && $lesson->type === Lesson::TYPE_AUDIO, 404);
        abort_unless(! $lesson->locked, 404);

        if ($section !== null) {
            abort_unless($section->lesson_id === $lesson->id && $section->company_id === $company->id, 404);
        }
    }

    private function canView(Request $request, Company $company, Lesson $lesson): bool
    {
        $user = $request->user();

        if ($user === null) {
            return false;
        }

        if ($user->can('manageTraining', $company)) {
            return true;
        }

        return $this->assignmentFor($request, $lesson) !== null;
    }

    /**
     * @return array{0: Assignment, 1: AudioSection}
     */
    private function progressTarget(Request $request, Company $company, Lesson $lesson): array
    {
        abort_unless($lesson->company_id === $company->id && $lesson->type === Lesson::TYPE_AUDIO, 404);

        $assignment = $this->assignmentFor($request, $lesson);
        abort_unless($assignment !== null, 404);
        LessonSequence::abortIfBlocked($request, $company, $lesson);

        $sectionId = $request->integer('section_id');
        $section = AudioSection::query()
            ->where('lesson_id', $lesson->id)
            ->whereKey($sectionId)
            ->first();

        abort_unless($section !== null, 404);

        return [$assignment, $section];
    }

    private function assignmentFor(Request $request, Lesson $lesson): ?Assignment
    {
        $userId = $request->user()?->id;

        if ($userId === null) {
            return null;
        }

        $assignments = LessonAssignments::forUser($userId, $lesson);
        $pathId = $request->integer('path') ?: $request->integer('assignment_path_id');

        if ($pathId > 0) {
            return $assignments->firstWhere('learning_path_id', $pathId);
        }

        return $assignments->first();
    }

    /**
     * @return array<string, mixed>
     */
    private function progressPayload(Assignment $assignment, Lesson $lesson, AudioSectionProgress $progress): array
    {
        $lessonDone = LessonProgress::query()
            ->where('assignment_id', $assignment->id)
            ->where('lesson_id', $lesson->id)
            ->where('status', LessonProgress::STATUS_COMPLETED)
            ->exists();

        return [
            'saved' => true,
            'section' => [
                'id' => $progress->audio_section_id,
                'position_ms' => $progress->position_ms,
                'furthest_ms' => $progress->furthest_ms,
                'transcript_confirmed' => $progress->transcript_confirmed_at !== null,
                'phone_needed_viewed' => $progress->phone_needed_viewed_at !== null,
                'completed' => $progress->completed_at !== null,
            ],
            'lesson_completed' => $lessonDone,
        ];
    }

    private function imageMime(string $path): string
    {
        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => 'image/jpeg',
        };
    }
}
