<?php

namespace Tests\Feature\PredictionMarkets;

use App\Models\Kalshi\KalshiConnection;
use App\Models\User;
use App\Services\Kalshi\KalshiDecisionHistory;
use App\Services\Kalshi\KalshiMonitoring;
use App\Services\Kalshi\KalshiPolicy;
use App\Services\Kalshi\KalshiReconciliation;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class KalshiNextPhaseTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;

    private KalshiConnection $c;

    private array $archivedFills = [];

    private array $liveFills = [];

    private bool $failHistory = false;

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
        CarbonImmutable::setTestNow('2026-12-06T22:01:00Z');
        $this->actor = User::factory()->create();
        config(['mcp.operator_emails' => [$this->actor->email], 'kalshi.account_reads_enabled' => true,
            'kalshi.history_reads_enabled' => true, 'kalshi.scheduled_reads_enabled' => true]);
        $this->fake();
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_ED25519]);
        $pem = '';
        openssl_pkey_export($key, $pem);
        $this->c = app(KalshiMonitoring::class)->bind($this->actor, 'demo', 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee', $pem);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function fake(?callable $modify = null): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(function ($r) use ($modify) {
            $path = parse_url($r->url(), PHP_URL_PATH);
            $archive = str_contains($path, '/historical/');
            $resource = basename($path);
            if ($archive && $this->failHistory) {
                return Http::response([], 503);
            }
            $body = match ($resource) {
                'balance' => ['balance_dollars' => '40.0000', 'portfolio_value_dollars' => '0.0000', 'updated_ts' => '0'],
                'cutoff' => ['market_settled_ts' => '2026-10-01T00:00:00Z', 'trades_created_ts' => '2026-10-01T00:00:00Z', 'orders_updated_ts' => '2026-10-01T00:00:00Z'],
                'positions' => ['market_positions' => [], 'event_positions' => [], 'cursor' => ''],
                'fills' => ['fills' => $archive ? $this->archivedFills : $this->liveFills, 'cursor' => ''],
                default => [$resource => [], 'cursor' => ''],
            };

            return Http::response($modify ? $modify($r, $body) : $body);
        });
    }

    private function fill(): array
    {
        return ['fill_id' => 'f1', 'order_id' => 'o1', 'ticker' => 'FIXTURE-CPI', 'exchange_index' => 0,
            'count_fp' => '1.00', 'yes_price_dollars' => '0.4000', 'no_price_dollars' => '0.6000',
            'fee_cost' => '0.0200', 'outcome_side' => 'yes', 'book_side' => 'bid'];
    }

    private function limits(): array
    {
        return ['capital' => '10.00', 'event_loss_cap' => '10.00', 'daily_loss_cap' => '10.00', 'total_loss_cap' => '10.00',
            'fees_included' => true, 'conditional_bonus_included' => false, 'new_deposits_auto_increase_limits' => false];
    }

    private function note(): int
    {
        return app(KalshiDecisionHistory::class)->record($this->actor, $this->c->id, (string) Str::uuid(), ['kind' => 'owner_note',
            'recommendation' => null, 'owner_choice' => 'Synthetic preparation', 'reason' => 'Test only', 'provenance' => 'Fixture',
            'source_at' => null, 'occurred_at' => null, 'original_signal_ids' => [], 'execution_outcome' => 'no_order_submitted']);
    }

    public function test_scheduled_slot_deduplicates_without_retry_backfill_or_mutations(): void
    {
        $scheduler = app(KalshiReconciliation::class);
        $this->assertSame(1, $scheduler->tick()['complete']);
        $count = count(Http::recorded());
        $this->assertSame(1, $scheduler->tick()['complete']);
        $this->assertCount($count, Http::recorded());
        $this->assertDatabaseCount('kalshi_sync_runs', 1);
        CarbonImmutable::setTestNow('2026-12-06T22:30:00Z');
        $scheduler->tick();
        $this->assertDatabaseCount('kalshi_sync_runs', 2); // Five skipped slots stay absent.
        Http::assertNotSent(fn ($r) => $r->method() !== 'GET');
        config(['kalshi.scheduled_reads_enabled' => false]);
        $this->assertSame(['complete' => 0, 'unavailable' => 0, 'skipped' => 0], $scheduler->tick());
    }

    public function test_archive_union_deduplicates_economics_and_retains_explicit_handoff_gaps(): void
    {
        $this->liveFills = [$this->fill()];
        $archive = $this->fill();
        $archive['count_fp'] = '1.0000';
        $this->archivedFills = [$archive];
        $r = app(KalshiMonitoring::class)->sync($this->actor, $this->c->id, (string) Str::uuid());
        $this->assertSame('complete', $r['latest_status']);
        $h = $r['snapshot']['history'];
        $this->assertCount(1, $h['fills']);
        $this->assertTrue($h['archive_pages_complete']);
        $this->assertTrue($h['handoff_uncertainty']);
        $this->assertFalse($h['archived_settlement_details_available']);
        $this->assertFalse($r['snapshot']['archived_history_complete']);
        $this->assertDatabaseCount('kalshi_fill_evidence', 1);
        Http::assertSent(fn ($r) => str_contains($r->url(), '/portfolio/positions') && $r['settlement_status'] === 'settled');
        Http::assertSent(fn ($r) => str_contains($r->url(), '/historical/fills') && $r['subaccount'] === '0' && ! isset($r['exchange_index']));
    }

    public function test_archive_failure_preserves_snapshot_and_waits_until_next_slot(): void
    {
        $scheduler = app(KalshiReconciliation::class);
        $scheduler->tick();
        $prior = app(KalshiMonitoring::class)->report($this->actor, $this->c->id)['snapshot'];
        CarbonImmutable::setTestNow('2026-12-06T22:05:00Z');
        $this->failHistory = true;
        $this->assertSame(1, $scheduler->tick()['unavailable']);
        $report = app(KalshiMonitoring::class)->report($this->actor, $this->c->id);
        $this->assertSame($prior, $report['snapshot']);
        $this->assertFalse($report['fresh']);
        $count = count(Http::recorded());
        $scheduler->tick();
        $this->assertCount($count, Http::recorded());
    }

    public function test_overlap_conflict_or_advancing_cutoff_never_publishes_history(): void
    {
        $this->liveFills = [$this->fill()];
        $fill = $this->fill();
        $fill['count_fp'] = '2.00';
        $this->archivedFills = [$fill];
        $monitor = app(KalshiMonitoring::class);
        $r = $monitor->sync($this->actor, $this->c->id, (string) Str::uuid());
        $this->assertSame('KALSHI_HISTORY_OVERLAP_CONFLICT', $r['error_code']);
        $this->assertNull($r['snapshot']);
        $this->archivedFills = [];
        $counter = 0;
        $this->fake(function ($r, $body) use (&$counter) {
            if (str_contains($r->url(), '/cutoff') && ++$counter === 2) {
                $body['orders_updated_ts'] = '2026-10-02T00:00:00Z';
            }

            return $body;
        });
        $this->assertSame('KALSHI_ARCHIVE_CUTOFF_CHANGED', $monitor->sync($this->actor, $this->c->id, (string) Str::uuid())['error_code']);
    }

    public function test_history_gate_off_makes_no_archived_requests(): void
    {
        config(['kalshi.history_reads_enabled' => false]);
        $r = app(KalshiMonitoring::class)->sync($this->actor, $this->c->id, (string) Str::uuid());
        $this->assertSame('complete', $r['latest_status']);
        $this->assertNull($r['snapshot']['history']);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/historical/'));
    }

    public function test_pending_read_blocks_other_requests_but_expired_attempt_does_not_fake_a_result(): void
    {
        $id = DB::table('kalshi_sync_runs')->insertGetId(['connection_id' => $this->c->id, 'request_id' => (string) Str::uuid(), 'started_at' => now()]);
        $monitor = app(KalshiMonitoring::class);
        try {
            $monitor->sync($this->actor, $this->c->id, (string) Str::uuid());
            $this->fail('Concurrent read');
        } catch (HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
        CarbonImmutable::setTestNow('2026-12-06T22:04:00Z');
        $this->assertSame('complete', $monitor->sync($this->actor, $this->c->id, (string) Str::uuid())['latest_status']);
        $this->assertFalse(DB::table('kalshi_sync_results')->where('run_id', $id)->exists());
    }

    public function test_prepared_policy_is_versioned_encrypted_idempotent_and_not_active(): void
    {
        app(KalshiReconciliation::class)->tick();
        $note = $this->note();
        $uuid = (string) Str::uuid();
        $policies = app(KalshiPolicy::class);
        $p = $policies->prepare($this->actor, $this->c->id, $uuid, 0, $note, $this->limits());
        $this->assertSame($p['id'], $policies->prepare($this->actor, $this->c->id, $uuid, 0, $note, $this->limits())['id']);
        $this->assertSame(1, $p['version']);
        $this->assertFalse($p['payload']['execution_authorized']);
        $this->assertSame('prepared_only', $p['payload']['status']);
        $this->assertStringNotContainsString('10.00', DB::table('kalshi_policy_versions')->first()->payload);
        $p2 = $policies->prepare($this->actor, $this->c->id, (string) Str::uuid(), 1, $note, $this->limits());
        $this->assertSame(2, $p2['version']);
        $this->actingAs($this->actor)->get('/mcp/kalshi')->assertOk()->assertSee('Prepared risk policy v2')->assertSee('proposal');
        try {
            $policies->prepare($this->actor, $this->c->id, (string) Str::uuid(), 0, $note, $this->limits());
            $this->fail('Stale base');
        } catch (HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
    }

    public function test_policy_refuses_stale_unknown_funds_cross_account_decisions_and_bonus_permissions(): void
    {
        app(KalshiReconciliation::class)->tick();
        $note = $this->note();
        $policies = app(KalshiPolicy::class);
        foreach ([array_replace($this->limits(), ['conditional_bonus_included' => true]),
            array_replace($this->limits(), ['capital' => '50.00']), array_replace($this->limits(), ['event_loss_cap' => '20.00'])] as $limits) {
            try {
                $policies->prepare($this->actor, $this->c->id, (string) Str::uuid(), 0, $note, $limits);
                $this->fail('Invalid limits');
            } catch (HttpException $e) {
                $this->assertContains($e->getStatusCode(), [409, 422]);
            }
        }
        CarbonImmutable::setTestNow('2026-12-06T22:07:00Z');
        try {
            $policies->prepare($this->actor, $this->c->id, (string) Str::uuid(), 0, $note, $this->limits());
            $this->fail('Stale funds');
        } catch (HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
        $this->assertDatabaseCount('kalshi_policy_versions', 0);
    }

    public function test_schedule_requires_both_gates_and_keeps_background_read_slot_separate(): void
    {
        config(['kalshi.scheduled_reads_enabled' => false]);
        $this->assertCount(0, Schedule::events());
        require base_path('routes/console.php');
        $this->assertCount(0, Schedule::events());
        config(['kalshi.scheduled_reads_enabled' => true]);
        require base_path('routes/console.php');
        $events = Schedule::events();
        $this->assertCount(1, $events);
        $this->assertStringContainsString('kalshi:reconcile --once', $events[0]->command);
        $this->assertSame('*/5 * * * *', $events[0]->expression);
        $this->assertTrue($events[0]->runInBackground);
        $this->assertTrue($events[0]->withoutOverlapping);
    }

    public function test_another_connections_decision_cannot_supply_policy_authorization(): void
    {
        app(KalshiReconciliation::class)->tick();
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_ED25519]);
        $pem = '';
        openssl_pkey_export($key, $pem);
        $other = app(KalshiMonitoring::class)->bind($this->actor, 'demo', (string) Str::uuid(), $pem);
        $note = app(KalshiDecisionHistory::class)->record($this->actor, $other->id, (string) Str::uuid(), ['kind' => 'owner_note',
            'recommendation' => null, 'owner_choice' => 'Fixture', 'reason' => 'Test only', 'provenance' => 'Fixture',
            'source_at' => null, 'occurred_at' => null, 'original_signal_ids' => [], 'execution_outcome' => 'no_order_submitted']);
        try {
            app(KalshiPolicy::class)->prepare($this->actor, $this->c->id, (string) Str::uuid(), 0, $note, $this->limits());
            $this->fail('Cross-connection decision');
        } catch (HttpException $e) {
            $this->assertSame(422, $e->getStatusCode());
        }
    }
}
