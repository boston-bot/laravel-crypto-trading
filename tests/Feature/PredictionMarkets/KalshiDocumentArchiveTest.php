<?php

namespace Tests\Feature\PredictionMarkets;

use App\Models\User;
use App\Services\PredictionMarkets\KalshiCostStudy;
use App\Services\PredictionMarkets\KalshiCpiMarketDataProvider;
use App\Services\PredictionMarkets\KalshiDocumentArchive;
use App\Services\PredictionMarkets\KalshiDocumentHttp;
use App\Services\PredictionMarkets\MarketDataObservation;
use App\Services\PredictionMarkets\MarketIngestion;
use Carbon\CarbonImmutable;
use Illuminate\Database\RecordsNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\KalshiMarketDataFixture as Fixture;
use Tests\TestCase;

class KalshiDocumentArchiveTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-07T05:00:00.123456Z');
        $this->actor = User::factory()->create();
        config(['mcp.operator_emails' => [$this->actor->email], 'prediction_markets.enabled' => true,
            'prediction_markets.market_observations_enabled' => true, 'prediction_markets.documents_enabled' => true]);
        $this->fakeDocuments();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function fakeDocuments(string $terms = '%PDF-1.7 SYNTHETIC CPI'): void
    {
        Http::swap((new Factory)->preventStrayRequests());
        Http::fake([
            KalshiDocumentHttp::SOURCES['cpi_terms'] => Http::response($terms, 200, ['Content-Type' => 'application/pdf']),
            KalshiDocumentHttp::SOURCES['fee_schedule'] => Http::response('%PDF-1.7 SYNTHETIC FEES', 200, ['Content-Type' => 'application/pdf']),
            KalshiDocumentHttp::SOURCES['fee_rounding'] => Http::response('# SYNTHETIC rounding', 200, ['Content-Type' => 'text/markdown']),
        ]);
    }

    private function collect(?string $request = null, array $resources = ['cpi_terms', 'fee_rounding'], ?int $cost = null, bool $dry = false): array
    {
        return app(KalshiDocumentArchive::class)->collect($this->actor, $request ?? (string) Str::uuid(), $resources, $cost, $dry);
    }

    public function test_exact_bytes_receipts_deduplication_and_idempotency_are_distinct(): void
    {
        $request = (string) Str::uuid();
        $first = $this->collect($request);
        $this->assertSame('completed', $first['status']);
        $this->assertSame($first, $this->collect(strtoupper($request), ['fee_rounding', 'cpi_terms']));
        Http::assertSentCount(2);
        $doc = DB::table('pm_documents')->where('resource', 'cpi_terms')->sole();
        $this->assertSame('%PDF-1.7 SYNTHETIC CPI', base64_decode($doc->body_base64, true));
        $this->assertSame(hash('sha256', base64_decode($doc->body_base64, true)), $doc->sha256);
        $this->assertSame(strlen(base64_decode($doc->body_base64, true)), $doc->byte_count);
        CarbonImmutable::setTestNow('2026-12-07T05:01:00.987654Z');
        $second = $this->collect();
        $this->assertDatabaseCount('pm_documents', 2);
        $this->assertSame($first['documents'][0]['document_id'], $second['documents'][0]['document_id']);
        $this->assertSame('2026-12-07T05:01:00.987654Z', $second['documents'][0]['retrieved_at']);
        $this->assertSame('2026-12-07T05:00:00.123456Z', CarbonImmutable::parse($doc->first_retrieved_at)->format('Y-m-d\TH:i:s.u\Z'));
        $this->assertFalse($first['documents'][0]['reviewed_byte_profile']);
        $this->assertArrayNotHasKey('body_base64', $first['documents'][0]);
        $this->assertFalse($first['rules_semantics_verified']);
        $this->assertFalse($first['eligible_for_paper']);
        $this->assertFalse($first['execution_authorized']);
        $this->assertDatabaseCount('pm_paper_orders', 0);
        $this->assertDatabaseCount('mcp_execution_intents', 0);
        Http::assertSent(fn ($r) => $r->method() === 'GET' && ! $r->hasHeader('Authorization') && ! $r->hasHeader('KALSHI-ACCESS-KEY'));
    }

    public function test_changed_bytes_at_the_same_url_create_an_unreviewed_new_version(): void
    {
        $first = $this->collect();
        $this->fakeDocuments('%PDF-1.7 SYNTHETIC CHANGED');
        $second = $this->collect();
        $this->assertDatabaseCount('pm_documents', 3);
        $this->assertNotSame($first['documents'][0]['sha256'], $second['documents'][0]['sha256']);
        $this->assertFalse($second['documents'][0]['reviewed_byte_profile']);
    }

    public function test_review_uses_publication_cutoff_when_concurrent_reads_finish_out_of_order(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('SQLite corruption fixture; PostgreSQL history is immutable.');
        }
        $request = (string) Str::uuid();
        $result = $this->collect($request);
        // Reconstruct only the timing relation of two concurrent synthetic reads:
        // another copy was retrieved later but published before this earlier receipt.
        DB::table('pm_documents')->update(['first_retrieved_at' => '2026-12-07 05:00:01.000000']);
        DB::table('pm_data_results')->update(['created_at' => '2026-12-07 05:00:02.000000']);
        $this->assertSame($result, app(KalshiDocumentArchive::class)->show($this->actor, $request));
        DB::table('pm_documents')->update(['first_retrieved_at' => '2026-12-07 05:00:03.000000']);
        $this->expectException(\RuntimeException::class);
        app(KalshiDocumentArchive::class)->show($this->actor, $request);
    }

    public function test_retained_evidence_can_be_reviewed_after_gates_close_without_http(): void
    {
        $request = (string) Str::uuid();
        $first = $this->collect($request);
        config(['prediction_markets.documents_enabled' => false, 'prediction_markets.enabled' => false]);
        $this->fakeDocuments();
        $this->assertSame($first, app(KalshiDocumentArchive::class)->show($this->actor, strtoupper($request)));
        $this->artisan('prediction:documents', ['--actor' => $this->actor->id, '--request' => $request, '--show' => true])
            ->expectsOutputToContain('completed')->assertSuccessful();
        Http::assertNothingSent();
        $other = User::factory()->create();
        config(['mcp.operator_emails' => [$other->email]]);
        $this->expectException(RecordsNotFoundException::class);
        app(KalshiDocumentArchive::class)->show($other, $request);
    }

    #[DataProvider('unavailable')]
    public function test_failed_selected_document_publishes_no_partial_archive_or_hostile_body(int $status, string $body): void
    {
        Http::swap((new Factory)->preventStrayRequests());
        Http::fake([
            KalshiDocumentHttp::SOURCES['cpi_terms'] => Http::response('%PDF-1.7 SYNTHETIC', 200),
            KalshiDocumentHttp::SOURCES['fee_schedule'] => Http::response($body, $status),
        ]);
        $request = (string) Str::uuid();
        $result = $this->collect($request, ['cpi_terms', 'fee_schedule']);
        $this->assertSame('rejected', $result['status']);
        $this->assertSame($result, $this->collect($request, ['cpi_terms', 'fee_schedule']));
        $this->assertDatabaseCount('pm_documents', 0);
        $this->assertDatabaseCount('pm_data_results', 1);
        $this->assertStringNotContainsString('SECRET', DB::table('pm_data_results')->value('payload'));
        Http::assertSentCount(2);
    }

    public static function unavailable(): array
    {
        return [[429, 'SECRET'], [302, 'SECRET'], [500, 'SECRET'], [200, '<html>SECRET</html>'], [200, ''], [200, str_repeat('x', 2097153)]];
    }

    public function test_invalid_utf8_rounding_is_not_archived(): void
    {
        Http::swap((new Factory)->preventStrayRequests());
        Http::fake([KalshiDocumentHttp::SOURCES['fee_rounding'] => Http::response("\xFF", 200)]);
        $this->assertSame('rejected', $this->collect(resources: ['fee_rounding'])['status']);
        $this->assertDatabaseCount('pm_documents', 0);
    }

    public function test_gates_revocation_dry_run_and_cli_do_not_write_trading_state(): void
    {
        config(['prediction_markets.documents_enabled' => false]);
        $this->assertSame(['status' => 'disabled'], $this->collect());
        Http::assertNothingSent();
        config(['prediction_markets.documents_enabled' => true]);
        $this->artisan('prediction:documents', ['--actor' => $this->actor->id, '--request' => (string) Str::uuid(),
            '--resource' => ['cpi_terms'], '--dry-run' => true])->expectsOutputToContain('dry_run')->assertSuccessful();
        $this->assertDatabaseCount('pm_documents', 0);
        $this->assertDatabaseCount('pm_data_requests', 0);
        Http::swap((new Factory)->preventStrayRequests());
        Http::fake(function () {
            config(['prediction_markets.documents_enabled' => false]);

            return Http::response('%PDF-1.7 SYNTHETIC');
        });
        $this->assertSame('rejected', $this->collect(resources: ['cpi_terms'])['status']);
        $this->assertDatabaseCount('pm_documents', 0);
        $this->assertDatabaseCount('pm_data_results', 1);
    }

    public function test_invalid_sources_and_changed_inputs_are_refused_before_network(): void
    {
        foreach ([[], ['http://127.0.0.1/'], ['cpi_terms', 'cpi_terms'], ['unknown']] as $resources) {
            try {
                $this->collect(resources: $resources);
                $this->fail('Invalid source accepted.');
            } catch (\RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
        Http::assertNothingSent();
        $request = (string) Str::uuid();
        $this->collect($request);
        $this->expectException(\RuntimeException::class);
        $this->collect($request, ['fee_schedule']);
    }

    public function test_pending_claim_does_not_replay_network(): void
    {
        $this->collect();
        $row = DB::table('pm_data_requests')->sole();
        $request = (string) Str::uuid();
        DB::table('pm_data_requests')->insert(['user_id' => $this->actor->id, 'request_id' => $request,
            'fingerprint' => $row->fingerprint, 'inputs' => $row->inputs, 'created_at' => $row->created_at]);
        $this->assertSame('pending_or_interrupted', $this->collect($request)['status']);
        Http::assertSentCount(2);
    }

    private function costStudy(): int
    {
        CarbonImmutable::setTestNow('2026-12-06T18:00:10.123456Z');
        $series = Fixture::series();
        $series['series']['contract_terms_url'] = KalshiDocumentHttp::SOURCES['cpi_terms'];
        Http::swap((new Factory)->preventStrayRequests());
        Http::fake([
            'external-api.kalshi.com/trade-api/v2/markets?*' => Http::response(['markets' => [Fixture::market()], 'cursor' => '']),
            'external-api.kalshi.com/trade-api/v2/markets/orderbooks?*' => Http::response(['orderbooks' => [Fixture::book()]]),
            'external-api.kalshi.com/trade-api/v2/series/KXCPI' => Http::response($series),
            'external-api.kalshi.com/trade-api/v2/markets/KXCPI-26NOV-T0.2' => Http::response(['market' => Fixture::market()]),
            'external-api.kalshi.com/trade-api/v2/events/KXCPI-26NOV?*' => Http::response(Fixture::event()),
        ]);
        app(MarketIngestion::class)->ingest($this->actor, app(KalshiCpiMarketDataProvider::class));
        $snapshot = DB::table('pm_snapshots')->value('id');
        app(MarketDataObservation::class)->collect($this->actor, (string) Str::uuid(), [$snapshot]);
        app(KalshiCostStudy::class)->study($this->actor, (string) Str::uuid(), $snapshot, DB::table('pm_data_results')->value('id'), Fixture::fills(), '0.0001');
        $id = DB::table('pm_data_results')->max('id');
        CarbonImmutable::setTestNow('2026-12-07T05:00:00.123456Z');
        $this->fakeDocuments();

        return $id;
    }

    public function test_binding_freezes_owned_cost_identity_and_exact_bytes_without_backdating_approval(): void
    {
        $cost = $this->costStudy();
        $result = $this->collect(resources: ['cpi_terms', 'fee_schedule', 'fee_rounding'], cost: $cost);
        $binding = $result['binding'];
        $this->assertTrue($binding['contract_reference_matches']);
        $this->assertTrue($binding['fee_schedule_reference_matches']);
        $this->assertTrue($binding['rounding_reference_matches']);
        $this->assertFalse($binding['all_document_profiles_reviewed']);
        $this->assertSame($cost, $binding['cost_study_id']);
        $this->assertSame(DB::table('pm_data_results')->where('id', $cost)->value('fingerprint'), $binding['cost_study_fingerprint']);
        $this->assertSame($result['documents'][0]['sha256'], $binding['bound_hashes']['cpi_terms']);
        $this->assertSame('2026-12-07T05:00:00.123456Z', $binding['binding_available_at']);
        $this->assertContains('DOCUMENTS_NOT_AVAILABLE_AT_ORIGINAL_STUDY_TIME', $binding['reasons']);
        $this->assertFalse($result['fee_applicability_verified']);
        $this->assertFalse($result['eligible_for_paper']);
        $this->assertSame(KalshiCostStudy::VERSION, json_decode(DB::table('pm_data_results')->where('id', $cost)->value('payload'), true)['version']);
        $other = User::factory()->create();
        config(['mcp.operator_emails' => [$other->email]]);
        $this->expectException(\RuntimeException::class);
        app(KalshiDocumentArchive::class)->collect($other, (string) Str::uuid(), ['cpi_terms'], $cost);
    }

    public function test_wrong_result_type_and_future_cost_study_are_refused_before_network(): void
    {
        $id = $this->costStudy();
        foreach ([$id - 1, $id] as $cost) {
            CarbonImmutable::setTestNow($cost === $id ? '2026-12-05T05:00:00Z' : '2026-12-07T05:00:00Z');
            try {
                $this->collect(cost: $cost);
                $this->fail('Unavailable study accepted.');
            } catch (\RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
        Http::assertNothingSent();
    }
}
