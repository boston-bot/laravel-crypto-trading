<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mcp_forward_paper_trials', function (Blueprint $t) {
            $t->id();
            $t->foreignId('mcp_connection_id')->constrained();
            $t->string('scope', 64);
            $t->foreignId('actor_id')->constrained('users');
            $t->uuid('request_id')->unique();
            $t->text('definition');
            $t->string('fingerprint', 64);
            $t->timestampTz('started_at', 6);
            $t->unique(['mcp_connection_id', 'scope']);
        });
        Schema::create('mcp_forward_paper_books', function (Blueprint $t) {
            $t->id();
            $t->foreignId('trial_id')->constrained('mcp_forward_paper_trials');
            $t->string('variant', 16);
            $t->unsignedBigInteger('version');
            $t->text('state');
            $t->string('fingerprint', 64);
            $t->unique(['trial_id', 'variant']);
        });
        Schema::create('mcp_forward_paper_steps', function (Blueprint $t) {
            $t->id();
            $t->foreignId('trial_id')->constrained('mcp_forward_paper_trials');
            $t->string('event_key', 100);
            $t->text('payload');
            $t->string('fingerprint', 64);
            $t->timestampTz('cutoff', 6);
            $t->timestampTz('recorded_at', 6);
            $t->unique(['trial_id', 'event_key']);
            $t->index(['trial_id', 'cutoff']);
        });
        if (DB::connection()->getDriverName() === 'pgsql') {
            foreach (['mcp_forward_paper_trials', 'mcp_forward_paper_steps'] as $table) {
                DB::statement('CREATE TRIGGER forward_paper_immutable BEFORE UPDATE OR DELETE ON "mcp_trading"."'.$table.'" FOR EACH ROW EXECUTE FUNCTION "mcp_trading".execution_history_immutable()');
            }
            DB::statement("ALTER TABLE \"mcp_trading\".\"mcp_forward_paper_books\" ADD CONSTRAINT forward_paper_variant CHECK (variant IN ('baseline','candidate') AND version >= 1)");
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Forward-only paper trial journal.');
    }
};
