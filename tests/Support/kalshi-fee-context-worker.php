<?php

use App\Models\User;
use App\Services\Kalshi\KalshiFeeContext;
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
CarbonImmutable::setTestNow('2026-12-07T15:20:00Z');
$actor = User::findOrFail($argv[1]);
config(['mcp.operator_emails' => [$actor->email], 'kalshi.account_reads_enabled' => true, 'kalshi.fee_contexts_enabled' => true]);
$result = app(KalshiFeeContext::class)->prepare($actor, (int) $argv[2], $argv[3], 0, (int) $argv[4], (int) $argv[5], $argv[6], (int) $argv[7]);
echo json_encode(['id' => $result['id'], 'version' => $result['version'], 'status' => $result['status']], JSON_THROW_ON_ERROR);
