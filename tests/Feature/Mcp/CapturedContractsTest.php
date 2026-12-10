<?php

namespace Tests\Feature\Mcp;

use App\Models\User;
use App\Services\Broker\Agentic\Operation;
use App\Services\Broker\Agentic\ReadError;
use App\Services\Broker\Agentic\ReadFailure;
use App\Services\Broker\Agentic\RobinhoodGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\Support\McpFixture;
use Tests\TestCase;

class CapturedContractsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['robinhood_mcp.enabled' => true]);
        $this->travelTo(Carbon::parse('2026-10-16T21:47:00Z'));
    }

    private function fixture(Operation $operation): array
    {
        return json_decode(file_get_contents(base_path('tests/Fixtures/Mcp/robinhood-'.$operation->value.'-sanitized.json')), true, flags: JSON_THROW_ON_ERROR)['response'];
    }

    private function capturedFake(callable $callback): void
    {
        $catalog = json_decode(file_get_contents(base_path('tests/Fixtures/Mcp/robinhood-catalog-2026-12-10.json')), true, flags: JSON_THROW_ON_ERROR)['tools'];
        McpFixture::rpcFake(array_values($catalog), function ($params) use ($callback) {
            return ['content' => [], 'structuredContent' => $callback($params)];
        });
    }

    public function test_captured_sanitized_contracts_normalize_with_explicit_scope_and_coverage(): void
    {
        $connection = McpFixture::connection();
        $catalog = json_decode(file_get_contents(base_path('tests/Fixtures/Mcp/robinhood-catalog-2026-12-10.json')), true)['tools'];
        $connection->update(['capability_manifest' => $catalog]);
        foreach (['accounts' => 3, 'portfolio' => 1, 'positions' => 2, 'orders' => 3, 'instruments' => 1, 'quotes' => 1] as $name => $count) {
            $operation = Operation::from($name);
            $body = $this->fixture($operation);
            $this->capturedFake(function ($params) use ($operation, $body) {
                if (in_array($operation, [Operation::Portfolio, Operation::Positions, Operation::Orders], true)) {
                    $this->assertSame('synthetic-agentic', $params['arguments']['account_number']);
                }
                if ($operation === Operation::Quotes) {
                    $this->assertSame(['TEST'], $params['arguments']['symbols']);
                }
                if ($operation === Operation::Instruments) {
                    $this->assertSame('TEST', $params['arguments']['query']);
                }

                return $body;
            });
            $result = app(RobinhoodGateway::class)->read($connection, $operation, in_array($operation, [Operation::Instruments, Operation::Quotes], true) ? ['symbol' => 'TEST'] : []);
            $this->assertTrue($result->complete, $name);
            $this->assertCount($count, $result->records, $name);
            if ($operation === Operation::Accounts) {
                $this->assertSame(['personal', 'personal', 'agentic'], array_map(fn ($row) => $row->fields['account_kind'], $result->records));
            }
            if ($operation === Operation::Positions) {
                $this->assertSame('equities', $result->coverage);
                $this->assertArrayNotHasKey('id', $result->records[0]->fields);
                $this->assertArrayNotHasKey('instrument_id', $result->records[0]->fields);
                $this->assertSame('request_binding', $result->records[0]->fields['account_scope']);
                $this->assertNull($result->records[0]->sourceAsOf);
            }
            if ($operation === Operation::Quotes) {
                $this->assertSame('100.16', (string) $result->records[0]->fields['last']);
                $this->assertSame('extended', $result->records[0]->fields['last_session']);
                $this->assertNotNull($result->records[0]->sourceAsOf);
            }
        }
    }

    public function test_real_contract_null_rows_are_unknown_and_missing_cursor_is_a_terminal_page(): void
    {
        $connection = McpFixture::connection();
        $catalog = json_decode(file_get_contents(base_path('tests/Fixtures/Mcp/robinhood-catalog-2026-12-10.json')), true)['tools'];
        $connection->update(['capability_manifest' => $catalog]);
        $body = $this->fixture(Operation::Positions);
        $body['data']['positions'] = null;
        $this->capturedFake(fn () => $body);
        $result = app(RobinhoodGateway::class)->read($connection, Operation::Positions);
        $this->assertFalse($result->complete);
        $this->assertSame(ReadError::Incomplete, $result->incompleteReason);
        $body['data']['positions'] = [];
        $this->capturedFake(fn () => $body);
        $this->assertTrue(app(RobinhoodGateway::class)->read($connection, Operation::Positions)->complete);
    }

    public function test_reviewed_quote_contract_recovers_discovery_and_preserves_live_prices_without_a_close(): void
    {
        $connection = McpFixture::connection();
        $connection->update(['status' => 'schema_changed', 'error_code' => 'schema_changed']);
        $gateway = app(RobinhoodGateway::class);
        $body = $this->fixture(Operation::Quotes);
        unset($body['data']['results'][0]['close']);
        $body['data']['closes_error'] = 'Synthetic unavailable close';
        $this->capturedFake(fn () => $body);
        $gateway->discover($connection);
        $this->assertSame('connected', $connection->fresh()->status);
        $this->assertNull($connection->fresh()->error_code);
        $result = $gateway->read($connection, Operation::Quotes, ['symbol' => 'TEST']);
        $this->assertTrue($result->complete);
        $quote = $result->records[0];
        $this->assertSame('100.10', (string) $quote->fields['bid']);
        $this->assertSame('100.20', (string) $quote->fields['ask']);
        $this->assertSame('100.16', (string) $quote->fields['last']);
        $this->assertSame('extended', $quote->fields['last_session']);
        $this->assertSame('2026-10-16T21:46:42+00:00', $quote->sourceAsOf->format(DATE_ATOM));
    }

    public function test_quote_identity_gaps_and_conflicts_never_become_usable_quotes(): void
    {
        foreach (['missing_symbol', 'conflicting_symbol', 'null_quote', 'stale_quote'] as $case) {
            $connection = McpFixture::connection();
            $body = $this->fixture(Operation::Quotes);
            $row = &$body['data']['results'][0];
            if ($case === 'missing_symbol') {
                unset($row['symbol']);
            } elseif ($case === 'conflicting_symbol') {
                $row['symbol'] = 'OTHER';
            } elseif ($case === 'null_quote') {
                $row['quote'] = null;
            } else {
                foreach (['venue_bid_time', 'venue_ask_time', 'venue_last_trade_time', 'venue_last_non_reg_trade_time'] as $key) {
                    $row['quote'][$key] = '2026-10-15T21:00:00Z';
                }
            }
            unset($row);
            $this->capturedFake(fn () => $body);
            $gateway = app(RobinhoodGateway::class);
            $gateway->discover($connection);
            try {
                $result = $gateway->read($connection, Operation::Quotes, ['symbol' => 'TEST']);
                if (in_array($case, ['null_quote', 'stale_quote'], true)) {
                    $this->assertFalse($result->complete, $case);
                    $this->assertSame($case === 'null_quote' ? ReadError::Incomplete : ReadError::Stale, $result->incompleteReason);
                    $this->assertSame([], $result->records);

                    continue;
                }
                $this->fail($case.' must be refused');
            } catch (ReadFailure $failure) {
                $this->assertSame(match ($case) {
                    'null_quote' => ReadError::Incomplete,
                    'stale_quote' => ReadError::Stale,
                    default => ReadError::Malformed,
                }, $failure->reason, $case);
            }
        }
    }

    public function test_old_quote_schema_is_still_blocked_before_a_quote_call(): void
    {
        $connection = McpFixture::connection();
        $catalog = json_decode(file_get_contents(base_path('tests/Fixtures/Mcp/robinhood-catalog-2026-11-27.json')), true)['tools'];
        $connection->update(['capability_manifest' => $catalog]);
        McpFixture::rpcFake(array_values($catalog), fn () => throw new \RuntimeException('Quote must not run'));
        try {
            app(RobinhoodGateway::class)->read($connection, Operation::Quotes, ['symbol' => 'TEST']);
            $this->fail('Unreviewed schema must remain blocked');
        } catch (ReadFailure $failure) {
            $this->assertSame(ReadError::SchemaChanged, $failure->reason);
        }
        Http::assertNothingSent();
    }

    public function test_optional_not_found_does_not_replace_valid_quotes_or_invent_missing_ones(): void
    {
        foreach ([null, [], ['OTHER']] as $missing) {
            $connection = McpFixture::connection();
            $body = $this->fixture(Operation::Quotes);
            $body['data']['not_found'] = $missing;
            $this->capturedFake(fn () => $body);
            $gateway = app(RobinhoodGateway::class);
            $gateway->discover($connection);
            $result = $gateway->read($connection, Operation::Quotes, ['symbol' => 'TEST']);
            $this->assertTrue($result->complete);
            $this->assertCount(1, $result->records);
        }
        foreach ([true, false] as $contradictoryRow) {
            $connection = McpFixture::connection();
            $body = $this->fixture(Operation::Quotes);
            $body['data']['not_found'] = ['TEST'];
            if (! $contradictoryRow) {
                $body['data']['results'] = [];
            }
            $this->capturedFake(fn () => $body);
            $gateway = app(RobinhoodGateway::class);
            $gateway->discover($connection);
            $result = $gateway->read($connection, Operation::Quotes, ['symbol' => 'TEST']);
            $this->assertFalse($result->complete);
            $this->assertSame([], $result->records);
            $this->assertSame(ReadError::Incomplete, $result->incompleteReason);
        }
    }

    public function test_previous_reviewed_quote_catalog_now_blocks_before_calling_quotes(): void
    {
        $connection = McpFixture::connection();
        $catalog = json_decode(file_get_contents(base_path('tests/Fixtures/Mcp/robinhood-catalog-2026-12-04.json')), true)['tools'];
        $connection->update(['capability_manifest' => $catalog]);
        McpFixture::rpcFake(array_values($catalog), fn () => throw new \RuntimeException('Quote must not run'));
        $this->expectException(ReadFailure::class);
        try {
            app(RobinhoodGateway::class)->read($connection, Operation::Quotes, ['symbol' => 'TEST']);
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_missing_member_of_quote_batch_or_malformed_missing_list_cannot_be_used(): void
    {
        foreach ([['OTHER'], 'OTHER', [123]] as $missing) {
            $connection = McpFixture::connection();
            $body = $this->fixture(Operation::Quotes);
            $body['data']['not_found'] = $missing;
            $this->capturedFake(fn () => $body);
            $gateway = app(RobinhoodGateway::class);
            $gateway->discover($connection);
            try {
                $result = $gateway->read($connection, Operation::Quotes, ['symbols' => ['TEST', 'OTHER']]);
                $this->assertFalse($result->complete);
                $this->assertSame([], $result->records);
                $this->assertSame(ReadError::Incomplete, $result->incompleteReason);
                $this->assertIsArray($missing);
            } catch (ReadFailure $failure) {
                $this->assertSame(ReadError::Malformed, $failure->reason);
                $this->assertNotSame(['OTHER'], $missing);
            }
        }
    }

    public function test_real_contract_positions_continue_until_terminal_page_without_duplicate_symbols(): void
    {
        $connection = McpFixture::connection();
        $connection->update(['capability_manifest' => json_decode(file_get_contents(base_path('tests/Fixtures/Mcp/robinhood-catalog-2026-12-10.json')), true)['tools']]);
        $body = $this->fixture(Operation::Positions);
        $first = $body;
        $first['data']['positions'] = [$body['data']['positions'][0]];
        $first['data']['next'] = 'synthetic-cursor';
        $second = $body;
        $second['data']['positions'] = [$body['data']['positions'][1]];
        $this->capturedFake(fn ($params) => isset($params['arguments']['cursor']) ? $second : $first);
        $result = app(RobinhoodGateway::class)->read($connection, Operation::Positions);
        $this->assertTrue($result->complete);
        $this->assertSame(2, $result->pages);
        $this->assertCount(2, $result->records);
    }

    public function test_scoped_browser_response_masks_account_numbers(): void
    {
        $user = User::factory()->create();
        config(['mcp.operator_emails' => [$user->email]]);
        $connection = McpFixture::connection($user);
        $connection->update(['capability_manifest' => json_decode(file_get_contents(base_path('tests/Fixtures/Mcp/robinhood-catalog-2026-12-10.json')), true)['tools']]);
        $this->capturedFake(fn () => $this->fixture(Operation::Portfolio));
        $response = $this->actingAs($user)->getJson('/mcp/robinhood/reads/portfolio')->assertOk();
        $response->assertJsonPath('records.0.data.account_id', '…ntic');
        $this->assertStringNotContainsString('synthetic-agentic', $response->getContent());
    }
}
