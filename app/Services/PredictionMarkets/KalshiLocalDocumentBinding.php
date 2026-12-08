<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** Reviewed document identities and descriptive checks; no inferred settlement or fee entitlement. */
final class KalshiLocalDocumentBinding
{
    public const VERSION = 'kalshi_local_document_binding_v1';

    public function bind(User $actor, string $requestId, string $importId, int $costId, bool $dryRun = false): array
    {
        $journal = app(ResearchReadJournal::class);
        $archive = app(KalshiLocalDocumentArchive::class);
        $journal->authorize($actor);
        app(PredictionConfiguration::class)->validate();
        if (! $archive->enabled()) {
            return ['status' => 'disabled'];
        }
        if (! Str::isUuid($requestId) || ! Str::isUuid($importId) || $costId < 1) {
            throw new RuntimeException('Explicit binding identities required.');
        }
        $requestId = strtolower($requestId);
        $importId = strtolower($importId);
        $packet = $archive->show($actor, $importId);
        if (($packet['status'] ?? null) !== 'completed') {
            throw new RuntimeException('Completed document import required.');
        }
        $record = DB::table('pm_data_results as r')->join('pm_data_requests as q', 'q.id', '=', 'r.request_id')
            ->where('q.user_id', $actor->id)->where('q.request_id', $importId)->select('r.*')->sole();
        if (CarbonImmutable::parse($record->created_at)->isFuture()) {
            throw new RuntimeException('Future document availability.');
        }
        $study = app(StoredKalshiCostStudy::class)->load($actor, $costId);
        $inputs = ['version' => self::VERSION, 'profiles_version' => KalshiLocalDocument::VERSION,
            'reviewed_hashes' => KalshiLocalDocument::HASHES, 'import_request' => $importId, 'import_fingerprint' => $record->fingerprint,
            'cost_study_id' => $costId, 'cost_study_fingerprint' => $study['fingerprint']];
        $claim = $dryRun ? null : $journal->claim($actor, $requestId, $inputs);
        if ($claim && ! $claim['created']) {
            return $claim['result'];
        }
        try {
            $documents = array_column($packet['documents'], null, 'resource');
            $review = app(KalshiLocalDocumentReview::class)->review($documents, $study);
            $payload = $study['payload'];
            $ticker = $payload['provenance']['market']['payload']['market']['ticker'];
            $coverage = [];
            foreach (['rulebook_targets', 'election_targets'] as $resource) {
                if (! isset($documents[$resource])) {
                    $coverage[$resource] = ['status' => 'index_not_supplied', 'exact_ticker_rows' => []];

                    continue;
                }
                $rows = app(KalshiLocalDocument::class)->targets($archive->bytes($actor, $documents[$resource]), $ticker);
                $coverage[$resource] = ['status' => count($rows['exact_ticker_rows']) === 1 ? ($rows['exact_ticker_rows'][0] === [] ? 'empty_target_row' : 'exact_ticker_present')
                    : (count($rows['exact_ticker_rows']) === 0 ? 'no_exact_ticker' : 'multiple_rows_require_review'), ...$rows];
            }
            $result = ['status' => $dryRun ? 'dry_run' : 'completed', 'version' => self::VERSION, 'request_id' => $requestId,
                'input_fingerprint' => hash('sha256', json_encode($inputs, JSON_THROW_ON_ERROR)), 'import_request' => $importId,
                'import_fingerprint' => $record->fingerprint, 'cost_study_id' => $costId, 'cost_study_fingerprint' => $study['fingerprint'],
                'snapshot_id' => $payload['snapshot_id'], 'observation_id' => $payload['observation_id'],
                'snapshot_source_hash' => $study['inputs']['snapshot_source_hash'], 'snapshot_rules_hash' => $study['inputs']['snapshot_rules_hash'],
                'bound_hashes' => array_map(fn ($doc) => $doc['sha256'], $documents), ...$review, 'supplemental_target_coverage' => $coverage,
                'available_at' => CarbonImmutable::now('UTC')->format('Y-m-d\TH:i:s.u\Z'),
                'source_authenticity_verified' => false, 'rules_semantics_verified' => false, 'fee_applicability_verified' => false,
                'eligible_for_paper' => false, 'execution_authorized' => false,

            ];

            return DB::transaction(function () use ($journal, $archive, $actor, $claim, $result, $dryRun): array {
                $journal->authorize($actor, true);
                if (! $archive->enabled()) {
                    return $dryRun ? ['status' => 'rejected'] : $journal->publish($actor, $claim['id'], [
                        'status' => 'rejected', 'version' => self::VERSION, 'reason' => 'DOCUMENT_BINDING_REJECTED',
                        'eligible_for_paper' => false, 'execution_authorized' => false], 'DOCUMENT_BINDING_REJECTED');
                }

                return $dryRun ? $result : $journal->publish($actor, $claim['id'], $result, 'DOCUMENT_BINDING_REJECTED');
            });
        } catch (Throwable) {
            $result = ['status' => 'rejected', 'version' => self::VERSION, 'request_id' => $requestId,
                'reason' => 'DOCUMENT_BINDING_REJECTED', 'eligible_for_paper' => false, 'execution_authorized' => false];

            return $dryRun ? $result : $journal->publish($actor, $claim['id'], $result, 'DOCUMENT_BINDING_REJECTED');
        }
    }

    public function show(User $actor, string $requestId): array
    {
        $result = app(ResearchReadJournal::class)->review($actor, $requestId, self::VERSION);
        if (($result['status'] ?? null) === 'completed') {
            app(KalshiLocalDocumentArchive::class)->show($actor, $result['import_request']);
        }

        return $result;
    }
}
