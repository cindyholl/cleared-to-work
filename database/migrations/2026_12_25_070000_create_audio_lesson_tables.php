<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lessons', function (Blueprint $table) {
            $table->unsignedInteger('content_version')->default(1)->after('type');
        });

        Schema::table('lesson_progress', function (Blueprint $table) {
            $table->decimal('score', 5, 2)->nullable()->after('recorded_by');
            $table->unsignedInteger('content_version')->nullable()->after('score');
        });

        Schema::create('audio_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lesson_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->string('title');
            $table->string('audio_path')->nullable();
            $table->string('audio_original_name')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('cover_path')->nullable();
            $table->string('background_path')->nullable();
            $table->text('transcript')->nullable();
            $table->boolean('phone_needed')->default(false);
            $table->text('recap')->nullable();
            $table->timestamps();
        });

        Schema::create('audio_cues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('audio_section_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('start_ms');
            $table->unsignedInteger('end_ms');
            $table->string('type');
            $table->text('content')->nullable();
            $table->string('image_path')->nullable();
            $table->unsignedInteger('position')->default(1);
            $table->timestamps();
        });

        Schema::create('audio_quiz_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('audio_section_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->text('prompt');
            $table->json('choices');
            $table->unsignedTinyInteger('correct_index');
            $table->timestamps();
        });

        Schema::create('audio_section_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assignment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('learning_path_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lesson_id')->constrained()->cascadeOnDelete();
            $table->foreignId('audio_section_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position_ms')->default(0);
            $table->unsignedInteger('furthest_ms')->default(0);
            $table->json('played_ranges')->nullable();
            $table->timestamp('transcript_confirmed_at')->nullable();
            $table->timestamp('phone_needed_viewed_at')->nullable();
            $table->decimal('quiz_score', 5, 2)->nullable();
            $table->timestamp('quiz_passed_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['assignment_id', 'audio_section_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audio_section_progress');
        Schema::dropIfExists('audio_quiz_questions');
        Schema::dropIfExists('audio_cues');
        Schema::dropIfExists('audio_sections');

        Schema::table('lesson_progress', function (Blueprint $table) {
            $table->dropColumn(['score', 'content_version']);
        });

        Schema::table('lessons', function (Blueprint $table) {
            $table->dropColumn('content_version');
        });
    }
};
