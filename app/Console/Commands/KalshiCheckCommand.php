<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Kalshi\KalshiAccountRead;
use App\Services\Kalshi\KalshiPrivateFile;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Gate;
use RuntimeException;
use Throwable;

final class KalshiCheckCommand extends Command
{
    protected $signature = 'kalshi:check-connection {--actor=} {--environment=} {--key-id-file=} {--private-key-file=}';

    protected $description = 'Explicit read-only primary Kalshi balance preflight; never saves credentials or enables trading';

    public function handle(KalshiAccountRead $read): int
    {
        try {
            if (! ctype_digit((string) $this->option('actor'))) {
                throw new RuntimeException('Authorized actor required.');
            }
            $actor = User::findOrFail($this->option('actor'));
            Gate::forUser($actor)->authorize('operate-finances');
            if (config('kalshi.account_reads_enabled') !== true) {
                throw new RuntimeException('Account reads are disabled.');
            }
            if (! in_array($this->option('environment'), ['demo', 'production'], true)) {
                throw new RuntimeException('Explicit environment required.');
            }
            $id = trim(app(KalshiPrivateFile::class)->read($this->option('key-id-file')));
            $pem = app(KalshiPrivateFile::class)->read($this->option('private-key-file'));
            $result = $read->balance($this->option('environment'), $id, $pem);
            $this->line(json_encode($result, JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        } catch (Throwable) {
            // Do not log input, PEM, key IDs, response bodies or chained transport exceptions.
            $this->error('Kalshi preflight refused. Verify operator, explicit environment, account-read flag and owner-only regular credential files. No trading was enabled.');

            return self::FAILURE;
        }
    }
}
