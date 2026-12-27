<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('learning_path_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assigned_by')->constrained('users')->cascadeOnDelete();
            $table->date('due_date')->nullable();
            $table->unsignedSmallInteger('repeat_number')->default(1);
            $table->timestamps();

            $table->unique(['learning_path_id', 'user_id', 'repeat_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assignments');
    }
};
