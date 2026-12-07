<?php

namespace Tests\Feature\PredictionMarkets;

use App\Models\Kalshi\KalshiConnection;
use App\Models\User;
use App\Services\Kalshi\AmpKalshiStreamClient;
use App\Services\Kalshi\KalshiSigner;
use App\Services\Kalshi\KalshiStreamBook;
use App\Services\Kalshi\KalshiStreamCapture;
use App\Services\Kalshi\KalshiStreamClient;
use App\Services\PredictionMarkets\KalshiCpiMarketDataProvider;
use App\Services\PredictionMarkets\MarketIngestion;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\KalshiMarketDataFixture as MarketFixture;
use Tests\Support\KalshiStreamFixture as Fixture;
use Tests\TestCase;

class KalshiStreamTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;

    private KalshiConnection $connection;

    private int $snapshot;

    private Fixture $client;

    private string $public;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-07T04:00:00.123456Z');
        $this->actor = User::factory()->create();
        config(['mcp.operator_emails' => [$this->actor->email], 'prediction_markets.enabled' => true,
            'prediction_markets.market_observations_enabled' => true, 'kalshi.account_reads_enabled' => true,
            'kalshi.market_stream_reads_enabled' => true]);
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_ED25519]);
        openssl_pkey_export($key, $pem);
        $this->public = openssl_pkey_get_details($key)['key'];
        $this->connection = KalshiConnection::create(['user_id' => $this->actor->id, 'environment' => 'production',
            'state' => 'bound', 'scope' => hash('sha256', (string) Str::uuid()),
            'credentials' => ['key_id' => 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee', 'pem' => $pem], 'created_at' => now()]);
        Http::fake(['external-api.kalshi.com/*' => Http::response(['markets' => [MarketFixture::market()], 'cursor' => ''])]);
        app(MarketIngestion::class)->ingest($this->actor, app(KalshiCpiMarketDataProvider::class));
        $this->snapshot = DB::table('pm_snapshots')->value('id');
        $this->client = new Fixture;
        $this->app->instance(KalshiStreamClient::class, $this->client);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function capture(?string $request = null, bool $dryRun = false): array
    {
        return app(KalshiStreamCapture::class)->capture($this->actor, $this->connection->id, $request ?? (string) Str::uuid(), [$this->snapshot], $dryRun);
    }

    public function test_signed_private_capture_is_encrypted_idempotent_and_not_quote_or_entry_eligibility(): void
    {
        $request = (string) Str::uuid();
        $result = $this->capture($request);
        $this->assertSame('complete', $result['status']);
        $this->assertSame($result, $this->capture(strtoupper($request)));
        $this->assertSame(1, $this->client->calls);
        $headers = $this->client->lastHeaders;
        $message = $headers['KALSHI-ACCESS-TIMESTAMP'].'GET/trade-api/ws/v2';
        $this->assertSame(1, openssl_verify($message, base64_decode($headers['KALSHI-ACCESS-SIGNATURE']), $this->public, 0));
        $book = $result['capture']['books'][0];
        $this->assertSame('2026-12-07T04:00:00.122000Z', $book['server_sent_at']);
        $this->assertSame('2026-12-07T04:00:00.123456Z', $book['received_at']);
        $this->assertSame('100', $book['exchange_clock']);
        $this->assertNull($book['book']['source_at']);
        $this->assertNull($book['last_exchange_event_at']);
        $this->assertFalse($book['eligible_for_paper']);
        $this->assertFalse($result['capture']['execution_authorized']);
        $this->assertSame(['price' => '0.5500', 'quantity' => '3.75'], $book['book']['depth']['yes']['asks'][0]);
        $row = DB::table('kalshi_stream_results')->sole();
        $plain = Crypt::decryptString($row->payload);
        $this->assertSame(hash('sha256', $plain), $row->fingerprint);
        $this->assertStringNotContainsString('KXCPI', $row->payload);
        $this->assertStringNotContainsString('KXCPI', DB::table('kalshi_stream_requests')->sole()->inputs);
        $this->assertStringNotContainsString('PRIVATE KEY', $plain);
        $this->assertStringNotContainsString('KALSHI-ACCESS', $plain);
        $this->assertDatabaseCount('pm_forecasts', 0);
        $this->assertDatabaseCount('pm_paper_orders', 0);
        $this->assertDatabaseCount('mcp_execution_intents', 0);
    }

    public function test_interleaved_deltas_use_exact_quantities_global_sequence_and_per_market_clocks(): void
    {
        $stream = new KalshiStreamBook(['KXCPI-26NOV-T0.2' => '0.01', 'KXCPI-26NOV-T0.3' => '0.01']);
        foreach ([Fixture::ack(), Fixture::snapshot(), Fixture::delta(), Fixture::snapshot('0.3', 4, 50)] as $i => $message) {
            $this->assertSame($i === 3, $stream->accept(json_encode($message), CarbonImmutable::now()));
        }
        $result = $stream->result();
        $this->assertSame('99.75', $result['books'][0]['book']['depth']['yes']['bids'][0]['quantity']);
        $this->assertSame('2026-12-07T04:00:00.121000Z', $result['books'][0]['last_exchange_event_at']);
        $this->assertSame('50', $result['books'][1]['exchange_clock']);
        $this->assertSame(hash('sha256', $result['frames'][2]['raw']), $result['frames'][2]['sha256']);
        $this->assertStringContainsString('PRIVATE synthetic annotation', $result['frames'][2]['raw']);
    }

    #[DataProvider('badDeltaFields')]
    public function test_invalid_delta_poisons_capture_and_cannot_be_resumed(string $field, mixed $value): void
    {
        $stream = new KalshiStreamBook(['KXCPI-26NOV-T0.2' => '0.01', 'KXCPI-26NOV-T0.3' => '0.01']);
        $stream->accept(json_encode(Fixture::ack()), CarbonImmutable::now());
        $stream->accept(json_encode(Fixture::snapshot()), CarbonImmutable::now());
        $bad = Fixture::delta();
        data_set($bad, $field, $value);
        try {
            $stream->accept(json_encode($bad), CarbonImmutable::now());
            $this->fail('Invalid stream accepted');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        try {
            $stream->accept(json_encode(Fixture::snapshot('0.3', 4)), CarbonImmutable::now());
            $this->fail('Rejected stream resumed');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $this->expectException(\RuntimeException::class);
        $stream->result();
    }

    public static function badDeltaFields(): array
    {
        return [['seq', 4], ['seq', 2], ['sid', 3], ['msg.clock', 99], ['msg.clock', 100],
            ['msg.delta_fp', '-101.00'], ['msg.delta_fp', '1.001'], ['msg.price_dollars', '0.5310'],
            ['msg.market_ticker', 'KXCPI-26NOV-T0.4'], ['msg.market_id', 'aaaaaaaa-bbbb-4ccc-8ddd-ffffffffffff'],
            ['sending_ts_ms', '9999999999999'], ['sending_ts_ms', '1000000000000'],
            ['msg.ts_ms', '9999999999999'], ['msg.ts', '2026-02-30T00:00:00Z'], ['type', 'error']];
    }

    public function test_snapshot_replacement_and_removal_never_invent_missing_depth(): void
    {
        $stream = new KalshiStreamBook(['KXCPI-26NOV-T0.2' => '0.01', 'KXCPI-26NOV-T0.3' => '0.01']);
        foreach ([Fixture::ack(), Fixture::snapshot()] as $message) {
            $stream->accept(json_encode($message), CarbonImmutable::now());
        }
        $delta = Fixture::delta();
        $delta['msg']['delta_fp'] = '-100.00';
        $stream->accept(json_encode($delta), CarbonImmutable::now());
        $replacement = Fixture::snapshot('0.2', 4, 102);
        $replacement['msg']['yes_dollars_fp'] = [];
        $replacement['msg']['no_dollars_fp'] = [];
        $stream->accept(json_encode($replacement), CarbonImmutable::now());
        $stream->accept(json_encode(Fixture::snapshot('0.3', 5)), CarbonImmutable::now());
        $row = $stream->result()['books'][0];
        $this->assertTrue($row['book']['empty_or_missing_side']);
        $this->assertSame([], $row['book']['depth']['yes']['asks']);
        $this->assertNull($row['last_exchange_event_at']);
        $this->assertFalse($row['book']['complete_exchange_book']);
    }

    public function test_timeout_partial_stream_or_revocation_publishes_only_sanitized_failure(): void
    {
        $this->client->fail = true;
        $request = (string) Str::uuid();
        $result = $this->capture($request);
        $this->assertSame('unavailable', $result['status']);
        $this->assertNull($result['capture']);
        $this->assertSame($result, $this->capture($request));
        $row = DB::table('kalshi_stream_results')->sole();
        $this->assertNull($row->payload);
        $this->assertStringNotContainsString('SECRET', json_encode($row));
        $this->assertSame(1, $this->client->calls);
        $this->client->fail = false;
        $this->client->duringCapture = function () {
            $this->connection->update(['state' => 'disconnected', 'credentials' => null]);
        };
        $this->assertSame('unavailable', $this->capture()['status']);
        $this->assertSame(2, DB::table('kalshi_stream_results')->whereNull('payload')->count());
    }

    public function test_disabled_dry_run_and_cli_counts_cannot_start_a_schedule_or_reveal_data(): void
    {
        config(['kalshi.market_stream_reads_enabled' => false]);
        $this->assertSame(['status' => 'disabled'], $this->capture());
        $this->assertSame(0, $this->client->calls);
        config(['kalshi.market_stream_reads_enabled' => true]);
        $this->artisan('kalshi:stream', ['--actor' => $this->actor->id, '--connection' => $this->connection->id,
            '--request' => (string) Str::uuid(), '--snapshot' => [(string) $this->snapshot], '--dry-run' => true])
            ->expectsOutputToContain('"books":1')->assertSuccessful();
        $this->assertDatabaseCount('kalshi_stream_requests', 0);
        $this->assertDatabaseCount('kalshi_stream_results', 0);
        $this->assertSame(1, $this->client->calls);
    }

    public function test_stream_signing_is_separate_from_rest_allowlist_and_real_adapter_denies_tests(): void
    {
        try {
            app(KalshiSigner::class)->headers('aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee', 'invalid', CarbonImmutable::now()->format('Uv'), '/trade-api/ws/v2');
            $this->fail('REST signing accepted stream path');
        } catch (\RuntimeException $e) {
            $this->assertSame('UNREVIEWED_KALSHI_READ_PATH', $e->getMessage());
        }
        $this->expectExceptionMessage('UNEXPECTED_NATIVE_WEBSOCKET_IN_TEST');
        (new AmpKalshiStreamClient)->capture('production', [], ['KXCPI-26NOV-T0.2'], fn () => true);
    }

    public function test_pending_requests_do_not_replay_and_changed_or_other_owner_scopes_do_not_read(): void
    {
        $request = (string) Str::uuid();
        $this->capture($request);
        $prior = DB::table('kalshi_stream_requests')->sole();
        $interrupted = (string) Str::uuid();
        DB::table('kalshi_stream_requests')->insert(['connection_id' => $this->connection->id, 'user_id' => $this->actor->id,
            'request_id' => $interrupted, 'fingerprint' => $prior->fingerprint, 'inputs' => $prior->inputs, 'created_at' => $prior->created_at]);
        $this->assertSame('pending_or_interrupted', $this->capture($interrupted)['status']);
        try {
            $this->capture();
            $this->fail('Parallel active capture admitted');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(1, $this->client->calls);
        $other = User::factory()->create();
        config(['mcp.operator_emails' => [$other->email]]);
        $this->expectException(\RuntimeException::class);
        // Snapshot ownership already denies this scope before credentials are decrypted.
        app(KalshiStreamCapture::class)->capture($other, $this->connection->id, (string) Str::uuid(), [$this->snapshot]);
    }

    public function test_message_and_byte_bounds_stop_a_stream_without_a_full_batch(): void
    {
        $stream = new KalshiStreamBook(['KXCPI-26NOV-T0.2' => '0.01', 'KXCPI-26NOV-T0.3' => '0.01']);
        $stream->accept(json_encode(Fixture::ack()), CarbonImmutable::now());
        $stream->accept(json_encode(Fixture::snapshot()), CarbonImmutable::now());
        for ($i = 3; $i <= 256; $i++) {
            $delta = Fixture::delta($i, 100 + $i);
            $delta['msg']['delta_fp'] = '0.01';
            $stream->accept(json_encode($delta), CarbonImmutable::now());
        }
        try {
            $stream->accept(json_encode(Fixture::delta(257, 400)), CarbonImmutable::now());
            $this->fail('Message bound exceeded');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $oversized = new KalshiStreamBook(['KXCPI-26NOV-T0.2' => '0.01']);
        $this->expectException(\RuntimeException::class);
        $oversized->accept(str_repeat('x', 1024 * 1024 + 1), CarbonImmutable::now());
    }

    public function test_demo_binding_cannot_be_mapped_to_production_snapshots(): void
    {
        $demo = KalshiConnection::create(['user_id' => $this->actor->id, 'environment' => 'demo',
            'state' => 'bound', 'scope' => hash('sha256', (string) Str::uuid()),
            'credentials' => $this->connection->credentials, 'created_at' => now()]);
        try {
            app(KalshiStreamCapture::class)->capture($this->actor, $demo->id, (string) Str::uuid(), [$this->snapshot]);
            $this->fail('Demo/production data mixed');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(0, $this->client->calls);
        $this->assertDatabaseCount('kalshi_stream_requests', 0);
    }

    public function test_rsa_stream_signature_uses_exact_get_upgrade_path(): void
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        openssl_pkey_export($key, $pem);
        $headers = app(KalshiSigner::class)->websocketHeaders('aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee', $pem, CarbonImmutable::now()->format('Uv'));
        $public = openssl_pkey_get_details($key)['key'];
        $this->assertSame(1, openssl_verify($headers['KALSHI-ACCESS-TIMESTAMP'].'GET/trade-api/ws/v2',
            base64_decode($headers['KALSHI-ACCESS-SIGNATURE']), $public, OPENSSL_ALGO_SHA256, OPENSSL_PKCS1_PSS_PADDING));
        $this->assertSame(0, openssl_verify($headers['KALSHI-ACCESS-TIMESTAMP'].'GET/trade-api/v2/portfolio/balance',
            base64_decode($headers['KALSHI-ACCESS-SIGNATURE']), $public, OPENSSL_ALGO_SHA256, OPENSSL_PKCS1_PSS_PADDING));
    }

    public function test_stored_review_works_with_reads_off_and_credentials_disconnected_without_network(): void
    {
        $request = (string) Str::uuid();
        $first = $this->capture($request);
        $this->connection->update(['state' => 'disconnected', 'credentials' => null]);
        config(['kalshi.market_stream_reads_enabled' => false, 'kalshi.account_reads_enabled' => false,
            'prediction_markets.enabled' => false, 'prediction_markets.market_observations_enabled' => false]);
        $this->assertSame($first, app(KalshiStreamCapture::class)->report($this->actor, $this->connection->id, $request));
        $this->artisan('kalshi:stream', ['--actor' => $this->actor->id, '--connection' => $this->connection->id,
            '--request' => $request, '--show' => true])->expectsOutputToContain('"books":1')->assertSuccessful();
        $this->assertSame(1, $this->client->calls);
        $this->assertDatabaseCount('kalshi_stream_requests', 1);
    }

    public function test_small_clock_skew_is_preserved_as_an_anomaly_and_never_becomes_quote_time(): void
    {
        $message = Fixture::snapshot();
        $message['sending_ts_ms'] = CarbonImmutable::now()->addMilliseconds(48)->format('Uv');
        $stream = new KalshiStreamBook(['KXCPI-26NOV-T0.2' => '0.01']);
        $stream->accept(json_encode(Fixture::ack()), CarbonImmutable::now());
        $this->assertTrue($stream->accept(json_encode($message), CarbonImmutable::now()));
        $book = $stream->result()['books'][0];
        $this->assertSame(48, $book['server_sent_minus_receipt_ms']);
        $this->assertSame('ahead_within_transport_allowance', $book['server_time_status']);
        $this->assertNull($book['book']['source_at']);
        $this->assertFalse($book['eligible_for_paper']);
        $strict = new KalshiStreamBook(['KXCPI-26NOV-T0.2' => '0.01'], 60, 0);
        $strict->accept(json_encode(Fixture::ack()), CarbonImmutable::now());
        try {
            $strict->accept(json_encode($message), CarbonImmutable::now());
            $this->fail('Zero skew bound ignored');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $message['sending_ts_ms'] = CarbonImmutable::now()->addMilliseconds(251)->format('Uv');
        $future = new KalshiStreamBook(['KXCPI-26NOV-T0.2' => '0.01']);
        $future->accept(json_encode(Fixture::ack()), CarbonImmutable::now());
        $this->expectException(\RuntimeException::class);
        $future->accept(json_encode($message), CarbonImmutable::now());
    }

    public function test_private_delta_annotations_are_encrypted_with_the_complete_capture(): void
    {
        Http::swap((new Factory)->preventStrayRequests());
        Http::fake(['external-api.kalshi.com/*' => Http::response(['markets' => [MarketFixture::market('0.3')], 'cursor' => ''])]);
        app(MarketIngestion::class)->ingest($this->actor, app(KalshiCpiMarketDataProvider::class));
        $this->client->messages = [Fixture::ack(), Fixture::snapshot(), Fixture::delta(), Fixture::snapshot('0.3', 4)];
        $result = app(KalshiStreamCapture::class)->capture($this->actor, $this->connection->id, (string) Str::uuid(),
            DB::table('pm_snapshots')->orderBy('id')->pluck('id')->all());
        $this->assertSame('complete', $result['status']);
        $row = DB::table('kalshi_stream_results')->sole();
        $this->assertStringNotContainsString('PRIVATE synthetic annotation', $row->payload);
        $this->assertStringContainsString('PRIVATE synthetic annotation', Crypt::decryptString($row->payload));
        $this->assertSame('99.75', $result['capture']['books'][0]['book']['depth']['yes']['bids'][0]['quantity']);
    }

    public function test_total_wire_byte_bound_is_checked_before_accepting_another_frame(): void
    {
        $stream = new KalshiStreamBook(['KXCPI-26NOV-T0.2' => '0.01', 'KXCPI-26NOV-T0.3' => '0.01']);
        $stream->accept(json_encode(Fixture::ack()), CarbonImmutable::now());
        $snapshot = Fixture::snapshot();
        $snapshot['padding'] = array_fill(0, 900, str_repeat('x', 1000));
        $stream->accept(json_encode($snapshot), CarbonImmutable::now());
        for ($i = 3; $i <= 5; $i++) {
            $delta = Fixture::delta($i, 100 + $i);
            $delta['msg']['delta_fp'] = '0.01';
            $delta['padding'] = array_fill(0, 900, str_repeat('x', 1000));
            $stream->accept(json_encode($delta), CarbonImmutable::now());
        }
        $delta = Fixture::delta(6, 106);
        $delta['padding'] = array_fill(0, 900, str_repeat('x', 1000));
        $this->expectException(\RuntimeException::class);
        $stream->accept(json_encode($delta), CarbonImmutable::now());
    }

    public function test_invalid_flag_or_clock_bounds_are_rejected_before_native_key_use(): void
    {
        foreach ([['kalshi.market_stream_reads_enabled', 'false'], ['kalshi.market_stream_clock_skew_ms', 251],
            ['kalshi.market_stream_clock_skew_ms', -1], ['kalshi.market_stream_clock_skew_ms', '250']] as [$key, $value]) {
            config(['kalshi.market_stream_reads_enabled' => true, 'kalshi.market_stream_clock_skew_ms' => 250, $key => $value]);
            try {
                $this->capture();
                $this->fail('Invalid stream gate accepted');
            } catch (\RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(0, $this->client->calls);
        $this->assertDatabaseCount('kalshi_stream_requests', 0);
    }
}
