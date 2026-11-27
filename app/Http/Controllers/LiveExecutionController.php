<?php

namespace App\Http\Controllers;

use App\Models\McpConnection;
use App\Models\Monitoring\Run;
use App\Models\Monitoring\Snapshot;
use App\Services\Execution\AccountEligibility;
use App\Services\Execution\AutomaticTrading;
use App\Services\Execution\BrokerOutcomes;
use App\Services\Execution\DecisionHistory;
use App\Services\Execution\ExecutionControls;
use App\Services\Execution\ExecutionJournal;
use App\Services\Execution\LivePolicies;
use App\Services\Monitoring\AccountScope;
use App\Services\Monitoring\Monitor;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Owner actions for the live boundary. None of them enables brokerage writes, starts a dispatcher or sends an order;
 * every service rechecks operator identity, account binding and authorization under its own locks.
 */
class LiveExecutionController extends Controller
{
    public function decision(Request $request, DecisionHistory $history)
    {
        $data = $request->validate(['request_id' => ['required', 'uuid'], 'symbol' => ['required', 'string', 'max:16'],
            'kind' => ['required', 'in:owner_note,retrospective,selling_suspended,selling_resumed'],
            'reason' => ['required', 'string', 'max:6000'], 'entry_intent_id' => ['nullable', 'integer', 'min:1'],
            'confirm_control' => ['required_if:kind,selling_suspended,selling_resumed', 'accepted']]);
        $history->record($this->connection($request), $request->user()->id, $data['request_id'], $data['symbol'], $data['kind'],
            ['reason' => $data['reason'], 'origin' => 'owner_form'], null, isset($data['entry_intent_id']) ? (int) $data['entry_intent_id'] : null);

        return $this->done('Decision recorded. A selling suspension blocks future app submissions for this position; orders already sent to Robinhood may still fill.');
    }

    public function startAutomatic(Request $request, AutomaticTrading $automatic)
    {
        $data = $request->validate(['request_id' => ['required', 'uuid'], 'base_version' => ['required', 'integer', 'min:0'],
            'confirm_automatic' => ['accepted'], 'confirm_exclusive_executor' => ['accepted']]);
        $connection = $this->connection($request);
        try {
            // Off-hours monitoring may be hourly. Refresh expired metadata before taking activation locks;
            // the domain boundary still independently requires a fresh, complete, eligible account afterward.
            if ($connection->status === 'connected' && $connection->account_role === 'agentic_monitoring') {
                $snapshot = Snapshot::where('mcp_connection_id', $connection->id)->where('scope', AccountScope::key($connection))->where('status', 'complete')
                    ->whereIn('run_id', Run::where('mcp_connection_id', $connection->id)->where('auth_generation', $connection->auth_generation)->select('id'))->latest('publication_version')->first();
                if ($snapshot && app(AccountEligibility::class)->reason($connection, $snapshot) === 'account_trading_eligibility_stale') {
                    $refresh = app(Monitor::class)->sync($connection->id, 'activation-refresh:'.$data['request_id'], 'activation_refresh');
                    abort_unless($refresh->status === 'complete', 409, 'Account refresh did not complete. Sync the account and retry enabling; trading remains blocked.');
                }
            }
            $automatic->set($connection, $request->user()->id, $data['request_id'], true, (int) $data['base_version'], true);
        } catch (HttpException $failure) {
            if ($failure->getStatusCode() !== 409 || $request->expectsJson()) {
                throw $failure;
            }
            $message = match ($failure->getMessage()) {
                'account_trading_eligibility_stale' => 'Account eligibility is still stale. Sync the account and retry enabling.',
                'account_trading_eligibility_unverified' => 'The broker account refresh did not verify trading eligibility. Sync the account and review the broker connection before retrying.',
                'account_not_eligible_for_agentic_trading' => 'The broker account is not currently eligible for agentic trading.',
                'broker_approval_setting_differs' => 'The broker approval setting does not match your saved live policy. Review both settings.',
                default => 'Activation checks did not pass. Refresh the Control Center and review the account, policy and recovery status before retrying.',
            };

            return redirect()->route('mcp.dashboard', ['page' => 'control'])->withErrors(['automatic_trading' => $message.' Automatic trading was not re-enabled.']);
        }

        return $this->done('Automatic trading enabled under your current live policy. The next scheduled cycle may submit real orders.');
    }

    public function stopAutomatic(Request $request, AutomaticTrading $automatic)
    {
        $data = $request->validate(['request_id' => ['required', 'uuid']]);
        $automatic->set($this->connection($request), $request->user()->id, $data['request_id'], false, 0);

        return $this->done('All new order submissions stopped. Orders already being submitted or accepted by Robinhood may still fill; review them in Robinhood.');
    }

    public function pauseBuys(Request $request, ExecutionControls $controls)
    {
        $data = $request->validate(['request_id' => ['required', 'uuid'], 'paused' => ['required', 'boolean']]);
        $controls->pauseBuys($this->connection($request), $request->user()->id, $data['request_id'], $request->boolean('paused'));

        return $this->done($request->boolean('paused') ? 'New buys paused. Automatic exits remain available while trading is enabled.' : 'New buys resumed under the current live policy.');
    }

    public function policy(Request $request, LivePolicies $policies)
    {
        $data = $request->validate(['base_version' => ['required', 'integer', 'min:0'], 'request_id' => ['required', 'uuid'],
            'live' => ['required', 'array'], 'confirm_live_policy' => ['accepted']]);
        $input = array_intersect_key($data['live'], array_flip(LivePolicies::FIELDS));
        $input['allow_fractional'] = $request->boolean('live.allow_fractional');
        // A required choice, not a checkbox: the owner states which Robinhood approval mode they expect.
        abort_unless(in_array($data['live']['require_broker_approval'] ?? null, ['0', '1'], true), 422, 'Choose the expected broker approval mode.');
        $input['require_broker_approval'] = $data['live']['require_broker_approval'] === '1';
        $policies->apply($this->connection($request), $request->user()->id, (int) $data['base_version'], $data['request_id'], $input + $data['live']);

        return $this->done('Live policy version applied. Brokerage writes remain '.(config('mcp.brokerage_writes_enabled') ? 'enabled by configuration' : 'disabled').'; staged intents with the previous fingerprint can no longer be claimed.');
    }

    public function controls(Request $request, ExecutionControls $controls)
    {
        $data = $request->validate(['request_id' => ['required', 'uuid'], 'reason' => ['required', 'string', 'max:200'],
            'buy_paused' => ['required', 'boolean'], 'emergency_disabled' => ['required', 'boolean']]);
        $controls->set($this->connection($request), $request->user()->id, $data['request_id'], $request->boolean('buy_paused'), $request->boolean('emergency_disabled'), $data['reason']);

        return $this->done('Live controls recorded. Emergency disable denies every claim and withdraws a claimed order before it is sent.');
    }

    public function link(Request $request, ExecutionJournal $journal, int $intent)
    {
        $data = $request->validate(['request_id' => ['required', 'uuid'], 'external_order_id' => ['required', 'integer', 'min:1'],
            'note' => ['required', 'string', 'max:500'], 'confirm_link' => ['accepted']]);
        $journal->link($this->connection($request), $request->user()->id, $intent, (int) $data['external_order_id'], $data['request_id'], $data['note']);

        return $this->done('Intent linked to the broker order. Current verified order history is reconciled immediately; otherwise monitoring must confirm its outcome before new orders can proceed.');
    }

    public function absent(Request $request, ExecutionJournal $journal, int $intent)
    {
        $request->validate(['confirm_absent' => ['accepted']]);
        $journal->absent($this->connection($request), $request->user()->id, $intent);

        return $this->done('No broker order recorded for this intent. Nothing was retried; a new order needs a new signal.');
    }

    public function review(Request $request, BrokerOutcomes $outcomes)
    {
        $data = $request->validate(['incident_key' => ['required', 'in:'.BrokerOutcomes::MISMATCH.','.BrokerOutcomes::MISSING], 'confirm_reconciliation' => ['accepted']]);
        $outcomes->review($this->connection($request), $request->user()->id, $data['incident_key']);

        return $this->done('Reconciliation incident reviewed. It reopens and blocks again if the next order-history read still contradicts the journal.');
    }

    private function done(string $message)
    {
        return redirect()->route('mcp.dashboard', ['page' => 'control'])->with('monitor_status', $message);
    }

    private function connection(Request $request): McpConnection
    {
        $data = $request->validate(['account_scope' => ['required', 'string', 'size:64', 'regex:/^[a-f0-9]+$/D']]);
        $connection = McpConnection::where('user_id', $request->user()->id)->whereNotNull('bound_account_id')->firstOrFail();
        abort_unless(hash_equals(AccountScope::key($connection), $data['account_scope']), 409, 'Account binding changed. Reload the control center.');

        return $connection;
    }
}
