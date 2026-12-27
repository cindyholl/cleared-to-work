<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\Company;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\PolicySignoff;
use App\Support\HtmlSanitizer;
use App\Support\LessonAssignments;
use App\Support\LessonBody;
use App\Support\LessonSequence;
use App\Support\ModuleCongrats;
use App\Support\StarterAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class PolicyLessonController extends Controller
{
    public function reachedEnd(Request $request, Company $company, Lesson $lesson): RedirectResponse
    {
        [$assignment] = $this->progressTarget($request, $company, $lesson);

        $signoff = $this->row($assignment, $lesson);

        if ($signoff->reached_end_at === null) {
            $signoff->reached_end_at = now();
            $signoff->save();
        }

        return back();
    }

    public function sign(Request $request, Company $company, Lesson $lesson): RedirectResponse
    {
        [$assignment] = $this->progressTarget($request, $company, $lesson);
        $user = $request->user();
        abort_unless($user !== null, 404);

        $body = $this->policyBody($lesson);

        if ($body === null) {
            throw ValidationException::withMessages([
                'signature' => 'This policy has no wording yet.',
            ]);
        }

        $signoff = $this->row($assignment, $lesson);

        if ($signoff->signed_at !== null) {
            return back();
        }

        if ($signoff->reached_end_at === null) {
            throw ValidationException::withMessages([
                'signature' => 'Scroll to the end of the policy before signing.',
            ]);
        }

        $validated = $request->validate([
            'signature' => ['required', 'string', 'max:400000'],
        ]);

        $png = $this->pngFromDataUrl($validated['signature']);
        $path = 'policy-signatures/'.$company->id.'/'.$assignment->id.'-'.$lesson->id.'.png';
        Storage::disk('local')->put($path, $png);

        $signoff->fill([
            'signed_name' => $user->name,
            'signature_path' => $path,
            'signed_at' => now(),
        ]);
        $signoff->save();

        LessonProgress::query()->updateOrCreate(
            [
                'assignment_id' => $assignment->id,
                'lesson_id' => $lesson->id,
            ],
            [
                'company_id' => $company->id,
                'learning_path_id' => $assignment->learning_path_id,
                'user_id' => $assignment->user_id,
                'status' => LessonProgress::STATUS_COMPLETED,
                'recorded_by' => LessonProgress::RECORDED_BY_POLICY,
                'score' => null,
                'content_version' => $lesson->content_version,
                'completed_at' => now(),
            ],
        );

        ModuleCongrats::afterSign($assignment, $lesson, $signoff);

        return back();
    }

    public function signature(Request $request, Company $company, PolicySignoff $policySignoff): Response
    {
        abort_unless($policySignoff->company_id === $company->id, 404);

        $user = $request->user();
        $canManage = (bool) $user?->can('manageTraining', $company);
        abort_unless($canManage || $policySignoff->user_id === $user?->id, 404);
        abort_unless(
            is_string($policySignoff->signature_path)
                && $policySignoff->signature_path !== ''
                && Storage::disk('local')->exists($policySignoff->signature_path),
            404,
        );

        return response(Storage::disk('local')->get($policySignoff->signature_path), 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'max-age=0, must-revalidate, private',
            'Content-Disposition' => 'inline; filename="policy-signature.png"',
        ]);
    }

    /**
     * @return array{0: Assignment, 1: Lesson}
     */
    private function progressTarget(Request $request, Company $company, Lesson $lesson): array
    {
        abort_unless($lesson->company_id === $company->id && $lesson->type === Lesson::TYPE_POLICY, 404);
        abort_if(StarterAccess::blocksCompletion($company, $lesson), 404);

        $assignments = LessonAssignments::forUser($request->user()?->id, $lesson);
        $assignment = LessonAssignments::fromRequest($request, $assignments);
        abort_unless($assignment !== null, 404);
        LessonSequence::abortIfBlocked($request, $company, $lesson);

        return [$assignment, $lesson];
    }

    private function row(Assignment $assignment, Lesson $lesson): PolicySignoff
    {
        return PolicySignoff::query()->firstOrCreate(
            [
                'assignment_id' => $assignment->id,
                'lesson_id' => $lesson->id,
            ],
            [
                'company_id' => $assignment->company_id,
                'learning_path_id' => $assignment->learning_path_id,
                'user_id' => $assignment->user_id,
            ],
        );
    }

    private function policyBody(Lesson $lesson): ?string
    {
        if (LessonBody::isHtml($lesson->body)) {
            return HtmlSanitizer::clean($lesson->body);
        }

        $body = is_string($lesson->body) ? trim($lesson->body) : '';

        return $body === '' ? null : $body;
    }

    private function pngFromDataUrl(string $dataUrl): string
    {
        if (! preg_match('#^data:image/png;base64,([A-Za-z0-9+/]+=*)$#', $dataUrl, $matches)) {
            throw ValidationException::withMessages([
                'signature' => 'Draw a signature before saving.',
            ]);
        }

        $binary = base64_decode($matches[1], true);

        if (! is_string($binary) || strlen($binary) < 200 || ! str_starts_with($binary, "\x89PNG")) {
            throw ValidationException::withMessages([
                'signature' => 'Draw a signature before saving.',
            ]);
        }

        return $binary;
    }
}
