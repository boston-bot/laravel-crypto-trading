<?php

use App\Models\User;
use App\Services\PredictionMarkets\KalshiDocumentArchive;
use App\Services\PredictionMarkets\KalshiLocalDocumentArchive;
use App\Support\Mcp\TestDatabaseGuard;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$database = DB::connection();
TestDatabaseGuard::check($database->getDriverName(), $database->getDatabaseName(), 'postgres');
Http::preventStrayRequests();
$actor = User::findOrFail($argv[1]);
config(['prediction_markets.enabled' => true, 'prediction_markets.market_observations_enabled' => true,
    'prediction_markets.documents_enabled' => true, 'prediction_markets.document_imports_enabled' => true, 'prediction_markets.paper_enabled' => false,
    'mcp.operator_emails' => [$actor->email]]);
$calls = 0;
Http::fake(function () use (&$calls) {
    $calls++;

    return Http::response('%PDF-1.7 SYNTHETIC concurrency');
});
$result = isset($argv[3]) ? app(KalshiLocalDocumentArchive::class)->import($actor, $argv[2], ['fee_schedule' => $argv[3]])
    : app(KalshiDocumentArchive::class)->collect($actor, $argv[2], ['cpi_terms']);
echo json_encode(['status' => $result['status'], 'http_calls' => $calls], JSON_THROW_ON_ERROR);
