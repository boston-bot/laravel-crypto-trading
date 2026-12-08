<?php

namespace Tests\Integration;

use App\Models\User;
use App\Services\PredictionMarkets\FixturePaper;
use App\Support\Mcp\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class PredictionPaperConcurrencyTest extends TestCase
{
    protected function setUp(): void
    {
        if (getenv('DB_CONNECTION') !== 'pgsql_test') {
            $this->markTestSkipped('Dedicated PostgreSQL fixture required.');
        }
        parent::setUp();
        $this->artisan('migrate', ['--database' => 'pgsql_test', '--force' => true])->assertSuccessful();
        CarbonImmutable::setTestNow('2026-12-06T18:10:00Z');
        config(['prediction_markets.enabled' => true, 'prediction_markets.paper_enabled' => true]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function race(User $actor, string $action, int $account, array $arguments): array
    {
        $workers = [];
        try {
            foreach ($arguments as $argument) {
                $worker = new Process([PHP_BINARY, base_path('tests/Support/prediction-paper-worker.php'), (string) $actor->id, $action, (string) $account, (string) $argument], base_path(), [
                    'APP_ENV' => 'testing', 'APP_KEY' => config('app.key'), 'DB_CONNECTION' => 'pgsql_test', 'DB_URL' => '', 'LOG_CHANNEL' => 'null',
                ]);
                $worker->setTimeout(25);
                $worker->start();
                $workers[] = $worker;
            }
            $results = [];
            foreach ($workers as $worker) {
                $worker->wait();
                $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput().$worker->getOutput());
                $results[] = json_decode($worker->getOutput(), true, 32, JSON_THROW_ON_ERROR);
            }

            return $results;
        } finally {
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop();
                }
            }
        }
    }

    public function test_workers_cannot_recredit_overspend_reuse_depth_or_duplicate_settlement_and_history_is_immutable(): void
    {
        $actor = User::factory()->create();
        config(['mcp.operator_emails' => [$actor->email]]);
        try {
            $request = (string) Str::uuid();
            $created = $this->race($actor, 'create', 0, array_fill(0, 4, $request));
            $this->assertCount(1, array_unique(array_column($created, 'account_id')));
            $account = $created[0]['account_id'];
            $reserved = $this->race($actor, 'reserve', $account, array_map(fn () => (string) Str::uuid(), range(1, 4)));
            $this->assertSame(3, count(array_filter($reserved, fn ($r) => $r['status'] === 'reserved')));
            $this->assertSame(1, count(array_filter($reserved, fn ($r) => $r['status'] === 'rejected')));
            $paper = app(FixturePaper::class);
            $at = CarbonImmutable::parse('2026-12-06T18:00:01Z');
            $book = $paper->book($actor, $account, 'one-shared-sample', ['origin' => 'synthetic_fixture', 'scenario' => 'synthetic_cpi_1',
                'source_at' => $at->format('Y-m-d\TH:i:s\Z'), 'retrieved_at' => $at->format('Y-m-d\TH:i:s\Z'),
                'yes' => ['bids' => [['0.53', '100']], 'asks' => [['0.54', '1']]],
                'no' => ['bids' => [['0.05', '100']], 'asks' => [['0.10', '1']]]], $at)['book_id'];
            $fills = $this->race($actor, 'process', $account, array_fill(0, 4, $book));
            $this->assertSame(1, array_sum(array_column($fills, 'fill_count')));
            $this->race($actor, 'settle', $account, array_fill(0, 4, 'unused'));
            $report = $paper->report($actor, $account, $at->addSecond());
            $this->assertSame([], $report['reconciliation_errors']);
            $this->assertSame(0, Decimal::from('100.43')->compareTo(Decimal::from($report['balances']['cash'])));
            $this->assertSame(0, Decimal::from('0')->compareTo(Decimal::from($report['balances']['reserved'])));
            $this->assertDatabaseCount('pm_paper_settlements', 1);
            $this->assertDatabaseCount('pm_paper_fills', 1);
            foreach (['accounts', 'journals', 'entries', 'orders', 'books', 'fills', 'settlements'] as $suffix) {
                $table = 'pm_paper_'.$suffix;
                $this->assertNotNull(DB::selectOne("SELECT tablename FROM pg_tables WHERE schemaname = 'mcp_trading' AND tablename = ?", [$table]));
                foreach (['update', 'delete'] as $operation) {
                    $row = DB::table($table)->first();
                    try {
                        DB::transaction(function () use ($table, $row, $operation): void {
                            $query = DB::table($table)->where('id', $row->id);
                            $operation === 'update' ? $query->update(['id' => $row->id]) : $query->delete();
                        });
                        $this->fail('Immutable simulation history was changed');
                    } catch (QueryException $e) {
                        $this->assertStringContainsString('Prediction market history is immutable', $e->getMessage());
                    }
                }
            }
            $migration = require database_path('migrations/2026_12_06_000045_create_prediction_paper.php');
            try {
                $migration->down();
                $this->fail('Destructive simulation rollback accepted');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('Forward-only', $e->getMessage());
            }
            $this->artisan('migrate', ['--database' => 'pgsql_test', '--force' => true])->assertSuccessful();
        } finally {
            DB::statement('TRUNCATE "mcp_trading"."pm_paper_entries", "mcp_trading"."pm_paper_fills", "mcp_trading"."pm_paper_settlements", "mcp_trading"."pm_paper_books", "mcp_trading"."pm_paper_orders", "mcp_trading"."pm_paper_journals", "mcp_trading"."pm_paper_accounts" RESTART IDENTITY');
            $actor->delete();
        }
    }
}
