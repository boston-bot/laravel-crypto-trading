<?php

namespace Tests\Unit\PaperTrading;

use App\Services\PaperTrading\Experiments\ForwardPaperCoverage;
use App\Services\PaperTrading\SignalParameters;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class ForwardPaperCoverageTest extends TestCase
{
    private function closed(): array
    {
        $s = ['date' => '2026-11-27', 'opens_at' => '2026-11-27T14:30:00Z', 'closes_at' => '2026-11-27T18:00:00Z',
            'opening_equity' => '500', 'missing_marks' => 0, 'entry_data_incomplete' => false, 'gaps' => 0,
            'required_symbols' => [], 'observed_symbols' => [], 'marked_slots' => []];
        for ($at = CarbonImmutable::parse('2026-11-27T14:45:00Z'); $at->lt(CarbonImmutable::parse('2026-11-27T17:55:00Z')); $at = $at->addMinutes(5)) {
            $slot = intdiv($at->getTimestamp(), 300);
            $s['required_symbols'][$slot] = ['DEMO'];
            $s['observed_symbols'][$slot] = ['DEMO' => true];
            $s['marked_slots'][$slot] = true;
        }

        return ['session' => $s, 'closing_equity' => '501', 'closing_as_of' => '2026-11-27T17:59:10Z'];
    }

    public function test_actual_early_close_slots_are_required_and_missing_evidence_never_counts_as_a_clean_session(): void
    {
        $p = SignalParameters::current()['values'];
        $event = $this->closed();
        $this->assertTrue(ForwardPaperCoverage::session($event, $p)['adequate']);
        foreach (['opening', 'closing', 'slot', 'symbol', 'mark', 'gap', 'paused'] as $case) {
            $changed = $event;
            $slot = array_key_first($changed['session']['required_symbols']);
            match ($case) {
                'opening' => $changed['session']['opening_equity'] = null,
                'closing' => $changed['closing_equity'] = null,
                'slot' => $changed['session']['required_symbols'] = [],
                'symbol' => $changed['session']['observed_symbols'][$slot] = [],
                'mark' => $changed['session']['marked_slots'][$slot] = false,
                'gap' => $changed['session']['gaps'] = 1,
                'paused' => $changed['session']['entry_data_incomplete'] = true,
            };
            $this->assertFalse(ForwardPaperCoverage::session($changed, $p)['adequate'], $case);
        }
    }
}
