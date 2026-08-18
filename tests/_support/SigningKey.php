<?php

declare(strict_types=1);

namespace Tests\Support;

use Firebase\JWT\JWT;
use OpenSSLAsymmetricKey;

/**
 * An RSA key pair that can sign tokens and publish itself as a JWKS — a stand
 * -in for the provider's own signing key, so the exchange can be exercised end
 * to end without reaching GitHub.
 */
final class SigningKey
{
    private OpenSSLAsymmetricKey $key;
    private string $pem;

    public function __construct(private readonly string $kid = 'test-key')
    {
        $this->key = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);

        openssl_pkey_export($this->key, $pem);
        $this->pem = $pem;
    }

    /** @param array<string, mixed> $claims */
    public function sign(array $claims): string
    {
        return JWT::encode($claims, $this->pem, 'RS256', $this->kid);
    }

    /** @return array{keys: list<array<string, mixed>>} */
    public function jwks(): array
    {
        $details = openssl_pkey_get_details($this->key);

        return ['keys' => [[
            'kty' => 'RSA',
            'kid' => $this->kid,
            'use' => 'sig',
            'alg' => 'RS256',
            'n'   => self::base64Url($details['rsa']['n']),
            'e'   => self::base64Url($details['rsa']['e']),
        ]]];
    }

    private static function base64Url(string $binary): string
    {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }
}
