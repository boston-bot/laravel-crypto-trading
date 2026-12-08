<?php

use App\Models\User;
use App\Services\PredictionMarkets\KalshiFeeChangeStudy;
use App\Support\Mcp\TestDatabaseGuard;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\KalshiMarketDataFixture as Fixture;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$database = DB::connection();
TestDatabaseGuard::check($database->getDriverName(), $database->getDatabaseName(), 'postgres');
Http::preventStrayRequests();
CarbonImmutable::setTestNow('2026-12-07T05:00:00.123456Z');
$actor = User::findOrFail($argv[1]);
config(['prediction_markets.enabled' => true, 'prediction_markets.market_observations_enabled' => true,
    'prediction_markets.fee_changes_enabled' => true, 'prediction_markets.paper_enabled' => false,
    'mcp.operator_emails' => [$actor->email]]);
$calls = 0;
Http::fake(function ($request) use (&$calls) {
    $calls++;
    if (str_ends_with($request->url(), '/series/KXCPI')) {
        return Http::response(Fixture::series());
    }
    if (str_contains($request->url(), '/events/KXCPI-26NOV?')) {
        return Http::response(Fixture::event());
    }
    if (str_contains($request->url(), '/series/fee_changes?')) {
        return Http::response(['series_fee_change_arr' => []]);
    }
    if (str_contains($request->url(), '/events/fee_changes?')) {
        return Http::response(['event_fee_changes' => [], 'cursor' => '']);
    }
    throw new RuntimeException('Unexpected network request.');
});
$result = app(KalshiFeeChangeStudy::class)->study($actor, $argv[2], (int) $argv[3], '2026-12-08T05:00:00Z');
echo json_encode(['status' => $result['status'], 'http_calls' => $calls], JSON_THROW_ON_ERROR);
