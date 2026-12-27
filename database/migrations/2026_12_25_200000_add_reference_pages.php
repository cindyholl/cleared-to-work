<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lessons', function (Blueprint $table) {
            $table->mediumText('body')->nullable()->change();
        });

        Schema::table('starter_lessons', function (Blueprint $table) {
            $table->mediumText('body')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('lessons', function (Blueprint $table) {
            $table->text('body')->nullable()->change();
        });

        Schema::table('starter_lessons', function (Blueprint $table) {
            $table->text('body')->nullable()->change();
        });
    }
};
