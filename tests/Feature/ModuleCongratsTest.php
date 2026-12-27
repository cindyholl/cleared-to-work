<?php

namespace Tests\Feature;

use App\Mail\ModuleCongratsMail;
use App\Mail\ModuleEmailHeldMail;
use App\Mail\SignedPolicyCopyMail;
use App\Models\Assignment;
use App\Models\Company;
use App\Models\LearningPath;
use App\Models\LearningPathLesson;
use App\Models\LearningPathModule;
use App\Models\Lesson;
use App\Models\Membership;
use App\Models\ModuleCompletionMail;
use App\Models\User;
use App\Support\ModulePdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ModuleCongratsTest extends TestCase
{
    use RefreshDatabase;

    public function test_contact_sheets_stay_on_one_page(): void
    {
        $long = 'Beside the loading dock, past the yellow cage and the spare pallets';

        $moduleOne = ModulePdf::contactSheet(1, [
            'company_name' => 'Abate and Associates',
            'learner_name' => 'Avery Singh',
            'completed_date' => '26 December 2026',
            'contact_role' => 'Supervisor',
            'contact_name' => 'Morgan Ellis',
            'contact_phone' => '555-0148',
            'owner_name' => 'Riley Chen, owner',
            'owner_phone' => '555-0199',
            'safety_rep' => 'Jordan Hale, 555-0172',
            'first_aid' => 'Sam Ortiz, kit in the lunch room',
        ]);

        $moduleTwo = ModulePdf::contactSheet(2, [
            'company_name' => 'Abate and Associates',
            'learner_name' => 'Avery Singh',
            'completed_date' => '26 December 2026',
            'contact_role' => 'Supervisor',
            'contact_name' => 'Morgan Ellis',
            'contact_phone' => '555-0148',
            'sds_location' => $long,
            'eyewash_location' => $long,
            'first_aid' => 'Sam Ortiz, kit in the lunch room',
        ]);

        $this->assertStringStartsWith('%PDF', $moduleOne);
        $this->assertStringStartsWith('%PDF', $moduleTwo);
        $this->assertSame(1, ModulePdf::pageCount($moduleOne));
        $this->assertSame(1, ModulePdf::pageCount($moduleTwo));
    }

    public function test_signing_a_finished_module_emails_the_learner_and_the_company(): void
    {
        Mail::fake();
        [$company, $employee, $path, $note, $policy, $assignment] = $this->readyModule('Worker Health And Safety Awareness');

        $this->finishAndSign($employee, $company, $path, $note, $policy);

        Mail::assertSent(ModuleCongratsMail::class, function (ModuleCongratsMail $mail) use ($employee, $company) {
            return $mail->hasTo($employee->email)
                && $mail->pack === 1
                && count($mail->attachments()) === 2
                && str_contains($mail->emailHtml, 'Hi Avery')
                && str_contains($mail->emailHtml, $company->name)
                && ! str_contains($mail->emailHtml, '[[');
        });
        Mail::assertSent(SignedPolicyCopyMail::class, fn (SignedPolicyCopyMail $mail) => $mail->hasTo($company->contact_email));
        Mail::assertNotSent(ModuleEmailHeldMail::class);

        $this->assertSame(ModuleCompletionMail::STATUS_SENT, ModuleCompletionMail::query()->first()?->status);

        $this->actingAs($employee)
            ->post(route('companies.lessons.policy.sign', [$company, $policy, 'path' => $path->id]), [
                'signature' => $this->signature(),
            ])
            ->assertRedirect();

        Mail::assertSent(ModuleCongratsMail::class, 1);
        $this->assertNotNull($assignment->id);
    }

    public function test_a_missing_field_holds_the_email_until_the_company_saves_it(): void
    {
        Mail::fake();
        [$company, $employee, $path, $note, $policy] = $this->readyModule('Worker Health And Safety Awareness', [
            'owner_phone' => null,
        ]);

        $this->finishAndSign($employee, $company, $path, $note, $policy);

        Mail::assertSent(ModuleEmailHeldMail::class, function (ModuleEmailHeldMail $mail) use ($company) {
            return $mail->hasTo($company->contact_email)
                && in_array('Owner phone', $mail->missing, true);
        });
        Mail::assertNotSent(ModuleCongratsMail::class);
        $this->assertSame(ModuleCompletionMail::STATUS_HELD, ModuleCompletionMail::query()->first()?->status);

        $admin = User::query()->where('email', 'admin-'.$company->id.'@example.com')->firstOrFail();

        $this->actingAs($admin)
            ->post(route('companies.policy-details.update', $company), [
                'owner_name' => 'Riley Chen',
                'owner_phone' => '555-0199',
                'safety_rep' => 'Jordan Hale',
                'first_aid' => 'Sam Ortiz',
                'policy_date' => '2026-12-26',
            ])
            ->assertRedirect();

        Mail::assertSent(ModuleCongratsMail::class, 1);
        $this->assertSame(ModuleCompletionMail::STATUS_SENT, ModuleCompletionMail::query()->first()?->status);
    }

    public function test_signed_policies_can_go_to_the_policy_records_email(): void
    {
        Mail::fake();
        [$company, $employee, $path, $note, $policy] = $this->readyModule('Worker Health And Safety Awareness', [
            'policy_records_email' => 'records@example.com',
        ]);

        $this->finishAndSign($employee, $company, $path, $note, $policy);

        Mail::assertSent(SignedPolicyCopyMail::class, fn (SignedPolicyCopyMail $mail) => $mail->hasTo('records@example.com'));
        Mail::assertNotSent(SignedPolicyCopyMail::class, fn (SignedPolicyCopyMail $mail) => $mail->hasTo($company->contact_email));
    }

    public function test_a_whmis_module_sends_the_module_2_email(): void
    {
        Mail::fake();
        [$company, $employee, $path, $note, $policy] = $this->readyModule('WHMIS');

        $this->finishAndSign($employee, $company, $path, $note, $policy);

        Mail::assertSent(ModuleCongratsMail::class, fn (ModuleCongratsMail $mail) => $mail->pack === 2 && $mail->hasTo($employee->email));
    }

    public function test_company_admin_can_save_owner_phone_and_policy_records_email(): void
    {
        [$company, , , $admin] = $this->people();

        $this->actingAs($admin)
            ->from(route('companies.branding.edit', $company))
            ->post(route('companies.policy-details.update', $company), [
                'owner_name' => 'Riley Chen',
                'owner_phone' => '555-0199',
                'safety_rep' => 'Jordan Hale',
                'first_aid' => 'Sam Ortiz',
                'policy_date' => '2026-12-26',
                'policy_records_email' => 'records@example.com',
            ])
            ->assertRedirect(route('companies.branding.edit', $company));

        $company->refresh();

        $this->assertSame('555-0199', $company->owner_phone);
        $this->assertSame('records@example.com', $company->policy_records_email);
    }

    /**
     * @param  array<string, mixed>  $companyFields
     * @return array{0: Company, 1: User, 2: LearningPath, 3: Lesson, 4: Lesson, 5: Assignment}
     */
    private function readyModule(string $title, array $companyFields = []): array
    {
        [$company, $employee, , $admin] = $this->people($companyFields);

        $path = LearningPath::query()->create([
            'company_id' => $company->id,
            'title' => 'Ontario Starter Path',
            'is_starter' => true,
        ]);
        $module = LearningPathModule::query()->create([
            'company_id' => $company->id,
            'learning_path_id' => $path->id,
            'title' => $title,
            'position' => 1,
        ]);
        $note = Lesson::factory()->create([
            'company_id' => $company->id,
            'title' => 'Closing note',
            'type' => Lesson::TYPE_TEXT,
            'body' => '<p>You finished the lessons.</p>',
        ]);
        $policy = Lesson::factory()->create([
            'company_id' => $company->id,
            'title' => 'Our Policies & Procedures',
            'type' => Lesson::TYPE_POLICY,
            'body' => '<p>Follow the rules at [[company_name]].</p>',
        ]);

        LearningPathLesson::query()->create([
            'company_id' => $company->id,
            'learning_path_id' => $path->id,
            'learning_path_module_id' => $module->id,
            'lesson_id' => $note->id,
            'kind' => LearningPathLesson::KIND_LESSON,
            'position' => 1,
        ]);
        LearningPathLesson::query()->create([
            'company_id' => $company->id,
            'learning_path_id' => $path->id,
            'learning_path_module_id' => $module->id,
            'lesson_id' => $policy->id,
            'kind' => LearningPathLesson::KIND_LESSON,
            'position' => 2,
        ]);

        $assignment = Assignment::query()->create([
            'company_id' => $company->id,
            'learning_path_id' => $path->id,
            'user_id' => $employee->id,
            'assigned_by' => $admin->id,
            'repeat_number' => 1,
        ]);

        return [$company, $employee, $path, $note, $policy, $assignment];
    }

    private function finishAndSign(User $employee, Company $company, LearningPath $path, Lesson $note, Lesson $policy): void
    {
        $this->actingAs($employee)
            ->post(route('companies.lessons.complete', [$company, $note]), [
                'path' => $path->id,
            ])
            ->assertRedirect();

        $this->actingAs($employee)
            ->post(route('companies.lessons.policy.read', [$company, $policy, 'path' => $path->id]))
            ->assertRedirect();

        $this->actingAs($employee)
            ->post(route('companies.lessons.policy.sign', [$company, $policy, 'path' => $path->id]), [
                'signature' => $this->signature(),
            ])
            ->assertRedirect();
    }

    private function signature(): string
    {
        $image = imagecreatetruecolor(240, 80);
        $white = imagecolorallocate($image, 255, 255, 255);
        $ink = imagecolorallocate($image, 17, 24, 39);
        imagefilledrectangle($image, 0, 0, 239, 79, $white);
        imageline($image, 20, 50, 200, 30, $ink);
        ob_start();
        imagepng($image);

        return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }

    /**
     * @param  array<string, mixed>  $companyFields
     * @return array{0: Company, 1: User, 2: User, 3: User}
     */
    private function people(array $companyFields = []): array
    {
        $company = Company::factory()->create(array_merge([
            'name' => 'Abate and Associates',
            'subdomain' => 'abate',
            'contact_email' => 'abate-admin@example.com',
            'contact_role' => 'supervisor',
            'contact_name' => 'Morgan Ellis',
            'contact_phone' => '555-0148',
            'owner_name' => 'Riley Chen',
            'owner_phone' => '555-0199',
            'safety_rep' => 'Jordan Hale',
            'first_aid' => 'Sam Ortiz',
            'policy_date' => '2026-12-26',
            'sds_location' => 'Binder in the lunch room',
            'eyewash_location' => 'Beside the loading dock',
            'billing_status' => Company::BILLING_CURRENT,
            'paid_seats' => 5,
        ], $companyFields));

        $admin = User::factory()->create([
            'email' => 'admin-'.$company->id.'@example.com',
        ]);
        $employee = User::factory()->create([
            'name' => 'Avery Singh',
            'email' => 'avery@example.com',
        ]);

        Membership::factory()->admin()->create([
            'company_id' => $company->id,
            'user_id' => $admin->id,
        ]);
        Membership::factory()->create([
            'company_id' => $company->id,
            'user_id' => $employee->id,
        ]);

        return [$company, $employee, $admin, $admin];
    }
}
