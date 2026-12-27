<?php

namespace App\Console\Commands;

use App\Support\LessonFeedbackAnonymiser;
use Illuminate\Console\Command;

class AnonymiseLessonFeedbackCommand extends Command
{
    protected $signature = 'feedback:anonymise';

    protected $description = 'Remove company and person labels from lesson ratings after access has ended';

    public function handle(): int
    {
        $changed = LessonFeedbackAnonymiser::anonymiseEndedCompanies();

        $this->info($changed === 1
            ? 'Anonymised 1 rating.'
            : 'Anonymised '.$changed.' ratings.');

        return self::SUCCESS;
    }
}
