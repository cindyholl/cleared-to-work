<?php

namespace App\Http\Controllers;

use App\Models\Lesson;
use App\Models\StarterAudioSection;
use App\Models\StarterLesson;
use App\Models\StarterPathItem;
use App\Models\StarterQuizQuestion;
use App\Support\CaptionParser;
use App\Support\HtmlSanitizer;
use App\Support\LessonBody;
use App\Support\LessonLinks;
use App\Support\QuizPayload;
use App\Support\QuizSave;
use App\Support\ReferenceHtml;
use App\Support\ScormPackage;
use App\Support\StarterPathSync;
use App\Support\SymbolLesson;
use App\Support\TranscriptSanitizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class StarterLessonController extends Controller
{
    public function show(StarterLesson $starterLesson): Response
    {
        if ($starterLesson->type === Lesson::TYPE_AUDIO && ! $starterLesson->audioSections()->exists()) {
            StarterAudioSection::query()->create([
                'starter_lesson_id' => $starterLesson->id,
                'position' => 1,
                'title' => $starterLesson->title,
                'phone_needed' => false,
            ]);
        }

        $outlineItemId = StarterPathItem::query()
            ->where('starter_lesson_id', $starterLesson->id)
            ->value('id');

        return Inertia::render('starter-path/lesson', [
            'lesson' => [
                'id' => $starterLesson->id,
                'outline_href' => $outlineItemId
                    ? '/starter-path#starter-outline-'.$outlineItemId
                    : '/starter-path',
                'title' => $starterLesson->title,
                'hide_title' => (bool) $starterLesson->hide_title,
                'type' => $starterLesson->type,
                'body' => $starterLesson->body,
                'body_html' => $this->shownBodyHtml($starterLesson),
                'reference_html' => $starterLesson->type === Lesson::TYPE_REFERENCE
                    ? ReferenceHtml::preview($starterLesson->body)
                    : null,
                'editor_html' => LessonBody::editorHtml($starterLesson->body),
                'url' => $starterLesson->url,
                'provider' => $starterLesson->provider,
                'scorm_name' => $starterLesson->scorm_original_name,
                'symbols' => SymbolLesson::payload($starterLesson),
            ],
            'audio' => $this->audioPayload($starterLesson),
            'quiz' => $this->quizPayload($starterLesson),
            'scorm' => $this->scormPayload($starterLesson),
        ]);
    }

    public function updateBody(Request $request, StarterLesson $starterLesson): RedirectResponse
    {
        abort_unless(in_array($starterLesson->type, [Lesson::TYPE_TEXT, Lesson::TYPE_POLICY, Lesson::TYPE_REFERENCE], true), 404);
        abort_if(SymbolLesson::matches($starterLesson), 404);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'body' => ['required', 'string', 'max:200000'],
            'hide_title' => ['sometimes', 'boolean'],
        ]);

        $body = match ($starterLesson->type) {
            Lesson::TYPE_TEXT => $this->savedTextBody($validated['body']),
            Lesson::TYPE_REFERENCE => ReferenceHtml::clean($validated['body']),
            default => HtmlSanitizer::clean($validated['body']),
        };

        if (! is_string($body) || trim($body) === '') {
            throw ValidationException::withMessages([
                'body' => $starterLesson->type === Lesson::TYPE_REFERENCE
                    ? 'Add the page HTML before saving.'
                    : 'Add the lesson wording before saving.',
            ]);
        }

        $title = $validated['title'];

        if ($starterLesson->type === Lesson::TYPE_TEXT) {
            $title = HtmlSanitizer::documentTitle($validated['body']) ?? $title;
        }

        $update = [
            'title' => $title,
            'body' => $body,
        ];

        if (in_array($starterLesson->type, [Lesson::TYPE_TEXT, Lesson::TYPE_REFERENCE], true)) {
            $update['hide_title'] = $request->boolean('hide_title');
        }

        $starterLesson->forceFill($update)->save();
        $starterLesson->bumpContentVersion();
        StarterPathSync::pushIfPublished();

        return back();
    }

    public function updateTitle(Request $request, StarterLesson $starterLesson): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
        ]);

        $starterLesson->forceFill(['title' => $validated['title']])->save();

        if ($starterLesson->type === Lesson::TYPE_AUDIO && $starterLesson->audioSections()->count() === 1) {
            $starterLesson->audioSections()->update(['title' => $validated['title']]);
        }

        $starterLesson->bumpContentVersion();
        StarterPathSync::pushIfPublished();

        return back();
    }

    public function updateLink(Request $request, StarterLesson $starterLesson): RedirectResponse
    {
        abort_unless(in_array($starterLesson->type, [Lesson::TYPE_VIDEO, Lesson::TYPE_LINK], true), 404);

        $validated = $request->validate([
            'url' => [
                'required',
                'url:https',
                'max:2048',
                function (string $attribute, mixed $value, \Closure $fail) use ($starterLesson): void {
                    if ($starterLesson->type !== Lesson::TYPE_VIDEO || ! is_string($value) || $value === '') {
                        return;
                    }

                    if (LessonLinks::videoProvider($value) === null) {
                        $fail('Video lessons use a YouTube or Vimeo link.');
                    }
                },
            ],
        ]);

        $starterLesson->forceFill([
            'url' => $validated['url'],
            'provider' => $starterLesson->type === Lesson::TYPE_VIDEO
                ? LessonLinks::videoProvider($validated['url'])
                : null,
        ])->save();
        $starterLesson->bumpContentVersion();
        StarterPathSync::pushIfPublished();

        return back();
    }

    public function saveQuiz(Request $request, StarterLesson $starterLesson): RedirectResponse
    {
        abort_unless($starterLesson->type === Lesson::TYPE_QUIZ, 404);

        QuizSave::starter($request, $starterLesson);

        $starterLesson->bumpContentVersion();
        StarterPathSync::pushIfPublished();

        return back();
    }

    public function quizImage(StarterLesson $starterLesson, StarterQuizQuestion $question): BinaryFileResponse
    {
        abort_unless($starterLesson->type === Lesson::TYPE_QUIZ, 404);
        abort_unless($question->starter_lesson_id === $starterLesson->id, 404);

        $path = $question->image_path;
        abort_unless(is_string($path) && $path !== '' && Storage::disk('local')->exists($path), 404);

        $absolute = Storage::disk('local')->path($path);
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mime = match ($extension) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => 'image/jpeg',
        };

        return response()->file($absolute, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=0, must-revalidate',
        ]);
    }

    public function replaceScorm(Request $request, StarterLesson $starterLesson): RedirectResponse
    {
        abort_unless($starterLesson->type === Lesson::TYPE_SCORM, 404);

        $request->validate([
            'package' => [
                'required',
                'file',
                'max:'.ScormPackage::MAX_KILOBYTES,
                'extensions:zip',
            ],
        ]);

        $file = $request->file('package');
        $zipPath = $file?->getRealPath();

        if (! is_string($zipPath) || $zipPath === '') {
            throw ValidationException::withMessages([
                'package' => 'Upload a SCORM zip package.',
            ]);
        }

        $info = ScormPackage::inspect($zipPath);
        $diskPath = ScormPackage::extractTo($zipPath, 'starter-scorm/'.$starterLesson->id);

        $starterLesson->forceFill([
            'scorm_version' => $info['version'],
            'scorm_launch_path' => $info['launch_path'],
            'scorm_disk_path' => $diskPath,
            'scorm_original_name' => $file->getClientOriginalName(),
        ])->save();
        $starterLesson->bumpContentVersion();
        StarterPathSync::pushIfPublished();

        return back();
    }

    public function scormFile(StarterLesson $starterLesson, string $path): BinaryFileResponse
    {
        abort_unless($starterLesson->type === Lesson::TYPE_SCORM, 404);
        abort_unless(is_string($starterLesson->scorm_disk_path) && $starterLesson->scorm_disk_path !== '', 404);

        $file = ScormPackage::filePath($starterLesson->scorm_disk_path, $path);
        abort_unless($file !== null, 404);

        return response()->file($file, [
            'Content-Type' => ScormPackage::mimeType($file),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=0, must-revalidate',
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function audioPayload(StarterLesson $lesson): ?array
    {
        if ($lesson->type !== Lesson::TYPE_AUDIO) {
            return null;
        }

        $sections = StarterAudioSection::query()
            ->where('starter_lesson_id', $lesson->id)
            ->orderBy('position')
            ->get()
            ->map(function (StarterAudioSection $section) use ($lesson) {
                return [
                    'id' => $section->id,
                    'title' => $section->title,
                    'duration_ms' => $section->duration_ms,
                    'transcript' => $section->transcript,
                    'transcript_html' => TranscriptSanitizer::html($section->transcript),
                    'phone_needed' => $section->phone_needed,
                    'captions_name' => $section->captions_original_name,
                    'captions' => CaptionParser::fromDisk($section->captions_path),
                    'audio_url' => $section->audio_path
                        ? route('starter-path.lessons.audio.file', [$lesson, $section, 'audio'])
                        : null,
                    'cover_url' => $section->cover_path
                        ? route('starter-path.lessons.audio.file', [$lesson, $section, 'cover'])
                        : null,
                    'progress' => null,
                ];
            })
            ->values();

        return [
            'content_version' => $lesson->content_version,
            'can_track' => false,
            'path_id' => null,
            'progress_url' => '',
            'transcript_url' => '',
            'viewed_url' => '',
            'sections' => $sections,
            'editor_base' => '/starter-path/lessons/'.$lesson->id.'/audio',
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function quizPayload(StarterLesson $lesson): ?array
    {
        if ($lesson->type !== Lesson::TYPE_QUIZ) {
            return null;
        }

        $questions = StarterQuizQuestion::query()
            ->where('starter_lesson_id', $lesson->id)
            ->orderBy('position')
            ->get()
            ->map(fn (StarterQuizQuestion $question) => QuizPayload::question(
                $question,
                true,
                $question->image_path
                    ? route('starter-path.lessons.quiz.image', [$lesson, $question])
                    : null,
            ))
            ->values();

        return [
            'can_track' => false,
            'path_id' => null,
            'pass_mark' => 80,
            'completed' => false,
            'last_score' => null,
            'last_passed' => false,
            'questions' => $questions,
            'save_url' => route('starter-path.lessons.quiz', $lesson),
            'submit_url' => '',
        ];
    }

    /**
     * @return array{version: string, launchUrl: string, commitUrl: string, cmi: array<string, string>, learnerId: string, learnerName: string, canTrack: bool}|null
     */
    private function scormPayload(StarterLesson $lesson): ?array
    {
        if ($lesson->type !== Lesson::TYPE_SCORM || ! is_string($lesson->scorm_launch_path) || $lesson->scorm_launch_path === '') {
            return null;
        }

        $launchPath = collect(explode('/', $lesson->scorm_launch_path))
            ->map(fn (string $segment) => rawurlencode($segment))
            ->implode('/');

        return [
            'version' => $lesson->scorm_version === '2004' ? '2004' : '1.2',
            'launchUrl' => url('/starter-path/lessons/'.$lesson->id.'/scorm/'.$launchPath),
            'commitUrl' => '',
            'cmi' => [],
            'learnerId' => 'preview',
            'learnerName' => 'Preview',
            'canTrack' => false,
        ];
    }

    private function shownBodyHtml(StarterLesson $starterLesson): ?string
    {
        if ($starterLesson->type === Lesson::TYPE_REFERENCE) {
            return $starterLesson->body;
        }

        if (! LessonBody::isHtml($starterLesson->body)) {
            return null;
        }

        if ($starterLesson->type === Lesson::TYPE_TEXT) {
            return HtmlSanitizer::previewDocument(HtmlSanitizer::clean($starterLesson->body, true));
        }

        return HtmlSanitizer::clean($starterLesson->body);
    }

    private function savedTextBody(mixed $body): string
    {
        $raw = is_string($body) ? $body : '';
        $clean = LessonBody::isHtml($raw) ? HtmlSanitizer::clean($raw, true) : trim($raw);

        if (! is_string($clean) || $clean === '') {
            throw ValidationException::withMessages([
                'body' => 'Add the lesson wording before saving.',
            ]);
        }

        return $clean;
    }
}
