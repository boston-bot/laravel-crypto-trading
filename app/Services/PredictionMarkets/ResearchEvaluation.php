<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

use App\Models\User;
use App\Support\Mcp\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use RuntimeException;

final class ResearchEvaluation
{
    public function evaluate(User $actor, int $snapshotId, CarbonImmutable $asOf, bool $dryRun = false): array
    {
        Gate::forUser($actor)->authorize('operate-finances');
        app(PredictionConfiguration::class)->validate();
        if (! config('prediction_markets.enabled')) {
            return ['status' => 'disabled'];
        }
        $asOf = $asOf->utc();
        $now = CarbonImmutable::now('UTC');
        if ($asOf->greaterThan($now)) {
            throw new RuntimeException('Future research cutoff refused.');
        }
        $record = DB::table('pm_snapshots as s')->join('pm_markets as m', 'm.id', '=', 's.market_id')
            ->where('m.user_id', $actor->id)->where('s.id', $snapshotId)->where('s.retrieved_at', '<=', $asOf->utc()->format('Y-m-d H:i:s.u'))
            ->select('s.*', 'm.provider')->first();
        if (! $record) {
            throw new RuntimeException('Snapshot unavailable to operator at cutoff.');
        }
        $synthetic = $record->provider === 'synthetic_fixture_v1';
        $evidence = DB::table('pm_evidence')->where('user_id', $actor->id)
            ->where('provider', $synthetic ? 'synthetic_cpi_v1' : 'bls_cpi_current_v1')
            ->where('available_at', '<=', $asOf->utc()->format('Y-m-d H:i:s.u'))->where('retrieved_at', '<=', $asOf->utc()->format('Y-m-d H:i:s.u'))->orderByDesc('available_at')->orderByDesc('id')->first();
        $snapshot = MarketSnapshot::from(json_decode($record->payload, true, 32, JSON_THROW_ON_ERROR), CarbonImmutable::parse($record->retrieved_at));
        $forecast = $evidence ? app(CpiBaseline::class)->forecast($snapshot->payload['rules'], json_decode($evidence->payload, true, 32, JSON_THROW_ON_ERROR), $asOf)
            : ['model_version' => CpiBaseline::VERSION, 'status' => 'abstain', 'p_yes' => null, 'reasons' => ['EVIDENCE_UNAVAILABLE_AS_OF']];
        if ($snapshot->closeAt->lessThanOrEqualTo($asOf) || $snapshot->payload['normalized_status'] !== 'open') {
            $forecast = ['model_version' => CpiBaseline::VERSION, 'status' => 'abstain', 'p_yes' => null, 'reasons' => ['MARKET_CLOSED_OR_UNAVAILABLE']];
        }
        $evaluations = [];
        foreach (['yes', 'no'] as $side) {
            $bid = $snapshot->payload['quote'][$side.'_bid'] ?? null;
            $ask = $snapshot->payload['quote'][$side.'_ask'] ?? null;
            $benchmark = $bid !== null && $ask !== null ? (string) Decimal::from($bid)->plus(Decimal::from($ask))->dividedBy(Decimal::from('2'), 18) : null;
            $evaluations[$side] = [
                'decision' => 'research_only', 'eligible_for_paper' => false, 'expected_value' => null,
                'cost_assumptions' => null, 'reasons' => array_values(array_unique(array_merge($snapshot->reasons($asOf, $record->provider), $forecast['reasons']))),
                'market_midpoint_benchmark' => $benchmark, 'benchmark_label' => 'unverified_time_midpoint_not_executable_probability',
                'model_probability' => ($forecast['p_yes'] ?? null) === null ? null : ($side === 'yes' ? $forecast['p_yes'] : (string) Decimal::from('1')->minus(Decimal::from($forecast['p_yes']))),
                'ev_unavailable_reason' => 'FEES_AND_EXECUTION_SEMANTICS_UNVERIFIED',
            ];
        }
        $fingerprint = hash('sha256', json_encode([$record->source_hash, $record->rules_hash, $evidence?->fingerprint, $asOf->format('Y-m-d\TH:i:s.u\Z'), $forecast, $evaluations], JSON_THROW_ON_ERROR));
        if (! $dryRun) {
            DB::transaction(function () use ($actor, $snapshotId, $evidence, $forecast, $asOf, $now, $fingerprint, $evaluations): void {
                DB::table('pm_forecasts')->insertOrIgnore([
                    'user_id' => $actor->id, 'snapshot_id' => $snapshotId, 'evidence_id' => $evidence?->id,
                    'model_version' => CpiBaseline::VERSION, 'fingerprint' => $fingerprint, 'payload' => json_encode($forecast, JSON_THROW_ON_ERROR),
                    'as_of' => $asOf->utc()->format('Y-m-d H:i:s.u'), 'created_at' => $now->format('Y-m-d H:i:s.u'),
                ]);
                $id = DB::table('pm_forecasts')->where('user_id', $actor->id)->where('fingerprint', $fingerprint)->value('id');
                foreach ($evaluations as $side => $evaluation) {
                    DB::table('pm_evaluations')->insertOrIgnore(['forecast_id' => $id, 'side' => $side, 'payload' => json_encode($evaluation, JSON_THROW_ON_ERROR), 'created_at' => $now->format('Y-m-d H:i:s.u')]);
                }
            });
        }

        return ['status' => $dryRun ? 'dry_run' : 'completed', 'forecast' => $forecast, 'evaluations' => $evaluations, 'fingerprint' => $fingerprint];
    }
}
