<?php

declare(strict_types=1);

namespace App\Services\PaperTrading\Experiments;

use App\Models\McpConnection;
use App\Models\PaperTrading\ForwardSignalCohort as Cohort;
use App\Models\PaperTrading\ForwardSignalObservation as Observation;
use App\Models\PaperTrading\MarketInput;
use App\Models\PaperTrading\StrategyCycle;
use App\Models\PaperTrading\StrategySignal;
use App\Models\PaperTrading\SymbolProfile;
use App\Models\PaperTrading\WatchlistRevision;
use App\Models\User;
use App\Services\Execution\LivePolicies;
use App\Services\Monitoring\AccountScope;
use App\Services\PaperTrading\ProfileCalculator;
use App\Services\PaperTrading\RuleEligibilityPolicies;
use App\Services\PaperTrading\SignalParameters;
use App\Services\PaperTrading\SignalRules;
use App\Services\PaperTrading\StoredStrategyQuote;
use App\Services\PaperTrading\StrategyParameters;
use App\Services\PaperTrading\StrategyWatchlists;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Prospective paired entry observations only. Never orders, fills, a portfolio or a profitability trial. */
final class ForwardSignalCohorts
{
    public const VERSION = 'forward_signal_pairs_v1';

    public function start(McpConnection $c, int $actor, string $request): Cohort
    {
        Validator::make(['request' => $request], ['request' => ['required', 'uuid']])->validate();
        abort_unless(config('strategy_experiments.forward_signals_enabled'), 409, 'Forward signal research is disabled.');

        return DB::transaction(function () use ($c, $actor, $request) {
            $current = $this->authorize($c, $actor, true);
            abort_unless($current->status === 'connected' && $current->account_role === 'agentic_monitoring', 409, 'A connected agentic account is required.');
            if ($prior = Cohort::where('request_id', $request)->first()) {
                abort_unless($prior->mcp_connection_id === $current->id && $prior->scope === AccountScope::key($current), 409);

                return $prior;
            }
            abort_if(Cohort::where('mcp_connection_id', $current->id)->where('scope', AccountScope::key($current))->exists(), 409,
                'A cohort already exists. Review it; do not reset the forward sample.');
            $policy = LivePolicies::current(AccountScope::key($current));
            $eligibility = RuleEligibilityPolicies::selected($current);
            $watchlists = app(StrategyWatchlists::class)->setting($current);
            abort_unless($policy && $eligibility && $watchlists, 409, 'Applied live policy, eligibility and watchlists are required.');
            $definition = ['version' => self::VERSION, 'protocol' => 'REGIME-RS-001', 'parameters' => SignalParameters::current(),
                'source_hashes' => $this->sources(), 'auth_generation' => $current->auth_generation,
                'live_policy' => ['id' => $policy->id, 'version' => $policy->version, 'fingerprint' => $policy->fingerprint, 'payload' => $policy->payload],
                'eligibility_policy_id' => $eligibility->id, 'watchlist_setting_id' => $watchlists->id,
                'evaluation_role' => 'prospective_paired_entry_observations', 'broker_executable' => false,
                'portfolio_simulation' => false, 'performance_checkpoint_started' => false];

            return Cohort::create(['mcp_connection_id' => $current->id, 'scope' => AccountScope::key($current), 'actor_id' => $actor,
                'request_id' => $request, 'definition' => $definition, 'definition_hash' => ExperimentDefinition::hash($definition), 'started_at' => now()]);
        });
    }

    public function record(McpConnection $c, int $actor): array
    {
        abort_unless(config('strategy_experiments.forward_signals_enabled'), 409, 'Forward signal research is disabled.');

        return DB::transaction(function () use ($c, $actor) {
            $current = $this->authorize($c, $actor, true);
            $cohort = $this->cohort($current);
            $reason = $this->incompatibility($current, $cohort);
            abort_unless($reason === null, 409, 'Forward cohort stopped: '.($reason ?? 'unknown'));
            $until = CarbonImmutable::now();
            // These are immutable evaluations actually made after registration, not reconstructed outage activity.
            $signals = StrategySignal::where('mcp_connection_id', $current->id)->where('position_source', 'live')->where('asset_class', 'equity')
                ->whereIn('cycle_id', StrategyCycle::where('mcp_connection_id', $current->id)->where('scope', $cohort->scope)
                    ->where('auth_generation', $current->auth_generation)->where('position_source', 'live')->where('asset_class', 'equity')->select('id'))
                ->where('cutoff', '>=', $cohort->started_at)->where('cutoff', '<=', $until)->where('recorded_at', '>=', $cohort->started_at)
                ->where('recorded_at', '<=', $until)->whereNotIn('id', Observation::where('cohort_id', $cohort->id)->select('signal_id'))
                ->orderBy('id')->limit(1000)->get();
            $recorded = 0;
            foreach ($signals as $signal) {
                $cycle = StrategyCycle::whereKey($signal->cycle_id)->where('scope', $cohort->scope)->where('mcp_connection_id', $current->id)
                    ->where('auth_generation', $current->auth_generation)->where('position_source', 'live')->first();
                if (! $cycle) {
                    continue;
                }
                $evidence = $signal->payload['evidence'] ?? [];
                $verified = $this->verified($current, $cohort, $signal, $evidence);
                $baseline = $signal->payload['result'] ?? SignalRules::result('unavailable', 'source_result_missing');
                $candidate = $baseline;
                $admission = ['blocked' => ($baseline['side'] ?? null) !== 'BUY', 'risk_multiplier' => '1'];
                if (! $verified) {
                    $candidate = SignalRules::result('unavailable', 'paired_evidence_unverified');
                    $admission['blocked'] = true;
                } elseif ($signal->reason === 'market_filter_off' && $signal->status === 'wait' && $signal->side === null) {
                    $profile = SymbolProfile::findOrFail($signal->profile_id)->payload;
                    // The source evaluator's current calendar check supersedes a daily profile's earlier earnings state.
                    $profile['earnings'] = $evidence['report']['earnings'];
                    $profile['entry_blockers'] = array_values(array_diff($profile['entry_blockers'] ?? [], ['earnings_blackout', 'earnings_date_unknown']));
                    $p = $cohort->definition['parameters']['values'] + ['entry_variant' => RegimeRelativeStrength::ID];
                    $admission = RegimeRelativeStrength::admission($profile, $p);
                    if (! $admission['blocked']) {
                        $candidate = app(SignalRules::class)->entry($profile, $evidence['quote']['ask'], $p);
                    }
                }
                $payload = ['symbol' => $signal->symbol, 'source_signal_id' => $signal->id, 'source_cycle_id' => $cycle->id,
                    'source_input_fingerprint' => $signal->input_fingerprint, 'source_evidence' => $evidence, 'verified' => $verified,
                    'baseline' => $baseline, 'candidate' => $candidate, 'candidate_admission' => $admission,
                    'mode' => self::VERSION, 'broker_executable' => false, 'portfolio_simulation' => false];
                Observation::create(['cohort_id' => $cohort->id, 'signal_id' => $signal->id,
                    'fingerprint' => ExperimentDefinition::hash([$cohort->definition_hash, $payload]), 'payload' => $payload,
                    'cutoff' => $signal->cutoff, 'recorded_at' => now()]);
                $recorded++;
            }

            return ['cohort_id' => $cohort->id, 'recorded' => $recorded];
        });
    }

    private function verified(McpConnection $c, Cohort $cohort, StrategySignal $signal, array $e): bool
    {
        if (! hash_equals($signal->input_fingerprint, hash('sha256', json_encode($e, JSON_THROW_ON_ERROR))) ||
            ($signal->payload['mode'] ?? null) !== 'live_strategy_signal_evidence' ||
            ($e['scope'] ?? null) !== $cohort->scope || ($e['auth_generation'] ?? null) !== $c->auth_generation ||
            ($e['parameters'] ?? null) !== $cohort->definition['parameters'] || ($signal->payload['parameters'] ?? null) !== $cohort->definition['parameters'] ||
            ($e['cycle_id'] ?? null) !== $signal->cycle_id ||
            $signal->rule_version !== SignalRules::VERSION || ($e['cutoff'] ?? null) !== $signal->cutoff->toISOString() ||
            ($e['report']['eligibility']['evidence']['policy_id'] ?? null) !== $cohort->definition['eligibility_policy_id']) {
            return false;
        }
        if (($signal->payload['result']['status'] ?? null) !== $signal->status || ($signal->payload['result']['side'] ?? null) !== $signal->side ||
            ($signal->payload['result']['reason'] ?? null) !== $signal->reason) {
            return false;
        }
        // Baseline unavailable/exit/holding observations are retained but never turned into candidate entries.
        if ($signal->reason !== 'market_filter_off') {
            return true;
        }
        if (($e['report']['eligibility']['status'] ?? null) !== 'eligible' || ($e['report']['earnings']['status'] ?? null) !== 'pass' ||
            ($e['report']['profile_valid'] ?? null) !== true || ($e['report']['position']['held'] ?? null) !== false ||
            ($e['session']['status'] ?? null) !== 'regular' || ($e['profile_id'] ?? null) !== $signal->profile_id ||
            ($e['market_input_id'] ?? null) !== $signal->market_input_id || ($e['watchlist_revision_id'] ?? null) !== $signal->watchlist_revision_id ||
            ($e['report']['eligibility']['evidence']['watchlist_revision_id'] ?? null) !== $signal->watchlist_revision_id) {
            return false;
        }
        $profile = SymbolProfile::whereKey($signal->profile_id)->where('mcp_connection_id', $c->id)->where('scope', $cohort->scope)
            ->where('cutoff', '<=', $signal->cutoff)->where('recorded_at', '<=', $signal->cutoff)->first();
        $revision = WatchlistRevision::whereKey($signal->watchlist_revision_id)->where('setting_id', $cohort->definition['watchlist_setting_id'])
            ->where('auth_generation', $c->auth_generation)->where('retrieved_at', '>', $signal->cutoff->subMinutes(30))
            ->where('retrieved_at', '<=', $signal->cutoff)->where('recorded_at', '<=', $signal->cutoff)->first();
        $input = MarketInput::whereKey($signal->market_input_id)->first();
        $quote = StoredStrategyQuote::read($input, $c, $signal->cutoff, $cohort->definition['live_policy']['payload']['quote_max_age_seconds']);

        return $profile && $profile->status === 'complete' && $profile->profile_version === ProfileCalculator::VERSION &&
            $profile->parameters_version === StrategyParameters::VERSION && $profile->input_fingerprint === ($e['profile_fingerprint'] ?? null) &&
            ($profile->payload['evidence']['parameters_hash'] ?? null) === StrategyParameters::current()['hash'] &&
            $profile->session_date->toDateString() === ($e['session']['previous_session'] ?? null) &&
            $revision && in_array($signal->symbol, StrategyWatchlists::symbols(array_filter($revision->payload['members'], fn ($m) => ($m['skip_reason'] ?? null) === null), 'nominate'), true) &&
            $quote !== null && $quote === ($e['quote'] ?? null);
    }

    public function report(McpConnection $c, int $actor): array
    {
        $current = $this->authorize($c, $actor);
        $cohort = $this->cohort($current);
        $until = CarbonImmutable::now();
        $counts = ['observations' => 0, 'unverified' => 0, 'additional_entry_observations' => 0, 'additional_symbols' => [], 'observed_dates' => [],
            'observed_cycle_ids' => [], 'baseline_reasons' => [], 'candidate_reasons' => [], 'first_cutoff' => null, 'last_cutoff' => null];
        Observation::where('cohort_id', $cohort->id)->where('recorded_at', '<=', $until)->orderBy('id')->chunkById(250, function ($rows) use (&$counts) {
            foreach ($rows as $row) {
                $p = $row->payload;
                $counts['observations']++;
                $counts['unverified'] += $p['verified'] ? 0 : 1;
                $counts['observed_cycle_ids'][$p['source_cycle_id']] = true;
                $counts['observed_dates'][$row->cutoff->setTimezone('America/New_York')->toDateString()] = true;
                $at = $row->cutoff->toISOString();
                $counts['first_cutoff'] = $counts['first_cutoff'] === null ? $at : min($at, $counts['first_cutoff']);
                $counts['last_cutoff'] = $counts['last_cutoff'] === null ? $at : max($at, $counts['last_cutoff']);
                foreach (['baseline', 'candidate'] as $variant) {
                    $key = $p[$variant]['reason'];
                    $counts[$variant.'_reasons'][$key] = ($counts[$variant.'_reasons'][$key] ?? 0) + 1;
                }
                if ($p['verified'] && ($p['candidate']['side'] ?? null) === 'BUY' && ($p['baseline']['side'] ?? null) !== 'BUY') {
                    $counts['additional_entry_observations']++;
                    $counts['additional_symbols'][$p['symbol']] = true;
                }
            }
        });
        foreach (['observed_cycle_ids', 'observed_dates', 'additional_symbols'] as $key) {
            $counts[$key] = array_keys($counts[$key]);
            sort($counts[$key]);
        }
        foreach (['baseline_reasons', 'candidate_reasons'] as $key) {
            ksort($counts[$key]);
        }

        return ['cohort_id' => $cohort->id, 'definition_hash' => $cohort->definition_hash, 'started_at' => $cohort->started_at->toISOString(), 'until' => $until->toISOString(),
            'protocol' => $cohort->definition['protocol'], 'live_policy_version' => $cohort->definition['live_policy']['version'],
            'recording_enabled' => config('strategy_experiments.forward_signals_enabled'), 'incompatibility' => $this->incompatibility($current, $cohort),
            'portfolio_simulation' => false, 'performance_checkpoint_started' => false, 'broker_executable' => false,
            'limitations' => ['source_is_actual_live_evaluations_not_independent_paper_portfolios', 'source_live_positions_and_operational_gates_can_limit_sampling',
                'repeated_observations_are_not_trades', 'missing_source_intervals_are_unknown_not_no_opportunities',
                'no_fill_sizing_cash_capacity_or_session_order_admission', 'no_returns_drawdown_or_strategy_edge_inference']] + $counts;
    }

    private function authorize(McpConnection $c, int $actor, bool $lock = false): McpConnection
    {
        $current = McpConnection::whereKey($c->id)->when($lock, fn ($q) => $q->lockForUpdate())->firstOrFail();
        abort_unless($current->user_id === $actor && User::whereKey($actor)->whereIn('email', config('mcp.operator_emails'))->exists(), 403);
        abort_unless($current->bound_account_id && $c->bound_account_id && AccountScope::key($current) === AccountScope::key($c), 409, 'Account binding changed.');

        return $current;
    }

    private function cohort(McpConnection $c): Cohort
    {
        return Cohort::where('mcp_connection_id', $c->id)->where('scope', AccountScope::key($c))->sole();
    }

    private function incompatibility(McpConnection $c, Cohort $cohort): ?string
    {
        $d = $cohort->definition;

        return match (true) {
            $c->status !== 'connected' || $c->account_role !== 'agentic_monitoring' || $c->auth_generation !== $d['auth_generation'] => 'account_authorization_changed',
            ExperimentDefinition::hash($d) !== $cohort->definition_hash => 'definition_fingerprint_changed',
            $this->sources() !== $d['source_hashes'] => 'research_sources_changed',
            LivePolicies::current($cohort->scope)?->id !== $d['live_policy']['id'] => 'live_policy_changed',
            RuleEligibilityPolicies::selected($c)?->id !== $d['eligibility_policy_id'] => 'eligibility_policy_changed',
            app(StrategyWatchlists::class)->setting($c)?->id !== $d['watchlist_setting_id'] => 'watchlist_settings_changed',
            default => null,
        };
    }

    private function sources(): array
    {
        $paths = ['composer.lock', 'app/Services/PaperTrading/StrategySignals.php', 'app/Services/PaperTrading/SignalRules.php',
            'app/Services/PaperTrading/SignalParameters.php', 'app/Services/PaperTrading/StrategyParameters.php', 'app/Services/PaperTrading/ProfileCalculator.php',
            'app/Services/PaperTrading/RuleEligibility.php', 'app/Services/PaperTrading/StoredStrategyQuote.php',
            'app/Services/PaperTrading/Experiments/RegimeRelativeStrength.php', 'app/Services/PaperTrading/Experiments/ForwardSignalCohorts.php'];

        return array_combine($paths, array_map(fn ($path) => hash_file('sha256', base_path($path)), $paths));
    }
}
