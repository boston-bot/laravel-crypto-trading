<?php

use App\Models\McpConnection;
use App\Models\User;
use App\Services\PaperTrading\Experiments\ForwardPaperTrials;
use App\Support\Mcp\TestDatabaseGuard;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
TestDatabaseGuard::check(DB::connection()->getDriverName(), DB::connection()->getDatabaseName(), 'postgres');
CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-19T13:30:05Z'));
Carbon::setTestNow(CarbonImmutable::parse('2026-10-19T13:30:05Z'));
$c = McpConnection::findOrFail((int) $argv[1]);
config(['strategy_experiments.forward_paper_enabled' => true, 'mcp.operator_emails' => [User::findOrFail($c->user_id)->email]]);
$service = app(ForwardPaperTrials::class);
echo match ($argv[2]) {
    'start' => $service->start($c, $c->user_id, $argv[3])->id,
    'review' => $service->reviewContinuation($c, $c->user_id, $argv[3])->id,
    default => json_encode($service->tick($c, $c->user_id)),
};
