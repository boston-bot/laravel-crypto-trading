<?php

namespace Tests\Feature\PredictionMarkets;

use App\Models\User;
use App\Services\PredictionMarkets\CpiReleaseArchive;
use App\Services\PredictionMarkets\CpiReleaseHttp;
use App\Services\PredictionMarkets\CpiReleaseParser;
use App\Services\PredictionMarkets\ResearchReadJournal;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\RecordsNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\CpiReleaseFixture as Fixture;
use Tests\TestCase;

class CpiReleaseArchiveTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-07T20:00:00.123456Z'));
        $this->actor = User::factory()->create();
        config(['mcp.operator_emails' => [$this->actor->email], 'prediction_markets.enabled' => true,
            'prediction_markets.market_observations_enabled' => true, 'prediction_markets.cpi_release_archives_enabled' => true]);
        $this->fake();
    }

    private function fake(?string $body = null, int $status = 200, string $type = 'text/html; charset=UTF-8'): void
    {
        Http::swap((new Factory)->preventStrayRequests());
        Http::fake(['www.bls.gov/news.release/archives/*' => Http::response($body ?? Fixture::html(), $status, ['Content-Type' => $type])]);
    }

    private function collect(?string $request = null, array $dates = ['2025-02-12'], bool $dry = false): array
    {
        return app(CpiReleaseArchive::class)->collect($this->actor, $request ?? (string) Str::uuid(), $dates, $dry);
    }

    public function test_exact_archive_bytes_actual_receipts_and_offline_review_never_qualify_replay(): void
    {
        $id = (string) Str::uuid();
        $first = $this->collect($id);
        $this->assertSame('completed', $first['status']);
        $this->assertSame($first, $this->collect(strtoupper($id)));
        Http::assertSentCount(1);
        $doc = DB::table('pm_documents')->sole();
        $this->assertSame(Fixture::html(), base64_decode($doc->body_base64, true));
        $this->assertSame(hash('sha256', Fixture::html()), $doc->sha256);
        $this->assertSame(strlen(Fixture::html()), $doc->byte_count);
        $this->assertSame(CpiReleaseHttp::uri('2025-02-12'), $doc->source_uri);
        $candidate = $first['documents'][0]['candidate'];
        $this->assertSame('2026-12-07T20:00:00.123456Z', $candidate['available_at']);
        $this->assertNull($candidate['historical_available_at']);
        foreach (['historical_replay_qualified', 'eligible_for_paper', 'execution_authorized'] as $flag) {
            $this->assertFalse($first[$flag]);
            $this->assertFalse($candidate[$flag]);
        }
        $this->assertArrayNotHasKey('body_base64', $first['documents'][0]);
        config(['prediction_markets.enabled' => false, 'prediction_markets.cpi_release_archives_enabled' => false]);
        $this->assertSame($first, app(CpiReleaseArchive::class)->show($this->actor, $id));
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r->url() === $doc->source_uri && $r->method() === 'GET' && ! $r->hasHeader('Authorization') && ! $r->hasHeader('Cookie'));
        foreach (['pm_evidence', 'pm_forecasts', 'pm_replay_experiments', 'pm_replay_results', 'pm_paper_orders', 'mcp_execution_intents', 'mcp_paper_sim_orders'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_new_reads_preserve_receipts_and_changed_bytes_as_distinct_unqualified_versions(): void
    {
        $first = $this->collect();
        $this->travel(1)->minutes();
        $second = $this->collect();
        $this->assertSame($first['documents'][0]['document_id'], $second['documents'][0]['document_id']);
        $this->assertNotSame($first['documents'][0]['retrieved_at'], $second['documents'][0]['retrieved_at']);
        $this->assertDatabaseCount('pm_documents', 1);
        $this->fake(str_replace('0.5 percent', '0.6 percent', Fixture::html()));
        $third = $this->collect();
        $this->assertNotSame($second['documents'][0]['document_id'], $third['documents'][0]['document_id']);
        $this->assertSame('0.6', $third['documents'][0]['candidate']['headline_value']);
        $this->assertDatabaseCount('pm_documents', 2);
        $this->assertDatabaseCount('pm_data_requests', 3);
        $this->assertDatabaseCount('pm_data_results', 3);
    }

    #[DataProvider('badResponses')]
    public function test_provider_failures_do_not_retry_follow_redirects_or_publish_source_bytes(int $status, string $type, string $body, string $reason): void
    {
        $this->fake($body, $status, $type);
        $id = (string) Str::uuid();
        $result = $this->collect($id);
        $this->assertSame('rejected', $result['status']);
        $this->assertSame($reason, $result['reason']);
        $this->assertStringNotContainsString('private-debug', json_encode($result));
        $this->assertSame($result, $this->collect($id));
        $this->assertDatabaseCount('pm_documents', 0);
        $this->assertDatabaseCount('pm_data_requests', 1);
        $this->assertDatabaseCount('pm_data_results', 1);
        Http::assertSentCount(1);
    }

    public static function badResponses(): array
    {
        return [[403, 'text/html', 'private-debug denied', 'CPI_RELEASE_ACCESS_DENIED'],
            [429, 'text/html', 'private-debug limited', 'CPI_RELEASE_RATE_LIMITED'],
            [302, 'text/html', 'private-debug redirect', 'CPI_RELEASE_UNAVAILABLE'],
            [206, 'text/html', 'private-debug partial', 'CPI_RELEASE_UNAVAILABLE'],
            [503, 'text/html', 'private-debug failed', 'CPI_RELEASE_UNAVAILABLE'],
            [200, 'application/json', '{"private-debug":true}', 'CPI_RELEASE_FORMAT_REJECTED'],
            [200, 'text/html', '<html>private-debug denied</html>', 'CPI_RELEASE_PARSE_REJECTED'],
            [200, 'text/html', '', 'CPI_RELEASE_FORMAT_REJECTED']];
    }

    public function test_partial_packet_and_oversize_responses_leave_no_documents(): void
    {
        Http::swap((new Factory)->preventStrayRequests());
        Http::fake([CpiReleaseHttp::uri('2025-02-12') => Http::response(Fixture::html(), 200, ['Content-Type' => 'text/html']),
            CpiReleaseHttp::uri('2025-04-10') => Http::response('denied', 403)]);
        $result = $this->collect(null, ['2025-04-10', '2025-02-12']);
        $this->assertSame('CPI_RELEASE_ACCESS_DENIED', $result['reason']);
        $this->assertDatabaseCount('pm_documents', 0);
        Http::assertSentCount(2);
        $this->fake(str_repeat('x', CpiReleaseHttp::MAX_BYTES + 1));
        $this->assertSame('CPI_RELEASE_FORMAT_REJECTED', $this->collect()['reason']);
        $this->assertDatabaseCount('pm_documents', 0);
    }

    public function test_disabled_invalid_flags_dry_run_and_revocation_at_publication_have_no_partial_writes(): void
    {
        config(['prediction_markets.cpi_release_archives_enabled' => false]);
        $this->assertSame(['status' => 'disabled'], $this->collect());
        Http::assertNothingSent();
        config(['prediction_markets.cpi_release_archives_enabled' => 'true']);
        try {
            $this->collect();
            $this->fail('String gate accepted');
        } catch (RuntimeException) {
            $this->addToAssertionCount(1);
        }
        config(['prediction_markets.cpi_release_archives_enabled' => true]);
        $this->assertSame('dry_run', $this->collect(null, ['2025-02-12'], true)['status']);
        $this->assertDatabaseCount('pm_documents', 0);
        $this->assertDatabaseCount('pm_data_requests', 0);
        Http::swap((new Factory)->preventStrayRequests());
        Http::fake(function () {
            config(['prediction_markets.cpi_release_archives_enabled' => false]);

            return Http::response(Fixture::html(), 200, ['Content-Type' => 'text/html']);
        });
        $this->assertSame('CPI_RELEASE_GATES_CHANGED', $this->collect()['reason']);
        $this->assertDatabaseCount('pm_documents', 0);
        $this->assertDatabaseCount('pm_data_results', 1);
    }

    public function test_transport_failure_is_sanitized_and_unauthorized_requests_never_fetch(): void
    {
        Http::swap((new Factory)->preventStrayRequests());
        Http::fake(fn () => throw new ConnectionException('private-debug secret'));
        $result = $this->collect();
        $this->assertSame('CPI_RELEASE_UNAVAILABLE', $result['reason']);
        $this->assertStringNotContainsString('secret', json_encode($result));
        $this->assertDatabaseCount('pm_documents', 0);
        $this->fake();
        config(['mcp.operator_emails' => []]);
        try {
            $this->collect();
            $this->fail('Unauthorized source read allowed');
        } catch (AuthorizationException) {
            Http::assertNothingSent();
        }
    }

    public function test_authorization_loss_during_fetch_prevents_publication_and_further_calls(): void
    {
        Http::swap((new Factory)->preventStrayRequests());
        Http::fake(function () {
            config(['mcp.operator_emails' => []]);

            return Http::response(Fixture::html(), 200, ['Content-Type' => 'text/html']);
        });
        $result = $this->collect(null, ['2025-02-12', '2025-04-10']);
        $this->assertSame('rejected', $result['status']);
        $this->assertDatabaseCount('pm_documents', 0);
        Http::assertSentCount(1);
    }

    #[DataProvider('badDates')]
    public function test_unbounded_duplicate_future_and_injected_dates_are_rejected_before_network(array $dates): void
    {
        $this->expectException(RuntimeException::class);
        try {
            $this->collect(null, $dates);
        } finally {
            Http::assertNothingSent();
            $this->assertDatabaseCount('pm_data_requests', 0);
        }
    }

    public static function badDates(): array
    {
        return [[[]], [['2025-02-12', '2025-02-12']], [['2025-02-30']], [['2026-12-08']], [['2019-01-01']],
            [['https://private.example/secret']], [['2025-02-12?token=secret']], [[20250212]], [array_fill(0, 13, '2025-02-12')]];
    }

    public function test_changed_inputs_and_interrupted_claims_cannot_replay_an_old_request(): void
    {
        $id = (string) Str::uuid();
        app(ResearchReadJournal::class)->claim($this->actor, $id, ['version' => CpiReleaseArchive::VERSION,
            'parser_version' => CpiReleaseParser::VERSION, 'sources' => ['2025-02-12' => CpiReleaseHttp::uri('2025-02-12')]]);
        $this->assertSame(['status' => 'pending_or_interrupted'], $this->collect($id));
        Http::assertNothingSent();
        $this->expectException(RuntimeException::class);
        $this->collect($id, ['2025-04-10']);
    }

    public function test_another_operator_cannot_review_owned_receipts_or_source_bytes(): void
    {
        $id = (string) Str::uuid();
        $this->collect($id);
        $other = User::factory()->create();
        config(['mcp.operator_emails' => [$this->actor->email, $other->email]]);
        $this->expectException(RecordsNotFoundException::class);
        app(CpiReleaseArchive::class)->show($other, $id);
    }

    public function test_cli_is_explicit_and_review_works_after_gates_close(): void
    {
        $args = ['--actor' => $this->actor->id, '--request' => (string) Str::uuid()];
        $this->artisan('prediction:release-archive', ['action' => 'collect'] + $args)->assertFailed();
        $this->artisan('prediction:release-archive', ['action' => 'collect', '--date' => ['2025-02-12'], '--dry-run' => true] + $args)->assertSuccessful();
        $this->assertDatabaseCount('pm_data_requests', 0);
        $this->artisan('prediction:release-archive', ['action' => 'collect', '--date' => ['2025-02-12']] + $args)->assertSuccessful();
        config(['prediction_markets.enabled' => false, 'prediction_markets.cpi_release_archives_enabled' => false]);
        $this->artisan('prediction:release-archive', ['action' => 'show'] + $args)->assertSuccessful();
        $this->artisan('prediction:release-archive', ['action' => 'show', '--date' => ['2025-02-12']] + $args)->assertFailed();
    }
}
