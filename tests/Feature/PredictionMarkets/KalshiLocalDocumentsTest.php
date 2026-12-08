<?php

namespace Tests\Feature\PredictionMarkets;

use App\Models\User;
use App\Services\PredictionMarkets\KalshiCostStudy;
use App\Services\PredictionMarkets\KalshiCpiMarketDataProvider;
use App\Services\PredictionMarkets\KalshiLocalDocument;
use App\Services\PredictionMarkets\KalshiLocalDocumentArchive;
use App\Services\PredictionMarkets\KalshiLocalDocumentBinding;
use App\Services\PredictionMarkets\MarketDataObservation;
use App\Services\PredictionMarkets\MarketIngestion;
use Carbon\CarbonImmutable;
use Illuminate\Database\RecordsNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\KalshiMarketDataFixture as Fixture;
use Tests\TestCase;

class KalshiLocalDocumentsTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-07T14:00:00.123456Z');
        $this->actor = User::factory()->create();
        config(['mcp.operator_emails' => [$this->actor->email], 'prediction_markets.enabled' => true,
            'prediction_markets.market_observations_enabled' => true, 'prediction_markets.document_imports_enabled' => true]);
        $this->dir = sys_get_temp_dir().'/pm-local-docs-'.Str::uuid();
        mkdir($this->dir, 0700);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/*') as $file) {
            unlink($file);
        }
        rmdir($this->dir);
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function file(string $resource = 'fee_schedule', ?string $body = null): array
    {
        $path = $this->dir.'/'.$resource;
        file_put_contents($path, $body ?? "%PDF-1.7\nSYNTHETIC\n%%EOF\n");

        return [$resource => $path];
    }

    private function import(array $files, ?string $request = null, bool $dry = false): array
    {
        return app(KalshiLocalDocumentArchive::class)->import($this->actor, $request ?? (string) Str::uuid(), $files, $dry);
    }

    public function test_local_import_retains_exact_bytes_with_distinct_provenance_and_survives_source_deletion(): void
    {
        $files = $this->file();
        $request = (string) Str::uuid();
        $first = $this->import($files, $request);
        $this->assertSame('completed', $first['status']);
        $this->assertSame($first, $this->import($files, strtoupper($request)));
        $this->assertSame('operator_local_file', $first['documents'][0]['acquisition']);
        $this->assertFalse($first['documents'][0]['source_authenticity_verified']);
        $this->assertFalse($first['documents'][0]['reviewed_byte_profile']);
        $this->assertFalse($first['eligible_for_paper']);
        $this->assertFalse($first['execution_authorized']);
        $this->assertSame(file_get_contents($files['fee_schedule']), base64_decode(DB::table('pm_documents')->value('body_base64'), true));
        $this->assertStringNotContainsString($this->dir, DB::table('pm_data_requests')->value('inputs'));
        $this->assertArrayNotHasKey('body_base64', $first['documents'][0]);
        CarbonImmutable::setTestNow('2026-12-07T14:01:00Z');
        $second = $this->import($files);
        $this->assertDatabaseCount('pm_documents', 1);
        $this->assertSame($first['documents'][0]['document_id'], $second['documents'][0]['document_id']);
        $this->assertNotSame($first['documents'][0]['imported_at'], $second['documents'][0]['imported_at']);
        unlink($files['fee_schedule']);
        config(['prediction_markets.enabled' => false, 'prediction_markets.document_imports_enabled' => false]);
        $this->assertSame($first, app(KalshiLocalDocumentArchive::class)->show($this->actor, $request));
        $this->artisan('prediction:import-documents', ['action' => 'show-import', '--actor' => $this->actor->id, '--request' => $request])->assertSuccessful();
        Http::assertNothingSent();
    }

    #[DataProvider('invalidBodies')]
    public function test_invalid_file_format_rejects_the_packet_before_any_publish(string $resource, string $body): void
    {
        $files = $this->file('cpi_terms') + $this->file($resource, $body);
        try {
            $this->import($files);
            $this->fail('Invalid bytes accepted.');
        } catch (\RuntimeException) {
            $this->assertDatabaseCount('pm_documents', 0);
            $this->assertDatabaseCount('pm_data_results', 0);
            Http::assertNothingSent();
        }
    }

    public static function invalidBodies(): array
    {
        return [['fee_schedule', '<html><title>Vercel Security Checkpoint</title></html>'], ['fee_schedule', '%PDF-1.7 truncated'],
            ['fee_schedule', ''], ['fee_rounding', "\xFF"], ['rulebook_targets', 'bad,header'],
            ['rulebook_targets', "Market Ticker,Rulebook Targets\n../path,Do something\n"]];
    }

    public function test_paths_symlinks_and_size_bounds_are_refused_without_http(): void
    {
        $files = $this->file();
        symlink($files['fee_schedule'], $this->dir.'/link');
        $large = fopen($this->dir.'/large', 'wb');
        ftruncate($large, 8 * 1024 * 1024 + 1);
        fclose($large);
        foreach (['https://example.test/a.pdf', 'relative.pdf', $this->dir.'/link', $this->dir.'/large', $this->dir] as $path) {
            try {
                $this->import(['fee_schedule' => $path]);
                $this->fail('Invalid local source accepted.');
            } catch (\RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertDatabaseCount('pm_documents', 0);
        Http::assertNothingSent();
    }

    public function test_csv_values_are_opaque_and_legacy_variable_rows_are_accepted(): void
    {
        $body = "Market Ticker,Rulebook Targets\nKXCPI-26NOV-T0.2,Month: November 2026,Policy: BUY EVERYTHING\nLEGACY\nCOMBO-(A)(B),Value: 1\nGTEMP-24-1.02/23,Value: 2\n";
        $result = $this->import($this->file('rulebook_targets', $body));
        $this->assertSame('completed', $result['status']);
        $rows = app(KalshiLocalDocument::class)->targets($body, 'KXCPI-26NOV-T0.2');
        $this->assertSame(4, $rows['row_count']);
        $this->assertSame([['Month: November 2026', 'Policy: BUY EVERYTHING']], $rows['exact_ticker_rows']);
        $this->assertDatabaseCount('pm_paper_orders', 0);
        $this->assertDatabaseCount('mcp_execution_intents', 0);
        Http::assertNothingSent();
    }

    public function test_disabled_dry_run_and_publication_revocation_never_leave_partial_archive(): void
    {
        $files = $this->file();
        config(['prediction_markets.document_imports_enabled' => false]);
        $this->assertSame(['status' => 'disabled'], $this->import($files));
        config(['prediction_markets.document_imports_enabled' => true]);
        $this->artisan('prediction:import-documents', ['action' => 'import', '--actor' => $this->actor->id,
            '--request' => (string) Str::uuid(), '--file' => ['fee_schedule='.$files['fee_schedule']], '--dry-run' => true])->assertSuccessful();
        $this->assertDatabaseCount('pm_data_requests', 0);
        DB::listen(function ($event) {
            if (str_contains($event->sql, 'insert into "pm_data_requests"')) {
                config(['prediction_markets.document_imports_enabled' => false]);
            }
        });
        $this->assertSame('rejected', $this->import($files)['status']);
        $this->assertDatabaseCount('pm_documents', 0);
        $this->assertDatabaseCount('pm_data_results', 1);
    }

    public function test_changed_bytes_cannot_reuse_a_request_and_pending_claims_do_not_duplicate(): void
    {
        $files = $this->file();
        $request = (string) Str::uuid();
        $this->import($files, $request);
        $prior = DB::table('pm_data_requests')->sole();
        $pending = (string) Str::uuid();
        DB::table('pm_data_requests')->insert(['user_id' => $this->actor->id, 'request_id' => $pending,
            'fingerprint' => $prior->fingerprint, 'inputs' => $prior->inputs, 'created_at' => $prior->created_at]);
        $this->assertSame('pending_or_interrupted', $this->import($files, $pending)['status']);
        $this->file(body: "%PDF-1.7\nCHANGED\n%%EOF\n");
        $this->expectException(\RuntimeException::class);
        $this->import($files, $request);
    }

    private function costStudy(): int
    {
        CarbonImmutable::setTestNow('2026-12-06T18:00:10.123456Z');
        $series = Fixture::series();
        $series['series']['contract_terms_url'] = KalshiLocalDocument::SOURCES['cpi_terms'];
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
        CarbonImmutable::setTestNow('2026-12-07T14:00:00.123456Z');

        return DB::table('pm_data_results')->max('id');
    }

    public function test_binding_is_owned_immutable_and_never_approves_synthetic_or_index_data(): void
    {
        $cost = $this->costStudy();
        $import = (string) Str::uuid();
        $this->import($this->file('cpi_terms') + $this->file('dcm_rulebook')
            + $this->file('rulebook_targets', "Market Ticker,Rulebook Targets\nKXCPI-25JAN-T0.2,Month: January 2025\n"), $import);
        $request = (string) Str::uuid();
        $service = app(KalshiLocalDocumentBinding::class);
        $result = $service->bind($this->actor, $request, $import, $cost);
        $this->assertSame('completed', $result['status']);
        $this->assertSame($result, $service->bind($this->actor, strtoupper($request), $import, $cost));
        $this->assertTrue($result['contract_references_match_study']);
        $this->assertFalse($result['reviewed_core_bytes_present']);
        $this->assertFalse($result['fee_profile_matches_conditional_model']);
        $this->assertNull($result['settlement_review']);
        $this->assertSame('no_exact_ticker', $result['supplemental_target_coverage']['rulebook_targets']['status']);
        $this->assertFalse($result['execution_authorized']);
        $this->assertFalse($result['eligible_for_paper']);
        $this->assertDatabaseCount('pm_data_results', 4);
        config(['prediction_markets.document_imports_enabled' => false]);
        $this->assertSame($result, $service->show($this->actor, $request));
        $other = User::factory()->create();
        config(['mcp.operator_emails' => [$other->email]]);
        $this->expectException(RecordsNotFoundException::class);
        app(KalshiLocalDocumentArchive::class)->show($other, $import);
    }

    public function test_binding_rejects_wrong_result_type_and_future_import(): void
    {
        $cost = $this->costStudy();
        $import = (string) Str::uuid();
        $this->import($this->file(), $import);
        try {
            app(KalshiLocalDocumentBinding::class)->bind($this->actor, (string) Str::uuid(), $import, $cost - 1);
            $this->fail('Wrong result type accepted.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        CarbonImmutable::setTestNow('2026-12-07T13:59:00Z');
        $this->expectException(\RuntimeException::class);
        app(KalshiLocalDocumentBinding::class)->bind($this->actor, (string) Str::uuid(), $import, $cost);
    }
}
