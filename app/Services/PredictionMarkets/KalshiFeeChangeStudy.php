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

/** Announced changes and present metadata only; empty feeds do not guarantee future fees. */
final class KalshiFeeChangeStudy
{
    public const VERSION = 'kalshi_cpi_fee_change_study_v1';

    public function study(User $actor, string $requestId, int $costId, string $through, bool $dryRun = false): array
    {
        $journal = app(ResearchReadJournal::class);
        $journal->authorize($actor);
        app(PredictionConfiguration::class)->validate();
        if (! $this->enabled()) {
            return ['status' => 'disabled'];
        }
        $started = CarbonImmutable::now('UTC');
        $horizon = $this->time($through);
        if (! Str::isUuid($requestId) || $costId < 1 || $horizon->lte($started) || $horizon->gt($started->addDays(31))) {
            throw new RuntimeException('Explicit bounded study window required.');
        }
        $requestId = strtolower($requestId);
        $study = app(StoredKalshiCostStudy::class)->load($actor, $costId);
        $eventTicker = $study['payload']['provenance']['event']['payload']['event']['event_ticker'] ?? null;
        if (! is_string($eventTicker) || ! preg_match('/^KXCPI-\d{2}(?:JAN|FEB|MAR|APR|MAY|JUN|JUL|AUG|SEP|OCT|NOV|DEC)$/D', $eventTicker)) {
            throw new RuntimeException('CPI cost-study scope required.');
        }
        $inputs = ['version' => self::VERSION, 'cost_study_id' => $costId, 'cost_study_fingerprint' => $study['fingerprint'],
            'event_ticker' => $eventTicker, 'through' => $horizon->format('Y-m-d\TH:i:s.u\Z'),
            'event_page_limit' => 5, 'rows_per_page' => 100, 'series_row_limit' => 500];
        $claim = $dryRun ? null : $journal->claim($actor, $requestId, $inputs);
        if ($claim && ! $claim['created']) {
            return $claim['result'];
        }
        try {
            $http = app(PublicResearchHttp::class);
            $seriesRead = $http->get('kalshi_cpi_series');
            $eventRead = $http->get('kalshi_cpi_event', ['ticker' => $eventTicker]);
            $series = $seriesRead['payload']['series'] ?? null;
            $event = $eventRead['payload']['event'] ?? null;
            if (! is_array($series) || ! is_array($event) || ($series['ticker'] ?? null) !== 'KXCPI'
                || ($event['event_ticker'] ?? null) !== $eventTicker || ($event['series_ticker'] ?? null) !== 'KXCPI'
                || ($series['exchange_index'] ?? null) !== '0' || ($event['exchange_index'] ?? null) !== '0') {
                throw new RuntimeException('Fee metadata scope mismatch.');
            }
            $base = $this->fee($series, false);
            $override = $this->fee($event, true, true);
            $current = $override ?? $base;
            $current['fee_scope'] = $override === null ? 'series' : 'event_override';
            $seriesChanges = $http->get('kalshi_cpi_series_fee_changes');
            $rows = $seriesChanges['payload']['series_fee_change_arr'] ?? null;
            if (! is_array($rows) || ! array_is_list($rows) || count($rows) > 500
                || ! in_array($seriesChanges['payload']['cursor'] ?? '', ['', null], true)) {
                throw new RuntimeException('Incomplete series fee changes.');
            }
            $changes = [];
            $seen = [];
            foreach ($rows as $row) {
                $changes[] = $this->change($row, false, $eventTicker, $seen, $started, $horizon);
            }
            $pages = [];
            $cursor = null;
            $cursors = [];
            for ($page = 0; $page < 5; $page++) {
                $query = ['event_ticker' => $eventTicker];
                if ($cursor !== null) {
                    $query['cursor'] = $cursor;
                }
                $read = $http->get('kalshi_cpi_event_fee_changes', $query);
                $rows = $read['payload']['event_fee_changes'] ?? null;
                if (! is_array($rows) || ! array_is_list($rows) || count($rows) > 100 || ! array_key_exists('cursor', $read['payload'])) {
                    throw new RuntimeException('Incomplete event fee changes.');
                }
                foreach ($rows as $row) {
                    $changes[] = $this->change($row, true, $eventTicker, $seen, $started, $horizon);
                }
                $pages[] = ['query' => $query, ...$read];
                $cursor = $read['payload']['cursor'];
                if ($cursor === '' || $cursor === null) {
                    break;
                }
                if (! is_string($cursor) || strlen($cursor) > 1024 || preg_match('/[\x00-\x20\x7f]/', $cursor) || isset($cursors[$cursor])) {
                    throw new RuntimeException('Invalid fee cursor.');
                }
                $cursors[$cursor] = true;
            }
            if ($cursor !== '' && $cursor !== null) {
                throw new RuntimeException('Event fee pagination bound exceeded.');
            }
            usort($changes, fn ($a, $b) => [$a['scheduled_at'], $a['scope'], $a['id']] <=> [$b['scheduled_at'], $b['scope'], $b['id']]);
            $old = $study['payload']['calculation']['schedule'] ?? null;
            $matches = is_array($old) && ($old['fee_type'] ?? null) === $current['fee_type']
                && ($old['fee_scope'] ?? null) === $current['fee_scope'] && is_string($old['multiplier'] ?? null)
                && Decimal::from($old['multiplier'])->compareTo(Decimal::from($current['multiplier'])) === 0;
            $finished = CarbonImmutable::now('UTC');
            if ($finished->lt($started)) {
                throw new RuntimeException('Local collection clock regressed.');
            }
            $inWindow = array_values(array_filter($changes, fn ($row) => $row['in_requested_window']));
            $duringRead = array_filter($changes, fn ($row) => $this->time($row['scheduled_at'])->gt($started) && $this->time($row['scheduled_at'])->lte($finished));
            $payload = ['status' => $dryRun ? 'dry_run' : 'completed', 'version' => self::VERSION, 'request_id' => $requestId,
                'input_fingerprint' => hash('sha256', json_encode($inputs, JSON_THROW_ON_ERROR)),
                'cost_study_id' => $costId, 'cost_study_fingerprint' => $study['fingerprint'],
                'snapshot_id' => $study['payload']['snapshot_id'], 'observation_id' => $study['payload']['observation_id'],
                'snapshot_source_hash' => $study['inputs']['snapshot_source_hash'], 'snapshot_rules_hash' => $study['inputs']['snapshot_rules_hash'],
                'window_start' => $started->format('Y-m-d\TH:i:s.u\Z'), 'through' => $inputs['through'],
                'available_at' => $finished->format('Y-m-d\TH:i:s.u\Z'), 'current_fee_metadata' => $current,
                'current_metadata_matches_study' => $matches, 'reported_changes' => $changes,
                'reported_changes_in_window' => count($inWindow), 'earliest_reported_change_in_window' => $inWindow[0]['scheduled_at'] ?? null,
                'fee_applicability_verified' => false, 'rules_semantics_verified' => false,
                'eligible_for_paper' => false, 'execution_authorized' => false,
                'reasons' => array_values(array_filter([! $matches ? 'FEE_METADATA_CHANGED_OR_STUDY_UNCALCULATED' : null,
                    $inWindow !== [] ? 'REPORTED_FEE_CHANGE_IN_WINDOW' : null, $duringRead !== [] ? 'FEE_CHANGE_DURING_READ_WINDOW' : null,
                    $finished->gte($horizon) ? 'REQUESTED_HORIZON_ENDED_DURING_READ' : null,
                    'SEQUENTIAL_READS_NOT_ATOMIC', 'FUTURE_FEE_STABILITY_UNPROVEN', 'FEE_DOCUMENT_AND_ENTITLEMENT_UNVERIFIED'])),
                'provenance' => ['series' => $seriesRead, 'event' => $eventRead, 'series_changes' => $seriesChanges, 'event_change_pages' => $pages]];

            return DB::transaction(function () use ($journal, $actor, $claim, $payload, $dryRun): array {
                $journal->authorize($actor, true);
                if (! $this->enabled()) {
                    throw new RuntimeException('Fee-study gates changed.');
                }

                return $dryRun ? $payload : $journal->publish($actor, $claim['id'], $payload, 'FEE_CHANGE_READ_REJECTED');
            });
        } catch (Throwable) {
            $payload = ['status' => 'rejected', 'version' => self::VERSION, 'request_id' => $requestId,
                'reason' => 'FEE_CHANGE_READ_REJECTED', 'eligible_for_paper' => false, 'execution_authorized' => false];

            return $dryRun ? $payload : $journal->publish($actor, $claim['id'], $payload, 'FEE_CHANGE_READ_REJECTED');
        }
    }

    public function show(User $actor, string $requestId): array
    {
        return app(ResearchReadJournal::class)->review($actor, $requestId, self::VERSION);
    }

    private function enabled(): bool
    {
        return app(ResearchReadJournal::class)->enabled() && config('prediction_markets.fee_changes_enabled') === true;
    }

    private function fee(array $row, bool $event, bool $optionalOverride = false): ?array
    {
        $type = $event ? 'fee_type_override' : 'fee_type';
        $multiplier = $event ? 'fee_multiplier_override' : 'fee_multiplier';
        // Get Event omits both optional fields when the series fee applies.
        // Change records still require an explicit pair, including override clears.
        if ($event && $optionalOverride && ! array_key_exists($type, $row) && ! array_key_exists($multiplier, $row)) {
            return null;
        }
        if (! array_key_exists($type, $row) || ! array_key_exists($multiplier, $row)) {
            throw new RuntimeException('Missing fee fields.');
        }
        if ($event && $row[$type] === null && $row[$multiplier] === null) {
            return null;
        }
        if (! in_array($row[$type], ['quadratic', 'quadratic_with_maker_fees', 'quadratic_with_combo_maker_fees', 'flat'], true)
            || ! is_string($row[$multiplier]) || ! preg_match('/^\d{1,4}(?:\.\d{1,8})?$/D', $row[$multiplier])) {
            throw new RuntimeException('Unsupported fee metadata.');
        }

        return ['fee_type' => $row[$type], 'multiplier' => $row[$multiplier]];
    }

    private function change(mixed $row, bool $event, string $ticker, array &$seen, CarbonImmutable $started, CarbonImmutable $through): array
    {
        if (! is_array($row) || ! is_string($row['id'] ?? null) || $row['id'] === '' || strlen($row['id']) > 200
            || ($row['series_ticker'] ?? null) !== 'KXCPI' || ($event && ($row['event_ticker'] ?? null) !== $ticker)) {
            throw new RuntimeException('Fee-change scope mismatch.');
        }
        $key = ($event ? 'event:' : 'series:').$row['id'];
        if (isset($seen[$key])) {
            throw new RuntimeException('Duplicate fee-change record.');
        }
        $seen[$key] = true;
        $at = $this->time($row['scheduled_ts'] ?? null);

        return ['id' => $row['id'], 'scope' => $event ? 'event_override' : 'series',
            'scheduled_at' => $at->format('Y-m-d\TH:i:s.u\Z'), 'fee' => $this->fee($row, $event),
            'clears_event_override' => $event && $row['fee_type_override'] === null,
            'in_requested_window' => $at->gt($started) && $at->lte($through)];
    }

    private function time(mixed $value): CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?Z$/D', $value)) {
            throw new RuntimeException('Explicit UTC source time required.');
        }
        $date = CarbonImmutable::parse($value);
        if ($date->format('Y-m-d\TH:i:s') !== substr($value, 0, 19)) {
            throw new RuntimeException('Invalid fee-change time.');
        }

        return $date;
    }
}
