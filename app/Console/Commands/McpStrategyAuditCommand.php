<?php

namespace App\Console\Commands;

use App\Models\McpConnection;
use App\Models\User;
use App\Services\PaperTrading\StrategyPipelineAudit;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

class McpStrategyAuditCommand extends Command
{
    protected $signature = 'mcp:strategy-audit {--account= : Operator-owned connection ID} {--from= : ISO 8601 with timezone; default today in New York} {--until= : ISO 8601 with timezone; default now}';

    protected $description = 'Read stored equity watchlist and live evaluation blockers; no collection, orders, settings or reconstructed signals';

    public function handle(StrategyPipelineAudit $audit): int
    {
        $connection = McpConnection::whereKey($this->option('account'))->whereNotNull('bound_account_id')
            ->whereIn('user_id', User::whereIn('email', config('mcp.operator_emails'))->select('id'))->first();
        if (! $connection) {
            $this->error('Select an operator-owned bound account.');

            return self::FAILURE;
        }
        try {
            foreach (['from', 'until'] as $name) {
                $value = $this->option($name);
                if ($value !== null && ! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/D', $value)) {
                    throw new \InvalidArgumentException;
                }
            }
            $until = $this->option('until') ? CarbonImmutable::parse($this->option('until'))->utc() : CarbonImmutable::now();
            $from = $this->option('from') ? CarbonImmutable::parse($this->option('from'))->utc() : $until->setTimezone('America/New_York')->startOfDay()->utc();
            $report = $audit->report($connection, $from, $until);
        } catch (\InvalidArgumentException|HttpException) {
            $this->error('Use a past ordered window of at most 31 days and explicit ISO timestamps with timezone.');

            return self::FAILURE;
        } catch (Throwable $error) {
            report($error);
            $this->error('Stored audit unavailable. No collection or execution was requested.');

            return self::FAILURE;
        }
        $this->line(json_encode($report, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));

        return self::SUCCESS;
    }
}
