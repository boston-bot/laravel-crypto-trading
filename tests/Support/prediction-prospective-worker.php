<?php

use App\Models\User;
use App\Services\PredictionMarkets\ProspectiveResearch;
use App\Support\Mcp\TestDatabaseGuard;
use Dotenv\Dotenv;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (config('database.default') !== 'pgsql_test') {
    throw new RuntimeException('Dedicated test connection required.');
}
$runtime = Dotenv::parse(file_get_contents(base_path('.env')));
$runtimeDatabase = empty($runtime['DB_URL']) ? ($runtime['DB_DATABASE'] ?? null) : ltrim(parse_url($runtime['DB_URL'], PHP_URL_PATH) ?? '', '/');
$database = DB::connection();
TestDatabaseGuard::check($database->getDriverName(), $database->selectOne('SELECT current_database() AS database')->database, $runtimeDatabase);
Http::preventStrayRequests();
$actor = User::findOrFail($argv[1]);
config(['prediction_markets.enabled' => true, 'prediction_markets.market_observations_enabled' => true,
    'prediction_markets.prospective_research_enabled' => true, 'mcp.operator_emails' => [$actor->email]]);
$service = app(ProspectiveResearch::class);
$result = match ($argv[2]) {
    'register' => $service->register($actor, $argv[3], (int) $argv[4], (int) $argv[5], true),
    'capture' => $service->capture($actor, $argv[3], $argv[4], (int) $argv[5], null),
    'retrospective' => $service->retrospective($actor, $argv[3], $argv[4], 'SYNTHETIC concurrent retrospective'),
};
echo json_encode(['status' => $result['status'], 'hash' => $result['record_fingerprint'] ?? null], JSON_THROW_ON_ERROR);
