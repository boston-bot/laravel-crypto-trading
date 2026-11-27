<?php

declare(strict_types=1);

// Offline exploratory harness. Usage: php research/regime-rs-existing-data.php <runtime> <QUOTE-004C-directory> <new-output-directory>
// No service registration, policy writes, trial writes, provider reads or broker gateway calls.
use App\Models\McpConnection;
use App\Models\PaperTrading\ForwardPaperTrial;
use App\Models\PaperTrading\MarketInput;
use App\Models\PaperTrading\StrategyCycle;
use App\Models\PaperTrading\StrategySignal;
use App\Models\PaperTrading\SymbolProfile;
use App\Models\PaperTrading\WatchlistRevision;
use App\Models\PaperTrading\WatchlistSetting;
use App\Services\MarketData\Alpaca\HistoricalQuotes;
use App\Services\Monitoring\AccountScope;
use App\Services\PaperTrading\EligibilityRules;
use App\Services\PaperTrading\Experiments\ExperimentDefinition;
use App\Services\PaperTrading\Experiments\ForwardPaperBook;
use App\Services\PaperTrading\Experiments\ForwardPaperCoverage;
use App\Services\PaperTrading\Experiments\RegimeRelativeStrength;
use App\Services\PaperTrading\PaperMarketReferences;
use App\Services\PaperTrading\ProfileCalculator;
use App\Services\PaperTrading\RuleEligibilityPolicies;
use App\Services\PaperTrading\SignalRules;
use App\Services\PaperTrading\StoredStrategyQuote;
use App\Services\PaperTrading\StrategyParameters;
use App\Services\PaperTrading\StrategyWatchlists;
use App\Support\Mcp\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

[$script, $runtime, $archive, $output] = $argv + [null, null, null, null];
if (! is_dir($runtime ?? '') || ! is_dir($archive ?? '') || ! is_string($output) || file_exists($output)) {
    throw new InvalidArgumentException('Supply runtime, archived QUOTE-004C inputs and a new output directory.');
}
$archive = realpath($archive);
$harnessHash = hash_file('sha256', __FILE__);
chdir($runtime);
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
Http::fake();
Http::preventStrayRequests();
umask(0077);
mkdir($output, 0700, true);
$save = static function (string $name, array $value) use ($output): void {
    file_put_contents($output.'/'.$name, json_encode($value, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
};
$read = fn ($path) => json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
$original = $read($archive.'/report.json');
$sessions = [];
$manifest = [];
foreach ($original['session_manifest'] as $file => $hash) {
    if (basename($file) !== $file || ! hash_equals($hash, hash_file('sha256', $archive.'/'.$file))) {
        throw new RuntimeException('Archived input hash mismatch.');
    }
    $sessions[] = $read($archive.'/'.$file);
    $manifest[$file] = $hash;
}
usort($sessions, fn ($a, $b) => strcmp($a['date'], $b['date']));
if (count($sessions) !== 17 || ExperimentDefinition::hash($sessions) !== $original['dataset_hash']) {
    throw new RuntimeException('Expected the original, complete 17-session QUOTE-004C dataset.');
}

DB::beginTransaction();
try {
    DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
    $c = McpConnection::where('account_role', 'agentic_monitoring')->sole();
    $scope = AccountScope::key($c);
    $trial = ForwardPaperTrial::where('mcp_connection_id', $c->id)->where('scope', $scope)->sole();
    $definition = $trial->definition;
    foreach ($definition['source_hashes'] as $path => $hash) {
        if (! hash_equals($hash, hash_file('sha256', base_path($path)))) {
            throw new RuntimeException('Registered shared engine source changed.');
        }
    }
    $p = $definition['parameters']['values'];
    $policy = $definition['policy']['payload'];
    $protocol = ['id' => 'REGIME-RS-001-EXISTING-2026-11-27', 'registered_at' => now()->toISOString(),
        'label' => 'exploratory_retrospective_not_forward_or_held_out', 'hypothesis' => $definition['protocol'],
        'candidate' => 'Existing pullbacks only when SPY filter off, >=0.10 unitless 126-session excess return, half baseline risk; every other rule unchanged.',
        'archive_dataset_hash' => $original['dataset_hash'], 'manifest' => $manifest, 'source_hashes' => $definition['source_hashes'],
        'parameters' => $definition['parameters'], 'policy' => $definition['policy'], 'harness_sha256' => $harnessHash,
        'live_observation_window' => ['from' => '2026-10-26T00:00:00Z', 'until' => now()->toISOString()],
        'decision_rule' => 'Do not promote on increased signals alone. Compare after-cost return/drawdown on same data; zero weak-market closed trades cannot establish the exception benefit.',
        'limitations' => ['Archive fixed CRM/MSFT universe, not historical membership; earnings, classification/listing and fractional permission assumed.',
            'Current policy v4 counterfactual, not the policy actually applied in October; archived quote timestamps are event time, not original arrival.',
            'Historical displayed SIP top sizes are not continuous book depth or queue priority.',
            'Live audit uses immutable original evidence; no counterfactual fills, post-signal returns or missing outage intervals are invented.',
            'Previously inspected periods are not new holdouts. No threshold search. No live promotion or forward-ledger writes.']];
    $save('protocol.json', $protocol); // Freeze before either comparison is evaluated.

    $run = static function () use ($sessions, $p, $policy): array {
        $books = ['baseline' => ForwardPaperBook::initial($policy['sleeve_capital']), 'candidate' => ForwardPaperBook::initial($policy['sleeve_capital'])];
        $events = $coverage = $reasons = $regimes = [];
        $known = $expected = 0;
        $indices = array_flip(array_column($sessions, 'date'));
        foreach ($sessions as $index => $data) {
            if (! $data['complete'] || ($index > 0 && $data['previous_session'] !== $sessions[$index - 1]['date'])) {
                throw new RuntimeException('Incomplete or nonconsecutive archive.');
            }
            $symbols = $data['symbols'];
            sort($symbols);
            $daily = $profiles = $facts = $actions = [];
            foreach ($data['daily_reads'] as $symbol => $read) {
                if (! $read['complete'] || $read['adjustment'] !== 'raw') {
                    throw new RuntimeException('Incomplete or non-raw history.');
                }
                $daily[$symbol] = array_values(array_filter($read['bars'], fn ($b) => $b[0] < $data['date']));
            }
            foreach ($symbols as $symbol) {
                $profiles[$symbol] = app(ProfileCalculator::class)->compute($daily[$symbol], $daily['SPY'], $p,
                    ['status' => 'pass', 'reason' => 'research_assumption_not_historical_earnings_evidence']);
                $facts[$symbol] = ['verified' => true] + PaperMarketReferences::facts($daily[$symbol]);
                $actions[$symbol] = [];
                foreach ($data['action_reads'][$symbol] as $read) {
                    if (! $read['complete']) {
                        throw new RuntimeException('Incomplete action history.');
                    }
                    foreach ($read['events'] as $event) {
                        if ($event['type'] !== 'cash_dividends' || $event['dates']['ex_date'] >= $sessions[0]['date']) {
                            throw new RuntimeException('Archive action assumptions do not cover this event.');
                        }
                        $actions[$symbol][$event['id']] = $event;
                    }
                }
            }
            $regimes[$data['date']] = array_values(array_unique(array_map(fn ($profile) => $profile['market']['filter'], $profiles)));
            $frames = $data['frames'];
            $closeFrame = $frames[array_key_last($frames)];
            $closeFrame['at'] = CarbonImmutable::parse($data['session']['closes_at'])->toISOString();
            $closeFrame['kind'] = 'derived_clock_close';
            $frames[] = $closeFrame; // Only closing control, reusing actual prior quote sources; never a new price.
            foreach ($frames as $source) {
                $at = CarbonImmutable::parse($source['at']);
                $open = CarbonImmutable::parse($data['session']['opens_at']);
                $frame = ['at' => $at->toISOString(), 'session' => $data['session'], 'nominees' => $symbols,
                    'selected' => $source['kind'] === 'decision' ? $symbols : [], 'symbols' => [], 'gap' => false,
                    'membership_fresh' => true, 'entry_pause_reason' => null];
                if ($source['kind'] === 'derived_clock_close') {
                    $frame['session']['status'] = 'after_close';
                }
                foreach ($symbols as $symbol) {
                    $q = $source['quotes'][$symbol] ?? null;
                    $valid = $q && $q['conditions'] === ['R'] && $q['feed'] === 'sip' && $q['size_unit'] === 'shares' &&
                        HistoricalQuotes::timestamp($q['timestamp_ns']) <= HistoricalQuotes::timestamp($at->toISOString()) &&
                        HistoricalQuotes::timestamp($q['timestamp_ns']) >= HistoricalQuotes::timestamp($at->subSeconds($policy['quote_max_age_seconds'])->max($open)->toISOString()) &&
                        Decimal::from($q['bid'])->compareTo(Decimal::from('0')) > 0 && Decimal::from($q['ask'])->compareTo(Decimal::from($q['bid'])) >= 0;
                    if ($source['kind'] !== 'derived_clock_close') {
                        $expected++;
                        $known += $valid ? 1 : 0;
                    }
                    $quote = $valid ? $q + ['fractional' => true, 'source_at' => CarbonImmutable::parse($q['timestamp_ns'])->toISOString(),
                        'liquidity_key' => hash('sha256', $symbol.':'.$q['timestamp_ns'])] : null;
                    $checks = app(EligibilityRules::class)->thresholds($quote, $facts[$symbol], RuleEligibilityPolicies::DEFAULTS);
                    $statuses = array_column($checks, 'status');
                    $status = in_array('ineligible', $statuses, true) ? 'ineligible' : (in_array('unavailable', $statuses, true) ? 'unavailable' : 'eligible');
                    $frame['symbols'][$symbol] = ['quote' => $quote, 'market_observed' => (bool) $valid,
                        'profile' => $profiles[$symbol]['status'] === 'complete' ? $profiles[$symbol] : null,
                        'eligibility' => ['status' => $status, 'checks' => $checks], 'entry_earnings' => ['status' => 'pass'], 'exit_earnings' => ['status' => 'pass'],
                        'actions_complete' => true, 'actions' => array_values($actions[$symbol]), 'action_start' => $data['action_reads'][$symbol][0]['start'],
                        'action_end' => $data['date'], 'completed_closes' => array_map(fn ($bar) => [$bar[0], $bar[4]], $daily[$symbol])];
                }
                foreach ($books as $variant => $book) {
                    $f = $frame;
                    foreach ($symbols as $symbol) {
                        $position = $book['positions'][$symbol] ?? null;
                        $exit = $book['exited'][$symbol] ?? null;
                        $f['symbols'][$symbol]['sessions_held'] = $position === null ? null : $index - $indices[$position['entry_date']];
                        $f['symbols'][$symbol]['cooldown_sessions'] = $exit === null ? null : $index - $indices[CarbonImmutable::parse($exit)->toDateString()];
                    }
                    $result = app(ForwardPaperBook::class)->advance($book, $f, $p, $policy, $variant === 'candidate');
                    $books[$variant] = $result['state'];
                    foreach ($result['events'] as $event) {
                        if ($event['kind'] === 'session_closed') {
                            $coverage[$variant][$data['date']] = ForwardPaperCoverage::session($event, $p);
                        }
                        $events[$variant][] = ['at' => $frame['at']] + $event;
                    }
                    foreach ($result['reasons'] as $reason) {
                        $reasons[$variant][$reason] = ($reasons[$variant][$reason] ?? 0) + 1;
                    }
                }
            }
        }

        return compact('books', 'events', 'coverage', 'reasons', 'regimes', 'known', 'expected');
    };
    $result = $run();
    if ($result !== $run()) {
        throw new RuntimeException('Repeated book replay differs.');
    }
    $save('archive-details.json', $result);

    // Counterfactual entry rules only: use original source evidence, never current gate state for past decisions.
    $signals = StrategySignal::where('mcp_connection_id', $c->id)->where('position_source', 'live')->where('asset_class', 'equity')
        ->whereIn('cycle_id', StrategyCycle::where('mcp_connection_id', $c->id)->where('scope', $scope)->select('id'))
        ->whereBetween('cutoff', [$protocol['live_observation_window']['from'], $protocol['live_observation_window']['until']]);
    $audit = ['total_live_evaluations' => (clone $signals)->count(), 'first' => (clone $signals)->min('cutoff'), 'last' => (clone $signals)->max('cutoff'),
        'market_off_evaluations' => 0, 'verified' => 0, 'unverified' => 0, 'candidate_reasons' => [], 'admission_passes' => 0, 'additional_buy_observations' => 0,
        'unique_symbol_dates' => [], 'source_rows' => [], 'performance' => null];
    foreach ((clone $signals)->where('reason', 'market_filter_off')->orderBy('id')->cursor() as $signal) {
        $audit['market_off_evaluations']++;
        $payload = $signal->payload;
        $e = $payload['evidence'] ?? [];
        // Laravel's default DateTime query binding truncates microseconds. Preserve the actual evidence cutoff.
        $cutoff = $signal->cutoff->utc()->format('Y-m-d H:i:s.u');
        $profile = SymbolProfile::whereKey($signal->profile_id)->where('mcp_connection_id', $c->id)->where('scope', $scope)->where('cutoff', '<=', $cutoff)->where('recorded_at', '<=', $cutoff)->first();
        $revision = WatchlistRevision::whereKey($signal->watchlist_revision_id)->whereIn('setting_id', WatchlistSetting::where('mcp_connection_id', $c->id)->where('scope', $scope)->select('id'))
            ->where('auth_generation', $c->auth_generation)->where('retrieved_at', '>', $signal->cutoff->subMinutes(30)->format('Y-m-d H:i:s.u'))->where('recorded_at', '<=', $cutoff)->where('retrieved_at', '<=', $cutoff)->first();
        $input = MarketInput::whereKey($signal->market_input_id)->where('recorded_at', '<=', $cutoff)->first();
        $quote = StoredStrategyQuote::read($input, $c, $signal->cutoff, $policy['quote_max_age_seconds']);
        $verified = $profile && $revision && $quote && $quote === $e['quote'] &&
            $signal->input_fingerprint === hash('sha256', json_encode($e, JSON_THROW_ON_ERROR)) &&
            $e['scope'] === $scope && $e['auth_generation'] === $c->auth_generation && $e['parameters'] === $definition['parameters'] &&
            $signal->rule_version === SignalRules::VERSION && $profile->profile_version === ProfileCalculator::VERSION &&
            $profile->parameters_version === StrategyParameters::VERSION && ($profile->payload['evidence']['parameters_hash'] ?? null) === StrategyParameters::current()['hash'] &&
            $payload['result']['reason'] === $signal->reason && $payload['result']['status'] === $signal->status && $payload['result']['side'] === $signal->side &&
            $e['cutoff'] === $signal->cutoff->toISOString() && $e['cycle_id'] === $signal->cycle_id &&
            $e['profile_id'] === $profile->id && $e['profile_fingerprint'] === $profile->input_fingerprint &&
            $e['market_input_id'] === $input->id && $e['watchlist_revision_id'] === $revision->id &&
            $e['session']['status'] === 'regular' && $e['report']['profile_valid'] === true && $e['report']['position']['held'] === false &&
            $e['report']['eligibility']['status'] === 'eligible' && $e['report']['earnings']['status'] === 'pass' &&
            $profile->session_date->toDateString() === $e['session']['previous_session'] &&
            in_array($signal->symbol, StrategyWatchlists::symbols(array_filter($revision->payload['members'], fn ($m) => ($m['skip_reason'] ?? null) === null), 'nominate'), true);
        $audit[$verified ? 'verified' : 'unverified']++;
        $candidate = ['reason' => 'source_evidence_unverified', 'side' => null];
        $admission = ['blocked' => true, 'risk_multiplier' => '1'];
        if ($verified) {
            $prof = $profile->payload;
            $prof['earnings'] = $e['report']['earnings'];
            $prof['entry_blockers'] = array_values(array_diff($prof['entry_blockers'], ['earnings_blackout', 'earnings_date_unknown']));
            $admission = RegimeRelativeStrength::admission($prof, $p + ['entry_variant' => RegimeRelativeStrength::ID]);
            $candidate = $admission['blocked'] ? ['reason' => 'market_filter_off', 'side' => null] : app(SignalRules::class)->entry($prof, $quote['ask'], $p);
            $audit['admission_passes'] += $admission['blocked'] ? 0 : 1;
        }
        $audit['candidate_reasons'][$candidate['reason']] = ($audit['candidate_reasons'][$candidate['reason']] ?? 0) + 1;
        if ($candidate['side'] === 'BUY') {
            $audit['additional_buy_observations']++;
            $key = $signal->cutoff->setTimezone('America/New_York')->toDateString().':'.$signal->symbol;
            $audit['unique_symbol_dates'][$key] ??= ['symbol' => $signal->symbol, 'first_source_signal_id' => $signal->id, 'first_at' => $signal->cutoff->toISOString()];
            $audit['unique_symbol_dates'][$key]['last_source_signal_id'] = $signal->id;
            $audit['unique_symbol_dates'][$key]['last_at'] = $signal->cutoff->toISOString();
        }
        $audit['source_rows'][] = ['signal_id' => $signal->id, 'profile_id' => $signal->profile_id, 'market_input_id' => $signal->market_input_id,
            'watchlist_revision_id' => $signal->watchlist_revision_id, 'symbol' => $signal->symbol, 'cutoff' => $signal->cutoff->toISOString(),
            'source_fingerprint' => $signal->input_fingerprint, 'verified' => (bool) $verified, 'candidate' => $candidate, 'admission' => $admission];
    }
    $save('live-entry-audit.json', $audit);
    $summary = ['protocol' => $protocol, 'archive' => ['dates' => array_column($sessions, 'date'), 'symbols' => $sessions[0]['symbols'],
        'regimes' => $result['regimes'], 'admitted_quotes' => $result['known'], 'expected_quotes' => $result['expected'], 'deterministic_repeat' => true, 'books' => []],
        'live_entry_audit' => array_diff_key($audit, ['source_rows' => true]), 'decision' => 'No live promotion established by this retrospective test.'];
    foreach ($result['books'] as $variant => $b) {
        $summary['archive']['books'][$variant] = array_intersect_key($b, array_flip(['cash', 'last_equity', 'realized_net', 'income', 'fees', 'closed_trades', 'weak_market_closed_trades', 'drawdown_pct', 'fills_count', 'seq', 'missing_samples', 'marked_samples', 'exposed_samples', 'action_blocks', 'accounting_blocked']));
        $summary['archive']['books'][$variant]['return_pct'] = $b['last_equity'] === null ? null : (string) Decimal::from($b['last_equity'])->minus(Decimal::from($policy['sleeve_capital']))->multipliedBy(Decimal::from('100'))->dividedBy(Decimal::from($policy['sleeve_capital']), 8);
        $summary['archive']['books'][$variant]['open_positions'] = array_map(fn ($pos) => array_intersect_key($pos, array_flip(['quantity', 'entry_at', 'entry_price'])), $b['positions']);
        $summary['archive']['books'][$variant]['adequate_archive_sessions'] = count(array_filter($result['coverage'][$variant], fn ($s) => $s['adequate']));
    }
    if (Http::recorded()->isNotEmpty()) {
        throw new RuntimeException('Unexpected provider request attempted.');
    }
    if (! hash_equals($harnessHash, hash_file('sha256', __FILE__))) {
        throw new RuntimeException('Harness changed during evaluation.');
    }
    foreach ($definition['source_hashes'] as $path => $hash) {
        if (! hash_equals($hash, hash_file('sha256', base_path($path)))) {
            throw new RuntimeException('Engine changed during evaluation.');
        }
    }
    $save('report.json', $summary);
    echo json_encode(array_diff_key($summary, ['protocol' => true]), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
} finally {
    DB::rollBack();
}
