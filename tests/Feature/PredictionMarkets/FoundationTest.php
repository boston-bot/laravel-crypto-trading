<?php

namespace Tests\Feature\PredictionMarkets;

use App\Models\User;
use App\Services\PredictionMarkets\FixtureMarketDataProvider;
use App\Services\PredictionMarkets\MarketIngestion;
use App\Services\PredictionMarkets\MarketPage;
use App\Services\PredictionMarkets\MarketSnapshot;
use App\Services\PredictionMarkets\PredictionConfiguration;
use App\Services\PredictionMarkets\PredictionMarketDataProvider;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\McpFixture;
use Tests\TestCase;

class FoundationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-06T18:00:10Z');
        config(['mcp.operator_emails' => ['operator@example.test'], 'prediction_markets.enabled' => true]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function operator(): User
    {
        return User::factory()->create(['email' => 'operator@example.test']);
    }

    private function record(): array
    {
        return app(FixtureMarketDataProvider::class)->discoverMarkets()->markets[0];
    }

    private function provider(array $pages): PredictionMarketDataProvider
    {
        return new class($pages) implements PredictionMarketDataProvider
        {
            public function __construct(private array $pages) {}

            public function identity(): string
            {
                return 'synthetic_fixture_v1';
            }

            public function capabilities(): array
            {
                return ['synthetic' => true];
            }

            public function discoverMarkets(?string $cursor = null): MarketPage
            {
                $page = $this->pages[$cursor ?? 'start'];
                if ($page instanceof \Throwable) {
                    throw $page;
                }

                return $page;
            }
        };
    }

    public function test_fixture_ingestion_is_idempotent_scoped_and_has_no_network_or_paper_writes(): void
    {
        $actor = $this->operator();
        $service = app(MarketIngestion::class);
        foreach ([1, 2] as $_) {
            $this->assertSame('completed', $service->ingest($actor, app(FixtureMarketDataProvider::class))['status']);
        }
        $this->assertDatabaseCount('pm_events', 1);
        $this->assertDatabaseCount('pm_markets', 1);
        $this->assertDatabaseCount('pm_snapshots', 1);
        $this->assertDatabaseCount('pm_runs', 2);
        $this->assertDatabaseCount('mcp_execution_intents', 0);
        Http::assertNothingSent();
        $snapshot = DB::table('pm_snapshots')->first();
        $this->assertSame('0.55', json_decode($snapshot->payload, true)['quote']['yes_ask']);
        $this->assertSame(hash('sha256', json_encode($this->record(), JSON_THROW_ON_ERROR)), $snapshot->source_hash);
        $this->actingAs($actor)->get('/mcp/prediction-markets')->assertOk()
            ->assertSee('RESEARCH / PAPER ONLY')->assertSee('SYNTHETIC-CPI-THRESHOLD')
            ->assertSee('FEES_UNKNOWN')->assertSee('DEPTH_MISSING')->assertSee('RULES_UNVERIFIED');
    }

    public function test_disabled_and_dry_run_do_not_write_even_run_history(): void
    {
        $actor = $this->operator();
        $service = app(MarketIngestion::class);
        $this->assertSame('dry_run', $service->ingest($actor, app(FixtureMarketDataProvider::class), true)['status']);
        config(['prediction_markets.enabled' => false]);
        $this->assertSame('disabled', $service->ingest($actor, $this->provider(['start' => new RuntimeException('must not read')]))['status']);
        $this->assertDatabaseCount('pm_runs', 0);
        $this->assertDatabaseCount('pm_markets', 0);
        $this->actingAs($actor)->get('/mcp/prediction-markets')->assertNotFound();
    }

    public function test_all_pages_publish_together_and_duplicate_items_do_not_duplicate_snapshots(): void
    {
        $one = $this->record();
        $two = $one;
        $two['external_id'] = 'SECOND-THRESHOLD';
        $two['rules']['threshold'] = '4.0';
        $provider = $this->provider(['start' => new MarketPage([$one], 'second'), 'second' => new MarketPage([$one, $two], null)]);
        $this->assertSame(2, app(MarketIngestion::class)->ingest($this->operator(), $provider)['markets']);
        $this->assertDatabaseCount('pm_events', 1);
        $this->assertDatabaseCount('pm_snapshots', 2);
    }

    #[DataProvider('failureModes')]
    public function test_failed_reads_do_not_publish_partial_data_or_store_exception_text(string $mode): void
    {
        $one = $this->record();
        $two = $one;
        $two['quote']['yes_ask'] = '0.56';
        $pages = match ($mode) {
            'timeout' => ['start' => new MarketPage([$one], 'next'), 'next' => new RuntimeException('secret-token')],
            'loop' => ['start' => new MarketPage([$one], 'next'), 'next' => new MarketPage([$one], 'next')],
            'duplicate' => ['start' => new MarketPage([$one, $two], null)],
            'malformed' => ['start' => new MarketPage([$one, []], null)],
            'empty_cursor' => ['start' => new MarketPage([$one], '')],
            'oversized_page' => ['start' => new MarketPage(array_fill(0, 76, $one), null)],
            'cap' => ['start' => new MarketPage([$one], 'next'), 'next' => new MarketPage([$one], null)],
        };
        if ($mode === 'cap') {
            config(['prediction_markets.max_pages' => 1]);
        }
        try {
            app(MarketIngestion::class)->ingest($this->operator(), $this->provider($pages));
            $this->fail('Invalid input accepted');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('no partial', $exception->getMessage());
            $this->assertNull($exception->getPrevious());
        }
        $this->assertDatabaseCount('pm_events', 0);
        $this->assertDatabaseCount('pm_snapshots', 0);
        $this->assertSame('INGESTION_REJECTED', DB::table('pm_runs')->value('reason'));
        $this->assertStringNotContainsString('secret-token', json_encode(DB::table('pm_runs')->get()));
    }

    public static function failureModes(): array
    {
        return array_map(fn ($mode) => [$mode], ['timeout', 'loop', 'duplicate', 'malformed', 'cap', 'empty_cursor', 'oversized_page']);
    }

    public function test_changed_rules_preserve_both_revisions_and_prevent_identity_reassignment(): void
    {
        $actor = $this->operator();
        $service = app(MarketIngestion::class);
        $one = $this->record();
        $service->ingest($actor, $this->provider(['start' => new MarketPage([$one], null)]));
        $one['rules']['version'] = 'fixture-v2';
        $service->ingest($actor, $this->provider(['start' => new MarketPage([$one], null)]));
        $this->assertDatabaseCount('pm_snapshots', 2);
        $this->assertSame(2, DB::table('pm_snapshots')->distinct()->count('rules_hash'));
        $one['canonical_key'] = 'different-event';
        try {
            $service->ingest($actor, $this->provider(['start' => new MarketPage([$one], null)]));
            $this->fail('Identity reassignment accepted');
        } catch (RuntimeException) {
            $this->assertDatabaseCount('pm_events', 1);
            $this->assertDatabaseCount('pm_snapshots', 2);
        }
    }

    public function test_explorer_permissions_filters_scoping_and_escaped_provider_text(): void
    {
        $this->get('/mcp/prediction-markets')->assertRedirect('/login');
        $other = User::factory()->create();
        $this->actingAs($other)->get('/mcp/prediction-markets')->assertForbidden();
        $actor = $this->operator();
        $record = $this->record();
        $record['title'] = '<script>alert(1)</script>';
        app(MarketIngestion::class)->ingest($actor, $this->provider(['start' => new MarketPage([$record], null)]));
        $this->actingAs($actor)->get('/mcp/prediction-markets')->assertOk()->assertDontSee($record['title'], false)->assertSee($record['title']);
        $this->get('/mcp/prediction-markets?category=sports')->assertSessionHasErrors('category');
        $this->get('/mcp/prediction-markets?page=-1')->assertSessionHasErrors('page');
        config(['mcp.operator_emails' => [$actor->email, $other->email]]);
        $this->actingAs($other)->get('/mcp/prediction-markets')->assertOk()->assertDontSee('alert(1)');
        app(MarketIngestion::class)->ingest($other, app(FixtureMarketDataProvider::class));
        $this->assertDatabaseCount('pm_markets', 2);
        $this->assertDatabaseCount('pm_snapshots', 2);
    }

    public function test_research_explorer_never_inherits_live_account_controls(): void
    {
        $actor = $this->operator();
        McpFixture::connection($actor);
        config(['mcp.brokerage_writes_enabled' => true, 'mcp.live_automation_enabled' => true]);
        $this->actingAs($actor)->get('/mcp/prediction-markets')->assertOk()
            ->assertDontSee('Enable automatic trading')->assertDontSee('Stop all submissions')
            ->assertDontSee('Resume new buys')->assertDontSee('name="account_scope"', false)
            ->assertSee('RESEARCH / PAPER ONLY');
        Http::assertNothingSent();
    }

    public function test_command_requires_explicit_fixture_and_authorized_actor(): void
    {
        $this->artisan('prediction:discover')->assertFailed();
        $other = User::factory()->create();
        $this->artisan('prediction:discover', ['--fixture' => true, '--actor' => $other->id])->assertFailed();
        $this->artisan('prediction:discover', ['--fixture' => true, '--actor' => $this->operator()->id, '--dry-run' => true])->assertSuccessful();
        $this->assertDatabaseCount('pm_runs', 0);
    }

    #[DataProvider('invalidRecords')]
    public function test_snapshot_rejects_malformed_or_unsupported_data(string $field, mixed $value): void
    {
        $record = $this->record();
        data_set($record, $field, $value);
        $this->expectException(\Throwable::class);
        MarketSnapshot::from($record, CarbonImmutable::now('UTC'));
    }

    public static function invalidRecords(): array
    {
        return [
            ['payout', '2'], ['payout', 1.0], ['category', 'sports'], ['currency', 'EUR'],
            ['quote.yes_ask', 0.55], ['quote.no_ask', '-0.1'], ['quote.yes_ask', '1.1'],
            ['quote.yes_bid', '0.56'], ['quote.yes_ask', '0.555'], ['tick_size', '0'],
            ['rules.metric', ''], ['rules.operator', 'approximately'], ['rules.threshold', 'NaN'],
            ['rules.timezone', 'bogus'], ['source_at', '2026-12-06T18:01:00Z'],
            ['source_at', '2026-02-30T00:00:00Z'], ['source_at', '2026-12-06'], ['close_at', null],
        ];
    }

    public function test_unknown_status_missing_quotes_and_age_are_explicitly_blocked(): void
    {
        $raw = $this->record();
        $raw['status'] = 'provider_mystery';
        $raw['quote']['yes_ask'] = null;
        $snapshot = MarketSnapshot::from($raw, CarbonImmutable::now('UTC'));
        $this->assertSame('unavailable', $snapshot->payload['normalized_status']);
        $this->assertContains('QUOTE_INCOMPLETE', $snapshot->reasons(CarbonImmutable::now('UTC')));
        $this->assertContains('MARKET_CLOSED_OR_UNAVAILABLE', $snapshot->reasons(CarbonImmutable::now('UTC')));
        $this->assertNotContains('QUOTE_STALE', $snapshot->reasons(CarbonImmutable::parse('2026-12-06T18:01:00Z')));
        $this->assertContains('QUOTE_STALE', $snapshot->reasons(CarbonImmutable::parse('2026-12-06T18:01:01Z')));
    }

    public function test_unknown_configuration_and_risk_bounds_fail_closed(): void
    {
        foreach (['enabled' => 'false-ish', 'paper_event_loss_pct' => '21', 'max_pages' => 0, 'categories' => ['politics']] as $key => $value) {
            $old = config('prediction_markets.'.$key);
            config(['prediction_markets.'.$key => $value]);
            try {
                app(PredictionConfiguration::class)->validate();
                $this->fail('Invalid config accepted');
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            } finally {
                config(['prediction_markets.'.$key => $old]);
            }
        }
    }
}
