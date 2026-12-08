<?php

namespace Tests\Unit\PaperTrading;

use App\Services\Execution\MarketEntryPolicy as P;
use Tests\Support\ForwardPaperFixture as F;
use Tests\TestCase;

class MarketEntryPolicyTest extends TestCase
{
    public function test_selector_is_explicit_and_unknown_or_weak_evidence_cannot_admit_a_trade(): void
    {
        $profile = F::frame(profile: ['market' => ['filter' => 'off']])['symbols']['DEMO']['profile'];
        $s = F::policy();
        $this->assertTrue(P::assess($profile, ['status' => 'pass'], $s)['blocked']);
        $pilot = $s + ['market_entry_mode' => P::PILOT];
        $this->assertSame('0.125000000000000000', P::assess($profile, ['status' => 'pass'], $pilot)['effective_risk_per_trade_pct']);
        $this->assertFalse(P::assess($profile, ['status' => 'pass'], $pilot)['blocked']);
        foreach ([array_replace_recursive($profile, ['setup' => 'breakout']), array_replace_recursive($profile, ['indicators' => ['return' => '-0.01']]),
            array_replace_recursive($profile, ['market' => ['filter' => 'unknown']]), array_replace_recursive($profile, ['checks' => ['uptrend' => false]])] as $bad) {
            $this->assertTrue(P::assess($bad, ['status' => 'pass'], $pilot)['blocked']);
        }
        $this->assertTrue(P::assess($profile, ['status' => 'unavailable'], $pilot)['blocked']);
        $this->assertTrue(P::assess($profile, ['status' => 'pass'], ['market_entry_mode' => 'remove_every_gate'] + $s)['blocked']);
        $on = array_replace_recursive($profile, ['market' => ['filter' => 'on']]);
        $this->assertSame('0.250000000000000000', P::assess($on, ['status' => 'pass'], $pilot)['effective_risk_per_trade_pct']);
    }
}
