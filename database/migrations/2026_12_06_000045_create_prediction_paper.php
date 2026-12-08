<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pm_paper_accounts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->uuid('request_id');
            $t->text('policy');
            $t->string('policy_hash', 64);
            $t->timestampTz('created_at', 6);
            $t->unique(['user_id', 'request_id']);
        });
        Schema::create('pm_paper_journals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('account_id')->constrained('pm_paper_accounts');
            $t->string('event_key', 160);
            $t->string('kind', 32);
            $t->text('payload');
            $t->timestampTz('effective_at', 6);
            $t->timestampTz('recorded_at', 6);
            $t->unique(['account_id', 'event_key']);
        });
        Schema::create('pm_paper_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('journal_id')->constrained('pm_paper_journals');
            $t->string('ledger_account', 24);
            DB::getDriverName() === 'sqlite' ? $t->string('amount', 64) : $t->decimal('amount', 38, 18);
            $t->unique(['journal_id', 'ledger_account']);
        });
        Schema::create('pm_paper_orders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('account_id')->constrained('pm_paper_accounts');
            $t->foreignId('journal_id')->constrained('pm_paper_journals');
            $t->uuid('request_id');
            $t->string('scenario', 40);
            $t->string('side', 3);
            $t->string('intent', 5);
            DB::getDriverName() === 'sqlite' ? $t->string('quantity', 64) : $t->decimal('quantity', 38, 18);
            DB::getDriverName() === 'sqlite' ? $t->string('price_limit', 64) : $t->decimal('price_limit', 38, 18);
            $t->string('fingerprint', 64);
            $t->timestampTz('decided_at', 6);
            $t->timestampTz('expires_at', 6);
            $t->unique(['account_id', 'request_id']);
        });
        Schema::create('pm_paper_books', function (Blueprint $t) {
            $t->id();
            $t->foreignId('account_id')->constrained('pm_paper_accounts');
            $t->string('sample_key', 80);
            $t->string('scenario', 40);
            $t->string('fingerprint', 64);
            $t->text('payload');
            $t->timestampTz('source_at', 6);
            $t->timestampTz('retrieved_at', 6);
            $t->unique(['account_id', 'sample_key']);
            $t->unique(['account_id', 'scenario', 'source_at']);
        });
        Schema::create('pm_paper_fills', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained('pm_paper_orders');
            $t->foreignId('book_id')->constrained('pm_paper_books');
            $t->foreignId('journal_id')->constrained('pm_paper_journals');
            $t->unsignedInteger('level');
            DB::getDriverName() === 'sqlite' ? $t->string('quantity', 64) : $t->decimal('quantity', 38, 18);
            DB::getDriverName() === 'sqlite' ? $t->string('price', 64) : $t->decimal('price', 38, 18);
            DB::getDriverName() === 'sqlite' ? $t->string('fee', 64) : $t->decimal('fee', 38, 18);
            $t->unique(['order_id', 'book_id', 'level']);
        });
        Schema::create('pm_paper_settlements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('account_id')->constrained('pm_paper_accounts');
            $t->foreignId('journal_id')->constrained('pm_paper_journals');
            $t->string('scenario', 40);
            $t->unsignedInteger('version');
            $t->string('outcome', 12);
            $t->string('fingerprint', 64);
            $t->text('payload');
            $t->unique(['account_id', 'scenario', 'version']);
        });
        if (DB::getDriverName() === 'pgsql') {
            foreach (['accounts', 'journals', 'entries', 'orders', 'books', 'fills', 'settlements'] as $table) {
                DB::statement('CREATE TRIGGER pm_immutable BEFORE UPDATE OR DELETE ON "mcp_trading"."pm_paper_'.$table.'" FOR EACH ROW EXECUTE FUNCTION "mcp_trading".pm_history_immutable()');
            }
            DB::statement("ALTER TABLE \"mcp_trading\".\"pm_paper_orders\" ADD CONSTRAINT pm_paper_order_terms CHECK (side IN ('yes','no') AND intent IN ('open','close') AND quantity > 0 AND quantity = trunc(quantity) AND price_limit > 0 AND price_limit < 1 AND expires_at > decided_at)");
            DB::statement('ALTER TABLE "mcp_trading"."pm_paper_fills" ADD CONSTRAINT pm_paper_fill_terms CHECK (quantity > 0 AND quantity = trunc(quantity) AND price > 0 AND price < 1 AND fee >= 0)');
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Forward-only prediction simulation history.');
    }
};
