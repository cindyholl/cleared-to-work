<?php

namespace Tests\Feature;

use App\Mail\EnquiryReceived;
use App\Models\Enquiry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class EnquiryTest extends TestCase
{
    use RefreshDatabase;

    public function test_enquiry_is_saved_and_emailed_without_creating_an_account(): void
    {
        Mail::fake();

        $this->from(route('home'))
            ->post(route('enquiries.store'), [
                'name' => 'Alex Rivera',
                'company' => 'Northwind Contracting',
                'email' => 'alex@example.com',
                'message' => 'We want a portal for our crew.',
                'source' => 'Get started',
            ])
            ->assertRedirect(route('home'))
            ->assertSessionHas('enquirySent', true);

        $this->assertDatabaseHas('enquiries', [
            'email' => 'alex@example.com',
            'company' => 'Northwind Contracting',
            'source' => 'Get started',
        ]);
        $this->assertSame(0, User::query()->count());
        $this->assertGuest();

        Mail::assertSent(EnquiryReceived::class, function (EnquiryReceived $mail) {
            return $mail->hasTo('hello@clearedtowork.ca')
                && $mail->enquiry->email === 'alex@example.com';
        });
    }

    public function test_enquiry_requires_name_company_and_email(): void
    {
        Mail::fake();

        $this->from(route('home'))
            ->post(route('enquiries.store'), [])
            ->assertRedirect(route('home'))
            ->assertSessionHasErrors(['name', 'company', 'email']);

        $this->assertSame(0, Enquiry::query()->count());
        Mail::assertNothingSent();
    }

    public function test_honeypot_enquiry_is_ignored(): void
    {
        Mail::fake();

        $this->from(route('home'))
            ->post(route('enquiries.store'), [
                'name' => 'Bot',
                'company' => 'Spam Co',
                'email' => 'bot@example.com',
                'website' => 'https://spam.example',
            ])
            ->assertRedirect(route('home'))
            ->assertSessionHas('enquirySent', true);

        $this->assertSame(0, Enquiry::query()->count());
        Mail::assertNothingSent();
    }
}
