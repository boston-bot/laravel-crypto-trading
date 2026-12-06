<?php

namespace App\Http\Controllers;

use App\Models\Kalshi\KalshiConnection;
use App\Services\Kalshi\KalshiMonitoring;
use Illuminate\Http\Request;

final class KalshiMonitoringController extends Controller
{
    public function __invoke(Request $request, KalshiMonitoring $monitor)
    {
        $reports = KalshiConnection::where('user_id', $request->user()->id)->orderByDesc('id')->get()
            ->map(fn ($c) => $monitor->report($request->user(), $c->id));

        return response()->view('mcp.kalshi.index', ['reports' => $reports, 'connection' => null, 'openIncidents' => 0])
            ->header('Cache-Control', 'private, no-store');
    }
}
