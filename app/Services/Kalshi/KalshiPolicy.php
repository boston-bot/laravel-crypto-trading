<?php

namespace App\Services\Kalshi;

use App\Models\Kalshi\KalshiConnection;
use App\Models\Kalshi\KalshiSyncResult;
use App\Models\User;
use App\Support\Mcp\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/** Versioned owner proposal only. There is no active/live mode or apply action. */
final class KalshiPolicy
{
    public function prepare(User $actor, int $connection, string $request, int $base, int $decision, array $limits): array
    {
        Validator::make(compact('request', 'limits', 'base', 'decision'), [
            'request' => ['required', 'uuid'], 'base' => ['required', 'integer', 'min:0'], 'decision' => ['required', 'integer', 'min:1'],
            'limits' => ['required', 'array:capital,event_loss_cap,daily_loss_cap,total_loss_cap,fees_included,conditional_bonus_included,new_deposits_auto_increase_limits'],
            'limits.capital' => ['required', 'string', 'regex:/^\d{1,18}(?:\.\d{1,18})?$/D'],
            'limits.event_loss_cap' => ['required', 'string', 'regex:/^\d{1,18}(?:\.\d{1,18})?$/D'],
            'limits.daily_loss_cap' => ['required', 'string', 'regex:/^\d{1,18}(?:\.\d{1,18})?$/D'],
            'limits.total_loss_cap' => ['required', 'string', 'regex:/^\d{1,18}(?:\.\d{1,18})?$/D'],
            'limits.fees_included' => ['required'], 'limits.conditional_bonus_included' => ['present'],
            'limits.new_deposits_auto_increase_limits' => ['present'],
        ])->validate();
        abort_unless(($limits['fees_included'] ?? null) === true && ($limits['conditional_bonus_included'] ?? null) === false
            && ($limits['new_deposits_auto_increase_limits'] ?? null) === false, 422, 'Explicit fee/bonus/funding policy required.');
        $capital = Decimal::from($limits['capital']);
        foreach (['capital', 'event_loss_cap', 'daily_loss_cap', 'total_loss_cap'] as $key) {
            abort_unless(Decimal::from($limits[$key])->compareTo(Decimal::from('0')) > 0 && Decimal::from($limits[$key])->compareTo($capital) <= 0, 422);
        }
        ksort($limits);

        return DB::transaction(function () use ($actor, $connection, $request, $base, $decision, $limits, $capital) {
            Gate::forUser(User::findOrFail($actor->id))->authorize('operate-finances');
            $c = KalshiConnection::whereKey($connection)->where('user_id', $actor->id)->lockForUpdate()->firstOrFail();
            abort_unless($c->state === 'bound', 409);
            abort_unless(DB::table('kalshi_decision_records')->where('id', $decision)->where('connection_id', $connection)->where('actor_id', $actor->id)->exists(), 422);
            $fingerprint = hash('sha256', json_encode([$connection, $actor->id, $base, $decision, $limits], JSON_THROW_ON_ERROR));
            if ($prior = DB::table('kalshi_policy_versions')->where('request_id', $request)->first()) {
                abort_unless(hash_equals($prior->fingerprint, $fingerprint), 409, 'Policy request changed.');

                return $this->decode($prior);
            }
            $version = (int) (DB::table('kalshi_policy_versions')->where('connection_id', $connection)->max('version') ?? 0);
            abort_unless($version === $base, 409, 'Policy base version changed.');
            $run = DB::table('kalshi_sync_runs')->where('connection_id', $connection)->latest('id')->first();
            $result = $run ? KalshiSyncResult::where('run_id', $run->id)->where('status', 'complete')->first() : null;
            abort_unless($result, 409, 'Latest complete observation required.');
            $snapshot = $result->payload;
            $age = CarbonImmutable::parse($snapshot['completed_at'])->diffInSeconds(CarbonImmutable::now('UTC'), false);
            abort_unless($age >= 0 && $age <= 300 && $capital->compareTo(Decimal::from($snapshot['data']['balance']['available_balance'])) <= 0, 409, 'Fresh observed funds required.');
            $payload = ['contract_version' => 'kalshi-owner-policy-proposal-v1', 'status' => 'prepared_only', 'limits' => $limits,
                'currency' => 'USD', 'subaccount' => '0', 'exchange_index' => '0', 'daily_loss_timezone' => 'America/Chicago',
                'unknown_fees_or_loss_state' => 'deny', 'unattributed_activity' => 'deny_new_entries',
                'canonical_identity_verified' => false, 'execution_authorized' => false];
            $id = DB::table('kalshi_policy_versions')->insertGetId(['connection_id' => $connection, 'actor_id' => $actor->id, 'decision_id' => $decision,
                'observation_run_id' => $run->id, 'version' => $version + 1, 'request_id' => $request, 'fingerprint' => $fingerprint,
                'payload' => Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR)), 'recorded_at' => now()]);

            return $this->decode(DB::table('kalshi_policy_versions')->find($id));
        });
    }

    public function latest(User $actor, int $connection): ?array
    {
        Gate::forUser(User::findOrFail($actor->id))->authorize('operate-finances');
        KalshiConnection::whereKey($connection)->where('user_id', $actor->id)->firstOrFail();
        $row = DB::table('kalshi_policy_versions')->where('connection_id', $connection)->orderByDesc('version')->first();

        return $row ? $this->decode($row) : null;
    }

    private function decode(object $row): array
    {
        return ['id' => $row->id, 'version' => $row->version, 'decision_id' => $row->decision_id,
            'observation_run_id' => $row->observation_run_id, 'recorded_at' => $row->recorded_at,
            'payload' => json_decode(Crypt::decryptString($row->payload), true, 32, JSON_THROW_ON_ERROR)];
    }
}
