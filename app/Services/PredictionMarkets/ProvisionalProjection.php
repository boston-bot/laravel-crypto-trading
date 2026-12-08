<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

use App\Support\Mcp\Decimal;
use Carbon\CarbonImmutable;
use RuntimeException;

/** Existing baseline/fee math under frozen research assumptions; no execution or qualification authority. */
final class ProvisionalProjection
{
    public const VERSION = 'cpi_provisional_forward_projection_v1';

    public static function policy(array $config): array
    {
        $schedule = ['model_version' => $config['version'], 'rounding_version' => $config['rounding_version'],
            'taker_coefficient' => $config['taker_coefficient'],
            'maker_coefficient' => (string) Decimal::from($config['taker_coefficient'])->multipliedBy(Decimal::from($config['maker_factors']['quadratic_with_maker_fees'])),
            'multiplier' => '1', 'schedule_source' => $config['schedule_source'], 'rounding_source' => $config['rounding_source']];
        (new KalshiFillFees)->evaluate($schedule, [['id' => 'validation_only', 'action' => 'buy', 'liquidity' => 'taker', 'price' => '0.50', 'quantity' => '1']], '0.0001');

        return ['version' => self::VERSION, 'provider' => 'kalshi_public_cpi_v1', 'series' => 'KXCPI',
            'mode' => 'provisional_prospective_research', 'model_version' => CpiBaseline::VERSION,
            'fee_schedule_assumption' => $schedule, 'balance_precision_assumption' => '0.0001',
            'evidence_receipt_max_age_seconds' => 300, 'quote_receipt_max_age_seconds' => 60,
            'rule_basis' => 'stored_public_market_rules_unverified_governing_applicability',
            'evidence_basis' => 'current_vintage_at_actual_retrieval_not_initial_release',
            'quote_basis' => 'receipt_time_indicative_only_source_clock_unknown',
            'settlement_basis' => 'unresolved_do_not_invent_outcomes',
            'cost_basis' => 'hypothetical_one_contract_taker_buy_not_account_fee_entitlement',
            'qualification_required_for_capture' => false, 'retroactive_overwrite_allowed' => false,
            'eligible_for_paper' => false, 'execution_authorized' => false];
    }

    public function project(MarketSnapshot $snapshot, ?array $evidence, array $policy, CarbonImmutable $asOf,
        CarbonImmutable $quoteRetrievedAt, ?CarbonImmutable $evidenceRetrievedAt): array
    {
        if (($policy['version'] ?? null) !== self::VERSION) {
            throw new RuntimeException('Unsupported provisional projection policy.');
        }
        $quoteAge = $quoteRetrievedAt->diffInSeconds($asOf, false);
        $evidenceAge = $evidenceRetrievedAt?->diffInSeconds($asOf, false);
        if ($quoteAge < 0 || ($evidenceAge !== null && $evidenceAge < 0)) {
            throw new RuntimeException('Future provisional input.');
        }
        $forecast = $evidence !== null && $evidenceAge !== null && $evidenceAge <= $policy['evidence_receipt_max_age_seconds']
            ? (new CpiBaseline)->forecast($snapshot->payload['rules'], $evidence, $asOf)
            : ['model_version' => CpiBaseline::VERSION, 'status' => 'abstain', 'p_yes' => null,
                'reasons' => [$evidence === null ? 'EVIDENCE_UNAVAILABLE' : 'EVIDENCE_RECEIPT_STALE']];
        if ($snapshot->closeAt->lessThanOrEqualTo($asOf) || $snapshot->payload['normalized_status'] !== 'open') {
            $forecast = ['model_version' => CpiBaseline::VERSION, 'status' => 'abstain', 'p_yes' => null,
                'reasons' => ['MARKET_CLOSED_OR_UNAVAILABLE']];
        }
        $costs = [];
        foreach (['yes', 'no'] as $side) {
            $ask = $snapshot->payload['quote'][$side.'_ask'] ?? null;
            $row = ['label' => 'hypothetical_one_contract_taker_buy_not_fill_or_signal', 'observed_ask' => $ask,
                'assumed_net_fee' => null, 'conditional_economics' => null, 'reason' => 'QUOTE_RECEIPT_STALE_OR_PRICE_UNAVAILABLE'];
            if ($quoteAge <= $policy['quote_receipt_max_age_seconds'] && $snapshot->payload['normalized_status'] === 'open'
                && $snapshot->closeAt->greaterThan($asOf) && $ask !== null
                && Decimal::from($ask)->compareTo(Decimal::from('0')) > 0 && Decimal::from($ask)->compareTo(Decimal::from('1')) < 0) {
                $fee = (new KalshiFillFees)->evaluate($policy['fee_schedule_assumption'], [
                    ['id' => 'indicative_unit', 'action' => 'buy', 'liquidity' => 'taker', 'price' => $ask, 'quantity' => '1'],
                ], $policy['balance_precision_assumption']);
                $row['assumed_net_fee'] = $fee['total_net_fee'];
                $row['conditional_economics'] = $forecast['p_yes'] === null ? null
                    : (new BinaryEconomics)->evaluate($side, $forecast['p_yes'], $ask, $fee['total_net_fee']);
                $row['reason'] = 'UNVERIFIED_ASSUMPTIONS_NOT_AN_ENTRY_DECISION';
            }
            $costs[$side] = $row;
        }

        return ['version' => self::VERSION, 'as_of' => $asOf->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'status' => $forecast['p_yes'] === null ? 'recorded_abstention' : 'recorded_provisional_forecast',
            'forecast' => $forecast, 'indicative_unit_costs' => $costs, 'assumptions' => $policy,
            'quality_reasons' => array_values(array_unique(array_merge($forecast['reasons'], [
                'CURRENT_VINTAGE_NOT_INITIAL_RELEASE', 'GOVERNING_TERMS_UNRESOLVED', 'FEES_ASSUMED_NOT_ENTITLEMENT',
                'QUOTE_SOURCE_CLOCK_UNVERIFIED', 'NO_FILL_OR_SETTLEMENT_PROOF', 'OWNER_ELECTED_PROVISIONAL_RESEARCH',
            ]))), 'qualification_verified' => false, 'pnl' => null, 'order_intent' => null,
            'eligible_for_paper' => false, 'execution_authorized' => false];
    }
}
