<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('memberships', function (Blueprint $table) {
            $table->string('mobile', 32)->nullable()->after('is_active');
        });

        $users = DB::table('users')
            ->whereNotNull('mobile')
            ->where('mobile', '!=', '')
            ->get(['id', 'mobile']);

        foreach ($users as $user) {
            $memberships = DB::table('memberships')
                ->where('user_id', $user->id)
                ->get(['id', 'company_id']);

            if ($memberships->count() === 1) {
                DB::table('memberships')
                    ->where('id', $memberships->first()->id)
                    ->update(['mobile' => $user->mobile]);

                continue;
            }

            $companyIds = DB::table('text_consents')
                ->where('user_id', $user->id)
                ->pluck('company_id');

            DB::table('memberships')
                ->where('user_id', $user->id)
                ->whereIn('company_id', $companyIds)
                ->update(['mobile' => $user->mobile]);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('mobile');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('mobile', 32)->nullable()->after('email');
        });

        $memberships = DB::table('memberships')
            ->whereNotNull('mobile')
            ->where('mobile', '!=', '')
            ->orderBy('id')
            ->get(['user_id', 'mobile']);

        foreach ($memberships as $membership) {
            DB::table('users')
                ->where('id', $membership->user_id)
                ->whereNull('mobile')
                ->update(['mobile' => $membership->mobile]);
        }

        Schema::table('memberships', function (Blueprint $table) {
            $table->dropColumn('mobile');
        });
    }
};
