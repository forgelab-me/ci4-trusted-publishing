<?php

declare(strict_types=1);

namespace Forgelabme\TrustedPublishing\Jwks;

use Forgelabme\TrustedPublishing\Providers\Provider;

/** Where a provider's signing keys come from. */
interface JwksSource
{
    /**
     * @return array{keys: list<array<string, mixed>>}|null null when they could not be obtained
     */
    public function fetch(Provider $provider): ?array;
}
