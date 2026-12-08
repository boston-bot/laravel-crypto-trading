<?php

namespace Tests\Feature\PredictionMarkets;

use App\Models\Kalshi\KalshiConnection;
use App\Models\User;
use App\Services\Kalshi\KalshiDecisionHistory;
use App\Services\Kalshi\KalshiMonitoring;
use App\Services\Kalshi\KalshiPortfolio;
use App\Services\Kalshi\KalshiSigner;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class KalshiMonitoringTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;

    private string $pem = '';

    private string $keyId = 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee';

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
        CarbonImmutable::setTestNow('2026-12-06T20:00:00Z');
        $this->actor = User::factory()->create();
        config(['mcp.operator_emails' => [$this->actor->email], 'kalshi.account_reads_enabled' => true]);
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_ED25519]);
        openssl_pkey_export($key, $this->pem);
        $this->fake(fn ($request) => Http::response($this->body(parse_url($request->url(), PHP_URL_PATH))));
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function fake(callable $callback): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake($callback);
    }

    private function body(string $path): array
    {
        return match (basename($path)) {
            'balance' => ['balance_dollars' => '25.0000', 'portfolio_value_dollars' => '0.0000', 'updated_ts' => '1796587199'],
            'positions' => ['market_positions' => [], 'event_positions' => [], 'cursor' => ''],
            'orders' => ['orders' => [], 'cursor' => ''],
            'fills' => ['fills' => [], 'cursor' => ''],
            'settlements' => ['settlements' => [], 'cursor' => ''],
        };
    }

    private function bind(): KalshiConnection
    {
        return app(KalshiMonitoring::class)->bind($this->actor, 'production', $this->keyId, $this->pem);
    }

    private function fill(): array
    {
        return ['fill_id' => 'fill-1', 'order_id' => 'order-1', 'ticker' => 'KXCPI-TEST', 'exchange_index' => 0,
            'count_fp' => '1.00', 'yes_price_dollars' => '0.4000', 'no_price_dollars' => '0.6000',
            'fee_cost' => '0.0200', 'outcome_side' => 'yes', 'book_side' => 'bid', 'created_time' => '2026-12-06T19:59:00Z'];
    }

    public function test_binding_is_private_idempotent_and_distinct_between_environments(): void
    {
        $c = $this->bind();
        $this->assertSame($c->id, $this->bind()->id);
        $demo = app(KalshiMonitoring::class)->bind($this->actor, 'demo', $this->keyId, $this->pem);
        $this->assertNotSame($c->scope, $demo->scope);
        $raw = DB::table('kalshi_connections')->find($c->id);
        $this->assertStringNotContainsString('PRIVATE KEY', $raw->credentials);
        $this->assertStringNotContainsString($this->keyId, $raw->credentials);
        $this->assertArrayNotHasKey('credentials', $c->toArray());
        Http::assertSentCount(2);
        $this->assertDatabaseCount('mcp_connections', 0);
    }

    public function test_complete_sync_is_encrypted_scoped_read_only_and_request_idempotent(): void
    {
        $c = $this->bind();
        $request = Str::uuid()->toString();
        $report = app(KalshiMonitoring::class)->sync($this->actor, $c->id, $request);
        $this->assertTrue($report['fresh']);
        $this->assertSame('complete', $report['latest_status']);
        $this->assertFalse($report['execution_eligible']);
        $this->assertFalse($report['snapshot']['archived_history_complete']);
        $this->assertFalse($report['snapshot']['atomic_broker_snapshot']);
        $this->assertNull($report['snapshot']['broker_user_id_observed']);
        $this->assertSame('25.0000', $report['snapshot']['data']['balance']['available_balance']);
        $this->assertStringNotContainsString('available_balance', DB::table('kalshi_sync_results')->first()->payload);
        app(KalshiMonitoring::class)->sync($this->actor, $c->id, $request);
        Http::assertSentCount(7);
        $this->assertDatabaseCount('kalshi_sync_runs', 1);
        $this->assertDatabaseCount('kalshi_sync_results', 1);
        Http::assertNotSent(fn ($r) => $r->method() !== 'GET');
        $this->actingAs($this->actor)->get('/mcp/kalshi')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('25.0000')->assertDontSee($this->keyId)->assertDontSee('PRIVATE KEY');
    }

    public function test_failed_or_interrupted_read_retains_prior_positions_and_becomes_stale(): void
    {
        $c = $this->bind();
        $monitor = app(KalshiMonitoring::class);
        $prior = $monitor->sync($this->actor, $c->id, (string) Str::uuid());
        $this->fake(fn () => Http::response([], 503));
        $failed = $monitor->sync($this->actor, $c->id, (string) Str::uuid());
        $this->assertSame('unavailable', $failed['latest_status']);
        $this->assertFalse($failed['fresh']);
        $this->assertSame($prior['snapshot'], $failed['snapshot']);
        $this->assertSame([], $failed['position_changes']);
        $uuid = (string) Str::uuid();
        DB::table('kalshi_sync_runs')->insert(['connection_id' => $c->id, 'request_id' => $uuid, 'started_at' => now()]);
        $report = $monitor->sync($this->actor, $c->id, $uuid);
        $this->assertSame('in_progress_or_interrupted', $report['latest_status']);
        $this->assertFalse($report['fresh']);
        $this->assertSame($prior['snapshot'], $report['snapshot']);
    }

    public function test_disabled_reads_keep_status_and_local_disconnect_available(): void
    {
        $c = $this->bind();
        config(['kalshi.account_reads_enabled' => false]);
        $monitor = app(KalshiMonitoring::class);
        $this->assertSame('bound', $monitor->report($this->actor, $c->id)['state']);
        $monitor->disconnect($this->actor, $c->id);
        $this->assertNull($c->fresh()->credentials);
        $this->assertSame('disconnected', $monitor->report($this->actor, $c->id)['state']);
        Http::assertSentCount(1);
        try {
            $monitor->sync($this->actor, $c->id, (string) Str::uuid());
            $this->fail('Read allowed');
        } catch (\RuntimeException $e) {
            $this->assertSame('KALSHI_ACCOUNT_READS_DISABLED', $e->getMessage());
        }
        config(['kalshi.account_reads_enabled' => true]);
        try {
            $this->bind();
            $this->fail('Disconnected binding resumed');
        } catch (HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
    }

    public function test_other_users_and_revoked_operators_cannot_read_or_change_binding(): void
    {
        $c = $this->bind();
        $other = User::factory()->create();
        config(['mcp.operator_emails' => [$this->actor->email, $other->email]]);
        $this->actingAs($other)->get('/mcp/kalshi')->assertOk()->assertSee('No Kalshi connection')->assertDontSee('25.0000');
        try {
            app(KalshiMonitoring::class)->disconnect($other, $c->id);
            $this->fail('Cross-account disconnect');
        } catch (ModelNotFoundException) {
            $this->assertTrue(true);
        }
        config(['mcp.operator_emails' => []]);
        $this->actingAs($this->actor)->get('/mcp/kalshi')->assertForbidden();
        $this->assertSame('bound', $c->fresh()->state);
        Http::assertSentCount(1);
    }

    public function test_pagination_consumes_every_page_and_repeated_cursor_fails_closed(): void
    {
        $calls = 0;
        $this->fake(function ($r) use (&$calls) {
            $body = $this->body(parse_url($r->url(), PHP_URL_PATH));
            if (str_contains($r->url(), '/positions')) {
                $calls++;
                $body['cursor'] = $calls === 1 ? 'next' : '';
                if ($calls === 2) {
                    $this->assertSame('next', $r['cursor']);
                }
            }

            return Http::response($body);
        });
        $payload = app(KalshiPortfolio::class)->collect('production', $this->keyId, $this->pem);
        $this->assertCount(2, $payload['pages']['positions']);
        $this->fake(function ($r) {
            $body = $this->body(parse_url($r->url(), PHP_URL_PATH));
            if (str_contains($r->url(), '/positions')) {
                $body['cursor'] = 'loop';
            }

            return Http::response($body);
        });
        $this->expectExceptionMessage('KALSHI_REPEATED_CURSOR');
        app(KalshiPortfolio::class)->collect('production', $this->keyId, $this->pem);
    }

    public function test_fill_deduplication_and_conflicts_preserve_last_complete_snapshot(): void
    {
        $fill = $this->fill();
        $this->fake(fn ($r) => Http::response(str_contains($r->url(), '/fills') ? ['fills' => [$fill], 'cursor' => ''] : $this->body(parse_url($r->url(), PHP_URL_PATH))));
        $c = $this->bind();
        $monitor = app(KalshiMonitoring::class);
        $monitor->sync($this->actor, $c->id, (string) Str::uuid());
        $good = $monitor->sync($this->actor, $c->id, (string) Str::uuid());
        $this->assertDatabaseCount('kalshi_fill_evidence', 1);
        $fill['count_fp'] = '2.00';
        $this->fake(fn ($r) => Http::response(str_contains($r->url(), '/fills') ? ['fills' => [$fill], 'cursor' => ''] : $this->body(parse_url($r->url(), PHP_URL_PATH))));
        $bad = $monitor->sync($this->actor, $c->id, (string) Str::uuid());
        $this->assertSame('KALSHI_FILL_EVIDENCE_CONFLICT', $bad['error_code']);
        $this->assertSame($good['snapshot'], $bad['snapshot']);
        $this->assertDatabaseCount('kalshi_fill_evidence', 1);
    }

    public function test_timestamp_age_and_revocation_during_collection_block_currentness(): void
    {
        $c = $this->bind();
        $monitor = app(KalshiMonitoring::class);
        $monitor->sync($this->actor, $c->id, (string) Str::uuid());
        CarbonImmutable::setTestNow('2026-12-06T20:06:00Z');
        $this->assertFalse($monitor->report($this->actor, $c->id)['fresh']);
        $this->fake(function ($r) use ($c) {
            $c->update(['state' => 'disconnected', 'credentials' => null]);

            return Http::response($this->body(parse_url($r->url(), PHP_URL_PATH)));
        });
        $report = $monitor->sync($this->actor, $c->id, (string) Str::uuid());
        $this->assertSame('unavailable', $report['latest_status']);
        $this->assertFalse($report['fresh']);
    }

    public function test_unreviewed_signing_paths_are_rejected_before_signing(): void
    {
        $this->expectExceptionMessage('UNREVIEWED_KALSHI_READ_PATH');
        app(KalshiSigner::class)->headers($this->keyId, $this->pem, '1796587200000', '/trade-api/v2/portfolio/events/orders');
    }

    public function test_invalid_scope_decimals_missing_pages_and_source_times_never_publish(): void
    {
        $c = $this->bind();
        $badRows = [
            array_replace($this->fill(), ['exchange_index' => 1]),
            array_replace($this->fill(), ['subaccount_number' => 2]),
            array_replace($this->fill(), ['count_fp' => '1e2']),
            array_replace($this->fill(), ['count_fp' => '0']),
            array_replace($this->fill(), ['yes_price_dollars' => '1.10']),
            array_replace($this->fill(), ['created_time' => '2027-01-01T00:00:00Z']),
        ];
        foreach ($badRows as $fill) {
            $this->fake(fn ($r) => Http::response(str_contains($r->url(), '/fills') ? ['fills' => [$fill], 'cursor' => ''] : $this->body(parse_url($r->url(), PHP_URL_PATH))));
            $report = app(KalshiMonitoring::class)->sync($this->actor, $c->id, (string) Str::uuid());
            $this->assertSame('unavailable', $report['latest_status']);
            $this->assertNull($report['snapshot']);
        }
        $this->assertDatabaseCount('kalshi_fill_evidence', 0);
        $this->fake(fn ($r) => Http::response(str_contains($r->url(), '/fills') ? ['fills' => []] : $this->body(parse_url($r->url(), PHP_URL_PATH))));
        $this->assertNull(app(KalshiMonitoring::class)->sync($this->actor, $c->id, (string) Str::uuid())['snapshot']);
    }

    public function test_owner_notes_are_encrypted_idempotent_and_never_change_execution(): void
    {
        $c = $this->bind();
        $request = (string) Str::uuid();
        $payload = ['kind' => 'retrospective', 'recommendation' => 'Keep entries disabled pending reconciliation.',
            'owner_choice' => 'Continue connection development.', 'reason' => 'Owner-authorized onboarding discussion.',
            'source_at' => null, 'occurred_at' => null, 'provenance' => 'Synthetic test discussion; not a real owner decision.',
            'original_signal_ids' => [], 'execution_outcome' => 'no_order_submitted'];
        $history = app(KalshiDecisionHistory::class);
        $id = $history->record($this->actor, $c->id, $request, $payload);
        $this->assertSame($id, $history->record($this->actor, $c->id, $request, $payload));
        $raw = DB::table('kalshi_decision_records')->find($id);
        $this->assertStringNotContainsString('Continue connection development', $raw->payload);
        $this->assertNull($raw->occurred_at);
        $this->assertSame($payload, app(KalshiMonitoring::class)->report($this->actor, $c->id)['decision_history'][0]['payload']);
        $this->assertFalse(app(KalshiMonitoring::class)->report($this->actor, $c->id)['automated_trading_enabled']);
        $this->assertDatabaseCount('kalshi_decision_records', 1);
        $payload['owner_choice'] = 'Changed choice';
        try {
            $history->record($this->actor, $c->id, $request, $payload);
            $this->fail('Note changed');
        } catch (HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
    }
}
