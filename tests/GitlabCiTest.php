<?php

declare(strict_types=1);

namespace Tests;

use CodeIgniter\Test\CIUnitTestCase;
use Forgelabme\TrustedPublishing\Providers\GitlabCi;
use InvalidArgumentException;

/**
 * @internal
 */
final class GitlabCiTest extends CIUnitTestCase
{
    public function testDefaultsToGitlabCom(): void
    {
        $provider = new GitlabCi();

        self::assertSame('gitlab', $provider->name());
        self::assertSame('https://gitlab.com', $provider->issuer());
        self::assertSame('https://gitlab.com/oauth/discovery/keys', $provider->jwksUrl());
    }

    /** Self-hosted instances issue tokens under their own hostname. */
    public function testASelfHostedInstanceOwnsItsIssuerAndKeys(): void
    {
        $provider = new GitlabCi('https://gitlab.example.com/');

        self::assertSame('https://gitlab.example.com', $provider->issuer());
        self::assertSame('https://gitlab.example.com/oauth/discovery/keys', $provider->jwksUrl());
    }

    /** Instances are told apart by name, so a stored row says which it trusts. */
    public function testEachInstanceHasItsOwnName(): void
    {
        self::assertSame('gitlab', (new GitlabCi())->name());
        self::assertSame('gitlab:gitlab.example.com', (new GitlabCi('https://gitlab.example.com/'))->name());
        self::assertSame('gitlab:git.example.com:8443', (new GitlabCi('https://Git.Example.com:8443'))->name());
    }

    /** The keys are fetched from this URL; over plain http they could be swapped. */
    public function testAnInstanceUrlThatIsNotHttpsIsRefused(): void
    {
        foreach (['http://gitlab.example.com', 'gitlab.example.com', 'https://', ''] as $url) {
            try {
                new GitlabCi($url);
                self::fail('"' . $url . '" should have been refused');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testAnAtSignInTheConfigFileNameDoesNotTruncateThePin(): void
    {
        $identity = (new GitlabCi())->identityFrom([
            'project_path'      => 'forgelab-me/my-app',
            'namespace_id'      => '4693861',
            'ci_config_ref_uri' => 'gitlab.com/forgelab-me/my-app//ci@x.yml@refs/heads/main',
        ]);

        self::assertSame('gitlab.com/forgelab-me/my-app//ci@x.yml', $identity->workflow);
    }

    public function testIdentityIsNormalisedFromGitlabsClaims(): void
    {
        $identity = (new GitlabCi())->identityFrom([
            'project_path'      => 'forgelab-me/my-app',
            'namespace_id'      => '4693861',
            'environment'       => 'release',
            'ref'               => 'refs/tags/v1.0.0',
            'ci_config_ref_uri' => 'gitlab.com/forgelab-me/my-app//.gitlab-ci.yml@refs/tags/v1.0.0',
        ]);

        self::assertNotNull($identity);
        self::assertSame('gitlab', $identity->provider);
        self::assertSame('forgelab-me/my-app', $identity->repository);
        self::assertSame('4693861', $identity->ownerId);
        self::assertSame('release', $identity->environment);
        self::assertSame('refs/tags/v1.0.0', $identity->ref);
        self::assertSame('gitlab.com/forgelab-me/my-app//.gitlab-ci.yml', $identity->workflow);
    }

    public function testAWorkflowRefWithoutAnAtSuffixIsKeptAsIs(): void
    {
        $identity = (new GitlabCi())->identityFrom([
            'project_path'      => 'forgelab-me/my-app',
            'namespace_id'      => '4693861',
            'ci_config_ref_uri' => 'gitlab.com/forgelab-me/my-app//.gitlab-ci.yml',
        ]);

        self::assertSame('gitlab.com/forgelab-me/my-app//.gitlab-ci.yml', $identity->workflow);
    }

    public function testNoConfigRefUriYieldsAnEmptyWorkflow(): void
    {
        $identity = (new GitlabCi())->identityFrom([
            'project_path' => 'forgelab-me/my-app',
            'namespace_id' => '4693861',
        ]);

        self::assertSame('', $identity->workflow);
    }

    public function testMissingIdentifyingClaimsYieldNoIdentity(): void
    {
        self::assertNull((new GitlabCi())->identityFrom([]));
        self::assertNull((new GitlabCi())->identityFrom(['project_path' => 'forgelab-me/my-app']));
        self::assertNull((new GitlabCi())->identityFrom(['namespace_id' => '4693861']));
    }
}
