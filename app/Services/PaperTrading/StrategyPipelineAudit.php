<?php

namespace App\Services\PaperTrading;

use App\Models\McpConnection;
use App\Models\PaperTrading\StrategyCycle;
use App\Models\PaperTrading\StrategySignal;
use App\Models\PaperTrading\WatchlistRevision;
use App\Services\Monitoring\AccountScope;
use Carbon\CarbonImmutable;

/** Read-only audit of observations actually recorded, never a reconstruction of missed opportunities. */
final class StrategyPipelineAudit
{
    public function report(McpConnection $connection, CarbonImmutable $from, CarbonImmutable $until): array
    {
        abort_unless($connection->bound_account_id && $from->lt($until) && ! $until->isFuture() && $from->gte($until->subDays(31)), 422);
        $scope = AccountScope::key($connection);
        $setting = app(StrategyWatchlists::class)->setting($connection, $until);
        $revision = $setting ? WatchlistRevision::where('setting_id', $setting->id)->where('auth_generation', $connection->auth_generation)
            ->where('recorded_at', '<=', $until)->where('retrieved_at', '<=', $until)->latest('retrieved_at')->latest('id')->first() : null;
        $lists = [];
        foreach ($revision?->payload['members'] ?? [] as $member) {
            $name = $member['list'] ?? 'legacy';
            $lists[$name] ??= ['role' => $member['role'] ?? 'nominate', 'symbols' => [], 'skipped' => 0];
            if (($member['skip_reason'] ?? null) !== null) {
                $lists[$name]['skipped']++;
            } elseif (is_string($member['symbol'] ?? null)) {
                $lists[$name]['symbols'][] = $member['symbol'];
            }
        }
        foreach ($lists as &$list) {
            $list['symbols'] = array_values(array_unique($list['symbols']));
            sort($list['symbols']);
            $list['count'] = count($list['symbols']);
        }
        unset($list);
        $report = ['contract' => 'stored_strategy_pipeline_audit_v1', 'from' => $from->toISOString(), 'until' => $until->toISOString(),
            'mode' => 'read_only', 'research_discovery_coverage' => 'unknown_external_task_reports_not_ingested',
            'watchlist' => ['revision_id' => $revision?->id, 'retrieved_at' => $revision?->retrieved_at?->toISOString(),
                'membership_changed_at' => $revision?->changed_at?->toISOString(),
                'within_30_minutes_at_cutoff' => $revision && $revision->retrieved_at->gt($until->subMinutes(30)), 'lists' => $lists],
            'live' => ['evaluations' => 0, 'symbols' => [], 'recorded_days' => [], 'outcomes' => [], 'eligibility_failures' => []],
            'limitations' => ['Evaluation counts are repeated checks, not independent trades.',
                'Eligibility reasons may overlap; do not sum them into a sequential funnel.',
                'No recorded observations means unknown activity, not zero market opportunities.',
                'Watchlist reads do not prove a research task scanned or edited anything.']];
        $cycles = StrategyCycle::where('mcp_connection_id', $connection->id)->where('scope', $scope)
            ->where('asset_class', 'equity')->where('position_source', 'live')->where('recorded_at', '<=', $until)->select('id');
        StrategySignal::where('mcp_connection_id', $connection->id)->whereIn('cycle_id', $cycles)->where('position_source', 'live')
            ->where('asset_class', 'equity')->where('recorded_at', '>=', $from)->where('recorded_at', '<=', $until)
            ->where('cutoff', '<=', $until)->orderBy('id')->chunkById(250, function ($rows) use (&$report) {
                foreach ($rows as $signal) {
                    $live = &$report['live'];
                    $live['evaluations']++;
                    $live['symbols'][$signal->symbol] = true;
                    $live['recorded_days'][$signal->recorded_at->setTimezone('America/New_York')->toDateString()] = true;
                    $key = $signal->status.':'.$signal->reason;
                    $live['outcomes'][$key] = ($live['outcomes'][$key] ?? 0) + 1;
                    $checks = $signal->payload['evidence']['report']['eligibility']['checks'] ?? [];
                    $reasons = [];
                    foreach ($checks as $check) {
                        if (($check['status'] ?? 'pass') !== 'pass') {
                            $reasons[] = $check['reason'] ?? 'unknown';
                        }
                    }
                    foreach (array_unique($reasons) as $reason) {
                        $group = &$live['eligibility_failures'][$reason];
                        $group ??= ['evaluations' => 0, 'symbols' => [], 'example_signal_id' => $signal->id,
                            'example_market_input_id' => $signal->market_input_id];
                        $group['evaluations']++;
                        $group['symbols'][$signal->symbol] = true;
                        unset($group);
                    }
                    unset($live);
                }
            });
        foreach (['symbols', 'recorded_days'] as $key) {
            $report['live'][$key] = array_keys($report['live'][$key]);
            sort($report['live'][$key]);
        }
        foreach ($report['live']['eligibility_failures'] as &$group) {
            $group['symbols'] = array_keys($group['symbols']);
            sort($group['symbols']);
        }
        unset($group);
        ksort($report['live']['outcomes']);
        ksort($report['live']['eligibility_failures']);

        return $report;
    }
}
