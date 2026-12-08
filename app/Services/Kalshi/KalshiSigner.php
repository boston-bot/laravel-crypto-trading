<?php

declare(strict_types=1);

namespace App\Services\Kalshi;

use Illuminate\Support\Str;
use RuntimeException;
use SensitiveParameter;

final class KalshiSigner
{
    public const WEBSOCKET_PATH = '/trade-api/ws/v2';

    /** Explicit GET-only signing boundary; credentials never cross into ChatGPT/MCP sessions. */
    public function headers(#[SensitiveParameter] string $keyId, #[SensitiveParameter] string $pem, string $timestamp, string $path = '/trade-api/v2/portfolio/balance'): array
    {
        if (! in_array($path, KalshiReadTransport::PATHS, true)) {
            throw new RuntimeException('UNREVIEWED_KALSHI_READ_PATH');
        }

        return $this->sign($keyId, $pem, $timestamp, $path);
    }

    public function websocketHeaders(#[SensitiveParameter] string $keyId, #[SensitiveParameter] string $pem, string $timestamp): array
    {
        return $this->sign($keyId, $pem, $timestamp, self::WEBSOCKET_PATH);
    }

    private function sign(#[SensitiveParameter] string $keyId, #[SensitiveParameter] string $pem, string $timestamp, string $path): array
    {
        if (! preg_match('/^[a-f0-9-]{36}$/iD', $keyId) || ! Str::isUuid($keyId)
            || ! preg_match('/^\d{13}$/D', $timestamp) || strlen($pem) > 16384
            || ! preg_match('/^-----BEGIN (?:RSA )?PRIVATE KEY-----\r?\n/', trim($pem))) {
            throw new RuntimeException('INVALID_KALSHI_CREDENTIAL_FORMAT');
        }
        if (PHP_VERSION_ID < 80500 || ! defined('OPENSSL_PKCS1_PSS_PADDING')) {
            throw new RuntimeException('KALSHI_RSA_PSS_REQUIRES_PHP_85');
        }
        $key = @openssl_pkey_get_private($pem);
        $details = $key ? openssl_pkey_get_details($key) : false;
        $ed25519 = $details && defined('OPENSSL_KEYTYPE_ED25519') && $details['type'] === OPENSSL_KEYTYPE_ED25519;
        if (! $details || (! $ed25519 && ($details['type'] !== OPENSSL_KEYTYPE_RSA || $details['bits'] < 2048 || $details['bits'] > 4096))) {
            throw new RuntimeException('UNSUPPORTED_KALSHI_PRIVATE_KEY');
        }
        $message = $timestamp.'GET'.$path;
        if ($ed25519) {
            // Ed25519 signs the original message directly, without a prehash or RSA padding.
            if (! @openssl_sign($message, $signature, $key, 0) || strlen($signature) !== 64) {
                throw new RuntimeException('KALSHI_ED25519_SIGNING_FAILED');
            }

            return ['KALSHI-ACCESS-KEY' => $keyId, 'KALSHI-ACCESS-TIMESTAMP' => $timestamp,
                'KALSHI-ACCESS-SIGNATURE' => base64_encode($signature)];
        }
        if (! @openssl_sign($message, $signature, $key, OPENSSL_ALGO_SHA256, OPENSSL_PKCS1_PSS_PADDING)) {
            throw new RuntimeException('KALSHI_SIGNING_FAILED');
        }
        // Verify the native implementation used the required 32-byte SHA-256 salt, not a platform default maximum.
        if (! @openssl_public_decrypt($signature, $encoded, $details['key'], OPENSSL_NO_PADDING)) {
            throw new RuntimeException('KALSHI_PSS_CONTRACT_UNVERIFIED');
        }
        $hash = substr($encoded, -33, 32);
        $masked = substr($encoded, 0, -33);
        $mask = '';
        for ($i = 0; strlen($mask) < strlen($masked); $i++) {
            $mask .= hash('sha256', $hash.pack('N', $i), true);
        }
        $db = $masked ^ substr($mask, 0, strlen($masked));
        // This adapter supports 2048/3072/4096-bit RSA only (emBits = modulusBits - 1).
        if (! in_array($details['bits'], [2048, 3072, 4096], true) || $db === '') {
            throw new RuntimeException('UNSUPPORTED_KALSHI_RSA_SIZE');
        }
        $db[0] = chr(ord($db[0]) & 127);
        if (substr($encoded, -1) !== "\xbc" || substr($db, 0, -33) !== str_repeat("\0", strlen($db) - 33)
            || $db[strlen($db) - 33] !== "\x01") {
            throw new RuntimeException('KALSHI_PSS_SALT_CONTRACT_CHANGED');
        }

        return ['KALSHI-ACCESS-KEY' => $keyId, 'KALSHI-ACCESS-TIMESTAMP' => $timestamp,
            'KALSHI-ACCESS-SIGNATURE' => base64_encode($signature)];
    }
}
