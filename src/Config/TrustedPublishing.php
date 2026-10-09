<?php

declare(strict_types=1);

namespace Forgelabme\TrustedPublishing\Config;

use CodeIgniter\Config\BaseConfig;
use Forgelabme\TrustedPublishing\Jwks\CachedJwks;
use Forgelabme\TrustedPublishing\Providers\GithubActions;
use Forgelabme\TrustedPublishing\Providers\Provider;
use Forgelabme\TrustedPublishing\Verifier;
use LogicException;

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
     * A provider with no constructor argument can be named by class, the way
     * `GithubActions` is below. One that takes an argument — `GitlabCi`, for a
     * self-hosted instance — is listed as an already-built instance instead,
     * assigned in your config's constructor since PHP does not allow `new` in
     * a property default: `new GitlabCi('https://gitlab.example.com')`.
     * Every entry must have a distinct `name()`.
     *
     * @var list<Provider|class-string<Provider>>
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
        return array_keys($this->resolved());
    }

    public function provider(string $name): ?Provider
    {
        return $this->resolved()[$name] ?? null;
    }

    /**
     * Providers by name. Two entries sharing a name would make the second
     * unreachable and leave a stored row ambiguous about which it trusts, so
     * that is a configuration error rather than something to resolve quietly.
     *
     * @return array<string, Provider>
     *
     * @throws LogicException
     */
    private function resolved(): array
    {
        $byName = [];

        foreach ($this->providers as $entry) {
            $provider = is_string($entry) ? new $entry() : $entry;

            if (isset($byName[$provider->name()])) {
                throw new LogicException(sprintf('Two trusted-publishing providers are both named "%s".', $provider->name()));
            }

            $byName[$provider->name()] = $provider;
        }

        return $byName;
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
