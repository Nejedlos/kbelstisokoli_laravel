<?php

namespace Tests\Feature\Auth;

use App\Actions\Fortify\ResetUserPassword;
use App\Filament\Pages\Auth\RequestPasswordReset;
use App\Http\Responses\Auth\FailedPasswordResetLinkRequestResponse;
use App\Models\User;
use App\Notifications\Auth\ResetPasswordNotification;
use App\Notifications\Auth\UserInvitationNotification;
use App\Services\Auth\PasswordResetService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('pw-reset-ip:'.md5('127.0.0.1'));
    }

    public function test_critical_auth_emails_are_not_queued(): void
    {
        $this->assertNotInstanceOf(ShouldQueue::class, new ResetPasswordNotification('token'));
        $this->assertNotInstanceOf(ShouldQueue::class, new UserInvitationNotification('token'));
    }

    public function test_auth_emails_keep_their_action_link_without_logging_it(): void
    {
        $user = $this->createMember();
        $token = 'synthetic-mail-token';

        $logger = \Mockery::mock(LoggerInterface::class);
        $logger->shouldReceive('warning')->twice()
            ->withArgs(function (string $message, array $context) use ($user, $token): bool {
                $entry = $message.json_encode($context, JSON_THROW_ON_ERROR);

                return ! str_contains($entry, $token) && ! str_contains($entry, $user->email);
            });
        Log::shouldReceive('channel')->twice()->with('single')->andReturn($logger);

        foreach ([new ResetPasswordNotification($token), new UserInvitationNotification($token)] as $notification) {
            $this->assertStringContainsString($token, $notification->toMail($user)->actionUrl);
        }
    }

    public function test_performance_logging_uses_route_template_for_password_reset(): void
    {
        $token = 'synthetic-route-token';
        $email = 'synthetic-reset@example.test';
        $entries = [];
        Log::spy();
        Log::shouldReceive('info', 'warning')->andReturnUsing(function (string $message, array $context = []) use (&$entries): void {
            if (str_contains($message, 'Request: GET')) {
                $entries[] = $message.' '.$context['url'];
            }
        });

        $this->withHeader('X-Performance-Test-Key', config('app.key'))
            ->get(route('password.reset', ['token' => $token, 'email' => $email]))
            ->assertOk();

        $this->assertCount(1, $entries);
        $this->assertStringContainsString('{token}', $entries[0]);
        $this->assertStringNotContainsString($token, $entries[0]);
        $this->assertStringNotContainsString($email, $entries[0]);
    }

    public function test_filament_forgot_password_sends_email_for_existing_user()
    {
        Notification::fake();
        $email = 'admin-'.uniqid().'@example.com';
        $user = User::factory()->create(['email' => $email]);

        Livewire::test(RequestPasswordReset::class)
            ->set('data.email', $email)
            ->call('request')
            ->assertHasNoErrors();

        Notification::assertSentTo($user, ResetPasswordNotification::class);
    }

    public function test_filament_forgot_password_does_not_reveal_non_existing_user()
    {
        Notification::fake();
        $email = 'nonexisting-admin-'.uniqid().'@example.com';

        Livewire::test(RequestPasswordReset::class)
            ->set('data.email', $email)
            ->call('request')
            ->assertHasNoErrors();

        Notification::assertNothingSent();
    }

    public function test_password_reset_integrity_2fa()
    {
        $user = User::factory()->create([
            'two_factor_secret' => 'secret',
            'two_factor_confirmed_at' => now(),
        ]);

        app(ResetUserPassword::class)->reset($user, [
            'password' => 'NewPassword123456!',
            'password_confirmation' => 'NewPassword123456!',
        ]);

        $user->refresh();
        $this->assertEquals('secret', $user->two_factor_secret);
        $this->assertNotNull($user->two_factor_confirmed_at);
        $this->assertTrue(Hash::check('NewPassword123456!', $user->password));
    }

    public function test_fortify_failed_response_anti_enumeration()
    {
        $response = new FailedPasswordResetLinkRequestResponse(Password::INVALID_USER);

        // Pro JSON request by měl vrátit 200 a neutrální zprávu
        $request = request();
        $request->headers->set('Accept', 'application/json');

        $result = $response->toResponse($request);

        $this->assertEquals(200, $result->getStatusCode());

        $content = json_decode($result->getContent(), true);
        $this->assertEquals(__('passwords.sent'), $content['message']);
    }

    public function test_rate_limiting_logic()
    {
        $service = app(PasswordResetService::class);
        $email = 'throttle-'.uniqid().'@example.com';
        $emailHash = md5($email);
        $ipHash = md5(request()->ip());

        RateLimiter::clear("pw-reset-email-throttle:{$emailHash}");
        RateLimiter::clear("pw-reset-email:{$emailHash}");
        RateLimiter::clear("pw-reset-ip:{$ipHash}");

        // První pokus - OK
        $status = $service->sendResetLink($email);
        $this->assertEquals(Password::INVALID_USER, $status);

        // Druhý pokus okamžitě - Throttled
        try {
            $service->sendResetLink($email);
            $this->fail('ValidationException was not thrown');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('email', $e->errors());
            $this->assertStringContainsString('Počkejte prosím', $e->errors()['email'][0]);
            $this->assertStringContainsString('sekund', $e->errors()['email'][0]);
        }
    }
}
