<?php

use App\Models\User;
use App\Services\PredictionMarkets\KalshiCostStudy;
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
CarbonImmutable::setTestNow('2026-12-06T18:00:10.123456Z');
$actor = User::findOrFail($argv[1]);
config(['prediction_markets.enabled' => true, 'prediction_markets.market_observations_enabled' => true,
    'prediction_markets.paper_enabled' => false, 'mcp.operator_emails' => [$actor->email]]);
$calls = 0;
Http::fake(function ($request) use (&$calls) {
    $calls++;
    if (str_ends_with($request->url(), '/markets/KXCPI-26NOV-T0.2')) {
        return Http::response(['market' => Fixture::market()]);
    }
    if (str_contains($request->url(), '/events/KXCPI-26NOV?')) {
        return Http::response(Fixture::event());
    }
    if (str_ends_with($request->url(), '/series/KXCPI')) {
        return Http::response(Fixture::series());
    }
    throw new RuntimeException('Unexpected network request.');
});
$result = app(KalshiCostStudy::class)->study($actor, $argv[2], (int) $argv[3], (int) $argv[4], Fixture::fills(), '0.0001');
echo json_encode(['status' => $result['status'], 'http_calls' => $calls], JSON_THROW_ON_ERROR);
