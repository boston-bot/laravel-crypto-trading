<?php

namespace App\Http\Controllers;

use App\Services\PredictionMarkets\MarketSnapshot;
use App\Services\PredictionMarkets\PredictionConfiguration;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class PredictionMarketController extends Controller
{
    public function __invoke(Request $request)
    {
        app(PredictionConfiguration::class)->validate();
        abort_unless(config('prediction_markets.enabled'), 404);
        $filters = $request->validate([
            'category' => ['nullable', Rule::in(config('prediction_markets.categories'))],
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ]);
        $asOf = CarbonImmutable::now('UTC');
        $markets = DB::table('pm_markets as m')->join('pm_events as e', 'e.id', '=', 'm.event_id')
            ->where('m.user_id', $request->user()->id)->where('e.user_id', $request->user()->id)
            ->when($filters['category'] ?? null, fn ($q, $category) => $q->where('e.category', $category))
            ->select('m.*', 'e.category')->orderBy('m.id')->paginate(25)->withQueryString();
        $ids = $markets->pluck('id');
        $latestIds = DB::table('pm_snapshots')->whereIn('market_id', $ids)->selectRaw('MAX(id)')->groupBy('market_id');
        $snapshots = DB::table('pm_snapshots')->whereIn('id', $latestIds)->get()->keyBy('market_id');
        $forecastIds = DB::table('pm_forecasts')->where('user_id', $request->user()->id)
            ->whereIn('snapshot_id', $snapshots->pluck('id'))->where('as_of', '<=', $asOf->format('Y-m-d H:i:s.u'))
            ->selectRaw('MAX(id)')->groupBy('snapshot_id');
        $forecasts = DB::table('pm_forecasts')->whereIn('id', $forecastIds)->get()->keyBy('snapshot_id');
        $evaluations = DB::table('pm_evaluations')->whereIn('forecast_id', $forecasts->pluck('id'))->get()->groupBy('forecast_id');
        $evidence = DB::table('pm_evidence')->where('user_id', $request->user()->id)->whereIn('id', $forecasts->pluck('evidence_id')->filter())->get()->keyBy('id');
        $rows = $markets->map(function ($market) use ($snapshots, $asOf, $forecasts, $evaluations, $evidence) {
            $record = $snapshots->get($market->id);
            if (! $record) {
                return ['market' => $market, 'record' => null, 'snapshot' => null, 'reasons' => ['DATA_UNAVAILABLE']];
            }
            $snapshot = MarketSnapshot::from(json_decode($record->payload, true, 32, JSON_THROW_ON_ERROR), CarbonImmutable::parse($record->retrieved_at));

            $forecast = $forecasts->get($record->id);

            return ['market' => $market, 'record' => $record, 'snapshot' => $snapshot,
                'forecast' => $forecast ? json_decode($forecast->payload, true, 32, JSON_THROW_ON_ERROR) : null,
                'forecast_record' => $forecast, 'evidence' => $forecast ? $evidence->get($forecast->evidence_id) : null,
                'evaluations' => $forecast ? $evaluations->get($forecast->id, collect()) : collect(),
                'reasons' => $snapshot->reasons($asOf, $market->provider)];
        });
        $run = DB::table('pm_runs')->where('user_id', $request->user()->id)->orderByDesc('started_at')->first();

        $paperAccounts = DB::table('pm_paper_accounts')->where('user_id', $request->user()->id)->orderByDesc('id')->limit(10)->get();

        // Research pages must not inherit the console's live-account activation forms.
        return response()->view('mcp.prediction-markets.index', compact('markets', 'rows', 'asOf', 'run', 'paperAccounts') + ['connection' => null, 'openIncidents' => 0]);
    }
}
