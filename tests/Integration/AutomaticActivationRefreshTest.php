<?php

namespace Tests\Integration;

use App\Models\Execution\OrderIntent;
use App\Models\Monitoring\Run;
use App\Models\Monitoring\Snapshot;
use App\Models\User;
use App\Services\Execution\AccountEligibility;
use App\Services\Execution\AutomaticTrading;
use App\Services\Execution\ExecutionControls;
use App\Services\Monitoring\AccountScope;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Tests\Support\AutomaticTradingFixture;
use Tests\Support\ExecutionJournalFixture;
use Tests\Support\LiveBrokerGateway;
use Tests\Support\LiveExecutionFixture;
use Tests\TestCase;

class AutomaticActivationRefreshTest extends TestCase
{
    private ?int $fixture = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--database' => 'pgsql_test', '--force' => true])->assertSuccessful();
    }

    protected function tearDown(): void
    {
        ExecutionJournalFixture::cleanup($this->fixture);
        parent::tearDown();
    }

    private function ready(): array
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-19T14:00:00Z'));
        $broker = new LiveBrokerGateway;
        [$c] = LiveExecutionFixture::seed($broker);
        $this->fixture = $c->id;
        AutomaticTradingFixture::configure();
        $body = ['account_scope' => AccountScope::key($c), 'request_id' => (string) Str::uuid(), 'base_version' => 0,
            'confirm_automatic' => '1', 'confirm_exclusive_executor' => '1'];

        return [$c, $broker, $body];
    }

    public function test_expired_metadata_is_refreshed_before_activation_without_an_order_and_retry_is_idempotent(): void
    {
        [$c, , $body] = $this->ready();
        $this->travel(6)->minutes();
        $this->actingAs(User::findOrFail($c->user_id))->post(route('mcp.live.automatic.start'), $body)->assertRedirect();
        $this->assertSame(1, Run::where('mcp_connection_id', $c->id)->where('trigger', 'activation_refresh')->count());
        $snapshot = Snapshot::where('mcp_connection_id', $c->id)->where('status', 'complete')->latest('publication_version')->firstOrFail();
        $this->assertNull(app(AccountEligibility::class)->reason($c, $snapshot));
        $this->assertNull(app(AutomaticTrading::class)->reason($c));
        $this->assertTrue(AutomaticTrading::current(AccountScope::key($c))->enabled);
        $this->assertSame(0, OrderIntent::count());
        $this->post(route('mcp.live.automatic.start'), $body)->assertRedirect();
        $this->assertSame(1, AutomaticTrading::current(AccountScope::key($c))->version);
        $this->assertSame(1, Run::where('trigger', 'activation_refresh')->count());
    }

    public function test_failed_metadata_refresh_cannot_release_controls_or_enable_trading(): void
    {
        [$c, $broker, $body] = $this->ready();
        $before = ExecutionControls::state(AccountScope::key($c));
        $broker->accountPatch = null;
        $this->travel(6)->minutes();
        $this->actingAs(User::findOrFail($c->user_id))->postJson(route('mcp.live.automatic.start'), $body)->assertConflict();
        $this->post(route('mcp.live.automatic.start'), $body)->assertRedirect(route('mcp.dashboard', ['page' => 'control']))->assertSessionHasErrors('automatic_trading');
        $this->assertNull(AutomaticTrading::current(AccountScope::key($c)));
        $this->assertSame($before, ExecutionControls::state(AccountScope::key($c)));
        $this->assertSame(0, OrderIntent::count());
    }

    public function test_fresh_metadata_needs_no_read_and_unauthorized_requests_never_refresh(): void
    {
        [$c, , $body] = $this->ready();
        $count = Run::count();
        $this->actingAs(User::findOrFail($c->user_id))->post(route('mcp.live.automatic.start'), $body)->assertRedirect();
        $this->assertSame($count, Run::count());
        $this->travel(6)->minutes();
        $this->actingAs(User::factory()->create())->postJson(route('mcp.live.automatic.start'), $body)->assertForbidden();
        $this->assertSame($count, Run::count());
    }
}
