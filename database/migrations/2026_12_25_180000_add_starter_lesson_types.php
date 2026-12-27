<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('starter_lessons', function (Blueprint $table) {
            $table->string('url')->nullable()->after('body');
            $table->string('provider')->nullable()->after('url');
            $table->string('scorm_version')->nullable()->after('provider');
            $table->string('scorm_launch_path')->nullable()->after('scorm_version');
            $table->string('scorm_disk_path')->nullable()->after('scorm_launch_path');
            $table->string('scorm_original_name')->nullable()->after('scorm_disk_path');
        });

        Schema::create('starter_quiz_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('starter_lesson_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->string('kind');
            $table->text('prompt');
            $table->json('choices')->nullable();
            $table->unsignedTinyInteger('correct_index')->nullable();
            $table->json('accepted_answers')->nullable();
            $table->timestamps();
        });

        Schema::table('lesson_quiz_questions', function (Blueprint $table) {
            $table->foreignId('starter_quiz_question_id')
                ->nullable()
                ->after('lesson_id')
                ->constrained('starter_quiz_questions')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('lesson_quiz_questions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('starter_quiz_question_id');
        });

        Schema::dropIfExists('starter_quiz_questions');

        Schema::table('starter_lessons', function (Blueprint $table) {
            $table->dropColumn([
                'url',
                'provider',
                'scorm_version',
                'scorm_launch_path',
                'scorm_disk_path',
                'scorm_original_name',
            ]);
        });
    }
};
