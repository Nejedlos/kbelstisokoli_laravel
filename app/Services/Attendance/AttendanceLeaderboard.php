<?php

namespace App\Services\Attendance;

use App\Models\User;

class AttendanceLeaderboard
{
    private const NO_PARTICIPATION = ['attended' => 0, 'imported' => 0, 'total' => 0];

    private array $players = [];

    private array $teamEvents = [];

    private int $events = 0;

    private array $totals = self::NO_PARTICIPATION;

    private array $activities = [
        'training' => self::NO_PARTICIPATION,
        'match' => self::NO_PARTICIPATION,
        'event' => self::NO_PARTICIPATION,
    ];

    public function recordParticipation(string $kind, int $userId, string $status, array $teams): void
    {
        if (! in_array($status, ['attended', 'imported'], true)) {
            return;
        }

        $this->totals[$status]++;
        $this->totals['total']++;
        $this->activities[$kind][$status]++;
        $this->activities[$kind]['total']++;

        $this->players[$userId] ??= self::NO_PARTICIPATION + ['teams' => []];
        $this->players[$userId][$status]++;
        $this->players[$userId]['total']++;

        foreach ($teams as $teamId) {
            $this->players[$userId]['teams'][$teamId] ??= self::NO_PARTICIPATION;
            $this->players[$userId]['teams'][$teamId][$status]++;
            $this->players[$userId]['teams'][$teamId]['total']++;
        }
    }

    public function recordEvent(array $teams): void
    {
        $this->events++;
        foreach ($teams as $teamId) {
            $this->teamEvents[$teamId] = ($this->teamEvents[$teamId] ?? 0) + 1;
        }
    }

    public function summary(array $teams): array
    {
        $players = User::whereKey(array_keys($this->players))->whereHas('playerProfiles')
            ->get(['id', 'name', 'first_name', 'last_name', 'email'])
            ->reject(fn (User $player) => $player->isGhost());

        $clubLeaders = [];
        $teamLeaders = [];
        foreach ($players as $player) {
            $name = trim($player->display_name) ?: $player->name;
            $counts = $this->players[$player->id];

            $leadingTotal = $counts['teams'] === [] ? null : max(array_column($counts['teams'], 'total'));
            $leadingTeams = [];
            foreach ($counts['teams'] as $teamId => $teamCounts) {
                $teamName = $teams[$teamId]['name'];
                $teamLeaders[$teamId][] = ['name' => $name, 'team' => $teamName] + $teamCounts;
                if ($teamCounts['total'] === $leadingTotal) {
                    $leadingTeams[] = $teamName;
                }
            }

            sort($leadingTeams, SORT_NATURAL | SORT_FLAG_CASE);
            $clubLeaders[] = [
                'name' => $name,
                'team' => $leadingTeams === [] ? __('attendance_club.club_event_scope') : implode(', ', $leadingTeams),
                'attended' => $counts['attended'],
                'imported' => $counts['imported'],
                'total' => $counts['total'],
            ];
        }

        foreach ($teams as $teamId => &$team) {
            $leaders = $teamLeaders[$teamId] ?? [];
            $team['total'] = $team['attended'] + $team['imported'];
            $team['events'] = $this->teamEvents[$teamId] ?? 0;
            $team['players'] = count($leaders);
            $team['leaders'] = $this->ranked($leaders, 5);
        }
        unset($team);

        return [
            'leaders' => $this->ranked($clubLeaders, 8),
            'teams' => $this->sortByTotal($teams),
            'totals' => $this->totals + ['events' => $this->events, 'players' => $players->count()],
            'activities' => $this->activities,
        ];
    }

    private function ranked(array $rows, int $limit): array
    {
        $rows = array_slice($this->sortByTotal($rows), 0, $limit);
        $previousTotal = null;
        $rank = 0;
        foreach ($rows as $index => &$row) {
            if ($row['total'] !== $previousTotal) {
                $rank = $index + 1;
                $previousTotal = $row['total'];
            }
            $row['rank'] = $rank;
        }

        return $rows;
    }

    private function sortByTotal(array $rows): array
    {
        usort($rows, fn (array $first, array $second) => ($second['total'] <=> $first['total'])
            ?: ($second['attended'] <=> $first['attended'])
            ?: strnatcasecmp($first['name'], $second['name']));

        return $rows;
    }
}
