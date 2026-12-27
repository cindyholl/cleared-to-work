<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('starter_quiz_questions', function (Blueprint $table) {
            $table->text('feedback')->nullable()->after('accepted_answers');
            $table->string('image_path')->nullable()->after('feedback');
            $table->json('spots')->nullable()->after('image_path');
        });

        Schema::table('lesson_quiz_questions', function (Blueprint $table) {
            $table->text('feedback')->nullable()->after('accepted_answers');
            $table->string('image_path')->nullable()->after('feedback');
            $table->json('spots')->nullable()->after('image_path');
        });
    }

    public function down(): void
    {
        Schema::table('lesson_quiz_questions', function (Blueprint $table) {
            $table->dropColumn(['feedback', 'image_path', 'spots']);
        });

        Schema::table('starter_quiz_questions', function (Blueprint $table) {
            $table->dropColumn(['feedback', 'image_path', 'spots']);
        });
    }
};
