<?php

namespace App\Support;

use App\Models\AudioCue;
use App\Models\AudioSection;
use App\Models\Company;
use App\Models\LearningPath;
use App\Models\LearningPathLesson;
use App\Models\LearningPathModule;
use App\Models\LearningPathPart;
use App\Models\Lesson;
use App\Models\LessonQuizQuestion;
use App\Models\StarterLesson;
use App\Models\StarterPath;
use App\Models\StarterPathItem;
use App\Models\StarterPathRemoval;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class StarterPathSync
{
    public const TITLE = 'Ontario Starter Path';

    public static function path(): StarterPath
    {
        return StarterPath::query()->firstOrCreate(
            ['title' => self::TITLE],
            ['content_version' => 1],
        );
    }

    public static function hasLesson(?StarterPath $path = null): bool
    {
        $path ??= self::path();

        return $path->items()
            ->whereNotNull('starter_lesson_id')
            ->whereHas('lesson', fn ($query) => $query->where('type', '!=', Lesson::TYPE_REFERENCE))
            ->exists();
    }

    public static function sendToCompanies(): void
    {
        $path = self::path();

        if (! self::hasLesson($path)) {
            throw ValidationException::withMessages([
                'path' => 'Add at least one lesson before sending this path to companies.',
            ]);
        }

        $path->forceFill([
            'published_at' => $path->published_at ?? now(),
        ])->save();

        Company::query()->orderBy('id')->each(function (Company $company): void {
            self::syncCompany($company, true);
        });
    }

    public static function copyToNewCompany(Company $company): void
    {
        $path = StarterPath::query()->where('title', self::TITLE)->whereNotNull('published_at')->first();

        if ($path === null || ! self::hasLesson($path)) {
            return;
        }

        self::syncCompany($company, true);
    }

    public static function pushIfPublished(bool $followStarterOrder = false): void
    {
        $path = StarterPath::query()->where('title', self::TITLE)->first();

        if ($path === null || $path->published_at === null) {
            return;
        }

        Company::query()->orderBy('id')->each(function (Company $company) use ($followStarterOrder): void {
            self::syncCompany($company, $followStarterOrder);
        });
    }

    public static function syncCompany(Company $company, bool $followStarterOrder = false): void
    {
        $path = self::path();

        DB::transaction(function () use ($company, $path, $followStarterOrder): void {
            $companyPath = LearningPath::query()
                ->withoutGlobalScopes()
                ->firstOrCreate(
                    [
                        'company_id' => $company->id,
                        'is_starter' => true,
                    ],
                    [
                        'title' => self::TITLE,
                        'starter_path_id' => $path->id,
                    ],
                );

            $companyPath->forceFill([
                'title' => self::TITLE,
                'starter_path_id' => $path->id,
            ])->save();

            [$moduleMap, $partMap] = self::syncModules($company, $companyPath, $path);

            $masterItems = $path->items()->with(['lesson.audioSections.cues', 'lesson.quizQuestions'])->get()
                ->filter(fn (StarterPathItem $item) => $item->isLesson());
            $masterIds = $masterItems->pluck('id');
            $removedIds = StarterPathRemoval::query()
                ->where('company_id', $company->id)
                ->pluck('starter_path_item_id');

            $companyItems = LearningPathLesson::query()
                ->withoutGlobalScopes()
                ->where('learning_path_id', $companyPath->id)
                ->orderBy('position')
                ->get();

            foreach ($companyItems as $companyItem) {
                if ($companyItem->starter_path_item_id !== null && ! $masterIds->contains($companyItem->starter_path_item_id)) {
                    $companyItem->delete();
                }
            }

            foreach ($masterItems as $masterItem) {
                if ($masterItem->lesson instanceof StarterLesson) {
                    self::refreshCompanyLesson($company, $masterItem->lesson);
                }
            }

            $present = LearningPathLesson::query()
                ->withoutGlobalScopes()
                ->where('learning_path_id', $companyPath->id)
                ->whereNotNull('starter_path_item_id')
                ->get()
                ->keyBy('starter_path_item_id');

            foreach ($masterItems as $masterItem) {
                $moduleId = $masterItem->starter_path_module_id
                    ? ($moduleMap[$masterItem->starter_path_module_id] ?? null)
                    : null;
                $partId = $masterItem->starter_path_part_id
                    ? ($partMap[$masterItem->starter_path_part_id] ?? null)
                    : null;
                $existing = $present->get($masterItem->id);

                if ($existing instanceof LearningPathLesson) {
                    $existing->forceFill([
                        'learning_path_module_id' => $moduleId,
                        'learning_path_part_id' => $partId,
                        'kind' => LearningPathLesson::KIND_LESSON,
                    ])->save();

                    continue;
                }

                if ($removedIds->contains($masterItem->id)) {
                    continue;
                }

                $lessonId = Lesson::query()
                    ->withoutGlobalScopes()
                    ->where('company_id', $company->id)
                    ->where('starter_lesson_id', $masterItem->starter_lesson_id)
                    ->value('id');

                LearningPathLesson::query()->withoutGlobalScopes()->create([
                    'company_id' => $company->id,
                    'learning_path_id' => $companyPath->id,
                    'learning_path_module_id' => $moduleId,
                    'learning_path_part_id' => $partId,
                    'lesson_id' => $lessonId,
                    'starter_path_item_id' => $masterItem->id,
                    'kind' => LearningPathLesson::KIND_LESSON,
                    'title' => null,
                    'position' => StarterPathOutline::nextCompanyPosition($companyPath),
                ]);
            }

            self::rehomeCompanyLessons($companyPath, $moduleMap);

            if ($followStarterOrder) {
                self::followStarterOrder($companyPath, $path);
            }

            StarterPathOutline::renumberCompany($companyPath);
        });
    }

    public static function rememberRemoval(Company $company, LearningPathLesson $item): void
    {
        if ($item->starter_path_item_id === null) {
            return;
        }

        StarterPathRemoval::query()->firstOrCreate([
            'company_id' => $company->id,
            'starter_path_item_id' => $item->starter_path_item_id,
        ]);
    }

    public static function forgetRemoval(Company $company, ?int $starterLessonId): void
    {
        if ($starterLessonId === null) {
            return;
        }

        $itemIds = StarterPathItem::query()
            ->where('starter_lesson_id', $starterLessonId)
            ->pluck('id');

        StarterPathRemoval::query()
            ->where('company_id', $company->id)
            ->whereIn('starter_path_item_id', $itemIds)
            ->delete();
    }

    private static function refreshCompanyLesson(Company $company, StarterLesson $starterLesson): void
    {
        $lesson = Lesson::query()
            ->withoutGlobalScopes()
            ->firstOrNew([
                'company_id' => $company->id,
                'starter_lesson_id' => $starterLesson->id,
            ]);

        $keepCompanyText = $lesson->exists
            && $starterLesson->type === Lesson::TYPE_TEXT
            && $lesson->starter_text_saved;

        $lesson->forceFill([
            'title' => $starterLesson->title,
            'hide_title' => $keepCompanyText ? $lesson->hide_title : $starterLesson->hide_title,
            'type' => $starterLesson->type,
            'body' => $keepCompanyText ? $lesson->body : $starterLesson->body,
            'starter_text_saved' => $keepCompanyText,
            'url' => $starterLesson->url,
            'provider' => $starterLesson->provider,
            'scorm_version' => $starterLesson->type === Lesson::TYPE_SCORM ? $starterLesson->scorm_version : null,
            'scorm_launch_path' => $starterLesson->type === Lesson::TYPE_SCORM ? $starterLesson->scorm_launch_path : null,
            'scorm_original_name' => $starterLesson->type === Lesson::TYPE_SCORM ? $starterLesson->scorm_original_name : null,
            'locked' => true,
            'content_version' => $starterLesson->content_version,
        ])->save();

        if ($starterLesson->type === Lesson::TYPE_QUIZ) {
            self::refreshQuizQuestions($company, $lesson, $starterLesson);
        }

        if ($starterLesson->type === Lesson::TYPE_SCORM) {
            $diskPath = 'scorm/'.$company->id.'/'.$lesson->id;
            $lesson->forceFill([
                'scorm_disk_path' => self::copyDirectory($starterLesson->scorm_disk_path, $diskPath),
            ])->save();
        }

        if ($starterLesson->type !== Lesson::TYPE_AUDIO) {
            return;
        }

        $keptSectionIds = [];

        foreach ($starterLesson->audioSections as $starterSection) {
            $section = AudioSection::query()
                ->withoutGlobalScopes()
                ->firstOrNew([
                    'company_id' => $company->id,
                    'lesson_id' => $lesson->id,
                    'starter_audio_section_id' => $starterSection->id,
                ]);

            $section->forceFill([
                'position' => $starterSection->position,
                'title' => $starterSection->title,
                'transcript' => $starterSection->transcript,
                'phone_needed' => $starterSection->phone_needed,
                'recap' => $starterSection->recap,
                'duration_ms' => $starterSection->duration_ms,
                'audio_original_name' => $starterSection->audio_original_name,
                'captions_original_name' => $starterSection->captions_original_name,
            ])->save();

            $folder = 'audio/'.$company->id.'/'.$lesson->id.'/'.$section->id;
            $section->forceFill([
                'audio_path' => self::copyFile($starterSection->audio_path, $folder, 'section.mp3'),
                'cover_path' => self::copyFile($starterSection->cover_path, $folder, self::fileName($starterSection->cover_path, 'cover')),
                'captions_path' => self::copyFile($starterSection->captions_path, $folder, self::fileName($starterSection->captions_path, 'captions')),
                'background_path' => self::copyFile($starterSection->background_path, $folder, self::fileName($starterSection->background_path, 'background')),
            ])->save();

            AudioCue::query()->withoutGlobalScopes()->where('audio_section_id', $section->id)->delete();

            foreach ($starterSection->cues as $cue) {
                AudioCue::query()->withoutGlobalScopes()->create([
                    'company_id' => $company->id,
                    'audio_section_id' => $section->id,
                    'start_ms' => $cue->start_ms,
                    'end_ms' => $cue->end_ms,
                    'type' => $cue->type,
                    'content' => $cue->content,
                    'image_path' => self::copyFile($cue->image_path, $folder.'/cues', 'cue-'.$cue->id.'.'.pathinfo((string) $cue->image_path, PATHINFO_EXTENSION)),
                    'position' => $cue->position,
                ]);
            }

            $keptSectionIds[] = $section->id;
        }

        AudioSection::query()
            ->withoutGlobalScopes()
            ->where('lesson_id', $lesson->id)
            ->whereNotIn('id', $keptSectionIds === [] ? [0] : $keptSectionIds)
            ->each(function (AudioSection $section): void {
                self::deleteSectionFiles($section);
                $section->delete();
            });
    }

    private static function refreshQuizQuestions(Company $company, Lesson $lesson, StarterLesson $starterLesson): void
    {
        $keptIds = [];
        $previousImages = LessonQuizQuestion::query()
            ->withoutGlobalScopes()
            ->where('lesson_id', $lesson->id)
            ->pluck('image_path')
            ->filter()
            ->values()
            ->all();
        $keptImages = [];

        foreach ($starterLesson->quizQuestions as $starterQuestion) {
            $question = LessonQuizQuestion::query()
                ->withoutGlobalScopes()
                ->firstOrNew([
                    'company_id' => $company->id,
                    'lesson_id' => $lesson->id,
                    'starter_quiz_question_id' => $starterQuestion->id,
                ]);

            $extension = pathinfo((string) $starterQuestion->image_path, PATHINFO_EXTENSION);
            $image = self::copyFile(
                $starterQuestion->image_path,
                'quiz/'.$company->id.'/'.$lesson->id,
                'question-'.$starterQuestion->id.($extension === '' ? '' : '.'.$extension),
            );

            $question->forceFill([
                'position' => $starterQuestion->position,
                'kind' => $starterQuestion->kind,
                'prompt' => $starterQuestion->prompt,
                'choices' => $starterQuestion->choices,
                'correct_index' => $starterQuestion->correct_index,
                'accepted_answers' => $starterQuestion->accepted_answers,
                'feedback' => $starterQuestion->feedback,
                'image_path' => $image,
                'spots' => $starterQuestion->spots,
            ])->save();

            $keptIds[] = $question->id;

            if (is_string($image) && $image !== '') {
                $keptImages[] = $image;
            }
        }

        LessonQuizQuestion::query()
            ->withoutGlobalScopes()
            ->where('lesson_id', $lesson->id)
            ->whereNotIn('id', $keptIds === [] ? [0] : $keptIds)
            ->delete();

        QuizImage::forgetUnused($previousImages, $keptImages);
    }

    private static function copyDirectory(?string $source, string $target): ?string
    {
        if (! is_string($source) || $source === '' || ! Storage::disk('local')->directoryExists($source)) {
            return null;
        }

        $from = Storage::disk('local')->path($source);
        $to = Storage::disk('local')->path($target);

        if ($from !== $to) {
            File::deleteDirectory($to);
            File::copyDirectory($from, $to);
        }

        return $target;
    }

    private static function copyFile(?string $source, string $folder, string $name): ?string
    {
        if (! is_string($source) || $source === '' || ! Storage::disk('local')->exists($source)) {
            return null;
        }

        $target = $folder.'/'.$name;
        Storage::disk('local')->makeDirectory($folder);

        if ($source !== $target) {
            Storage::disk('local')->put($target, Storage::disk('local')->get($source));
        }

        return $target;
    }

    private static function fileName(?string $path, string $fallback): string
    {
        $extension = pathinfo((string) $path, PATHINFO_EXTENSION);

        return $extension === '' ? $fallback : $fallback.'.'.$extension;
    }

    private static function deleteSectionFiles(AudioSection $section): void
    {
        foreach ([$section->audio_path, $section->cover_path, $section->captions_path, $section->background_path] as $path) {
            if (is_string($path) && $path !== '') {
                Storage::disk('local')->delete($path);
            }
        }
    }

    /**
     * @return array{0: array<int, int>, 1: array<int, int>}
     */
    private static function syncModules(Company $company, LearningPath $companyPath, StarterPath $path): array
    {
        $moduleMap = [];
        $partMap = [];
        $masterModules = $path->modules()->with('parts')->get();
        $masterModuleIds = $masterModules->pluck('id');

        $companyModules = LearningPathModule::query()
            ->withoutGlobalScopes()
            ->where('learning_path_id', $companyPath->id)
            ->get();

        foreach ($companyModules as $companyModule) {
            $starterModuleGone = $companyModule->starter_path_module_id === null
                || ! $masterModuleIds->contains($companyModule->starter_path_module_id);

            if ($starterModuleGone) {
                LearningPathLesson::query()
                    ->withoutGlobalScopes()
                    ->where('learning_path_module_id', $companyModule->id)
                    ->whereNull('starter_path_item_id')
                    ->update([
                        'learning_path_module_id' => null,
                        'learning_path_part_id' => null,
                    ]);
                $companyModule->delete();
            }
        }

        $existingModules = LearningPathModule::query()
            ->withoutGlobalScopes()
            ->where('learning_path_id', $companyPath->id)
            ->get();

        foreach ($existingModules as $index => $companyModule) {
            $companyModule->forceFill(['position' => 20000 + $index])->save();
        }

        foreach ($masterModules as $masterModule) {
            $companyModule = LearningPathModule::query()
                ->withoutGlobalScopes()
                ->firstOrNew([
                    'learning_path_id' => $companyPath->id,
                    'starter_path_module_id' => $masterModule->id,
                ]);

            $companyModule->forceFill([
                'company_id' => $company->id,
                'title' => $masterModule->title,
                'position' => $masterModule->position,
            ])->save();

            $moduleMap[$masterModule->id] = $companyModule->id;
            $masterPartIds = $masterModule->parts->pluck('id');

            $existingParts = LearningPathPart::query()
                ->withoutGlobalScopes()
                ->where('learning_path_module_id', $companyModule->id)
                ->get();

            foreach ($existingParts as $index => $existingPart) {
                $existingPart->forceFill(['position' => 20000 + $index])->save();
            }

            LearningPathPart::query()
                ->withoutGlobalScopes()
                ->where('learning_path_module_id', $companyModule->id)
                ->where(function ($query) use ($masterPartIds): void {
                    $query->whereNull('starter_path_part_id')
                        ->orWhereNotIn('starter_path_part_id', $masterPartIds->all() === [] ? [0] : $masterPartIds->all());
                })
                ->each(function (LearningPathPart $part): void {
                    LearningPathLesson::query()
                        ->withoutGlobalScopes()
                        ->where('learning_path_part_id', $part->id)
                        ->whereNull('starter_path_item_id')
                        ->update(['learning_path_part_id' => null]);
                    $part->delete();
                });

            foreach ($masterModule->parts as $masterPart) {
                $companyPart = LearningPathPart::query()
                    ->withoutGlobalScopes()
                    ->firstOrNew([
                        'learning_path_module_id' => $companyModule->id,
                        'starter_path_part_id' => $masterPart->id,
                    ]);

                $companyPart->forceFill([
                    'company_id' => $company->id,
                    'title' => $masterPart->title,
                    'position' => $masterPart->position,
                ])->save();

                $partMap[$masterPart->id] = $companyPart->id;
            }
        }

        return [$moduleMap, $partMap];
    }

    private static function followStarterOrder(LearningPath $companyPath, StarterPath $path): void
    {
        $masterIndex = StarterPathOutline::orderedStarterItems($path)
            ->values()
            ->mapWithKeys(fn (StarterPathItem $item, int $index) => [$item->id => $index]);

        $companyPath->load(['modules.parts']);
        $items = LearningPathLesson::query()
            ->withoutGlobalScopes()
            ->with(['lesson' => fn ($query) => $query->withoutGlobalScopes()])
            ->where('learning_path_id', $companyPath->id)
            ->whereNotNull('lesson_id')
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        $ordered = collect();

        foreach ($companyPath->modules as $module) {
            $moduleItems = $items->where('learning_path_module_id', $module->id);
            $ordered = $ordered->concat(self::orderGroup(
                $moduleItems
                    ->whereNull('learning_path_part_id')
                    ->filter(fn (LearningPathLesson $item) => $item->lesson?->type !== Lesson::TYPE_REFERENCE),
                $masterIndex,
            ));

            foreach ($module->parts as $part) {
                $ordered = $ordered->concat(self::orderGroup(
                    $moduleItems->where('learning_path_part_id', $part->id),
                    $masterIndex,
                ));
            }

            $ordered = $ordered->concat(
                $moduleItems
                    ->filter(fn (LearningPathLesson $item) => $item->lesson?->type === Lesson::TYPE_REFERENCE && $item->learning_path_part_id === null)
                    ->values(),
            );
        }

        $placed = $ordered->pluck('id');
        $ordered = $ordered->concat($items->whereNotIn('id', $placed)->values())->values();

        foreach ($ordered as $index => $item) {
            $item->forceFill(['position' => 20000 + $index])->save();
        }

        foreach ($ordered as $index => $item) {
            $item->forceFill(['position' => $index + 1])->save();
        }
    }

    /**
     * @param  Collection<int, LearningPathLesson>  $items
     * @param  Collection<int, int>  $masterIndex
     * @return Collection<int, LearningPathLesson>
     */
    private static function orderGroup(Collection $items, Collection $masterIndex): Collection
    {
        $group = $items->sortBy('position')->values();
        $starterItems = $group
            ->filter(fn (LearningPathLesson $item) => $item->starter_path_item_id !== null)
            ->sortBy(fn (LearningPathLesson $item) => $masterIndex->get($item->starter_path_item_id, PHP_INT_MAX))
            ->values();
        $cursor = 0;

        return $group->map(function (LearningPathLesson $item) use ($starterItems, &$cursor) {
            if ($item->starter_path_item_id === null) {
                return $item;
            }

            return $starterItems[$cursor++];
        })->values();
    }

    /**
     * @param  array<int, int>  $moduleMap
     */
    private static function rehomeCompanyLessons(LearningPath $companyPath, array $moduleMap): void
    {
        $fallbackModuleId = $moduleMap === [] ? null : array_values($moduleMap)[0];

        if ($fallbackModuleId === null) {
            return;
        }

        LearningPathLesson::query()
            ->withoutGlobalScopes()
            ->where('learning_path_id', $companyPath->id)
            ->whereNull('starter_path_item_id')
            ->whereNull('learning_path_module_id')
            ->update([
                'learning_path_module_id' => $fallbackModuleId,
                'learning_path_part_id' => null,
            ]);
    }
}
