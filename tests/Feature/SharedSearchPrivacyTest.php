<?php

namespace Tests\Feature;

use App\Filament\GlobalSearch\AiGlobalSearchProvider;
use App\Models\AiDocument;
use App\Services\AiIndexService;
use App\Services\AiSearchService;
use App\Services\AiSettingsService;
use App\Services\BackendSearchService;
use App\Services\SearchService;
use App\Services\TextExtractionService;
use Filament\GlobalSearch\GlobalSearchResults;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Mockery\MockInterface;
use Tests\TestCase;

class SharedSearchPrivacyTest extends TestCase
{
    public function test_indexed_text_writes_valid_json_and_reads_legacy_text(): void
    {
        $document = $this->document('frontend', 'frontend.resource', 'public-page', 'Členská sekce');
        $document->update(['summary' => ['cs' => 'Nápověda', 'en' => 'Help']]);

        $stored = DB::table('ai_documents')->find($document->id);
        $this->assertSame('"Členská sekce"', $stored->title);
        $this->assertSame('"Členská sekce"', $stored->content);
        $this->assertSame(['cs' => 'Nápověda', 'en' => 'Help'], json_decode($stored->summary, true, flags: JSON_THROW_ON_ERROR));
        $this->assertSame('Členská sekce', $document->fresh()->title);
        $this->assertSame('Nápověda', $document->fresh()->getLocalizedValue('summary'));

        DB::table('ai_documents')->where('id', $document->id)->update(['title' => 'Původní text']);

        $this->assertSame('Původní text', $document->fresh()->getLocalizedValue('title'));
    }

    public function test_legacy_account_documents_are_excluded_before_result_limits(): void
    {
        $this->actingAs($this->createMember());
        for ($i = 0; $i < 105; $i++) {
            $this->document('member', 'member.resource', 'account-'.$i, 'Profil soukromého účtu');
        }
        $safe = $this->document('member', 'member.navigation', 'member.profile.edit', 'Profil');
        $this->document('member', 'member.navigation', 'inactive', 'Profil', ['is_active' => false]);

        $this->assertSame([$safe->id], app(AiIndexService::class)->search('profil', 'cs', 1, 'member')->pluck('id')->all());
        $this->assertSame(['Profil'], app(SearchService::class)->search('profil', 1, 'member')->pluck('title')->all());
        $this->assertSame(['Profil'], app(BackendSearchService::class)->search('profil', 'member')->pluck('title')->all());
    }

    public function test_search_context_does_not_grant_member_or_documentation_access(): void
    {
        $this->document('member', 'member.navigation', 'member.profile.edit', 'Profil');
        $doc = $this->document('documentation', 'documentation.resource', 'docs/profile', 'Profil administrace');
        $index = app(AiIndexService::class);

        $this->assertCount(0, $index->search('profil', 'cs', 10, 'member'));
        $this->assertCount(0, $index->search('profil', 'cs', 10, 'admin'));
        $this->assertCount(0, $index->search('profil', 'cs', 10, 'frontend'));

        $this->actingAs($this->createMember());
        $this->assertCount(0, $index->search('profil', 'cs', 10, 'admin'));

        $this->actingAs($this->createAdmin());
        $this->assertSame([$doc->id], $index->search('profil', 'cs', 10, 'admin')->pluck('id')->all());
    }

    public function test_team_navigation_requires_existing_team_permission(): void
    {
        $this->document('member', 'member.navigation', 'member.teams.index', 'Týmy');
        $member = $this->createMember();
        $this->actingAs($member);
        $this->assertCount(0, app(AiIndexService::class)->search('týmy', 'cs', 10, 'member'));

        $member->givePermissionTo('manage_teams');
        $this->assertCount(1, app(AiIndexService::class)->search('týmy', 'cs', 10, 'member'));
    }

    public function test_member_reindex_replaces_account_content_with_navigation_without_rendering(): void
    {
        config(['ai.indexing.skip_chunks' => true]);
        $admin = $this->createAdmin(['name' => 'Synthetic Account Name']);
        $this->actingAs($admin);
        $old = $this->document('member', 'member.resource', 'member.profile.edit', 'Private account', [
            'content' => 'Synthetic account details',
            'summary' => 'Synthetic old summary',
            'keywords' => ['Synthetic old keyword'],
        ]);
        $this->document('admin', 'admin.resource', 'old-admin-record', 'Old record');
        $index = \Mockery::mock(AiIndexService::class, [
            app(AiSettingsService::class), app(TextExtractionService::class),
        ])->makePartial();
        $index->shouldNotReceive('renderUrl');

        $this->assertGreaterThan(0, $index->reindex('cs', section: 'member'));
        $this->assertSame(0, $index->reindex('cs', section: 'admin'));
        $this->assertAuthenticatedAs($admin);
        $this->assertSame('member.navigation', $old->fresh()->type);
        $this->assertStringNotContainsString('Synthetic', $old->fresh()->content);
        $this->assertStringNotContainsString('Synthetic', $old->fresh()->summary);
        $this->assertSame([], $old->fresh()->keywords);
        $this->assertDatabaseMissing('ai_documents', ['type' => 'admin.resource']);
    }

    public function test_legacy_documents_cannot_be_sent_for_ai_enrichment(): void
    {
        Http::fake();
        foreach (['member', 'admin'] as $section) {
            $doc = $this->document($section, $section.'.resource', 'old-'.$section, 'Old account content');
            $this->assertFalse(app(AiIndexService::class)->enrichWithAi($doc));
        }
        Http::assertNothingSent();
    }

    public function test_ai_context_only_contains_authorized_shared_navigation(): void
    {
        $this->actingAs($this->createMember());
        $this->document('member', 'member.resource', 'old-account', 'Profil', ['content' => 'SYNTHETIC_PRIVATE_SENTINEL']);
        $safe = $this->document('member', 'member.navigation', 'member.profile.edit', 'Profil');
        $this->mock(AiSettingsService::class, function (MockInterface $mock) {
            $mock->shouldReceive('getSettings')->andReturn(['enabled' => true, 'openai_api_key' => 'test-only']);
            $mock->shouldReceive('logRequest')->once();
        });
        Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => 'Otevřete profil.']]]])]);

        $response = app(AiSearchService::class)->ask('profil', 'cs', 'member');

        $this->assertSame([$safe->id], $response['sources']->pluck('id')->all());
        Http::assertSent(fn ($request) => ! str_contains($request->body(), 'SYNTHETIC_PRIVATE_SENTINEL'));
    }

    public function test_filament_shared_results_hide_old_records_and_inactive_documents(): void
    {
        $this->actingAs($this->createAdmin());
        $this->document('admin', 'admin.resource', 'old-admin', 'Profil soukromého účtu');
        $this->document('documentation', 'documentation.resource', 'inactive-doc', 'Profil starý', ['is_active' => false]);
        $this->document('documentation', 'documentation.resource', 'docs/profile', 'Profil nápověda');
        $provider = new class extends AiGlobalSearchProvider
        {
            public function sharedResults(string $query): GlobalSearchResults
            {
                $results = GlobalSearchResults::make();
                $this->addAiResults($results, $query, 'cs');

                return $results;
            }
        };

        $titles = $provider->sharedResults('PROFIL')->getCategories()->flatten(1)->pluck('title')->all();
        $this->assertSame(['Profil nápověda'], $titles);
    }

    private function document(string $section, string $type, string $source, string $title, array $attributes = []): AiDocument
    {
        return AiDocument::create(array_merge([
            'section' => $section,
            'type' => $type,
            'source' => $source,
            'title' => $title,
            'content' => $title,
            'url' => '/test-navigation',
            'locale' => 'cs',
            'checksum' => hash('sha256', $source),
            'is_active' => true,
        ], $attributes));
    }
}
