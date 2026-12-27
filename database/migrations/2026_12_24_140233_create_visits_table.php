<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visits', function (Blueprint $table) {
            $table->id();
            $table->string('path');
            $table->string('device', 20);
            $table->string('referrer')->nullable();
            $table->timestamp('visited_at');
            $table->index('visited_at');
            $table->index('path');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visits');
    }
};
