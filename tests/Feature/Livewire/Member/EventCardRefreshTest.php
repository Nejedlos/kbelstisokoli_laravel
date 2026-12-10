<?php

namespace Tests\Feature\Livewire\Member;

use App\Livewire\Member\EventCard;
use App\Models\BasketballMatch;
use App\Models\ClubEvent;
use App\Models\Opponent;
use App\Models\Season;
use App\Models\Team;
use App\Models\Training;
use Livewire\Livewire;
use Tests\TestCase;

class EventCardRefreshTest extends TestCase
{
    public function test_event_cards_label_assigned_teams_and_keep_them_after_refresh(): void
    {
        $this->actingAs($this->createMember());
        $teamC = Team::factory()->create(['name' => ['cs' => 'Muži C', 'en' => 'Men C']]);
        $teamE = Team::factory()->create(['name' => ['cs' => 'Muži E', 'en' => 'Men E']]);
        $training = Training::factory()->create(['starts_at' => now()->addWeek()]);
        $training->teams()->attach($teamC);
        $match = BasketballMatch::create([
            'team_id' => $teamE->id,
            'season_id' => Season::create(['name' => '2026/2027', 'is_active' => true])->id,
            'opponent_id' => Opponent::create(['name' => 'Soupeř'])->id,
            'scheduled_at' => now()->addWeek(),
            'status' => 'planned',
        ]);
        $clubEvent = ClubEvent::create([
            'title' => ['cs' => 'Týmová porada'],
            'starts_at' => now()->addWeek(),
            'ends_at' => now()->addWeek()->addHour(),
        ]);

        foreach ([
            ['training', $training, [$teamC->id]],
            ['match', $match, [$teamE->id]],
            ['event', $clubEvent, []],
        ] as [$type, $event, $expectedTeamIds]) {
            $card = Livewire::test(EventCard::class, ['event' => ['type' => $type, 'data' => $event]]);
            preg_match_all('/data-event-team="(\d+)"/', $card->html(), $labels);
            $this->assertSame($expectedTeamIds, array_map('intval', $labels[1]));
        }

        $match->teams()->attach([$teamE->id, $teamC->id]);
        $card = Livewire::test(EventCard::class, ['event' => ['type' => 'match', 'data' => $match]])
            ->dispatch("attendanceUpdated.match.{$match->id}");
        preg_match_all('/data-event-team="(\d+)"/', $card->html(), $labels);
        $this->assertSame([$teamE->id, $teamC->id], array_map('intval', $labels[1]));
    }

    public function test_match_card_shows_complete_opponent_and_stored_side_independent_of_venue(): void
    {
        $this->actingAs($this->createMember());
        $team = Team::factory()->create(['name' => ['cs' => 'Our team', 'en' => 'Our team']]);
        $season = Season::create(['name' => '2026/2027', 'is_active' => true]);
        $opponent = Opponent::create(['name' => 'Velmi dlouhý název soupeře Horní Počernice B']);
        foreach (['cs', 'en'] as $locale) {
            app()->setLocale($locale);
            foreach ([true, false] as $home) {
                $match = BasketballMatch::create([
                    'team_id' => $team->id, 'opponent_id' => $opponent->id, 'season_id' => $season->id,
                    'scheduled_at' => now()->addWeek(), 'status' => 'planned',
                    'is_home' => $home, 'location' => 'hala Třinecká',
                ]);
                Livewire::test(EventCard::class, ['event' => ['type' => 'match', 'data' => $match]])
                    ->assertSee($opponent->name)
                    ->assertSee(__('matches.'.($home === true ? 'home' : ($home === false ? 'away' : 'side_not_specified'))))
                    ->assertSee('hala Třinecká');
            }
        }
    }

    public function test_cards_only_listen_for_their_own_event_and_use_isolated_requests(): void
    {
        $this->actingAs($this->createMember());

        // More cards than Livewire's default request limit must remain independent.
        foreach (range(1, 21) as $index) {
            $match = Training::factory()->create(['starts_at' => now()->addWeek()]);
            $card = Livewire::test(EventCard::class, [
                'event' => ['type' => 'training', 'data' => $match],
            ]);

            $this->assertSame(["attendanceUpdated.training.{$match->id}"], $card->effects['listeners']);
            $this->assertTrue($card->snapshot['memo']['isolate']);
        }
    }

    public function test_status_change_saves_and_renders_without_broadcasting_to_other_cards(): void
    {
        $member = $this->createMember();
        $this->actingAs($member);
        $match = Training::factory()->create(['starts_at' => now()->addWeek()]);

        Livewire::test(EventCard::class, ['event' => ['type' => 'training', 'data' => $match]])
            ->call('setStatus', 'confirmed')
            ->assertHasNoErrors()
            ->assertNotDispatched('attendanceUpdated')
            ->dispatch("attendanceUpdated.training.{$match->id}")
            ->assertOk();

        $this->assertDatabaseHas('attendances', [
            'user_id' => $member->id,
            'attendable_type' => Training::class,
            'attendable_id' => $match->id,
            'planned_status' => 'confirmed',
        ]);
    }
}
