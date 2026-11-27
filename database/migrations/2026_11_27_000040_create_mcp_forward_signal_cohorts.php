<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mcp_forward_signal_cohorts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('mcp_connection_id')->constrained();
            $t->string('scope', 64);
            $t->foreignId('actor_id')->constrained('users');
            $t->uuid('request_id')->unique();
            $t->string('definition_hash', 64);
            $t->text('definition');
            $t->timestampTz('started_at', 6);
            $t->index(['mcp_connection_id', 'scope', 'id']);
        });
        Schema::create('mcp_forward_signal_observations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cohort_id')->constrained('mcp_forward_signal_cohorts');
            $t->foreignId('signal_id')->constrained('mcp_strategy_signals');
            $t->string('fingerprint', 64);
            $t->text('payload');
            $t->timestampTz('cutoff', 6);
            $t->timestampTz('recorded_at', 6);
            $t->unique(['cohort_id', 'signal_id']);
            $t->index(['cohort_id', 'cutoff']);
        });
        if (DB::connection()->getDriverName() === 'pgsql') {
            foreach (['mcp_forward_signal_cohorts', 'mcp_forward_signal_observations'] as $table) {
                DB::statement('CREATE TRIGGER forward_signal_immutable BEFORE UPDATE OR DELETE ON "mcp_trading"."'.$table.'" FOR EACH ROW EXECUTE FUNCTION "mcp_trading".execution_history_immutable()');
            }
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Forward-only research evidence.');
    }
};
