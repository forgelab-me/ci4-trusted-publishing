<?php

declare(strict_types=1);

namespace Tests;

use CodeIgniter\Test\CIUnitTestCase;
use Forgelabme\TrustedPublishing\Providers\GithubActions;

/**
 * The claim mapping in isolation, without a signed token — `VerifierTest`
 * already exercises this end to end.
 *
 * @internal
 */
final class GithubActionsTest extends CIUnitTestCase
{
    public function testNameIssuerAndJwksUrlAreFixed(): void
    {
        $provider = new GithubActions();

        self::assertSame('github', $provider->name());
        self::assertSame('https://token.actions.githubusercontent.com', $provider->issuer());
        self::assertSame('https://token.actions.githubusercontent.com/.well-known/jwks', $provider->jwksUrl());
    }

    public function testIdentityIsNormalisedFromGithubsClaims(): void
    {
        $identity = (new GithubActions())->identityFrom([
            'repository'          => 'forgelab-me/my-app',
            'repository_owner_id' => '10387667',
            'environment'         => 'release',
            'ref'                 => 'refs/tags/v1.0.0',
            'job_workflow_ref'    => 'forgelab-me/my-app/.github/workflows/release.yml@refs/tags/v1.0.0',
        ]);

        self::assertNotNull($identity);
        self::assertSame('github', $identity->provider);
        self::assertSame('forgelab-me/my-app', $identity->repository);
        self::assertSame('10387667', $identity->ownerId);
        self::assertSame('release', $identity->environment);
        self::assertSame('refs/tags/v1.0.0', $identity->ref);
        self::assertSame('forgelab-me/my-app/.github/workflows/release.yml', $identity->workflow);
    }

    /** Which branch or tag triggered the run is not part of the pin. */
    public function testTheRefIsStrippedFromTheWorkflow(): void
    {
        $onMain = (new GithubActions())->identityFrom([
            'repository'          => 'forgelab-me/my-app',
            'repository_owner_id' => '10387667',
            'job_workflow_ref'    => 'forgelab-me/my-app/.github/workflows/release.yml@refs/heads/main',
        ]);

        self::assertSame('forgelab-me/my-app/.github/workflows/release.yml', $onMain->workflow);
    }

    /** A file named `release.yml@x.yml` must not pass for `release.yml`. */
    public function testAnAtSignInTheFileNameDoesNotTruncateThePin(): void
    {
        $identity = (new GithubActions())->identityFrom([
            'repository'          => 'forgelab-me/my-app',
            'repository_owner_id' => '10387667',
            'job_workflow_ref'    => 'forgelab-me/my-app/.github/workflows/release.yml@x.yml@refs/heads/main',
        ]);

        self::assertSame('forgelab-me/my-app/.github/workflows/release.yml@x.yml', $identity->workflow);
        self::assertNotSame('forgelab-me/my-app/.github/workflows/release.yml', $identity->workflow);
    }

    public function testAWorkflowRefWithoutAnAtSuffixIsKeptAsIs(): void
    {
        $identity = (new GithubActions())->identityFrom([
            'repository'          => 'forgelab-me/my-app',
            'repository_owner_id' => '10387667',
            'job_workflow_ref'    => 'forgelab-me/my-app/.github/workflows/release.yml',
        ]);

        self::assertSame('forgelab-me/my-app/.github/workflows/release.yml', $identity->workflow);
    }

    public function testNoJobWorkflowRefYieldsAnEmptyWorkflow(): void
    {
        $identity = (new GithubActions())->identityFrom([
            'repository'          => 'forgelab-me/my-app',
            'repository_owner_id' => '10387667',
        ]);

        self::assertSame('', $identity->workflow);
    }

    public function testMissingIdentifyingClaimsYieldNoIdentity(): void
    {
        self::assertNull((new GithubActions())->identityFrom([]));
        self::assertNull((new GithubActions())->identityFrom(['repository' => 'forgelab-me/my-app']));
        self::assertNull((new GithubActions())->identityFrom(['repository_owner_id' => '10387667']));
    }
}
