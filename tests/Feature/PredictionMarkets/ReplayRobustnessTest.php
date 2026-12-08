<?php

namespace Tests\Feature\PredictionMarkets;

use App\Models\User;
use App\Services\PredictionMarkets\PredictionReplay;
use App\Services\PredictionMarkets\ReplayRobustness;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\RecordsNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class ReplayRobustnessTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(bool $complete = true): array
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-07T20:00:00Z'));
        $actor = User::factory()->create();
        config(['mcp.operator_emails' => [$actor->email], 'prediction_markets.enabled' => true, 'prediction_markets.historical_replay_enabled' => true]);
        $id = (string) Str::uuid();
        $service = app(PredictionReplay::class);
        $service->register($actor, $id, false, true);
        if ($complete) {
            $development = $service->run($actor, $id, 'development');
            $holdout = $service->run($actor, $id, 'holdout');
        }

        return [$actor, $id, $service];
    }

    public function test_frozen_plan_sources_dry_run_idempotency_and_offline_review(): void
    {
        [$actor, $id, $service] = $this->fixture();
        $before = $service->review($actor, $id);
        $this->assertSame(ReplayRobustness::specification(), $before['manifest']['robustness']);
        $this->assertSame('dry_run', $service->robustness($actor, $id, true)['status']);
        $this->assertDatabaseCount('pm_replay_results', 2);
        $report = $service->robustness($actor, $id);
        $this->assertSame($report, $service->robustness($actor, strtoupper($id)));
        $this->assertDatabaseCount('pm_replay_results', 3);
        foreach ($report['source_results'] as $phase => $reference) {
            $row = DB::table('pm_replay_results')->where('id', $reference['result_id'])->sole();
            $this->assertSame($phase, $row->phase);
            $this->assertSame(hash('sha256', $row->payload), $reference['fingerprint']);
        }
        $this->assertFalse($report['eligible_for_paper']);
        $this->assertFalse($report['execution_authorized']);
        foreach (['pm_evidence', 'pm_forecasts', 'pm_data_requests', 'pm_paper_orders', 'mcp_execution_intents', 'mcp_paper_sim_orders'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        config(['prediction_markets.enabled' => false, 'prediction_markets.historical_replay_enabled' => false]);
        $after = $service->review($actor, $id);
        $this->assertSame($report, $after['results']['robustness']);
        $this->assertSame($before['results'], array_intersect_key($after['results'], $before['results']));
        Http::assertNothingSent();
        $this->expectException(RuntimeException::class);
        $service->robustness($actor, $id);
    }

    public function test_report_requires_both_persisted_phases_even_after_dry_runs(): void
    {
        [$actor, $id, $service] = $this->fixture(false);
        $service->run($actor, $id, 'development', true);
        foreach ([false, true] as $developmentPersisted) {
            if ($developmentPersisted) {
                $service->run($actor, $id, 'development');
                $service->run($actor, $id, 'holdout', true);
            }
            try {
                $service->robustness($actor, $id);
                $this->fail('Incomplete phases accepted');
            } catch (RuntimeException $error) {
                $this->assertStringContainsString('Persist development and holdout', $error->getMessage());
            }
        }
        $this->assertSame(0, DB::table('pm_replay_results')->where('phase', 'robustness')->count());
        Http::assertNothingSent();
    }

    public function test_foreign_or_revoked_operators_cannot_analyze_an_experiment(): void
    {
        [$actor, $id, $service] = $this->fixture();
        $other = User::factory()->create();
        config(['mcp.operator_emails' => [$actor->email, $other->email]]);
        try {
            $service->robustness($other, $id);
            $this->fail('Foreign experiment analyzed');
        } catch (RecordsNotFoundException) {
            $this->assertDatabaseCount('pm_replay_results', 2);
        }
        config(['mcp.operator_emails' => []]);
        $this->expectException(AuthorizationException::class);
        $service->robustness($actor, $id);
    }

    public function test_gate_closure_at_publication_rolls_back_without_a_report(): void
    {
        [$actor, $id, $service] = $this->fixture();
        $this->app->instance(ReplayRobustness::class, new class
        {
            public function build(array $dataset, array $development, array $holdout): array
            {
                $result = (new ReplayRobustness)->build($dataset, $development, $holdout);
                config(['prediction_markets.historical_replay_enabled' => false]);

                return $result;
            }
        });
        try {
            $service->robustness($actor, $id);
            $this->fail('Closed gate published report');
        } catch (RuntimeException) {
            $this->assertDatabaseCount('pm_replay_results', 2);
        }
        Http::assertNothingSent();
    }

    public function test_interrupted_publication_can_restart_without_partial_or_duplicate_reports(): void
    {
        [$actor, $id, $service] = $this->fixture();
        try {
            DB::transaction(function () use ($actor, $id, $service) {
                $service->robustness($actor, $id);
                throw new RuntimeException('synthetic interruption');
            });
        } catch (RuntimeException) {
        }
        $this->assertDatabaseCount('pm_replay_results', 2);
        $report = $service->robustness($actor, $id);
        $this->assertSame($report, $service->robustness($actor, $id));
        $this->assertDatabaseCount('pm_replay_results', 3);
    }

    public function test_unregistered_analysis_plan_is_rejected_and_v2_completed_history_stays_readable(): void
    {
        [$actor, $id, $service] = $this->fixture();
        $manifest = $service->review($actor, $id)['manifest'];
        foreach (['changed_plan', 'legacy_v2'] as $case) {
            $copy = $manifest;
            if ($case === 'changed_plan') {
                $copy['robustness']['replicates'] = 1;
            } else {
                $copy['version'] = 'cpi_fixture_vintage_replay_v2';
                unset($copy['robustness']);
            }
            $encoded = json_encode($copy, JSON_THROW_ON_ERROR);
            $hash = hash('sha256', $encoded);
            $request = (string) Str::uuid();
            $row = DB::table('pm_replay_experiments')->insertGetId(['user_id' => $actor->id, 'request_id' => $request,
                'manifest' => $encoded, 'fingerprint' => $hash, 'created_at' => now()]);
            $legacy = ['status' => 'completed', 'version' => $copy['version'], 'phase' => 'development', 'synthetic' => true,
                'manifest_hash' => $hash, 'request_id' => $request, 'eligible_for_paper' => false, 'execution_authorized' => false];
            $payload = json_encode($legacy, JSON_THROW_ON_ERROR);
            DB::table('pm_replay_results')->insert(['experiment_id' => $row, 'phase' => 'development', 'payload' => $payload,
                'fingerprint' => hash('sha256', $payload), 'created_at' => now()]);
            $this->assertSame($legacy, $service->review($actor, $request)['results']['development']);
            try {
                $service->robustness($actor, $request);
                $this->fail('Unregistered methodology analyzed');
            } catch (RuntimeException $error) {
                $this->assertStringContainsString('methodology changed', $error->getMessage());
            }
        }
    }

    public function test_cli_analysis_is_explicit_and_offline_show_retains_the_report(): void
    {
        [$actor, $id, $service] = $this->fixture();
        $args = ['--actor' => $actor->id, '--request' => $id];
        $this->artisan('prediction:replay', ['action' => 'robustness'] + $args)->assertFailed();
        $this->artisan('prediction:replay', ['action' => 'robustness', '--fixture' => true, '--calibration-fixture' => true] + $args)->assertFailed();
        $this->artisan('prediction:replay', ['action' => 'robustness', '--fixture' => true, '--dry-run' => true] + $args)->assertSuccessful();
        $this->assertDatabaseCount('pm_replay_results', 2);
        $this->artisan('prediction:replay', ['action' => 'robustness', '--fixture' => true] + $args)->assertSuccessful();
        config(['prediction_markets.enabled' => false]);
        $this->artisan('prediction:replay', ['action' => 'show'] + $args)->assertSuccessful();
        $this->assertArrayHasKey('robustness', $service->review($actor, $id)['results']);
        Http::assertNothingSent();
    }

    public function test_report_rejects_source_results_bound_to_another_experiment(): void
    {
        [$actor, $id, $service] = $this->fixture();
        $sources = $service->review($actor, $id)['results'];
        $otherId = (string) Str::uuid();
        $service->register($actor, $otherId, false, true);
        $rowId = DB::table('pm_replay_experiments')->where('user_id', $actor->id)->where('request_id', $otherId)->value('id');
        foreach ($sources as $phase => $payload) {
            $encoded = json_encode($payload, JSON_THROW_ON_ERROR);
            DB::table('pm_replay_results')->insert(['experiment_id' => $rowId, 'phase' => $phase, 'payload' => $encoded,
                'fingerprint' => hash('sha256', $encoded), 'created_at' => now()]);
        }
        try {
            $service->robustness($actor, $otherId);
            $this->fail('Foreign source result accepted');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('binding mismatch', $error->getMessage());
        }
        $this->assertSame(0, DB::table('pm_replay_results')->where('phase', 'robustness')->count());
    }
}
