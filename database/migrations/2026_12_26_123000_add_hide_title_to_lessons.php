<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('starter_lessons', function (Blueprint $table) {
            $table->boolean('hide_title')->default(false)->after('title');
        });

        Schema::table('lessons', function (Blueprint $table) {
            $table->boolean('hide_title')->default(false)->after('title');
        });
    }

    public function down(): void
    {
        Schema::table('starter_lessons', function (Blueprint $table) {
            $table->dropColumn('hide_title');
        });

        Schema::table('lessons', function (Blueprint $table) {
            $table->dropColumn('hide_title');
        });
    }
};
