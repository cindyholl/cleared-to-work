<?php

namespace App\Support;

use App\Models\Assignment;
use App\Models\AudioSection;
use App\Models\AudioSectionProgress;
use App\Models\Company;
use App\Models\Lesson;
use App\Models\LessonProgress;
use Illuminate\Support\Collection;

class AudioProgress
{
    /**
     * @param  list<array{0: int, 1: int}>  $ranges
     */
    public static function sync(
        Assignment $assignment,
        Lesson $lesson,
        AudioSection $section,
        int $positionMs,
        array $ranges,
    ): AudioSectionProgress {
        $progress = self::row($assignment, $lesson, $section);
        $existing = self::ranges($progress);
        $accepted = AudioRanges::accept($existing, $ranges);
        $furthest = AudioRanges::furthestFromStart($accepted);
        $duration = (int) ($section->duration_ms ?? 0);

        if ($duration > 0) {
            $furthest = min($furthest, $duration);
            $positionMs = min(max(0, $positionMs), $furthest);
        } else {
            $positionMs = min(max(0, $positionMs), $furthest);
        }

        $progress->fill([
            'played_ranges' => $accepted,
            'furthest_ms' => $furthest,
            'position_ms' => $positionMs,
        ]);
        $progress->save();

        self::refreshSection($progress, $section);
        self::refreshLesson($assignment, $lesson);

        return $progress->refresh();
    }

    public static function confirmTranscript(Assignment $assignment, Lesson $lesson, AudioSection $section): AudioSectionProgress
    {
        $progress = self::row($assignment, $lesson, $section);

        if ($progress->transcript_confirmed_at === null) {
            $progress->transcript_confirmed_at = now();
            $progress->save();
        }

        self::refreshSection($progress, $section);
        self::refreshLesson($assignment, $lesson);

        return $progress->refresh();
    }

    public static function markViewed(Assignment $assignment, Lesson $lesson, AudioSection $section): AudioSectionProgress
    {
        $progress = self::row($assignment, $lesson, $section);

        if ($progress->phone_needed_viewed_at === null) {
            $progress->phone_needed_viewed_at = now();
            $progress->save();
        }

        self::refreshSection($progress, $section);
        self::refreshLesson($assignment, $lesson);

        return $progress->refresh();
    }

    public static function refreshSection(AudioSectionProgress $progress, AudioSection $section): void
    {
        if ($progress->completed_at !== null) {
            return;
        }

        $lesson = Lesson::query()->withoutGlobalScopes()->find($section->lesson_id);
        $company = Company::query()->find($section->company_id);

        if ($lesson instanceof Lesson && $company instanceof Company && StarterAccess::blocksCompletion($company, $lesson)) {
            return;
        }

        $heard = $progress->transcript_confirmed_at !== null
            || AudioRanges::covers(self::ranges($progress), (int) ($section->duration_ms ?? 0));
        $viewed = ! $section->phone_needed || $progress->phone_needed_viewed_at !== null;

        if ($heard && $viewed) {
            $progress->completed_at = now();
            $progress->save();
        }
    }

    public static function refreshLesson(Assignment $assignment, Lesson $lesson): void
    {
        $sections = AudioSection::query()
            ->where('lesson_id', $lesson->id)
            ->orderBy('position')
            ->get();

        if ($sections->isEmpty()) {
            return;
        }

        $alreadyDone = LessonProgress::query()
            ->where('assignment_id', $assignment->id)
            ->where('lesson_id', $lesson->id)
            ->where('status', LessonProgress::STATUS_COMPLETED)
            ->exists();

        if ($alreadyDone) {
            return;
        }

        $rows = AudioSectionProgress::query()
            ->where('assignment_id', $assignment->id)
            ->where('lesson_id', $lesson->id)
            ->get()
            ->keyBy('audio_section_id');

        foreach ($sections as $section) {
            $row = $rows->get($section->id);

            if ($row === null || $row->completed_at === null) {
                return;
            }
        }

        LessonProgress::query()->updateOrCreate(
            [
                'assignment_id' => $assignment->id,
                'lesson_id' => $lesson->id,
            ],
            [
                'company_id' => $assignment->company_id,
                'learning_path_id' => $assignment->learning_path_id,
                'user_id' => $assignment->user_id,
                'status' => LessonProgress::STATUS_COMPLETED,
                'recorded_by' => LessonProgress::RECORDED_BY_AUDIO,
                'score' => null,
                'content_version' => $lesson->content_version,
                'completed_at' => now(),
            ],
        );
    }

    /**
     * @return Collection<int, AudioSectionProgress>
     */
    public static function forAssignment(Assignment $assignment, Lesson $lesson): Collection
    {
        return AudioSectionProgress::query()
            ->where('assignment_id', $assignment->id)
            ->where('lesson_id', $lesson->id)
            ->get()
            ->keyBy('audio_section_id');
    }

    private static function row(Assignment $assignment, Lesson $lesson, AudioSection $section): AudioSectionProgress
    {
        return AudioSectionProgress::query()->firstOrCreate(
            [
                'assignment_id' => $assignment->id,
                'audio_section_id' => $section->id,
            ],
            [
                'company_id' => $assignment->company_id,
                'learning_path_id' => $assignment->learning_path_id,
                'lesson_id' => $lesson->id,
                'user_id' => $assignment->user_id,
                'position_ms' => 0,
                'furthest_ms' => 0,
                'played_ranges' => [],
            ],
        );
    }

    /**
     * @return list<array{0: int, 1: int}>
     */
    private static function ranges(AudioSectionProgress $progress): array
    {
        $ranges = [];

        foreach ($progress->played_ranges ?? [] as $range) {
            if (is_array($range) && isset($range[0], $range[1])) {
                $ranges[] = [(int) $range[0], (int) $range[1]];
            }
        }

        return $ranges;
    }
}
