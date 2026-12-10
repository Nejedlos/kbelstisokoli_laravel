<?php

namespace App\Services;

use App\Models\BasketballMatch;
use App\Models\ClubEvent;
use App\Models\Training;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class PublicTodayEvents
{
    private const ATTENDANCE_COUNTS = [
        'attendances as confirmed_count' => 'confirmed',
        'attendances as declined_count' => 'declined',
        'attendances as maybe_count' => 'maybe',
    ];

    public function get(): Collection
    {
        $day = now('Europe/Prague')->startOfDay();
        $tomorrow = $day->copy()->addDay();
        $counts = array_map(fn (string $status) => fn (Builder $query) => $query->where('planned_status', $status), self::ATTENDANCE_COUNTS);

        $trainingTeams = fn ($query) => $query->where('teams.slug', '!=', 'klub');
        $trainings = Training::query()
            ->with(['teams' => $trainingTeams])
            ->whereHas('teams', $trainingTeams)
            ->where('starts_at', '>=', $day)->where('starts_at', '<', $tomorrow)
            ->withCount($counts)
            ->get();

        $matches = BasketballMatch::query()
            ->with(['team', 'teams', 'opponent'])
            ->where(fn (Builder $query) => $query->has('team')->orHas('teams'))
            ->where('scheduled_at', '>=', $day)->where('scheduled_at', '<', $tomorrow)
            ->whereNotIn('status', ['cancelled', 'canceled', 'postponed'])
            ->withCount($counts)
            ->get();

        $clubEvents = ClubEvent::query()
            ->with('teams')
            ->where('is_public', true)
            ->where('starts_at', '>=', $day)->where('starts_at', '<', $tomorrow)
            ->withCount($counts)
            ->get();

        return collect([...$trainings, ...$matches, ...$clubEvents])
            ->sortBy(fn ($event) => $event->starts_at->timestamp)
            ->map(fn ($event) => $this->format($event));
    }

    private function format(Training|BasketballMatch|ClubEvent $event): array
    {
        [$type, $title] = match (true) {
            $event instanceof Training => ['training', $event->display_name],
            $event instanceof BasketballMatch => ['match', $event->opponent?->name ?: __('general.home_today.unknown_opponent')],
            default => ['event', $event->title],
        };

        $teams = $event->teams->toBase();
        if ($event instanceof BasketballMatch && $event->team) {
            $teams = $teams->prepend($event->team);
        }

        $rsvp = ! ($event instanceof ClubEvent) || $event->rsvp_enabled;

        return [
            'starts_at' => $event->starts_at->toImmutable()->setTimezone('Europe/Prague'),
            'type' => $type,
            'type_label' => __('general.home_today.types.'.($type === 'event' && $teams->isNotEmpty() ? 'team_event' : $type)),
            'title' => $title,
            'teams' => $teams->unique('id')->pluck('name')->join(' · ') ?: __('general.home_today.whole_club'),
            'attendance' => $rsvp ? [
                'confirmed' => (int) $event->confirmed_count,
                'declined' => (int) $event->declined_count,
                'maybe' => (int) $event->maybe_count,
            ] : null,
            'attendance_url' => $rsvp
                ? route('member.attendance.show', ['type' => $type, 'id' => $event->id])
                : null,
        ];
    }
}
