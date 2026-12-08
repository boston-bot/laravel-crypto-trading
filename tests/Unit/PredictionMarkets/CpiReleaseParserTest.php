<?php

namespace Tests\Unit\PredictionMarkets;

use App\Services\PredictionMarkets\CpiReleaseParser;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\CpiReleaseFixture as Fixture;

class CpiReleaseParserTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-07T20:00:00Z');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_headline_is_exact_and_source_embargo_does_not_backdate_observed_availability(): void
    {
        $at = CarbonImmutable::parse('2026-12-07T19:58:00.123456Z');
        $candidate = (new CpiReleaseParser)->parse(Fixture::html(), '2025-02-12', $at);
        $this->assertSame('0.5', $candidate['headline_value']);
        $this->assertSame('2025-01', $candidate['period']);
        $this->assertSame('USDL-25-0174', $candidate['release_number']);
        $this->assertSame('2025-02-12T13:30:00Z', $candidate['source_declared_release_at']);
        $this->assertSame('2026-12-07T19:58:00.123456Z', $candidate['available_at']);
        $this->assertNull($candidate['historical_available_at']);
        $this->assertFalse($candidate['original_release_bytes_verified']);
        $this->assertFalse($candidate['historical_replay_qualified']);
        $this->assertFalse($candidate['eligible_for_paper']);
        $this->assertFalse($candidate['execution_authorized']);
        $this->assertSame('archived_release_candidate', $candidate['vintage']);
    }

    #[DataProvider('headlines')]
    public function test_reviewed_headline_variants_and_dst_are_explicit(string $sentence, string $expected): void
    {
        $html = Fixture::html('Thursday', 'April 10, 2025', 'MARCH 2025', $sentence);
        $candidate = (new CpiReleaseParser)->parse($html, '2025-04-10', CarbonImmutable::now());
        $this->assertSame($expected, $candidate['headline_value']);
        $this->assertSame('2025-04-10T12:30:00Z', $candidate['source_declared_release_at']);
    }

    public static function headlines(): array
    {
        return [['decreased 0.1 percent on a seasonally adjusted basis in March', '-0.1'],
            ['increased 0.3 percent in March on a seasonally adjusted basis', '0.3'],
            ['was unchanged in March on a seasonally adjusted basis', '0.0']];
    }

    #[DataProvider('malformed')]
    public function test_unreviewed_or_ambiguous_content_is_refused(string $from, string $to): void
    {
        $body = str_replace($from, $to, Fixture::html());
        $this->expectException(RuntimeException::class);
        (new CpiReleaseParser)->parse($body, '2025-02-12', CarbonImmutable::now());
    }

    public static function malformed(): array
    {
        return [['<pre>', '<section>'], ['</html>', ''], ['</pre>', ''], ['</pre>', '</pre><pre>another block</pre>'],
            ['Wednesday', 'Thursday'], ['February 12, 2025', 'February 30, 2025'], ['February 12, 2025', 'February 13, 2025'],
            ['8:30 a.m.', '9:00 a.m.'], ['(ET)', '(CT)'], ['USDL-25', 'USDL-24'],
            ['JANUARY 2025', 'DECEMBER 2024'], ['basis in January', 'basis in February'],
            ['0.5 percent', 'NaN percent'], ['0.5 percent', '0.55 percent'], ['0.5 percent', '0.0 percent'],
            ['seasonally adjusted', 'not seasonally adjusted'], ['increased', 'rose'],
            ['CPI-U', 'CPI-W'], ['SYNTHETIC prior', 'Corrected prior'],
            ['</pre>', 'CONSUMER PRICE INDEX - JANUARY 2025 The Consumer Price Index for All Urban Consumers (CPI-U) increased 0.8 percent on a seasonally adjusted basis in January.</pre>'],
            ['<!DOCTYPE html>', '<!DOCTYPE html [<!ENTITY injected SYSTEM "file:///private/secret">]>'],
        ];
    }

    public function test_future_retrieval_or_capture_before_declared_release_is_refused(): void
    {
        foreach (['2025-02-12T13:29:59Z', '2026-12-08T00:00:00Z'] as $at) {
            try {
                (new CpiReleaseParser)->parse(Fixture::html(), '2025-02-12', CarbonImmutable::parse($at));
                $this->fail('Invalid capture chronology accepted');
            } catch (RuntimeException $error) {
                $this->assertSame('CPI_RELEASE_CHRONOLOGY_REJECTED', $error->getMessage());
            }
        }
    }
}
