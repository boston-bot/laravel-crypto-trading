<?php

namespace Tests\Unit\PredictionMarkets;

use App\Services\PredictionMarkets\KalshiLocalDocument;
use App\Services\PredictionMarkets\KalshiLocalDocumentReview;
use PHPUnit\Framework\TestCase;

class KalshiLocalDocumentReviewTest extends TestCase
{
    private function documents(): array
    {
        $docs = [];
        foreach (KalshiLocalDocument::HASHES as $resource => $hash) {
            $docs[$resource] = ['sha256' => $hash, 'source_uri' => KalshiLocalDocument::SOURCES[$resource]];
        }

        return $docs;
    }

    private function study(): array
    {
        return ['created_at' => '2026-12-07T14:00:00Z', 'payload' => ['rule_content_matches_snapshot' => true,
            'contract_document_references_match' => true, 'provenance' => [
                'market' => ['payload' => ['market' => ['market_type' => 'binary', 'strike_type' => 'greater', 'floor_strike' => '0.2', 'notional_value_dollars' => '1.0000']]],
                'series' => ['payload' => ['series' => ['contract_terms_url' => KalshiLocalDocument::SOURCES['cpi_terms']]]]],
            'calculation' => ['schedule' => ['model_version' => 'kalshi_quadratic_2026_07_07_v1', 'rounding_version' => 'kalshi_fill_rounding_2026_12_06_v1',
                'fee_type' => 'quadratic_with_maker_fees', 'fee_scope' => 'series', 'multiplier' => '1.0000',
                'taker_coefficient' => '0.0700', 'maker_coefficient' => '0.01750000',
                'reviewed_source_references' => ['schedule' => KalshiLocalDocument::SOURCES['fee_schedule'], 'rounding' => 'https://docs.kalshi.com/getting_started/fee_rounding']]]]];
    }

    public function test_known_identity_and_correct_cpi_fee_model_still_leave_rulebook_alignment_unverified(): void
    {
        $result = (new KalshiLocalDocumentReview)->review($this->documents(), $this->study());
        $this->assertTrue($result['reviewed_core_bytes_present']);
        $this->assertTrue($result['contract_references_match_study']);
        $this->assertTrue($result['fee_profile_matches_conditional_model']);
        $this->assertSame('requires_confirmation', $result['settlement_review']['reference_alignment']);
        $this->assertSame('6.3(c)', $result['settlement_review']['dcm132_discretionary_payouts']);
        $this->assertContains('CONTRACT_RULEBOOK_CROSS_REFERENCES_REQUIRE_CONFIRMATION', $result['reasons']);
    }

    public function test_fee_scope_coefficients_model_sources_and_effective_date_cannot_inherit_review(): void
    {
        foreach (['fee_type' => 'quadratic', 'fee_scope' => 'event_override', 'multiplier' => '0', 'maker_coefficient' => '0',
            'taker_coefficient' => 0.07, 'model_version' => 'unknown', 'rounding_version' => 'unknown'] as $key => $value) {
            $study = $this->study();
            $study['payload']['calculation']['schedule'][$key] = $value;
            $this->assertFalse((new KalshiLocalDocumentReview)->review($this->documents(), $study)['fee_profile_matches_conditional_model']);
        }
        $study = $this->study();
        $study['created_at'] = '2026-07-06T23:59:59Z';
        $this->assertFalse((new KalshiLocalDocumentReview)->review($this->documents(), $study)['fee_profile_matches_conditional_model']);
        $docs = $this->documents();
        $docs['fee_schedule']['sha256'] = str_repeat('0', 64);
        $this->assertFalse((new KalshiLocalDocumentReview)->review($docs, $this->study())['fee_profile_matches_conditional_model']);
    }

    public function test_dco_never_substitutes_for_dcm_and_negative_strikes_are_outside_the_pinned_terms(): void
    {
        $docs = $this->documents();
        unset($docs['dcm_rulebook']);
        $study = $this->study();
        $study['payload']['provenance']['market']['payload']['market']['floor_strike'] = '-0.1';
        $result = (new KalshiLocalDocumentReview)->review($docs, $study);
        $this->assertFalse($result['reviewed_core_bytes_present']);
        $this->assertNull($result['settlement_review']);
        $this->assertFalse($result['basic_cpi_shape_matches_terms']);
    }
}
