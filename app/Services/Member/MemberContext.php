<?php

namespace App\Services\Member;

use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Session;

class MemberContext
{
    protected const SESSION_KEY = 'member_active_team_id';

    /**
     * Vrátí ID aktivního týmu ze session nebo z profilu.
     */
    public function getActiveTeamId(): ?int
    {
        // Pokud uživatel není přihlášen, nemá smysl pokračovat
        if (! auth()->check()) {
            return null;
        }

        // 1. Zkusíme session (null v session znamená "Všechny týmy")
        if (Session::exists(self::SESSION_KEY)) {
            return Session::get(self::SESSION_KEY);
        }

        /** @var User $user */
        $user = auth()->user();

        $savedPreference = $user->member_team_preference;
        if ($savedPreference === 'all') {
            return null;
        }
        if ($savedPreference !== null && Team::whereKey($savedPreference)->exists()) {
            return (int) $savedPreference;
        }

        // 2. Pokud je v profilu nastaveno "zobrazit vše", vrátíme null
        if ($user->member_view_all_by_default) {
            return null;
        }

        // 3. Zkusíme primární tým z aktivního hráčského profilu (pole v modelu nebo pivotu)
        $primaryTeamId = $user->activePlayerProfile?->primary_team_id;
        if (! $primaryTeamId) {
            $primaryTeamId = $user->activePlayerProfile?->teams()
                ->wherePivot('is_primary_team', true)
                ->first()?->id;
        }

        if ($primaryTeamId) {
            return $primaryTeamId;
        }

        // 4. Zkusíme defaultní tým z profilu (v modelu User)
        if ($user->member_default_team_id) {
            return $user->member_default_team_id;
        }

        // 5. Zkusíme první tým z aktivního hráčského profilu (vztah přes pivot)
        $firstPlayerTeamId = $user->activePlayerProfile?->teams()->first()?->id;
        if ($firstPlayerTeamId) {
            return $firstPlayerTeamId;
        }

        // 6. Zkusíme první tým, který uživatel trénuje
        return $user->teams()->first()?->id;
    }

    /**
     * Nastaví ID aktivního týmu do session.
     */
    public function setActiveTeamId(?int $id): void
    {
        Session::put(self::SESSION_KEY, $id);
    }

    public function clearActiveTeam(): void
    {
        Session::forget(self::SESSION_KEY);
    }

    /**
     * Vrátí seznam všech aktivních týmů pro select.
     */
    public function getAvailableTeams(): Collection
    {
        return Team::query()
            ->orderBy('name')
            ->get();
    }
}
