<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kalshi_stream_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('connection_id')->constrained('kalshi_connections');
            $t->foreignId('user_id')->constrained();
            $t->uuid('request_id')->unique();
            $t->string('fingerprint', 64);
            $t->text('inputs');
            $t->timestampTz('created_at', 6);
            $t->index(['connection_id', 'created_at']);
        });
        Schema::create('kalshi_stream_results', function (Blueprint $t) {
            $t->id();
            $t->foreignId('request_id')->unique()->constrained('kalshi_stream_requests');
            $t->string('status', 24);
            $t->string('error_code', 80)->nullable();
            $t->text('payload')->nullable();
            $t->string('fingerprint', 64)->nullable();
            $t->timestampTz('recorded_at', 6);
        });
        if (DB::getDriverName() === 'pgsql') {
            foreach (['kalshi_stream_requests', 'kalshi_stream_results'] as $table) {
                DB::statement('CREATE TRIGGER kalshi_immutable BEFORE UPDATE OR DELETE ON "mcp_trading"."'.$table.'" FOR EACH ROW EXECUTE FUNCTION "mcp_trading".pm_history_immutable()');
            }
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Forward-only Kalshi stream evidence. Disable reads; preserve history.');
    }
};
