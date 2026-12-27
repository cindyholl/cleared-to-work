<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->string('plan')->default('standard')->after('renewal_date');
            $table->string('billing_status')->default('not_started')->after('plan');
            $table->unsignedInteger('paid_seats')->default(0)->after('billing_status');
            $table->string('stripe_customer_id')->nullable()->after('paid_seats');
            $table->string('stripe_subscription_id')->nullable()->after('stripe_customer_id');
        });

        DB::table('companies')->where('subdomain', 'abate')->update([
            'plan' => 'founding',
        ]);

        foreach (DB::table('companies')->get(['id']) as $company) {
            $used = DB::table('memberships')
                ->where('company_id', $company->id)
                ->where('role', 'employee')
                ->count();

            DB::table('companies')->where('id', $company->id)->update([
                'paid_seats' => $used,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn([
                'plan',
                'billing_status',
                'paid_seats',
                'stripe_customer_id',
                'stripe_subscription_id',
            ]);
        });
    }
};
