<?php

namespace Tests\Unit\PredictionMarkets;

use App\Services\PredictionMarkets\KalshiFillFees;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class KalshiFillFeesTest extends TestCase
{
    private function schedule(): array
    {
        return ['model_version' => 'synthetic_fee_schedule_v1', 'rounding_version' => 'kalshi_fill_rounding_2026_12_06_v1',
            'taker_coefficient' => '0.07', 'maker_coefficient' => '0', 'multiplier' => '1'];
    }

    private function fill(string $id = 'one', string $action = 'buy', string $liquidity = 'taker', string $price = '0.50', string $quantity = '1.00'): array
    {
        return compact('id', 'action', 'liquidity', 'price', 'quantity');
    }

    public function test_documented_rounding_example_uses_negative_floor_and_microdollar_ceiling(): void
    {
        $schedule = $this->schedule();
        // Synthetic rate chosen to reproduce the documentation's supplied model fee .00363825.
        $schedule['taker_coefficient'] = '0.147';
        $row = (new KalshiFillFees)->evaluate($schedule, [$this->fill(price: '0.55', quantity: '0.10')], '0.01')['fills'][0];
        $this->assertSame('0.003639', $row['trade_fee']);
        $this->assertSame('0.001361', $row['rounding_fee']);
        $this->assertSame('0.005000', $row['net_fee']);
        $this->assertSame('-0.060000', $row['balance_change']);
        $this->assertSame('0.001361', $row['rounding_carry']);
    }

    public function test_four_partial_fills_rebate_accumulated_rounding_and_reproduce_single_fill_cost(): void
    {
        $math = new KalshiFillFees;
        $fills = array_map(fn ($i) => $this->fill(id: 'fill_'.$i), range(1, 4));
        $partial = $math->evaluate($this->schedule(), $fills, '0.01');
        $single = $math->evaluate($this->schedule(), [$this->fill(quantity: '4.00')], '0.01');
        $this->assertSame('0.070000', $partial['total_net_fee']);
        $this->assertSame('-2.070000', $partial['total_balance_change']);
        $this->assertSame('0.010000', $partial['fills'][3]['rebate']);
        $this->assertSame('0.000000', $partial['rounding_carry']);
        $this->assertSame($single['total_net_fee'], $partial['total_net_fee']);
        $this->assertSame($single['total_balance_change'], $partial['total_balance_change']);
        $this->assertSame($partial, $math->evaluate($this->schedule(), $fills, '0.01')); // Restart/replay has no hidden state.
    }

    public function test_direct_precision_is_explicit_and_sell_cash_flow_stays_on_its_grid(): void
    {
        $math = new KalshiFillFees;
        $buy = $math->evaluate($this->schedule(), [$this->fill(price: '0.25')], '0.0001');
        $sell = $math->evaluate($this->schedule(), [$this->fill(action: 'sell', price: '0.25')], '0.0001');
        $this->assertSame('0.013200', $buy['total_net_fee']);
        $this->assertSame('-0.263200', $buy['total_balance_change']);
        $this->assertSame('0.013200', $sell['total_net_fee']);
        $this->assertSame('0.236800', $sell['total_balance_change']);
    }

    public function test_mixed_liquidity_keeps_order_carry_and_never_rebates_more_than_current_fee(): void
    {
        $math = new KalshiFillFees;
        $fills = [$this->fill(id: 'a'), $this->fill(id: 'b', liquidity: 'maker', price: '0.53', quantity: '0.01'),
            $this->fill(id: 'c'), $this->fill(id: 'd')];
        $result = $math->evaluate($this->schedule(), $fills, '0.01');
        $this->assertSame('0.000000', $result['fills'][1]['trade_fee']);
        $this->assertSame('0.004700', $result['fills'][1]['rounding_fee']);
        $this->assertSame('0.007200', $result['fills'][1]['rounding_carry']);
        $this->assertSame('0.010000', $result['fills'][3]['rebate']);
        $this->assertSame('0.002200', $result['rounding_carry']);
        $free = $math->evaluate($this->schedule(), [$this->fill(id: 'x', liquidity: 'maker', quantity: '0.01'),
            $this->fill(id: 'y', liquidity: 'maker', quantity: '0.01')], '0.01');
        $this->assertSame('0.010000', $free['rounding_carry']);
        $this->assertSame('0.000000', $free['fills'][1]['rebate']);
        $this->assertSame('0.005000', $free['fills'][1]['net_fee']);
    }

    public function test_nonzero_maker_fee_and_zero_multiplier_are_explicit_assumptions(): void
    {
        $schedule = $this->schedule();
        $schedule['maker_coefficient'] = '0.0175';
        $result = (new KalshiFillFees)->evaluate($schedule, [$this->fill(liquidity: 'maker', quantity: '100')], '0.0001');
        $this->assertSame('0.437500', $result['total_net_fee']);
        $schedule['multiplier'] = '0';
        $this->assertSame('0.000000', (new KalshiFillFees)->evaluate($schedule, [$this->fill()], '0.0001')['total_net_fee']);
    }

    #[DataProvider('badFillValues')]
    public function test_invalid_fill_values_are_refused(string $key, mixed $value): void
    {
        $fill = $this->fill();
        $fill[$key] = $value;
        $this->expectException(\RuntimeException::class);
        (new KalshiFillFees)->evaluate($this->schedule(), [$fill], '0.0001');
    }

    public static function badFillValues(): array
    {
        return [['price', 0.5], ['quantity', 1], ['price', '0'], ['price', '1'], ['price', '0.00001'],
            ['quantity', '0'], ['quantity', '-1'], ['quantity', '1.001'], ['quantity', '1e2'],
            ['liquidity', 'unknown'], ['action', 'settle'], ['id', 'hostile\ntext']];
    }

    public function test_duplicate_ids_mixed_directions_unknown_precision_or_missing_version_are_refused(): void
    {
        foreach ([[$this->schedule(), [$this->fill(), $this->fill()], '0.01'],
            [$this->schedule(), [$this->fill(), $this->fill(id: 'two', action: 'sell')], '0.01'],
            [$this->schedule(), [$this->fill()], 'unknown'], [$this->schedule(), [], '0.01'],
            [array_replace($this->schedule(), ['model_version' => null]), [$this->fill()], '0.01'],
            [array_replace($this->schedule(), ['rounding_version' => 'unknown_v1']), [$this->fill()], '0.01'],
            [array_replace($this->schedule(), ['maker_coefficient' => null]), [$this->fill()], '0.01']] as $args) {
            try {
                (new KalshiFillFees)->evaluate(...$args);
                $this->fail('Invalid order or schedule accepted');
            } catch (\RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
