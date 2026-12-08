<?php

declare(strict_types=1);

namespace App\Services\Kalshi;

use Closure;
use SensitiveParameter;

interface KalshiStreamClient
{
    /** Fixed read subscription. Consumer returns true only once the bounded capture is complete. */
    public function capture(string $environment, #[SensitiveParameter] array $headers, array $tickers, Closure $consumer): void;
}
