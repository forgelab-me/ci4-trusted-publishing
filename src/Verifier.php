<?php

declare(strict_types=1);

namespace Forgelabme\TrustedPublishing;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Forgelabme\TrustedPublishing\Jwks\CachedJwks;
use Forgelabme\TrustedPublishing\Jwks\JwksSource;
use Forgelabme\TrustedPublishing\Providers\Provider;
use Throwable;

/**
 * Verifies the identity token a CI runner minted for one workflow run.
 *
 * This is the part that must not be duplicated across applications: it is the
 * only place where somebody else's signed statement is turned into something
 * this app believes.
 *
 * Three checks, all of them load-bearing:
 *
 *  - the signature, against the provider's published keys, each key pinned to
 *    the algorithm its own JWKS entry declares — never to the algorithm the
 *    token's header asks for, which is what closes off "alg: none" and the
 *    RSA/HMAC confusion family;
 *  - the issuer, so a token signed by some other authority cannot stand in;
 *  - the audience, so a token the workflow obtained for a *different* service
 *    cannot be replayed here. This is why every documented workflow requests
 *    an explicit audience instead of the provider's default.
 *
 * What it deliberately does not do is decide whether that identity may do
 * anything. That is the host application's business — see PublisherMatcher.
 */
final class Verifier
{
    private JwksSource $keys;

    /**
     * @param string $audience what the workflow must have requested — normally
     *                         your application's base URL, without a trailing slash
     */
    public function __construct(
        private readonly Provider $provider,
        private readonly string $audience,
        ?JwksSource $keys = null,
    ) {
        $this->keys = $keys ?? new CachedJwks();
    }

    public function verify(string $jwt): VerificationResult
    {
        if (trim($jwt) === '') {
            return VerificationResult::refused('No identity token was presented.');
        }

        $jwks = $this->keys->fetch($this->provider);

        if ($jwks === null) {
            return VerificationResult::refused(sprintf(
                'Could not fetch the signing keys of %s.',
                $this->provider->name(),
            ));
        }

        try {
            $claims = (array) JWT::decode($jwt, JWK::parseKeySet($jwks));
        } catch (Throwable $e) {
            return VerificationResult::refused('Token rejected: ' . $e->getMessage());
        }

        if (($claims['iss'] ?? null) !== $this->provider->issuer()) {
            return VerificationResult::refused(sprintf(
                'Token was not issued by %s.',
                $this->provider->issuer(),
            ));
        }

        $audiences = array_map('strval', (array) ($claims['aud'] ?? []));

        if (! in_array($this->audience, $audiences, true)) {
            return VerificationResult::refused(sprintf(
                'Token was minted for a different audience. This server expects "%s".',
                $this->audience,
            ));
        }

        $identity = $this->provider->identityFrom($claims);

        if ($identity === null) {
            return VerificationResult::refused(
                'Token is valid but carries no repository identity — nothing to match a trusted publisher on.',
            );
        }

        return VerificationResult::accepted($identity);
    }

    /**
     * The bearer token of an Authorization header, or '' when there is none.
     */
    public static function bearer(string $authorizationHeader): string
    {
        return preg_match('/^Bearer\s+(\S+)$/i', trim($authorizationHeader), $m) === 1 ? $m[1] : '';
    }
}
