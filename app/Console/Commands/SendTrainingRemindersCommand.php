<?php

namespace App\Console\Commands;

use App\Support\TrainingMessenger;
use Illuminate\Console\Command;

class SendTrainingRemindersCommand extends Command
{
    protected $signature = 'training:remind';

    protected $description = 'Email and log text reminders for learning paths that are due soon';

    public function handle(TrainingMessenger $messenger): int
    {
        $sent = $messenger->sendDueReminders();

        $this->info($sent === 1
            ? 'Sent 1 reminder.'
            : 'Sent '.$sent.' reminders.');

        return self::SUCCESS;
    }
}
