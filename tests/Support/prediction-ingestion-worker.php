<?php

use App\Models\User;
use App\Services\PredictionMarkets\FixtureMarketDataProvider;
use App\Services\PredictionMarkets\MarketIngestion;
use App\Services\PredictionMarkets\ResearchEvaluation;
use App\Services\PredictionMarkets\ResearchEvidence;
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
CarbonImmutable::setTestNow('2026-12-06T18:00:10Z');
$actor = User::findOrFail($argv[1]);
config(['prediction_markets.enabled' => true, 'prediction_markets.paper_enabled' => false, 'mcp.operator_emails' => [$actor->email]]);
$result = app(MarketIngestion::class)->ingest($actor, app(FixtureMarketDataProvider::class));
app(ResearchEvidence::class)->collect($actor, true);
$snapshotId = DB::table('pm_snapshots as s')->join('pm_markets as m', 'm.id', '=', 's.market_id')->where('m.user_id', $actor->id)->value('s.id');
app(ResearchEvaluation::class)->evaluate($actor, $snapshotId, CarbonImmutable::now());
echo json_encode($result, JSON_THROW_ON_ERROR);
