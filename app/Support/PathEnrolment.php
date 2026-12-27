<?php

namespace App\Support;

use App\Models\Assignment;
use App\Models\Company;
use App\Models\LearningPath;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class PathEnrolment
{
    public static function assign(
        Company $company,
        LearningPath $learningPath,
        int $userId,
        User $assignedBy,
        mixed $dueDate,
        TrainingMessenger $messenger,
        string $errorKey = 'learning_path_id',
    ): Assignment {
        $latest = CurrentAssignment::latest($userId, $learningPath->id);

        if ($latest !== null && PathProgress::forAssignment($latest)['status'] !== 'Done') {
            throw ValidationException::withMessages([
                $errorKey => 'This person already has this path open.',
            ]);
        }

        if ($dueDate === null && $learningPath->deadline_days !== null) {
            $dueDate = now()->addDays($learningPath->deadline_days)->toDateString();
        }

        $assignment = Assignment::query()->create([
            'company_id' => $company->id,
            'learning_path_id' => $learningPath->id,
            'user_id' => $userId,
            'assigned_by' => $assignedBy->id,
            'due_date' => $dueDate,
            'repeat_number' => ($latest?->repeat_number ?? 0) + 1,
        ]);

        $messenger->sendAssigned($assignment);

        return $assignment;
    }
}
