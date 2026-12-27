<?php

namespace App\Support;

use App\Models\Assignment;
use App\Models\AudioSection;
use App\Models\AudioSectionProgress;
use App\Models\AuditLog;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\ScormSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class LessonMark
{
    public static function forLesson(Assignment $assignment, Lesson $lesson, User $actor): void
    {
        DB::transaction(function () use ($assignment, $lesson, $actor): void {
            $assignment->loadMissing(['user:id,name,email', 'learningPath:id,title']);

            $alreadyDone = LessonProgress::query()
                ->where('assignment_id', $assignment->id)
                ->where('lesson_id', $lesson->id)
                ->where('status', LessonProgress::STATUS_COMPLETED)
                ->exists();

            if ($alreadyDone) {
                return;
            }

            LessonProgress::query()->create([
                'company_id' => $assignment->company_id,
                'assignment_id' => $assignment->id,
                'learning_path_id' => $assignment->learning_path_id,
                'lesson_id' => $lesson->id,
                'user_id' => $assignment->user_id,
                'status' => LessonProgress::STATUS_COMPLETED,
                'recorded_by' => LessonProgress::RECORDED_BY_PLATFORM,
                'content_version' => $lesson->content_version,
                'completed_at' => now(),
            ]);

            if ($lesson->type === Lesson::TYPE_AUDIO) {
                self::markAudioSections($assignment, $lesson);
            }

            if ($lesson->type === Lesson::TYPE_SCORM) {
                self::markScormSession($assignment, $lesson);
            }

            AuditLog::query()->create([
                'company_id' => $assignment->company_id,
                'user_id' => $assignment->user_id,
                'changed_by' => $actor->id,
                'action' => AuditLog::ACTION_LESSON_MARKED,
                'old_email' => $assignment->user->email,
                'new_email' => $assignment->user->email,
                'details' => 'Marked '.$lesson->title.' done on '.$assignment->learningPath->title.' for '.$assignment->user->name,
            ]);
        });
    }

    private static function markAudioSections(Assignment $assignment, Lesson $lesson): void
    {
        $sections = AudioSection::query()
            ->where('lesson_id', $lesson->id)
            ->orderBy('position')
            ->get();

        foreach ($sections as $section) {
            $duration = (int) ($section->duration_ms ?? 0);
            $progress = AudioSectionProgress::query()->firstOrNew([
                'assignment_id' => $assignment->id,
                'audio_section_id' => $section->id,
            ]);

            $progress->fill([
                'company_id' => $assignment->company_id,
                'learning_path_id' => $assignment->learning_path_id,
                'lesson_id' => $lesson->id,
                'user_id' => $assignment->user_id,
                'position_ms' => $duration > 0 ? $duration : (int) $progress->position_ms,
                'furthest_ms' => $duration > 0 ? $duration : (int) $progress->furthest_ms,
                'transcript_confirmed_at' => $progress->transcript_confirmed_at ?? now(),
                'phone_needed_viewed_at' => $section->phone_needed
                    ? ($progress->phone_needed_viewed_at ?? now())
                    : $progress->phone_needed_viewed_at,
                'completed_at' => $progress->completed_at ?? now(),
            ]);
            $progress->save();
        }
    }

    private static function markScormSession(Assignment $assignment, Lesson $lesson): void
    {
        $session = ScormSession::query()->firstOrNew([
            'assignment_id' => $assignment->id,
            'lesson_id' => $lesson->id,
        ]);

        $cmi = is_array($session->cmi) ? $session->cmi : [];

        if ($lesson->scorm_version === '2004') {
            $cmi['cmi.completion_status'] = 'completed';
        } else {
            $cmi['cmi.core.lesson_status'] = 'completed';
        }

        $session->fill([
            'company_id' => $assignment->company_id,
            'learning_path_id' => $assignment->learning_path_id,
            'user_id' => $assignment->user_id,
            'cmi' => $cmi,
            'lesson_status' => 'completed',
        ]);
        $session->save();
    }
}
