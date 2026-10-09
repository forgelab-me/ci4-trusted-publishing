<?php

declare(strict_types=1);

namespace Tests;

use CodeIgniter\Test\CIUnitTestCase;
use Forgelabme\TrustedPublishing\Config\TrustedPublishing;
use Forgelabme\TrustedPublishing\Jwks\CachedJwks;
use Forgelabme\TrustedPublishing\Providers\GithubActions;
use Forgelabme\TrustedPublishing\Providers\GitlabCi;
use LogicException;
use Tests\Support\SigningKey;

/**
 * The wiring an application actually uses — and the recipe docs/integration.md
 * gives for testing an integration, exercised here so it cannot go stale.
 *
 * @internal
 */
final class ConfigTest extends CIUnitTestCase
{
    public function testTheAudienceDefaultsToTheAppsOwnUrlWithoutATrailingSlash(): void
    {
        self::assertSame('http://example.com', (new TrustedPublishing())->audience());
    }

    public function testAnExplicitAudienceWins(): void
    {
        $config           = new TrustedPublishing();
        $config->audience = 'https://updates.example.com';

        self::assertSame('https://updates.example.com', $config->audience());
    }

    public function testAProviderIsOnlyAvailableWhenEnabled(): void
    {
        $config = new TrustedPublishing();

        self::assertSame(['github'], $config->providerNames());
        self::assertInstanceOf(GithubActions::class, $config->provider('github'));
        self::assertNull($config->provider('gitlab'), 'a provider that is not listed must not be usable');
        self::assertNull($config->verifier('gitlab'));
    }

    /**
     * A provider that takes a constructor argument — a self-hosted GitLab
     * instance — is listed as an already-built instance, not a class name,
     * since `new $class()` could never pass it one.
     */
    public function testAProviderListedAsAnInstanceIsResolvedAsIs(): void
    {
        $config            = new TrustedPublishing();
        $config->providers = [GithubActions::class, new GitlabCi('https://gitlab.example.com')];

        self::assertSame(['github', 'gitlab:gitlab.example.com'], $config->providerNames());

        $gitlab = $config->provider('gitlab:gitlab.example.com');
        self::assertInstanceOf(GitlabCi::class, $gitlab);
        self::assertSame('https://gitlab.example.com', $gitlab->issuer());
    }

    public function testGitlabDotComAndASelfHostedInstanceCanBothBeEnabled(): void
    {
        $config            = new TrustedPublishing();
        $config->providers = [new GitlabCi(), new GitlabCi('https://gitlab.example.com')];

        self::assertSame('https://gitlab.com', $config->provider('gitlab')->issuer());
        self::assertSame('https://gitlab.example.com', $config->provider('gitlab:gitlab.example.com')->issuer());
    }

    public function testTwoProvidersWithTheSameNameAreAConfigurationError(): void
    {
        $config            = new TrustedPublishing();
        $config->providers = [GithubActions::class, new GithubActions()];

        $this->expectException(LogicException::class);
        $config->providerNames();
    }

    /**
     * Seeding the cache with a key set of our own is what lets an application
     * test its whole endpoint without reaching GitHub. If this breaks, the
     * recipe in docs/integration.md is wrong.
     */
    public function testAVerifierBuiltFromTheConfigAcceptsATokenSignedByTheCachedKeys(): void
    {
        $key      = new SigningKey('github-key-1');
        $provider = new GithubActions();

        service('cache')->save(CachedJwks::cacheKey($provider), $key->jwks(), 60);

        $config           = new TrustedPublishing();
        $config->audience = 'https://updates.example.com';

        $result = $config->verifier('github')->verify($key->sign([
            'iss'                 => GithubActions::ISSUER,
            'aud'                 => 'https://updates.example.com',
            'repository'          => 'forgelab-me/my-app',
            'repository_owner_id' => '10387667',
            'iat'                 => time() - 10,
            'exp'                 => time() + 300,
        ]));

        self::assertTrue($result->ok, $result->error);
        self::assertSame('forgelab-me/my-app', $result->identity->repository);

        service('cache')->delete(CachedJwks::cacheKey($provider));
    }
}
