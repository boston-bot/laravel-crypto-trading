<?php

use App\Models\User;
use App\Services\Kalshi\KalshiStreamCapture;
use App\Services\Kalshi\KalshiStreamClient;
use App\Support\Mcp\TestDatabaseGuard;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\KalshiStreamFixture;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$db = DB::connection();
TestDatabaseGuard::check($db->getDriverName(), $db->getDatabaseName(), 'postgres');
if ($db->getDatabaseName() !== 'mcp_trading_test') {
    exit(2);
}
Http::preventStrayRequests();
CarbonImmutable::setTestNow('2026-12-07T04:00:00.123456Z');
$actor = User::findOrFail($argv[1]);
config(['mcp.operator_emails' => [$actor->email], 'prediction_markets.enabled' => true,
    'prediction_markets.market_observations_enabled' => true, 'kalshi.account_reads_enabled' => true, 'kalshi.market_stream_reads_enabled' => true]);
$fake = new KalshiStreamFixture;
$app->instance(KalshiStreamClient::class, $fake);
$result = app(KalshiStreamCapture::class)->capture($actor, (int) $argv[2], $argv[3], [(int) $argv[4]]);
echo json_encode(['status' => $result['status'], 'connections' => $fake->calls], JSON_THROW_ON_ERROR);
