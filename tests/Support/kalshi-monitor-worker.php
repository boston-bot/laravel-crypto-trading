<?php

use App\Models\User;
use App\Services\Kalshi\KalshiMonitoring;
use App\Services\Kalshi\KalshiPolicy;
use App\Support\Mcp\TestDatabaseGuard;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$runtime = Dotenv\Dotenv::parse(file_get_contents(dirname(__DIR__, 2).'/.env'));
$db = DB::connection();
TestDatabaseGuard::check($db->getDriverName(), $db->getDatabaseName(), $runtime['DB_DATABASE'] ?? null);
if ($db->getDatabaseName() !== 'mcp_trading_test') {
    exit(2);
}
$input = json_decode(file_get_contents($argv[1]), true, 32, JSON_THROW_ON_ERROR);
$actor = User::findOrFail($input['actor']);
config(['mcp.operator_emails' => [$actor->email], 'kalshi.account_reads_enabled' => true]);
Http::preventStrayRequests();
Http::fake(function ($request) {
    $resource = basename(parse_url($request->url(), PHP_URL_PATH));

    return Http::response(match ($resource) {
        'balance' => ['balance_dollars' => '25.0000', 'updated_ts' => '0'],
        'positions' => ['market_positions' => [], 'event_positions' => [], 'cursor' => ''],
        'fills' => ['fills' => [['fill_id' => 'fixture-fill-1', 'order_id' => 'fixture-order-1', 'ticker' => 'FIXTURE', 'exchange_index' => 0,
            'count_fp' => '1.00', 'yes_price_dollars' => '0.4000', 'no_price_dollars' => '0.6000', 'fee_cost' => '0.0200',
            'outcome_side' => 'yes', 'book_side' => 'bid']], 'cursor' => ''],
        default => [$resource => [], 'cursor' => ''],
    });
});
Sleep::fake();
$monitor = app(KalshiMonitoring::class);
$c = $monitor->bind($actor, 'demo', $input['key_id'], $input['pem']);
$r = $monitor->sync($actor, $c->id, $input['request']);
$policyId = null;
if (isset($input['policy_request'])) {
    $policy = app(KalshiPolicy::class)->prepare($actor, $c->id, $input['policy_request'], 0, $input['decision'], [
        'capital' => '10.00', 'event_loss_cap' => '10.00', 'daily_loss_cap' => '10.00', 'total_loss_cap' => '10.00',
        'fees_included' => true, 'conditional_bonus_included' => false, 'new_deposits_auto_increase_limits' => false]);
    $policyId = $policy['id'];
}
echo json_encode(['connection_id' => $c->id, 'run_id' => $r['latest_run_id'], 'policy_id' => $policyId]);
