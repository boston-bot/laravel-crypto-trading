<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mcp_forward_paper_reviews', function (Blueprint $t) {
            $t->id();
            $t->foreignId('trial_id')->constrained('mcp_forward_paper_trials');
            $t->foreignId('actor_id')->constrained('users');
            $t->unsignedInteger('revision');
            $t->uuid('request_id')->unique();
            $t->text('payload');
            $t->string('fingerprint', 64);
            $t->timestampTz('reviewed_at', 6);
            $t->unique(['trial_id', 'revision']);
        });
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('CREATE TRIGGER forward_paper_review_immutable BEFORE UPDATE OR DELETE ON "mcp_trading"."mcp_forward_paper_reviews" FOR EACH ROW EXECUTE FUNCTION "mcp_trading".execution_history_immutable()');
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Forward-only research review history.');
    }
};
