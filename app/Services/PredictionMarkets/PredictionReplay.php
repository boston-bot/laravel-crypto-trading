<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use RuntimeException;

/** Manual, local, synthetic experiments; registration freezes data and method before any scoring. */
final class PredictionReplay
{
    public function register(User $actor, string $requestId, bool $dryRun = false, bool $calibrationFixture = false): array
    {
        return DB::transaction(function () use ($actor, $requestId, $dryRun, $calibrationFixture): array {
            $this->authorize($actor);
            $this->enabled();
            $requestId = $this->request($requestId);
            if ($prior = DB::table('pm_replay_experiments')->where('user_id', $actor->id)->where('request_id', $requestId)->first()) {
                $manifest = $this->manifest($prior);
                if (($manifest['fixture'] ?? 'baseline') !== ($calibrationFixture ? 'calibration' : 'baseline')) {
                    throw new RuntimeException('Experiment fixture selection changed.');
                }

                return ['status' => 'registered', 'request_id' => $requestId, 'manifest_hash' => $prior->fingerprint];
            }
            $raw = file_get_contents(resource_path('fixtures/prediction-markets/'.($calibrationFixture ? 'cpi-calibration-vintages.json' : 'cpi-vintages.json')));
            $dataset = app(CpiVintageDataset::class)->validate(json_decode($raw, true, 32, JSON_THROW_ON_ERROR));
            if (CpiVintageDataset::time($dataset['score_as_of'])->greaterThan(CarbonImmutable::now('UTC'))) {
                throw new RuntimeException('Future archive cutoff refused.');
            }
            $manifest = ['version' => CpiVintageReplay::VERSION, 'synthetic' => true, 'fixture' => $calibrationFixture ? 'calibration' : 'baseline', 'dataset' => $dataset, 'archive_bytes' => $raw,
                'archive_byte_hash' => hash('sha256', $raw), 'method_hash' => $this->methodHash(),
                'runtime_php' => PHP_VERSION, 'composer_lock_hash' => hash_file('sha256', base_path('composer.lock')),
                'model_version' => CpiBaseline::INITIAL_RELEASE_VERSION, 'parameters' => ['window_months' => 24, 'minimum_samples' => 12,
                    'laplace_successes' => 1, 'laplace_trials' => 2, 'threshold_operator' => '>', 'release_vintage' => 'initial',
                    'benchmark_probability' => '0.5', 'probability_scale' => 18],
                'scoring' => ['version' => ForecastScores::VERSION, 'log_loss_version' => DecimalLogLoss::VERSION, 'log_loss_epsilon' => DecimalLogLoss::EPSILON,
                    'logarithm' => 'natural', 'log_work_scale' => 48, 'log_series_terms' => 64, 'log_accumulation_scale' => 36, 'report_scale' => 18],
                'calibration' => ['version' => HistogramCalibration::VERSION, 'fit_split' => 'calibration', 'apply_splits' => ['validation', 'holdout'],
                    'minimum_events' => HistogramCalibration::MINIMUM_EVENTS, 'minimum_bin_events' => HistogramCalibration::MINIMUM_BIN_EVENTS,
                    'boundaries' => ['0', '0.2', '0.4', '0.6', '0.8', '1'], 'success_pseudocount' => 1, 'trial_pseudocount' => 2],
                'robustness' => ReplayRobustness::specification(),
                'holdout_policy' => 'explicit_after_development_no_parameter_search', 'scope' => 'forecast_scoring_only',
                'eligible_for_paper' => false, 'execution_authorized' => false];
            $encoded = json_encode($manifest, JSON_THROW_ON_ERROR);
            $hash = hash('sha256', $encoded);
            if (! $dryRun) {
                DB::table('pm_replay_experiments')->insert(['user_id' => $actor->id, 'request_id' => $requestId,
                    'fingerprint' => $hash, 'manifest' => $encoded, 'created_at' => $this->now()]);
            }

            return ['status' => $dryRun ? 'dry_run' : 'registered', 'request_id' => $requestId, 'manifest_hash' => $hash];
        });
    }

    public function run(User $actor, string $requestId, string $phase, bool $dryRun = false): array
    {
        return DB::transaction(function () use ($actor, $requestId, $phase, $dryRun): array {
            $this->authorize($actor);
            $this->enabled();
            if (! in_array($phase, ['development', 'holdout'], true)) {
                throw new RuntimeException('Explicit replay phase required.');
            }
            $record = $this->experiment($actor, $requestId);
            $manifest = $this->manifest($record);
            if ($prior = DB::table('pm_replay_results')->where('experiment_id', $record->id)->where('phase', $phase)->first()) {
                return $this->decode($prior->payload, $prior->fingerprint);
            }
            if ($manifest['version'] !== CpiVintageReplay::VERSION || ! hash_equals($manifest['method_hash'], $this->methodHash())) {
                throw new RuntimeException('Replay implementation changed; register a new experiment.');
            }
            $calibration = null;
            if ($phase === 'holdout') {
                $development = DB::table('pm_replay_results')->where('experiment_id', $record->id)->where('phase', 'development')->first();
                if (! $development) {
                    throw new RuntimeException('Persist development before opening holdout.');
                }
                $payload = $this->decode($development->payload, $development->fingerprint);
                if (($payload['version'] ?? null) !== CpiVintageReplay::VERSION || ($payload['phase'] ?? null) !== 'development'
                    || ($payload['manifest_hash'] ?? null) !== $record->fingerprint || ($payload['request_id'] ?? null) !== $record->request_id
                    || ($payload['dataset_hash'] ?? null) !== hash('sha256', json_encode($manifest['dataset'], JSON_THROW_ON_ERROR))
                    || ! is_array($payload['calibration'] ?? null)) {
                    throw new RuntimeException('Frozen development artifact mismatch.');
                }
                $calibration = $payload['calibration'];
            }
            $result = $phase === 'holdout' ? app(CpiVintageReplay::class)->run($manifest['dataset'], $phase, $calibration)
                : app(CpiVintageReplay::class)->run($manifest['dataset'], $phase);
            $result['manifest_hash'] = $record->fingerprint;
            $result['request_id'] = $record->request_id;
            $encoded = json_encode($result, JSON_THROW_ON_ERROR);
            // Recheck gates at publication; the user lock serializes local authorization and concurrent runs.
            $this->authorize($actor);
            $this->enabled();
            if (! $dryRun) {
                DB::table('pm_replay_results')->insert(['experiment_id' => $record->id, 'phase' => $phase,
                    'fingerprint' => hash('sha256', $encoded), 'payload' => $encoded, 'created_at' => $this->now()]);
            }

            return $dryRun ? array_replace($result, ['status' => 'dry_run']) : $result;
        });
    }

    public function robustness(User $actor, string $requestId, bool $dryRun = false): array
    {
        return DB::transaction(function () use ($actor, $requestId, $dryRun): array {
            $this->authorize($actor);
            $this->enabled();
            $record = $this->experiment($actor, $requestId);
            $manifest = $this->manifest($record);
            if ($prior = DB::table('pm_replay_results')->where('experiment_id', $record->id)->where('phase', 'robustness')->first()) {
                return $this->decode($prior->payload, $prior->fingerprint);
            }
            if ($manifest['version'] !== CpiVintageReplay::VERSION || ! hash_equals($manifest['method_hash'], $this->methodHash())
                || ($manifest['robustness'] ?? null) !== ReplayRobustness::specification()) {
                throw new RuntimeException('Robustness methodology changed; register a new experiment.');
            }
            $sources = $references = [];
            foreach (['development', 'holdout'] as $phase) {
                $row = DB::table('pm_replay_results')->where('experiment_id', $record->id)->where('phase', $phase)->first();
                if (! $row) {
                    throw new RuntimeException('Persist development and holdout before robustness.');
                }
                $payload = $this->decode($row->payload, $row->fingerprint);
                if (($payload['manifest_hash'] ?? null) !== $record->fingerprint || ($payload['request_id'] ?? null) !== $record->request_id) {
                    throw new RuntimeException('Robustness source binding mismatch.');
                }
                $sources[$phase] = $payload;
                $references[$phase] = ['result_id' => $row->id, 'fingerprint' => $row->fingerprint];
            }
            $result = app(ReplayRobustness::class)->build($manifest['dataset'], $sources['development'], $sources['holdout']);
            $result['manifest_hash'] = $record->fingerprint;
            $result['request_id'] = $record->request_id;
            $result['source_results'] = $references;
            $this->authorize($actor);
            $this->enabled();
            if (! $dryRun) {
                $encoded = json_encode($result, JSON_THROW_ON_ERROR);
                DB::table('pm_replay_results')->insert(['experiment_id' => $record->id, 'phase' => 'robustness',
                    'fingerprint' => hash('sha256', $encoded), 'payload' => $encoded, 'created_at' => $this->now()]);
            }

            return $dryRun ? array_replace($result, ['status' => 'dry_run']) : $result;
        });
    }

    /** Owned frozen history remains inspectable with gates closed and without loading a provider. */
    public function review(User $actor, string $requestId): array
    {
        Gate::forUser(User::findOrFail($actor->id))->authorize('operate-finances');
        $record = $this->experiment($actor, $requestId);
        $manifest = $this->manifest($record);
        $results = [];
        foreach (DB::table('pm_replay_results')->where('experiment_id', $record->id)->orderBy('id')->get() as $row) {
            $results[$row->phase] = $this->decode($row->payload, $row->fingerprint);
        }

        return ['request_id' => $record->request_id, 'registered_at' => $record->created_at,
            'manifest_hash' => $record->fingerprint, 'manifest' => $manifest, 'results' => $results];
    }

    private function authorize(User $actor): void
    {
        Gate::forUser(User::whereKey($actor->id)->lockForUpdate()->firstOrFail())->authorize('operate-finances');
    }

    private function enabled(): void
    {
        app(PredictionConfiguration::class)->validate();
        if (config('prediction_markets.enabled') !== true || config('prediction_markets.historical_replay_enabled') !== true) {
            throw new RuntimeException('Historical fixture replay disabled.');
        }
    }

    private function request(string $id): string
    {
        if (! Str::isUuid($id)) {
            throw new RuntimeException('Explicit experiment UUID required.');
        }

        return strtolower($id);
    }

    private function experiment(User $actor, string $id): object
    {
        return DB::table('pm_replay_experiments')->where('user_id', $actor->id)->where('request_id', $this->request($id))->sole();
    }

    private function decode(string $encoded, string $hash): array
    {
        if (! hash_equals($hash, hash('sha256', $encoded))) {
            throw new RuntimeException('Replay integrity mismatch.');
        }

        return json_decode($encoded, true, 64, JSON_THROW_ON_ERROR);
    }

    private function manifest(object $record): array
    {
        $manifest = $this->decode($record->manifest, $record->fingerprint);
        if (! hash_equals($manifest['archive_byte_hash'], hash('sha256', $manifest['archive_bytes']))
            || json_decode($manifest['archive_bytes'], true, 32, JSON_THROW_ON_ERROR) !== $manifest['dataset']) {
            throw new RuntimeException('Frozen dataset integrity mismatch.');
        }

        return $manifest;
    }

    private function methodHash(): string
    {
        return hash('sha256', implode('', array_map(fn ($class) => hash_file('sha256', __DIR__.'/'.$class.'.php'),
            ['CpiVintageDataset', 'CpiVintageReplay', 'CpiBaseline', 'PredictionReplay', 'ForecastScores', 'DecimalLogLoss', 'HistogramCalibration',
                'ReplayRobustness', 'EventBlockUncertainty', 'ReplayStressPlan'])).hash_file('sha256', app_path('Support/Mcp/Decimal.php')).hash_file('sha256', base_path('composer.lock')).PHP_VERSION);
    }

    private function now(): string
    {
        return CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.u');
    }
}
