<?php

namespace Tests\Feature\Stats\Sync;

use App\Models\ExternalEntityMapping;
use App\Models\ExternalPlayerMatch;
use App\Models\Season;
use App\Models\Team;
use App\Models\User;
use App\Services\Stats\Contracts\StatFetcherInterface;
use App\Services\Stats\DTO\NormalizedRowDTO;
use App\Services\Stats\DTO\NormalizedTableDTO;
use App\Services\Stats\Extractors\CzBasketball\MatchDetailBoxscoreExtractor;
use App\Services\Stats\Extractors\CzBasketball\PlayerDetailExtractor;
use App\Services\Stats\Sync\ExternalPlayerMatchWriter;
use App\Services\Stats\Sync\PlayerSyncService;
use App\Services\Stats\Sync\StatisticSyncService;
use DomainException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class PlayerMatchPersistenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_boxscore_updates_exact_legacy_row_without_colliding_or_merging(): void
    {
        $user = User::factory()->create();
        $old = $this->match($user, ['opponent_name' => 'Old opponent', 'points' => 3]);
        $exact = $this->match($user, ['points' => 5]);

        $result = app(StatisticSyncService::class)->updateExternalPlayerMatch(
            $user->id, 'match-1', 'player-1', ['pts' => 12, 'assists' => 2], [],
            ['match_date' => '2026-11-29', 'opponent_name' => 'Opponent']
        );

        $this->assertSame($exact->id, $result->id);
        $this->assertSame(12, $exact->refresh()->points);
        $this->assertSame(3, $old->refresh()->points);
        $this->assertDatabaseCount('external_player_matches', 2);
    }

    public function test_changed_date_and_opponent_update_a_single_identity_in_place(): void
    {
        $user = User::factory()->create();
        $match = $this->match($user, ['assists' => 4, 'metadata' => ['retained' => true]]);

        $writer = app(ExternalPlayerMatchWriter::class);
        $values = ['match_date' => '2026-12-06', 'opponent_name' => 'Renamed opponent', 'points' => 0];
        $first = $writer->save($user->id, 'match-1', $values);
        $second = $writer->save($user->id, 'match-1', $values);

        $this->assertSame($match->id, $first->id);
        $this->assertSame($match->id, $second->id);
        $this->assertSame('2026-12-06', $second->match_date->toDateString());
        $this->assertSame(0, $second->points);
        $this->assertSame(4, $second->assists);
        $this->assertSame(['retained' => true], $second->metadata);
        $this->assertDatabaseCount('external_player_matches', 1);
    }

    public function test_ambiguous_legacy_rows_are_preserved_without_arbitrary_updates(): void
    {
        $user = User::factory()->create();
        $this->match($user, ['points' => 5]);
        $this->match($user, ['opponent_name' => 'Other opponent', 'points' => 7]);
        $before = ExternalPlayerMatch::all()->toArray();

        try {
            app(ExternalPlayerMatchWriter::class)->save($user->id, 'match-1', [
                'match_date' => '2026-12-06', 'opponent_name' => 'Unknown opponent', 'points' => 20,
            ]);
            $this->fail('Ambiguous identity must be rejected.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('Ambiguous external player match identity', $e->getMessage());
        }

        $this->assertSame($before, ExternalPlayerMatch::all()->toArray());
    }

    public function test_missing_optional_identity_fields_are_idempotent_and_sources_stay_separate(): void
    {
        $user = User::factory()->create();
        $writer = app(ExternalPlayerMatchWriter::class);
        $first = $writer->save($user->id, 'match-1', ['points' => 8]);
        $repeat = $writer->save($user->id, 'match-1', ['points' => 9]);
        $other = $writer->save($user->id, 'match-1', ['points' => 10], 'legacy');

        $this->assertSame($first->id, $repeat->id);
        $this->assertNotSame($first->id, $other->id);
        $this->assertSame(9, $first->refresh()->points);
        $this->assertDatabaseCount('external_player_matches', 2);
    }

    public function test_missing_external_id_uses_full_legacy_identity(): void
    {
        $user = User::factory()->create();
        $writer = app(ExternalPlayerMatchWriter::class);
        $first = $writer->save($user->id, null, ['match_date' => '2026-11-29', 'opponent_name' => 'Opponent']);
        $repeat = $writer->save($user->id, null, ['match_date' => '2026-11-29', 'opponent_name' => 'Opponent']);
        $other = $writer->save($user->id, null, ['match_date' => '2026-12-06', 'opponent_name' => 'Opponent']);

        $this->assertSame($first->id, $repeat->id);
        $this->assertNotSame($first->id, $other->id);
    }

    public function test_empty_boxscore_preserves_existing_statistics_and_match_information(): void
    {
        $user = User::factory()->create();
        $match = $this->match($user, ['points' => 18, 'assists' => 4, 'is_captain' => true]);

        $result = app(StatisticSyncService::class)->updateExternalPlayerMatch(
            $user->id, 'match-1', 'player-1', [], [], ['boxscore_synced_at' => now()]
        );

        $this->assertSame($match->id, $result->id);
        $this->assertSame(18, $result->points);
        $this->assertSame(4, $result->assists);
        $this->assertTrue($result->is_captain);
        $this->assertSame('Opponent', $result->opponent_name);
        $this->assertSame('2026-11-29', $result->match_date->toDateString());
    }

    public function test_writer_checks_parent_before_writing_a_foreign_key(): void
    {
        $this->expectException(ModelNotFoundException::class);
        app(ExternalPlayerMatchWriter::class)->save(999999, 'match-1', ['points' => 2]);
    }

    public function test_player_summary_import_reuses_identity_after_schedule_or_name_changes(): void
    {
        $user = User::factory()->create();
        $this->mapping($user->id, 'player-1');
        $match = $this->match($user, ['assists' => 5]);
        $fetcher = Mockery::mock(StatFetcherInterface::class);
        $fetcher->shouldReceive('fetch')->twice()->andReturn('player html');
        $extractor = Mockery::mock(PlayerDetailExtractor::class);
        $extractor->shouldReceive('extract')->twice()->andReturn(['data' => [
            'height' => null,
            'matches' => [['external_match_id' => 'match-1', 'match_date' => '2026-12-06', 'opponent_name' => 'Renamed opponent', 'points' => 10]],
        ]]);
        $service = new PlayerSyncService($fetcher, $extractor, app(StatisticSyncService::class), app(MatchDetailBoxscoreExtractor::class));

        $this->assertSame(1, $service->syncPlayer($user, ['excesive' => false]));
        $this->assertSame(1, $service->syncPlayer($user, ['excesive' => false]));

        $this->assertDatabaseCount('external_player_matches', 1);
        $this->assertSame('2026-12-06', $match->refresh()->match_date->toDateString());
        $this->assertSame(5, $match->assists);
    }

    public function test_forced_history_fetch_failure_preserves_existing_rows(): void
    {
        $user = User::factory()->create();
        $this->mapping($user->id, 'player-1');
        $match = $this->match($user, ['points' => 18, 'assists' => 4]);
        $before = $match->refresh()->toArray();
        $fetcher = Mockery::mock(StatFetcherInterface::class);
        $fetcher->shouldReceive('fetch')->once()->andThrow(new \RuntimeException('Source unavailable'));
        $service = new PlayerSyncService($fetcher, app(PlayerDetailExtractor::class), app(StatisticSyncService::class), app(MatchDetailBoxscoreExtractor::class));

        $service->syncExcesiveHistory($user, ['2026/2027'], null, ['force' => true]);

        $this->assertSame($before, $match->refresh()->toArray());
    }

    public function test_history_uses_exact_legacy_row_and_keeps_other_history(): void
    {
        $user = User::factory()->create();
        $this->mapping($user->id, 'player-1');
        $old = $this->match($user, ['opponent_name' => 'Old opponent', 'points' => 3]);
        $exact = $this->match($user, ['boxscore_synced_at' => now(), 'assists' => 2]);
        $fetcher = Mockery::mock(StatFetcherInterface::class);
        $fetcher->shouldReceive('fetch')->once()->andReturn('history html');
        $extractor = Mockery::mock(PlayerDetailExtractor::class);
        $extractor->shouldReceive('extract')->once()->andReturn(['data' => ['matches' => [[
            'external_match_id' => 'match-1', 'match_date' => '2026-11-29', 'opponent_name' => 'Opponent', 'points' => 12,
        ]]]]);
        $service = new PlayerSyncService($fetcher, $extractor, app(StatisticSyncService::class), app(MatchDetailBoxscoreExtractor::class));

        $service->syncExcesiveHistory($user, ['2026/2027'], null);

        $this->assertSame(12, $exact->refresh()->points);
        $this->assertSame(3, $old->refresh()->points);
        $this->assertDatabaseCount('external_player_matches', 2);
    }

    public function test_boxscore_skips_orphan_wrong_type_and_conflicting_mappings_but_saves_valid_players(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $this->mapping(999999, 'orphan');
        $this->mapping($user->id, 'wrong-type', Team::class);
        $this->mapping($user->id, 'conflict');
        $otherSeason = Season::create(['name' => '2025/2026']);
        $this->mapping($other->id, 'conflict', User::class, $otherSeason);
        $this->mapping($user->id, 'valid');
        $this->mapping($user->id, 'valid', User::class, $otherSeason);

        $rows = array_map(fn ($id) => new NormalizedRowDTO(['pts' => 12], metadata: ['external_player_id' => $id]), [
            'orphan', 'wrong-type', 'conflict', 'valid',
        ]);
        $fetcher = Mockery::mock(StatFetcherInterface::class);
        $fetcher->shouldReceive('fetch')->once()->andReturn('boxscore html');
        $extractor = Mockery::mock(MatchDetailBoxscoreExtractor::class);
        $extractor->shouldReceive('extract')->once()->andReturn([
            'data' => new NormalizedTableDTO('header', [], [], metadata: ['header' => [
                'date' => '29. 11. 2026', 'home_team' => 'Home', 'away_team' => 'Opponent',
            ]]),
            'tables' => [new NormalizedTableDTO('Home', [], $rows)],
        ]);
        $service = new PlayerSyncService($fetcher, app(PlayerDetailExtractor::class), app(StatisticSyncService::class), $extractor);

        $service->syncExternalMatchDetail($user, 'match-1', null);

        $this->assertDatabaseCount('external_player_matches', 1);
        $this->assertDatabaseHas('external_player_matches', ['user_id' => $user->id, 'external_id' => 'valid', 'points' => 12]);
        $this->assertDatabaseCount('external_entity_mappings', 6);
    }

    private function match(User $user, array $values = []): ExternalPlayerMatch
    {
        return ExternalPlayerMatch::create(array_merge([
            'user_id' => $user->id, 'source_key' => 'czbasketball', 'external_match_id' => 'match-1',
            'match_date' => '2026-11-29', 'opponent_name' => 'Opponent', 'points' => 1,
        ], $values));
    }

    private function mapping(int $userId, string $externalId, string $type = User::class, ?Season $season = null): void
    {
        $season ??= Season::firstOrCreate(['name' => '2026/2027'], ['is_active' => true]);
        ExternalEntityMapping::create([
            'source_key' => 'czbasketball', 'season_id' => $season->id, 'entity_type' => 'player',
            'external_id' => $externalId, 'internal_type' => $type, 'internal_id' => $userId,
            'identity_key' => $externalId,
        ]);
    }
}
