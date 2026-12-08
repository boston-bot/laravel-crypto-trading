<?php

namespace Tests\Feature\PredictionMarkets;

use App\Models\User;
use App\Services\PredictionMarkets\CpiVintageReplay;
use App\Services\PredictionMarkets\PredictionReplay;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\RecordsNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class ReplayTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-07T18:00:00Z'));
    }

    private function actor(): User
    {
        $actor = User::factory()->create();
        config(['mcp.operator_emails' => [$actor->email], 'prediction_markets.enabled' => true,
            'prediction_markets.historical_replay_enabled' => true]);

        return $actor;
    }

    public function test_registration_development_holdout_are_frozen_idempotent_and_offline_reviewable(): void
    {
        $actor = $this->actor();
        $id = (string) Str::uuid();
        $service = app(PredictionReplay::class);
        $dry = $service->register($actor, $id, true);
        $this->assertSame('dry_run', $dry['status']);
        $this->assertDatabaseCount('pm_replay_experiments', 0);
        $registered = $service->register($actor, strtoupper($id));
        $this->assertSame($dry['manifest_hash'], $registered['manifest_hash']);
        $this->assertSame($registered, $service->register($actor, $id));
        $dryRun = $service->run($actor, $id, 'development', true);
        $this->assertSame('dry_run', $dryRun['status']);
        $this->assertDatabaseCount('pm_replay_results', 0);
        $development = $service->run($actor, $id, 'development');
        $this->assertSame($development, $service->run($actor, $id, 'development'));
        $holdout = $service->run($actor, $id, 'holdout');
        $this->assertSame($holdout, $service->run($actor, $id, 'holdout'));
        $this->assertDatabaseCount('pm_replay_experiments', 1);
        $this->assertDatabaseCount('pm_replay_results', 2);
        foreach (['mcp_execution_intents', 'mcp_paper_sim_orders', 'pm_paper_orders', 'pm_forecasts', 'pm_data_requests'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        config(['prediction_markets.enabled' => false, 'prediction_markets.historical_replay_enabled' => false]);
        $review = $service->review($actor, $id);
        $this->assertSame($registered['manifest_hash'], $review['manifest_hash']);
        $this->assertSame($development, $review['results']['development']);
        $this->assertSame($holdout, $review['results']['holdout']);
        $this->assertSame('initial', $review['manifest']['parameters']['release_vintage']);
        Http::assertNothingSent();
    }

    public function test_disabled_invalid_flags_and_nonoperators_cannot_register_or_run(): void
    {
        $actor = $this->actor();
        $service = app(PredictionReplay::class);
        $id = (string) Str::uuid();
        foreach ([['prediction_markets.historical_replay_enabled' => false], ['prediction_markets.historical_replay_enabled' => 'true'],
            ['prediction_markets.historical_replay_enabled' => true, 'prediction_markets.enabled' => false]] as $flags) {
            config($flags);
            try {
                $service->register($actor, $id);
                $this->fail('Disabled gate accepted');
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
        config(['prediction_markets.enabled' => true, 'prediction_markets.historical_replay_enabled' => true]);
        try {
            $service->register(User::factory()->create(), $id);
            $this->fail('Unauthorized actor accepted');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }
        $this->assertDatabaseCount('pm_replay_experiments', 0);
        Http::assertNothingSent();
    }

    public function test_larger_fixture_freezes_calibration_and_scoring_before_explicit_holdout(): void
    {
        $actor = $this->actor();
        $id = (string) Str::uuid();
        $service = app(PredictionReplay::class);
        $service->register($actor, $id, false, true);
        $manifest = $service->review($actor, $id)['manifest'];
        $this->assertSame('calibration', $manifest['fixture']);
        $this->assertSame('0.000000000001', $manifest['scoring']['log_loss_epsilon']);
        $this->assertSame('calibration', $manifest['calibration']['fit_split']);
        $this->assertSame('dry_run', $service->run($actor, $id, 'development', true)['status']);
        $this->assertDatabaseCount('pm_replay_results', 0);
        $development = $service->run($actor, $id, 'development');
        $this->assertSame('fitted', $development['calibration']['status']);
        $holdout = $service->run($actor, $id, 'holdout');
        $this->assertSame($development['calibration'], $holdout['calibration']);
        $this->assertNotNull($holdout['calibration_evaluation']['holdout']['calibrated']['log_loss']);
        $this->assertFalse($holdout['calibration_accepted']);
        $this->assertFalse($holdout['eligible_for_paper']);
        $this->assertDatabaseCount('pm_paper_orders', 0);
        $this->assertDatabaseCount('mcp_execution_intents', 0);
        config(['prediction_markets.enabled' => false]);
        $review = $service->review($actor, $id);
        $this->assertSame($holdout, $review['results']['holdout']);
        Http::assertNothingSent();
    }

    public function test_fixture_selection_cannot_change_under_an_existing_request(): void
    {
        $actor = $this->actor();
        $id = (string) Str::uuid();
        $service = app(PredictionReplay::class);
        $service->register($actor, $id, false, true);
        $this->expectException(RuntimeException::class);
        $service->register($actor, $id);
    }

    public function test_legacy_completed_results_remain_readable_but_cannot_gain_a_new_phase(): void
    {
        $actor = $this->actor();
        $service = app(PredictionReplay::class);
        $id = (string) Str::uuid();
        $service->register($actor, $id);
        $manifest = $service->review($actor, $id)['manifest'];
        $manifest['version'] = 'cpi_fixture_vintage_replay_v1';
        $manifest['method_hash'] = str_repeat('0', 64);
        unset($manifest['scoring'], $manifest['calibration'], $manifest['fixture']);
        $encoded = json_encode($manifest, JSON_THROW_ON_ERROR);
        $legacyId = (string) Str::uuid();
        $hash = hash('sha256', $encoded);
        $rowId = DB::table('pm_replay_experiments')->insertGetId(['user_id' => $actor->id, 'request_id' => $legacyId,
            'fingerprint' => $hash, 'manifest' => $encoded, 'created_at' => now()]);
        $legacy = ['version' => 'cpi_fixture_vintage_replay_v1', 'phase' => 'development', 'status' => 'completed',
            'manifest_hash' => $hash, 'request_id' => $legacyId, 'synthetic' => true, 'eligible_for_paper' => false, 'execution_authorized' => false];
        $payload = json_encode($legacy, JSON_THROW_ON_ERROR);
        DB::table('pm_replay_results')->insert(['experiment_id' => $rowId, 'phase' => 'development', 'fingerprint' => hash('sha256', $payload),
            'payload' => $payload, 'created_at' => now()]);
        $this->assertSame($legacy, $service->review($actor, $legacyId)['results']['development']);
        $this->assertSame($legacy, $service->run($actor, $legacyId, 'development'));
        $this->expectException(RuntimeException::class);
        $service->run($actor, $legacyId, 'holdout');
    }

    public function test_holdout_rejects_a_development_result_bound_to_another_manifest(): void
    {
        $actor = $this->actor();
        $service = app(PredictionReplay::class);
        $first = (string) Str::uuid();
        $second = (string) Str::uuid();
        $service->register($actor, $first);
        $result = $service->run($actor, $first, 'development');
        $service->register($actor, $second);
        $encoded = json_encode($result, JSON_THROW_ON_ERROR);
        $rowId = DB::table('pm_replay_experiments')->where('user_id', $actor->id)->where('request_id', $second)->value('id');
        DB::table('pm_replay_results')->insert(['experiment_id' => $rowId, 'phase' => 'development', 'fingerprint' => hash('sha256', $encoded),
            'payload' => $encoded, 'created_at' => now()]);
        try {
            $service->run($actor, $second, 'holdout');
            $this->fail('Foreign artifact accepted');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('artifact mismatch', $error->getMessage());
        }
        $this->assertSame(0, DB::table('pm_replay_results')->where('phase', 'holdout')->count());
    }

    public function test_holdout_requires_persisted_development_and_prior_result_does_not_bypass_closed_gate(): void
    {
        $actor = $this->actor();
        $service = app(PredictionReplay::class);
        $id = (string) Str::uuid();
        $service->register($actor, $id);
        $service->run($actor, $id, 'development', true);
        try {
            $service->run($actor, $id, 'holdout');
            $this->fail('Holdout opened before development');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Persist development', $e->getMessage());
        }
        $this->assertDatabaseCount('pm_replay_results', 0);
        $service->run($actor, $id, 'development');
        config(['prediction_markets.historical_replay_enabled' => false]);
        $this->expectException(RuntimeException::class);
        $service->run($actor, $id, 'development');
    }

    public function test_owned_history_cannot_be_opened_by_another_operator_or_revoked_actor(): void
    {
        $actor = $this->actor();
        $service = app(PredictionReplay::class);
        $id = (string) Str::uuid();
        $service->register($actor, $id);
        $other = User::factory()->create();
        config(['mcp.operator_emails' => [$actor->email, $other->email]]);
        foreach (['run', 'review'] as $action) {
            try {
                $action === 'run' ? $service->run($other, $id, 'development') : $service->review($other, $id);
                $this->fail('Foreign experiment opened');
            } catch (RecordsNotFoundException) {
                $this->addToAssertionCount(1);
            }
        }
        config(['mcp.operator_emails' => []]);
        $this->expectException(AuthorizationException::class);
        $service->review($actor, $id);
    }

    public function test_cli_requires_explicit_fixture_and_phase_and_handles_dry_run_and_offline_show(): void
    {
        $actor = $this->actor();
        $args = ['--actor' => $actor->id, '--request' => (string) Str::uuid()];
        $this->artisan('prediction:replay', ['action' => 'register'] + $args)->assertFailed();
        $this->artisan('prediction:replay', ['action' => 'register', '--fixture' => true, '--dry-run' => true] + $args)->assertSuccessful();
        $this->assertDatabaseCount('pm_replay_experiments', 0);
        $this->artisan('prediction:replay', ['action' => 'register', '--fixture' => true] + $args)->assertSuccessful();
        $this->artisan('prediction:replay', ['action' => 'holdout', '--fixture' => true] + $args)->assertFailed();
        $this->artisan('prediction:replay', ['action' => 'development', '--fixture' => true] + $args)->assertSuccessful();
        $this->artisan('prediction:replay', ['action' => 'holdout', '--fixture' => true] + $args)->assertSuccessful();
        $this->artisan('prediction:replay', ['action' => 'search', '--fixture' => true] + $args)->assertFailed();
        config(['prediction_markets.enabled' => false, 'prediction_markets.historical_replay_enabled' => false]);
        $this->artisan('prediction:replay', ['action' => 'show'] + $args)->assertSuccessful();
        Http::assertNothingSent();
    }

    public function test_cli_larger_fixture_can_be_selected_only_at_registration(): void
    {
        $actor = $this->actor();
        $args = ['--actor' => $actor->id, '--request' => (string) Str::uuid(), '--fixture' => true];
        $this->artisan('prediction:replay', ['action' => 'register', '--calibration-fixture' => true] + $args)->assertSuccessful();
        $this->artisan('prediction:replay', ['action' => 'development', '--calibration-fixture' => true] + $args)->assertFailed();
        $this->artisan('prediction:replay', ['action' => 'development'] + $args)->assertSuccessful();
        $this->artisan('prediction:replay', ['action' => 'holdout'] + $args)->assertSuccessful();
        $review = app(PredictionReplay::class)->review($actor, $args['--request']);
        $this->assertSame('fitted', $review['results']['holdout']['calibration']['status']);
        Http::assertNothingSent();
    }

    public function test_unfinished_local_work_restarts_without_partial_results(): void
    {
        $actor = $this->actor();
        $service = app(PredictionReplay::class);
        $id = (string) Str::uuid();
        $service->register($actor, $id);
        // Simulate interruption immediately before the result transaction commits.
        try {
            DB::transaction(function () use ($service, $actor, $id) {
                $service->run($actor, $id, 'development');
                throw new RuntimeException('interruption');
            });
        } catch (RuntimeException) {
        }
        $this->assertDatabaseCount('pm_replay_results', 0);
        $service->run($actor, $id, 'development');
        $this->assertDatabaseCount('pm_replay_results', 1);
    }

    public function test_changed_method_requires_a_new_experiment_and_corrupted_results_cannot_be_reviewed(): void
    {
        $actor = $this->actor();
        $service = app(PredictionReplay::class);
        $id = (string) Str::uuid();
        $service->register($actor, $id);
        $manifest = $service->review($actor, $id)['manifest'];
        $manifest['method_hash'] = str_repeat('0', 64);
        $encoded = json_encode($manifest, JSON_THROW_ON_ERROR);
        $changedId = (string) Str::uuid();
        $rowId = DB::table('pm_replay_experiments')->insertGetId(['user_id' => $actor->id, 'request_id' => $changedId,
            'fingerprint' => hash('sha256', $encoded), 'manifest' => $encoded, 'created_at' => now()]);
        try {
            $service->run($actor, $changedId, 'development');
            $this->fail('Changed method replayed');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('implementation changed', $e->getMessage());
        }
        DB::table('pm_replay_results')->insert(['experiment_id' => $rowId, 'phase' => 'development',
            'fingerprint' => str_repeat('0', 64), 'payload' => '{"changed":true}', 'created_at' => now()]);
        $this->expectException(RuntimeException::class);
        $service->review($actor, $changedId);
    }

    public function test_publication_rechecks_gate_and_rolls_back_after_local_calculation(): void
    {
        $actor = $this->actor();
        $service = app(PredictionReplay::class);
        $id = (string) Str::uuid();
        $service->register($actor, $id);
        $this->app->instance(CpiVintageReplay::class, new class
        {
            public function run(array $dataset, string $phase): array
            {
                $result = (new CpiVintageReplay)->run($dataset, $phase);
                config(['prediction_markets.historical_replay_enabled' => false]);

                return $result;
            }
        });
        try {
            $service->run($actor, $id, 'development');
            $this->fail('Closed gate published');
        } catch (RuntimeException) {
            $this->assertDatabaseCount('pm_replay_results', 0);
        }
        Http::assertNothingSent();
    }
}
