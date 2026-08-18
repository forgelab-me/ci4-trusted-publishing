<?php

declare(strict_types=1);

namespace Forgelabme\TrustedPublishing\Config;

use CodeIgniter\Config\BaseConfig;
use Forgelabme\TrustedPublishing\Jwks\CachedJwks;
use Forgelabme\TrustedPublishing\Providers\GithubActions;
use Forgelabme\TrustedPublishing\Providers\Provider;
use Forgelabme\TrustedPublishing\Verifier;

/**
 * Copy this file to app/Config/TrustedPublishing.php, keep the namespace as
 * Config, and extend this class. Everything below has a working default.
 */
class TrustedPublishing extends BaseConfig
{
    /**
     * What a workflow must request as its audience, and what this app then
     * requires. Null means the app's own base URL without a trailing slash.
     *
     * Accepting a provider's default audience instead would let a token
     * obtained for any other service be replayed here, so this is never empty
     * in practice.
     */
    public ?string $audience = null;

    /** How long a fetched key set is reused. Providers rotate keys; a day follows them. */
    public int $jwksTtl = 86400;

    /**
     * The CI systems this app is willing to verify. Removing one stops every
     * token it signed from being accepted, immediately.
     *
     * @var list<class-string<Provider>>
     */
    public array $providers = [
        GithubActions::class,
    ];

    public function audience(): string
    {
        return $this->audience ?? rtrim(base_url(), '/');
    }

    /** @return list<string> */
    public function providerNames(): array
    {
        return array_map(static fn (string $class): string => (new $class())->name(), $this->providers);
    }

    public function provider(string $name): ?Provider
    {
        foreach ($this->providers as $class) {
            $provider = new $class();

            if ($provider->name() === $name) {
                return $provider;
            }
        }

        return null;
    }

    /**
     * A verifier for one provider, or null when it is not enabled here.
     */
    public function verifier(string $providerName): ?Verifier
    {
        $provider = $this->provider($providerName);

        return $provider === null
            ? null
            : new Verifier($provider, $this->audience(), new CachedJwks($this->jwksTtl));
    }
}
