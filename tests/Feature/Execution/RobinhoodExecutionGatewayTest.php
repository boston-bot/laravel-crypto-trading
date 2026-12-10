<?php

namespace Tests\Feature\Execution;

use App\Models\Execution\OrderIntent;
use App\Models\McpConnection;
use App\Services\Broker\Agentic\Capabilities;
use App\Services\Broker\Agentic\RobinhoodOrderContract;
use App\Services\Broker\Agentic\SessionFactory;
use App\Services\Execution\ExecutionFailure;
use App\Services\Execution\RobinhoodExecutionGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support\McpFixture;
use Tests\TestCase;

/** Synthetic JSON-RPC server with the real reviewed write-tool schemas. No broker contact. */
class RobinhoodExecutionGatewayTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = '3f1c2d4e-5a6b-5c7d-8e9f-0a1b2c3d4e5f';

    private array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['robinhood_mcp.enabled' => true]);
    }

    private function tools(?callable $change = null): array
    {
        $tools = json_decode(file_get_contents(base_path('tests/Fixtures/Mcp/robinhood-write-tool-schemas-2026-12-10.json')), true)['tools'];
        if ($change) {
            $tools = $change($tools);
        }

        return array_values($tools);
    }

    private function intent(McpConnection $c, array $patch = []): OrderIntent
    {
        return (new OrderIntent)->forceFill(['mcp_connection_id' => $c->id, 'idempotency_key' => self::KEY, 'payload' => $patch + ['symbol' => 'DEMO', 'side' => 'BUY',
            'type' => 'market', 'quantity' => '1', 'price_bound' => '102.051', 'session' => 'regular_hours', 'time_in_force' => 'day']]);
    }

    private function fake(mixed $placeData, ?callable $tools = null): void
    {
        McpFixture::rpcFake($this->tools($tools), function ($params) use ($placeData) {
            $this->calls[] = $params;
            $data = $params['name'] === 'review_equity_order'
                ? ['symbol' => 'DEMO', 'side' => 'buy', 'type' => 'market', 'order_checks' => [], 'quote_data' => null, 'customer_approval_required' => true]
                : $placeData;

            return is_array($data) ? ['content' => [], 'structuredContent' => ['data' => $data, 'guide' => 'synthetic']] : $data;
        });
    }

    private function order(array $patch = []): array
    {
        return ['order' => $patch + ['id' => 'rh-order-1', 'ref_id' => strtoupper(self::KEY), 'symbol' => 'DEMO', 'side' => 'buy', 'quantity' => '1.00000000',
            'type' => 'market', 'time_in_force' => 'gfd', 'market_hours' => 'regular_hours', 'stop_price' => null, 'created_at' => now()->toISOString()], 'approval' => null];
    }

    public function test_pinned_fingerprints_match_the_captured_schemas(): void
    {
        foreach ($this->tools() as $tool) {
            $this->assertSame(RobinhoodOrderContract::SCHEMA_FINGERPRINT[$tool['name']], Capabilities::fingerprint($tool));
        }
    }

    public function test_reviewed_schema_changes_preserve_explicit_account_inputs_preview_and_direct_orders(): void
    {
        $old = json_decode(file_get_contents(base_path('tests/Fixtures/Mcp/robinhood-write-tool-schemas.json')), true)['tools'];
        foreach ($this->tools() as $tool) {
            $name = $tool['name'];
            if (! in_array($name, SessionFactory::EXECUTION_TOOLS, true)) {
                continue;
            }
            $input = $old[$name]['inputSchema'];
            $input['required'] = array_values(array_diff($input['required'], ['account_number']));
            $this->assertSame(Capabilities::canonical($input), Capabilities::canonical($tool['inputSchema']));
            $before = $old[$name]['outputSchema'];
            $after = $tool['outputSchema'];
            if ($name === 'place_equity_order') {
                unset($before['properties']['data']['properties']['approval'], $after['properties']['data']['properties']['approval']);
            }
            $this->assertSame(Capabilities::canonical($before), Capabilities::canonical($after));
        }
    }

    public function test_writes_disabled_opens_no_session_and_sends_nothing(): void
    {
        $c = McpFixture::connection();
        $this->fake($this->order());
        try {
            app(RobinhoodExecutionGateway::class)->within($c, fn () => $this->fail('Work must not run.'));
            $this->fail('Disabled writes must refuse.');
        } catch (ExecutionFailure $failure) {
            $this->assertSame(['session_disabled', false], [$failure->reason, $failure->maybeSent]);
        }
        Http::assertNothingSent();
    }

    public function test_review_then_place_send_only_intent_terms_and_the_stable_ref_id(): void
    {
        config(['mcp.brokerage_writes_enabled' => true]);
        $c = McpFixture::connection();
        $gateway = app(RobinhoodExecutionGateway::class);
        $this->fake($this->order());
        $intent = $this->intent($c);
        [$review, $placed] = $gateway->within($c, fn () => [$gateway->review($c, $intent), $gateway->place($c, $intent)]);
        $terms = ['account_number' => 'synthetic-agentic', 'symbol' => 'DEMO', 'side' => 'buy', 'type' => 'market', 'quantity' => '1',
            'time_in_force' => 'gfd', 'market_hours' => 'regular_hours'];
        $this->assertSame([['name' => 'review_equity_order', 'arguments' => $terms], ['name' => 'place_equity_order', 'arguments' => $terms + ['ref_id' => self::KEY]]],
            array_map(fn ($call) => ['name' => $call['name'], 'arguments' => $call['arguments']], $this->calls));
        $this->assertSame(['order_checks' => [], 'customer_approval_required' => true], $review);
        $this->assertSame(['order', 'rh-order-1'], [$placed['kind'], $placed['order_id']]);
        $this->assertSame(self::KEY, $placed['receipt']['submitted_ref_id']);
        $this->assertSame(strtoupper(self::KEY), $placed['receipt']['returned_ref_id']);
    }

    public function test_limit_orders_carry_the_bound_and_fractional_limits_are_refused_before_sending(): void
    {
        config(['mcp.brokerage_writes_enabled' => true]);
        $c = McpFixture::connection();
        $gateway = app(RobinhoodExecutionGateway::class);
        $this->fake($this->order());
        $gateway->within($c, fn () => $gateway->review($c, $this->intent($c, ['type' => 'limit', 'price_bound' => '101.65'])));
        $this->assertSame('101.65', $this->calls[0]['arguments']['limit_price']);
        foreach ([['type' => 'limit', 'quantity' => '0.5'], ['time_in_force' => 'gtc'], ['session' => 'extended_hours'], ['side' => 'SHORT']] as $patch) {
            try {
                $gateway->within($c, fn () => $gateway->place($c, $this->intent($c, $patch)));
                $this->fail('Unsupported terms must refuse.');
            } catch (ExecutionFailure $failure) {
                $this->assertSame(['intent_terms_unsupported', false], [$failure->reason, $failure->maybeSent]);
            }
        }
        $this->assertCount(1, $this->calls);
    }

    public function test_approval_response_is_recorded_as_an_approval_not_an_order(): void
    {
        config(['mcp.brokerage_writes_enabled' => true]);
        $c = McpFixture::connection();
        $gateway = app(RobinhoodExecutionGateway::class);
        $this->fake(['order' => null, 'approval' => ['approval_id' => 'approval-9', 'account_number' => 'synthetic-agentic', 'asset_class' => 'ASSET_CLASS_EQUITY',
            'state' => 'APPROVAL_STATE_PENDING', 'is_edited' => false, 'expires_at' => '2026-10-19T14:30:00Z']]);
        $placed = $gateway->within($c, fn () => $gateway->place($c, $this->intent($c)));
        $this->assertSame(['kind' => 'approval', 'approval_id' => 'approval-9', 'state' => 'APPROVAL_STATE_PENDING', 'is_edited' => false,
            'expires_at' => '2026-10-19T14:30:00Z'], $placed);
    }

    public function test_changed_write_schema_refuses_before_any_tool_call(): void
    {
        config(['mcp.brokerage_writes_enabled' => true]);
        $c = McpFixture::connection();
        $gateway = app(RobinhoodExecutionGateway::class);
        $this->fake($this->order(), function ($tools) {
            $tools['place_equity_order']['inputSchema']['properties']['auto_confirm'] = ['type' => 'boolean'];

            return $tools;
        });
        try {
            $gateway->within($c, fn () => $this->fail('Work must not run.'));
            $this->fail('Changed schema must refuse.');
        } catch (ExecutionFailure $failure) {
            $this->assertSame(['write_schema_changed', false], [$failure->reason, $failure->maybeSent]);
        }
        $this->assertSame([], $this->calls);
    }

    public function test_previous_write_catalog_is_rejected_before_preview_or_placement(): void
    {
        config(['mcp.brokerage_writes_enabled' => true]);
        $c = McpFixture::connection();
        $old = json_decode(file_get_contents(base_path('tests/Fixtures/Mcp/robinhood-write-tool-schemas.json')), true)['tools'];
        McpFixture::rpcFake(array_values($old), fn () => $this->fail('No order tool may be called.'));
        try {
            app(RobinhoodExecutionGateway::class)->within($c, fn () => $this->fail('Work must not run.'));
            $this->fail('Previous schema must remain blocked.');
        } catch (ExecutionFailure $failure) {
            $this->assertSame(['write_schema_changed', false], [$failure->reason, $failure->maybeSent]);
        }
    }

    public function test_redesigned_approval_without_edit_state_is_unknown_and_never_retried(): void
    {
        config(['mcp.brokerage_writes_enabled' => true]);
        $c = McpFixture::connection();
        $this->fake(['order' => null, 'approval' => ['approval_id' => 'approval-new', 'account_number' => 'synthetic-agentic',
            'state' => 'APPROVAL_STATE_PENDING', 'expires_at' => '2026-10-19T14:30:00Z',
            'proposed_order' => ['equity' => ['symbol' => 'DEMO', 'side' => 'buy', 'quantity' => '1']]]]);
        $gateway = app(RobinhoodExecutionGateway::class);
        try {
            $gateway->within($c, fn () => $gateway->place($c, $this->intent($c)));
            $this->fail('Missing edit state must not be fabricated.');
        } catch (ExecutionFailure $failure) {
            $this->assertSame(['place_response_unrecognized', true], [$failure->reason, $failure->maybeSent]);
        }
        $this->assertCount(1, $this->calls);
    }

    public function test_place_failures_after_sending_are_unknown_and_never_retried(): void
    {
        config(['mcp.brokerage_writes_enabled' => true]);
        $c = McpFixture::connection();
        $gateway = app(RobinhoodExecutionGateway::class);
        foreach (['place_outcome_unknown' => Http::response('', 503), 'place_response_unrecognized' => ['order' => null, 'approval' => null],
            'place_order_differs' => $this->order(['quantity' => '2'])] as $reason => $response) {
            $this->calls = [];
            $this->fake($response);
            try {
                $gateway->within($c, fn () => $gateway->place($c, $this->intent($c)));
                $this->fail('Expected an unknown outcome.');
            } catch (ExecutionFailure $failure) {
                $this->assertSame([$reason, true], [$failure->reason, $failure->maybeSent]);
            }
            $this->assertCount(1, $this->calls, 'One place request; no retry.');
        }
        $this->fake($this->order(['ref_id' => 'malformed-reference']));
        try {
            $gateway->within($c, fn () => $gateway->place($c, $this->intent($c)));
            $this->fail('A malformed ref_id must not bind.');
        } catch (ExecutionFailure $failure) {
            $this->assertSame(['place_order_differs', true], [$failure->reason, $failure->maybeSent]);
        }
    }

    public function test_correlated_exact_order_response_can_return_a_different_reference_without_resending(): void
    {
        config(['mcp.brokerage_writes_enabled' => true]);
        $c = McpFixture::connection();
        $gateway = app(RobinhoodExecutionGateway::class);
        $returned = '00000000-0000-4000-8000-000000000001';
        $this->fake($this->order(['ref_id' => $returned]));
        $placed = $gateway->within($c, fn () => $gateway->place($c, $this->intent($c)));
        $this->assertSame('rh-order-1', $placed['order_id']);
        $this->assertSame(self::KEY, $this->calls[0]['arguments']['ref_id'], 'The submitted key is never replaced.');
        $this->assertSame([self::KEY, $returned], [$placed['receipt']['submitted_ref_id'], $placed['receipt']['returned_ref_id']]);
        $this->assertSame('correlated_submission_response_v1', $placed['receipt']['contract']);
        $this->assertCount(1, $this->calls);
    }

    public function test_response_terms_and_time_must_match_even_when_reference_matches(): void
    {
        config(['mcp.brokerage_writes_enabled' => true]);
        $c = McpFixture::connection();
        $gateway = app(RobinhoodExecutionGateway::class);
        foreach ([['symbol' => 'OTHER'], ['side' => 'sell'], ['quantity' => '1.000001'], ['type' => 'limit'], ['market_hours' => 'extended_hours'],
            ['time_in_force' => 'gtc'], ['stop_price' => '99'], ['created_at' => null], ['created_at' => 'now'],
            ['created_at' => now()->subMinutes(2)->toISOString()], ['created_at' => now()->addMinutes(2)->toISOString()], ['id' => 'bad id']] as $patch) {
            $this->calls = [];
            $this->fake($this->order($patch));
            try {
                $gateway->within($c, fn () => $gateway->place($c, $this->intent($c)));
                $this->fail('Contradictory response must stay unknown: '.json_encode($patch));
            } catch (ExecutionFailure $failure) {
                $this->assertSame(['place_order_differs', true], [$failure->reason, $failure->maybeSent]);
            }
            $this->assertCount(1, $this->calls, 'Never retry a possible submission.');
        }
    }

    public function test_direct_limit_response_must_echo_the_exact_limit_price(): void
    {
        config(['mcp.brokerage_writes_enabled' => true]);
        $c = McpFixture::connection();
        $gateway = app(RobinhoodExecutionGateway::class);
        $intent = $this->intent($c, ['type' => 'limit']);
        $this->fake($this->order(['type' => 'limit', 'price' => '102.051000']));
        $placed = $gateway->within($c, fn () => $gateway->place($c, $intent));
        $this->assertSame('102.051', $placed['receipt']['limit_price']);
        $this->fake($this->order(['type' => 'limit', 'price' => '102.052']));
        $this->expectException(ExecutionFailure::class);
        $gateway->within($c, fn () => $gateway->place($c, $intent));
    }

    public function test_a_response_for_a_different_rpc_request_cannot_prove_ownership(): void
    {
        config(['mcp.brokerage_writes_enabled' => true]);
        $c = McpFixture::connection();
        $order = $this->order(['ref_id' => '00000000-0000-4000-8000-000000000001']);
        $calls = 0;
        McpFixture::rpcFake($this->tools(), function ($params, $request) use ($order, &$calls) {
            $calls++;
            $rpc = json_decode($request->body(), true);

            return Http::response(['jsonrpc' => '2.0', 'id' => $rpc['id'] + 999, 'result' => [
                'content' => [], 'structuredContent' => ['data' => $order, 'guide' => 'synthetic']]]);
        });
        $gateway = app(RobinhoodExecutionGateway::class);
        try {
            $gateway->within($c, fn () => $gateway->place($c, $this->intent($c)));
            $this->fail('An unrelated RPC response cannot establish ownership.');
        } catch (ExecutionFailure $failure) {
            $this->assertSame(['place_outcome_unknown', true], [$failure->reason, $failure->maybeSent]);
        }
        $this->assertSame(1, $calls, 'No transport retry on an uncorrelated response.');
    }

    public function test_read_sessions_cannot_reach_order_tools_even_with_writes_enabled(): void
    {
        config(['mcp.brokerage_writes_enabled' => true]);
        $c = McpFixture::connection();
        $this->fake($this->order());
        $session = app(SessionFactory::class)->open($c);
        try {
            $session->call('place_equity_order', ['account_number' => 'synthetic-agentic', 'symbol' => 'DEMO', 'side' => 'buy', 'type' => 'market']);
            $this->fail('A read session must not call an order tool.');
        } catch (\Throwable) {
            $this->assertSame([], $this->calls);
        } finally {
            $session->close();
        }
        Http::assertNotSent(fn ($request) => ($request['method'] ?? null) === 'tools/call');
    }

    public function test_tools_cannot_be_called_outside_the_verified_session(): void
    {
        config(['mcp.brokerage_writes_enabled' => true]);
        $c = McpFixture::connection();
        try {
            app(RobinhoodExecutionGateway::class)->place($c, $this->intent($c));
            $this->fail('No open session.');
        } catch (ExecutionFailure $failure) {
            $this->assertSame(['write_session_not_open', false], [$failure->reason, $failure->maybeSent]);
        }
        Http::assertNothingSent();
    }
}
