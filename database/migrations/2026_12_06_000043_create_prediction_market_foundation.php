<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pm_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->string('canonical_key');
            $t->string('category');
            $t->string('correlation_group');
            $t->timestampTz('created_at', 6);
            $t->unique(['user_id', 'canonical_key']);
        });
        Schema::create('pm_markets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('event_id')->constrained('pm_events');
            $t->foreignId('user_id')->constrained();
            $t->string('provider', 64);
            $t->string('external_id');
            $t->timestampTz('created_at', 6);
            $t->unique(['user_id', 'provider', 'external_id']);
        });
        Schema::create('pm_runs', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('user_id')->constrained();
            $t->string('provider', 64);
            $t->string('status', 16);
            $t->string('reason', 64)->nullable();
            $t->unsignedInteger('market_count');
            $t->string('config_hash', 64);
            $t->timestampTz('started_at', 6);
            $t->timestampTz('finished_at', 6);
            $t->index(['user_id', 'started_at']);
        });
        Schema::create('pm_snapshots', function (Blueprint $t) {
            $t->id();
            $t->foreignId('market_id')->constrained('pm_markets');
            $t->uuid('run_id');
            $t->foreign('run_id')->references('id')->on('pm_runs');
            $t->string('source_hash', 64);
            $t->string('rules_hash', 64);
            $t->text('payload');
            $t->timestampTz('source_at', 6);
            $t->timestampTz('retrieved_at', 6);
            $t->unique(['market_id', 'source_hash']);
            $t->index(['market_id', 'retrieved_at']);
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION "mcp_trading".pm_history_immutable() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    RAISE EXCEPTION 'Prediction market history is immutable';
END;
$$;
SQL);
            foreach (['pm_events', 'pm_markets', 'pm_snapshots', 'pm_runs'] as $table) {
                DB::statement('CREATE TRIGGER pm_immutable BEFORE UPDATE OR DELETE ON "mcp_trading"."'.$table.'" FOR EACH ROW EXECUTE FUNCTION "mcp_trading".pm_history_immutable()');
            }
        }
    }

    public function down(): void
    {
        // Keep research evidence on deployment rollback; disable the feature instead.
        throw new RuntimeException('Forward-only prediction research history; disable the feature to roll back.');
    }
};
