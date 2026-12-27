<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('starter_paths', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->unsignedInteger('content_version')->default(1);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        Schema::create('starter_lessons', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('type');
            $table->text('body')->nullable();
            $table->unsignedInteger('content_version')->default(1);
            $table->timestamps();
        });

        Schema::create('starter_audio_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('starter_lesson_id')->constrained()->cascadeOnDelete();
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

        Schema::create('starter_audio_cues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('starter_audio_section_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('start_ms');
            $table->unsignedInteger('end_ms');
            $table->string('type');
            $table->text('content')->nullable();
            $table->string('image_path')->nullable();
            $table->unsignedInteger('position')->default(1);
            $table->timestamps();
        });

        Schema::create('starter_path_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('starter_path_id')->constrained()->cascadeOnDelete();
            $table->foreignId('starter_lesson_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 20)->default('lesson');
            $table->string('title', 120)->nullable();
            $table->unsignedSmallInteger('position');
            $table->timestamps();

            $table->unique(['starter_path_id', 'position']);
        });

        Schema::create('starter_path_removals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('starter_path_item_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'starter_path_item_id']);
        });

        Schema::table('learning_paths', function (Blueprint $table) {
            $table->boolean('is_starter')->default(false)->after('title');
            $table->foreignId('starter_path_id')->nullable()->after('is_starter')->constrained()->nullOnDelete();
        });

        Schema::table('lessons', function (Blueprint $table) {
            $table->boolean('locked')->default(false)->after('type');
            $table->foreignId('starter_lesson_id')->nullable()->after('locked')->constrained()->nullOnDelete();
        });

        Schema::table('learning_path_lessons', function (Blueprint $table) {
            $table->foreignId('starter_path_item_id')->nullable()->after('lesson_id')->constrained()->nullOnDelete();
        });

        Schema::table('audio_sections', function (Blueprint $table) {
            $table->foreignId('starter_audio_section_id')->nullable()->after('lesson_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('audio_sections', function (Blueprint $table) {
            $table->dropConstrainedForeignId('starter_audio_section_id');
        });

        Schema::table('learning_path_lessons', function (Blueprint $table) {
            $table->dropConstrainedForeignId('starter_path_item_id');
        });

        Schema::table('lessons', function (Blueprint $table) {
            $table->dropConstrainedForeignId('starter_lesson_id');
            $table->dropColumn('locked');
        });

        Schema::table('learning_paths', function (Blueprint $table) {
            $table->dropConstrainedForeignId('starter_path_id');
            $table->dropColumn('is_starter');
        });

        Schema::dropIfExists('starter_path_removals');
        Schema::dropIfExists('starter_path_items');
        Schema::dropIfExists('starter_audio_cues');
        Schema::dropIfExists('starter_audio_sections');
        Schema::dropIfExists('starter_lessons');
        Schema::dropIfExists('starter_paths');
    }
};
