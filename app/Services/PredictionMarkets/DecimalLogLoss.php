<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

use App\Support\Mcp\Decimal;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/** Numerical evaluation only: natural-log loss, never a change to a forecast or order input. */
final class DecimalLogLoss
{
    public const VERSION = 'decimal_natural_log_loss_v1';

    public const EPSILON = '0.000000000001';

    private const SCALE = 48;

    private array $cache = [];

    public function loss(mixed $probability, mixed $outcome): array
    {
        $p = self::probability($probability);
        if (! in_array($outcome, ['0', '1'], true)) {
            throw new InvalidArgumentException('Quoted binary outcome required.');
        }
        $epsilon = BigDecimal::of(self::EPSILON);
        $ceiling = BigDecimal::one()->minus($epsilon);
        $clipped = false;
        if ($p->isLessThan($epsilon)) {
            $p = $epsilon;
            $clipped = true;
        } elseif ($p->isGreaterThan($ceiling)) {
            $p = $ceiling;
            $clipped = true;
        }
        $winningProbability = $outcome === '1' ? $p : BigDecimal::one()->minus($p);
        $key = (string) $winningProbability->strippedOfTrailingZeros();
        $loss = $this->cache[$key] ??= (string) $this->negativeLog($winningProbability)->toScale(36, RoundingMode::HALF_EVEN);

        return ['value' => $loss, 'clipped' => $clipped];
    }

    public static function probability(mixed $value): BigDecimal
    {
        if (! is_string($value) || strlen($value) > 64) {
            throw new InvalidArgumentException('Quoted probability required.');
        }
        Decimal::from($value);
        $p = BigDecimal::of($value);
        if ($p->isLessThan(0) || $p->isGreaterThan(1)) {
            throw new InvalidArgumentException('Probability outside unit interval.');
        }

        return $p;
    }

    private function negativeLog(BigDecimal $x): BigDecimal
    {
        // Bring x into [1/2,1]. Clipping bounds range reduction to at most forty doublings.
        $doublings = 0;
        while ($x->isLessThan('0.5')) {
            $x = $x->multipliedBy(2);
            $doublings++;
        }
        $z = BigDecimal::one()->minus($x)->dividedBy(BigDecimal::one()->plus($x), self::SCALE, RoundingMode::HALF_EVEN);
        $ln2 = $this->atanhTwice(BigDecimal::one()->dividedBy(3, self::SCALE, RoundingMode::HALF_EVEN));

        return $this->atanhTwice($z)->plus($ln2->multipliedBy($doublings));
    }

    /** 2 atanh(z) = 2 sum z^(2k+1)/(2k+1); |z| <= 1/3, 64 terms, 48-place arithmetic. */
    private function atanhTwice(BigDecimal $z): BigDecimal
    {
        $term = $z;
        $square = $z->multipliedBy($z)->toScale(self::SCALE, RoundingMode::HALF_EVEN);
        $sum = BigDecimal::zero();
        for ($k = 0; $k < 64; $k++) {
            $sum = $sum->plus($term->dividedBy(2 * $k + 1, self::SCALE, RoundingMode::HALF_EVEN));
            $term = $term->multipliedBy($square)->toScale(self::SCALE, RoundingMode::HALF_EVEN);
        }

        return $sum->multipliedBy(2);
    }
}
