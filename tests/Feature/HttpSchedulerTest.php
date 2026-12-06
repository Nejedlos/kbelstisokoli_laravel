<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class HttpSchedulerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.schedule_token' => 'scheduler-test-token',
            'app.schedule_http_enabled' => true,
            'cache.stores.file' => ['driver' => 'array'],
        ]);
    }

    public function test_a_successful_run_records_a_heartbeat_without_matching_console_text(): void
    {
        $output = "2026-12-06 09:00:00 Running [queue-worker-maintenance]\n";
        Artisan::shouldReceive('call')->once()->with('schedule:run')->andReturn(0);
        Artisan::shouldReceive('output')->once()->andReturn($output);
        Log::spy();
        $timeLimit = ini_get('max_execution_time');

        $this->getJson('/system/schedule/scheduler-test-token?json=1')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('heartbeat.success', true)
            ->assertJsonPath('output', $output);

        $this->assertSame($timeLimit, ini_get('max_execution_time'));
        $this->assertNotNull(Cache::get('scheduler_heartbeat'));
        $this->assertNotNull(Cache::store('file')->get('scheduler_heartbeat'));
        Log::shouldNotHaveReceived('warning', fn (string $message): bool => str_contains($message, 'heartbeat'));
    }

    public function test_a_failed_invocation_does_not_update_the_heartbeat(): void
    {
        Artisan::shouldReceive('call')->once()->with('schedule:run')->andReturn(1);
        Artisan::shouldReceive('output')->once()->andReturn('Scheduler unavailable');

        $this->getJson('/system/schedule/scheduler-test-token')
            ->assertInternalServerError()
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('heartbeat.success', false);

        $this->assertNull(Cache::get('scheduler_heartbeat'));
        $this->assertNull(Cache::store('file')->get('scheduler_heartbeat'));
    }

    public function test_cli_mode_never_runs_artisan_from_the_http_route(): void
    {
        config([
            'app.schedule_http_enabled' => false,
            'system.cron.token' => 'legacy-scheduler-test-token',
        ]);
        Artisan::shouldReceive('call')->never();

        $this->getJson('/system/schedule/wrong-token')->assertForbidden();
        $this->getJson('/system/schedule/scheduler-test-token')->assertNoContent();
        $this->getJson('/system/cron/run?token=wrong-token')->assertUnauthorized();
        $this->getJson('/system/cron/run?token=legacy-scheduler-test-token')->assertNoContent();

        $this->assertNull(Cache::get('scheduler_heartbeat'));
    }

    public function test_performance_log_omits_the_scheduler_token_and_query_parameters(): void
    {
        config(['app.schedule_http_enabled' => false]);
        Log::spy();
        $entry = null;
        Log::shouldReceive('info', 'warning')->andReturnUsing(function (string $message, array $context = []) use (&$entry): void {
            if (str_contains($message, 'Request: GET')) {
                $entry = [$message, $context['url']];
            }
        });

        $this->withHeader('X-Performance-Test-Key', config('app.key'))
            ->get('/system/schedule/scheduler-test-token?json=1')
            ->assertNoContent();

        $this->assertNotNull($entry);
        $this->assertStringContainsString('system/schedule/{token}', $entry[0]);
        $this->assertStringEndsWith('/system/schedule/{token}', $entry[1]);
    }
}
