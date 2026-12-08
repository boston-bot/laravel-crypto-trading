<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kalshi_connections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->string('environment', 16);
            $t->string('scope', 64)->unique();
            $t->string('state', 24);
            $t->text('credentials')->nullable();
            $t->text('broker_user_id')->nullable();
            $t->timestampTz('created_at', 6);
        });
        Schema::create('kalshi_sync_runs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('connection_id')->constrained('kalshi_connections');
            $t->uuid('request_id')->unique();
            $t->timestampTz('started_at', 6);
        });
        Schema::create('kalshi_sync_results', function (Blueprint $t) {
            $t->id();
            $t->foreignId('run_id')->unique()->constrained('kalshi_sync_runs');
            $t->string('status', 24);
            $t->string('error_code', 80)->nullable();
            $t->text('payload')->nullable();
            $t->string('fingerprint', 64)->nullable();
            $t->timestampTz('recorded_at', 6);
        });
        Schema::create('kalshi_fill_evidence', function (Blueprint $t) {
            $t->id();
            $t->foreignId('connection_id')->constrained('kalshi_connections');
            $t->foreignId('first_run_id')->constrained('kalshi_sync_runs');
            $t->string('identity_hash', 64);
            $t->string('fingerprint', 64);
            $t->text('payload');
            $t->unique(['connection_id', 'identity_hash']);
        });
        Schema::create('kalshi_decision_records', function (Blueprint $t) {
            $t->id();
            $t->foreignId('connection_id')->constrained('kalshi_connections');
            $t->foreignId('actor_id')->constrained('users');
            $t->uuid('request_id')->unique();
            $t->string('fingerprint', 64);
            $t->text('payload');
            $t->timestampTz('occurred_at', 6)->nullable();
            $t->timestampTz('recorded_at', 6);
        });
        if (DB::getDriverName() === 'pgsql') {
            foreach (['kalshi_sync_runs', 'kalshi_sync_results', 'kalshi_fill_evidence', 'kalshi_decision_records'] as $table) {
                DB::statement('CREATE TRIGGER kalshi_immutable BEFORE UPDATE OR DELETE ON "mcp_trading"."'.$table.'" FOR EACH ROW EXECUTE FUNCTION "mcp_trading".pm_history_immutable()');
            }
            DB::unprepared('CREATE OR REPLACE FUNCTION "mcp_trading".kalshi_binding_immutable() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN
                IF TG_OP = \'DELETE\' OR NEW.user_id <> OLD.user_id OR NEW.scope <> OLD.scope OR NEW.environment <> OLD.environment OR NEW.created_at <> OLD.created_at THEN
                    RAISE EXCEPTION \'Kalshi binding is immutable\'; END IF; RETURN NEW; END $$');
            DB::statement('CREATE TRIGGER kalshi_binding_immutable BEFORE UPDATE OR DELETE ON "mcp_trading"."kalshi_connections" FOR EACH ROW EXECUTE FUNCTION "mcp_trading".kalshi_binding_immutable()');
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Forward-only Kalshi account history. Disable reads; preserve evidence.');
    }
};
