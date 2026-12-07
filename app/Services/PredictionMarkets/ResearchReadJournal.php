<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** Shared immutable public-research read claims; no account, strategy or order authority. */
final class ResearchReadJournal
{
    public function authorize(User $actor, bool $lock = false): void
    {
        $query = User::whereKey($actor->id);
        Gate::forUser(($lock ? $query->lockForUpdate() : $query)->firstOrFail())->authorize('operate-finances');
    }

    public function enabled(): bool
    {
        return config('prediction_markets.enabled') === true && config('prediction_markets.market_observations_enabled') === true;
    }

    public function review(User $actor, string $requestId, string $version): array
    {
        $this->authorize($actor);
        if (! Str::isUuid($requestId)) {
            throw new RuntimeException('Explicit research request required.');
        }
        $request = DB::table('pm_data_requests')->where('user_id', $actor->id)->where('request_id', strtolower($requestId))->sole();
        $inputs = json_decode($request->inputs, true, 32, JSON_THROW_ON_ERROR);
        if (($inputs['version'] ?? null) !== $version || ! hash_equals($request->fingerprint, hash('sha256', $request->inputs))) {
            throw new RuntimeException('Research request integrity mismatch.');
        }
        $result = DB::table('pm_data_results')->where('request_id', $request->id)->first();
        if (! $result) {
            return ['status' => 'pending_or_interrupted'];
        }
        $payload = json_decode($result->payload, true, 32, JSON_THROW_ON_ERROR);
        if (($payload['version'] ?? null) !== $version || ! hash_equals($result->fingerprint, hash('sha256', $result->payload))) {
            throw new RuntimeException('Research result integrity mismatch.');
        }

        return $payload;
    }

    public function claim(User $actor, string $requestId, array $inputs): array
    {
        if (! Str::isUuid($requestId)) {
            throw new RuntimeException('Invalid research request.');
        }
        $requestId = strtolower($requestId);
        $encoded = json_encode($inputs, JSON_THROW_ON_ERROR);
        $fingerprint = hash('sha256', $encoded);

        return DB::transaction(function () use ($actor, $requestId, $fingerprint, $encoded): array {
            $this->authorize($actor, true);
            if (! $this->enabled()) {
                throw new RuntimeException('Research reads disabled.');
            }
            if ($prior = DB::table('pm_data_requests')->where('user_id', $actor->id)->where('request_id', $requestId)->first()) {
                if (! hash_equals($prior->fingerprint, $fingerprint)) {
                    throw new RuntimeException('Research request changed.');
                }
                $result = DB::table('pm_data_results')->where('request_id', $prior->id)->first();

                return ['id' => $prior->id, 'created' => false, 'result' => $result
                    ? json_decode($result->payload, true, 32, JSON_THROW_ON_ERROR)
                    : ['status' => 'pending_or_interrupted', 'request_id' => $requestId,
                        'eligible_for_paper' => false, 'execution_authorized' => false]];
            }
            $id = DB::table('pm_data_requests')->insertGetId(['user_id' => $actor->id, 'request_id' => $requestId,
                'fingerprint' => $fingerprint, 'inputs' => $encoded, 'created_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.u')]);

            return ['id' => $id, 'created' => true, 'result' => null];
        });
    }

    public function publish(User $actor, int $request, array $payload, string $rejectionReason): array
    {
        return DB::transaction(function () use ($actor, $request, $payload, $rejectionReason): array {
            $record = DB::table('pm_data_requests')->where('user_id', $actor->id)->where('id', $request)->sole();
            if ($payload['status'] === 'completed') {
                try {
                    $this->authorize($actor, true);
                    if (! $this->enabled()) {
                        throw new RuntimeException('Research gate changed.');
                    }
                } catch (Throwable) {
                    $payload = ['status' => 'rejected', 'request_id' => $record->request_id,
                        'version' => $payload['version'], 'input_fingerprint' => $record->fingerprint,
                        'reason' => $rejectionReason, 'eligible_for_paper' => false, 'execution_authorized' => false];
                }
            }
            DB::table('pm_data_results')->insert(['request_id' => $request, 'status' => $payload['status'],
                'fingerprint' => hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR)),
                'payload' => json_encode($payload, JSON_THROW_ON_ERROR), 'created_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.u')]);

            return $payload;
        });
    }
}
