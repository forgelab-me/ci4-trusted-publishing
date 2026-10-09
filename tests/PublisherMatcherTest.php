<?php

declare(strict_types=1);

namespace Tests;

use CodeIgniter\Test\CIUnitTestCase;
use Forgelabme\TrustedPublishing\Identity;
use Forgelabme\TrustedPublishing\PublisherMatcher;

/**
 * Whether a verified identity is one this application already trusts.
 *
 * @internal
 */
final class PublisherMatcherTest extends CIUnitTestCase
{
    private PublisherMatcher $matcher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->matcher = new PublisherMatcher();
    }

    /**
     * @param array<string, mixed> $over
     *
     * @return array<string, mixed>
     */
    private function row(array $over = []): array
    {
        return array_merge([
            'id'                  => 1,
            'provider'            => 'github',
            'repository'          => 'forgelab-me/my-app',
            'repository_owner_id' => '10387667',
            'environment'         => null,
        ], $over);
    }

    private function identity(
        string $repository = 'forgelab-me/my-app',
        string $ownerId = '10387667',
        string $environment = '',
        string $provider = 'github',
        string $workflow = '',
    ): Identity {
        return new Identity($provider, $repository, $ownerId, $environment, workflow: $workflow);
    }

    public function testAMatchingWorkflowIsRecognised(): void
    {
        self::assertNotNull($this->matcher->match([$this->row()], $this->identity()));
    }

    /**
     * The whole reason the numeric id is stored. A repository name can be
     * renamed, or freed and claimed by somebody else; an account id never is.
     * Matching on the name alone would mean that losing the name loses the
     * project.
     */
    public function testTheOwnerIdMustMatchEvenWhenTheNameDoes(): void
    {
        self::assertNull($this->matcher->match([$this->row()], $this->identity(ownerId: '999999')));
    }

    public function testTheRepositoryMustMatchEvenWhenTheOwnerIdDoes(): void
    {
        self::assertNull($this->matcher->match([$this->row()], $this->identity('forgelab-me/some-other-repo')));
    }

    /** Repository names are case-insensitive at both GitHub and GitLab. */
    public function testTheRepositoryIsComparedWithoutRegardToCase(): void
    {
        self::assertNotNull($this->matcher->match(
            [$this->row(['repository' => 'ForgeLab-Me/My-App'])],
            $this->identity('forgelab-me/my-app'),
        ));
    }

    /**
     * A configured environment is a requirement, not a preference: it is what
     * puts a protected environment's approval between a push and a publish.
     */
    public function testAConfiguredEnvironmentIsRequired(): void
    {
        $pinned = [$this->row(['environment' => 'release'])];

        self::assertNull($this->matcher->match($pinned, $this->identity()), 'no environment presented');
        self::assertNull($this->matcher->match($pinned, $this->identity(environment: 'staging')));
        self::assertNotNull($this->matcher->match($pinned, $this->identity(environment: 'release')));
    }

    public function testAnEnvironmentStoredWithStrayWhitespaceStillMatches(): void
    {
        self::assertNotNull($this->matcher->match(
            [$this->row(['environment' => ' release '])],
            $this->identity(environment: 'release'),
        ));
    }

    public function testARowWithNoEnvironmentAcceptsAnyRun(): void
    {
        foreach (['', 'release', 'staging'] as $environment) {
            self::assertNotNull($this->matcher->match([$this->row()], $this->identity(environment: $environment)));
        }
    }

    /**
     * A configured workflow is a requirement, not a preference: it pins trust
     * to the pipeline file that ran, not merely the repository and
     * environment it ran in.
     */
    public function testAConfiguredWorkflowIsRequired(): void
    {
        $pinned = [$this->row(['workflow' => '.github/workflows/release.yml'])];

        self::assertNull($this->matcher->match($pinned, $this->identity()), 'no workflow presented');
        self::assertNull($this->matcher->match($pinned, $this->identity(workflow: '.github/workflows/other.yml')));
        self::assertNotNull($this->matcher->match($pinned, $this->identity(workflow: '.github/workflows/release.yml')));
    }

    public function testARowWithNoWorkflowAcceptsAnyWorkflow(): void
    {
        foreach (['', '.github/workflows/a.yml', '.github/workflows/b.yml'] as $workflow) {
            self::assertNotNull($this->matcher->match([$this->row()], $this->identity(workflow: $workflow)));
        }
    }

    /** A GitLab run must not satisfy a row that trusts a GitHub repository. */
    public function testTheProviderMustMatchWhenTheRowNamesOne(): void
    {
        self::assertNull($this->matcher->match([$this->row()], $this->identity(provider: 'gitlab')));
    }

    /** Rows written before a second provider existed can only have meant the first — not "any". */
    public function testARowWithoutAProviderMeansTheLegacyProviderOnly(): void
    {
        $legacy = [$this->row(['provider' => null])];

        self::assertNotNull($this->matcher->match($legacy, $this->identity(provider: 'github')));
        self::assertNull($this->matcher->match($legacy, $this->identity(provider: 'gitlab')));
        self::assertNull($this->matcher->match($legacy, $this->identity(provider: 'gitlab:gitlab.example.com')));
    }

    public function testTheLegacyProviderCanBeChanged(): void
    {
        $matcher = new PublisherMatcher(legacyProvider: 'gitlab');
        $legacy  = [$this->row(['provider' => ''])];

        self::assertNotNull($matcher->match($legacy, $this->identity(provider: 'gitlab')));
        self::assertNull($matcher->match($legacy, $this->identity(provider: 'github')));
    }

    public function testAnIdentityWithoutARepositoryNeverMatches(): void
    {
        self::assertNull($this->matcher->match([$this->row()], $this->identity(repository: '')));
        self::assertNull($this->matcher->match([$this->row()], $this->identity(ownerId: '')));
    }

    public function testAnEmptyRowNeverMatches(): void
    {
        self::assertNull($this->matcher->match([['id' => 7]], $this->identity()));
    }

    public function testTheFirstMatchingCandidateIsReturned(): void
    {
        $found = $this->matcher->match([
            $this->row(['id' => 1, 'repository' => 'someone/else']),
            $this->row(['id' => 2]),
            $this->row(['id' => 3]),
        ], $this->identity());

        self::assertSame(2, $found['id']);
    }

    /** Your table may call these columns something else. */
    public function testColumnNamesCanBeRemapped(): void
    {
        $matcher = new PublisherMatcher(['repository_owner_id' => 'owner_id', 'repository' => 'repo']);

        self::assertNotNull($matcher->match([[
            'provider' => 'github',
            'repo'     => 'forgelab-me/my-app',
            'owner_id' => '10387667',
        ]], $this->identity()));
    }
}
