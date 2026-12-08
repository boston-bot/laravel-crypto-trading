<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** Local public-document archive only. No parser, URL in a file, or model can grant authority. */
final class KalshiLocalDocumentArchive
{
    public const VERSION = 'kalshi_local_document_import_v1';

    public function import(User $actor, string $requestId, array $files, bool $dryRun = false): array
    {
        $journal = app(ResearchReadJournal::class);
        $journal->authorize($actor);
        app(PredictionConfiguration::class)->validate();
        if (! $this->enabled()) {
            return ['status' => 'disabled'];
        }
        if (! Str::isUuid($requestId) || $files === [] || count($files) > 7 || array_is_list($files)) {
            throw new RuntimeException('Explicit document packet required.');
        }
        ksort($files, SORT_STRING);
        $documents = [];
        $total = 0;
        foreach ($files as $resource => $path) {
            if (! is_string($resource) || ! is_string($path)) {
                throw new RuntimeException('Explicit document file required.');
            }
            $document = app(KalshiLocalDocument::class)->read($resource, $path);
            $total += $document['bytes'];
            if ($total > 16 * 1024 * 1024) {
                throw new RuntimeException('Document packet too large.');
            }
            $documents[] = $document;
        }
        $requestId = strtolower($requestId);
        // No private paths or caller-supplied historical timestamps enter the journal.
        $inputs = ['version' => self::VERSION, 'profiles_version' => KalshiLocalDocument::VERSION,
            'reviewed_hashes' => KalshiLocalDocument::HASHES,
            'documents' => array_map(fn ($doc) => array_intersect_key($doc, array_flip(['resource', 'source_uri', 'sha256', 'bytes'])), $documents)];
        $claim = $dryRun ? null : $journal->claim($actor, $requestId, $inputs);
        if ($claim && ! $claim['created']) {
            return $claim['result'];
        }
        try {
            return DB::transaction(function () use ($journal, $actor, $requestId, $claim, $inputs, $documents, $dryRun): array {
                $journal->authorize($actor, true);
                if (! $this->enabled()) {
                    throw new RuntimeException('Import gates changed.');
                }
                $receipts = [];
                foreach ($documents as $doc) {
                    if (CarbonImmutable::parse($doc['imported_at'])->isFuture()) {
                        throw new RuntimeException('Import clock regressed.');
                    }
                    $id = null;
                    if (! $dryRun) {
                        $prior = DB::table('pm_documents')->where('user_id', $actor->id)->where('resource', $doc['resource'])->where('sha256', $doc['sha256'])->first();
                        if ($prior && ($prior->body_base64 !== $doc['body_base64'] || $prior->source_uri !== $doc['source_uri'] || $prior->byte_count !== $doc['bytes'])) {
                            throw new RuntimeException('Document integrity mismatch.');
                        }
                        $id = $prior?->id ?? DB::table('pm_documents')->insertGetId(['user_id' => $actor->id,
                            'resource' => $doc['resource'], 'source_uri' => $doc['source_uri'], 'sha256' => $doc['sha256'],
                            'byte_count' => $doc['bytes'], 'body_base64' => $doc['body_base64'],
                            'first_retrieved_at' => CarbonImmutable::parse($doc['imported_at'])->format('Y-m-d H:i:s.u')]);
                    }
                    unset($doc['body_base64']);
                    $receipts[] = ['document_id' => $id, ...$doc];
                }
                $payload = ['status' => $dryRun ? 'dry_run' : 'completed', 'version' => self::VERSION,
                    'profiles_version' => KalshiLocalDocument::VERSION, 'request_id' => $requestId,
                    'input_fingerprint' => hash('sha256', json_encode($inputs, JSON_THROW_ON_ERROR)), 'documents' => $receipts,
                    'source_authenticity_verified' => false, 'rules_semantics_verified' => false,
                    'fee_applicability_verified' => false, 'eligible_for_paper' => false, 'execution_authorized' => false];
                if ($dryRun) {
                    return $payload;
                }
                $result = $journal->publish($actor, $claim['id'], $payload, 'DOCUMENT_IMPORT_REJECTED');
                if ($result['status'] !== 'completed') {
                    throw new RuntimeException('Import publication rejected.');
                }

                return $result;
            });
        } catch (Throwable) {
            $payload = ['status' => 'rejected', 'version' => self::VERSION, 'request_id' => $requestId,
                'reason' => 'DOCUMENT_IMPORT_REJECTED', 'eligible_for_paper' => false, 'execution_authorized' => false];

            return $dryRun ? $payload : $journal->publish($actor, $claim['id'], $payload, 'DOCUMENT_IMPORT_REJECTED');
        }
    }

    public function show(User $actor, string $requestId): array
    {
        $result = app(ResearchReadJournal::class)->review($actor, $requestId, self::VERSION);
        if (($result['status'] ?? null) === 'completed') {
            $published = DB::table('pm_data_results as r')->join('pm_data_requests as q', 'q.id', '=', 'r.request_id')
                ->where('q.user_id', $actor->id)->where('q.request_id', strtolower($requestId))->value('r.created_at');
            foreach ($result['documents'] as $receipt) {
                $this->bytes($actor, $receipt, CarbonImmutable::parse($published));
            }
        }

        return $result;
    }

    public function bytes(User $actor, array $receipt, ?CarbonImmutable $publishedAt = null): string
    {
        app(ResearchReadJournal::class)->authorize($actor);
        $doc = DB::table('pm_documents')->where('user_id', $actor->id)->where('id', $receipt['document_id'])->sole();
        $body = base64_decode($doc->body_base64, true);
        if ($body === false || strlen($body) !== $doc->byte_count || $receipt['bytes'] !== $doc->byte_count
            || ! hash_equals($doc->sha256, hash('sha256', $body)) || $receipt['sha256'] !== $doc->sha256
            || $receipt['resource'] !== $doc->resource || $receipt['source_uri'] !== $doc->source_uri
            || ($publishedAt !== null && (CarbonImmutable::parse($doc->first_retrieved_at)->gt($publishedAt)
                || CarbonImmutable::parse($receipt['imported_at'])->gt($publishedAt)))) {
            throw new RuntimeException('Document integrity mismatch.');
        }

        return $body;
    }

    public function enabled(): bool
    {
        return app(ResearchReadJournal::class)->enabled() && config('prediction_markets.document_imports_enabled') === true;
    }
}
