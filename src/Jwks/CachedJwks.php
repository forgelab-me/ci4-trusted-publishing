<?php

declare(strict_types=1);

namespace Forgelabme\TrustedPublishing\Jwks;

use Forgelabme\TrustedPublishing\Providers\Provider;

/**
 * Fetches a provider's JWKS over HTTPS and keeps it in CodeIgniter's cache.
 *
 * Providers rotate their signing keys, so the set cannot be pinned at install
 * time; a day-long cache follows a rotation without fetching on every push.
 */
final class CachedJwks implements JwksSource
{
    public function __construct(
        private readonly int $ttl = 86400,
        private readonly int $timeout = 6,
    ) {
    }

    /** Where this provider's keys are kept. Public so a test can seed it. */
    public static function cacheKey(Provider $provider): string
    {
        return 'tp_jwks_' . $provider->name() . '_' . substr(sha1($provider->jwksUrl()), 0, 12);
    }

    public function fetch(Provider $provider): ?array
    {
        $key   = self::cacheKey($provider);
        $cache = function_exists('service') ? service('cache') : null;

        if ($cache !== null) {
            $cached = $cache->get($key);

            if (is_array($cached) && ! empty($cached['keys'])) {
                return $cached;
            }
        }

        $jwks = $this->download($provider->jwksUrl());

        if ($jwks === null) {
            return null;
        }

        $cache?->save($key, $jwks, $this->ttl);

        return $jwks;
    }

    /** @return array{keys: list<array<string, mixed>>}|null */
    private function download(string $url): ?array
    {
        $raw = @file_get_contents($url, false, stream_context_create(['http' => [
            'method'  => 'GET',
            'timeout' => $this->timeout,
            // The keys come from exactly the URL the provider names; a
            // redirect elsewhere is a refusal, not something to follow.
            'follow_location' => 0,
            'header'  => "Accept: application/json\r\nUser-Agent: ci4-trusted-publishing\r\n",
        ]]));

        if ($raw === false) {
            return null;
        }

        $jwks = json_decode($raw, true);

        return is_array($jwks) && ! empty($jwks['keys']) ? $jwks : null;
    }
}
