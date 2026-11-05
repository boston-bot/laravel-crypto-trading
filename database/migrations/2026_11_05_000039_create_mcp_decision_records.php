<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mcp_decision_records', function (Blueprint $t) {
            $t->id();
            $t->foreignId('mcp_connection_id')->constrained();
            $t->string('scope', 64);
            $t->foreignId('actor_id')->constrained('users');
            $t->uuid('request_id')->unique();
            $t->string('fingerprint', 64);
            $t->string('symbol', 16);
            $t->string('kind', 32);
            $t->foreignId('entry_intent_id')->nullable()->constrained('mcp_execution_intents');
            $t->foreignId('signal_id')->nullable()->constrained('mcp_strategy_signals');
            $t->text('payload');
            $t->timestampTz('occurred_at', 6)->nullable();
            $t->timestampTz('recorded_at', 6);
            $t->index(['scope', 'symbol', 'id']);
        });
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('CREATE TRIGGER decision_record_immutable BEFORE UPDATE OR DELETE ON "mcp_trading"."mcp_decision_records" FOR EACH ROW EXECUTE FUNCTION "mcp_trading".execution_history_immutable()');
            DB::statement("ALTER TABLE \"mcp_trading\".\"mcp_decision_records\" ADD CONSTRAINT decision_record_kind CHECK (kind IN ('owner_note', 'selling_suspended', 'selling_resumed', 'submission_blocked', 'retrospective') AND (kind NOT IN ('selling_suspended', 'selling_resumed') OR entry_intent_id IS NOT NULL))");
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Forward-only decision history.');
    }
};
