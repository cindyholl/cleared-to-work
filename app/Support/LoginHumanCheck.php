<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class LoginHumanCheck
{
    public const FAILURES_BEFORE_CHECK = 3;

    public const DECAY_SECONDS = 900;

    public function recordFailure(Request $request): void
    {
        $email = $this->emailFrom($request);

        if ($email !== '') {
            $request->session()->put('login_human_email', $email);
            Cache::put(
                $this->cacheKey($email, $request->ip()),
                $this->failuresFor($email, $request->ip()) + 1,
                self::DECAY_SECONDS,
            );
        }

        $request->session()->put(
            'login_failures',
            ((int) $request->session()->get('login_failures', 0)) + 1,
        );
    }

    public function clear(Request $request): void
    {
        $email = $this->emailFrom($request);

        if ($email !== '') {
            Cache::forget($this->cacheKey($email, $request->ip()));
        }

        $request->session()->forget([
            'login_failures',
            'login_human_email',
            'login_human_answer',
            'login_human_question',
        ]);
    }

    public function required(Request $request): bool
    {
        if ((int) $request->session()->get('login_failures', 0) >= self::FAILURES_BEFORE_CHECK) {
            return true;
        }

        $email = $this->emailFrom($request);

        return $email !== ''
            && $this->failuresFor($email, $request->ip()) >= self::FAILURES_BEFORE_CHECK;
    }

    public function ensureChallenge(Request $request): void
    {
        if (! $this->required($request)) {
            return;
        }

        if (is_int($request->session()->get('login_human_answer'))
            && is_string($request->session()->get('login_human_question'))) {
            return;
        }

        $first = random_int(2, 9);
        $second = random_int(2, 9);

        $request->session()->put('login_human_answer', $first + $second);
        $request->session()->put('login_human_question', 'What is '.$first.' + '.$second.'?');
    }

    public function refreshChallenge(Request $request): void
    {
        $request->session()->forget(['login_human_answer', 'login_human_question']);
        $this->ensureChallenge($request);
    }

    public function question(Request $request): ?string
    {
        $question = $request->session()->get('login_human_question');

        return is_string($question) ? $question : null;
    }

    public function matches(Request $request, mixed $answer): bool
    {
        $expected = $request->session()->get('login_human_answer');

        if (! is_int($expected) || (! is_string($answer) && ! is_int($answer))) {
            return false;
        }

        if (is_string($answer) && ! preg_match('/^-?\d+$/', trim($answer))) {
            return false;
        }

        return (int) $answer === $expected;
    }

    private function emailFrom(Request $request): string
    {
        $email = $request->input('email', $request->session()->get('login_human_email', ''));

        return is_string($email) ? Str::lower(trim($email)) : '';
    }

    private function failuresFor(string $email, ?string $ip): int
    {
        return (int) Cache::get($this->cacheKey($email, $ip), 0);
    }

    private function cacheKey(string $email, ?string $ip): string
    {
        return 'login-failures:'.sha1($email.'|'.($ip ?? ''));
    }
}
