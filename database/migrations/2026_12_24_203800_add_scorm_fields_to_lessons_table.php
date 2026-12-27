<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lessons', function (Blueprint $table) {
            $table->string('scorm_version')->nullable()->after('provider');
            $table->string('scorm_launch_path')->nullable()->after('scorm_version');
            $table->string('scorm_disk_path')->nullable()->after('scorm_launch_path');
            $table->string('scorm_original_name')->nullable()->after('scorm_disk_path');
        });
    }

    public function down(): void
    {
        Schema::table('lessons', function (Blueprint $table) {
            $table->dropColumn([
                'scorm_version',
                'scorm_launch_path',
                'scorm_disk_path',
                'scorm_original_name',
            ]);
        });
    }
};
