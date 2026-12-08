<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

use Carbon\CarbonImmutable;
use RuntimeException;

/** Fixed resource identities; supplied bytes never select a destination or change policy. */
final class KalshiLocalDocument
{
    public const VERSION = 'kalshi_local_document_profiles_2026_12_07_v1';

    public const SOURCES = [
        ...KalshiDocumentHttp::SOURCES,
        'dcm_rulebook' => 'https://kalshi.com/regulatory/rulebook',
        'dco_rulebook' => 'https://kalshi.com/regulatory',
        'rulebook_targets' => 'owner-supplied:rulebook_targets.csv',
        'election_targets' => 'owner-supplied:rulebook_targets_elections.csv',
    ];

    public const HASHES = [
        'cpi_terms' => '2cdb3a94c1419e18d0652c47133dd82284a2c153366a7603c03ac0370daf57e6',
        'fee_rounding' => 'de3dc0453cfe2ff17b4694211464fa98b7d1f00ec64e4f1797c3ee05f0ea87ce',
        'fee_schedule' => 'c326a69f596a11e8f8be2620402d39a8d4823920c21cc97c93a114d862699601',
        'dcm_rulebook' => '707a90e23a59821cf53af76e80cab4d5a02408ab6db26599a16e36b13e603259',
        'dco_rulebook' => '0ef70e33d51fb82bed795918afda8832885877c32d90f01f2f4f0c069f58b461',
        'rulebook_targets' => '85f644e84a2ae6af896d7213f21fd324ce83c94f2829b6ef9ebade05b17b0bf6',
        'election_targets' => 'c9bb3625f9845120827e2e751de79944aed19da1439cb2245b9a20c80f3f6f94',
    ];

    public function read(string $resource, string $path): array
    {
        if (! isset(self::SOURCES[$resource]) || strlen($path) > 4096 || ! str_starts_with($path, '/') || str_contains($path, "\0")) {
            throw new RuntimeException('Explicit local document required.');
        }
        $stat = @lstat($path);
        if (! $stat || ($stat['mode'] & 0170000) !== 0100000 || $stat['size'] < 1 || $stat['size'] > 8 * 1024 * 1024) {
            throw new RuntimeException('Bounded regular file required.');
        }
        $stream = @fopen($path, 'rb');
        if ($stream === false) {
            throw new RuntimeException('Local document unavailable.');
        }
        try {
            $opened = fstat($stream);
            if (! $opened || $opened['ino'] !== $stat['ino'] || $opened['dev'] !== $stat['dev'] || ($opened['mode'] & 0170000) !== 0100000) {
                throw new RuntimeException('Local file changed.');
            }
            $body = stream_get_contents($stream, 8 * 1024 * 1024 + 1);
        } finally {
            fclose($stream);
        }
        if (! is_string($body) || $body === '' || strlen($body) > 8 * 1024 * 1024 || strlen($body) !== $stat['size']) {
            throw new RuntimeException('Local document size changed.');
        }
        if (in_array($resource, ['rulebook_targets', 'election_targets'], true)) {
            $this->targets($body);
        } elseif ($resource === 'fee_rounding') {
            if (! mb_check_encoding($body, 'UTF-8')) {
                throw new RuntimeException('UTF-8 document required.');
            }
        } elseif (! str_starts_with($body, '%PDF-') || ! str_contains(substr($body, -2048), '%%EOF')) {
            throw new RuntimeException('PDF bytes required; HTML challenge pages are refused.');
        }

        return ['resource' => $resource, 'source_uri' => self::SOURCES[$resource], 'sha256' => hash('sha256', $body),
            'bytes' => strlen($body), 'body_base64' => base64_encode($body),
            'acquisition' => 'operator_local_file', 'source_authenticity_verified' => false,
            'imported_at' => CarbonImmutable::now('UTC')->format('Y-m-d\TH:i:s.u\Z'),
            'reviewed_byte_profile' => hash_equals(self::HASHES[$resource], hash('sha256', $body))];
    }

    /** Export rows have a two-cell header and variable target-cell counts. Never evaluate cells. */
    public function targets(string $body, ?string $ticker = null): array
    {
        if (! mb_check_encoding($body, 'UTF-8') || str_contains($body, "\0")) {
            throw new RuntimeException('UTF-8 target index required.');
        }
        $stream = fopen('php://memory', 'r+');
        try {
            fwrite($stream, $body);
            rewind($stream);
            if (fgetcsv($stream, 32768, ',', '"', '') !== ['Market Ticker', 'Rulebook Targets']) {
                throw new RuntimeException('Unreviewed target header.');
            }
            $matches = [];
            $count = 0;
            while (($row = fgetcsv($stream, 32768, ',', '"', '')) !== false) {
                if ($row === [null]) {
                    continue;
                }
                if (++$count > 25000 || count($row) > 16
                    || ! is_string($row[0]) || strlen($row[0]) > 200 || ! preg_match('~^[A-Z0-9][A-Z0-9._()/-]*$~D', $row[0])
                    || array_filter($row, fn ($cell) => ! is_string($cell) || strlen($cell) > 1024)) {
                    throw new RuntimeException('Target index bounds exceeded.');
                }
                if ($ticker !== null && $row[0] === $ticker) {
                    $matches[] = array_slice($row, 1);
                    if (count($matches) > 100) {
                        throw new RuntimeException('Ambiguous target index.');
                    }
                }
            }

            return ['row_count' => $count, 'exact_ticker_rows' => $matches];
        } finally {
            fclose($stream);
        }
    }
}
