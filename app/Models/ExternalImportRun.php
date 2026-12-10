<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExternalImportRun extends Model
{
    public const STUCK_AFTER_MINUTES = 30;

    protected $fillable = [
        'source_key',
        'season_id',
        'team_id',
        'run_type',
        'target_external_id',
        'status',
        'started_at',
        'finished_at',
        'extracted_count',
        'imported_count',
        'skipped_count',
        'total_count',
        'progress_percent',
        'current_item_label',
        'content_hash',
        'error_summary',
        'metadata',
        'created_by_user_id',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'metadata' => 'array',
        'progress_percent' => 'decimal:2',
    ];

    public function season()
    {
        return $this->belongsTo(Season::class);
    }

    public function team()
    {
        return $this->belongsTo(Team::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(ExternalImportLog::class);
    }

    /**
     * Zahájí nový běh importu.
     */
    public static function start(string $sourceKey, ?int $seasonId, ?int $teamId, string $runType, ?string $targetExternalId, array $metadata = []): self
    {
        return self::create([
            'source_key' => $sourceKey,
            'season_id' => $seasonId,
            'team_id' => $teamId,
            'run_type' => $runType,
            'target_external_id' => $targetExternalId,
            'status' => 'running',
            'started_at' => now(),
            'metadata' => $metadata,
        ]);
    }

    /**
     * Dokončí běh s úspěchem.
     */
    public function finish(array $counts = []): void
    {
        $progress = isset($counts['imported_count'])
            ? $this->progressAttributes($counts['imported_count'], $counts['total_count'] ?? $this->total_count)
            : [];

        $this->updateRunning(array_merge($counts, $progress, [
            'status' => 'success',
            'finished_at' => now(),
        ]));
    }

    /**
     * Označí běh jako selhaný.
     */
    public function fail(\Throwable $e): void
    {
        $this->updateRunning([
            'status' => 'failed',
            'finished_at' => now(),
            'error_summary' => $e->getMessage()."\n".$e->getTraceAsString(),
        ]);
    }

    public function scopeInactive(Builder $query, int $minutes = self::STUCK_AFTER_MINUTES): Builder
    {
        return $query->where('status', 'running')->where('updated_at', '<', now()->subMinutes($minutes));
    }

    public function markAsStuck(): bool
    {
        return $this->updateRunning([
            'status' => 'stuck',
            'finished_at' => now(),
            'error_summary' => __('admin.resources.external_import_run.messages.stale'),
        ], checkActivity: true);
    }

    public function wasInterrupted(): bool
    {
        return $this->newModelQuery()->whereKey($this->getKey())
            ->whereIn('status', ['cancelled', 'skipped', 'stuck'])
            ->exists();
    }

    public function cancel(?string $message = null): void
    {
        $this->updateRunning([
            'status' => 'cancelled',
            'finished_at' => now(),
            'error_summary' => $message ?? __('admin.resources.external_import_run.messages.cancelled'),
        ]);
    }

    public function skip(): void
    {
        $this->updateRunning([
            'status' => 'skipped',
            'finished_at' => now(),
        ]);
    }

    private function updateRunning(array $values, bool $checkActivity = false): bool
    {
        $query = $this->newModelQuery()->whereKey($this->getKey())->where('status', 'running');
        if ($checkActivity) {
            $query->where('updated_at', $this->getRawOriginal('updated_at'));
        }

        $updated = $this->newInstance()->fill($values)->forceFill(['updated_at' => now()]);
        if ($query->update($updated->getAttributes()) !== 1) {
            return false;
        }

        $this->setRawAttributes(array_replace($this->getAttributes(), $updated->getAttributes()), true);

        return true;
    }

    /**
     * Ověří, zda je hash shodný s posledním úspěšným během.
     */
    public function isIdenticalToLast(?string $newHash): bool
    {
        if (! $newHash) {
            return false;
        }

        return $this->getLastHash() === $newHash;
    }

    /**
     * Získá poslední úspěšný nebo přeskočený běh pro dané parametry.
     */
    public function getLastHash(): ?string
    {
        return self::where('source_key', $this->source_key)
            ->where('run_type', $this->run_type)
            ->where('target_external_id', $this->target_external_id)
            ->whereIn('status', ['success', 'skipped'])
            ->where('id', '!=', $this->id)
            ->orderByDesc('started_at')
            ->value('content_hash');
    }

    /**
     * Označí běh jako částečně selhaný (např. selhal DOM, ale AI prošla).
     */
    public function partialFail(\Throwable $e): void
    {
        $this->updateRunning([
            'status' => 'partial_failed',
            'finished_at' => now(),
            'error_summary' => $e->getMessage(),
        ]);
    }

    /**
     * Zjistí počet selhání v řadě pro stejné parametry.
     */
    public function getFailCountInARow(): int
    {
        return self::where('source_key', $this->source_key)
            ->where('run_type', $this->run_type)
            ->where('target_external_id', $this->target_external_id)
            ->where('id', '<', $this->id)
            ->orderByDesc('started_at')
            ->get()
            ->takeWhile(fn ($run) => in_array($run->status, ['failed', 'partial_failed']))
            ->count();
    }

    /**
     * Aktualizuje progres běhu.
     */
    public function updateProgress(?int $imported = null, ?int $total = null, ?string $label = null): void
    {
        $this->updateRunning($this->progressAttributes($imported, $total, $label));
    }

    private function progressAttributes(?int $imported, ?int $total, ?string $label = null): array
    {
        $data = [];

        $currentImported = $imported ?? $this->imported_count;
        $currentTotal = $total ?? $this->total_count;

        if ($imported !== null) {
            $data['imported_count'] = $imported;
        }

        if ($total !== null) {
            $data['total_count'] = $total;
        }

        if ($label !== null) {
            $data['current_item_label'] = $label;
        }

        if ($currentTotal > 0) {
            $data['progress_percent'] = round(($currentImported / $currentTotal) * 100, 2);
        }

        return $data;
    }

    /**
     * Aktualizuje metadata běhu.
     */
    public function updateMetadata(array $data): void
    {
        $this->updateRunning([
            'metadata' => array_merge($this->metadata ?? [], $data),
        ]);
    }

    /**
     * Přidá detailní log k běhu.
     */
    public function addLog(string $action, ?Model $model = null, ?array $oldValues = null, ?array $newValues = null, ?string $message = null): ExternalImportLog
    {
        return $this->logs()->create([
            'model_type' => $model ? get_class($model) : null,
            'model_id' => $model ? $model->id : null,
            'action' => $action,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'message' => $message,
        ]);
    }
}
