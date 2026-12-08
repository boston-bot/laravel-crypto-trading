<?php

use App\Models\User;
use App\Services\PredictionMarkets\CpiReleaseArchive;
use App\Support\Mcp\TestDatabaseGuard;
use Dotenv\Dotenv;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\CpiReleaseFixture;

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
    'prediction_markets.cpi_release_archives_enabled' => true, 'mcp.operator_emails' => [$actor->email]]);
$calls = 0;
Http::fake(function () use (&$calls) {
    $calls++;

    return Http::response(CpiReleaseFixture::html(), 200, ['Content-Type' => 'text/html']);
});
$result = app(CpiReleaseArchive::class)->collect($actor, $argv[2], ['2025-02-12']);
echo json_encode(['status' => $result['status'], 'http_calls' => $calls], JSON_THROW_ON_ERROR);
