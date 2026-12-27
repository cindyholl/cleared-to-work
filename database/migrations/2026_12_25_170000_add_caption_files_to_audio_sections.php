<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audio_sections', function (Blueprint $table) {
            $table->string('captions_path')->nullable()->after('cover_path');
            $table->string('captions_original_name')->nullable()->after('captions_path');
        });

        Schema::table('starter_audio_sections', function (Blueprint $table) {
            $table->string('captions_path')->nullable()->after('cover_path');
            $table->string('captions_original_name')->nullable()->after('captions_path');
        });
    }

    public function down(): void
    {
        Schema::table('audio_sections', function (Blueprint $table) {
            $table->dropColumn(['captions_path', 'captions_original_name']);
        });

        Schema::table('starter_audio_sections', function (Blueprint $table) {
            $table->dropColumn(['captions_path', 'captions_original_name']);
        });
    }
};
