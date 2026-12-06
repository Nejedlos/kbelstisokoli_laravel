<?php

namespace App\Services\Stats\Sync;

use App\Models\ExternalPlayerMatch;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

class ExternalPlayerMatchWriter
{
    public function save(int $userId, ?string $externalMatchId, array $values, string $sourceKey = 'czbasketball'): ExternalPlayerMatch
    {
        return DB::transaction(function () use ($userId, $externalMatchId, $values, $sourceKey) {
            // Lock an existing parent even when no match row exists yet. The legacy
            // composite index allows multiple rows for one external match ID.
            User::query()->whereKey($userId)->lockForUpdate()->firstOrFail();

            $externalMatchId = filled($externalMatchId) ? $externalMatchId : null;
            $identity = [
                'user_id' => $userId,
                'source_key' => $sourceKey,
                'external_match_id' => $externalMatchId,
            ];
            $query = ExternalPlayerMatch::query()->where($identity);
            $incoming = new ExternalPlayerMatch($values);

            // Prefer the full legacy identity before considering a changed date or
            // opponent. Updating an arbitrary first row can collide with this row.
            $exactQuery = clone $query;
            if ($incoming->match_date !== null) {
                $exactQuery->whereDate('match_date', $incoming->match_date->toDateString());
            } else {
                $exactQuery->whereNull('match_date');
            }
            $exact = $exactQuery
                ->where('opponent_name', $incoming->opponent_name)
                ->lockForUpdate()->get();
            $candidates = $exact->isNotEmpty() || $externalMatchId === null
                ? $exact
                : $query->lockForUpdate()->get();

            if ($candidates->count() > 1) {
                throw new DomainException("Ambiguous external player match identity: user {$userId}, source {$sourceKey}, match {$externalMatchId}.");
            }

            $match = $candidates->first() ?? new ExternalPlayerMatch;
            // Missing source fields must not erase a richer boxscore or its links.
            $match->fill(array_filter($values, static fn ($value) => $value !== null));
            $match->fill($identity);
            $match->save();

            return $match;
        }, 3);
    }
}
