<?php

namespace App\Console\Commands;

use App\Models\ExternalImportRun;
use App\Services\Stats\Sync\PlayerSyncBatch;
use Illuminate\Console\Command;

class StatsCheckStuckSyncsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'stats:check-stuck-syncs {--minutes='.ExternalImportRun::STUCK_AFTER_MINUTES.' : Po kolika minutách bez aktualizace je běh považován za zaseknutý}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Detekuje a označí zaseknuté synchronizace z externích zdrojů.';

    /**
     * Execute the console command.
     */
    public function handle(PlayerSyncBatch $batch): int
    {
        $minutes = (int) $this->option('minutes');
        if ($minutes < 1) {
            $this->error('Práh neaktivity musí být alespoň jedna minuta.');

            return self::INVALID;
        }

        $this->info("Kontroluji synchronizace, které se nepohnuly déle než {$minutes} minut...");
        $markedCount = 0;
        foreach (ExternalImportRun::inactive($minutes)->lazyById() as $run) {
            if ($batch->markAbandoned($run)) {
                $markedCount++;
                $this->line("Běh #{$run->id} ({$run->source_key}/{$run->run_type}) označen jako stuck.");
            }
        }

        $this->info("Označeno běhů: {$markedCount}.");

        return self::SUCCESS;
    }
}
