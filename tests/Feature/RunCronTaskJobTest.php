<?php

namespace Tests\Feature;

use App\Jobs\RunCronTaskJob;
use App\Jobs\Stats\DiscoverSeasonsJob;
use App\Jobs\Stats\SyncPlayersJob;
use App\Jobs\Stats\SyncTeamSeasonJob;
use App\Models\CronTask;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class RunCronTaskJobTest extends TestCase
{
    public function test_it_marks_a_queue_level_failure_on_the_task_and_its_running_log(): void
    {
        $task = CronTask::create([
            'name' => 'Slow statistics import',
            'command' => 'stats:import',
            'expression' => '0 * * * *',
            'is_active' => true,
        ]);
        $log = $task->logs()->create([
            'started_at' => now()->subSeconds(5),
            'status' => 'running',
        ]);

        (new RunCronTaskJob($task))->failed(new RuntimeException('Worker timed out.'));

        $this->assertSame('failed', $task->fresh()->last_status);
        $this->assertSame('Worker timed out.', $task->fresh()->last_error_message);
        $this->assertSame('failed', $log->fresh()->status);
        $this->assertSame('Worker timed out.', str($log->fresh()->error_message)->before("\n")->toString());
        $this->assertNotNull($log->fresh()->finished_at);
    }

    public function test_it_uses_one_attempt_and_a_timeout_shorter_than_the_queue_retry_window(): void
    {
        $job = new RunCronTaskJob(CronTask::create([
            'name' => 'Queue configuration check',
            'command' => 'stats:import',
            'expression' => '0 * * * *',
            'is_active' => true,
        ]));

        $this->assertSame(1, $job->tries);
        $this->assertLessThan(config('queue.connections.database.retry_after'), $job->timeout);

        app('queue')->connection('database')->push($job);
        $payload = DB::table('jobs')->value('payload');
        $this->assertTrue(json_decode($payload, true, flags: JSON_THROW_ON_ERROR)['failOnTimeout']);

        foreach ([DiscoverSeasonsJob::class, SyncPlayersJob::class, SyncTeamSeasonJob::class] as $class) {
            $timeout = (new \ReflectionClass($class))->getDefaultProperties()['timeout'];
            $this->assertLessThan(config('queue.connections.database.retry_after'), $timeout);
        }
    }

    public function test_scheduled_player_import_gets_the_player_worker_timeout(): void
    {
        $task = CronTask::create([
            'name' => 'Scheduled player import',
            'command' => 'stats:sync-players --excesive',
            'expression' => '0 * * * *',
            'is_active' => true,
        ]);
        $job = new RunCronTaskJob($task);

        $this->assertSame(600, $job->timeout);
        $this->assertLessThan(config('queue.connections.database.retry_after'), $job->timeout);

        Artisan::shouldReceive('call')->once()->with('stats:sync-players --excesive --worker-timeout')->andReturn(0);
        Artisan::shouldReceive('output')->once()->andReturn('');
        $job->handle();
        $this->assertSame('success', $task->fresh()->last_status);
    }

    public function test_a_nonzero_command_exit_code_is_a_failed_cron_run(): void
    {
        $task = CronTask::create([
            'name' => 'Scheduled import',
            'command' => 'stats:import',
            'expression' => '0 * * * *',
            'is_active' => true,
        ]);
        Artisan::shouldReceive('call')->once()->with($task->command)->andReturn(1);
        Artisan::shouldReceive('output')->once()->andReturn('Import ended in an error.');

        (new RunCronTaskJob($task))->handle();

        $this->assertSame('failed', $task->fresh()->last_status);
        $this->assertStringContainsString('exit code 1', $task->fresh()->last_error_message);
        $this->assertSame('Import ended in an error.', $task->logs()->sole()->output);
    }
}
