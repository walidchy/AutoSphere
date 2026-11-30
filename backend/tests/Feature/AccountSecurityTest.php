<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\AccountSecurityMail;
use App\Services\CustomerUpdates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AccountSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_notification_read_is_owned_by_the_recipient(): void
    {
        $recipient = User::factory()->create();
        CustomerUpdates::record($recipient->id, 'booking_requested', ['section' => 'booking', 'id' => 200]);
        $url = '/api/v1/account/notifications';
        $id = $this->actingAs($recipient)->getJson($url)->assertOk()->assertJsonPath('unread', 1)->json('data.0.id');
        $this->actingAs(User::factory()->create())->getJson($url)->assertOk()->assertJsonPath('unread', 0);
        $this->postJson($url.'/'.$id.'/read')->assertNotFound();
        $this->actingAs($recipient)->postJson($url.'/'.$id.'/read')->assertNoContent();
        $this->getJson($url)->assertOk()->assertJsonPath('unread', 0);
    }

    public function test_password_recovery_uses_single_use_tokens_and_generic_requests(): void
    {
        config(['autosphere.email_delivery' => true, 'autosphere.demo' => false, 'mail.default' => 'smtp']);
        Notification::fake();
        $user = User::factory()->create();
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.test'])->assertAccepted();
        $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertAccepted();
        Notification::assertSentTo($user, AccountSecurityMail::class);
        $token = Password::createToken($user);
        $data = [
            'email' => $user->email, 'token' => $token, 'password' => 'New sample password 1234',
            'password_confirmation' => 'New sample password 1234',
        ];
        $this->postJson('/api/v1/auth/reset-password', $data)->assertNoContent();
        $this->assertTrue(Hash::check($data['password'], $user->fresh()->password));
        $this->postJson('/api/v1/auth/reset-password', $data)->assertUnprocessable();
    }

    public function test_signed_verification_is_required_for_configured_customer_writes(): void
    {
        config(['autosphere.require_verified_email' => true]);
        $user = User::factory()->unverified()->create();
        $this->actingAs($user)->postJson('/api/v1/customer/support', ['subject' => 'A question', 'message' => 'I need help.'])->assertForbidden();
        $link = URL::temporarySignedRoute('account.email.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $this->get($link.'&extra=unexpected')->assertForbidden();
        $this->get($link)->assertRedirect('/sign-in?verified=1');
        $this->assertNotNull($user->refresh()->email_verified_at);
        $this->actingAs($user)->postJson('/api/v1/customer/support', ['subject' => 'A question', 'message' => 'I need help.'])->assertCreated();
    }

    public function test_cors_only_allows_the_configured_credentialed_origin(): void
    {
        config(['cors.allowed_origins' => ['https://market.example.test']]);
        $this->options('/api/v1/auth/me', [], [
            'Origin' => 'https://market.example.test', 'Access-Control-Request-Method' => 'GET',
        ])->assertNoContent()->assertHeader('Access-Control-Allow-Origin', 'https://market.example.test')
            ->assertHeader('Access-Control-Allow-Credentials', 'true');
        $untrusted = $this->options('/api/v1/auth/me', [], [
            'Origin' => 'https://unrelated.example.test', 'Access-Control-Request-Method' => 'GET',
        ])->assertNoContent();
        $this->assertNotSame('https://unrelated.example.test', $untrusted->headers->get('Access-Control-Allow-Origin'));
    }
}
