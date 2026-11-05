<?php

namespace Tests\Feature\Execution;

use App\Models\Execution\ExecutionFill;
use App\Models\Execution\ExecutionOutcome;
use App\Models\Execution\OrderIntent;
use App\Models\User;
use App\Services\Execution\DecisionHistory;
use App\Services\Execution\ExecutionJournal;
use App\Services\Execution\SubmissionChecks;
use App\Services\Monitoring\AccountScope;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ExecutionJournalFixture;
use Tests\Support\LiveBrokerGateway;
use Tests\Support\LiveExecutionFixture as F;
use Tests\TestCase;

class DecisionHistoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-10-19T14:00:00Z'));
    }

    private function position(): array
    {
        [$c, $buy] = F::seed(new LiveBrokerGateway);
        $intent = F::stage($c, $buy);
        $this->fill($intent, 'BUY');

        return [$c, $buy, $intent, app(DecisionHistory::class)];
    }

    private function fill(OrderIntent $intent, string $side): void
    {
        $outcome = ExecutionOutcome::where('intent_id', $intent->id)->first() ?? ExecutionOutcome::create(['intent_id' => $intent->id, 'broker_order_read_id' => DB::table('mcp_broker_order_reads')->latest('id')->value('id'),
            'broker_state' => 'filled', 'status' => 'filled', 'filled_quantity' => '0.1', 'average_price' => '100', 'fees' => '0',
            'retrieved_at' => now(), 'recorded_at' => now()]);
        ExecutionFill::create(['intent_id' => $intent->id, 'outcome_id' => $outcome->id, 'execution_account_id' => $intent->execution_account_id,
            'execution_id_hash' => hash('sha256', (string) Str::uuid()), 'symbol' => 'DEMO', 'side' => $side, 'quantity' => '0.1', 'price' => '100', 'fees' => '0',
            'executed_at' => now(), 'recorded_at' => now()]);
    }

    public function test_hold_is_encrypted_idempotent_position_scoped_and_blocks_only_selling_even_offline(): void
    {
        [$c, $buy, $entry, $history] = $this->position();
        $request = (string) Str::uuid();
        $payload = ['reason' => 'Owner accepts the small dollar risk after the outage.'];
        $record = $history->record($c, $c->user_id, $request, 'DEMO', 'selling_suspended', $payload, null, $entry->id);
        $this->assertSame($record->id, $history->record($c, $c->user_id, $request, 'DEMO', 'selling_suspended', $payload, null, $entry->id)->id);
        $this->assertStringNotContainsString('dollar risk', DB::table('mcp_decision_records')->value('payload'));
        $this->assertSame($record->id, $history->sellingHeld($c, 'DEMO')->id);
        $this->assertNull($history->sellingHeld($c, 'OTHER'));
        $sell = F::signal($c, 'SELL');
        $this->assertSame('owner_suspended_position_selling', app(SubmissionChecks::class)->plan($c, $sell)['reason']);
        $this->assertNotSame('owner_suspended_position_selling', app(SubmissionChecks::class)->plan($c, $buy)['reason']);
        $c->update(['status' => 'disconnected']);
        $this->travel(1)->days();
        $this->assertSame('owner_suspended_position_selling', app(SubmissionChecks::class)->plan($c->fresh(), $sell)['reason']);
        $this->assertDatabaseCount('mcp_execution_intents', 1);
        $this->assertFalse(config('mcp.brokerage_writes_enabled'));
        $this->expectException(\LogicException::class);
        $record->update(['kind' => 'selling_resumed']);
    }

    public function test_owner_notes_never_override_execution_and_blocked_submissions_preserve_signal_and_reason(): void
    {
        [$c, $buy, $entry, $history] = $this->position();
        $history->record($c, $c->user_id, (string) Str::uuid(), 'DEMO', 'owner_note', ['reason' => 'Hold discussed; this note is not an execution control.'], null, $entry->id);
        $this->assertNull($history->sellingHeld($c, 'DEMO'));
        $blocked = $history->blocked($c, $buy, 'liquidity_coverage_unknown');
        $this->assertSame($blocked->id, $history->blocked($c, $buy, 'liquidity_coverage_unknown')->id);
        $this->assertSame($buy->id, $blocked->signal_id);
        $this->assertSame('liquidity_coverage_unknown', $blocked->payload['reason']);
        $this->assertNull($blocked->occurred_at);
        $this->assertSame($buy->input_fingerprint, $blocked->payload['input_fingerprint']);
    }

    public function test_resume_is_explicit_and_a_hold_does_not_carry_into_a_new_position_episode(): void
    {
        [$c, $buy, $entry, $history] = $this->position();
        $history->record($c, $c->user_id, (string) Str::uuid(), 'DEMO', 'selling_suspended', ['reason' => 'Hold current position.'], null, $entry->id);
        $history->record($c, $c->user_id, (string) Str::uuid(), 'DEMO', 'selling_resumed', ['reason' => 'Owner resumes original automatic exit rules.'], null, $entry->id);
        $this->assertNull($history->sellingHeld($c, 'DEMO'));
        $history->record($c, $c->user_id, (string) Str::uuid(), 'DEMO', 'selling_suspended', ['reason' => 'Hold again for episode test.'], null, $entry->id);
        // Synthetic fill lifecycle; no broker order or claim.
        $this->fill($entry, 'SELL');
        $this->assertNull($history->episode($c, 'DEMO'));
        $this->assertNull($history->sellingHeld($c, 'DEMO'));
        $nextBuy = F::signal($c, 'BUY');
        $next = app(ExecutionJournal::class)->stage($c, $c->user_id, $nextBuy->id, ExecutionJournalFixture::draft());
        $this->fill($next, 'BUY');
        $this->assertSame($next->id, $history->episode($c, 'DEMO'));
        $this->assertNull($history->sellingHeld($c, 'DEMO'));
    }

    public function test_forms_require_operator_account_scope_and_explicit_control_confirmation_and_display_history(): void
    {
        [$c, , $entry] = $this->position();
        $body = ['account_scope' => AccountScope::key($c), 'request_id' => (string) Str::uuid(), 'symbol' => 'DEMO',
            'kind' => 'selling_suspended', 'entry_intent_id' => $entry->id, 'reason' => 'Owner hold after outage.', 'confirm_control' => '1'];
        $url = route('mcp.live.decision');
        $this->post($url, $body)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->post($url, $body)->assertForbidden();
        $this->actingAs(User::findOrFail($c->user_id));
        $this->postJson($url, array_replace($body, ['account_scope' => str_repeat('0', 64)]))->assertConflict();
        $this->postJson($url, array_replace($body, ['confirm_control' => null]))->assertUnprocessable();
        $this->postJson($url, array_replace($body, ['entry_intent_id' => null]))->assertConflict();
        $this->post($url, $body)->assertRedirect();
        $this->post($url, $body)->assertRedirect();
        $this->get('/mcp/dashboard/control')->assertOk()->assertSee('Decision history')->assertSee('Owner hold after outage.')->assertSee('Automatic selling suspended by owner');
        $this->postJson($url, array_replace($body, ['reason' => 'Changed reason with reused request.']))->assertConflict();
        $this->assertDatabaseCount('mcp_decision_records', 1);
        app()->instance('env', 'local');
        $this->post($url, $body)->assertStatus(419);
    }
}
