<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pm_evidence', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->string('provider', 64);
            $t->string('source_hash', 64);
            $t->string('fingerprint', 64);
            $t->text('payload');
            $t->text('source_uri');
            $t->timestampTz('published_at', 6)->nullable();
            $t->timestampTz('available_at', 6);
            $t->timestampTz('retrieved_at', 6);
            $t->unique(['user_id', 'fingerprint']);
            $t->index(['user_id', 'provider', 'available_at']);
        });
        Schema::create('pm_forecasts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->foreignId('snapshot_id')->constrained('pm_snapshots');
            $t->foreignId('evidence_id')->nullable()->constrained('pm_evidence');
            $t->string('model_version', 64);
            $t->string('fingerprint', 64);
            $t->text('payload');
            $t->timestampTz('as_of', 6);
            $t->timestampTz('created_at', 6);
            $t->unique(['user_id', 'fingerprint']);
        });
        Schema::create('pm_evaluations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('forecast_id')->constrained('pm_forecasts');
            $t->string('side', 3);
            $t->text('payload');
            $t->timestampTz('created_at', 6);
            $t->unique(['forecast_id', 'side']);
        });
        if (DB::getDriverName() === 'pgsql') {
            foreach (['pm_evidence', 'pm_forecasts', 'pm_evaluations'] as $table) {
                DB::statement('CREATE TRIGGER pm_immutable BEFORE UPDATE OR DELETE ON "mcp_trading"."'.$table.'" FOR EACH ROW EXECUTE FUNCTION "mcp_trading".pm_history_immutable()');
            }
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Forward-only prediction research evidence.');
    }
};
