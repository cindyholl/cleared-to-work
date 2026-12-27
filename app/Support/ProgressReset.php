<?php

namespace App\Support;

use App\Models\Assignment;
use App\Models\AudioSectionProgress;
use App\Models\AuditLog;
use App\Models\Certificate;
use App\Models\LearningPathLesson;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\LessonQuizProgress;
use App\Models\PathCertificate;
use App\Models\PolicySignoff;
use App\Models\ScormSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ProgressReset
{
    public static function forAssignment(Assignment $assignment, User $actor): void
    {
        DB::transaction(function () use ($assignment, $actor): void {
            $assignment->loadMissing(['user:id,name,email', 'learningPath:id,title']);

            LessonProgress::query()
                ->where('assignment_id', $assignment->id)
                ->delete();

            ScormSession::query()
                ->where('assignment_id', $assignment->id)
                ->delete();

            AudioSectionProgress::query()
                ->where('assignment_id', $assignment->id)
                ->delete();

            LessonQuizProgress::query()
                ->where('assignment_id', $assignment->id)
                ->delete();

            self::deletePolicySignoffs($assignment);

            $lessonIds = [];

            foreach (LearningPathLesson::query()
                ->where('learning_path_id', $assignment->learning_path_id)
                ->get(['lesson_id']) as $pathLesson) {
                if ($pathLesson->lesson_id !== null) {
                    $lessonIds[] = $pathLesson->lesson_id;
                }
            }

            self::deleteCertificates($assignment, $lessonIds);
            PathCertificate::query()->where('assignment_id', $assignment->id)->delete();

            self::log($assignment, $actor, 'Reset '.$assignment->learningPath->title.' for '.$assignment->user->name);
        });
    }

    public static function forLesson(Assignment $assignment, Lesson $lesson, User $actor): void
    {
        DB::transaction(function () use ($assignment, $lesson, $actor): void {
            $assignment->loadMissing(['user:id,name,email', 'learningPath:id,title']);

            LessonProgress::query()
                ->where('assignment_id', $assignment->id)
                ->where('lesson_id', $lesson->id)
                ->delete();

            ScormSession::query()
                ->where('assignment_id', $assignment->id)
                ->where('lesson_id', $lesson->id)
                ->delete();

            AudioSectionProgress::query()
                ->where('assignment_id', $assignment->id)
                ->where('lesson_id', $lesson->id)
                ->delete();

            LessonQuizProgress::query()
                ->where('assignment_id', $assignment->id)
                ->where('lesson_id', $lesson->id)
                ->delete();

            self::deletePolicySignoffs($assignment, $lesson->id);

            self::deleteCertificates($assignment, [$lesson->id]);
            PathCertificate::query()->where('assignment_id', $assignment->id)->delete();

            self::log(
                $assignment,
                $actor,
                'Reset '.$lesson->title.' on '.$assignment->learningPath->title.' for '.$assignment->user->name,
            );
        });
    }

    private static function deletePolicySignoffs(Assignment $assignment, ?int $lessonId = null): void
    {
        $query = PolicySignoff::query()->where('assignment_id', $assignment->id);

        if ($lessonId !== null) {
            $query->where('lesson_id', $lessonId);
        }

        foreach ($query->get() as $signoff) {
            if (is_string($signoff->signature_path) && $signoff->signature_path !== '') {
                Storage::disk('local')->delete($signoff->signature_path);
            }

            $signoff->delete();
        }
    }

    /**
     * @param  list<int>  $lessonIds
     */
    private static function deleteCertificates(Assignment $assignment, array $lessonIds): void
    {
        $certificates = Certificate::query()
            ->where('user_id', $assignment->user_id)
            ->where(function ($query) use ($assignment, $lessonIds): void {
                $query->where('assignment_id', $assignment->id)
                    ->orWhereIn('lesson_id', $lessonIds);
            })
            ->whereIn('lesson_id', $lessonIds)
            ->get();

        foreach ($certificates as $certificate) {
            $stillCompletedElsewhere = LessonProgress::query()
                ->where('user_id', $assignment->user_id)
                ->where('lesson_id', $certificate->lesson_id)
                ->where('status', LessonProgress::STATUS_COMPLETED)
                ->exists();

            if ($stillCompletedElsewhere) {
                continue;
            }

            Storage::disk('local')->delete($certificate->disk_path);
            $certificate->delete();
        }
    }

    private static function log(Assignment $assignment, User $actor, string $details): void
    {
        AuditLog::query()->create([
            'company_id' => $assignment->company_id,
            'user_id' => $assignment->user_id,
            'changed_by' => $actor->id,
            'action' => AuditLog::ACTION_PROGRESS_RESET,
            'old_email' => $assignment->user->email,
            'new_email' => $assignment->user->email,
            'details' => $details,
        ]);
    }
}
