<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scorm_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assignment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('learning_path_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lesson_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->json('cmi');
            $table->string('lesson_status')->nullable();
            $table->decimal('score', 8, 2)->nullable();
            $table->timestamps();

            $table->unique(['assignment_id', 'lesson_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scorm_sessions');
    }
};
