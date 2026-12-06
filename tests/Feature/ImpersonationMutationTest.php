<?php

namespace Tests\Feature;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class ImpersonationMutationTest extends TestCase
{
    public function test_get_requests_do_not_change_authenticated_identity(): void
    {
        $admin = $this->with2FA($this->createAdmin());
        $member = $this->createMember();
        $this->actingAs($admin);
        $this->confirm2FA($admin);

        $this->get(route('admin.impersonate.start', $member->id))->assertClientError();
        $this->get(route('admin.impersonate.stop'))->assertClientError();
        $this->assertAuthenticatedAs($admin);
    }

    public function test_authorized_post_switches_and_restores_identity_without_logging_session_ids(): void
    {
        $admin = $this->with2FA($this->createAdmin());
        $member = $this->createMember();
        $this->actingAs($admin);
        $this->confirm2FA($admin);
        Log::spy();
        Log::shouldReceive('channel')->andReturnSelf();

        $this->post(route('admin.impersonate.start', $member->id))
            ->assertRedirect(route('member.dashboard'))->assertSessionHas('impersonated_by', $admin->id);
        $this->assertAuthenticatedAs($member);

        foreach (['Impersonate.start.attempt', 'Impersonate.start.success'] as $event) {
            Log::shouldHaveReceived('info')->withArgs(function ($message, $context) use ($event) {
                return $message === $event
                    && ! array_key_exists('session_id', $context)
                    && ! array_key_exists('new_session_id', $context);
            })->once();
        }

        $this->post(route('admin.impersonate.stop'))
            ->assertRedirect(route('filament.admin.pages.dashboard'))->assertSessionMissing('impersonated_by');
        $this->assertAuthenticatedAs($admin);
    }

    public function test_post_requires_request_forgery_protection(): void
    {
        $this->app->bind(PreventRequestForgery::class, function ($app) {
            return new class($app, $app['encrypter']) extends PreventRequestForgery
            {
                protected function runningUnitTests()
                {
                    return false;
                }
            };
        });
        $admin = $this->with2FA($this->createAdmin());
        $member = $this->createMember();
        $this->actingAs($admin);
        $this->confirm2FA($admin);
        $this->withSession(['_token' => 'test-only-csrf-token']);

        $this->post(route('admin.impersonate.start', $member->id))->assertStatus(419);
        $this->assertAuthenticatedAs($admin);

        $this->actingAs($member)->withSession(['impersonated_by' => $admin->id]);
        $this->post(route('admin.impersonate.stop'))->assertStatus(419);
        $this->assertAuthenticatedAs($member);
    }

    public function test_member_cannot_start_impersonation(): void
    {
        $member = $this->createMember();
        $other = $this->createMember();

        $this->actingAs($member)->post(route('admin.impersonate.start', $other->id))
            ->assertRedirect()->assertSessionHas('error');
        $this->assertAuthenticatedAs($member);
        $this->assertFalse(session()->has('impersonated_by'));
    }
}
