<?php

namespace Tests\Feature\PredictionMarkets;

use App\Models\User;
use App\Services\Kalshi\KalshiAccountRead;
use App\Services\Kalshi\KalshiSigner;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class KalshiAccountReadTest extends TestCase
{
    use RefreshDatabase;

    private static string $pem = '';

    private static string $public = '';

    private string $keyId = 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee';

    private array $paths = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        openssl_pkey_export($key, self::$pem);
        self::$public = openssl_pkey_get_details($key)['key'];
    }

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
        CarbonImmutable::setTestNow('2026-12-06T20:00:00.123456Z');
        config(['kalshi.account_reads_enabled' => true]);
    }

    protected function tearDown(): void
    {
        foreach ($this->paths as $path) {
            if (is_file($path) || is_link($path)) {
                unlink($path);
            }
        }
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function response(): array
    {
        return ['balance' => 1234, 'balance_dollars' => '12.3400', 'portfolio_value' => 100,
            'portfolio_value_dollars' => '1.0000', 'updated_ts' => CarbonImmutable::now()->subSecond()->format('U')];
    }

    public function test_signature_is_native_pss_sha256_with_digest_size_salt_and_exact_get_path(): void
    {
        $headers = app(KalshiSigner::class)->headers($this->keyId, self::$pem, '1796587200123');
        $message = '1796587200123GET/trade-api/v2/portfolio/balance';
        $signature = base64_decode($headers['KALSHI-ACCESS-SIGNATURE'], true);
        $this->assertSame(1, openssl_verify($message, $signature, self::$public, OPENSSL_ALGO_SHA256, OPENSSL_PKCS1_PSS_PADDING));
        $this->assertSame(0, openssl_verify($message.'?subaccount=0', $signature, self::$public, OPENSSL_ALGO_SHA256, OPENSSL_PKCS1_PSS_PADDING));
        $this->assertSame('1796587200123', $headers['KALSHI-ACCESS-TIMESTAMP']);
        $this->assertArrayNotHasKey('private_key', $headers);
        openssl_public_decrypt($signature, $em, self::$public, OPENSSL_NO_PADDING);
        $h = substr($em, -33, 32);
        $dbLength = strlen($em) - 33;
        $mask = '';
        for ($i = 0; strlen($mask) < $dbLength; $i++) {
            $mask .= hash('sha256', $h.pack('N', $i), true);
        }
        $db = substr($em, 0, $dbLength) ^ substr($mask, 0, $dbLength);
        $db[0] = chr(ord($db[0]) & 127);
        $this->assertSame(str_repeat("\0", $dbLength - 33)."\x01", substr($db, 0, -32));
        $this->assertSame(hash('sha256', str_repeat("\0", 8).hash('sha256', $message, true).substr($db, -32), true), $h);
    }

    public function test_ed25519_signs_the_raw_request_and_verifies_independently(): void
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_ED25519]);
        $pem = '';
        openssl_pkey_export($key, $pem);
        $public = openssl_pkey_get_details($key)['key'];
        $headers = app(KalshiSigner::class)->headers($this->keyId, $pem, '1796587200123');
        $signature = base64_decode($headers['KALSHI-ACCESS-SIGNATURE'], true);
        $message = '1796587200123GET/trade-api/v2/portfolio/balance';
        $this->assertSame(64, strlen($signature));
        $this->assertSame(1, openssl_verify($message, $signature, $public, 0));
        $this->assertSame(0, openssl_verify(hash('sha256', $message, true), $signature, $public, 0));
        Http::fake(['external-api.kalshi.com/*' => Http::response($this->response())]);
        $this->assertTrue(app(KalshiAccountRead::class)->balance('production', $this->keyId, $pem)['read_access_verified']);
        Http::assertSentCount(1);
    }

    public function test_balance_read_pins_primary_event_exchange_and_never_authorizes_execution(): void
    {
        Http::fake(['external-api.kalshi.com/*' => Http::response($this->response())]);
        $result = app(KalshiAccountRead::class)->balance('production', $this->keyId, self::$pem);
        $this->assertSame('12.3400', $result['available_balance']);
        $this->assertSame('1.0000', $result['portfolio_value']);
        $this->assertNull($result['broker_account_identity']);
        $this->assertFalse($result['execution_authorization']);
        $this->assertFalse($result['automated_trading_enabled']);
        $this->assertSame('0', $result['subaccount']);
        Http::assertSentCount(1);
        Http::assertSent(function ($request) {
            return $request->method() === 'GET' && $request['subaccount'] === '0' && $request['exchange_index'] === '0'
                && str_starts_with($request->url(), 'https://external-api.kalshi.com/trade-api/v2/portfolio/balance?')
                && $request->header('KALSHI-ACCESS-KEY')[0] === $this->keyId;
        });
        $this->assertStringNotContainsString($this->keyId, json_encode($result));
        $this->assertStringNotContainsString('PRIVATE KEY', json_encode($result));
    }

    public function test_demo_uses_separate_host_and_missing_value_remains_unknown(): void
    {
        $response = $this->response();
        unset($response['portfolio_value_dollars']);
        $response['updated_ts'] = '0';
        Http::fake(['external-api.demo.kalshi.co/*' => Http::response($response)]);
        $result = app(KalshiAccountRead::class)->balance('demo', $this->keyId, self::$pem);
        $this->assertNull($result['source_at']);
        $this->assertNull($result['portfolio_value']);
        $this->assertSame('demo', $result['environment']);
        Http::assertSentCount(1);
    }

    #[DataProvider('statuses')]
    public function test_failures_and_redirects_never_retry_or_expose_response_text(int $status): void
    {
        Http::fake(['external-api.kalshi.com/*' => Http::response('PRIVATE_UPSTREAM_TEXT', $status, ['Retry-After' => '120'])]);
        try {
            app(KalshiAccountRead::class)->balance('production', $this->keyId, self::$pem);
            $this->fail('Invalid response accepted');
        } catch (RuntimeException $e) {
            $this->assertNull($e->getPrevious());
            $this->assertStringNotContainsString('PRIVATE_UPSTREAM_TEXT', $e->getMessage());
        }
        Http::assertSentCount(1);
    }

    public static function statuses(): array
    {
        return [[301], [401], [403], [429], [500]];
    }

    public function test_disabled_invalid_environment_and_bad_credentials_make_no_request(): void
    {
        config(['kalshi.account_reads_enabled' => false]);
        foreach ([['production', $this->keyId, self::$pem], ['elsewhere', $this->keyId, self::$pem], ['demo', 'bad', self::$pem], ['demo', $this->keyId, 'file:///credentials']] as $i => [$env, $id, $key]) {
            if ($i > 0) {
                config(['kalshi.account_reads_enabled' => true]);
            }
            try {
                app(KalshiAccountRead::class)->balance($env, $id, $key);
                $this->fail('Unsafe preflight accepted');
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
        Http::assertNothingSent();
    }

    public function test_malformed_contract_future_time_and_oversized_body_fail_without_chained_secrets(): void
    {
        $variants = [$this->response(), $this->response(), $this->response()];
        $variants[0]['balance_dollars'] = '-1';
        unset($variants[1]['balance_dollars']);
        $variants[2]['updated_ts'] = CarbonImmutable::now()->addSecond()->format('U');
        $sequence = Http::sequence();
        foreach ($variants as $body) {
            $sequence->push($body);
        }
        $sequence->push(str_repeat('x', 1024 * 1024 + 1));
        Http::fake(['external-api.kalshi.com/*' => $sequence]);
        foreach ($variants as $body) {
            try {
                app(KalshiAccountRead::class)->balance('production', $this->keyId, self::$pem);
                $this->fail('Invalid contract accepted');
            } catch (RuntimeException $e) {
                $this->assertSame('KALSHI_BALANCE_CONTRACT_UNREVIEWED', $e->getMessage());
                $this->assertNull($e->getPrevious());
            }
        }
        $this->expectExceptionMessage('OVERSIZED_KALSHI_RESPONSE');
        app(KalshiAccountRead::class)->balance('production', $this->keyId, self::$pem);
    }

    public function test_cli_requires_authorized_operator_explicit_environment_and_private_regular_files(): void
    {
        $actor = User::factory()->create();
        config(['mcp.operator_emails' => [$actor->email]]);
        $idFile = tempnam(sys_get_temp_dir(), 'kalshi-test-id-');
        $keyFile = tempnam(sys_get_temp_dir(), 'kalshi-test-pem-');
        $link = $idFile.'-link';
        $this->paths = [$link, $idFile, $keyFile];
        file_put_contents($idFile, $this->keyId);
        file_put_contents($keyFile, self::$pem);
        chmod($idFile, 0600);
        chmod($keyFile, 0600);
        $args = ['--actor' => $actor->id, '--environment' => 'demo', '--key-id-file' => $idFile, '--private-key-file' => $keyFile];
        Http::fake(['external-api.demo.kalshi.co/*' => Http::response($this->response())]);
        $this->artisan('kalshi:check-connection', $args)->assertSuccessful();
        chmod($keyFile, 0644);
        clearstatcache();
        $this->artisan('kalshi:check-connection', $args)->assertFailed();
        chmod($keyFile, 0600);
        symlink($keyFile, $link);
        $args['--private-key-file'] = $link;
        $this->artisan('kalshi:check-connection', $args)->assertFailed();
        config(['mcp.operator_emails' => []]);
        $this->artisan('kalshi:check-connection', $args)->assertFailed();
        Http::assertSentCount(1);
    }
}
