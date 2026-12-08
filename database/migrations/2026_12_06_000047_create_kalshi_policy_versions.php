<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kalshi_policy_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('connection_id')->constrained('kalshi_connections');
            $t->foreignId('actor_id')->constrained('users');
            $t->foreignId('decision_id')->constrained('kalshi_decision_records');
            $t->foreignId('observation_run_id')->constrained('kalshi_sync_runs');
            $t->unsignedInteger('version');
            $t->uuid('request_id')->unique();
            $t->string('fingerprint', 64);
            $t->text('payload');
            $t->timestampTz('recorded_at', 6);
            $t->unique(['connection_id', 'version']);
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE TRIGGER kalshi_immutable BEFORE UPDATE OR DELETE ON "mcp_trading"."kalshi_policy_versions" FOR EACH ROW EXECUTE FUNCTION "mcp_trading".pm_history_immutable()');
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Forward-only owner policy evidence; preserve history.');
    }
};
