<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

use App\Models\User;
use App\Support\Mcp\Decimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** Contract-bound conditional costs only. Neither metadata nor a cost study grants entry eligibility. */
final class KalshiCostStudy
{
    public const VERSION = 'kalshi_cpi_contract_cost_study_v1';

    public function study(User $actor, string $requestId, int $snapshotId, int $observationId,
        array $fills, string $precision, bool $dryRun = false): array
    {
        $journal = app(ResearchReadJournal::class);
        $journal->authorize($actor);
        app(PredictionConfiguration::class)->validate();
        if (! $journal->enabled()) {
            return ['status' => 'disabled'];
        }
        if (! Str::isUuid($requestId) || $snapshotId < 1 || $observationId < 1) {
            throw new RuntimeException('Explicit study identities required.');
        }
        $requestId = strtolower($requestId);
        app(KalshiFillFees::class)->validateInputs($fills, $precision);
        $snapshot = DB::table('pm_snapshots as s')->join('pm_markets as m', 'm.id', '=', 's.market_id')
            ->where('m.user_id', $actor->id)->where('m.provider', 'kalshi_public_cpi_v1')->where('s.id', $snapshotId)
            ->select('s.*', 'm.external_id')->first();
        $observation = DB::table('pm_data_results as r')->join('pm_data_requests as q', 'q.id', '=', 'r.request_id')
            ->where('q.user_id', $actor->id)->where('r.id', $observationId)->where('r.status', 'completed')->select('r.*')->first();
        if (! $snapshot || ! $observation || ! hash_equals($observation->fingerprint, hash('sha256', $observation->payload))) {
            throw new RuntimeException('Owned snapshot and completed observation required.');
        }
        $prior = json_decode($observation->payload, true, 32, JSON_THROW_ON_ERROR);
        $bound = collect($prior['observations'] ?? [])->firstWhere('snapshot_id', $snapshotId);
        if (($prior['version'] ?? null) !== MarketDataObservation::VERSION || ! $bound
            || ($bound['ticker'] ?? null) !== $snapshot->external_id
            || ($bound['snapshot_source_hash'] ?? null) !== $snapshot->source_hash
            || ($bound['snapshot_rules_hash'] ?? null) !== $snapshot->rules_hash
            || CarbonImmutable::parse($observation->created_at)->isFuture()) {
            throw new RuntimeException('Observation does not bind selected snapshot.');
        }
        $model = config('prediction_markets.kalshi_fee_model');
        $inputs = ['version' => self::VERSION, 'snapshot_id' => $snapshotId, 'snapshot_source_hash' => $snapshot->source_hash,
            'snapshot_rules_hash' => $snapshot->rules_hash, 'observation_id' => $observationId,
            'observation_fingerprint' => $observation->fingerprint, 'fills' => $fills, 'precision' => $precision, 'model' => $model];
        $fingerprint = hash('sha256', json_encode($inputs, JSON_THROW_ON_ERROR));
        $claim = null;
        if (! $dryRun) {
            $claim = $journal->claim($actor, $requestId, $inputs);
            if (! $claim['created']) {
                return $claim['result'];
            }
        }
        try {
            $stored = json_decode($snapshot->payload, true, 32, JSON_THROW_ON_ERROR);
            $normalized = MarketSnapshot::from($stored, CarbonImmutable::parse($snapshot->retrieved_at));
            if (! hash_equals($normalized->hash, $snapshot->source_hash)
                || ! hash_equals(hash('sha256', json_encode($normalized->payload['rules'], JSON_THROW_ON_ERROR)), $snapshot->rules_hash)) {
                throw new RuntimeException('Snapshot provenance changed.');
            }
            $http = app(PublicResearchHttp::class);
            $detail = $http->get('kalshi_cpi_market', ['ticker' => $snapshot->external_id]);
            $market = $detail['payload']['market'] ?? null;
            $old = $stored['provenance']['source_market'] ?? null;
            if (! is_array($market) || ! is_array($old) || ($market['ticker'] ?? null) !== $snapshot->external_id
                || ($market['event_ticker'] ?? null) !== ($old['event_ticker'] ?? null)
                || ($market['market_type'] ?? null) !== 'binary' || ($market['exchange_index'] ?? null) !== '0') {
                throw new RuntimeException('Market identity or scope changed.');
            }
            $this->metadataTime($market['updated_time'] ?? null, $detail['retrieved_at']);
            $matches = true;
            foreach (['rules_primary', 'rules_secondary', 'strike_type', 'floor_strike', 'notional_value_dollars',
                'price_level_structure', 'price_ranges', 'close_time'] as $key) {
                if (! array_key_exists($key, $market) || ! array_key_exists($key, $old) || $market[$key] !== $old[$key]) {
                    $matches = false;
                }
            }
            foreach (['settlement_bounds_type', 'settlement_sources', 'latest_expiration_time', 'expiration_time',
                'settlement_timer_seconds', 'can_close_early', 'early_close_condition', 'cap_strike', 'custom_strike'] as $key) {
                if (array_key_exists($key, $market) !== array_key_exists($key, $old) || ($market[$key] ?? null) !== ($old[$key] ?? null)) {
                    $matches = false;
                }
            }
            $eventRead = $http->get('kalshi_cpi_event', ['ticker' => $market['event_ticker']]);
            $event = $eventRead['payload']['event'] ?? null;
            if (! is_array($event) || ($event['event_ticker'] ?? null) !== $market['event_ticker']
                || ($event['series_ticker'] ?? null) !== 'KXCPI' || ($event['exchange_index'] ?? null) !== '0') {
                throw new RuntimeException('Event identity or scope changed.');
            }
            $seriesRead = $http->get('kalshi_cpi_series');
            $series = $seriesRead['payload']['series'] ?? null;
            if (! is_array($series) || ($series['ticker'] ?? null) !== 'KXCPI' || ($series['exchange_index'] ?? null) !== '0') {
                throw new RuntimeException('Series identity or scope changed.');
            }
            $schedule = $this->schedule($series, $event, $model);
            $documentReferencesMatch = true;
            foreach (['contract_url', 'contract_terms_url'] as $key) {
                if (! is_string($series[$key] ?? null) || $series[$key] === '' || ($series[$key] !== ($prior['series'][$key] ?? null))) {
                    $documentReferencesMatch = false;
                }
            }
            $reasons = ['FEE_APPLICABILITY_UNVERIFIED', 'ACCOUNT_BALANCE_PRECISION_ASSUMED', 'RULES_SEMANTICS_UNVERIFIED',
                'QUOTE_SOURCE_TIME_UNKNOWN', 'ORIGINAL_RELEASE_VINTAGE_UNVERIFIED', 'CALIBRATION_UNVERIFIED'];
            if (! $matches) {
                $reasons[] = 'CONTRACT_CHANGED_SINCE_DISCOVERY';
            }
            if (! $documentReferencesMatch) {
                $reasons[] = 'CONTRACT_DOCUMENT_REFERENCE_CHANGED';
            }
            if ($schedule === null) {
                $reasons[] = 'UNSUPPORTED_FEE_MODEL';
            }
            $open = ($market['status'] ?? null) === 'active'
                && CarbonImmutable::parse($market['close_time'])->gt(CarbonImmutable::parse($detail['retrieved_at']));
            if (! $open) {
                $reasons[] = 'MARKET_CLOSED_OR_UNAVAILABLE';
            }
            $calculation = null;
            if ($matches && $documentReferencesMatch && $open && $schedule !== null) {
                foreach ($fills as $fill) {
                    Decimal::from($fill['price'])->dividedBy(Decimal::from($stored['tick_size']), 0, RoundingMode::UNNECESSARY);
                }
                $calculation = app(KalshiFillFees::class)->evaluate($schedule, $fills, $precision);
            }
            $payload = ['status' => $dryRun ? 'dry_run' : 'completed', 'request_id' => $requestId,
                'version' => self::VERSION, 'input_fingerprint' => $fingerprint, 'snapshot_id' => $snapshotId,
                'observation_id' => $observationId, 'rule_content_matches_snapshot' => $matches,
                'contract_document_references_match' => $documentReferencesMatch,
                'rules_semantics_verified' => false, 'fee_applicability_verified' => false,
                'calculation' => $calculation, 'reasons' => $reasons,
                'provenance' => ['market' => $detail, 'event' => $eventRead, 'series' => $seriesRead],
                'limitations' => ['HYPOTHETICAL_INPUT_FILLS_NOT_BROKER_ACTIVITY', 'SEQUENTIAL_REST_READS_NOT_ATOMIC',
                    'NO_ARCHIVED_FEE_SCHEDULE_OR_ENTITLEMENT_PROOF', 'NO_ORDER_OR_SETTLEMENT_FEES_INFERRED'],
                'eligible_for_paper' => false, 'execution_authorized' => false];
            $journal->authorize($actor);
            if (! $journal->enabled()) {
                throw new RuntimeException('Research reads disabled.');
            }
        } catch (Throwable) {
            $payload = ['status' => 'rejected', 'request_id' => $requestId, 'version' => self::VERSION,
                'input_fingerprint' => $fingerprint, 'reason' => 'COST_STUDY_READ_REJECTED',
                'eligible_for_paper' => false, 'execution_authorized' => false];
        }

        return $dryRun ? $payload : $journal->publish($actor, $claim['id'], $payload, 'COST_STUDY_READ_REJECTED');
    }

    private function schedule(array $series, array $event, mixed $model): ?array
    {
        $type = $series['fee_type'] ?? null;
        $multiplier = $series['fee_multiplier'] ?? null;
        $scope = 'series';
        $overrideType = $event['fee_type_override'] ?? null;
        $overrideMultiplier = $event['fee_multiplier_override'] ?? null;
        if (($overrideType === null) !== ($overrideMultiplier === null)) {
            throw new RuntimeException('Unpaired event fee override.');
        }
        if ($overrideType !== null) {
            $type = $overrideType;
            $multiplier = $overrideMultiplier;
            $scope = 'event_override';
        }
        if (! is_string($type) || $type === '' || ! is_string($multiplier)
            || ! preg_match('/^\d{1,4}(?:\.\d{1,8})?$/D', $multiplier) || ! is_array($model)) {
            throw new RuntimeException('Incomplete fee metadata.');
        }
        if (! is_string($model['maker_factors'][$type] ?? null)) {
            return null; // Flat and unknown fee models are not zero fees.
        }
        $coefficient = $model['taker_coefficient'] ?? null;
        $factor = $model['maker_factors'][$type];
        foreach ([$coefficient, $factor] as $value) {
            if (! is_string($value) || ! preg_match('/^\d(?:\.\d{1,8})?$/D', $value)
                || Decimal::from($value)->compareTo(Decimal::from('1')) > 0) {
                throw new RuntimeException('Unreviewed fee model configuration.');
            }
        }

        return ['model_version' => $model['version'] ?? null, 'rounding_version' => $model['rounding_version'] ?? null,
            'fee_type' => $type, 'fee_scope' => $scope, 'multiplier' => $multiplier,
            'taker_coefficient' => $coefficient,
            'maker_coefficient' => (string) Decimal::from($coefficient)->multipliedBy(Decimal::from($factor))->rounded(8, RoundingMode::UNNECESSARY),
            'model_fingerprint' => hash('sha256', json_encode($model, JSON_THROW_ON_ERROR)),
            'reviewed_source_references' => ['schedule' => $model['schedule_source'] ?? null, 'rounding' => $model['rounding_source'] ?? null]];
    }

    private function metadataTime(mixed $value, string $retrieved): void
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?Z$/D', $value)) {
            throw new RuntimeException('Unknown metadata time.');
        }
        $date = CarbonImmutable::parse($value);
        if ($date->format('Y-m-d\TH:i:s') !== substr($value, 0, 19) || $date->gt(CarbonImmutable::parse($retrieved))) {
            throw new RuntimeException('Invalid metadata time.');
        }
    }
}
