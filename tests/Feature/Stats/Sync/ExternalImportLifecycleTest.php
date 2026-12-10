<?php

namespace Tests\Feature\Stats\Sync;

use App\Jobs\Stats\SyncPlayersJob;
use App\Models\ExternalImportRun;
use App\Models\Season;
use App\Models\Team;
use App\Models\User;
use App\Services\Stats\Sync\PlayerSyncService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class ExternalImportLifecycleTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('terminalTransitions')]
    public function test_late_worker_cannot_replace_the_terminal_state(string $transition, string $status): void
    {
        $run = ExternalImportRun::start('czbasketball', Season::create(['name' => '2025/2026'])->id, null, 'player_sync_batch', null);
        $operator = $run->fresh();
        $operator->{$transition}();

        $run->updateProgress(3, 5);
        $run->finish(['imported_count' => 5, 'total_count' => 5]);
        $run->fail(new \RuntimeException('Late worker failure'));

        $this->assertSame($status, $run->fresh()->status);
        $this->assertSame($operator->finished_at->toDateTimeString(), $run->fresh()->finished_at->toDateTimeString());
        $this->assertNull($run->fresh()->imported_count);
    }

    public static function terminalTransitions(): array
    {
        return [
            ['cancel', 'cancelled'],
            ['skip', 'skipped'],
            ['markAsStuck', 'stuck'],
        ];
    }

    public function test_stale_checker_only_marks_inactive_running_candidates(): void
    {
        $season = Season::create(['name' => '2025/2026']);
        $this->travel(-31)->minutes();
        $abandoned = ExternalImportRun::start('czbasketball', $season->id, null, 'player_sync_batch', null);
        $resumed = ExternalImportRun::start('czbasketball', $season->id, null, 'player_detail', '1');
        $finished = ExternalImportRun::start('czbasketball', $season->id, null, 'match_detail', '2');
        $this->travelBack();

        $resumed->fresh()->updateProgress(label: 'Still processing');
        $finished->fresh()->finish();

        $this->assertFalse($resumed->markAsStuck());
        $this->assertFalse($finished->markAsStuck());
        $this->artisan('stats:check-stuck-syncs')->expectsOutput('Označeno běhů: 1.')->assertSuccessful();

        $this->assertSame('stuck', $abandoned->fresh()->status);
        $this->assertSame('running', $resumed->fresh()->status);
        $this->assertSame('success', $finished->fresh()->status);
        $this->assertTrue(collect(Schedule::events())->contains(
            fn ($event) => $event->description === 'stats:check-stuck-syncs'
                && $event->expression === '*/5 * * * *'
        ));
    }

    public function test_import_history_requires_manage_stats(): void
    {
        $season = Season::create(['name' => '2025/2026']);
        $run = ExternalImportRun::start('czbasketball', $season->id, null, 'player_sync_batch', null);
        $operator = User::factory()->create();
        $operator->givePermissionTo(Permission::findOrCreate('access_admin'));
        $operator->givePermissionTo(Permission::findOrCreate('manage_advanced_settings'));

        $operator = $this->with2FA($operator);
        $this->actingAs($operator);
        $this->confirm2FA($operator);
        $this->get('/admin/external-import-runs')->assertForbidden();

        $operator->givePermissionTo(Permission::findOrCreate('manage_stats'));
        $run->updateProgress(2, 4, 'Testovací hráč');
        $this->get('/admin/external-import-runs')->assertOk()->assertSeeText('Testovací hráč');
        $this->get('/admin/external-import-runs/'.$run->id)->assertOk();
    }

    public function test_the_queue_selects_each_mapped_player_once_by_player_team(): void
    {
        $season = Season::create(['name' => '2025/2026', 'is_active' => true]);
        $team = Team::create(['name' => ['cs' => 'Muži C'], 'slug' => 'muzi-c']);
        $player = User::factory()->create();
        $player->externalMappings()->create([
            'source_key' => 'czbasketball',
            'season_id' => $season->id,
            'entity_type' => 'player',
            'external_id' => '9999',
            'identity_key' => 'player:9999',
        ]);

        // The historical-profile migration removes this index on MySQL.
        Schema::table('player_profiles', fn (Blueprint $table) => $table->dropUnique(['user_id']));
        $player->playerProfiles()->create(['valid_to' => now()->subMonth(), 'is_active' => false]);
        $player->playerProfiles()->create(['is_active' => true])->teams()->attach($team);

        $sync = Mockery::mock(PlayerSyncService::class);
        $sync->shouldReceive('syncPlayer')->once()
            ->withArgs(fn (User $selected) => $selected->is($player))->andReturn(1);

        (new SyncPlayersJob(['team_id' => $team->id]))->handle($sync);
        $this->assertSame(1, ExternalImportRun::where('run_type', 'player_sync_batch')->sole()->imported_count);
    }

    public function test_queue_and_cli_do_not_open_concurrent_player_batches(): void
    {
        $season = Season::create(['name' => '2025/2026', 'is_active' => true]);
        $player = User::factory()->create();
        $player->externalMappings()->create([
            'source_key' => 'czbasketball',
            'season_id' => $season->id,
            'entity_type' => 'player',
            'external_id' => '9999',
            'identity_key' => 'player:9999',
        ]);

        $queuedService = Mockery::mock(PlayerSyncService::class);
        $queuedService->shouldReceive('syncPlayer')->once()->andReturn(1);
        $cliService = Mockery::mock(PlayerSyncService::class);
        $cliService->shouldReceive('syncPlayer')->once()->andReturnUsing(function () use ($queuedService) {
            (new SyncPlayersJob)->handle($queuedService);

            return 1;
        });
        $this->instance(PlayerSyncService::class, $cliService);

        $this->artisan('stats:sync-players')->assertSuccessful();
        $this->assertSame(1, ExternalImportRun::where('run_type', 'player_sync_batch')->count());

        (new SyncPlayersJob)->handle($queuedService);
        $this->assertSame(2, ExternalImportRun::where('run_type', 'player_sync_batch')->count());
    }
}
