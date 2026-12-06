<?php

namespace App\Http\Controllers;

use App\Services\PredictionMarkets\FixturePaper;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class PredictionPaperController extends Controller
{
    public function __invoke(Request $request, int $account, FixturePaper $paper)
    {
        abort_unless(DB::table('pm_paper_accounts')->where('id', $account)->where('user_id', $request->user()->id)->exists(), 404);
        $data = $paper->report($request->user(), $account, CarbonImmutable::now('UTC'));

        return response()->view('mcp.prediction-markets.paper', ['data' => $data, 'connection' => null, 'openIncidents' => 0]);
    }
}
