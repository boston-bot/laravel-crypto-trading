<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** Immutable, bounded source candidates. This journal cannot approve vintage data or change a replay manifest. */
final class CpiReleaseArchive
{
    public const VERSION = 'bls_cpi_release_archive_candidates_v1';

    public function collect(User $actor, string $requestId, array $dates, bool $dryRun = false): array
    {
        $journal = app(ResearchReadJournal::class);
        $journal->authorize($actor);
        app(PredictionConfiguration::class)->validate();
        if (! $this->enabled()) {
            return ['status' => 'disabled'];
        }
        if (! Str::isUuid($requestId) || ! array_is_list($dates) || count($dates) < 1 || count($dates) > 12) {
            throw new RuntimeException('Explicit bounded release dates and UUID required.');
        }
        $sources = [];
        foreach ($dates as $date) {
            if (! is_string($date) || isset($sources[$date])) {
                throw new RuntimeException('Duplicate or invalid release date.');
            }
            $sources[$date] = CpiReleaseHttp::uri($date);
        }
        ksort($sources);
        $requestId = strtolower($requestId);
        $inputs = ['version' => self::VERSION, 'parser_version' => CpiReleaseParser::VERSION, 'sources' => $sources];
        $claim = $dryRun ? null : $journal->claim($actor, $requestId, $inputs);
        if ($claim && ! $claim['created']) {
            return $this->show($actor, $requestId);
        }
        try {
            $documents = [];
            foreach ($sources as $date => $uri) {
                $journal->authorize($actor);
                if (! $this->enabled()) {
                    throw new RuntimeException('CPI_RELEASE_GATES_CHANGED');
                }
                $document = app(CpiReleaseHttp::class)->get($date);
                $body = base64_decode($document['body_base64'], true);
                if ($document['source_uri'] !== $uri || $document['release_date'] !== $date || $body === false
                    || $document['resource'] !== 'bls_cpi_'.str_replace('-', '', $date)
                    || strlen($body) !== $document['bytes'] || ! hash_equals(hash('sha256', $body), $document['sha256'])) {
                    throw new RuntimeException('CPI_RELEASE_INTEGRITY_REJECTED');
                }
                $candidate = app(CpiReleaseParser::class)->parse($body, $date, CarbonImmutable::parse($document['retrieved_at']));
                $documents[] = $document + ['candidate' => $candidate];
            }

            return DB::transaction(function () use ($journal, $actor, $requestId, $claim, $inputs, $documents, $dryRun): array {
                $journal->authorize($actor, true);
                if (! $this->enabled()) {
                    throw new RuntimeException('CPI_RELEASE_GATES_CHANGED');
                }
                $receipts = [];
                foreach ($documents as $doc) {
                    if (CarbonImmutable::parse($doc['retrieved_at'])->isFuture()) {
                        throw new RuntimeException('CPI_RELEASE_CHRONOLOGY_REJECTED');
                    }
                    $id = null;
                    if (! $dryRun) {
                        $prior = DB::table('pm_documents')->where('user_id', $actor->id)->where('resource', $doc['resource'])->where('sha256', $doc['sha256'])->first();
                        if ($prior && ($prior->source_uri !== $doc['source_uri'] || $prior->body_base64 !== $doc['body_base64'] || $prior->byte_count !== $doc['bytes'])) {
                            throw new RuntimeException('CPI_RELEASE_INTEGRITY_REJECTED');
                        }
                        $id = $prior?->id ?? DB::table('pm_documents')->insertGetId(['user_id' => $actor->id,
                            'resource' => $doc['resource'], 'source_uri' => $doc['source_uri'], 'sha256' => $doc['sha256'],
                            'byte_count' => $doc['bytes'], 'body_base64' => $doc['body_base64'],
                            'first_retrieved_at' => CarbonImmutable::parse($doc['retrieved_at'])->format('Y-m-d H:i:s.u')]);
                    }
                    unset($doc['body_base64']);
                    $receipts[] = ['document_id' => $id, ...$doc];
                }
                $payload = ['status' => $dryRun ? 'dry_run' : 'completed', 'version' => self::VERSION,
                    'parser_version' => CpiReleaseParser::VERSION, 'request_id' => $requestId,
                    'input_fingerprint' => hash('sha256', json_encode($inputs, JSON_THROW_ON_ERROR)),
                    'documents' => $receipts, 'historical_replay_qualified' => false,
                    'eligible_for_paper' => false, 'execution_authorized' => false];
                if ($dryRun) {
                    return $payload;
                }
                $published = $journal->publish($actor, $claim['id'], $payload, 'CPI_RELEASE_ARCHIVE_REJECTED');
                if ($published['status'] !== 'completed') {
                    throw new RuntimeException('CPI_RELEASE_GATES_CHANGED');
                }

                return $published;
            });
        } catch (Throwable $error) {
            $reason = in_array($error->getMessage(), ['CPI_RELEASE_ACCESS_DENIED', 'CPI_RELEASE_RATE_LIMITED',
                'CPI_RELEASE_UNAVAILABLE', 'CPI_RELEASE_FORMAT_REJECTED', 'CPI_RELEASE_PARSE_REJECTED',
                'CPI_RELEASE_CHRONOLOGY_REJECTED', 'CPI_RELEASE_PERIOD_REJECTED',
                'CPI_RELEASE_INTEGRITY_REJECTED', 'CPI_RELEASE_GATES_CHANGED'], true) ? $error->getMessage() : 'CPI_RELEASE_ARCHIVE_REJECTED';
            $payload = ['status' => 'rejected', 'version' => self::VERSION, 'request_id' => $requestId,
                'reason' => $reason, 'historical_replay_qualified' => false, 'eligible_for_paper' => false, 'execution_authorized' => false];

            return $dryRun ? $payload : $journal->publish($actor, $claim['id'], $payload, 'CPI_RELEASE_ARCHIVE_REJECTED');
        }
    }

    /** Offline, scoped byte and receipt review; no network and no currently open gate required. */
    public function show(User $actor, string $requestId): array
    {
        $result = app(ResearchReadJournal::class)->review($actor, $requestId, self::VERSION);
        if (($result['status'] ?? null) !== 'completed') {
            return $result;
        }
        $request = DB::table('pm_data_requests')->where('user_id', $actor->id)->where('request_id', strtolower($requestId))->sole();
        $inputs = json_decode($request->inputs, true, 32, JSON_THROW_ON_ERROR);
        $published = CarbonImmutable::parse(DB::table('pm_data_results')->where('request_id', $request->id)->value('created_at'));
        if (! hash_equals($result['input_fingerprint'], $request->fingerprint) || count($result['documents']) !== count($inputs['sources'])) {
            throw new RuntimeException('CPI_RELEASE_INTEGRITY_REJECTED');
        }
        foreach ($result['documents'] as $receipt) {
            $doc = DB::table('pm_documents')->where('user_id', $actor->id)->where('id', $receipt['document_id'])->sole();
            $body = base64_decode($doc->body_base64, true);
            if ($body === false || strlen($body) !== $doc->byte_count || $receipt['bytes'] !== $doc->byte_count
                || ! hash_equals($doc->sha256, hash('sha256', $body)) || $receipt['sha256'] !== $doc->sha256
                || $receipt['resource'] !== $doc->resource || $receipt['source_uri'] !== $doc->source_uri
                || ($inputs['sources'][$receipt['release_date']] ?? null) !== $doc->source_uri
                || CarbonImmutable::parse($receipt['retrieved_at'])->gt($published)
                || CarbonImmutable::parse($doc->first_retrieved_at)->gt($published)) {
                throw new RuntimeException('CPI_RELEASE_INTEGRITY_REJECTED');
            }
        }

        return $result;
    }

    public function enabled(): bool
    {
        return app(ResearchReadJournal::class)->enabled() && config('prediction_markets.cpi_release_archives_enabled') === true;
    }
}
