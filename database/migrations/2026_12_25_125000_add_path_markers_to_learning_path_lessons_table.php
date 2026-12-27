<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('learning_path_lessons', function (Blueprint $table) {
            $table->dropUnique(['learning_path_id', 'lesson_id']);
            $table->dropForeign(['lesson_id']);
        });

        Schema::table('learning_path_lessons', function (Blueprint $table) {
            $table->unsignedBigInteger('lesson_id')->nullable()->change();
            $table->string('kind', 20)->default('lesson')->after('lesson_id');
            $table->string('title', 120)->nullable()->after('kind');
            $table->foreign('lesson_id')->references('id')->on('lessons')->cascadeOnDelete();
            $table->unique(['learning_path_id', 'lesson_id']);
        });
    }

    public function down(): void
    {
        Schema::table('learning_path_lessons', function (Blueprint $table) {
            $table->dropUnique(['learning_path_id', 'lesson_id']);
            $table->dropForeign(['lesson_id']);
            $table->dropColumn(['kind', 'title']);
        });

        Schema::table('learning_path_lessons', function (Blueprint $table) {
            $table->unsignedBigInteger('lesson_id')->nullable(false)->change();
            $table->foreign('lesson_id')->references('id')->on('lessons')->cascadeOnDelete();
            $table->unique(['learning_path_id', 'lesson_id']);
        });
    }
};
