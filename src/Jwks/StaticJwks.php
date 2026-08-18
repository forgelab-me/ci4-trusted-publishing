<?php

declare(strict_types=1);

namespace Forgelabme\TrustedPublishing\Jwks;

use Forgelabme\TrustedPublishing\Providers\Provider;

/** A fixed key set. For tests, and for pinning keys on an air-gapped install. */
final class StaticJwks implements JwksSource
{
    /** @param array{keys: list<array<string, mixed>>} $jwks */
    public function __construct(private readonly array $jwks)
    {
    }

    public function fetch(Provider $provider): ?array
    {
        return $this->jwks;
    }
}
