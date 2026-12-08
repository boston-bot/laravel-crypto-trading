<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Forward paper capture of the pre-registered KXBTC15M L10 rule: public reads only, append-only history. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pm_btc15m_paper_decisions', function (Blueprint $t) {
            $t->id();
            $t->string('rule_version', 40);
            $t->string('ticker', 40);
            $t->timestampTz('close_at', 6);
            // trade | no_trade | no_fill | no_quote | missed | unusable
            $t->string('status', 16);
            $t->string('reason', 48)->nullable();
            $t->timestampTz('retrieved_at', 6)->nullable();
            $t->decimal('seconds_before_close', 10, 3)->nullable();
            $t->decimal('yes_bid', 6, 4)->nullable();
            $t->decimal('yes_ask', 6, 4)->nullable();
            $t->decimal('mid', 8, 5)->nullable();
            $t->string('side', 3)->nullable();
            $t->decimal('price', 6, 4)->nullable();
            $t->decimal('top_quantity', 20, 2)->nullable();
            $t->string('fee_type', 40)->nullable();
            $t->decimal('fee_multiplier', 20, 8)->nullable();
            $t->decimal('fee_per_contract', 24, 12)->nullable();
            $t->decimal('fee_rounded_single_fill', 20, 6)->nullable();
            foreach (['10', '100'] as $size) {
                $t->decimal("fill_{$size}_quantity", 20, 2)->nullable();
                $t->decimal("fill_{$size}_avg_price", 24, 12)->nullable();
                $t->decimal("fill_{$size}_fee_per_contract", 24, 12)->nullable();
            }
            $t->string('market_raw_hash', 64)->nullable();
            $t->string('series_raw_hash', 64)->nullable();
            $t->string('book_raw_hash', 64)->nullable();
            $t->text('book_top')->nullable();
            $t->timestampTz('created_at', 6);
            $t->unique(['rule_version', 'ticker']);
            $t->index(['status', 'close_at']);
        });
        Schema::create('pm_btc15m_paper_settlements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('decision_id')->unique()->constrained('pm_btc15m_paper_decisions');
            $t->string('result', 3);
            $t->unsignedTinyInteger('win');
            $t->decimal('net_per_contract', 24, 12);
            $t->decimal('net_10_per_contract', 24, 12)->nullable();
            $t->decimal('net_100_per_contract', 24, 12)->nullable();
            $t->string('expiration_value', 40)->nullable();
            $t->string('market_raw_hash', 64);
            $t->timestampTz('retrieved_at', 6);
            $t->timestampTz('created_at', 6);
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE \"mcp_trading\".pm_btc15m_paper_decisions ADD CONSTRAINT pm_btc15m_status CHECK (status IN ('trade','no_trade','no_fill','no_quote','missed','unusable'))");
            DB::statement("ALTER TABLE \"mcp_trading\".pm_btc15m_paper_decisions ADD CONSTRAINT pm_btc15m_side CHECK (side IS NULL OR side IN ('yes','no'))");
            DB::statement("ALTER TABLE \"mcp_trading\".pm_btc15m_paper_decisions ADD CONSTRAINT pm_btc15m_trade_shape CHECK (status <> 'trade' OR (side IS NOT NULL AND price > 0 AND price < 1 AND fee_per_contract IS NOT NULL))");
            DB::statement("ALTER TABLE \"mcp_trading\".pm_btc15m_paper_settlements ADD CONSTRAINT pm_btc15m_result CHECK (result IN ('yes','no') AND win IN (0,1))");
            foreach (['pm_btc15m_paper_decisions', 'pm_btc15m_paper_settlements'] as $table) {
                DB::statement('CREATE TRIGGER pm_immutable BEFORE UPDATE OR DELETE ON "mcp_trading"."'.$table.'" FOR EACH ROW EXECUTE FUNCTION "mcp_trading".pm_history_immutable()');
            }
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Forward-only BTC 15-minute paper history.');
    }
};
