<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->string('owner_phone')->nullable()->after('owner_name');
            $table->string('policy_records_email')->nullable()->after('policy_date');
        });

        Schema::create('module_completion_mails', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assignment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('learning_path_module_id')->constrained()->cascadeOnDelete();
            $table->foreignId('policy_signoff_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('pack');
            $table->string('status');
            $table->json('missing_fields')->nullable();
            $table->timestamp('held_notice_sent_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->unique(['assignment_id', 'learning_path_module_id'], 'module_completion_mails_once');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('module_completion_mails');

        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['owner_phone', 'policy_records_email']);
        });
    }
};
