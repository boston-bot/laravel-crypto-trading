<?php

namespace Tests\Feature\PredictionMarkets;

use App\Models\Kalshi\KalshiConnection;
use App\Models\Kalshi\KalshiSyncResult;
use App\Models\User;
use App\Services\Kalshi\KalshiDecisionHistory;
use App\Services\Kalshi\KalshiFeeContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\RecordsNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Support\KalshiFeeContextFixture;
use Tests\TestCase;

class KalshiFeeContextTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;

    private array $ids;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actor = User::factory()->create();
        $this->ids = KalshiFeeContextFixture::seed($this->actor);
        Http::swap((new Factory)->preventStrayRequests());
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function prepare(?string $request = null, int $base = 0, bool $dry = false): array
    {
        return app(KalshiFeeContext::class)->prepare($this->actor, $this->ids['connection'], $request ?? (string) Str::uuid(), $base,
            $this->ids['decision'], $this->ids['observation'], $this->ids['binding'], $this->ids['changes'], $dry);
    }

    public function test_owner_confirmed_context_is_encrypted_versioned_and_never_applied(): void
    {
        $request = (string) Str::uuid();
        $result = $this->prepare($request);
        $this->assertSame('prepared_only', $result['status']);
        $this->assertSame('owner_confirmed_direct', $result['payload']['membership_basis']);
        $this->assertSame('0.0001', $result['payload']['balance_precision_assumption']);
        $this->assertSame('no_matching_fills', $result['payload']['model_replay_status']);
        $this->assertNull($result['payload']['observed_fill_fee_cost_total']);
        $this->assertSame(0, $result['payload']['matching_fill_count']);
        $this->assertFalse($result['payload']['fee_applicability_verified']);
        $this->assertFalse($result['payload']['execution_authorized']);
        $this->assertFalse($result['payload']['eligible_for_paper']);
        $stored = DB::table('kalshi_fee_contexts')->sole();
        $this->assertStringNotContainsString('balance_precision_assumption', $stored->payload);
        $this->assertSame($result['payload'], json_decode(Crypt::decryptString($stored->payload), true));
        CarbonImmutable::setTestNow('2026-12-07T16:00:00Z');
        $this->assertSame($result, $this->prepare(strtoupper($request)));
        config(['kalshi.fee_contexts_enabled' => false]);
        $this->assertSame($result, app(KalshiFeeContext::class)->show($this->actor, $this->ids['connection'], $request));
        $this->artisan('kalshi:fee-context', ['action' => 'show', '--actor' => $this->actor->id, '--connection' => $this->ids['connection'], '--request' => $request])->assertSuccessful();
        $this->assertDatabaseCount('kalshi_fee_contexts', 1);
        $this->assertDatabaseCount('kalshi_policy_versions', 0);
        $this->assertDatabaseCount('pm_paper_orders', 0);
        $this->assertDatabaseCount('mcp_execution_intents', 0);
        Http::assertNothingSent();
    }

    public function test_disabled_and_dry_run_do_not_record_context(): void
    {
        config(['kalshi.fee_contexts_enabled' => false]);
        $this->assertSame(['status' => 'disabled'], $this->prepare());
        config(['kalshi.fee_contexts_enabled' => true]);
        $this->assertSame('dry_run', $this->prepare(dry: true)['status']);
        $this->assertDatabaseCount('kalshi_fee_contexts', 0);
        Http::assertNothingSent();
    }

    public function test_stale_observation_and_stale_fee_changes_refuse_preparation(): void
    {
        CarbonImmutable::setTestNow('2026-12-07T15:25:01Z');
        $this->expectException(\RuntimeException::class);
        $this->prepare();
    }

    public function test_new_incomplete_run_prevents_using_an_older_success(): void
    {
        DB::table('kalshi_sync_runs')->insert(['connection_id' => $this->ids['connection'], 'request_id' => (string) Str::uuid(), 'started_at' => now()]);
        $this->expectException(\RuntimeException::class);
        $this->prepare();
    }

    public function test_fresh_account_observation_does_not_excuse_stale_public_fee_evidence(): void
    {
        $old = KalshiSyncResult::where('run_id', $this->ids['observation'])->sole()->payload;
        CarbonImmutable::setTestNow('2026-12-07T15:25:01Z');
        $old['completed_at'] = CarbonImmutable::now('UTC')->toISOString();
        $run = DB::table('kalshi_sync_runs')->insertGetId(['connection_id' => $this->ids['connection'], 'request_id' => (string) Str::uuid(), 'started_at' => now()]);
        KalshiSyncResult::create(['run_id' => $run, 'status' => 'complete', 'payload' => $old,
            'fingerprint' => hash('sha256', json_encode($old, JSON_THROW_ON_ERROR)), 'recorded_at' => now()]);
        $this->ids['observation'] = $run;
        $this->expectException(\RuntimeException::class);
        $this->prepare();
    }

    public function test_uncertain_owner_origin_cannot_be_coerced_to_direct_membership(): void
    {
        $row = DB::table('kalshi_decision_records')->where('id', $this->ids['decision'])->sole();
        $note = json_decode(Crypt::decryptString($row->payload), true);
        $note['owner_choice'] = 'Not sure';
        $this->ids['decision'] = app(KalshiDecisionHistory::class)->record($this->actor, $this->ids['connection'], (string) Str::uuid(), $note);
        $this->expectException(\RuntimeException::class);
        $this->prepare();
    }

    public function test_base_version_and_request_changes_cannot_overwrite_context(): void
    {
        $request = (string) Str::uuid();
        $this->prepare($request);
        try {
            $this->prepare(base: 0);
            $this->fail('Stale base accepted.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(2, $this->prepare(base: 1)['version']);
        $this->expectException(\RuntimeException::class);
        $this->prepare($request, 1);
    }

    public function test_cross_owner_and_demo_connections_are_refused(): void
    {
        $other = User::factory()->create();
        config(['mcp.operator_emails' => [$other->email]]);
        try {
            app(KalshiFeeContext::class)->prepare($other, $this->ids['connection'], (string) Str::uuid(), 0,
                $this->ids['decision'], $this->ids['observation'], $this->ids['binding'], $this->ids['changes']);
            $this->fail('Other owner accessed context.');
        } catch (RecordsNotFoundException) {
            $this->addToAssertionCount(1);
        }
        config(['mcp.operator_emails' => [$this->actor->email]]);
        $demo = KalshiConnection::create(['user_id' => $this->actor->id, 'environment' => 'demo', 'state' => 'bound', 'scope' => str_repeat('d', 64),
            'credentials' => ['key_id' => 'SYNTHETIC'], 'created_at' => now()]);
        $this->expectException(\RuntimeException::class);
        app(KalshiFeeContext::class)->prepare($this->actor, $demo->id, (string) Str::uuid(), 0,
            $this->ids['decision'], $this->ids['observation'], $this->ids['binding'], $this->ids['changes']);
    }

    public function test_recorded_fee_totals_are_exact_observations_not_model_replay(): void
    {
        $actor = User::factory()->create();
        $ids = KalshiFeeContextFixture::seed($actor, [
            ['ticker' => 'KXCPI-26NOV-T0.2', 'fee_cost' => '0.017501'],
            ['ticker' => 'KXCPI-26NOV-T0.2', 'fee_cost' => '-0.000001'],
            ['ticker' => 'OTHER', 'fee_cost' => '99']]);
        $result = app(KalshiFeeContext::class)->prepare($actor, $ids['connection'], (string) Str::uuid(), 0,
            $ids['decision'], $ids['observation'], $ids['binding'], $ids['changes']);
        $this->assertSame(2, $result['payload']['matching_fill_count']);
        $this->assertSame('0.017500', $result['payload']['observed_fill_fee_cost_total']);
        $this->assertSame('retained_liquidity_and_accumulator_state_insufficient', $result['payload']['model_replay_status']);
        $this->assertFalse($result['payload']['fee_applicability_verified']);
    }

    public function test_publication_revocation_rolls_back_without_any_external_request(): void
    {
        DB::listen(function ($event) {
            if (str_contains($event->sql, 'select "r".*')) {
                config(['kalshi.fee_contexts_enabled' => false]);
            }
        });
        try {
            $this->prepare();
            $this->fail('Revoked gate published context.');
        } catch (\RuntimeException) {
            $this->assertDatabaseCount('kalshi_fee_contexts', 0);
        }
        Http::assertNothingSent();
    }
}
