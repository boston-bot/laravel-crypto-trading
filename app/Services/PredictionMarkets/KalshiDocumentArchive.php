<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** Exact public bytes and conditional study bindings; no settlement or fee entitlement approval. */
final class KalshiDocumentArchive
{
    public const VERSION = 'kalshi_cpi_document_archive_v1';

    // Reviewed December 7 UTC. These identify bytes, never executable provider instructions.
    private const REVIEWED = [
        'cpi_terms' => '2cdb3a94c1419e18d0652c47133dd82284a2c153366a7603c03ac0370daf57e6',
        'fee_rounding' => 'de3dc0453cfe2ff17b4694211464fa98b7d1f00ec64e4f1797c3ee05f0ea87ce',
        // Fee PDF retrieval returned HTTP 429; no reviewed byte profile exists yet.
    ];

    public function collect(User $actor, string $requestId, array $resources, ?int $costStudy = null, bool $dryRun = false): array
    {
        $journal = app(ResearchReadJournal::class);
        $journal->authorize($actor);
        app(PredictionConfiguration::class)->validate();
        if (! $this->enabled()) {
            return ['status' => 'disabled'];
        }
        if (! Str::isUuid($requestId) || $resources === [] || count($resources) > 3
            || count(array_unique($resources, SORT_REGULAR)) !== count($resources)
            || array_filter($resources, fn ($r) => ! is_string($r) || ! isset(KalshiDocumentHttp::SOURCES[$r]))) {
            throw new RuntimeException('Explicit fixed document resources required.');
        }
        sort($resources, SORT_STRING);
        $requestId = strtolower($requestId);
        $study = $costStudy === null ? null : $this->study($actor, $costStudy);
        $inputs = ['version' => self::VERSION, 'resources' => $resources, 'sources' => KalshiDocumentHttp::SOURCES,
            'reviewed_hashes' => self::REVIEWED, 'cost_study_id' => $costStudy, 'cost_study_fingerprint' => $study['fingerprint'] ?? null];
        $claim = $dryRun ? null : $journal->claim($actor, $requestId, $inputs);
        if ($claim && ! $claim['created']) {
            return $claim['result'];
        }
        try {
            $documents = [];
            foreach ($resources as $resource) {
                $documents[] = app(KalshiDocumentHttp::class)->get($resource);
            }
            $payload = ['status' => $dryRun ? 'dry_run' : 'completed', 'version' => self::VERSION, 'request_id' => $requestId,
                'input_fingerprint' => hash('sha256', json_encode($inputs, JSON_THROW_ON_ERROR)),
                'documents' => [], 'binding' => $this->binding($study, $documents, $costStudy),
                'rules_semantics_verified' => false, 'fee_applicability_verified' => false,
                'eligible_for_paper' => false, 'execution_authorized' => false];

            return DB::transaction(function () use ($journal, $actor, $claim, $documents, $payload, $dryRun): array {
                $journal->authorize($actor, true);
                if (! $this->enabled()) {
                    throw new RuntimeException('Document gates changed.');
                }
                foreach ($documents as $doc) {
                    $id = null;
                    if (! $dryRun) {
                        $existing = DB::table('pm_documents')->where('user_id', $actor->id)->where('resource', $doc['resource'])
                            ->where('sha256', $doc['sha256'])->first();
                        if ($existing && ($existing->body_base64 !== $doc['body_base64'] || $existing->source_uri !== $doc['source_uri'])) {
                            throw new RuntimeException('Document integrity mismatch.');
                        }
                        $id = $existing?->id ?? DB::table('pm_documents')->insertGetId(['user_id' => $actor->id,
                            'resource' => $doc['resource'], 'source_uri' => $doc['source_uri'], 'sha256' => $doc['sha256'],
                            'byte_count' => $doc['bytes'], 'body_base64' => $doc['body_base64'],
                            'first_retrieved_at' => CarbonImmutable::parse($doc['retrieved_at'])->format('Y-m-d H:i:s.u')]);
                    }
                    unset($doc['body_base64']);
                    $payload['documents'][] = ['document_id' => $id, ...$doc,
                        'reviewed_byte_profile' => (self::REVIEWED[$doc['resource']] ?? null) === $doc['sha256']];
                }
                if ($dryRun) {
                    return $payload;
                }
                $published = $journal->publish($actor, $claim['id'], $payload, 'DOCUMENT_READ_REJECTED');
                if ($published['status'] !== 'completed') {
                    throw new RuntimeException('Publication rejected.');
                }

                return $published;
            });
        } catch (Throwable) {
            $payload = ['status' => 'rejected', 'version' => self::VERSION, 'request_id' => $requestId,
                'reason' => 'DOCUMENT_READ_REJECTED', 'eligible_for_paper' => false, 'execution_authorized' => false];

            return $dryRun ? $payload : $journal->publish($actor, $claim['id'], $payload, 'DOCUMENT_READ_REJECTED');
        }
    }

    private function enabled(): bool
    {
        return app(ResearchReadJournal::class)->enabled() && config('prediction_markets.documents_enabled') === true;
    }

    public function show(User $actor, string $requestId): array
    {
        app(ResearchReadJournal::class)->authorize($actor);
        if (! Str::isUuid($requestId)) {
            throw new RuntimeException('Explicit request required.');
        }
        $request = DB::table('pm_data_requests')->where('user_id', $actor->id)->where('request_id', strtolower($requestId))->sole();
        $inputs = json_decode($request->inputs, true, 32, JSON_THROW_ON_ERROR);
        if (($inputs['version'] ?? null) !== self::VERSION || ! hash_equals($request->fingerprint, hash('sha256', $request->inputs))) {
            throw new RuntimeException('Document request integrity mismatch.');
        }
        $result = DB::table('pm_data_results')->where('request_id', $request->id)->first();
        if (! $result) {
            return ['status' => 'pending_or_interrupted'];
        }
        if (! hash_equals($result->fingerprint, hash('sha256', $result->payload))) {
            throw new RuntimeException('Document result integrity mismatch.');
        }
        $payload = json_decode($result->payload, true, 32, JSON_THROW_ON_ERROR);
        foreach ($payload['documents'] ?? [] as $receipt) {
            $doc = DB::table('pm_documents')->where('user_id', $actor->id)->where('id', $receipt['document_id'])->sole();
            $body = base64_decode($doc->body_base64, true);
            if ($body === false || strlen($body) !== $doc->byte_count || ! hash_equals($doc->sha256, hash('sha256', $body))
                || $receipt['sha256'] !== $doc->sha256 || $receipt['source_uri'] !== $doc->source_uri || $receipt['resource'] !== $doc->resource
                // A slower earlier read can publish after another worker archived the same bytes.
                // Both retrievals must precede this publication; their relative order is unconstrained.
                || CarbonImmutable::parse($receipt['retrieved_at'])->gt(CarbonImmutable::parse($result->created_at))
                || CarbonImmutable::parse($doc->first_retrieved_at)->gt(CarbonImmutable::parse($result->created_at))) {
                throw new RuntimeException('Document byte integrity mismatch.');
            }
        }

        return $payload;
    }

    private function study(User $actor, int $id): array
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
            || ! hash_equals($row->study_input_fingerprint, hash('sha256', $row->study_inputs))
            || ($payload['input_fingerprint'] ?? null) !== $row->study_input_fingerprint
            || ($payload['snapshot_id'] ?? null) !== ($inputs['snapshot_id'] ?? null)) {
            throw new RuntimeException('Cost study required.');
        }

        return ['fingerprint' => $row->fingerprint, 'created_at' => $row->created_at, 'payload' => $payload, 'inputs' => $inputs];
    }

    private function binding(?array $study, array $documents, ?int $id): ?array
    {
        if ($study === null) {
            return null;
        }
        $byResource = array_column($documents, null, 'resource');
        $payload = $study['payload'];
        $terms = $byResource['cpi_terms'] ?? null;
        $referenceMatches = $terms !== null && ($payload['provenance']['series']['payload']['series']['contract_terms_url'] ?? null) === $terms['source_uri'];
        $feeReferenceMatches = isset($byResource['fee_schedule']) && ($payload['calculation']['schedule']['reviewed_source_references']['schedule'] ?? null) === $byResource['fee_schedule']['source_uri'];
        // The documented markdown representation is pinned separately from the human page reference.
        $roundingReferenceMatches = isset($byResource['fee_rounding']) && ($payload['calculation']['schedule']['reviewed_source_references']['rounding'] ?? null) === 'https://docs.kalshi.com/getting_started/fee_rounding';
        $reviewed = count($byResource) === 3;
        foreach ($byResource as $resource => $doc) {
            $reviewed = $reviewed && (self::REVIEWED[$resource] ?? null) === $doc['sha256'];
        }

        return ['cost_study_id' => $id, 'cost_study_fingerprint' => $study['fingerprint'],
            'cost_study_recorded_at' => CarbonImmutable::parse($study['created_at'])->format('Y-m-d\TH:i:s.u\Z'),
            'snapshot_id' => $payload['snapshot_id'], 'observation_id' => $payload['observation_id'],
            'snapshot_source_hash' => $study['inputs']['snapshot_source_hash'], 'snapshot_rules_hash' => $study['inputs']['snapshot_rules_hash'],
            'contract_reference_matches' => $referenceMatches, 'all_document_profiles_reviewed' => $reviewed,
            'fee_schedule_reference_matches' => $feeReferenceMatches, 'rounding_reference_matches' => $roundingReferenceMatches,
            'bound_hashes' => array_map(fn ($doc) => $doc['sha256'], $byResource),
            'binding_available_at' => CarbonImmutable::now('UTC')->format('Y-m-d\TH:i:s.u\Z'),
            'reasons' => array_values(array_filter([
                ! $referenceMatches ? 'CONTRACT_REFERENCE_NOT_BOUND' : null,
                ! $feeReferenceMatches || ! $roundingReferenceMatches ? 'FEE_REFERENCE_NOT_BOUND' : null,
                ! $reviewed ? 'DOCUMENT_SET_MISSING_OR_UNREVIEWED' : null,
                'SETTLEMENT_CONTINGENCIES_UNVERIFIED', 'FEE_APPLICABILITY_UNVERIFIED',
                'DOCUMENTS_NOT_AVAILABLE_AT_ORIGINAL_STUDY_TIME',
            ])),
        ];
    }
}
