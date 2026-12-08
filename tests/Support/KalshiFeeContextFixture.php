<?php

namespace Tests\Support;

use App\Models\Kalshi\KalshiConnection;
use App\Models\Kalshi\KalshiSyncResult;
use App\Models\User;
use App\Services\Kalshi\KalshiDecisionHistory;
use App\Services\PredictionMarkets\KalshiCostStudy;
use App\Services\PredictionMarkets\KalshiCpiMarketDataProvider;
use App\Services\PredictionMarkets\KalshiFeeChangeStudy;
use App\Services\PredictionMarkets\KalshiLocalDocument;
use App\Services\PredictionMarkets\KalshiLocalDocumentArchive;
use App\Services\PredictionMarkets\KalshiLocalDocumentBinding;
use App\Services\PredictionMarkets\MarketDataObservation;
use App\Services\PredictionMarkets\MarketIngestion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** Fabricated account and public source records, never real credentials or fills. */
final class KalshiFeeContextFixture
{
    public static function seed(User $actor, array $fills = []): array
    {
        config(['mcp.operator_emails' => [$actor->email], 'kalshi.account_reads_enabled' => true, 'kalshi.fee_contexts_enabled' => true,
            'prediction_markets.enabled' => true, 'prediction_markets.market_observations_enabled' => true,
            'prediction_markets.document_imports_enabled' => true, 'prediction_markets.fee_changes_enabled' => true]);
        CarbonImmutable::setTestNow('2026-12-06T18:00:10.123456Z');
        $series = KalshiMarketDataFixture::series();
        $series['series']['contract_terms_url'] = KalshiLocalDocument::SOURCES['cpi_terms'];
        Http::fake([
            'external-api.kalshi.com/trade-api/v2/markets?*' => Http::response(['markets' => [KalshiMarketDataFixture::market()], 'cursor' => '']),
            'external-api.kalshi.com/trade-api/v2/markets/orderbooks?*' => Http::response(['orderbooks' => [KalshiMarketDataFixture::book()]]),
            'external-api.kalshi.com/trade-api/v2/series/KXCPI' => Http::response($series),
            'external-api.kalshi.com/trade-api/v2/markets/KXCPI-26NOV-T0.2' => Http::response(['market' => KalshiMarketDataFixture::market()]),
            'external-api.kalshi.com/trade-api/v2/events/KXCPI-26NOV?*' => Http::response(KalshiMarketDataFixture::event()),
            'external-api.kalshi.com/trade-api/v2/series/fee_changes?*' => Http::response(['series_fee_change_arr' => []]),
            'external-api.kalshi.com/trade-api/v2/events/fee_changes?*' => Http::response(['event_fee_changes' => [], 'cursor' => '']),
        ]);
        app(MarketIngestion::class)->ingest($actor, app(KalshiCpiMarketDataProvider::class));
        $snapshot = DB::table('pm_snapshots as s')->join('pm_markets as m', 'm.id', '=', 's.market_id')->where('m.user_id', $actor->id)->value('s.id');
        app(MarketDataObservation::class)->collect($actor, $obs = (string) Str::uuid(), [$snapshot]);
        $resultId = fn ($uuid) => (int) DB::table('pm_data_results as r')->join('pm_data_requests as q', 'q.id', '=', 'r.request_id')->where('q.request_id', $uuid)->value('r.id');
        app(KalshiCostStudy::class)->study($actor, $costRequest = (string) Str::uuid(), $snapshot, $resultId($obs), KalshiMarketDataFixture::fills(), '0.0001');
        $cost = $resultId($costRequest);
        CarbonImmutable::setTestNow('2026-12-07T15:20:00Z');
        $file = tempnam(sys_get_temp_dir(), 'pm-fee-context-');
        file_put_contents($file, "%PDF-1.7\nSYNTHETIC CPI\n%%EOF\n");
        try {
            app(KalshiLocalDocumentArchive::class)->import($actor, $import = (string) Str::uuid(), ['cpi_terms' => $file]);
        } finally {
            unlink($file);
        }
        app(KalshiLocalDocumentBinding::class)->bind($actor, $binding = (string) Str::uuid(), $import, $cost);
        app(KalshiFeeChangeStudy::class)->study($actor, $change = (string) Str::uuid(), $cost, '2026-12-08T15:20:00Z');
        $c = KalshiConnection::create(['user_id' => $actor->id, 'environment' => 'production', 'state' => 'bound',
            'scope' => hash('sha256', 'SYNTHETIC scope'.Str::uuid()), 'credentials' => ['key_id' => 'SYNTHETIC', 'pem' => 'SYNTHETIC not a credential'], 'created_at' => now()]);
        $decision = app(KalshiDecisionHistory::class)->record($actor, $c->id, (string) Str::uuid(), [
            'kind' => 'owner_note', 'recommendation' => 'SYNTHETIC research context only', 'owner_choice' => 'Directly on Kalshi',
            'reason' => 'SYNTHETIC owner account-origin confirmation', 'source_at' => null, 'occurred_at' => null,
            'provenance' => 'SYNTHETIC test', 'original_signal_ids' => [], 'execution_outcome' => 'no_order_submitted']);
        $run = DB::table('kalshi_sync_runs')->insertGetId(['connection_id' => $c->id, 'request_id' => (string) Str::uuid(), 'started_at' => now()]);
        $payload = ['contract_version' => 'kalshi-primary-event0-read-v1', 'environment' => 'production', 'subaccount' => '0', 'exchange_index' => '0',
            'pages_complete' => true, 'pages' => ['fills' => [['source_hash' => str_repeat('a', 64), 'retrieved_at' => CarbonImmutable::now('UTC')->toISOString()]]],
            'completed_at' => CarbonImmutable::now('UTC')->toISOString(), 'data' => ['fills' => $fills, 'settlements' => []], 'history' => null];
        KalshiSyncResult::create(['run_id' => $run, 'status' => 'complete', 'payload' => $payload,
            'fingerprint' => hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR)), 'recorded_at' => now()]);

        return ['connection' => $c->id, 'decision' => $decision, 'observation' => $run, 'binding' => $binding, 'changes' => $resultId($change)];
    }
}
