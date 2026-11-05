<?php

namespace App\Services\Execution;

use App\Models\Execution\DecisionRecord;
use App\Models\Execution\ExecutionFill;
use App\Models\Execution\OrderIntent;
use App\Models\McpConnection;
use App\Models\PaperTrading\StrategySignal;
use App\Models\User;
use App\Services\Monitoring\AccountScope;
use App\Support\Mcp\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Ramsey\Uuid\Uuid;

/** Append-only evidence. Only explicit position controls affect submission; notes never grant trading permission. */
final class DecisionHistory
{
    /** Current app-attributed position episode, independent of live quote/connection freshness. */
    public function episode(McpConnection $c, string $symbol): ?int
    {
        $fills = ExecutionFill::whereIn('intent_id', OrderIntent::where('mcp_connection_id', $c->id)
            ->whereIn('execution_account_id', DB::table('mcp_execution_accounts')->where('scope', AccountScope::key($c))->select('id'))->select('id'))
            ->where('symbol', $symbol)->orderBy('executed_at')->orderBy('id')->get();
        $net = Decimal::from('0');
        $entries = [];
        foreach ($fills as $f) {
            if ($f->side === 'BUY') {
                if ($net->compareTo(Decimal::from('0')) === 0) {
                    $entries = [];
                }
                $entries[$f->intent_id] = true;
                $net = $net->plus(Decimal::from((string) $f->quantity));
            } else {
                $net = $net->minus(Decimal::from((string) $f->quantity));
            }
            abort_if($net->compareTo(Decimal::from('0')) < 0, 409, 'Position history needs reconciliation.');
        }

        return $net->compareTo(Decimal::from('0')) > 0 && count($entries) === 1 ? (int) array_key_first($entries) : null;
    }

    public function sellingHeld(McpConnection $c, string $symbol): ?DecisionRecord
    {
        $entry = $this->episode($c, $symbol);
        if ($entry === null) {
            return null;
        }
        $record = DecisionRecord::where('mcp_connection_id', $c->id)->where('scope', AccountScope::key($c))->where('symbol', $symbol)
            ->where('entry_intent_id', $entry)->whereIn('kind', ['selling_suspended', 'selling_resumed'])->latest('id')->first();

        return $record?->kind === 'selling_suspended' ? $record : null;
    }

    public function record(McpConnection $connection, int $actor, string $request, string $symbol, string $kind, array $payload,
        ?CarbonImmutable $occurred = null, ?int $entry = null, ?int $signalId = null): DecisionRecord
    {
        Validator::make(compact('request', 'symbol', 'kind', 'payload'), [
            'request' => ['required', 'uuid'], 'symbol' => ['required', 'regex:/^[A-Z][A-Z0-9.\-]{0,15}$/D'],
            'kind' => ['required', 'in:owner_note,selling_suspended,selling_resumed,submission_blocked,retrospective'],
            'payload.reason' => ['required', 'string', 'max:6000'],
        ])->validate();
        abort_if($occurred?->isFuture(), 422, 'Occurrence time cannot be in the future.');

        return DB::transaction(function () use ($connection, $actor, $request, $symbol, $kind, $payload, $occurred, $entry, $signalId) {
            $c = McpConnection::whereKey($connection->id)->lockForUpdate()->firstOrFail();
            abort_unless($c->user_id === $actor && User::whereKey($actor)->whereIn('email', config('mcp.operator_emails'))->exists(), 403);
            abort_unless($c->bound_account_id && AccountScope::key($c) === AccountScope::key($connection), 409, 'Account binding changed.');
            $scope = AccountScope::key($c);
            DB::table('mcp_execution_accounts')->insertOrIgnore(['scope' => $scope]);
            DB::table('mcp_execution_accounts')->where('scope', $scope)->lockForUpdate()->firstOrFail();
            $fingerprint = hash('sha256', json_encode([$c->id, $scope, $actor, $symbol, $kind, $payload, $occurred?->toISOString(), $entry, $signalId], JSON_THROW_ON_ERROR));
            if ($prior = DecisionRecord::where('request_id', $request)->first()) {
                abort_unless(hash_equals($prior->fingerprint, $fingerprint), 409, 'Request already used for another decision.');

                return $prior;
            }
            if ($signalId !== null) {
                abort_unless(StrategySignal::whereKey($signalId)->where('mcp_connection_id', $c->id)->where('symbol', $symbol)
                    ->whereIn('cycle_id', DB::table('mcp_strategy_cycles')->where('scope', $scope)->select('id'))->exists(), 422, 'Signal is outside this account.');
            }
            if ($entry !== null) {
                abort_unless(OrderIntent::whereKey($entry)->where('mcp_connection_id', $c->id)
                    ->whereIn('execution_account_id', DB::table('mcp_execution_accounts')->where('scope', $scope)->select('id'))->exists(), 422, 'Entry is outside this account.');
            }
            if (in_array($kind, ['selling_suspended', 'selling_resumed'], true)) {
                abort_unless($entry !== null && $this->episode($c, $symbol) === $entry, 409, 'Position changed. Reload and review the current holding.');
                // Suspension remains available offline. Resuming needs the current connected authorization.
                abort_if($kind === 'selling_resumed' && ($c->status !== 'connected' || $c->account_role !== 'agentic_monitoring' ||
                    $c->auth_generation !== $connection->auth_generation), 409, 'Account authorization changed.');
            }

            return DecisionRecord::create(['mcp_connection_id' => $c->id, 'scope' => $scope, 'actor_id' => $actor, 'request_id' => $request,
                'fingerprint' => $fingerprint, 'symbol' => $symbol, 'kind' => $kind, 'entry_intent_id' => $entry, 'signal_id' => $signalId,
                'payload' => $payload, 'occurred_at' => $occurred, 'recorded_at' => now()]);
        });
    }

    public function blocked(McpConnection $c, StrategySignal $signal, string $reason): DecisionRecord
    {
        return $this->record($c, $c->user_id, Uuid::uuid5(Uuid::NAMESPACE_URL, 'submission-blocked:'.$signal->id.':'.$reason)->toString(), $signal->symbol,
            'submission_blocked', ['reason' => $reason, 'origin' => 'automatic_cycle', 'action' => $signal->side,
                'signal_reason' => $signal->reason, 'input_fingerprint' => $signal->input_fingerprint], null, null, $signal->id);
    }
}
