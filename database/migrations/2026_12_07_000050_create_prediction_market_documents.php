<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pm_documents', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->string('resource', 32);
            $t->string('source_uri', 255);
            $t->string('sha256', 64);
            $t->unsignedInteger('byte_count');
            $t->text('body_base64');
            $t->timestampTz('first_retrieved_at', 6);
            $t->unique(['user_id', 'resource', 'sha256']);
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE TRIGGER pm_immutable BEFORE UPDATE OR DELETE ON "mcp_trading"."pm_documents" FOR EACH ROW EXECUTE FUNCTION "mcp_trading".pm_history_immutable()');
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Forward-only document archive. Disable reads; preserve history.');
    }
};
