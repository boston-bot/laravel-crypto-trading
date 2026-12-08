<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

use App\Support\Mcp\Decimal;
use Carbon\CarbonImmutable;

/** Descriptive comparison of already verified stored identities. Never approves a contract. */
final class KalshiLocalDocumentReview
{
    public function review(array $documents, array $study): array
    {
        $reviewed = fn ($resource) => isset($documents[$resource]) && hash_equals(KalshiLocalDocument::HASHES[$resource], $documents[$resource]['sha256']);
        $required = ['cpi_terms', 'fee_schedule', 'fee_rounding', 'dcm_rulebook'];
        $coreReviewed = array_filter($required, fn ($r) => ! $reviewed($r)) === [];
        $payload = $study['payload'];
        $market = $payload['provenance']['market']['payload']['market'];
        $series = $payload['provenance']['series']['payload']['series'];
        $referencesMatch = isset($documents['cpi_terms']) && ($series['contract_terms_url'] ?? null) === $documents['cpi_terms']['source_uri']
            && ($payload['rule_content_matches_snapshot'] ?? false) === true && ($payload['contract_document_references_match'] ?? false) === true;
        $schedule = $payload['calculation']['schedule'] ?? [];
        $feeMatch = $reviewed('fee_schedule') && $reviewed('fee_rounding')
            && ($schedule['model_version'] ?? null) === 'kalshi_quadratic_2026_07_07_v1'
            && ($schedule['rounding_version'] ?? null) === 'kalshi_fill_rounding_2026_12_06_v1'
            && ($schedule['fee_type'] ?? null) === 'quadratic_with_maker_fees' && ($schedule['fee_scope'] ?? null) === 'series'
            && $this->equals($schedule['multiplier'] ?? null, '1') && $this->equals($schedule['taker_coefficient'] ?? null, '0.07')
            && $this->equals($schedule['maker_coefficient'] ?? null, '0.0175')
            && ($schedule['reviewed_source_references']['schedule'] ?? null) === KalshiDocumentHttp::SOURCES['fee_schedule']
            && ($schedule['reviewed_source_references']['rounding'] ?? null) === 'https://docs.kalshi.com/getting_started/fee_rounding'
            && CarbonImmutable::parse($study['created_at'])->gte(CarbonImmutable::parse('2026-07-07T00:00:00Z'));
        $threshold = $market['floor_strike'] ?? null;
        $shapeMatches = ($market['market_type'] ?? null) === 'binary' && ($market['strike_type'] ?? null) === 'greater'
            && $this->equals($market['notional_value_dollars'] ?? null, '1') && is_string($threshold)
            && preg_match('/^-?\d{1,4}(?:\.\d{1,8})?$/D', $threshold)
            && Decimal::from($threshold)->compareTo(Decimal::from('0')) >= 0 && Decimal::from($threshold)->compareTo(Decimal::from('10')) <= 0;

        return ['reviewed_core_bytes_present' => $coreReviewed,
            'contract_references_match_study' => $referencesMatch, 'basic_cpi_shape_matches_terms' => (bool) $shapeMatches,
            'fee_profile_matches_conditional_model' => $feeMatch,
            'settlement_review' => $reviewed('cpi_terms') && $reviewed('dcm_rulebook') ? [
                'version' => 'cpi_dcm132_reference_review_v1', 'legacy_cpi_references' => ['6.3(b)', '6.3(d)'],
                'dcm132_discretionary_payouts' => '6.3(c)', 'dcm132_outcome_review' => ['6.3(f)', '7.1'], 'dcm132_modifications' => '7.2',
                'reference_alignment' => 'requires_confirmation', 'dco_role' => 'clearing_supplement_not_contract_terms',
            ] : null,
            'reasons' => array_values(array_filter([! $coreReviewed ? 'CORE_DOCUMENT_MISSING_OR_UNREVIEWED' : null,
                ! $referencesMatch ? 'CONTRACT_REFERENCE_OR_RULES_NOT_BOUND' : null, ! $shapeMatches ? 'CPI_SHAPE_OUTSIDE_REVIEWED_TERMS' : null,
                ! $feeMatch ? 'CONDITIONAL_FEE_MODEL_NOT_MATCHED_TO_CPI_PROFILE' : null,
                'LOCAL_FILES_DO_NOT_PROVE_OFFICIAL_ORIGIN_OR_EFFECTIVE_APPLICABILITY',
                'CONTRACT_RULEBOOK_CROSS_REFERENCES_REQUIRE_CONFIRMATION', 'CURRENT_FEE_CHANGES_AND_ACCOUNT_ENTITLEMENT_UNVERIFIED',
                'TARGET_INDEX_SUPPLEMENTAL_ONLY', 'VINTAGE_CALIBRATION_AND_QUOTE_TIME_UNVERIFIED', 'NO_RETROSPECTIVE_QUALIFICATION'])),
        ];
    }

    private function equals(mixed $value, string $expected): bool
    {
        return is_string($value) && preg_match('/^\d{1,4}(?:\.\d{1,8})?$/D', $value)
            && Decimal::from($value)->compareTo(Decimal::from($expected)) === 0;
    }
}
