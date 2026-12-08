<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Owned immutable research evidence; never an execution authorization. */
final class StoredKalshiCostStudy
{
    public function load(User $actor, int $id): array
    {
        $row = DB::table('pm_data_results as r')->join('pm_data_requests as q', 'q.id', '=', 'r.request_id')
            ->where('q.user_id', $actor->id)->where('r.id', $id)->where('r.status', 'completed')
            ->select('r.*', 'q.inputs as study_inputs', 'q.fingerprint as study_input_fingerprint')->first();
        if (! $row || ! hash_equals($row->fingerprint, hash('sha256', $row->payload)) || CarbonImmutable::parse($row->created_at)->isFuture()) {
            throw new RuntimeException('Owned available cost study required.');
        }
        $payload = json_decode($row->payload, true, 32, JSON_THROW_ON_ERROR);
        $inputs = json_decode($row->study_inputs, true, 32, JSON_THROW_ON_ERROR);
        if (($payload['version'] ?? null) !== KalshiCostStudy::VERSION || ($payload['status'] ?? null) !== 'completed'
            || ($inputs['version'] ?? null) !== KalshiCostStudy::VERSION
            || ! hash_equals($row->study_input_fingerprint, hash('sha256', $row->study_inputs))
            || ($payload['input_fingerprint'] ?? null) !== $row->study_input_fingerprint
            || ($payload['snapshot_id'] ?? null) !== ($inputs['snapshot_id'] ?? null)
            || ($payload['observation_id'] ?? null) !== ($inputs['observation_id'] ?? null)) {
            throw new RuntimeException('Cost study required.');
        }

        return ['fingerprint' => $row->fingerprint, 'created_at' => $row->created_at, 'payload' => $payload, 'inputs' => $inputs];
    }
}
