<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('path_certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assignment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('learning_path_id')->constrained()->cascadeOnDelete();
            $table->string('signed_name');
            $table->timestamp('signed_at');
            $table->longText('terms_html');
            $table->json('lessons');
            $table->timestamps();

            $table->unique('assignment_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('path_certificates');
    }
};
