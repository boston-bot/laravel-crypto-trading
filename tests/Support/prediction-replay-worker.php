<?php

use App\Models\User;
use App\Services\PredictionMarkets\PredictionReplay;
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
config(['prediction_markets.enabled' => true, 'prediction_markets.historical_replay_enabled' => true,
    'prediction_markets.paper_enabled' => false, 'mcp.operator_emails' => [$actor->email]]);
$service = app(PredictionReplay::class);
$service->register($actor, $argv[2], false, true);
$development = $service->run($actor, $argv[2], 'development');
$holdout = $service->run($actor, $argv[2], 'holdout');
$robustness = $service->robustness($actor, $argv[2]);
Http::assertNothingSent();
echo json_encode(['development' => hash('sha256', json_encode($development, JSON_THROW_ON_ERROR)),
    'holdout' => hash('sha256', json_encode($holdout, JSON_THROW_ON_ERROR)),
    'artifact_hash' => $holdout['calibration']['fingerprint'], 'calibration_status' => $holdout['calibration']['status'],
    'robustness' => hash('sha256', json_encode($robustness, JSON_THROW_ON_ERROR))], JSON_THROW_ON_ERROR);
