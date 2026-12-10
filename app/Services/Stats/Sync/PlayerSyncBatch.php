<?php

namespace App\Services\Stats\Sync;

use App\Jobs\Stats\SyncPlayersJob;
use App\Models\ExternalImportRun;
use App\Models\Season;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use LogicException;

class PlayerSyncBatch
{
    private const MAX_RECOVERY_ATTEMPTS = 2;

    public function start(?int $teamId, bool $excessive = false, array $metadata = []): ?ExternalImportRun
    {
        // Different filters can still include the same players. Serialize admission
        // and use the persisted running row for batches of any duration.
        $lock = Cache::store('database')->lock('stats:player-sync-batch:start', 30);
        if (! $lock->get()) {
            return null;
        }

        try {
            if (ExternalImportRun::where('source_key', 'czbasketball')
                ->whereIn('run_type', ['player_sync_batch', 'player_sync_excesive'])
                ->where('status', 'running')->exists()) {
                return null;
            }

            return ExternalImportRun::start(
                'czbasketball',
                Season::where('is_active', true)->value('id'),
                $teamId,
                $excessive ? 'player_sync_excesive' : 'player_sync_batch',
                null,
                $metadata,
            );
        } finally {
            $lock->release();
        }
    }

    public function markAbandoned(ExternalImportRun $run): bool
    {
        $work = $run->metadata['player_sync'] ?? null;

        if ($run->source_key !== 'czbasketball'
            || ! in_array($run->run_type, ['player_sync_batch', 'player_sync_excesive'], true)
            || empty($work['remaining_user_ids'])
            || ($work['recovery_attempt'] ?? 0) >= self::MAX_RECOVERY_ATTEMPTS) {
            return $run->markAsStuck();
        }

        $connection = $run->getConnection();
        $queue = Queue::connection('database');
        if ($queue->getDatabase() !== $connection || config('queue.connections.database.after_commit')) {
            throw new LogicException('Player sync recovery requires the database queue on the import database connection.');
        }

        // The takeover and job insertion commit together. If enqueue fails,
        // the next scheduled check can still see the original running batch.
        return $connection->transaction(function () use ($run, $work, $queue): bool {
            if (! $run->markAsStuck()) {
                return false;
            }

            $queue->push(new SyncPlayersJob([
                'team_id' => $run->team_id,
                'force' => $work['force'],
                'excesive' => $work['excesive'],
                'remaining_user_ids' => $work['remaining_user_ids'],
                'recovery_attempt' => ($work['recovery_attempt'] ?? 0) + 1,
                'previous_run_id' => $run->id,
                'retry_until' => now()->addHour()->timestamp,
            ]));

            return true;
        });
    }

    public function recordCompletedPlayer(ExternalImportRun $run, int $userId): void
    {
        $work = $run->metadata['player_sync'];
        $work['remaining_user_ids'] = array_values(array_diff($work['remaining_user_ids'], [$userId]));
        $run->updateMetadata(['player_sync' => $work]);
    }
}
