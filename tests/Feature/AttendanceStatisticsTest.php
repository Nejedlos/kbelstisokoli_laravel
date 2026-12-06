<?php

namespace Tests\Feature;

use App\Models\BasketballMatch;
use App\Models\ClubEvent;
use App\Models\ExternalPlayerMatch;
use App\Models\Opponent;
use App\Models\PlayerProfile;
use App\Models\Season;
use App\Models\Team;
use App\Models\Training;
use App\Models\User;
use App\Services\Attendance\AttendanceStatisticsService;
use App\Services\Stats\Sync\StatisticSetService;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AttendanceStatisticsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-06 12:00:00'));
    }

    public function test_recorded_outcomes_override_import_for_the_whole_match(): void
    {
        $member = $this->createMember();
        $teammate = $this->createMember();
        $team = Team::factory()->create();
        $this->attach($member, $team);
        $this->attach($teammate, $team);
        $season = Season::create(['name' => '2026/2027']);

        $training = Training::factory()->create(['starts_at' => '2026-10-10 10:00:00']);
        $training->teams()->attach($team);
        $training->attendances()->create(['user_id' => $member->id, 'planned_status' => 'declined', 'actual_status' => 'attended']);

        $match = $this->match($season, '2026-11-02 18:00:00', $team);
        $match->attendances()->create(['user_id' => $member->id, 'planned_status' => 'confirmed', 'actual_status' => 'absent']);
        $this->boxScore($match, $team, $member);
        $this->boxScore($match, $team, $teammate);

        $partiallyRecorded = $this->match($season, '2026-11-08 18:00:00', $team);
        $partiallyRecorded->attendances()->create(['user_id' => $teammate->id, 'actual_status' => 'attended']);
        $partiallyRecorded->attendances()->create(['user_id' => $member->id, 'planned_status' => 'confirmed']);
        $this->boxScore($partiallyRecorded, $team, $member);

        $fallback = $this->match($season, '2026-11-10 18:00:00');
        $fallback->teams()->attach($team);
        $fallback->attendances()->create(['user_id' => $member->id, 'planned_status' => 'declined']);
        $this->boxScore($fallback, $team, $member);
        $this->boxScore($fallback, $team, $teammate, ['is_opponent' => true]);

        $event = ClubEvent::create([
            'title' => 'Club event', 'starts_at' => '2026-11-15 10:00:00', 'ends_at' => '2026-11-15 12:00:00',
        ]);
        $event->attendances()->create(['user_id' => $member->id, 'actual_status' => 'excused']);

        $future = $this->match($season, '2026-12-20 18:00:00', $team);
        $future->attendances()->create(['user_id' => $member->id, 'actual_status' => 'attended']);
        $this->boxScore($future, $team, $member);
        $cancelled = $this->match($season, '2026-11-25 18:00:00', $team, 'cancelled');
        $cancelled->attendances()->create(['user_id' => $member->id, 'actual_status' => 'attended']);

        $report = app(AttendanceStatisticsService::class)->report($member, null, null, 1);

        $this->assertSame(['attended' => 1, 'absent' => 1, 'excused' => 1, 'imported' => 1, 'rate' => 33], $report['personal']);
        $this->assertSame(['attended' => 2, 'absent' => 1, 'excused' => 0, 'imported' => 1, 'rate' => 67], array_diff_key($report['teams'][0], array_flip(['id', 'name'])));
        $this->assertSame(['event', 'match', 'match', 'training'], collect($report['history']->items())->pluck('kind')->all());
        $this->assertSame(['manual', 'imported', 'manual', 'manual'], collect($report['history']->items())->pluck('source')->all());
        $this->assertSame(0, $report['months'][2]['personal']['rate']);
        $this->assertSame(50, $report['months'][2]['team']['rate']);
    }

    public function test_members_can_view_any_team_and_shared_events_use_membership_at_the_time(): void
    {
        $member = $this->createMember();
        $historic = $this->createMember();
        $lateJoiner = $this->createMember();
        $stranger = $this->createMember(['first_name' => 'Eva', 'last_name' => 'Jiný tým']);
        $team = Team::factory()->create(['name' => ['cs' => 'Povolený tým', 'en' => 'My team']]);
        $other = Team::factory()->create(['name' => ['cs' => 'Cizí tým', 'en' => 'Other team']]);
        $this->attach($member, $team);
        $this->attach($historic, $team, ['active_to' => '2026-10-31']);
        $this->attach($lateJoiner, $team, ['active_from' => '2026-11-01']);
        $this->attach($stranger, $other);

        $shared = Training::factory()->create(['starts_at' => '2026-10-12 18:00:00']);
        $shared->teams()->attach([$team->id, $other->id]);
        foreach ([$member, $historic, $lateJoiner, $stranger] as $user) {
            $shared->attendances()->create([
                'user_id' => $user->id,
                'actual_status' => $user->is($member) || $user->is($stranger) ? 'attended' : 'absent',
                'internal_note' => 'Private coach note',
            ]);
        }

        $uri = route('member.statistics.index');
        $this->get($uri)->assertUnauthorized();
        $this->actingAs($member)->withSession(['member_active_team_id' => $other->id]);
        $this->get($uri.'?team=999999')->assertNotFound();

        $report = app(AttendanceStatisticsService::class)->report($member, null, $team->id, 1);
        $this->assertEqualsCanonicalizing([$team->id, $other->id], $report['availableTeams']->modelKeys());
        $this->assertSame(['attended' => 1, 'absent' => 0, 'excused' => 0, 'imported' => 0, 'rate' => 100], $report['personal']);
        $this->assertSame(50, $report['teams'][0]['rate']);
        $otherReport = app(AttendanceStatisticsService::class)->report($member, null, $other->id, 1);
        $this->assertSame(0, $otherReport['history']->total());

        $this->get($uri.'?team='.$other->id)
            ->assertOk()
            ->assertSee($other->name)
            ->assertSee('Eva Jiný tým')
            ->assertDontSee('Private coach note');
    }

    public function test_club_rankings_count_confirmed_presence_and_deduplicate_shared_events(): void
    {
        $viewer = $this->createMember();
        $ada = $this->createMember(['first_name' => 'Ada', 'last_name' => 'Test']);
        $borek = $this->createMember(['first_name' => 'Bořek', 'last_name' => 'Test']);
        $cyril = $this->createMember(['first_name' => 'Cyril', 'last_name' => 'Test']);
        $placeholder = $this->createMember(['email' => 'ghost_example@example.test']);
        $guest = $this->createMember();
        $first = Team::factory()->create(['name' => 'Tým A']);
        $second = Team::factory()->create(['name' => 'Tým B']);
        $this->attach($ada, $first);
        $ada->playerProfiles()->firstOrFail()->teams()->attach($second);
        $this->attach($borek, $first);
        $this->attach($cyril, $second);
        $this->attach($placeholder, $second);

        $shared = Training::factory()->create(['starts_at' => '2026-10-12 18:00:00']);
        $shared->teams()->attach([$first->id, $second->id]);
        foreach ([$ada, $borek, $placeholder] as $user) {
            $shared->attendances()->create(['user_id' => $user->id, 'actual_status' => 'attended']);
        }
        $shared->attendances()->create(['user_id' => $cyril->id, 'actual_status' => 'absent']);

        $practice = Training::factory()->create(['starts_at' => '2026-10-22 18:00:00']);
        $practice->teams()->attach($first);
        foreach ([$borek, $guest] as $user) {
            $practice->attendances()->create(['user_id' => $user->id, 'actual_status' => 'attended']);
        }
        $practice->attendances()->create(['user_id' => $ada->id, 'actual_status' => 'absent']);

        $season = Season::create(['name' => '2026/2027']);
        $match = $this->match($season, '2026-11-02 18:00:00', $second);
        $match->teams()->attach($first);
        $this->boxScore($match, $second, $ada);
        $this->boxScore($match, $first, $ada);
        $this->boxScore($match, $second, $cyril);

        $report = app(AttendanceStatisticsService::class)->report($viewer, null, null, 1);
        $club = $report['club'];
        $this->assertSame(['attended' => 5, 'imported' => 2, 'total' => 7, 'events' => 3, 'players' => 3], $club['totals']);
        $this->assertSame([5, 2, 0], array_column($club['activities'], 'total'));
        $this->assertSame(['Bořek Test', 'Ada Test', 'Cyril Test'], array_column($club['leaders'], 'name'));
        $this->assertSame([1, 1, 3], array_column($club['leaders'], 'rank'));
        $this->assertSame(['Tým A', 'Tým A, Tým B', 'Tým B'], array_column($club['leaders'], 'team'));
        $this->assertSame(['name', 'team', 'attended', 'imported', 'total', 'rank'], array_keys($club['leaders'][0]));
        $this->assertSame([5, 4], array_column($club['teams'], 'total'));
        $this->assertSame(['Ada Test', 'Cyril Test'], array_column($club['teams'][1]['leaders'], 'name'));
        $this->assertSame(0, $report['history']->total());
    }

    public function test_club_activity_includes_public_club_events_without_assigning_them_to_a_team(): void
    {
        $viewer = $this->createMember();
        $player = $this->createMember(['first_name' => 'Eva', 'last_name' => 'Test']);
        $team = Team::factory()->create();
        $this->attach($player, $team);

        foreach ([true, false] as $public) {
            $event = ClubEvent::create([
                'title' => 'Fixture event', 'starts_at' => '2026-10-12 18:00:00', 'ends_at' => '2026-10-12 20:00:00',
                'is_public' => $public,
            ]);
            $event->attendances()->create(['user_id' => $player->id, 'actual_status' => 'attended']);
        }

        $report = app(AttendanceStatisticsService::class)->report($viewer, null, null, 1);
        $this->assertSame(1, $report['club']['totals']['events']);
        $this->assertSame(1, $report['club']['activities']['event']['total']);
        $this->assertSame(__('attendance_club.club_event_scope'), $report['club']['leaders'][0]['team']);
        $this->assertSame(0, $report['club']['teams'][0]['total']);
        $this->assertSame(0, $report['history']->total());
    }

    public function test_fallback_requires_real_match_evidence_and_respects_the_requested_season(): void
    {
        $member = $this->createMember();
        $team = Team::factory()->create();
        $this->attach($member, $team);
        $season = Season::create(['name' => '2025/26']);
        $played = $this->match($season, '2026-02-01 18:00:00', $team);
        ExternalPlayerMatch::create(['user_id' => $member->id, 'basketball_match_id' => $played->id, 'source_key' => 'czbasketball', 'minutes' => 8]);
        ExternalPlayerMatch::create(['user_id' => $member->id, 'basketball_match_id' => $played->id, 'source_key' => 'czbasketball', 'minutes' => 5]);

        $withoutEvidence = $this->match($season, '2026-02-03 18:00:00', $team);
        ExternalPlayerMatch::create([
            'user_id' => $member->id, 'basketball_match_id' => $withoutEvidence->id,
            'source_key' => 'czbasketball', 'minutes' => 0, 'boxscore_synced_at' => now(),
        ]);
        $finalized = $this->match($season, '2026-02-07 18:00:00', $team);
        $finalized->update(['metadata' => ['attendance_finalized_at' => '2026-02-08 08:00:00']]);
        $this->boxScore($finalized, $team, $member);

        $service = app(AttendanceStatisticsService::class);
        $this->assertSame(0, $service->report($member, null, null, 1)['personal']['imported']);
        $report = $service->report($member, '2025/2026', $team->id, 1);
        $this->assertSame(['attended' => 0, 'absent' => 0, 'excused' => 0, 'imported' => 1, 'rate' => null], $report['personal']);
        $this->assertSame(1, $report['history']->total());
        $this->assertSame(1, $report['teams'][0]['imported']);
    }

    private function attach(User $user, Team $team, array $window = []): void
    {
        $profile = PlayerProfile::create(['user_id' => $user->id, 'is_active' => true]);
        $profile->teams()->attach($team, $window);
    }

    private function match(Season $season, string $date, ?Team $team = null, string $status = 'finished'): BasketballMatch
    {
        return BasketballMatch::create([
            'season_id' => $season->id,
            'team_id' => $team?->id,
            'opponent_id' => Opponent::create(['name' => 'Test opponent'])->id,
            'scheduled_at' => $date,
            'is_home' => true,
            'status' => $status,
        ]);
    }

    private function boxScore(BasketballMatch $match, Team $team, User $user, array $metadata = []): void
    {
        $set = app(StatisticSetService::class)->ensureSet(StatisticSetService::MATCH_BOXSCORE_SET, 'Box score', 'match');
        $set->rows()->create([
            'basketball_match_id' => $match->id,
            'season_id' => $match->season_id,
            'team_id' => $team->id,
            'player_id' => $user->id,
            'values' => ['pts' => 0],
            'source_metadata' => $metadata + ['source' => 'czbasketball', 'is_opponent' => false],
        ]);
    }
}
