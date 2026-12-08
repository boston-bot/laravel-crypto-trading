<?php

namespace Tests\Integration;

use App\Models\Kalshi\KalshiConnection;
use App\Models\User;
use App\Services\PredictionMarkets\KalshiCpiMarketDataProvider;
use App\Services\PredictionMarkets\MarketIngestion;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\Support\KalshiMarketDataFixture;
use Tests\TestCase;

class KalshiStreamPersistenceTest extends TestCase
{
    protected function setUp(): void
    {
        if (getenv('DB_CONNECTION') !== 'pgsql_test') {
            $this->markTestSkipped('Dedicated PostgreSQL fixture required.');
        }
        parent::setUp();
        $this->artisan('migrate', ['--database' => 'pgsql_test', '--force' => true])->assertSuccessful();
    }

    public function test_concurrent_stream_claims_connect_once_and_preserve_encrypted_immutable_history(): void
    {
        CarbonImmutable::setTestNow('2026-12-07T04:00:00.123456Z');
        $actor = User::factory()->create();
        $workers = [];
        try {
            config(['prediction_markets.enabled' => true, 'mcp.operator_emails' => [$actor->email]]);
            Http::fake(['external-api.kalshi.com/*' => Http::response(['markets' => [KalshiMarketDataFixture::market()], 'cursor' => ''])]);
            app(MarketIngestion::class)->ingest($actor, app(KalshiCpiMarketDataProvider::class));
            $snapshot = DB::table('pm_snapshots as s')->join('pm_markets as m', 'm.id', '=', 's.market_id')->where('m.user_id', $actor->id)->value('s.id');
            $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_ED25519]);
            openssl_pkey_export($key, $pem);
            $connection = KalshiConnection::create(['user_id' => $actor->id, 'environment' => 'production',
                'state' => 'bound', 'scope' => hash('sha256', (string) Str::uuid()),
                'credentials' => ['key_id' => 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee', 'pem' => $pem], 'created_at' => now()]);
            $request = (string) Str::uuid();
            for ($i = 0; $i < 3; $i++) {
                $worker = new Process([PHP_BINARY, base_path('tests/Support/kalshi-stream-worker.php'), (string) $actor->id,
                    (string) $connection->id, $request, (string) $snapshot], base_path(), [
                        'APP_ENV' => 'testing', 'APP_KEY' => config('app.key'), 'DB_CONNECTION' => 'pgsql_test',
                        'DB_URL' => '', 'LOG_CHANNEL' => 'null', 'PREDICTION_MARKETS_PAPER_ENABLED' => '(false)',
                    ]);
                $worker->setTimeout(20);
                $worker->start();
                $workers[] = $worker;
            }
            $connections = 0;
            foreach ($workers as $worker) {
                $worker->wait();
                $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput().$worker->getOutput());
                $result = json_decode($worker->getOutput(), true);
                $this->assertContains($result['status'], ['complete', 'pending_or_interrupted']);
                $connections += $result['connections'];
            }
            $this->assertSame(1, $connections);
            $claim = DB::table('kalshi_stream_requests')->where('connection_id', $connection->id)->sole();
            $result = DB::table('kalshi_stream_results')->where('request_id', $claim->id)->sole();
            $this->assertSame('complete', $result->status);
            $plain = Crypt::decryptString($result->payload);
            $this->assertSame(hash('sha256', $plain), $result->fingerprint);
            $this->assertFalse(json_decode($plain, true)['execution_authorized']);
            $this->assertStringNotContainsString('KXCPI', $result->payload);
            foreach (['kalshi_stream_requests', 'kalshi_stream_results'] as $table) {
                $this->assertNotNull(DB::selectOne("SELECT tablename FROM pg_tables WHERE schemaname = 'mcp_trading' AND tablename = ?", [$table]));
                foreach (['update', 'delete'] as $operation) {
                    try {
                        DB::transaction(fn () => $operation === 'update'
                            ? DB::table($table)->update(['id' => DB::table($table)->value('id')]) : DB::table($table)->delete());
                        $this->fail('Stream history was changed');
                    } catch (QueryException $e) {
                        $this->assertStringContainsString('immutable', $e->getMessage());
                    }
                }
            }
            $migration = require database_path('migrations/2026_12_07_000049_create_kalshi_stream_evidence.php');
            try {
                $migration->down();
                $this->fail('Destructive stream rollback');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('Forward-only', $e->getMessage());
            }
            $this->artisan('migrate', ['--database' => 'pgsql_test', '--force' => true])->assertSuccessful();
        } finally {
            CarbonImmutable::setTestNow();
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop();
                }
            }
            DB::statement('TRUNCATE "mcp_trading"."kalshi_fee_contexts", "mcp_trading"."kalshi_stream_results", "mcp_trading"."kalshi_stream_requests", "mcp_trading"."kalshi_policy_versions", "mcp_trading"."kalshi_decision_records", "mcp_trading"."kalshi_fill_evidence", "mcp_trading"."kalshi_sync_results", "mcp_trading"."kalshi_sync_runs", "mcp_trading"."kalshi_connections", "mcp_trading"."pm_data_results", "mcp_trading"."pm_data_requests", "mcp_trading"."pm_evaluations", "mcp_trading"."pm_forecasts", "mcp_trading"."pm_evidence", "mcp_trading"."pm_snapshots", "mcp_trading"."pm_runs", "mcp_trading"."pm_markets", "mcp_trading"."pm_events" RESTART IDENTITY');
            $actor->delete();
        }
    }
}
