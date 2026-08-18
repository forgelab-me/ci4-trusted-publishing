<?php

declare(strict_types=1);

namespace Forgelabme\TrustedPublishing\Providers;

use Forgelabme\TrustedPublishing\Identity;

/**
 * One CI system whose identity tokens this app is willing to verify.
 *
 * A provider knows three things and nothing else: who signs the tokens, where
 * the signing keys live, and which claims carry the identity. Verification
 * itself is common to all of them and lives in Verifier.
 */
interface Provider
{
    /** Short, stable name — stored on trusted publisher rows. */
    public function name(): string;

    /** Exact value the token's `iss` claim must carry. */
    public function issuer(): string;

    /** Where to fetch the signing keys (JWKS). */
    public function jwksUrl(): string;

    /**
     * The identity this token asserts, or null when the claims that identify
     * a repository are missing — an unusable token, not an untrusted one.
     *
     * @param array<string, mixed> $claims
     */
    public function identityFrom(array $claims): ?Identity;
}
