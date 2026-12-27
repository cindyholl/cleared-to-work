<?php

namespace App\Http\Controllers;

use App\Models\LearningPath;
use App\Models\LearningPathLesson;
use App\Models\Lesson;
use App\Models\StarterAudioSection;
use App\Models\StarterLesson;
use App\Models\StarterPathItem;
use App\Models\StarterPathModule;
use App\Models\StarterPathPart;
use App\Support\HtmlSanitizer;
use App\Support\LessonLinks;
use App\Support\ReferenceHtml;
use App\Support\ScormPackage;
use App\Support\StarterPathOutline;
use App\Support\StarterPathSync;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class StarterPathController extends Controller
{
    public function show(): Response
    {
        $path = StarterPathSync::path();

        return Inertia::render('starter-path/show', [
            'path' => [
                'title' => $path->title,
                'published' => $path->published_at !== null,
                'has_lesson' => StarterPathSync::hasLesson($path),
                'company_count' => $path->published_at === null
                    ? 0
                    : LearningPath::query()->withoutGlobalScopes()->where('is_starter', true)->count(),
            ],
            'modules' => StarterPathOutline::starterModules($path),
        ]);
    }

    public function storeModule(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:120'],
        ]);

        $title = trim($validated['title']);

        if ($title === '') {
            throw ValidationException::withMessages([
                'title' => 'Add a module title.',
            ]);
        }

        $path = StarterPathSync::path();

        StarterPathModule::query()->create([
            'starter_path_id' => $path->id,
            'title' => $title,
            'position' => (int) StarterPathModule::query()->where('starter_path_id', $path->id)->max('position') + 1,
        ]);

        StarterPathSync::pushIfPublished();

        return back();
    }

    public function updateModule(Request $request, StarterPathModule $starterPathModule): RedirectResponse
    {
        $this->assertModule($starterPathModule);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:120'],
        ]);

        $title = trim($validated['title']);

        if ($title === '') {
            throw ValidationException::withMessages([
                'title' => 'Add a module title.',
            ]);
        }

        $starterPathModule->forceFill(['title' => $title])->save();
        StarterPathSync::pushIfPublished();

        return back();
    }

    public function destroyModule(StarterPathModule $starterPathModule): RedirectResponse
    {
        $this->assertModule($starterPathModule);
        $path = StarterPathSync::path();

        DB::transaction(function () use ($path, $starterPathModule): void {
            $items = StarterPathItem::query()
                ->where('starter_path_module_id', $starterPathModule->id)
                ->get();

            foreach ($items as $item) {
                $this->deleteLessonItem($item);
            }

            $starterPathModule->delete();
            $this->renumberModules($path->id);
            StarterPathOutline::renumberStarter($path);
        });

        StarterPathSync::pushIfPublished();

        return back();
    }

    public function reorderModules(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'module_ids' => ['required', 'array', 'min:1'],
            'module_ids.*' => ['integer'],
        ]);

        $path = StarterPathSync::path();

        DB::transaction(function () use ($path, $validated): void {
            $modules = $path->modules()->get()->keyBy('id');

            foreach (array_values($validated['module_ids']) as $index => $moduleId) {
                $module = $modules->get((int) $moduleId);
                abort_unless($module instanceof StarterPathModule, 404);
                $module->forceFill(['position' => 20000 + $index])->save();
            }

            foreach (array_values($validated['module_ids']) as $index => $moduleId) {
                $module = $modules->get((int) $moduleId);
                abort_unless($module instanceof StarterPathModule, 404);
                $module->forceFill(['position' => $index + 1])->save();
            }

            StarterPathOutline::renumberStarter($path);
        });

        StarterPathSync::pushIfPublished(true);

        return back();
    }

    public function storePart(Request $request, StarterPathModule $starterPathModule): RedirectResponse
    {
        $this->assertModule($starterPathModule);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:120'],
        ]);

        $title = trim($validated['title']);

        if ($title === '') {
            throw ValidationException::withMessages([
                'title' => 'Add a part title.',
            ]);
        }

        StarterPathPart::query()->create([
            'starter_path_module_id' => $starterPathModule->id,
            'title' => $title,
            'position' => (int) StarterPathPart::query()->where('starter_path_module_id', $starterPathModule->id)->max('position') + 1,
        ]);

        StarterPathSync::pushIfPublished();

        return back();
    }

    public function updatePart(Request $request, StarterPathPart $starterPathPart): RedirectResponse
    {
        $this->assertPart($starterPathPart);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:120'],
        ]);

        $title = trim($validated['title']);

        if ($title === '') {
            throw ValidationException::withMessages([
                'title' => 'Add a part title.',
            ]);
        }

        $starterPathPart->forceFill(['title' => $title])->save();
        StarterPathSync::pushIfPublished();

        return back();
    }

    public function destroyPart(StarterPathPart $starterPathPart): RedirectResponse
    {
        $this->assertPart($starterPathPart);
        $path = StarterPathSync::path();
        $moduleId = $starterPathPart->starter_path_module_id;

        DB::transaction(function () use ($path, $starterPathPart, $moduleId): void {
            $items = StarterPathItem::query()
                ->where('starter_path_part_id', $starterPathPart->id)
                ->get();

            foreach ($items as $item) {
                $this->deleteLessonItem($item);
            }

            $starterPathPart->delete();
            $this->renumberParts($moduleId);
            StarterPathOutline::renumberStarter($path);
        });

        StarterPathSync::pushIfPublished();

        return back();
    }

    public function reorderParts(Request $request, StarterPathModule $starterPathModule): RedirectResponse
    {
        $this->assertModule($starterPathModule);

        $validated = $request->validate([
            'part_ids' => ['required', 'array', 'min:1'],
            'part_ids.*' => ['integer'],
        ]);

        $path = StarterPathSync::path();

        DB::transaction(function () use ($path, $starterPathModule, $validated): void {
            $parts = $starterPathModule->parts()->get()->keyBy('id');

            foreach (array_values($validated['part_ids']) as $index => $partId) {
                $part = $parts->get((int) $partId);
                abort_unless($part instanceof StarterPathPart, 404);
                $part->forceFill(['position' => 20000 + $index])->save();
            }

            foreach (array_values($validated['part_ids']) as $index => $partId) {
                $part = $parts->get((int) $partId);
                abort_unless($part instanceof StarterPathPart, 404);
                $part->forceFill(['position' => $index + 1])->save();
            }

            StarterPathOutline::renumberStarter($path);
        });

        StarterPathSync::pushIfPublished(true);

        return back();
    }

    public function storeLesson(Request $request): RedirectResponse
    {
        $type = (string) $request->input('type');

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'type' => ['required', Rule::in([
                Lesson::TYPE_AUDIO,
                Lesson::TYPE_TEXT,
                Lesson::TYPE_POLICY,
                Lesson::TYPE_VIDEO,
                Lesson::TYPE_LINK,
                Lesson::TYPE_QUIZ,
                Lesson::TYPE_SCORM,
            ])],
            'module_id' => ['required', 'integer'],
            'part_id' => ['nullable', 'integer'],
            'body' => ['nullable', 'string', 'max:50000'],
            'url' => [
                'nullable',
                'url:https',
                'max:2048',
                function (string $attribute, mixed $value, \Closure $fail) use ($type): void {
                    if ($type !== Lesson::TYPE_VIDEO || ! is_string($value) || $value === '') {
                        return;
                    }

                    if (LessonLinks::videoProvider($value) === null) {
                        $fail('Video lessons use a YouTube or Vimeo link.');
                    }
                },
            ],
            'package' => [
                'nullable',
                'file',
                'max:'.ScormPackage::MAX_KILOBYTES,
                'extensions:zip',
            ],
        ]);

        $path = StarterPathSync::path();
        $module = StarterPathModule::query()
            ->where('starter_path_id', $path->id)
            ->whereKey($validated['module_id'])
            ->first();

        if (! $module instanceof StarterPathModule) {
            throw ValidationException::withMessages([
                'module_id' => 'Choose a module for this lesson.',
            ]);
        }

        $partId = $validated['part_id'] ?? null;

        if ($partId !== null) {
            $part = StarterPathPart::query()
                ->where('starter_path_module_id', $module->id)
                ->whereKey($partId)
                ->first();

            if (! $part instanceof StarterPathPart) {
                throw ValidationException::withMessages([
                    'part_id' => 'Choose a part in this module.',
                ]);
            }
        }

        $body = null;

        if ($validated['type'] === Lesson::TYPE_POLICY && filled($validated['body'] ?? null)) {
            $body = HtmlSanitizer::clean($validated['body']);
        }

        if ($validated['type'] === Lesson::TYPE_TEXT && filled($validated['body'] ?? null)) {
            $body = trim((string) $validated['body']);
        }

        $url = in_array($validated['type'], [Lesson::TYPE_VIDEO, Lesson::TYPE_LINK], true)
            && filled($validated['url'] ?? null)
            ? $validated['url']
            : null;

        $lesson = StarterLesson::query()->create([
            'title' => $validated['title'],
            'type' => $validated['type'],
            'body' => $body,
            'url' => $url,
            'provider' => $validated['type'] === Lesson::TYPE_VIDEO ? LessonLinks::videoProvider($url) : null,
            'content_version' => 1,
        ]);

        if ($lesson->type === Lesson::TYPE_AUDIO) {
            StarterAudioSection::query()->create([
                'starter_lesson_id' => $lesson->id,
                'position' => 1,
                'title' => $lesson->title,
                'phone_needed' => false,
            ]);
        }

        if ($lesson->type === Lesson::TYPE_SCORM && $request->hasFile('package')) {
            $this->storeScormPackage($request, $lesson);
        }

        StarterPathItem::query()->create([
            'starter_path_id' => $path->id,
            'starter_path_module_id' => $module->id,
            'starter_path_part_id' => $partId,
            'starter_lesson_id' => $lesson->id,
            'kind' => StarterPathItem::KIND_LESSON,
            'title' => null,
            'position' => StarterPathOutline::nextStarterPosition($path),
        ]);

        StarterPathOutline::renumberStarter($path);
        StarterPathSync::pushIfPublished();

        $item = StarterPathItem::query()
            ->where('starter_lesson_id', $lesson->id)
            ->firstOrFail();

        return redirect()->to(route('starter-path.show').'#starter-outline-'.$item->id);
    }

    public function storeReference(Request $request, StarterPathModule $starterPathModule): RedirectResponse
    {
        $this->assertModule($starterPathModule);

        $existing = StarterPathItem::query()
            ->where('starter_path_module_id', $starterPathModule->id)
            ->whereHas('lesson', fn ($query) => $query->where('type', Lesson::TYPE_REFERENCE))
            ->first();

        if ($existing instanceof StarterPathItem && $existing->starter_lesson_id !== null) {
            return redirect()->route('starter-path.lessons.show', $existing->starter_lesson_id);
        }

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'body' => ['nullable', 'string', 'max:200000'],
        ]);

        $title = trim($validated['title']);

        if ($title === '') {
            throw ValidationException::withMessages([
                'title' => 'Add a title for the reference page.',
            ]);
        }

        $path = StarterPathSync::path();
        $lesson = StarterLesson::query()->create([
            'title' => $title,
            'type' => Lesson::TYPE_REFERENCE,
            'body' => ReferenceHtml::clean($validated['body'] ?? null),
            'content_version' => 1,
        ]);

        StarterPathItem::query()->create([
            'starter_path_id' => $path->id,
            'starter_path_module_id' => $starterPathModule->id,
            'starter_path_part_id' => null,
            'starter_lesson_id' => $lesson->id,
            'kind' => StarterPathItem::KIND_LESSON,
            'title' => null,
            'position' => StarterPathOutline::nextStarterPosition($path),
        ]);

        StarterPathOutline::renumberStarter($path);
        StarterPathSync::pushIfPublished();

        return redirect()->route('starter-path.lessons.show', $lesson);
    }

    public function destroyItem(StarterPathItem $starterPathItem): RedirectResponse
    {
        $path = StarterPathSync::path();
        abort_unless($starterPathItem->starter_path_id === $path->id, 404);
        abort_unless($starterPathItem->isLesson(), 404);

        DB::transaction(function () use ($path, $starterPathItem): void {
            $this->deleteLessonItem($starterPathItem);
            StarterPathOutline::renumberStarter($path);
        });

        StarterPathSync::pushIfPublished();

        return back();
    }

    public function reorder(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'item_ids' => ['required', 'array', 'min:1'],
            'item_ids.*' => ['integer'],
            'module_id' => ['required', 'integer'],
            'part_id' => ['nullable', 'integer'],
        ]);

        $path = StarterPathSync::path();

        DB::transaction(function () use ($path, $validated): void {
            $items = $path->items()
                ->with('lesson')
                ->where('starter_path_module_id', $validated['module_id'])
                ->where('starter_path_part_id', $validated['part_id'] ?? null)
                ->get()
                ->keyBy('id');

            foreach (array_values($validated['item_ids']) as $index => $itemId) {
                $item = $items->get((int) $itemId);
                abort_unless($item instanceof StarterPathItem, 404);
                $item->forceFill(['position' => 20000 + $index])->save();
            }

            foreach (array_values($validated['item_ids']) as $index => $itemId) {
                $item = $items->get((int) $itemId);
                abort_unless($item instanceof StarterPathItem, 404);
                $item->forceFill(['position' => StarterPathOutline::GROUP_REORDER_POSITION + $index])->save();
            }

            StarterPathOutline::renumberStarter($path);
        });

        StarterPathSync::pushIfPublished(true);

        return back();
    }

    public function move(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'item_id' => ['required', 'integer'],
            'module_id' => ['required', 'integer'],
            'part_id' => ['nullable', 'integer'],
            'index' => ['required', 'integer', 'min:0'],
        ]);

        $path = StarterPathSync::path();
        $item = StarterPathItem::query()
            ->where('starter_path_id', $path->id)
            ->whereKey($validated['item_id'])
            ->first();
        $module = StarterPathModule::query()
            ->where('starter_path_id', $path->id)
            ->whereKey($validated['module_id'])
            ->first();

        if (! $item instanceof StarterPathItem || ! $module instanceof StarterPathModule) {
            throw ValidationException::withMessages([
                'item_id' => 'Choose a lesson in this path.',
            ]);
        }

        if ((int) $item->starter_path_module_id !== (int) $module->id) {
            throw ValidationException::withMessages([
                'module_id' => 'Move the lesson into a part in the same module.',
            ]);
        }

        $partId = $validated['part_id'] ?? null;

        if ($partId !== null) {
            $part = StarterPathPart::query()
                ->where('starter_path_module_id', $module->id)
                ->whereKey($partId)
                ->first();

            if (! $part instanceof StarterPathPart) {
                throw ValidationException::withMessages([
                    'part_id' => 'Choose a part in this module.',
                ]);
            }
        }

        DB::transaction(function () use ($path, $item, $module, $partId, $validated): void {
            $group = StarterPathItem::query()
                ->where('starter_path_id', $path->id)
                ->where('starter_path_module_id', $module->id)
                ->where('starter_path_part_id', $partId)
                ->whereKeyNot($item->id)
                ->orderBy('position')
                ->orderBy('id')
                ->get();

            $index = min((int) $validated['index'], $group->count());
            $group->splice($index, 0, [$item]);

            $item->forceFill([
                'starter_path_module_id' => $module->id,
                'starter_path_part_id' => $partId,
            ])->save();

            foreach ($group->values() as $position => $groupItem) {
                $groupItem->forceFill(['position' => 20000 + $position])->save();
            }

            foreach ($group->values() as $position => $groupItem) {
                $groupItem->forceFill([
                    'position' => StarterPathOutline::GROUP_REORDER_POSITION + $position,
                ])->save();
            }

            StarterPathOutline::renumberStarter($path);
        });

        StarterPathSync::pushIfPublished(true);

        return back();
    }

    public function send(): RedirectResponse
    {
        StarterPathSync::sendToCompanies();

        return back();
    }

    private function assertModule(StarterPathModule $module): void
    {
        abort_unless($module->starter_path_id === StarterPathSync::path()->id, 404);
    }

    private function assertPart(StarterPathPart $part): void
    {
        $part->loadMissing('module');
        abort_unless($part->module?->starter_path_id === StarterPathSync::path()->id, 404);
    }

    private function deleteLessonItem(StarterPathItem $item): void
    {
        $lessonId = $item->starter_lesson_id;
        $companyLessons = $lessonId === null
            ? collect()
            : Lesson::query()
                ->withoutGlobalScopes()
                ->where('starter_lesson_id', $lessonId)
                ->get();
        $companyLessonIds = $companyLessons->pluck('id');

        LearningPathLesson::query()
            ->withoutGlobalScopes()
            ->where(function ($query) use ($item, $companyLessonIds): void {
                $query->where('starter_path_item_id', $item->id);

                if ($companyLessonIds->isNotEmpty()) {
                    $query->orWhereIn('lesson_id', $companyLessonIds);
                }
            })
            ->delete();

        foreach ($companyLessons as $companyLesson) {
            if (is_string($companyLesson->scorm_disk_path) && $companyLesson->scorm_disk_path !== '') {
                Storage::disk('local')->deleteDirectory($companyLesson->scorm_disk_path);
            }
        }

        if ($companyLessonIds->isNotEmpty()) {
            Lesson::query()
                ->withoutGlobalScopes()
                ->whereIn('id', $companyLessonIds)
                ->delete();
        }

        $item->delete();

        if ($lessonId === null) {
            return;
        }

        $lesson = StarterLesson::query()->find($lessonId);

        if ($lesson instanceof StarterLesson && is_string($lesson->scorm_disk_path) && $lesson->scorm_disk_path !== '') {
            Storage::disk('local')->deleteDirectory($lesson->scorm_disk_path);
        }

        StarterLesson::query()->whereKey($lessonId)->delete();
    }

    private function renumberModules(int $pathId): void
    {
        $modules = StarterPathModule::query()->where('starter_path_id', $pathId)->orderBy('position')->get();

        foreach ($modules as $index => $module) {
            $module->forceFill(['position' => 20000 + $index])->save();
        }

        foreach ($modules as $index => $module) {
            $module->forceFill(['position' => $index + 1])->save();
        }
    }

    private function renumberParts(int $moduleId): void
    {
        $parts = StarterPathPart::query()->where('starter_path_module_id', $moduleId)->orderBy('position')->get();

        foreach ($parts as $index => $part) {
            $part->forceFill(['position' => 20000 + $index])->save();
        }

        foreach ($parts as $index => $part) {
            $part->forceFill(['position' => $index + 1])->save();
        }
    }

    private function storeScormPackage(Request $request, StarterLesson $lesson): void
    {
        $file = $request->file('package');

        if ($file === null) {
            $lesson->delete();

            throw ValidationException::withMessages([
                'package' => 'Upload a SCORM zip package.',
            ]);
        }

        $zipPath = $file->getRealPath();

        if (! is_string($zipPath) || $zipPath === '') {
            $lesson->delete();

            throw ValidationException::withMessages([
                'package' => 'Upload a SCORM zip package.',
            ]);
        }

        try {
            $info = ScormPackage::inspect($zipPath);
            $diskPath = ScormPackage::extractTo($zipPath, 'starter-scorm/'.$lesson->id);
        } catch (\Throwable $exception) {
            Storage::disk('local')->deleteDirectory('starter-scorm/'.$lesson->id);
            $lesson->delete();

            throw $exception;
        }

        $lesson->forceFill([
            'scorm_version' => $info['version'],
            'scorm_launch_path' => $info['launch_path'],
            'scorm_disk_path' => $diskPath,
            'scorm_original_name' => $file->getClientOriginalName(),
        ])->save();
    }
}
