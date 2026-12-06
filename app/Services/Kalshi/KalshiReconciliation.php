<?php

namespace App\Services\Kalshi;

use App\Models\Kalshi\KalshiConnection;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;
use Throwable;

/** One present-time read per connection/five-minute slot. No backfill, generic retry or broker writes. */
final class KalshiReconciliation
{
    public function tick(): array
    {
        $counts = ['complete' => 0, 'unavailable' => 0, 'skipped' => 0];
        if (config('kalshi.scheduled_reads_enabled') !== true || config('kalshi.account_reads_enabled') !== true) {
            return $counts;
        }
        $deadline = hrtime(true) + 50_000_000_000;
        $now = CarbonImmutable::now('UTC');
        $slot = intdiv($now->getTimestamp(), 300) * 300;
        $connections = KalshiConnection::where('state', 'bound')->whereIn('user_id', User::whereIn('email', config('mcp.operator_emails'))->select('id'))->orderBy('id')->get();
        foreach ($connections as $c) {
            if (hrtime(true) >= $deadline) {
                $counts['skipped']++;

                continue;
            }
            // A new slot gets a new read, but replay of this slot cannot retry a failed or interrupted request.
            $request = Uuid::uuid5(Uuid::NAMESPACE_URL, 'kalshi-read-v1:'.$c->scope.':'.$slot)->toString();
            try {
                app(KalshiMonitoring::class)->sync(User::findOrFail($c->user_id), $c->id, $request);
                $runId = DB::table('kalshi_sync_runs')->where('request_id', $request)->value('id');
                $status = DB::table('kalshi_sync_results')->where('run_id', $runId)->value('status');
                $counts[$status === 'complete' ? 'complete' : 'unavailable']++;
            } catch (Throwable) {
                $counts['unavailable']++;
            }
        }

        return $counts;
    }
}
