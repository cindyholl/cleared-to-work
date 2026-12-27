<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->replaceUserForeign('memberships', 'user_id');
        $this->replaceUserForeign('assignments', 'user_id');
        $this->replaceUserForeign('assignments', 'assigned_by');
        $this->replaceUserForeign('lesson_progress', 'user_id');
        $this->replaceUserForeign('certificates', 'user_id');
        $this->replaceUserForeign('text_consents', 'user_id');
        $this->replaceUserForeign('training_messages', 'user_id');
        $this->replaceUserForeign('invitations', 'invited_by');
    }

    public function down(): void
    {
        $this->replaceUserForeign('memberships', 'user_id', cascade: true);
        $this->replaceUserForeign('assignments', 'user_id', cascade: true);
        $this->replaceUserForeign('assignments', 'assigned_by', cascade: true);
        $this->replaceUserForeign('lesson_progress', 'user_id', cascade: true);
        $this->replaceUserForeign('certificates', 'user_id', cascade: true);
        $this->replaceUserForeign('text_consents', 'user_id', cascade: true);
        $this->replaceUserForeign('training_messages', 'user_id', cascade: true);
        $this->replaceUserForeign('invitations', 'invited_by', cascade: true);
    }

    private function replaceUserForeign(string $table, string $column, bool $cascade = false): void
    {
        Schema::table($table, function (Blueprint $blueprint) use ($column, $cascade) {
            $blueprint->dropForeign([$column]);
            $foreign = $blueprint->foreign($column)->references('id')->on('users');

            if ($cascade) {
                $foreign->cascadeOnDelete();
            } else {
                $foreign->restrictOnDelete();
            }
        });
    }
};
