<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

final class FixturePaperDemo
{
    public function run(User $actor, string $request): array
    {
        $paper = app(FixturePaper::class);
        $start = CarbonImmutable::parse('2026-12-06T18:00:00Z');
        $account = $paper->create($actor, $request, $start);
        $done = DB::table('pm_paper_journals')->where('account_id', $account)->where('event_key', 'demo_done')->first();
        if ($done) {
            return ['context' => json_decode($done->payload, true), 'paper' => $paper->report($actor, $account, $start->addSeconds(31))];
        }
        // Preserve the research path and its refusal independently. Research output cannot authorize this exercise.
        app(MarketIngestion::class)->ingest($actor, app(FixtureMarketDataProvider::class));
        app(ResearchEvidence::class)->collect($actor, true);
        $snapshot = DB::table('pm_snapshots as s')->join('pm_markets as m', 'm.id', '=', 's.market_id')
            ->where('m.user_id', $actor->id)->where('m.provider', 'synthetic_fixture_v1')->orderByDesc('s.id')->value('s.id');
        $research = app(ResearchEvaluation::class)->evaluate($actor, $snapshot, CarbonImmutable::now('UTC'));
        $orderKey = (string) Uuid::uuid5(Uuid::NAMESPACE_URL, $request.':fixture-entry');
        $paper->reserve($actor, $account, $orderKey, 'synthetic_cpi_1', 'yes', 'open', '3', '0.56', $start);
        $books = json_decode(file_get_contents(resource_path('fixtures/prediction-markets/paper-demo.json')), true, 32, JSON_THROW_ON_ERROR);
        foreach ($books as $index => $book) {
            $at = CarbonImmutable::parse($book['retrieved_at']);
            $result = $paper->book($actor, $account, 'demo:'.$index, $book, $at);
            $paper->process($actor, $account, $result['book_id'], $at);
        }
        $paper->expire($actor, $account, $start->addSeconds(30));
        $paper->settle($actor, $account, 'synthetic_cpi_1', 1, 'yes', $start->addSeconds(31));
        $context = ['snapshot_id' => $snapshot, 'research_fingerprint' => $research['fingerprint'],
            'research_eligible_for_paper' => false, 'exercise_entry_source' => 'fixed_synthetic_scenario_not_research_signal',
            'mode' => 'synthetic_accounting_acceptance'];
        $paper->finishDemo($actor, $account, $context, $start->addSeconds(31));

        return ['context' => $context, 'paper' => $paper->report($actor, $account, $start->addSeconds(31))];
    }
}
