<?php

use App\Models\User;
use App\Services\PredictionMarkets\FixturePaper;
use App\Support\Mcp\TestDatabaseGuard;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$database = DB::connection();
TestDatabaseGuard::check($database->getDriverName(), $database->getDatabaseName(), 'postgres');
Http::preventStrayRequests();
CarbonImmutable::setTestNow('2026-12-06T18:10:00Z');
$actor = User::findOrFail($argv[1]);
config(['prediction_markets.enabled' => true, 'prediction_markets.paper_enabled' => true, 'mcp.operator_emails' => [$actor->email]]);
$paper = app(FixturePaper::class);
$start = CarbonImmutable::parse('2026-12-06T18:00:00Z');
try {
    $result = match ($argv[2]) {
        'create' => ['account_id' => $paper->create($actor, $argv[4], $start)],
        'reserve' => $paper->reserve($actor, (int) $argv[3], $argv[4], 'synthetic_cpi_1', 'yes', 'open', '1', '0.56', $start),
        'process' => $paper->process($actor, (int) $argv[3], (int) $argv[4], $start->addSecond()),
        'settle' => $paper->settle($actor, (int) $argv[3], 'synthetic_cpi_1', 1, 'yes', $start->addSeconds(2)),
    };
    echo json_encode($result, JSON_THROW_ON_ERROR);
} catch (RuntimeException $exception) {
    if (! str_starts_with($exception->getMessage(), 'RISK_LIMIT_')) {
        throw $exception;
    }
    echo json_encode(['status' => 'rejected', 'reason' => $exception->getMessage()], JSON_THROW_ON_ERROR);
}
