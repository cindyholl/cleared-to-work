<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('automated_email_sends', function (Blueprint $table) {
            $table->id();
            $table->string('kind');
            $table->string('recipient');
            $table->string('subject');
            $table->string('company_name')->nullable();
            $table->timestamp('sent_at');
            $table->timestamps();
        });

        $rows = DB::table('module_completion_mails')->orderBy('id')->get();

        foreach ($rows as $row) {
            $company = DB::table('companies')->where('id', $row->company_id)->first();
            $user = DB::table('users')->where('id', $row->user_id)->first();

            if ($company === null || $user === null) {
                continue;
            }

            if ($row->held_notice_sent_at !== null && is_string($company->contact_email) && $company->contact_email !== '') {
                DB::table('automated_email_sends')->insert([
                    'kind' => 'module-held',
                    'recipient' => $company->contact_email,
                    'subject' => $company->name.': a module email is waiting',
                    'company_name' => $company->name,
                    'sent_at' => $row->held_notice_sent_at,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            if ($row->status !== 'sent' || $row->sent_at === null) {
                continue;
            }

            DB::table('automated_email_sends')->insert([
                'kind' => $row->pack === 2 ? 'module-2-congrats' : 'module-1-congrats',
                'recipient' => $user->email,
                'subject' => 'You made it through Module '.$row->pack,
                'company_name' => $company->name,
                'sent_at' => $row->sent_at,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $records = is_string($company->policy_records_email) && $company->policy_records_email !== ''
                ? $company->policy_records_email
                : $company->contact_email;

            if (is_string($records) && $records !== '') {
                DB::table('automated_email_sends')->insert([
                    'kind' => 'signed-policy-copy',
                    'recipient' => $records,
                    'subject' => $user->name.' signed the policy',
                    'company_name' => $company->name,
                    'sent_at' => $row->sent_at,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('automated_email_sends');
    }
};
