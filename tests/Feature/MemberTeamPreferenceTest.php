<?php

namespace Tests\Feature;

use App\Models\BasketballMatch;
use App\Models\ClubEvent;
use App\Models\Opponent;
use App\Models\Season;
use App\Models\Team;
use App\Services\Member\MemberContext;
use Tests\TestCase;

class MemberTeamPreferenceTest extends TestCase
{
    public function test_saved_team_or_all_teams_override_assignment_and_survive_hourly_sync(): void
    {
        $member = $this->createMember();
        $teamC = Team::create(['name' => ['cs' => 'Muži C'], 'slug' => 'muzi-c']);
        $teamE = Team::create(['name' => ['cs' => 'Muži E'], 'slug' => 'muzi-e']);
        $profile = $member->playerProfiles()->create(['is_active' => true, 'primary_team_id' => $teamC->id]);
        $profile->teams()->attach($teamC, ['is_primary_team' => true, 'is_on_roster' => true]);
        $season = Season::create(['name' => '2026/2027', 'is_active' => true]);

        foreach ([[$teamC, 'Soupeř C', 'Porada C'], [$teamE, 'Soupeř E', 'Porada E']] as [$team, $opponent, $title]) {
            $match = BasketballMatch::create([
                'season_id' => $season->id,
                'opponent_id' => Opponent::create(['name' => $opponent])->id,
                'scheduled_at' => now()->addDay(),
                'status' => 'planned',
            ]);
            $match->teams()->attach($team);
            ClubEvent::create([
                'title' => ['cs' => $title],
                'starts_at' => now()->addDays(2),
                'ends_at' => now()->addDays(2)->addHour(),
                'rsvp_enabled' => true,
            ])->teams()->attach($team);
        }

        $program = route('member.attendance.index');
        $settings = route('member.profile.update');
        $this->actingAs($member)->get($program)->assertOk()
            ->assertSeeText(['Soupeř C', 'Porada C'])->assertDontSeeText(['Soupeř E', 'Porada E']);

        $this->withSession(['member_active_team_id' => $teamC->id]);
        $this->post($settings, ['name' => $member->name, 'member_team_preference' => $teamE->id])
            ->assertRedirect()->assertSessionMissing('member_active_team_id');
        $this->get($program)->assertOk()
            ->assertSeeText(['Soupeř E', 'Porada E'])->assertDontSeeText(['Soupeř C', 'Porada C']);
        $this->get(route('member.dashboard'))->assertOk()
            ->assertSeeText('Soupeř E')->assertDontSeeText('Soupeř C');

        $this->artisan('app:sync-member-default-teams')->assertSuccessful();
        $member->refresh();
        $this->assertSame($teamC->id, $member->member_default_team_id);
        $this->assertSame((string) $teamE->id, $member->member_team_preference);
        $this->assertSame($teamC->id, $profile->fresh()->primary_team_id);
        $this->assertFalse($profile->teams()->whereKey($teamE->id)->exists());

        $this->post($settings, ['name' => $member->name, 'member_team_preference' => 'all'])->assertRedirect();
        $this->get($program)->assertOk()->assertSeeText(['Soupeř C', 'Soupeř E', 'Porada C', 'Porada E']);
        $this->get(route('member.dashboard'))->assertOk()->assertSeeText(['Soupeř C', 'Soupeř E']);
        $this->get(route('member.attendance.index', ['type' => 'match']))->assertOk()
            ->assertSeeText(['Soupeř C', 'Soupeř E'])->assertDontSeeText(['Porada C', 'Porada E']);

        $this->withSession(['member_active_team_id' => $teamC->id]);
        $this->get($program)->assertOk()->assertDontSeeText('Soupeř E');
        app(MemberContext::class)->clearActiveTeam();
        $this->get($program)->assertOk()->assertSeeText(['Soupeř C', 'Soupeř E']);

        $this->post($settings, ['name' => $member->name, 'member_team_preference' => ''])->assertRedirect();
        $this->get($program)->assertOk()->assertSeeText('Soupeř C')->assertDontSeeText('Soupeř E');
    }

    public function test_unrelated_profile_updates_preserve_the_saved_choice_and_unknown_team_ids_are_rejected(): void
    {
        $member = $this->createMember(['member_team_preference' => 'all']);
        $this->actingAs($member)->post(route('member.profile.update'), ['name' => $member->name])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('member.profile.update'), [
            'name' => $member->name,
            'member_team_preference' => '999999999',
        ])->assertSessionHasErrors('member_team_preference');
        $this->assertSame('all', $member->fresh()->member_team_preference);
    }
}
