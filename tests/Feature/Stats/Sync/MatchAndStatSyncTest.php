<?php

namespace Tests\Feature\Stats\Sync;

use App\Models\ExternalEntityMapping;
use App\Models\ExternalImportRun;
use App\Models\ExternalTeamSeasonConfig;
use App\Models\Season;
use App\Models\StatisticRow;
use App\Models\StatisticSet;
use App\Models\Team;
use App\Models\User;
use App\Services\Stats\DTO\NormalizedRowDTO;
use App\Services\Stats\DTO\NormalizedTableDTO;
use App\Services\Stats\Extractors\CzBasketball\MatchDetailBoxscoreExtractor;
use App\Services\Stats\Sync\MatchSyncService;
use App\Services\Stats\Sync\StatisticSetService;
use App\Services\Stats\Sync\StatisticSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MatchAndStatSyncTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('invalidPlayerMappings')]
    public function test_it_keeps_a_boxscore_row_without_linking_an_invalid_player_mapping(string $invalidMapping): void
    {
        $season = Season::create(['name' => '2025/2026', 'is_active' => true]);
        $team = Team::create(['name' => ['cs' => 'Sokol Kbely E'], 'slug' => 'sokol-kbely-e']);
        $match = app(MatchSyncService::class)->sync($team, $season, [
            'external_match_id' => '519196',
            'scheduled_at' => '2025-01-09 19:45:00',
            'home_team' => 'Baník Praha',
            'away_team' => 'Sokol Kbely E',
            'score' => '56:60',
            'status' => 'completed',
        ]);
        ExternalTeamSeasonConfig::create([
            'team_id' => $team->id,
            'season_id' => $season->id,
            'source_key' => 'czbasketball',
            'external_team_id' => '123',
            'external_season_year' => 2025,
            'team_season_url' => 'https://cz.basketball/tym/123',
            'matches_list_url' => 'https://cz.basketball/tym/123/zapasy',
        ]);

        $valid = User::factory()->create();
        $other = User::factory()->create(['name' => 'Testovací hráč']);
        $attributes = ['source_key' => 'czbasketball', 'season_id' => $season->id, 'entity_type' => 'player'];
        $mapping = ExternalEntityMapping::create($attributes + [
            'external_id' => '11246',
            'identity_key' => '11246',
            'internal_type' => $invalidMapping === 'wrong type' ? Team::class : User::class,
            'internal_id' => $invalidMapping === 'missing user' ? 99999 : $other->id,
        ]);
        if ($invalidMapping === 'ambiguous') {
            $pastSeason = Season::create(['name' => '2024/2025']);
            ExternalEntityMapping::create(array_replace($mapping->getAttributes(), [
                'season_id' => $pastSeason->id,
                'internal_id' => $valid->id,
            ]));
        }
        ExternalEntityMapping::create($attributes + [
            'external_id' => '11247',
            'identity_key' => '11247',
            'internal_type' => User::class,
            'internal_id' => $valid->id,
        ]);

        $run = ExternalImportRun::start('czbasketball', $season->id, $team->id, 'match_detail', '519196');
        $table = new NormalizedTableDTO('Sokol Kbely E', [], [
            new NormalizedRowDTO(['pts' => 9], rowLabel: 'Testovací hráč', metadata: ['external_player_id' => '11246']),
            new NormalizedRowDTO(['pts' => 3], rowLabel: 'Spárovaný hráč', metadata: ['external_player_id' => '11247']),
        ]);
        app(StatisticSyncService::class)->syncMatchBoxscore($match, $table, $run, ['process_finances' => false]);

        $rows = StatisticRow::where('basketball_match_id', $match->id);
        $unlinked = (clone $rows)->whereNull('player_id')->sole();
        $this->assertSame('Testovací hráč', $unlinked->row_label);
        $this->assertSame('11246', $unlinked->source_metadata['player_external_id']);
        $this->assertSame(9, $unlinked->values['pts']);
        $this->assertSame(3, $rows->where('player_id', $valid->id)->sole()->values['pts']);
        $this->assertSame(1, $run->logs()->where('action', 'warning')->count());
        $this->assertSame(2, User::count());
        $this->assertSame($mapping->internal_id, $mapping->fresh()->internal_id);
    }

    public static function invalidPlayerMappings(): array
    {
        return [
            'deleted account' => ['missing user'],
            'wrong entity type' => ['wrong type'],
            'multiple accounts' => ['ambiguous'],
        ];
    }

    public function test_it_syncs_match_and_statistics()
    {
        $season = Season::create(['name' => '2025/2026', 'is_active' => true]);
        $team = Team::create(['name' => ['cs' => 'Sokol Kbely E'], 'slug' => 'sokol-kbely-e']);

        // Mock match list data
        $matchData = [
            'external_match_id' => '519196',
            'scheduled_at' => '2025-01-09 19:45:00',
            'home_team' => 'Baník Praha',
            'away_team' => 'Sokol Kbely E',
            'score' => '56:60',
            'status' => 'completed',
        ];

        $matchSync = $this->app->make(MatchSyncService::class);
        $match = $matchSync->sync($team, $season, $matchData);

        $this->assertNotNull($match);
        $this->assertEquals(56, $match->score_home);
        $this->assertEquals(60, $match->score_away);
        $this->assertFalse($match->is_home);
        $this->assertEquals('Baník Praha', $match->opponent->name);

        // Mock boxscore data from fixture
        $html = file_get_contents(base_path('tests/Fixtures/Stats/CzBasketball/match_detail.html'));
        $extractor = $this->app->make(MatchDetailBoxscoreExtractor::class);
        $extracted = $extractor->extract($html);

        // Marek Novotný has external_id 11246
        $user = User::create([
            'name' => 'Marek Novotný',
            'email' => 'marek@example.com',
            'password' => 'pass',
        ]);
        ExternalEntityMapping::create([
            'source_key' => 'czbasketball',
            'season_id' => $season->id,
            'entity_type' => 'player',
            'external_id' => '11246',
            'internal_type' => User::class,
            'internal_id' => $user->id,
            'identity_key' => '11246',
        ]);

        $statSync = $this->app->make(StatisticSyncService::class);
        foreach ($extracted['tables'] as $table) {
            $statSync->syncMatchBoxscore($match, $table);
        }

        // Check statistic rows
        $boxscoreSet = StatisticSet::where('slug', StatisticSetService::MATCH_BOXSCORE_SET)->first();
        $this->assertNotNull($boxscoreSet);

        // Check Marek Novotny's row
        $row = StatisticRow::where('statistic_set_id', $boxscoreSet->id)
            ->where('player_id', $user->id)
            ->where('basketball_match_id', $match->id)
            ->first();

        $this->assertNotNull($row);
        $this->assertEquals(9, $row->values['pts'] ?? 0);
        $this->assertEquals(3, $row->values['fg3_made'] ?? 0);

        // Check recomputations
        $summarySet = StatisticSet::where('slug', StatisticSetService::PLAYER_SEASON_SUMMARY_SET)->first();
        $summaryRow = StatisticRow::where('statistic_set_id', $summarySet->id)
            ->where('player_id', $user->id)
            ->where('season_id', $season->id)
            ->first();

        $this->assertNotNull($summaryRow);
        $this->assertEquals(9, $summaryRow->values['pts_total']);
        $this->assertEquals(1, $summaryRow->values['gp']);
    }
}
