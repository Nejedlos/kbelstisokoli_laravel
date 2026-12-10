<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

Artisan::command('telescope:clear {--all : Smazat úplně všechno}', function () {
    $this->info('Starting telescope entries maintenance...');
    $this->info('Memory peak usage: '.round(memory_get_peak_usage(true) / 1024 / 1024, 2).' MB');

    try {
        if (! Schema::hasTable('telescope_entries')) {
            $this->error('Table telescope_entries does not exist in database.');

            return;
        }

        $totalBefore = DB::table('telescope_entries')->count();
        $tagsBefore = DB::table('telescope_entries_tags')->count();

        $this->info("Current state: Total $totalBefore entries in main table.");
        $this->info("Tags table has $tagsBefore records.");

        if ($this->option('all')) {
            $this->warn('Force deleting ALL entries as requested by --all flag...');
            DB::table('telescope_entries')->delete();
            $this->info('All entries cleared.');
        } else {
            $oldEntries = DB::table('telescope_entries')
                ->where('created_at', '<', now()->subDay())
                ->count();

            $this->info("Entries older than 24h: $oldEntries.");

            if (isset(Artisan::all()['telescope:prune'])) {
                $this->info('Calling native telescope:prune command...');
                $this->call('telescope:prune');
            } else {
                $this->info('Native telescope:prune not found. Performing manual cleanup...');

                $deleted = DB::table('telescope_entries')
                    ->where('created_at', '<', now()->subDay())
                    ->delete();

                $this->info("Manual cleanup finished. Deleted $deleted entries.");
            }
        }

        $totalAfter = DB::table('telescope_entries')->count();
        $tagsAfter = DB::table('telescope_entries_tags')->count();

        $this->info('Maintenance complete.');
        $this->info("Final total entries: $totalAfter (Deleted: ".($totalBefore - $totalAfter).')');
        $this->info("Final tags count: $tagsAfter (Deleted tags: ".($tagsBefore - $tagsAfter).')');
        $this->info('Memory peak usage: '.round(memory_get_peak_usage(true) / 1024 / 1024, 2).' MB');

    } catch (Throwable $e) {
        $this->error('Telescope maintenance failed: '.$e->getMessage());
        Log::error('Telescope Clear Error: '.$e->getMessage(), [
            'exception' => $e,
            'trace' => $e->getTraceAsString(),
        ]);
    }
})->purpose('Prune old telescope entries (keeps last 24h or clears all with --all)');

use App\Jobs\Stats\SyncTeamSeasonJob;
use App\Models\ExternalTeamSeasonConfig;
use App\Services\System\ScheduledQueueWorker;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schedule;

// Pravidelný priming cache pro veřejný web (každých 30 minut)
Schedule::call(fn () => Artisan::call('page-cache:prime'))->name('page-cache:prime')->everyThirtyMinutes()->onOneServer();

// Jednorázový dávkový worker pro hosting bez trvalého queue procesu.
// Limity chrání HTTP cron před timeoutem, withoutOverlapping brání souběžným workerům.
Schedule::call(function (ScheduledQueueWorker $worker): void {
    $worker->run('default', [
        '--stop-when-empty' => true,
        '--max-jobs' => 25,
        '--max-time' => 120,
        '--tries' => 3,
    ]);
})
    ->name('queue-worker-maintenance')
    ->everyMinute()
    ->withoutOverlapping(13)
    ->onOneServer();

Schedule::call(fn () => Artisan::call('rsvp:reminders'))
    ->name('rsvp-reminders')
    ->everyFifteenMinutes()
    ->withoutOverlapping(10)
    ->onOneServer();
Schedule::call(fn (ScheduledQueueWorker $worker) => $worker->run('critical-mail', [
    '--queue' => 'critical-mail',
    '--stop-when-empty' => true,
    '--max-jobs' => 200,
    '--max-time' => 50,
    '--tries' => 5,
]))
    ->name('critical-mail-worker')
    ->everyMinute()
    ->withoutOverlapping(3)
    ->onOneServer();

Schedule::call(fn () => Artisan::call('season:renew'))
    ->name('season-renewal')
    ->yearlyOn(9, 1, '00:05')
    ->withoutOverlapping(60)
    ->onOneServer();

// Automatické čištění starých záznamů a jobů (každou noc)
Schedule::call(fn () => Artisan::call('queue:prune-failed', ['--hours' => 24]))->dailyAt('03:30')->name('queue-prune-failed');
Schedule::call(fn () => Artisan::call('model:prune'))->dailyAt('03:45')->name('model-prune');
Schedule::call(fn () => Artisan::call('telescope:clear'))->dailyAt('04:15')->name('telescope-clear');

// Hook pro smazání full-page cache při volání optimize:clear
Event::listen(CommandFinished::class, function (CommandFinished $event) {
    if ($event->command === 'optimize:clear') {
        Artisan::call('page-cache:clear', [], $event->output);
    }
});

Schedule::call(fn () => Artisan::call('seo:generate-sitemap'))->dailyAt('03:00');

Schedule::call(fn () => Artisan::call('stats:check-stuck-syncs'))
    ->name('stats:check-stuck-syncs')
    ->everyFiveMinutes()
    ->withoutOverlapping(5)
    ->onOneServer();

// Hloubková (excesivní) synchronizace historie hráčů - každou neděli ve 02:00
Schedule::call(fn () => Artisan::call('stats:sync-players', ['--excesive' => true]))->weeklyOn(0, '02:00');

// Zpracování DMARC reportů (každou hodinu)
Schedule::call(fn () => Artisan::call('dmarc:ingest'))->hourly()->name('dmarc-ingest');

// Audit duplicit bez slučování nebo mazání navázaných dat (každý den ve 4:00).
Schedule::call(fn () => Artisan::call('stats:cleanup-duplicates', ['--dry-run' => true]))
    ->dailyAt('04:00')
    ->name('match-duplicates-audit');

// Generování týdenní AI aktuality (každé pondělí v 8:00)
Schedule::call(fn () => Artisan::call('app:news:generate-weekly'))->weeklyOn(1, '08:00');

// Synchronizace výchozích týmů členů (každou hodinu)
Schedule::call(fn () => Artisan::call('app:sync-member-default-teams'))->hourly();

// Měsíční hloubková (excesivní) synchronizace všech historických sezón týmů (1. v měsíci v 1:00)
Schedule::call(function () {
    $configs = ExternalTeamSeasonConfig::where('is_enabled', true)->get();

    foreach ($configs as $config) {
        SyncTeamSeasonJob::dispatch($config->team_id, $config->season_id, ['excesive' => true]);
    }
})->monthlyOn(1, '01:00');
