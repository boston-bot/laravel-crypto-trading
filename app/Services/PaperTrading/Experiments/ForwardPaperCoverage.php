<?php

namespace App\Services\PaperTrading\Experiments;

use Carbon\CarbonImmutable;

final class ForwardPaperCoverage
{
    public static function session(array $event, array $p): array
    {
        $s = $event['session'];
        $from = CarbonImmutable::parse($s['opens_at'])->addMinutes($p['entry_delay_minutes'])->getTimestamp();
        $until = CarbonImmutable::parse($s['closes_at'])->subMinutes(5)->getTimestamp();
        $missing = [];
        for ($slot = intdiv($from + 299, 300); $slot * 300 < $until; $slot++) {
            $required = $s['required_symbols'][$slot] ?? null;
            $observed = array_keys($s['observed_symbols'][$slot] ?? []);
            if ($required === null || array_diff($required, $observed) !== [] || ! ($s['marked_slots'][$slot] ?? false)) {
                $missing[] = $slot;
            }
        }

        return ['opening_known' => $s['opening_equity'] !== null, 'closing_known' => $event['closing_equity'] !== null,
            'closing_as_of' => $event['closing_as_of'] ?? null, 'missing_entry_slots' => $missing, 'missing_mark_observations' => $s['missing_marks'],
            'adequate' => $s['opening_equity'] !== null && $event['closing_equity'] !== null && $missing === [] && ! $s['entry_data_incomplete'] && $s['gaps'] === 0];
    }
}
