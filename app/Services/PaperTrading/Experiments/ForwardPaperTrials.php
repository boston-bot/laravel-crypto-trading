<?php

declare(strict_types=1);

namespace App\Services\PaperTrading\Experiments;

use App\Models\McpConnection;
use App\Models\PaperTrading\ForwardPaperReview as Review;
use App\Models\PaperTrading\ForwardPaperState as Book;
use App\Models\PaperTrading\ForwardPaperStep as Step;
use App\Models\PaperTrading\ForwardPaperTrial as Trial;
use App\Models\PaperTrading\MarketInput;
use App\Models\User;
use App\Services\Execution\LivePolicies;
use App\Services\Monitoring\AccountScope;
use App\Services\Monitoring\MarketCalendar;
use App\Services\PaperTrading\PaperMarketInputs;
use App\Services\PaperTrading\RuleEligibilityPolicies;
use App\Services\PaperTrading\SignalParameters;
use App\Services\PaperTrading\StrategyWatchlists;
use App\Services\PaperTrading\TradingCosts;
use App\Support\Mcp\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Ramsey\Uuid\Uuid;

/** Explicit prospective registration; atomic paired checkpoints. All external trading gateways are absent. */
final class ForwardPaperTrials
{
    private static ?array $processSources = null;

    public function __construct(private ForwardPaperBook $engine, private ForwardPaperInputs $inputs)
    {
        self::$processSources ??= $this->sources();
    }

    public function start(McpConnection $c, int $actor, string $request): Trial
    {
        Validator::make(['request' => $request], ['request' => ['required', 'uuid']])->validate();
        abort_unless(config('strategy_experiments.forward_paper_enabled'), 409, 'Forward paper trials are disabled.');

        return DB::transaction(function () use ($c, $actor, $request) {
            $c = $this->authorize($c, $actor, true);
            abort_unless($c->status === 'connected' && $c->account_role === 'agentic_monitoring', 409, 'A connected agentic account is required.');
            if ($prior = Trial::where('request_id', $request)->first()) {
                abort_unless($prior->mcp_connection_id === $c->id && $prior->scope === AccountScope::key($c), 409);

                return $prior;
            }
            abort_if(Trial::where('mcp_connection_id', $c->id)->where('scope', AccountScope::key($c))->exists(), 409, 'A trial already exists; do not reset its forward sample.');
            $s = LivePolicies::current(AccountScope::key($c));
            $eligibility = RuleEligibilityPolicies::selected($c);
            $watchlists = app(StrategyWatchlists::class)->setting($c);
            abort_unless($s && $eligibility && $watchlists && $s->payload['order_type'] === 'market', 409, 'Apply a market-order live policy, eligibility and dedicated watchlists first.');
            abort_unless($this->sources() === self::$processSources, 409, 'Restart research workers after source changes.');
            $definition = ['protocol' => 'REGIME-RS-001', 'book_version' => ForwardPaperBook::VERSION, 'parameters' => SignalParameters::current(),
                'policy' => ['id' => $s->id, 'version' => $s->version, 'payload' => $s->payload, 'fingerprint' => $s->fingerprint],
                'eligibility_policy_id' => $eligibility->id, 'watchlist_setting_id' => $watchlists->id, 'auth_generation' => $c->auth_generation,
                'source_hashes' => $this->sources(), 'initial_holdings' => 'cash_only_no_live_carry_in', 'execution' => 'independent_forward_paper_only',
                'closing_valuation' => 'last_verified_regular_minute_observation',
                'first_review' => ['adequately_observed_sessions' => 60, 'closed_trades_per_book' => 30, 'sufficient_weak_market_evidence_required' => true],
                'broker_executable' => false];
            $trial = Trial::create(['mcp_connection_id' => $c->id, 'scope' => AccountScope::key($c), 'actor_id' => $actor, 'request_id' => $request,
                'definition' => $definition, 'fingerprint' => ExperimentDefinition::hash($definition), 'started_at' => now()]);
            foreach (['baseline', 'candidate'] as $variant) {
                $state = ForwardPaperBook::initial($s->payload['sleeve_capital']);
                Book::create(['trial_id' => $trial->id, 'variant' => $variant, 'version' => 1, 'state' => $state, 'fingerprint' => ExperimentDefinition::hash($state)]);
            }

            return $trial;
        });
    }

    public function tick(McpConnection $c, int $actor, ?int $inputId = null): array
    {
        if (! config('strategy_experiments.forward_paper_enabled')) {
            return ['disabled' => true];
        }

        return DB::transaction(function () use ($c, $actor, $inputId) {
            $c = $this->authorize($c, $actor, true);
            $trial = Trial::where('mcp_connection_id', $c->id)->where('scope', AccountScope::key($c))->first();
            if (! $trial) {
                return ['unregistered' => true];
            }
            abort_unless($this->reason($c, $trial) === null, 409, 'Forward paper trial versions changed; review before continuing.');
            $at = CarbonImmutable::now();
            $selected = null;
            if ($inputId !== null) {
                $input = MarketInput::whereKey($inputId)->where('mcp_connection_id', $c->id)->where('scope', $trial->scope)
                    ->where('origin', 'broker_read')->where('recorded_at', '>=', $trial->started_at)->where('recorded_at', '<=', $at)->first();
                if (! $input || ($input->payload['auth_generation'] ?? null) !== $c->auth_generation) {
                    return ['ignored' => 'input_outside_trial'];
                }
                $selected = $input->symbol;
            }
            $key = $inputId === null ? 'clock:'.intdiv($at->getTimestamp(), 60) : 'input:'.$inputId;
            if ($prior = Step::where('trial_id', $trial->id)->where('event_key', $key)->first()) {
                return ['step_id' => $prior->id, 'duplicate' => true];
            }
            $rows = Book::where('trial_id', $trial->id)->orderBy('variant')->lockForUpdate()->get()->keyBy('variant');
            $states = $rows->map(fn ($row) => $row->state)->all();
            foreach ($rows as $row) {
                abort_unless(hash_equals($row->fingerprint, ExperimentDefinition::hash($row->state)), 409, 'Paper checkpoint fingerprint changed.');
            }
            $frame = $this->inputs->frame($c, $trial, $states, $selected, $at);
            if (! in_array($frame['session']['status'], ['regular', 'after_close'], true)) {
                return ['session' => $frame['session']['status']];
            }
            if ($inputId === null && $frame['session']['status'] === 'regular' && $at->gte(CarbonImmutable::parse($frame['session']['opens_at'])->addMinute()) &&
                $at->lt(CarbonImmutable::parse($frame['session']['closes_at'])->subMinute())) {
                return ['session' => 'awaiting_market_observation'];
            }
            if ($inputId === null && $frame['session']['status'] === 'after_close' && $rows->every(fn ($row) => ($row->state['session']['date'] ?? null) === $frame['session']['date'] && ($row->state['session']['closed'] ?? false))) {
                return ['session' => 'already_closed'];
            }
            $payload = ['mode' => 'forward_paper_only', 'frame' => $frame, 'books' => [], 'broker_executable' => false, 'continuation_review_id' => $this->reviewFor($trial)?->id];
            foreach (['baseline', 'candidate'] as $variant) {
                $row = $rows[$variant];
                $bookFrame = $this->inputs->forBook($frame, $row->state);
                $result = $this->engine->advance($row->state, $bookFrame, $trial->definition['parameters']['values'], $trial->definition['policy']['payload'], $variant === 'candidate');
                $delta = array_filter($result['state'], fn ($value, $key) => ! array_key_exists($key, $row->state) || $row->state[$key] !== $value, ARRAY_FILTER_USE_BOTH);
                $after = ExperimentDefinition::hash($result['state']);
                $payload['books'][$variant] = ['version' => $row->version + 1, 'before_hash' => $row->fingerprint, 'after_hash' => $after,
                    'position_calendar_context' => array_map(fn ($d) => array_intersect_key($d, array_flip(['sessions_held', 'cooldown_sessions'])), $bookFrame['symbols']),
                    'delta' => $delta, 'events' => $result['events'], 'reasons' => $result['reasons']];
                $row->fill(['version' => $row->version + 1, 'state' => $result['state'], 'fingerprint' => $after])->save();
            }
            $step = Step::create(['trial_id' => $trial->id, 'event_key' => $key, 'payload' => $payload,
                'fingerprint' => ExperimentDefinition::hash([$trial->fingerprint, $payload]), 'cutoff' => $at, 'recorded_at' => now()]);

            return ['trial_id' => $trial->id, 'step_id' => $step->id];
        });
    }

    public function report(McpConnection $c, int $actor): array
    {
        $c = $this->authorize($c, $actor);
        $trial = Trial::where('mcp_connection_id', $c->id)->where('scope', AccountScope::key($c))->sole();
        $books = [];
        foreach (Book::where('trial_id', $trial->id)->get() as $row) {
            $b = $row->state;
            $receivable = Decimal::from('0');
            foreach ($b['actions'] as $action) {
                if (! $action['paid']) {
                    $receivable = $receivable->plus(Decimal::from($action['amount']));
                }
            }
            $books[$row->variant] = ['cash' => $b['cash'], 'equity_at_last_observation' => $b['last_equity'], 'equity_as_of' => $b['last_at'],
                'checkpoint_verified' => hash_equals($row->fingerprint, ExperimentDefinition::hash($b)),
                'positions' => $b['positions'], 'pending_orders' => $b['pending'], 'realized_net' => $b['realized_net'], 'income' => $b['income'],
                'fees' => $b['fees'], 'closed_trades' => $b['closed_trades'], 'observed_drawdown_pct' => $b['drawdown_pct'], 'gaps' => $b['gaps'],
                'weak_market_closed_trades' => $b['weak_market_closed_trades'], 'accounting_blocked' => $b['accounting_blocked'],
                'marked_samples' => $b['marked_samples'], 'missing_samples' => $b['missing_samples'],
                'orders' => $b['seq'], 'fills' => $b['fills_count'], 'dividend_receivable' => (string) $receivable,
                'open_episode_marked_pnl' => $b['last_equity'] === null ? null : (string) Decimal::from($b['last_equity'])->minus(Decimal::from($trial->definition['policy']['payload']['sleeve_capital']))
                    ->minus(Decimal::from($b['realized_net']))->minus(Decimal::from($b['income']))->minus($receivable),
                'total_return_pct' => $b['last_equity'] === null ? null : (string) Decimal::from($b['last_equity'])->minus(Decimal::from($trial->definition['policy']['payload']['sleeve_capital']))
                    ->multipliedBy(Decimal::from('100'))->dividedBy(Decimal::from($trial->definition['policy']['payload']['sleeve_capital']), 8),
                'action_blocks' => $b['action_blocks'], 'session' => $b['session'], 'version' => $row->version];
        }
        $coverage = ['baseline' => [], 'candidate' => []];
        $version = min($books['baseline']['version'], $books['candidate']['version']);
        $lastStep = $version <= 1 ? null : Step::where('trial_id', $trial->id)->orderBy('id')->skip($version - 2)->value('id');
        Step::where('trial_id', $trial->id)->where('id', '<=', $lastStep ?? 0)->orderBy('id')->chunkById(200, function ($steps) use (&$coverage, $trial) {
            foreach ($steps as $step) {
                foreach ($step->payload['books'] as $variant => $result) {
                    foreach ($result['events'] as $event) {
                        if ($event['kind'] === 'session_closed') {
                            $date = $event['session']['date'];
                            $coverage[$variant][$date] = ForwardPaperCoverage::session($event, $trial->definition['parameters']['values']);
                        }
                    }
                }
            }
        });

        $adequate = array_values(array_intersect(array_keys(array_filter($coverage['baseline'], fn ($s) => $s['adequate'])), array_keys(array_filter($coverage['candidate'], fn ($s) => $s['adequate']))));
        $minimum = count($adequate) >= 60 && min($books['baseline']['closed_trades'], $books['candidate']['closed_trades']) >= 30;
        $same = $books['baseline']['equity_as_of'] === $books['candidate']['equity_as_of'] && $books['baseline']['version'] === $books['candidate']['version'] &&
            $books['baseline']['checkpoint_verified'] && $books['candidate']['checkpoint_verified'];
        $delta = fn ($a, $b) => ! $same || $a === null || $b === null ? null : (string) Decimal::from($a)->minus(Decimal::from($b));

        return ['trial_id' => $trial->id, 'started_at' => $trial->started_at->toISOString(), 'policy_version' => $trial->definition['policy']['version'],
            'protocol' => $trial->definition['protocol'], 'enabled' => config('strategy_experiments.forward_paper_enabled'),
            'blocked_reason' => ! $books['baseline']['checkpoint_verified'] || ! $books['candidate']['checkpoint_verified'] ? 'checkpoint_integrity_review_required' : $this->reason($c, $trial),
            'continuation_review_id' => $this->reviewFor($trial)?->id,
            'books' => $books, 'closed_sessions' => $coverage, 'paired_adequate_sessions' => $adequate,
            'comparison' => ['same_observation' => $same, 'return_difference_percentage_points' => $delta($books['candidate']['total_return_pct'], $books['baseline']['total_return_pct']),
                'observed_drawdown_difference_percentage_points' => $delta($books['candidate']['observed_drawdown_pct'], $books['baseline']['observed_drawdown_pct']),
                'interpretation' => 'descriptive_only_no_automatic_winner_or_live_application'],
            'assessment' => $minimum ? 'minimum_sample_reached_manual_weak_market_and_data_quality_review_required' : 'forward_observation_in_progress_no_edge_claim',
            'review_thresholds' => $trial->definition['first_review'], 'broker_executable' => false,
            'limitations' => ['simulated_bid_ask_slippage_not_actual_broker_fills', 'only_current_observations_no_outage_reconstruction',
                'missing_quotes_make_equity_unknown', 'dividends_gross_no_tax_model', 'unsupported_or_revised_actions_freeze_affected_levels',
                'quote_liquidity_is_a_displayed_snapshot_not_queue_priority', 'no_automatic_live_parameter_application']];
    }

    public static function holdings(McpConnection $c): array
    {
        if (! config('strategy_experiments.forward_paper_enabled')) {
            return [];
        }
        $trial = Trial::where('mcp_connection_id', $c->id)->where('scope', AccountScope::key($c))->first();
        $symbols = [];
        foreach ($trial ? Book::where('trial_id', $trial->id)->get() : [] as $row) {
            $b = $row->state;
            $symbols = [...$symbols, ...array_keys($b['positions']), ...array_keys($b['pending'])];
            foreach ($b['actions'] as $action) {
                if (! $action['paid']) {
                    $symbols[] = $action['symbol'];
                }
            }
        }

        return array_values(array_unique($symbols));
    }

    /** Read-only snapshot replay: verifies journal hashes, both economic ledgers and the shared engine results. */
    public function verify(McpConnection $c, int $actor): array
    {
        $outer = DB::transactionLevel();

        return DB::transaction(function () use ($c, $actor, $outer) {
            if ($outer === 0 && DB::connection()->getDriverName() === 'pgsql') {
                DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');
            }
            $c = $this->authorize($c, $actor);
            $trial = Trial::where('mcp_connection_id', $c->id)->where('scope', AccountScope::key($c))->sole();
            abort_unless(ExperimentDefinition::hash($trial->definition) === $trial->fingerprint && $this->compatibleSources($trial),
                409, 'Use the frozen research source for verification.');

            return $this->verifyBooks($trial);
        });
    }

    private function verifyBooks(Trial $trial): array
    {
        $states = array_fill_keys(['baseline', 'candidate'], ForwardPaperBook::initial($trial->definition['policy']['payload']['sleeve_capital']));
        $count = 0;
        Step::where('trial_id', $trial->id)->orderBy('id')->chunkById(200, function ($steps) use (&$states, &$count, $trial) {
            foreach ($steps as $step) {
                $payload = $step->payload;
                if (ExperimentDefinition::hash([$trial->fingerprint, $payload]) !== $step->fingerprint) {
                    throw new \LogicException('Forward paper journal fingerprint changed.');
                }
                foreach (['baseline', 'candidate'] as $variant) {
                    $record = $payload['books'][$variant];
                    if ($record['before_hash'] !== ExperimentDefinition::hash($states[$variant]) || $record['version'] !== $count + 2) {
                        throw new \LogicException('Forward paper journal chain changed.');
                    }
                    $frame = $payload['frame'];
                    foreach ($record['position_calendar_context'] as $symbol => $context) {
                        $frame['symbols'][$symbol] = array_replace($frame['symbols'][$symbol], $context);
                    }
                    $result = $this->engine->advance($states[$variant], $frame, $trial->definition['parameters']['values'], $trial->definition['policy']['payload'], $variant === 'candidate');
                    if (ExperimentDefinition::hash($result['state']) !== $record['after_hash'] || ExperimentDefinition::hash($result['events']) !== ExperimentDefinition::hash($record['events']) ||
                        ExperimentDefinition::hash($result['reasons']) !== ExperimentDefinition::hash($record['reasons'])) {
                        throw new \LogicException('Forward paper deterministic replay failed.');
                    }
                    $states[$variant] = $result['state'];
                }
                $count++;
            }
        });
        foreach (Book::where('trial_id', $trial->id)->get() as $book) {
            if ($book->version !== $count + 1 || ExperimentDefinition::hash($states[$book->variant]) !== $book->fingerprint || $book->fingerprint !== ExperimentDefinition::hash($book->state)) {
                throw new \LogicException('Forward paper checkpoint differs from journal.');
            }
        }

        return ['trial_id' => $trial->id, 'verified_steps' => $count, 'status' => 'passed', 'broker_executable' => false];
    }

    /** Explicit metadata/policy continuation; immutable original hypothesis, cash, trades and engine stay fixed. */
    public function reviewContinuation(McpConnection $c, int $actor, string $request): Review
    {
        Validator::make(['request' => $request], ['request' => ['required', 'uuid']])->validate();

        return DB::transaction(function () use ($c, $actor, $request) {
            $c = $this->authorize($c, $actor, true);
            $trial = Trial::where('mcp_connection_id', $c->id)->where('scope', AccountScope::key($c))->sole();
            if ($prior = Review::where('request_id', $request)->first()) {
                abort_unless($prior->trial_id === $trial->id && $prior->actor_id === $actor, 409);

                return $prior;
            }
            $d = $trial->definition;
            $policy = LivePolicies::current($trial->scope);
            abort_unless($c->status === 'connected' && $c->auth_generation === $d['auth_generation'] && $policy &&
                ExperimentDefinition::hash($d) === $trial->fingerprint && $this->sources() === self::$processSources &&
                self::reviewableSources($d['source_hashes'], $this->sources()) &&
                ExperimentDefinition::hash(array_diff_key($policy->payload, ['market_entry_mode' => true])) === ExperimentDefinition::hash(array_diff_key($d['policy']['payload'], ['market_entry_mode' => true])) &&
                RuleEligibilityPolicies::selected($c)?->id === $d['eligibility_policy_id'] && app(StrategyWatchlists::class)->setting($c)?->id === $d['watchlist_setting_id'],
                409, 'Continuation requires unchanged book/input/rule sources and frozen risk, eligibility and watchlists.');
            $verification = $this->verifyBooks($trial);
            $payload = ['protocol' => 'unchanged_forward_books_live_entry_policy_continuation_v1', 'original_definition' => $trial->fingerprint,
                'source_hashes' => $this->sources(), 'current_live_policy_id' => $policy->id, 'current_live_policy_fingerprint' => $policy->fingerprint,
                'frozen_book_policy_id' => $d['policy']['id'], 'verification' => $verification,
                'reason' => 'Explicit continuation after live entry-policy integration. Original baseline/candidate, risk/cost snapshot, balances, sample and history remain unchanged.'];

            return Review::create(['trial_id' => $trial->id, 'actor_id' => $actor, 'revision' => (Review::where('trial_id', $trial->id)->max('revision') ?? 0) + 1,
                'request_id' => $request, 'payload' => $payload, 'fingerprint' => ExperimentDefinition::hash([$trial->fingerprint, $payload]), 'reviewed_at' => now()]);
        });
    }

    public static function reviewableSources(array $original, array $current): bool
    {
        if (array_diff_key($original, $current) !== []) {
            return false;
        }
        $allowed = ['app/Services/Execution/LivePolicies.php', 'app/Services/PaperTrading/StrategySignals.php',
            'app/Services/PaperTrading/Experiments/ForwardPaperTrials.php', 'app/Models/PaperTrading/ForwardPaperReview.php'];
        // December 4 review permits only the captured quote-contract pin update, never arbitrary broker config.
        // Prices, units, source times, batch bounds and the paper engine remain unchanged; replay is still required.
        if (($original['config/robinhood_mcp.php'] ?? null) === '174a8c6bd945160f9bc4b15d7d81b28afe765617f4b128b7e9eb374c31b23035' &&
            ($current['config/robinhood_mcp.php'] ?? null) === 'a4cd21473fbe80755cbf1aab91970aaaa8f1099c9be101330f8f43f67f17b5c5') {
            $allowed[] = 'config/robinhood_mcp.php';
        }
        $changed = array_unique([...array_keys(array_diff_assoc($original, $current)), ...array_keys(array_diff_assoc($current, $original))]);

        return array_diff($changed, $allowed) === [];
    }

    private function reviewFor(Trial $trial): ?Review
    {
        $review = Review::where('trial_id', $trial->id)->latest('revision')->first();
        abort_if($review && $review->fingerprint !== ExperimentDefinition::hash([$trial->fingerprint, $review->payload]), 409, 'Research review fingerprint changed.');

        return $review;
    }

    private function compatibleSources(Trial $trial): bool
    {
        return $this->sources() === ($this->reviewFor($trial)?->payload['source_hashes'] ?? $trial->definition['source_hashes']) && $this->sources() === self::$processSources;
    }

    /** Bounded opening/terminal-minute holdings marks, through the existing batched read-only collector. */
    public function boundaryReads(McpConnection $c): void
    {
        if (! config('strategy_experiments.forward_paper_enabled')) {
            return;
        }
        $at = CarbonImmutable::now();
        $session = app(MarketCalendar::class)->at($at);
        if ($session['status'] !== 'regular' || ! ($at->lt(CarbonImmutable::parse($session['opens_at'])->addMinute()) || $at->gte(CarbonImmutable::parse($session['closes_at'])->subMinute()))) {
            return;
        }
        $symbols = self::holdings($c);
        if ($symbols === []) {
            return;
        }
        $deadline = hrtime(true) + 40_000_000_000;
        $request = Uuid::uuid5(Uuid::NAMESPACE_URL, 'forward-paper-boundary:'.$c->id.':'.$session['date'].':'.intdiv($at->getTimestamp(), 60))->toString();
        app(PaperMarketInputs::class)->collectMany($c, $c->user_id, $symbols, $request, function () use ($deadline) {
            abort_if(hrtime(true) > $deadline, 409, 'Forward mark collection deadline reached.');
        });
    }

    private function authorize(McpConnection $c, int $actor, bool $lock = false): McpConnection
    {
        $current = McpConnection::whereKey($c->id)->when($lock, fn ($q) => $q->lockForUpdate())->firstOrFail();
        abort_unless($current->user_id === $actor && User::whereKey($actor)->whereIn('email', config('mcp.operator_emails'))->exists(), 403);
        abort_unless($current->bound_account_id && $c->bound_account_id && AccountScope::key($current) === AccountScope::key($c), 409, 'Account binding changed.');

        return $current;
    }

    private function reason(McpConnection $c, Trial $trial): ?string
    {
        $d = $trial->definition;

        return match (true) {
            $c->status !== 'connected' || $c->account_role !== 'agentic_monitoring' || $c->auth_generation !== $d['auth_generation'] => 'authorization_changed',
            ExperimentDefinition::hash($d) !== $trial->fingerprint => 'definition_changed',
            ! $this->compatibleSources($trial) => 'sources_changed_restart_required',
            LivePolicies::current($trial->scope)?->id !== ($this->reviewFor($trial)?->payload['current_live_policy_id'] ?? $d['policy']['id']) => 'live_policy_changed',
            RuleEligibilityPolicies::selected($c)?->id !== $d['eligibility_policy_id'] => 'eligibility_policy_changed',
            app(StrategyWatchlists::class)->setting($c)?->id !== $d['watchlist_setting_id'] => 'watchlist_settings_changed',
            ! TradingCosts::valid($d['policy']['payload']['cost_schedule'], CarbonImmutable::now()) => 'cost_schedule_expired_or_unreviewed',
            default => null,
        };
    }

    private function sources(): array
    {
        $paths = ['composer.lock', 'app/Services/Execution/LivePolicies.php', 'app/Services/Monitoring/MarketCalendar.php',
            'app/Jobs/ProcessForwardPaperInput.php', 'config/robinhood_mcp.php'];
        foreach (['app/Services/PaperTrading', 'app/Models/PaperTrading'] as $directory) {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($directory), \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if ($file->getExtension() === 'php') {
                    $paths[] = substr($file->getPathname(), strlen(base_path()) + 1);
                }
            }
        }
        sort($paths);

        return array_combine($paths, array_map(fn ($path) => hash_file('sha256', base_path($path)), $paths));
    }

    public function health(): array
    {
        if (! config('strategy_experiments.forward_paper_enabled')) {
            return ['status' => 'disabled', 'detail' => []];
        }
        $connections = McpConnection::whereIn('user_id', User::whereIn('email', config('mcp.operator_emails'))->select('id'))->get()->keyBy('id');
        $trials = Trial::whereIn('mcp_connection_id', $connections->keys())->get();
        if ($trials->isEmpty()) {
            return ['status' => 'warning', 'detail' => ['reason' => 'trial_registration_required']];
        }
        foreach ($trials as $trial) {
            $c = $connections[$trial->mcp_connection_id];
            $reason = $this->reason($c, $trial);
            foreach (Book::where('trial_id', $trial->id)->get() as $book) {
                if (ExperimentDefinition::hash($book->state) !== $book->fingerprint || $book->state['accounting_blocked'] !== null || $book->state['action_blocks'] !== []) {
                    $reason = 'book_accounting_or_actions_require_review';
                }
            }
            if ($reason !== null) {
                return ['status' => 'critical', 'detail' => ['trial_id' => $trial->id, 'reason' => $reason]];
            }
            $last = Step::where('trial_id', $trial->id)->latest('id')->first();
            if (app(MarketCalendar::class)->at(CarbonImmutable::now())['status'] === 'regular' && (! $last || $last->cutoff->lt(CarbonImmutable::now()->subMinutes(10)))) {
                return ['status' => 'warning', 'detail' => ['trial_id' => $trial->id, 'reason' => 'forward_observations_not_recent']];
            }
        }

        return ['status' => 'ok', 'detail' => ['trials' => $trials->count(), 'mode' => 'forward_paper_only']];
    }
}
