<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

use App\Models\User;
use App\Support\Mcp\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** Bounded public evidence collection. No account client, forecast, ledger or execution dependency. */
final class MarketDataObservation
{
    public const VERSION = 'kalshi_cpi_depth_evidence_v1';

    public function collect(User $actor, string $requestId, array $snapshotIds, bool $dryRun = false): array
    {
        $this->authorize($actor);
        app(PredictionConfiguration::class)->validate();
        if (! $this->enabled()) {
            return ['status' => 'disabled'];
        }
        if (! Str::isUuid($requestId) || ! array_is_list($snapshotIds) || $snapshotIds === []
            || count($snapshotIds) > min(75, config('prediction_markets.max_markets'))) {
            throw new RuntimeException('Invalid observation request.');
        }
        foreach ($snapshotIds as $id) {
            if (! is_int($id) || $id < 1) {
                throw new RuntimeException('Invalid snapshot identity.');
            }
        }
        if (count(array_unique($snapshotIds)) !== count($snapshotIds)) {
            throw new RuntimeException('Repeated snapshot identity.');
        }
        $requestId = strtolower($requestId);
        sort($snapshotIds, SORT_NUMERIC);
        $records = DB::table('pm_snapshots as s')->join('pm_markets as m', 'm.id', '=', 's.market_id')
            ->where('m.user_id', $actor->id)->where('m.provider', 'kalshi_public_cpi_v1')->whereIn('s.id', $snapshotIds)
            ->select('s.*', 'm.external_id')->orderBy('s.id')->get();
        if ($records->count() !== count($snapshotIds) || $records->pluck('market_id')->unique()->count() !== count($snapshotIds)) {
            throw new RuntimeException('Owned distinct Kalshi snapshots required.');
        }
        $inputs = ['version' => self::VERSION, 'snapshots' => $records->map(fn ($r) => [
            'id' => $r->id, 'source_hash' => $r->source_hash, 'rules_hash' => $r->rules_hash,
        ])->all()];
        $encoded = json_encode($inputs, JSON_THROW_ON_ERROR);
        $fingerprint = hash('sha256', $encoded);
        $request = null;
        if (! $dryRun) {
            $request = app(ResearchReadJournal::class)->claim($actor, $requestId, $inputs);
            if (! $request['created']) {
                return $request['result'];
            }
        }

        try {
            $snapshots = [];
            foreach ($records as $record) {
                $snapshot = MarketSnapshot::from(json_decode($record->payload, true, 32, JSON_THROW_ON_ERROR), CarbonImmutable::parse($record->retrieved_at));
                if ($record->external_id !== $snapshot->payload['external_id']
                    || ! hash_equals($record->source_hash, $snapshot->hash)
                    || ! hash_equals($record->rules_hash, hash('sha256', json_encode($snapshot->payload['rules'], JSON_THROW_ON_ERROR)))
                    || CarbonImmutable::parse($record->retrieved_at)->isFuture()) {
                    throw new RuntimeException('Invalid snapshot provenance.');
                }
                $snapshots[$record->external_id] = $snapshot;
            }
            $http = app(PublicResearchHttp::class);
            // Validate ticker scope before either HTTP call.
            $bookRead = $http->get('kalshi_books', ['tickers' => array_keys($snapshots)]);
            $books = $bookRead['payload']['orderbooks'] ?? null;
            if (! is_array($books) || ! array_is_list($books) || count($books) !== count($snapshots)) {
                throw new RuntimeException('Incomplete book batch.');
            }
            $observations = [];
            foreach ($records as $index => $record) {
                $book = $books[$index];
                if (! is_array($book) || ($book['ticker'] ?? null) !== $record->external_id || ! is_array($book['orderbook_fp'] ?? null)) {
                    throw new RuntimeException('Book identity or shape mismatch.');
                }
                $snapshot = $snapshots[$record->external_id];
                $normalized = app(KalshiResearchBook::class)->normalize($book['orderbook_fp'], $snapshot->payload['tick_size']);
                $reasons = ['QUOTE_SOURCE_TIME_UNKNOWN', 'RULES_UNVERIFIED', 'FEE_APPLICABILITY_UNVERIFIED',
                    'ORIGINAL_RELEASE_VINTAGE_UNVERIFIED', 'CALIBRATION_UNVERIFIED'];
                if ($normalized['empty_or_missing_side']) {
                    $reasons[] = 'BOOK_EMPTY_OR_ONE_SIDED';
                }
                if ($snapshot->payload['normalized_status'] !== 'open' || $snapshot->closeAt->lte(CarbonImmutable::parse($bookRead['retrieved_at']))) {
                    $reasons[] = 'MARKET_CLOSED_OR_UNAVAILABLE';
                }
                if (CarbonImmutable::parse($record->retrieved_at)->addSeconds(config('prediction_markets.quote_max_age_seconds'))->lt(CarbonImmutable::parse($bookRead['retrieved_at']))) {
                    $reasons[] = 'DISCOVERY_SNAPSHOT_OLD';
                }
                $observations[] = ['snapshot_id' => $record->id, 'ticker' => $record->external_id,
                    'snapshot_source_hash' => $record->source_hash, 'snapshot_rules_hash' => $record->rules_hash,
                    'snapshot_retrieved_at' => CarbonImmutable::parse($record->retrieved_at)->utc()->format('Y-m-d\TH:i:s.u\Z'),
                    'book' => $normalized, 'reasons' => $reasons, 'eligible_for_paper' => false];
            }
            $seriesRead = $http->get('kalshi_cpi_series');
            $series = $this->series($seriesRead['payload']['series'] ?? null);
            $payload = ['status' => $dryRun ? 'dry_run' : 'completed', 'request_id' => $requestId,
                'version' => self::VERSION, 'input_fingerprint' => $fingerprint, 'eligible_for_paper' => false,
                'execution_authorized' => false, 'observations' => $observations,
                'series' => $series, 'provenance' => ['books' => $bookRead, 'series' => $seriesRead],
                'limitations' => ['SEQUENTIAL_REST_READS_NOT_ATOMIC', 'BOOK_TIMESTAMP_UNAVAILABLE',
                    'SERIES_METADATA_IS_NOT_A_VERIFIED_FEE_SCHEDULE', 'CONTRACT_DOCUMENTS_NOT_FETCHED_OR_VERIFIED',
                    'NO_ACCOUNT_IDENTITY_OR_CASH_FLOW_RECONCILIATION']];
            // This increment records observations; even complete structure cannot grant eligibility.
            $this->authorize($actor);
            if (! $this->enabled()) {
                throw new RuntimeException('Observation gate changed.');
            }
        } catch (Throwable) {
            $payload = ['status' => 'rejected', 'request_id' => $requestId, 'version' => self::VERSION,
                'input_fingerprint' => $fingerprint, 'reason' => 'MARKET_DATA_READ_REJECTED',
                'eligible_for_paper' => false, 'execution_authorized' => false];
        }
        if (! $dryRun) {
            $payload = app(ResearchReadJournal::class)->publish($actor, $request['id'], $payload, 'MARKET_DATA_READ_REJECTED');
        }

        return $payload;
    }

    private function series(mixed $series): array
    {
        if (! is_array($series) || ($series['ticker'] ?? null) !== 'KXCPI'
            || ($series['exchange_index'] ?? null) !== '0') {
            throw new RuntimeException('Unreviewed series scope.');
        }
        foreach (['fee_type', 'contract_url', 'contract_terms_url'] as $key) {
            if (! is_string($series[$key] ?? null) || $series[$key] === '' || strlen($series[$key]) > 2048) {
                throw new RuntimeException('Missing series provenance.');
            }
        }
        $multiplier = $series['fee_multiplier'] ?? null;
        if (! is_string($multiplier) || ! preg_match('/^\d{1,4}(?:\.\d{1,8})?$/D', $multiplier)
            || Decimal::from($multiplier)->compareTo(Decimal::from('0')) < 0
            || ! is_array($series['settlement_sources'] ?? null) || ! array_is_list($series['settlement_sources'])) {
            throw new RuntimeException('Invalid series fee/source evidence.');
        }

        return ['ticker' => 'KXCPI', 'fee_type' => $series['fee_type'], 'fee_multiplier' => $multiplier,
            'contract_url' => $series['contract_url'], 'contract_terms_url' => $series['contract_terms_url'],
            'settlement_sources' => $series['settlement_sources'], 'fee_applicability_verified' => false,
            'contract_semantics_verified' => false, 'source_at' => null];
    }

    private function authorize(User $actor, bool $lock = false): void
    {
        app(ResearchReadJournal::class)->authorize($actor, $lock);
    }

    private function enabled(): bool
    {
        return app(ResearchReadJournal::class)->enabled();
    }
}
