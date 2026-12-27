<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCertificateRequest;
use App\Models\Assignment;
use App\Models\Certificate;
use App\Models\Company;
use App\Models\LearningPathLesson;
use App\Models\Lesson;
use App\Support\LessonSequence;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CertificateController extends Controller
{
    public function store(StoreCertificateRequest $request, Company $company, Lesson $lesson): RedirectResponse
    {
        abort_unless($lesson->company_id === $company->id, 404);
        abort_unless($lesson->type === Lesson::TYPE_LINK, 404);

        $user = $request->user();
        $assignment = $this->assignmentForLesson($user->id, $lesson);
        abort_unless($assignment !== null, 404);
        LessonSequence::abortIfBlocked($request, $company, $lesson);

        $file = $request->file('certificate');
        $extension = $file->guessExtension() ?: $file->getClientOriginalExtension();
        $diskPath = $file->storeAs(
            'certificates/'.$company->id,
            Str::uuid()->toString().'.'.$extension,
            'local',
        );

        Certificate::query()->create([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'lesson_id' => $lesson->id,
            'assignment_id' => $assignment->id,
            'original_name' => $file->getClientOriginalName(),
            'disk_path' => $diskPath,
            'mime_type' => (string) $file->getMimeType(),
            'size' => $file->getSize(),
            'expires_on' => $request->validated('expires_on'),
        ]);

        return back();
    }

    public function show(Request $request, Company $company, Certificate $certificate): StreamedResponse
    {
        abort_unless($certificate->company_id === $company->id, 404);

        $user = $request->user();
        $canManage = (bool) $user?->can('manageTraining', $company);
        abort_unless($canManage || $certificate->user_id === $user?->id, 404);
        abort_unless(Storage::disk('local')->exists($certificate->disk_path), 404);

        return Storage::disk('local')->download(
            $certificate->disk_path,
            $certificate->original_name,
        );
    }

    private function assignmentForLesson(int $userId, Lesson $lesson): ?Assignment
    {
        $pathIds = LearningPathLesson::query()
            ->where('lesson_id', $lesson->id)
            ->pluck('learning_path_id');

        return Assignment::query()
            ->where('user_id', $userId)
            ->whereIn('learning_path_id', $pathIds)
            ->first();
    }
}
