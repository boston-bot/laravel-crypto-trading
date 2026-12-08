<?php

use App\Models\McpConnection;
use App\Models\User;
use App\Services\PaperTrading\Experiments\ForwardSignalCohorts;
use App\Support\Mcp\TestDatabaseGuard;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
TestDatabaseGuard::check(DB::connection()->getDriverName(), DB::connection()->getDatabaseName(), 'postgres');
CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-19T14:00:00Z'));
Carbon::setTestNow(CarbonImmutable::parse('2026-10-19T14:00:00Z'));
$c = McpConnection::findOrFail((int) $argv[1]);
config(['strategy_experiments.forward_signals_enabled' => true, 'mcp.operator_emails' => [User::findOrFail($c->user_id)->email]]);
$service = app(ForwardSignalCohorts::class);
echo $argv[2] === 'start' ? $service->start($c, $c->user_id, $argv[3])->id : $service->record($c, $c->user_id)['recorded'];
