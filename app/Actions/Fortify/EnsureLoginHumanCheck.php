<?php

namespace App\Actions\Fortify;

use App\Support\LoginHumanCheck;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class EnsureLoginHumanCheck
{
    public function __construct(private LoginHumanCheck $humanCheck) {}

    /**
     * @param  callable(Request): mixed  $next
     */
    public function handle(Request $request, callable $next): mixed
    {
        if (! $this->humanCheck->required($request)) {
            return $next($request);
        }

        $this->humanCheck->ensureChallenge($request);

        if (! $this->humanCheck->matches($request, $request->input('human_answer'))) {
            $this->humanCheck->refreshChallenge($request);

            throw ValidationException::withMessages([
                'human_answer' => 'Answer the question to prove you are a person.',
            ]);
        }

        return $next($request);
    }
}
