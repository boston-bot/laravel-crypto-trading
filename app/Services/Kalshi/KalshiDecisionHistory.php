<?php

namespace App\Services\Kalshi;

use App\Models\Kalshi\KalshiConnection;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/** Encrypted owner evidence only. A note cannot alter policy, permissions, mode or execution. */
final class KalshiDecisionHistory
{
    public function record(User $actor, int $id, string $request, array $payload): int
    {
        Validator::make(['request' => $request, 'payload' => $payload], [
            'request' => ['required', 'uuid'],
            'payload' => ['required', 'array:kind,recommendation,owner_choice,reason,source_at,occurred_at,provenance,original_signal_ids,execution_outcome'],
            'payload.kind' => ['required', 'in:owner_note,retrospective'],
            'payload.recommendation' => ['present', 'nullable', 'string', 'max:6000'],
            'payload.owner_choice' => ['required', 'string', 'max:6000'],
            'payload.reason' => ['required', 'string', 'max:6000'],
            'payload.source_at' => ['present', 'nullable', 'date'],
            'payload.occurred_at' => ['present', 'nullable', 'date'],
            'payload.provenance' => ['required', 'string', 'max:2000'],
            'payload.original_signal_ids' => ['present', 'array', 'max:0'],
            'payload.execution_outcome' => ['required', 'in:no_order_submitted,unknown'],
        ])->validate();
        foreach (['source_at', 'occurred_at'] as $key) {
            abort_if(isset($payload[$key]) && CarbonImmutable::parse($payload[$key])->isFuture(), 422);
        }

        // No Kalshi strategy signal/intent exists yet. Do not attach Robinhood IDs or invent execution evidence.
        return DB::transaction(function () use ($actor, $id, $request, $payload) {
            Gate::forUser(User::findOrFail($actor->id))->authorize('operate-finances');
            KalshiConnection::whereKey($id)->where('user_id', $actor->id)->lockForUpdate()->firstOrFail();
            $fingerprint = hash('sha256', json_encode([$id, $actor->id, $payload], JSON_THROW_ON_ERROR));
            if ($prior = DB::table('kalshi_decision_records')->where('request_id', $request)->first()) {
                abort_unless(hash_equals($prior->fingerprint, $fingerprint), 409, 'Decision request changed.');

                return $prior->id;
            }

            return DB::table('kalshi_decision_records')->insertGetId(['connection_id' => $id, 'actor_id' => $actor->id,
                'request_id' => $request, 'fingerprint' => $fingerprint, 'payload' => Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR)),
                'occurred_at' => isset($payload['occurred_at']) ? CarbonImmutable::parse($payload['occurred_at'])->utc() : null, 'recorded_at' => now()]);
        });
    }
}
