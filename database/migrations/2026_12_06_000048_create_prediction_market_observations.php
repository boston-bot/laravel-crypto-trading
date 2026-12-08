<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pm_data_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->uuid('request_id');
            $t->string('fingerprint', 64);
            $t->text('inputs');
            $t->timestampTz('created_at', 6);
            $t->unique(['user_id', 'request_id']);
        });
        Schema::create('pm_data_results', function (Blueprint $t) {
            $t->id();
            $t->foreignId('request_id')->unique()->constrained('pm_data_requests');
            $t->string('status', 16);
            $t->string('fingerprint', 64);
            $t->text('payload');
            $t->timestampTz('created_at', 6);
        });
        if (DB::getDriverName() === 'pgsql') {
            foreach (['pm_data_requests', 'pm_data_results'] as $table) {
                DB::statement('CREATE TRIGGER pm_immutable BEFORE UPDATE OR DELETE ON "mcp_trading"."'.$table.'" FOR EACH ROW EXECUTE FUNCTION "mcp_trading".pm_history_immutable()');
            }
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Forward-only prediction market observations.');
    }
};
