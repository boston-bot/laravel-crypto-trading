<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

use App\Models\Kalshi\KalshiConnection;
use App\Models\User;
use App\Support\Mcp\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use ReflectionClass;
use RuntimeException;

/** Manual prospective research and appended reviews, using existing immutable journals, never qualification bypass for orders. */
final class ProspectiveResearch
{
    public const VERSION = 'cpi_provisional_prospective_study_v1';

    public function register(User $actor, string $request, int $connection, int $decision, bool $accept, bool $dryRun = false): array
    {
        $this->authorize($actor);
        if (! $accept || min($connection, $decision) < 1) {
            throw new RuntimeException('Explicit provisional acceptance and trace required.');
        }
        $this->connection($actor, $connection, true);
        $note = DB::table('kalshi_decision_records')->where('id', $decision)->where('connection_id', $connection)->where('actor_id', $actor->id)->sole();
        $payload = json_decode(Crypt::decryptString($note->payload), true, 32, JSON_THROW_ON_ERROR);
        if (! hash_equals($note->fingerprint, hash('sha256', json_encode([$connection, $actor->id, $payload], JSON_THROW_ON_ERROR)))) {
            throw new RuntimeException('Owner trace integrity mismatch.');
        }
        // The note is evidence only. Explicit command acceptance, role and gates authorize registration.
        $inputs = ['version' => self::VERSION, 'operation' => 'register', 'connection_id' => $connection,
            'decision_id' => $decision, 'decision_fingerprint' => $note->fingerprint, 'accept_provisional' => true];

        return $this->write($actor, $request, $inputs, function () use ($actor, $connection): array {
            $this->connection($actor, $connection, true);

            return ['operation' => 'register', 'connection_id' => $connection,
                'registered_at' => $this->now()->format('Y-m-d\TH:i:s.u\Z'),
                'method_fingerprint' => $this->methodFingerprint(),
                'policy' => ProvisionalProjection::policy(config('prediction_markets.kalshi_fee_model'))];
        }, $dryRun);
    }

    public function capture(User $actor, string $request, string $study, int $snapshotId, ?int $evidenceId, bool $dryRun = false): array
    {
        $this->authorize($actor);
        $registration = $this->study($actor, $study, true);
        if (! hash_equals($registration['method_fingerprint'], $this->methodFingerprint())) {
            throw new RuntimeException('Study implementation changed; register a new study.');
        }
        $record = DB::table('pm_snapshots as s')->join('pm_markets as m', 'm.id', '=', 's.market_id')
            ->where('m.user_id', $actor->id)->where('s.id', $snapshotId)->select('s.*', 'm.provider', 'm.external_id')->sole();
        if ($record->provider !== 'kalshi_public_cpi_v1' || ! preg_match('/^KXCPI-\d{2}(?:JAN|FEB|MAR|APR|MAY|JUN|JUL|AUG|SEP|OCT|NOV|DEC)-[A-Z0-9.\-]+$/D', $record->external_id)) {
            throw new RuntimeException('Only real public CPI research snapshots are supported.');
        }
        $snapshot = MarketSnapshot::from(json_decode($record->payload, true, 32, JSON_THROW_ON_ERROR), CarbonImmutable::parse($record->retrieved_at));
        if (! hash_equals($snapshot->hash, $record->source_hash)
            || ! hash_equals($record->rules_hash, hash('sha256', json_encode($snapshot->payload['rules'], JSON_THROW_ON_ERROR)))) {
            throw new RuntimeException('Snapshot integrity mismatch.');
        }
        $evidence = $evidenceId === null ? null : DB::table('pm_evidence')->where('id', $evidenceId)->where('user_id', $actor->id)->where('provider', 'bls_cpi_current_v1')->sole();
        $data = $evidence ? json_decode($evidence->payload, true, 32, JSON_THROW_ON_ERROR) : null;
        if ($evidence && (! hash_equals($evidence->fingerprint, hash('sha256', json_encode([false, $evidence->source_hash, $data], JSON_THROW_ON_ERROR)))
            || ($data['synthetic'] ?? null) !== false || ($data['available_at'] ?? null) !== CarbonImmutable::parse($evidence->available_at)->format('Y-m-d\TH:i:s.u\Z'))) {
            throw new RuntimeException('Evidence integrity mismatch.');
        }
        $inputs = ['version' => self::VERSION, 'operation' => 'capture', 'study' => strtolower($study),
            'study_fingerprint' => $registration['record_fingerprint'], 'snapshot_id' => $snapshotId,
            'snapshot_source_hash' => $record->source_hash, 'rules_hash' => $record->rules_hash,
            'evidence_id' => $evidenceId, 'evidence_fingerprint' => $evidence?->fingerprint];

        return $this->write($actor, $request, $inputs, function () use ($actor, $registration, $record, $snapshot, $evidence, $data): array {
            $this->connection($actor, $registration['connection_id'], true);
            $now = $this->now();
            if ($now->lessThan(CarbonImmutable::parse($registration['registered_at']))
                || ($evidence && (CarbonImmutable::parse($evidence->available_at)->greaterThan($now) || CarbonImmutable::parse($evidence->retrieved_at)->greaterThan($now)))) {
                throw new RuntimeException('Future or pre-registration capture refused.');
            }

            return ['operation' => 'capture', 'connection_id' => $registration['connection_id'],
                'projection' => app(ProvisionalProjection::class)->project($snapshot, $data, $registration['policy'], $now,
                    CarbonImmutable::parse($record->retrieved_at), $evidence ? CarbonImmutable::parse($evidence->retrieved_at) : null),
                'frozen_inputs' => ['snapshot' => $snapshot->payload, 'snapshot_source_hash' => $record->source_hash,
                    'quote_retrieved_at' => CarbonImmutable::parse($record->retrieved_at)->format('Y-m-d\TH:i:s.u\Z'),
                    'evidence' => $data, 'evidence_source_hash' => $evidence?->source_hash,
                    'evidence_retrieved_at' => $evidence ? CarbonImmutable::parse($evidence->retrieved_at)->format('Y-m-d\TH:i:s.u\Z') : null]];
        }, $dryRun);
    }

    public function retrospective(User $actor, string $request, string $originalRequest, string $note, ?string $declaredSourceAt = null, bool $dryRun = false): array
    {
        $this->authorize($actor);
        if (trim($note) === '' || strlen($note) > 6000 || ($declaredSourceAt !== null
            && (! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D', $declaredSourceAt)
                || CarbonImmutable::parse($declaredSourceAt)->format('Y-m-d\TH:i:s\Z') !== $declaredSourceAt
                || CarbonImmutable::parse($declaredSourceAt)->isFuture()))) {
            throw new RuntimeException('Bounded review and nonfuture optional source time required.');
        }
        $original = $this->show($actor, $originalRequest);
        if (($original['status'] ?? null) !== 'completed' || ($original['operation'] ?? null) !== 'capture') {
            throw new RuntimeException('Original completed prospective capture required.');
        }
        $sourceAt = $declaredSourceAt === null ? null : CarbonImmutable::parse($declaredSourceAt)->utc()->format('Y-m-d\TH:i:s.u\Z');
        $inputs = ['version' => self::VERSION, 'operation' => 'retrospective', 'study' => $original['inputs']['study'],
            'original_request' => strtolower($originalRequest), 'original_fingerprint' => $original['record_fingerprint'],
            'note_fingerprint' => hash('sha256', $note), 'declared_source_at' => $sourceAt];

        return $this->write($actor, $request, $inputs, function () use ($original, $note, $sourceAt): array {
            return ['operation' => 'retrospective', 'connection_id' => $original['connection_id'],
                'original_forecast_as_of' => $original['projection']['as_of'],
                'new_information_recorded_at' => $this->now()->format('Y-m-d\TH:i:s.u\Z'),
                'declared_source_at' => $sourceAt, 'source_time_basis' => 'owner_supplied_not_original_availability',
                'review_note_encrypted' => Crypt::encryptString($note), 'original_unchanged' => true,
                'review_is_qualification_or_execution' => false];
        }, $dryRun);
    }

    public function show(User $actor, string $request): array
    {
        $result = app(ResearchReadJournal::class)->review($actor, $request, self::VERSION);
        if (($result['status'] ?? null) !== 'completed') {
            return $result;
        }
        $row = DB::table('pm_data_results as r')->join('pm_data_requests as q', 'q.id', '=', 'r.request_id')
            ->where('q.user_id', $actor->id)->where('q.request_id', strtolower($request))->select('r.*', 'q.inputs as request_inputs', 'q.fingerprint as request_fingerprint')->sole();
        $inputs = json_decode($row->request_inputs, true, 32, JSON_THROW_ON_ERROR);
        if (($result['input_fingerprint'] ?? null) !== $row->request_fingerprint || ($result['inputs'] ?? null) !== $inputs) {
            throw new RuntimeException('Provisional record binding mismatch.');
        }
        $this->connection($actor, $result['connection_id'], false);
        $result['record_fingerprint'] = $row->fingerprint;

        return $result;
    }

    private function study(User $actor, string $request, bool $active): array
    {
        $study = $this->show($actor, $request);
        if (($study['status'] ?? null) !== 'completed' || ($study['operation'] ?? null) !== 'register') {
            throw new RuntimeException('Registered prospective study required.');
        }
        $this->connection($actor, $study['connection_id'], $active);

        return $study;
    }

    private function write(User $actor, string $request, array $inputs, callable $build, bool $dry): array
    {
        if (! Str::isUuid($request)) {
            throw new RuntimeException('Explicit prospective request UUID required.');
        }
        $journal = app(ResearchReadJournal::class);
        $claim = $dry ? null : $journal->claim($actor, $request, $inputs);
        if ($claim && ! $claim['created']) {
            return $this->show($actor, $request);
        }

        return DB::transaction(function () use ($actor, $request, $inputs, $build, $dry, $journal, $claim): array {
            $this->authorize($actor, true);
            $body = $build();
            $this->authorize($actor);
            $payload = ['status' => $dry ? 'dry_run' : 'completed', 'version' => self::VERSION, 'request_id' => strtolower($request),
                'input_fingerprint' => hash('sha256', json_encode($inputs, JSON_THROW_ON_ERROR)), 'inputs' => $inputs,
                'recorded_at' => $this->now()->format('Y-m-d\TH:i:s.u\Z'), ...$body,
                'qualification_verified' => false, 'eligible_for_paper' => false, 'execution_authorized' => false];
            if ($dry) {
                return $payload;
            }
            $journal->publish($actor, $claim['id'], $payload, 'PROVISIONAL_RESEARCH_REJECTED');

            return $this->show($actor, $request);
        });
    }

    private function authorize(User $actor, bool $lock = false): void
    {
        app(ResearchReadJournal::class)->authorize($actor, $lock);
        app(PredictionConfiguration::class)->validate();
        if (! app(ResearchReadJournal::class)->enabled() || config('prediction_markets.prospective_research_enabled') !== true) {
            throw new RuntimeException('Provisional prospective research disabled.');
        }
    }

    private function connection(User $actor, int $id, bool $active): void
    {
        $c = KalshiConnection::whereKey($id)->where('user_id', $actor->id)->sole();
        if ($active && ($c->state !== 'bound' || $c->environment !== 'production')) {
            throw new RuntimeException('Owned bound production research connection required.');
        }
    }

    private function methodFingerprint(): string
    {
        $files = array_map(fn ($class) => hash_file('sha256', (new ReflectionClass($class))->getFileName()),
            [self::class, ProvisionalProjection::class, CpiBaseline::class, KalshiFillFees::class, BinaryEconomics::class, MarketSnapshot::class, Decimal::class]);

        return hash('sha256', json_encode([$files, PHP_VERSION, hash_file('sha256', base_path('composer.lock'))], JSON_THROW_ON_ERROR));
    }

    private function now(): CarbonImmutable
    {
        return CarbonImmutable::now('UTC');
    }
}
