<?php

namespace App\Services\Stats\Sync;

use App\Models\ExternalImportRun;
use App\Models\Season;
use Illuminate\Support\Facades\Cache;

class PlayerSyncBatch
{
    public function start(?int $teamId, bool $excessive = false): ?ExternalImportRun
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
            );
        } finally {
            $lock->release();
        }
    }
}
