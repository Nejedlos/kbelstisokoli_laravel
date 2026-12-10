<?php

namespace Tests\Feature;

use App\Models\BasketballMatch;
use App\Models\ClubEvent;
use App\Models\Opponent;
use App\Models\Page;
use App\Models\Season;
use App\Models\Team;
use App\Models\Training;
use App\Models\User;
use App\Support\HeroEventsHelper;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PublicTodayEventsTest extends TestCase
{
    public function test_it_only_renders_prague_today_public_events_and_aggregate_rsvp(): void
    {
        $this->travelTo(Carbon::parse('2026-03-28 23:30:00', 'UTC'));
        $teamC = Team::create(['name' => ['cs' => 'Muži C'], 'slug' => 'muzi-c']);
        $teamE = Team::create(['name' => ['cs' => 'Muži E'], 'slug' => 'muzi-e']);
        $club = Team::create(['name' => ['cs' => 'Virtuální klub'], 'slug' => 'klub']);
        $season = Season::create(['name' => '2025/2026', 'is_active' => true]);

        $training = Training::create(['starts_at' => '2026-03-29 00:00:00', 'ends_at' => '2026-03-29 01:00:00']);
        $training->teams()->attach([$teamC->id, $teamE->id]);
        Training::create(['starts_at' => '2026-03-29 10:00:00', 'ends_at' => '2026-03-29 11:00:00'])
            ->teams()->attach($club);
        $match = BasketballMatch::create([
            'team_id' => $teamC->id,
            'season_id' => $season->id,
            'opponent_id' => Opponent::create(['name' => 'TJ Orion'])->id,
            'scheduled_at' => '2026-03-29 13:15:00',
            'status' => 'planned',
            'notes_internal' => 'Tajný pokyn pro trenéra',
        ]);
        $match->teams()->attach([$teamC->id, $teamE->id]);
        $legacy = BasketballMatch::create([
            'team_id' => $teamE->id,
            'season_id' => $season->id,
            'opponent_id' => Opponent::create(['name' => 'SK Bez pivotu'])->id,
            'scheduled_at' => '2026-03-29 14:15:00',
            'status' => 'planned',
        ]);
        $cancelled = $match->replicate()->fill([
            'opponent_id' => Opponent::create(['name' => 'Zrušený soupeř'])->id,
            'status' => 'cancelled',
        ]);
        $cancelled->save();

        $rsvp = $this->event('Klubová schůzka', '2026-03-29 18:00:00');
        $rsvp->teams()->attach($teamC);
        $this->event('Veřejná výstava', '2026-03-29 23:59:00', rsvp: false)
            ->attendances()->create(['user_id' => User::factory()->create()->id, 'planned_status' => 'confirmed']);
        $this->event('Interní jednání', '2026-03-29 19:00:00', public: false);
        $this->event('Včerejší akce', '2026-03-28 23:59:00');
        $this->event('Zítřejší akce', '2026-03-30 00:00:00');

        foreach (['confirmed', 'confirmed', 'declined', 'maybe', 'pending'] as $status) {
            $rsvp->attendances()->create([
                'user_id' => User::factory()->create(['name' => 'Utajený člen', 'email' => fake()->unique()->safeEmail()])->id,
                'planned_status' => $status,
                'actual_status' => 'absent',
                'note' => 'Soukromá poznámka',
            ]);
        }

        $response = $this->get(route('public.home.today-events'))->assertOk()
            ->assertSeeTextInOrder(['00:00', 'Basketbalový trénink', '13:15', 'TJ Orion', '14:15', 'SK Bez pivotu', '18:00', 'Klubová schůzka', '23:59', 'Veřejná výstava'])
            ->assertSeeText(['Trénink', 'Zápas', 'Týmová akce', 'Klubová akce'])
            ->assertSeeText('Muži C · Muži E')
            ->assertSeeText('Celý klub')
            ->assertDontSeeText(['Virtuální klub', 'Zrušený soupeř', 'Interní jednání', 'Včerejší akce', 'Zítřejší akce', 'Utajený člen', 'Tajný pokyn pro trenéra', 'Soukromá poznámka'])
            ->assertDontSee(['user_id', 'planned_status', 'actual_status', 'wire:snapshot']);
        foreach ([['training', $training], ['match', $match], ['match', $legacy], ['event', $rsvp]] as [$type, $event]) {
            $response->assertSee(route('member.attendance.show', ['type' => $type, 'id' => $event->id]), false);
        }

        $html = $response->getContent();
        $this->assertSame(1, preg_match_all('/<h3[^>]*>Basketbalový trénink<\/h3>/', $html));
        $this->assertMatchesRegularExpression('/Přijdou <strong[^>]*>2<.*?Nepřijdou <strong[^>]*>1<.*?Možná <strong[^>]*>1</s', $html);
        $this->assertMatchesRegularExpression('/Přijdou <strong[^>]*>0<.*?Nepřijdou <strong[^>]*>0<.*?Možná <strong[^>]*>0</s', $html);
        $withoutRsvp = substr($html, strpos($html, 'Veřejná výstava'));
        $this->assertStringNotContainsString('Moje docházka', $withoutRsvp);
        $this->assertStringNotContainsString('Přijdou', $withoutRsvp);
    }

    #[DataProvider('homepageLayouts')]
    public function test_the_homepage_shell_can_stay_cached_as_rsvp_changes(bool $withCmsHero): void
    {
        config(['performance.features.full_page_cache' => true, 'feedback.enabled' => false]);
        $this->travelTo(Carbon::parse('2026-12-10 10:30:00', 'Europe/Prague'));
        Page::create([
            'title' => ['cs' => 'Úvodní stránka'],
            'slug' => $withCmsHero ? 'home' : 'o-klubu',
            'status' => 'published',
            'is_visible' => true,
            'content' => ['cs' => $withCmsHero ? [
                ['type' => 'hero', 'data' => ['headline' => 'CMS hlavní banner', 'show_upcoming_events' => true]],
            ] : []],
        ]);

        $home = route('public.home');
        $fragment = route('public.home.today-events');
        $this->get($home)->assertOk()->assertHeader('X-Page-Cache', 'miss')
            ->assertSeeInOrder([$withCmsHero ? 'CMS hlavní banner' : __('general.home_hero.headline'), 'data-today-events'], false)
            ->assertDontSee('Dnes v klubu');
        $this->get($fragment)->assertOk()->assertDontSee('Dnes v klubu');

        $event = $this->event('Dnešní veřejná akce', now()->addHour()->toDateTimeString());
        $attendee = $event->attendances()->create(['user_id' => User::factory()->create()->id, 'planned_status' => 'confirmed']);
        $this->get($home)->assertOk()->assertHeader('X-Page-Cache', 'hit')->assertDontSee('Dnešní veřejná akce');
        $initial = $this->get($fragment)->assertOk()->assertHeaderMissing('X-Page-Cache')->assertCookieMissing(config('session.cookie'))->assertSeeText('Dnes v klubu');
        $this->assertStringContainsString('no-store', $initial->headers->get('Cache-Control'));
        $this->assertMatchesRegularExpression('/Přijdou <strong[^>]*>1</', $initial->getContent());

        $attendee->update(['planned_status' => 'declined']);
        $later = $this->get($fragment)->assertOk();
        $this->assertMatchesRegularExpression('/Přijdou <strong[^>]*>0<.*?Nepřijdou <strong[^>]*>1</s', $later->getContent());

        $this->get(route('public.home.today-events', ['lang' => 'en']))->assertOk()->assertHeader('Content-Language', 'en')->assertSeeText(['Today at the club', 'My attendance']);
    }

    public static function homepageLayouts(): array
    {
        return ['fallback' => [false], 'CMS' => [true]];
    }

    public function test_homepage_hero_can_skip_today_without_affecting_other_hero_blocks(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10 10:30:00', 'Europe/Prague'));
        $team = Team::create(['name' => ['cs' => 'Muži C'], 'slug' => 'muzi-c']);
        $today = $this->event('Dnešní blok', now()->addHour()->toDateTimeString());
        $today->teams()->attach($team);
        $tomorrow = $this->event('Zítřejší blok', now()->addDay()->toDateTimeString());
        $tomorrow->teams()->attach($team);

        $this->assertSame([$today->id, $tomorrow->id], HeroEventsHelper::getUpcomingEvents()->pluck('id')->all());
        $this->assertSame([$tomorrow->id], HeroEventsHelper::getUpcomingEvents(excludeToday: true)->pluck('id')->all());
    }

    private function event(string $title, string $startsAt, bool $public = true, bool $rsvp = true): ClubEvent
    {
        return ClubEvent::create([
            'title' => ['cs' => $title, 'en' => $title],
            'starts_at' => $startsAt,
            'ends_at' => Carbon::parse($startsAt)->addHour(),
            'is_public' => $public,
            'rsvp_enabled' => $rsvp,
        ]);
    }
}
