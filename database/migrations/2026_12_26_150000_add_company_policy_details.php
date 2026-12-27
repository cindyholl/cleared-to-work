<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->string('owner_name')->nullable()->after('eyewash_location');
            $table->string('safety_rep')->nullable()->after('owner_name');
            $table->string('first_aid')->nullable()->after('safety_rep');
            $table->date('policy_date')->nullable()->after('first_aid');
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['owner_name', 'safety_rep', 'first_aid', 'policy_date']);
        });
    }
};
