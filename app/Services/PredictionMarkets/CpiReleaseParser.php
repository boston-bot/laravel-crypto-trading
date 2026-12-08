<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

use Carbon\CarbonImmutable;
use DOMDocument;
use DOMXPath;
use RuntimeException;

/** Strict headline candidate extraction, never proof of historical delivery or unchanged original bytes. */
final class CpiReleaseParser
{
    public const VERSION = 'bls_archived_cpi_headline_candidate_v1';

    private const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

    public function parse(string $body, string $releaseDate, CarbonImmutable $retrievedAt): array
    {
        CpiReleaseHttp::date($releaseDate);
        if ($body === '' || strlen($body) > CpiReleaseHttp::MAX_BYTES || ! mb_check_encoding($body, 'UTF-8')
            || str_contains($body, "\0") || preg_match('/<!ENTITY/i', $body) || ! preg_match('/<\/html>\s*$/i', $body)
            || substr_count(strtolower($body), '</pre>') !== 1) {
            throw new RuntimeException('CPI_RELEASE_PARSE_REJECTED');
        }
        $dom = new DOMDocument;
        $prior = libxml_use_internal_errors(true);
        try {
            $loaded = $dom->loadHTML($body, LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prior);
        }
        $blocks = (new DOMXPath($dom))->query('//pre');
        if (! $loaded || $blocks->length !== 1 || preg_match('/\b(?:corrected|correction|reissued|reissue)\b/i', $dom->textContent)) {
            throw new RuntimeException('CPI_RELEASE_PARSE_REJECTED');
        }
        $text = trim(preg_replace('/\s+/u', ' ', str_replace("\xc2\xa0", ' ', $blocks->item(0)->textContent)));
        $monthPattern = implode('|', self::MONTHS);
        if (! preg_match('/\ATransmission of material in this release is embargoed until 8:30 a\.m\. \(ET\) '
            .'(Monday|Tuesday|Wednesday|Thursday|Friday), ('.$monthPattern.') (\d{1,2}), (20\d{2}) USDL-(\d{2})-(\d{4})\b/', $text, $date)) {
            throw new RuntimeException('CPI_RELEASE_PARSE_REJECTED');
        }
        $month = array_search($date[2], self::MONTHS, true) + 1;
        $day = sprintf('%s-%02d-%02d', $date[4], $month, (int) $date[3]);
        $declared = CarbonImmutable::parse($day.' 08:30:00', 'America/New_York');
        if ($day !== $releaseDate || $declared->format('Y-m-d') !== $day || $declared->format('l') !== $date[1]
            || substr($date[4], 2) !== $date[5] || $declared->greaterThan($retrievedAt)
            || $retrievedAt->greaterThan(CarbonImmutable::now('UTC'))) {
            throw new RuntimeException('CPI_RELEASE_CHRONOLOGY_REJECTED');
        }
        $anchor = 'The Consumer Price Index for All Urban Consumers (CPI-U)';
        if (preg_match_all('/CONSUMER PRICE INDEX - ('.strtoupper($monthPattern).') (20\d{2}) '.preg_quote($anchor, '/').' /', $text, $heads) !== 1
            || ! preg_match('/CONSUMER PRICE INDEX - ('.strtoupper($monthPattern).') (20\d{2}) '.preg_quote($anchor, '/').' (.+)$/', $text, $headline)) {
            throw new RuntimeException('CPI_RELEASE_PARSE_REJECTED');
        }
        $periodMonth = ucfirst(strtolower($headline[1]));
        $period = sprintf('%s-%02d', $headline[2], array_search($periodMonth, self::MONTHS, true) + 1);
        // Only a report for the immediately previous reference month is a candidate in this reviewed schema.
        if ($declared->subMonthNoOverflow()->format('Y-m') !== $period) {
            throw new RuntimeException('CPI_RELEASE_PERIOD_REJECTED');
        }
        $phrase = preg_quote($periodMonth, '/');
        if (preg_match('/\A(increased|decreased) (\d{1,2}\.\d) percent (?:on a seasonally adjusted basis in '.$phrase.'|in '.$phrase.' on a seasonally adjusted basis)(?=[, .])/', $headline[3], $value)) {
            if ($value[2] === '0.0') {
                throw new RuntimeException('CPI_RELEASE_PARSE_REJECTED');
            }
            $percent = ($value[1] === 'decreased' ? '-' : '').$value[2];
        } elseif (preg_match('/\Awas unchanged in '.$phrase.' on a seasonally adjusted basis(?=[, .])/', $headline[3])) {
            $percent = '0.0';
        } else {
            throw new RuntimeException('CPI_RELEASE_PARSE_REJECTED');
        }

        return ['parser_version' => self::VERSION, 'metric' => 'cpi_monthly_sa_percent', 'unit' => 'percent',
            'period' => $period, 'headline_value' => $percent, 'release_number' => 'USDL-'.$date[5].'-'.$date[6],
            'vintage' => 'archived_release_candidate', 'source_declared_release_at' => $declared->utc()->format('Y-m-d\TH:i:s\Z'),
            'release_timezone' => 'America/New_York', 'retrieved_at' => $retrievedAt->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'available_at' => $retrievedAt->utc()->format('Y-m-d\TH:i:s.u\Z'), 'historical_available_at' => null,
            'availability_basis' => 'observed_at_archive_retrieval_only', 'original_release_bytes_verified' => false,
            'historical_replay_qualified' => false, 'eligible_for_paper' => false, 'execution_authorized' => false,
            'limitations' => ['RETROSPECTIVE_ARCHIVE_CAPTURE', 'EMBARGO_IS_NOT_OBSERVED_DELIVERY',
                'CORRECTIONS_AND_ORIGINAL_BYTES_NOT_VERIFIED', 'NOT_A_CONTRACT_SETTLEMENT_RECORD']];
    }
}
