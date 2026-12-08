<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class ResearchEvidence
{
    public function collect(User $actor, bool $fixture, bool $dryRun = false): array
    {
        Gate::forUser($actor)->authorize('operate-finances');
        app(PredictionConfiguration::class)->validate();
        if (! config('prediction_markets.enabled')) {
            return ['status' => 'disabled'];
        }
        $read = $fixture ? [
            'payload' => json_decode(file_get_contents(resource_path('fixtures/prediction-markets/cpi-evidence.json')), true, 32, JSON_THROW_ON_ERROR),
            'retrieved_at' => CarbonImmutable::now('UTC')->format('Y-m-d\TH:i:s.u\Z'),
            'source_uri' => 'synthetic://bls-cpi-current-vintage',
        ] : app(PublicResearchHttp::class)->get('bls_cpi');
        $payload = app(CpiEvidence::class)->normalize($read['payload'], CarbonImmutable::parse($read['retrieved_at']), $fixture);
        $hash = $read['raw_hash'] ?? hash('sha256', json_encode($read['payload'], JSON_THROW_ON_ERROR));
        $fingerprint = hash('sha256', json_encode([$fixture, $hash, $payload], JSON_THROW_ON_ERROR));
        $row = ['user_id' => $actor->id, 'provider' => $fixture ? 'synthetic_cpi_v1' : 'bls_cpi_current_v1',
            'source_hash' => $hash, 'fingerprint' => $fingerprint, 'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
            'source_uri' => $read['source_uri'], 'published_at' => null, 'available_at' => CarbonImmutable::parse($read['retrieved_at'])->utc()->format('Y-m-d H:i:s.u'), 'retrieved_at' => CarbonImmutable::parse($read['retrieved_at'])->utc()->format('Y-m-d H:i:s.u')];
        if (! $dryRun) {
            DB::table('pm_evidence')->insertOrIgnore($row);
        }

        return ['status' => $dryRun ? 'dry_run' : 'completed', 'synthetic' => $fixture, 'observations' => count($payload['values']),
            'missing_periods' => $payload['missing_periods'], 'fingerprint' => $fingerprint];
    }
}
