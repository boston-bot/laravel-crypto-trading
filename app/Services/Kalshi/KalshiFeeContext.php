<?php

declare(strict_types=1);

namespace App\Services\Kalshi;

use App\Models\Kalshi\KalshiConnection;
use App\Models\Kalshi\KalshiSyncResult;
use App\Models\User;
use App\Services\PredictionMarkets\KalshiFeeChangeStudy;
use App\Services\PredictionMarkets\KalshiLocalDocumentBinding;
use App\Services\PredictionMarkets\ResearchReadJournal;
use App\Services\PredictionMarkets\StoredKalshiCostStudy;
use App\Support\Mcp\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/** Encrypted, prepared research context. Never an applied fee policy or execution permission. */
final class KalshiFeeContext
{
    public const VERSION = 'kalshi_direct_owner_fee_context_v1';

    public function prepare(User $actor, int $connectionId, string $requestId, int $base, int $decisionId,
        int $observationRunId, string $bindingRequest, int $changeId, bool $dryRun = false): array
    {
        app(ResearchReadJournal::class)->authorize($actor);
        foreach (['account_reads_enabled', 'fee_contexts_enabled'] as $key) {
            if (! is_bool(config('kalshi.'.$key))) {
                throw new RuntimeException('Invalid fee-context gate.');
            }
        }
        if (config('kalshi.fee_contexts_enabled') !== true || config('kalshi.account_reads_enabled') !== true) {
            return ['status' => 'disabled'];
        }
        if (! Str::isUuid($requestId) || ! Str::isUuid($bindingRequest) || $base < 0 || min($connectionId, $decisionId, $observationRunId, $changeId) < 1) {
            throw new RuntimeException('Explicit fee-context identities required.');
        }
        $requestId = strtolower($requestId);
        $bindingRequest = strtolower($bindingRequest);

        return DB::transaction(function () use ($actor, $connectionId, $requestId, $base, $decisionId, $observationRunId, $bindingRequest, $changeId, $dryRun): array {
            app(ResearchReadJournal::class)->authorize($actor);
            $c = KalshiConnection::whereKey($connectionId)->where('user_id', $actor->id)->lockForUpdate()->sole();
            if ($c->state !== 'bound' || $c->environment !== 'production') {
                throw new RuntimeException('Bound production connection required.');
            }
            $inputs = ['contract_version' => self::VERSION, 'connection_id' => $connectionId, 'actor_id' => $actor->id,
                'base' => $base, 'decision_id' => $decisionId, 'observation_run_id' => $observationRunId,
                'binding_request' => $bindingRequest, 'fee_change_result_id' => $changeId];
            $fingerprint = hash('sha256', json_encode($inputs, JSON_THROW_ON_ERROR));
            if ($prior = DB::table('kalshi_fee_contexts')->where('request_id', $requestId)->first()) {
                if ($prior->connection_id !== $connectionId || $prior->actor_id !== $actor->id || ! hash_equals($prior->fingerprint, $fingerprint)) {
                    throw new RuntimeException('Fee-context request changed or unavailable.');
                }

                return $this->decode($prior);
            }
            $version = (int) DB::table('kalshi_fee_contexts')->where('connection_id', $connectionId)->max('version');
            if ($version !== $base) {
                throw new RuntimeException('Fee-context base version changed.');
            }
            $decision = DB::table('kalshi_decision_records')->where('id', $decisionId)->where('connection_id', $connectionId)->where('actor_id', $actor->id)->sole();
            $owner = json_decode(Crypt::decryptString($decision->payload), true, 32, JSON_THROW_ON_ERROR);
            if (! hash_equals($decision->fingerprint, hash('sha256', json_encode([$connectionId, $actor->id, $owner], JSON_THROW_ON_ERROR)))
                || ($owner['kind'] ?? null) !== 'owner_note' || ($owner['owner_choice'] ?? null) !== 'Directly on Kalshi'
                || ($owner['execution_outcome'] ?? null) !== 'no_order_submitted' || CarbonImmutable::parse($decision->recorded_at)->isFuture()) {
                throw new RuntimeException('Explicit owned direct-account confirmation required.');
            }
            $latest = DB::table('kalshi_sync_runs')->where('connection_id', $connectionId)->orderByDesc('id')->first();
            $observation = KalshiSyncResult::where('run_id', $observationRunId)->where('status', 'complete')->first();
            if (! $latest || $latest->id !== $observationRunId || ! $observation) {
                throw new RuntimeException('Latest complete native observation required.');
            }
            $snapshot = $observation->payload;
            if (! hash_equals($observation->fingerprint, hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR)))
                || ! in_array($snapshot['contract_version'] ?? null, ['kalshi-primary-event0-read-v1', 'kalshi-primary-event0-read-v2'], true)
                || ($snapshot['environment'] ?? null) !== 'production' || ($snapshot['subaccount'] ?? null) !== '0'
                || ($snapshot['exchange_index'] ?? null) !== '0' || ($snapshot['pages_complete'] ?? null) !== true
                || ! is_array($snapshot['pages']['fills'] ?? null) || $snapshot['pages']['fills'] === []) {
                throw new RuntimeException('Native observation scope or integrity mismatch.');
            }
            $this->fresh($snapshot['completed_at']);
            $this->fresh($observation->recorded_at->toISOString());
            $binding = app(KalshiLocalDocumentBinding::class)->show($actor, $bindingRequest);
            $bound = $this->publicResult($actor, 'q.request_id', $bindingRequest);
            $changes = $this->publicResult($actor, 'r.id', $changeId);
            $changePayload = json_decode($changes->payload, true, 32, JSON_THROW_ON_ERROR);
            if (($binding['status'] ?? null) !== 'completed' || ($changePayload['version'] ?? null) !== KalshiFeeChangeStudy::VERSION
                || ($changePayload['status'] ?? null) !== 'completed' || $changePayload['cost_study_id'] !== $binding['cost_study_id']
                || $changePayload['cost_study_fingerprint'] !== $binding['cost_study_fingerprint']) {
                throw new RuntimeException('Fee changes must bind the same owned cost study.');
            }
            $this->fresh($changePayload['available_at']);
            $this->fresh($changes->created_at);
            $study = app(StoredKalshiCostStudy::class)->load($actor, $binding['cost_study_id']);
            $ticker = $study['payload']['provenance']['market']['payload']['market']['ticker'];
            $fills = $snapshot['history']['fills'] ?? $snapshot['data']['fills'];
            $settlements = $snapshot['data']['settlements'];
            if (! is_array($fills) || ! array_is_list($fills) || count($fills) > 2000 || ! is_array($settlements)
                || ! array_is_list($settlements) || count($settlements) > 1000) {
                throw new RuntimeException('Unbounded fee observations.');
            }
            $matches = array_values(array_filter($fills, fn ($fill) => ($fill['ticker'] ?? null) === $ticker));
            $total = Decimal::from('0');
            foreach ($matches as $fill) {
                if (! is_string($fill['fee_cost'] ?? null) || ! preg_match('/^-?\d{1,18}(?:\.\d{1,18})?$/D', $fill['fee_cost'])) {
                    throw new RuntimeException('Observed fee is unknown.');
                }
                $total = $total->plus(Decimal::from($fill['fee_cost']));
            }
            $payload = ['contract_version' => self::VERSION, 'status' => 'prepared_only', 'inputs' => $inputs,
                'request_id' => $requestId, 'public_binding_result_id' => $bound->id,
                'connection_scope_fingerprint' => $c->scope, 'membership_basis' => 'owner_confirmed_direct',
                'balance_precision_assumption' => '0.0001', 'rounding_basis' => 'reviewed_direct_member_documentation_and_owner_confirmation',
                'canonical_broker_identity_verified' => false, 'broker_membership_verified' => false,
                'direct_account_read_access_observed' => true, 'observation_fingerprint' => $observation->fingerprint,
                'observation_completed_at' => $snapshot['completed_at'], 'document_binding_fingerprint' => $bound->fingerprint,
                'fee_change_fingerprint' => $changes->fingerprint, 'fee_changes_available_at' => $changePayload['available_at'],
                'document_fee_profile_matches' => $binding['fee_profile_matches_conditional_model'],
                'current_fee_metadata_matches_study' => $changePayload['current_metadata_matches_study'],
                'reported_changes_in_window' => $changePayload['reported_changes_in_window'], 'ticker' => $ticker,
                'matching_fill_count' => count($matches), 'observed_fill_fee_cost_total' => $matches === [] ? null : (string) $total,
                'matching_settlement_count' => count(array_filter($settlements, fn ($row) => ($row['ticker'] ?? null) === $ticker)),
                'model_replay_status' => $matches === [] ? 'no_matching_fills' : 'retained_liquidity_and_accumulator_state_insufficient',
                'coverage' => 'stored_primary_event0_observations_with_archive_handoff_and_settlement_gaps',
                'fee_applicability_verified' => false, 'settlement_semantics_verified' => false,
                'eligible_for_paper' => false, 'execution_authorized' => false,
                'reasons' => ['OWNER_CONFIRMATION_NOT_BROKER_ENTITLEMENT', 'OBSERVED_FEES_DO_NOT_PROVE_FUTURE_RATES',
                    'NO_FEE_MODEL_REPLAY_PROOF', 'CONTRACT_AND_RULEBOOK_VERSION_APPLICABILITY_UNCONFIRMED',
                    'PUBLIC_BINDING_IS_HISTORICAL_RESEARCH_NOT_CURRENT_CONTRACT_APPROVAL', 'NO_POLICY_OR_EXECUTION_EFFECT']];
            app(ResearchReadJournal::class)->authorize($actor);
            if (config('kalshi.fee_contexts_enabled') !== true || config('kalshi.account_reads_enabled') !== true) {
                throw new RuntimeException('Fee-context gates changed.');
            }
            // Evidence is local and immutable; no external request or ambiguous broker outcome to replay.
            if ($dryRun) {
                return ['id' => null, 'version' => $version + 1, 'status' => 'dry_run', 'payload' => $payload];
            }
            $id = DB::table('kalshi_fee_contexts')->insertGetId(['connection_id' => $connectionId, 'actor_id' => $actor->id,
                'decision_id' => $decisionId, 'observation_run_id' => $observationRunId, 'binding_result_id' => $bound->id,
                'fee_change_result_id' => $changeId, 'version' => $version + 1, 'request_id' => $requestId, 'fingerprint' => $fingerprint,
                'payload' => Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR)), 'recorded_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.u')]);

            return $this->decode(DB::table('kalshi_fee_contexts')->where('id', $id)->sole());
        });
    }

    public function show(User $actor, int $connectionId, string $requestId): array
    {
        app(ResearchReadJournal::class)->authorize($actor);
        if (! Str::isUuid($requestId)) {
            throw new RuntimeException('Explicit request required.');
        }
        KalshiConnection::whereKey($connectionId)->where('user_id', $actor->id)->sole();
        $row = DB::table('kalshi_fee_contexts')->where('connection_id', $connectionId)->where('actor_id', $actor->id)
            ->where('request_id', strtolower($requestId))->sole();

        return $this->decode($row);
    }

    private function publicResult(User $actor, string $key, int|string $id): object
    {
        $row = DB::table('pm_data_results as r')->join('pm_data_requests as q', 'q.id', '=', 'r.request_id')
            ->where('q.user_id', $actor->id)->where($key, $id)->where('r.status', 'completed')
            ->select('r.*', 'q.fingerprint as request_fingerprint', 'q.inputs as request_inputs')->sole();
        $payload = json_decode($row->payload, true, 32, JSON_THROW_ON_ERROR);
        if (! hash_equals($row->fingerprint, hash('sha256', $row->payload))
            || ! hash_equals($row->request_fingerprint, hash('sha256', $row->request_inputs))
            || ($payload['input_fingerprint'] ?? null) !== $row->request_fingerprint) {
            throw new RuntimeException('Research integrity mismatch.');
        }

        return $row;
    }

    private function fresh(string $time): void
    {
        $age = CarbonImmutable::parse($time)->diffInSeconds(CarbonImmutable::now('UTC'), false);
        if ($age < 0 || $age > 300) {
            throw new RuntimeException('Current fee evidence required.');
        }
    }

    private function decode(object $row): array
    {
        $payload = json_decode(Crypt::decryptString($row->payload), true, 32, JSON_THROW_ON_ERROR);
        if (($payload['contract_version'] ?? null) !== self::VERSION || ($payload['status'] ?? null) !== 'prepared_only'
            || $payload['request_id'] !== $row->request_id || $payload['public_binding_result_id'] !== $row->binding_result_id
            || ! hash_equals($row->fingerprint, hash('sha256', json_encode($payload['inputs'], JSON_THROW_ON_ERROR)))
            || $payload['inputs']['connection_id'] !== $row->connection_id || $payload['inputs']['actor_id'] !== $row->actor_id
            || $payload['inputs']['decision_id'] !== $row->decision_id || $payload['inputs']['observation_run_id'] !== $row->observation_run_id
            || $payload['inputs']['fee_change_result_id'] !== $row->fee_change_result_id || $payload['inputs']['base'] + 1 !== $row->version) {
            throw new RuntimeException('Fee-context integrity mismatch.');
        }

        return ['id' => $row->id, 'version' => $row->version, 'status' => 'prepared_only', 'recorded_at' => $row->recorded_at, 'payload' => $payload];
    }
}
