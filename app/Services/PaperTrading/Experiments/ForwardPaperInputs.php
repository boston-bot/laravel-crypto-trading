<?php

declare(strict_types=1);

namespace App\Services\PaperTrading\Experiments;

use App\Models\McpConnection;
use App\Models\Monitoring\MarketSession;
use App\Models\PaperTrading\ForwardPaperTrial;
use App\Services\Broker\Agentic\TrustedHttp;
use App\Services\Monitoring\MarketCalendar;
use App\Services\PaperTrading\BookQuoteMatcher;
use App\Services\PaperTrading\CorporateActionCoverage;
use App\Services\PaperTrading\EarningsCalendar;
use App\Services\PaperTrading\InstrumentEligibility;
use App\Services\PaperTrading\PaperMarketInputs;
use App\Services\PaperTrading\PaperMarketReferences;
use App\Services\PaperTrading\ProfileCalculator;
use App\Services\PaperTrading\RuleEligibility;
use App\Services\PaperTrading\StoredStrategyQuote;
use App\Services\PaperTrading\StrategyParameters;
use App\Services\PaperTrading\StrategySignals;
use App\Services\PaperTrading\StrategyWatchlists;
use App\Services\PaperTrading\SymbolProfiles;
use Carbon\CarbonImmutable;

/** Fresh, stored, point-in-time evidence. No provider requests or original/live portfolio position borrowing. */
final class ForwardPaperInputs
{
    public function frame(McpConnection $c, ForwardPaperTrial $trial, array $books, ?string $selected, CarbonImmutable $at): array
    {
        $membership = app(StrategyWatchlists::class)->nominations($c, $at);
        $session = app(MarketCalendar::class)->at($at);
        $parameters = $trial->definition['parameters']['values'];
        $s = $trial->definition['policy']['payload'];
        $previous = MarketSession::where('exchange', 'XNYS')->where('session_date', '<', $session['date'])->whereIn('status', ['regular', 'early_close'])
            ->where('retrieved_at', '<=', $at)->where('retrieved_at', '>=', $at->subDays(7))->latest('session_date')->first();
        $symbols = $selected === null ? [] : [$selected];
        foreach ($books as $b) {
            $symbols = [...$symbols, ...array_keys($b['positions']), ...array_keys($b['pending'])];
            foreach ($b['actions'] as $action) {
                if (! $action['paid']) {
                    $symbols[] = $action['symbol'];
                }
            }
        }
        $frame = ['at' => $at->toISOString(), 'session' => $session, 'selected' => $selected === null ? [] : [$selected],
            'nominees' => $membership['fresh'] ? StrategyWatchlists::symbols(array_filter($membership['revision']->payload['members'], fn ($m) => $m['skip_reason'] === null), 'nominate') : [],
            'membership_fresh' => $membership['fresh'], 'entry_pause_reason' => $membership['entry_pause_reason'],
            'watchlist_revision_id' => $membership['revision']?->id, 'symbols' => [], 'gap' => false];
        foreach (array_unique($symbols) as $symbol) {
            $input = app(PaperMarketInputs::class)->latest($c, $symbol, $at);
            $profile = app(SymbolProfiles::class)->latest($c, $symbol, $at);
            $history = app(PaperMarketReferences::class)->verifiedHistory($c, $symbol, $at);
            $benchmark = app(PaperMarketReferences::class)->verifiedHistory($c, $parameters['benchmark_symbol'], $at);
            $valid = $profile && $profile->status === 'complete' && $profile->profile_version === ProfileCalculator::VERSION &&
                $profile->parameters_version === StrategyParameters::VERSION && ($profile->payload['evidence']['parameters_hash'] ?? null) === StrategyParameters::current()['hash'] &&
                $history['read'] && $benchmark['read'] && $profile->history_read_id === $history['read_id'] && $profile->benchmark_read_id === $benchmark['read_id'] &&
                $profile->session_date->toDateString() === $previous?->session_date &&
                ($benchmark['read']->payload['facts']['last_session'] ?? null) === $previous?->session_date;
            $entryEarnings = config('robinhood_mcp.earnings_enabled') ? app(EarningsCalendar::class)->status($c, $symbol, $at, $parameters['earnings_blackout_sessions']) : ['status' => 'unavailable'];
            $exitEarnings = config('robinhood_mcp.earnings_enabled') ? app(EarningsCalendar::class)->status($c, $symbol, $at, 2) : ['status' => 'unavailable'];
            $payload = $input?->payload ?? [];
            $coverage = app(CorporateActionCoverage::class)->inspect($payload, $at, $s['quote_max_age_seconds']);
            $actions = $payload['corporate_action_reads']['alpaca'] ?? [];
            $complete = $input && $input->recorded_at->lte($at) && $input->retrieved_at->lte($at) &&
                ($actions['start'] ?? '9999') <= $trial->started_at->setTimezone('America/New_York')->toDateString() &&
                ($actions['end'] ?? '') >= $session['date'] && isset($actions['retrieved_at']) && CarbonImmutable::parse($actions['retrieved_at'])->lte($input->retrieved_at) &&
                in_array($coverage['status'], ['process_window_complete_no_events_returned', 'process_window_complete_events_require_review'], true);
            $q = StoredStrategyQuote::read($input, $c, $at, $s['quote_max_age_seconds']);
            $marketObserved = false;
            $quote = null;
            if ($q !== null && $complete) {
                $match = app(BookQuoteMatcher::class)->match($payload, $at, $s['quote_max_age_seconds']);
                $marketObserved = $match['status'] === 'matched';
                $class = app(InstrumentEligibility::class)->inspect($input, $at, $s['quote_max_age_seconds'], false);
                $trade = $payload['execution_reads']['tradability'] ?? [];
                $book = $payload['execution_reads']['price_book'] ?? [];
                $tradeAt = isset($trade['retrieved_at']) ? CarbonImmutable::parse($trade['retrieved_at']) : null;
                if ($match['status'] === 'matched' && $class['eligible'] === true && ($trade['complete'] ?? false) === true &&
                    ($trade['provider'] ?? null) === TrustedHttp::RESOURCE && ($trade['contract_fingerprint'] ?? null) === config('robinhood_mcp.operations.tradability.fingerprint') &&
                    ($trade['fields']['symbol'] ?? null) === $symbol && ($trade['fields']['broker_tradeable'] ?? null) === true &&
                    $tradeAt && $tradeAt->lte($input->retrieved_at) && $tradeAt->lte($at) && $tradeAt->gte($at->subSeconds($s['quote_max_age_seconds'])) &&
                    isset($book['retrieved_at'], $book['source_as_of']) && CarbonImmutable::parse($book['retrieved_at'])->lte($input->retrieved_at) &&
                    ($session['status'] !== 'after_close' || (CarbonImmutable::parse($book['source_as_of'])->lte(CarbonImmutable::parse($session['closes_at'])) &&
                        CarbonImmutable::parse($q['bid_as_of'])->lte(CarbonImmutable::parse($session['closes_at'])) && CarbonImmutable::parse($q['ask_as_of'])->lte(CarbonImmutable::parse($session['closes_at']))))) {
                    $quote = $q + ['bid_size' => $match['bid_size'], 'ask_size' => $match['ask_size'],
                        'source_at' => CarbonImmutable::parse($q['bid_as_of'])->min(CarbonImmutable::parse($q['ask_as_of']))->min(CarbonImmutable::parse($book['source_as_of']))->toISOString(),
                        'fractional' => ($trade['fields']['fractional_tradability'] ?? null) === 'tradable',
                        'liquidity_key' => hash('sha256', $symbol.':'.CarbonImmutable::parse($book['source_as_of'])->toISOString())];
                }
            }
            $eligibility = app(RuleEligibility::class)->inspect($c, $symbol, $at);
            // This trial owns its action ledger. Preserve every other shared eligibility check.
            if ($complete && isset($eligibility['checks']['corporate_actions'])) {
                $eligibility['checks']['corporate_actions'] = ['status' => 'pass', 'reason' => 'forward_book_actions_checked_separately'];
                $statuses = array_column($eligibility['checks'], 'status');
                $eligibility['status'] = in_array('ineligible', $statuses, true) ? 'ineligible' : (in_array('unavailable', $statuses, true) ? 'unavailable' : 'eligible');
            }
            $p = $valid ? $profile->payload : null;
            if ($p !== null) {
                $p['earnings'] = $entryEarnings;
                $p['entry_blockers'] = array_values(array_diff($p['entry_blockers'], ['earnings_blackout', 'earnings_date_unknown']));
            }
            $entryDates = [];
            foreach ($books as $book) {
                if (isset($book['positions'][$symbol])) {
                    $entryDates[] = $book['positions'][$symbol]['entry_date'];
                }
            }
            $since = $entryDates === [] ? ($p['session_date'] ?? $session['date']) : min($entryDates);
            $closes = $valid ? array_map(fn ($bar) => [$bar[0], $bar[4]], array_values(array_filter($history['read']->payload['bars'], fn ($bar) => $bar[0] >= $since))) : [];
            $frame['symbols'][$symbol] = ['quote' => $quote, 'market_observed' => $marketObserved, 'profile' => $p, 'eligibility' => $eligibility, 'entry_earnings' => $entryEarnings,
                'exit_earnings' => $exitEarnings, 'actions_complete' => (bool) $complete, 'actions' => $complete ? $actions['events'] : [],
                'action_start' => $actions['start'] ?? null, 'action_end' => $actions['end'] ?? null,
                'sessions_held' => null, 'cooldown_sessions' => null, 'completed_closes' => $closes,
                'history_first_session' => $history['read']?->payload['facts']['first_session'] ?? null,
                'source_ids' => ['input' => $input?->id, 'profile' => $profile?->id, 'history' => $history['read_id'], 'benchmark' => $benchmark['read_id']]];
        }
        foreach ($books as $b) {
            if ($b['last_at'] !== null) {
                // Calendar-aware: weekends do not become imaginary missing trading sessions.
                $last = CarbonImmutable::parse($b['last_at']);
                if ($last->lt($at->subDays(7))) {
                    $frame['gap'] = true; // Calendar coverage over a long offline interval is unknown, never a clean session.
                }
                $sessions = MarketSession::where('exchange', 'XNYS')->where('opens_at', '<', $at)->where('closes_at', '>', $last)
                    ->where('retrieved_at', '<=', $at)->where('retrieved_at', '>=', $at->subDays(7))->get();
                foreach ($sessions as $observed) {
                    if ($at->min($observed->closes_at)->diffInSeconds($last->max($observed->opens_at)) > 360) {
                        $frame['gap'] = true;
                    }
                }
            }
        }

        return $frame;
    }

    public function forBook(array $frame, array $book): array
    {
        foreach ($frame['symbols'] as $symbol => &$data) {
            if (isset($book['positions'][$symbol])) {
                $date = $book['positions'][$symbol]['entry_date'];
                $data['sessions_held'] = $data['profile'] !== null && $data['history_first_session'] !== null && $data['history_first_session'] <= $date
                    ? count(array_filter($data['completed_closes'], fn ($bar) => $bar[0] >= $date)) : null;
            }
            if (isset($book['exited'][$symbol])) {
                $data['cooldown_sessions'] = app(StrategySignals::class)->sessionsSince($book['exited'][$symbol], CarbonImmutable::parse($frame['at']));
            }
        }
        unset($data);

        return $frame;
    }
}
