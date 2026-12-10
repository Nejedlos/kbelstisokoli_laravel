<?php

namespace App\Jobs\Stats;

use App\Models\User;
use App\Services\Stats\Sync\PlayerSyncBatch;
use App\Services\Stats\Sync\PlayerSyncService;
use App\Services\Support\ConsoleService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\FailOnTimeout;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

#[FailOnTimeout]
class SyncPlayersJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const TIMEOUT_SECONDS = 600;

    public $timeout = self::TIMEOUT_SECONDS;

    /**
     * Create a new job instance.
     */
    public function __construct(
        protected array $options = []
    ) {}

    public function retryUntil(): ?\DateTimeInterface
    {
        return isset($this->options['retry_until'])
            ? now()->setTimestamp($this->options['retry_until'])
            : null;
    }

    /**
     * Execute the job.
     */
    public function handle(PlayerSyncService $syncService): void
    {
        ConsoleService::log('Spouštím hromadnou synchronizaci hráčů...');

        $query = User::query();

        // Filtrujeme pouze ty, kteří mají externí mapování na czbasketball
        $query->whereHas('externalMappings', function ($q) {
            $q->where('source_key', 'czbasketball');
        });

        // A player can have historical profiles. Sort users without joining
        // those rows so that each external identity is processed only once.
        $query->withMin('playerProfiles as oldest_profile_updated_at', 'updated_at')
            ->orderBy('oldest_profile_updated_at')
            ->orderBy('users.id');

        if ($userId = ($this->options['user_id'] ?? null)) {
            $query->where('users.id', $userId);
        }

        if ($teamId = ($this->options['team_id'] ?? null)) {
            $query->whereHas('playerProfiles.teams', function ($q) use ($teamId) {
                $q->where('teams.id', $teamId);
            });
        }

        if (isset($this->options['remaining_user_ids'])) {
            $query->whereKey($this->options['remaining_user_ids']);
        }

        $users = $query->get();

        if ($users->isEmpty()) {
            ConsoleService::log('Nebyli nalezeni žádní hráči k synchronizaci.', 'warning');

            return;
        }

        ConsoleService::log("Nalezeno {$users->count()} hráčů k synchronizaci.");

        $batch = app(PlayerSyncBatch::class);
        $batchRun = $batch->start($this->options['team_id'] ?? null, $this->options['excesive'] ?? false, [
            'player_sync' => [
                'remaining_user_ids' => $users->modelKeys(),
                'force' => $this->options['force'] ?? false,
                'excesive' => $this->options['excesive'] ?? true,
                'previous_run_id' => $this->options['previous_run_id'] ?? null,
                'recovery_attempt' => $this->options['recovery_attempt'] ?? 0,
            ],
        ]);
        if (! $batchRun) {
            ConsoleService::log(__('admin.resources.external_import_run.messages.batch_running'), 'warning');
            if ($this->retryUntil()) {
                $this->release(60);
            }

            return;
        }

        ConsoleService::resetStop();
        $batchRun->updateProgress(0, $users->count(), 'Inicializace hromadné synchronizace...');

        $successCount = 0;
        $currentIndex = 0;
        foreach ($users as $user) {
            $currentIndex++;
            if (ConsoleService::isStopped() || $batchRun->wasInterrupted()) {
                ConsoleService::log('Synchronizace přerušena (stop flag nebo zrušeno/přeskočeno uživatelem).', 'warning');
                if (ConsoleService::isStopped()) {
                    $batchRun->cancel('Zrušeno uživatelem nebo stop flagem.');
                }
                break;
            }

            ConsoleService::log("- Synchronizuji hráče: {$user->name} (#{$user->id}) [{$currentIndex}/{$users->count()}]");
            $batchRun->updateProgress($currentIndex - 1, $users->count(), "Hráč: {$user->name}");

            try {
                $result = $syncService->syncPlayer($user, [
                    'force' => $this->options['force'] ?? false,
                    'excesive' => $this->options['excesive'] ?? true,
                    'parent_run' => $batchRun,
                    'current_index' => $currentIndex,
                    'total_count' => $users->count(),
                ]);
                if ($result === 1 || $result === 2) {
                    $batch->recordCompletedPlayer($batchRun, $user->id);
                    $successCount++;
                }
            } catch (\Exception $e) {
                ConsoleService::log("Chyba při synchronizaci hráče #{$user->id}: ".$e->getMessage(), 'error');
                $batchRun->addLog('player_sync_failed', $user, null, null, "Hráč #{$user->id} ({$user->name}) selhal: ".$e->getMessage());
            }
        }

        $batchRun->finish([
            'imported_count' => $successCount,
            'total_count' => $users->count(),
        ]);

        if ($batchRun->refresh()->status === 'success') {
            ConsoleService::log("Synchronizace hráčů dokončena. Úspěšně: {$successCount}, Celkem: ".$users->count());
        }
    }
}
