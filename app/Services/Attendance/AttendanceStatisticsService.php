<?php

namespace App\Services\Attendance;

use App\Models\Attendance;
use App\Models\BasketballMatch;
use App\Models\ClubEvent;
use App\Models\ExternalPlayerMatch;
use App\Models\Season;
use App\Models\StatisticRow;
use App\Models\Team;
use App\Models\Training;
use App\Models\User;
use App\Services\Stats\Sync\StatisticSetService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AttendanceStatisticsService
{
    private const ACTUAL_STATUSES = ['attended', 'absent', 'excused'];

    private const PLAYED_STATUSES = ['finished', 'played', 'completed'];

    private const BOX_SCORE_SOURCE = 'czbasketball';

    private const EVENT_BATCH_SIZE = 150;

    public function report(User $user, ?string $requestedPeriod, ?int $teamId, int $page): array
    {
        $currentPeriod = Season::getExpectedCurrentSeasonName();
        $periods = Season::pluck('name')->map(fn ($name) => Season::normalizeName($name))
            ->push($currentPeriod)
            ->filter(fn (string $period) => preg_match('/^(\d{4})\/(\d{4})$/', $period, $years) && (int) $years[1] + 1 === (int) $years[2])
            ->unique()->sortDesc()->mapWithKeys(fn (string $period) => [$period => $period])->all();
        abort_if($requestedPeriod !== null && ! isset($periods[$requestedPeriod]), 404);
        $period = $requestedPeriod ?? $currentPeriod;
        $from = Carbon::createFromDate((int) substr($period, 0, 4), 9, 1)->startOfDay();
        $until = $from->copy()->addYear()->min(now());

        $availableTeams = Team::all(['id', 'name'])->sortBy('name')->values();
        $selectedTeam = $teamId === null ? null : $availableTeams->find($teamId);
        abort_if($teamId !== null && $selectedTeam === null, 404);
        $includedTeams = $selectedTeam ? $availableTeams->where('id', $selectedTeam->id) : $availableTeams;
        $teamIds = $includedTeams->modelKeys();
        $memberships = $this->membershipWindows($user->id, $teamIds);
        $teams = $includedTeams->mapWithKeys(fn (Team $team) => [
            $team->id => ['id' => $team->id, 'name' => $team->name] + $this->emptyTotals(),
        ])->all();

        $months = [];
        for ($month = $from->copy(); $month->lt($until); $month->addMonth()) {
            $months[$month->format('Y-m')] = [
                'label' => $month->copy()->locale(app()->getLocale())->isoFormat('MMM'),
                'personal' => $this->emptyTotals(),
                'team' => $this->emptyTotals(),
            ];
        }

        $personal = $this->emptyTotals();
        $entries = [];
        $leaderboard = new AttendanceLeaderboard;
        if ($from->lt($until)) {
            foreach ($this->events($user->id, $teamIds, $teamId, $from, $until, $memberships) as $event) {
                $month = $event['date']->format('Y-m');
                $visibleEventTeams = array_intersect($event['team_ids'], $teamIds);
                $sharedEvent = count($event['team_ids']) > 1;
                $teamsWithRecords = [];
                foreach ($event['records'] as $record) {
                    $isImported = $record['source'] === 'imported';
                    $countKey = $isImported ? 'imported' : $record['status'];

                    $attributedTeams = [];
                    foreach ($visibleEventTeams as $eventTeamId) {
                        if ($isImported ? ! in_array($eventTeamId, $record['team_ids'], true)
                            : $sharedEvent && ! $this->wasOnTeam($memberships, $eventTeamId, $record['user_id'], $event['date'])) {
                            continue;
                        }

                        $teams[$eventTeamId][$countKey]++;
                        $attributedTeams[] = $eventTeamId;
                        $teamsWithRecords[$eventTeamId] = true;
                    }

                    if ($record['user_id'] === $user->id && ($teamId === null || $attributedTeams !== [])) {
                        $personal[$countKey]++;
                        $months[$month]['personal'][$countKey]++;
                        $entries[] = [
                            'date' => $event['date'],
                            'kind' => $event['kind'],
                            'name' => $event['name'],
                            'status' => $record['status'],
                            'source' => $record['source'],
                        ];
                    }

                    if ($attributedTeams !== [] || $event['club_wide']) {
                        $months[$month]['team'][$countKey]++;
                        $leaderboard->recordParticipation($event['kind'], $record['user_id'], $countKey, $attributedTeams);
                    }
                }
                if ($teamsWithRecords !== [] || $event['club_wide']) {
                    $leaderboard->recordEvent(array_keys($teamsWithRecords));
                }
            }
        }

        $historyRows = collect($entries)->sortByDesc('date')->values();
        $page = min($page, max(1, (int) ceil($historyRows->count() / 20)));
        $history = new LengthAwarePaginator(
            $historyRows->forPage($page, 20)->values(),
            $historyRows->count(),
            20,
            $page,
            ['path' => route('member.statistics.index')],
        );
        $history->appends(array_filter(['season' => $period, 'team' => $teamId]));

        $teamTotals = array_map($this->withRate(...), $teams);

        return [
            'periods' => $periods,
            'period' => $period,
            'availableTeams' => $availableTeams,
            'selectedTeam' => $selectedTeam,
            'personal' => $this->withRate($personal),
            'teams' => array_values($teamTotals),
            'club' => $leaderboard->summary($teamTotals),
            'months' => array_values(array_map(fn (array $month) => [
                'label' => $month['label'],
                'personal' => $this->withRate($month['personal']),
                'team' => $this->withRate($month['team']),
            ], $months)),
            'history' => $history,
        ];
    }

    private function membershipWindows(int $userId, array $teamIds): Collection
    {
        return DB::table('player_profile_team')
            ->join('player_profiles', 'player_profiles.id', '=', 'player_profile_team.player_profile_id')
            ->where(fn ($query) => $query->whereIn('player_profile_team.team_id', $teamIds)->orWhere('player_profiles.user_id', $userId))
            ->where(fn ($query) => $query->where('player_profiles.is_active', true)
                ->orWhereNotNull('player_profiles.valid_to')->orWhereNotNull('player_profile_team.active_to'))
            ->get([
                'player_profile_team.team_id', 'player_profiles.user_id',
                'player_profiles.valid_from', 'player_profiles.valid_to',
                'player_profile_team.active_from', 'player_profile_team.active_to',
            ])->groupBy(['team_id', 'user_id']);
    }

    private function wasOnTeam(Collection $memberships, int $teamId, int $userId, Carbon $date): bool
    {
        $day = $date->toDateString();

        return $memberships->get($teamId)?->get($userId)?->contains(fn ($membership) => (
            ($membership->valid_from === null || $membership->valid_from <= $day)
            && ($membership->active_from === null || $membership->active_from <= $day)
            && ($membership->valid_to === null || $membership->valid_to >= $day)
            && ($membership->active_to === null || $membership->active_to >= $day)
        )) ?? false;
    }

    private function events(int $userId, array $teamIds, ?int $selectedTeamId, Carbon $from, Carbon $until, Collection $memberships): iterable
    {
        foreach ([Training::class => 'training', ClubEvent::class => 'event', BasketballMatch::class => 'match'] as $model => $kind) {
            $match = $model === BasketballMatch::class;
            $dateColumn = $match ? 'scheduled_at' : 'starts_at';
            $query = $model::query()->where($dateColumn, '>=', $from)->where($dateColumn, '<', $until)
                ->with(['teams:teams.id', 'attendances' => fn ($attendance) => $attendance->whereIn('actual_status', self::ACTUAL_STATUSES)
                    ->select('attendable_id', 'attendable_type', 'user_id', 'actual_status')])
                ->where(function (Builder $scope) use ($teamIds, $selectedTeamId, $userId, $match, $kind) {
                    $scope->whereHas('teams', fn (Builder $teams) => $teams->whereKey($teamIds));
                    if ($match) {
                        $scope->orWhereIn('team_id', $teamIds);
                    }
                    if ($selectedTeamId === null) {
                        $scope->orWhereHas('attendances', fn (Builder $actual) => $actual->where('user_id', $userId)->whereIn('actual_status', self::ACTUAL_STATUSES));
                        if ($kind === 'event') {
                            $scope->orWhere(fn (Builder $public) => $public->where('is_public', true)->doesntHave('teams'));
                        }
                        if ($match) {
                            $scope->orWhereHas('statisticRows', fn (Builder $rows) => $rows->where('player_id', $userId)->whereHas('set', $this->boxScoreSet(...)))
                                ->orWhereHas('externalPlayerMatches', fn (Builder $rows) => $this->playedExternally($rows)->where('user_id', $userId));
                        }
                    }
                });

            if ($match) {
                $query->whereNotIn('status', ['cancelled', 'canceled', 'postponed'])->with('opponent:id,name')
                    ->withExists(['attendances as has_actual_attendance' => fn (Builder $attendance) => $attendance->whereNotNull('actual_status')]);
            } else {
                $query->whereHas('attendances', fn (Builder $attendance) => $attendance->whereIn('actual_status', self::ACTUAL_STATUSES));
            }

            foreach ($query->lazyById(self::EVENT_BATCH_SIZE)->chunk(self::EVENT_BATCH_SIZE) as $batch) {
                $events = $batch->collect();
                $externalRecords = $match ? $this->matchFallbacks($events, $memberships) : [];

                foreach ($events as $event) {
                    $records = $event->attendances->map(fn (Attendance $attendance) => [
                        'user_id' => (int) $attendance->user_id,
                        'status' => $attendance->actual_status,
                        'source' => 'manual',
                    ])->all();

                    $eventTeamIds = $this->eventTeamIds($event);
                    yield [
                        'date' => $event->{$dateColumn},
                        'name' => match ($kind) {
                            'training' => $event->display_name,
                            'match' => __('attendance_statistics.match_against', ['opponent' => $event->official_opponent_name]),
                            'event' => $event->title,
                        },
                        'kind' => $kind,
                        'team_ids' => $eventTeamIds,
                        'club_wide' => $kind === 'event' && $event->is_public && $eventTeamIds === [],
                        'records' => $records ?: ($externalRecords[$event->id] ?? []),
                    ];
                }
            }
        }
    }

    private function eventTeamIds(Training|ClubEvent|BasketballMatch $event): array
    {
        $ids = $event->teams->modelKeys();
        if ($event instanceof BasketballMatch && $event->team_id !== null) {
            $ids[] = (int) $event->team_id;
        }

        return array_values(array_unique($ids));
    }

    private function matchFallbacks(Collection $matches, Collection $memberships): array
    {
        $eligible = $matches->filter(fn (BasketballMatch $match) => ! $match->has_actual_attendance
            && empty($match->metadata['attendance_finalized_at']) && in_array($match->status, self::PLAYED_STATUSES, true))->keyBy('id');
        if ($eligible->isEmpty()) {
            return [];
        }

        $records = [];
        $boxScores = StatisticRow::whereIn('basketball_match_id', $eligible->keys())->whereNotNull('player_id')
            ->whereHas('set', $this->boxScoreSet(...))
            ->get(['basketball_match_id', 'season_id', 'team_id', 'player_id', 'source_metadata']);

        foreach ($boxScores as $row) {
            $match = $eligible->get($row->basketball_match_id);
            $metadata = $row->source_metadata ?? [];
            if (($metadata['source'] ?? null) !== self::BOX_SCORE_SOURCE || ($metadata['is_opponent'] ?? true) || ($metadata['is_total'] ?? false)
                || (int) $row->season_id !== (int) $match->season_id
                || ! in_array((int) $row->team_id, $this->eventTeamIds($match), true)) {
                continue;
            }

            $playerId = (int) $row->player_id;
            $records[$match->id][$playerId] ??= $this->imported($playerId, []);
            $records[$match->id][$playerId]['team_ids'][] = (int) $row->team_id;
        }

        $unambiguous = $eligible->filter(fn (BasketballMatch $match) => ! isset($records[$match->id]) && count($this->eventTeamIds($match)) === 1);
        if ($unambiguous->isNotEmpty()) {
            $playerMatches = $this->playedExternally(ExternalPlayerMatch::query())
                ->whereIn('basketball_match_id', $unambiguous->keys())->get(['basketball_match_id', 'user_id', 'match_date']);
            foreach ($playerMatches as $row) {
                $match = $unambiguous->get($row->basketball_match_id);
                $teamId = $this->eventTeamIds($match)[0];
                if (($row->match_date === null || $row->match_date->isSameDay($match->scheduled_at))
                    && $this->wasOnTeam($memberships, $teamId, (int) $row->user_id, $match->scheduled_at)) {
                    $records[$match->id][(int) $row->user_id] = $this->imported((int) $row->user_id, [$teamId]);
                }
            }
        }

        return $records;
    }

    private function boxScoreSet(Builder $sets): Builder
    {
        return $sets->where('slug', StatisticSetService::MATCH_BOXSCORE_SET);
    }

    private function playedExternally(Builder $rows): Builder
    {
        return $rows->where('source_key', self::BOX_SCORE_SOURCE)
            ->where(fn (Builder $evidence) => $evidence->where('minutes', '>', 0)->orWhere('is_starter', true));
    }

    private function imported(int $userId, array $teamIds): array
    {
        return ['user_id' => $userId, 'team_ids' => $teamIds, 'status' => 'attended', 'source' => 'imported'];
    }

    private function emptyTotals(): array
    {
        return array_fill_keys([...self::ACTUAL_STATUSES, 'imported'], 0);
    }

    private function withRate(array $totals): array
    {
        $recorded = $totals['attended'] + $totals['absent'] + $totals['excused'];
        $totals['rate'] = $recorded ? (int) round(100 * $totals['attended'] / $recorded) : null;

        return $totals;
    }
}
