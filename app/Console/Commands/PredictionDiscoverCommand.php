<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\PredictionMarkets\FixtureMarketDataProvider;
use App\Services\PredictionMarkets\KalshiCpiMarketDataProvider;
use App\Services\PredictionMarkets\MarketIngestion;
use Illuminate\Console\Command;
use Throwable;

final class PredictionDiscoverCommand extends Command
{
    protected $signature = 'prediction:discover {--fixture : Explicit synthetic fixture input} {--kalshi : Public Kalshi CPI research only} {--actor= : Authorized operator user ID} {--dry-run : Validate without any database writes}';

    protected $description = 'Read prediction research snapshots; no orders or account changes';

    public function handle(MarketIngestion $ingestion, FixtureMarketDataProvider $provider): int
    {
        if ((bool) $this->option('fixture') === (bool) $this->option('kalshi') || ! ctype_digit((string) $this->option('actor'))) {
            $this->error('Select exactly one of --fixture or --kalshi and --actor=<operator-id>.');

            return self::FAILURE;
        }
        $actor = User::find($this->option('actor'));
        if (! $actor) {
            $this->error('Authorized operator required.');

            return self::FAILURE;
        }
        try {
            $this->line(json_encode($ingestion->ingest($actor, $this->option('fixture') ? $provider : app(KalshiCpiMarketDataProvider::class), (bool) $this->option('dry-run')), JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        } catch (Throwable) {
            $this->error('Prediction discovery refused. Check operator authorization, configuration and source response.');

            return self::FAILURE;
        }
    }
}
