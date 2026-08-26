<?php

declare(strict_types=1);

namespace Tests;

use CodeIgniter\Test\CIUnitTestCase;
use Firebase\JWT\JWT;
use Forgelabme\TrustedPublishing\Jwks\StaticJwks;
use Forgelabme\TrustedPublishing\Providers\GithubActions;
use Forgelabme\TrustedPublishing\Verifier;
use Tests\Support\SigningKey;

/**
 * The token a CI runner presents, checked against a key set we control here
 * instead of the provider's — the code under test cannot tell the difference,
 * which is what makes the whole exchange testable.
 *
 * @internal
 */
final class VerifierTest extends CIUnitTestCase
{
    private const AUDIENCE = 'https://updates.example.com';

    private SigningKey $github;

    protected function setUp(): void
    {
        parent::setUp();
        $this->github = new SigningKey('github-key-1');
    }

    private function verifier(?SigningKey $trusted = null): Verifier
    {
        return new Verifier(
            new GithubActions(),
            self::AUDIENCE,
            new StaticJwks(($trusted ?? $this->github)->jwks()),
        );
    }

    /**
     * @param array<string, mixed> $over
     */
    private function token(array $over = [], ?SigningKey $signer = null): string
    {
        $signer ??= $this->github;

        return $signer->sign(array_merge([
            'iss'                 => GithubActions::ISSUER,
            'aud'                 => self::AUDIENCE,
            'sub'                 => 'repo:forgelab-me/my-app:ref:refs/tags/v1.0.0',
            'repository'          => 'forgelab-me/my-app',
            'repository_owner_id' => '10387667',
            'environment'         => 'release',
            'ref'                 => 'refs/tags/v1.0.0',
            'job_workflow_ref'    => 'forgelab-me/my-app/.github/workflows/release.yml@refs/tags/v1.0.0',
            'iat'                 => time() - 10,
            'exp'                 => time() + 300,
        ], $over));
    }

    public function testARealTokenIsAcceptedAndNormalised(): void
    {
        $result = $this->verifier()->verify($this->token());

        self::assertTrue($result->ok, $result->error);
        self::assertSame('github', $result->identity->provider);
        self::assertSame('forgelab-me/my-app', $result->identity->repository);
        self::assertSame('10387667', $result->identity->ownerId);
        self::assertSame('release', $result->identity->environment);
        self::assertSame('refs/tags/v1.0.0', $result->identity->ref);
        self::assertSame('forgelab-me/my-app/.github/workflows/release.yml', $result->identity->workflow);
        self::assertSame('repo:forgelab-me/my-app:ref:refs/tags/v1.0.0', $result->identity->claims['sub']);
    }

    /**
     * The check that stops a token obtained for some other service from being
     * replayed here. It is why every documented workflow asks for an explicit
     * audience rather than the provider's default.
     */
    public function testATokenMintedForAnotherAudienceIsRefused(): void
    {
        $result = $this->verifier()->verify($this->token(['aud' => 'https://someone-else.example.com']));

        self::assertFalse($result->ok);
        self::assertStringContainsString('different audience', $result->error);
    }

    public function testAnAudienceListIsAcceptedWhenItContainsOurs(): void
    {
        $result = $this->verifier()->verify($this->token(['aud' => ['https://other.example.com', self::AUDIENCE]]));

        self::assertTrue($result->ok, $result->error);
    }

    /**
     * However well-formed the claims are, a signature from any other key is
     * worth nothing.
     */
    public function testATokenSignedByAnotherKeyIsRefused(): void
    {
        $impostor = new SigningKey('github-key-1'); // same kid, different key

        $result = $this->verifier()->verify($this->token([], $impostor));

        self::assertFalse($result->ok);
        self::assertStringContainsString('Token rejected', $result->error);
    }

    public function testATokenFromAnotherIssuerIsRefused(): void
    {
        $result = $this->verifier()->verify($this->token(['iss' => 'https://token.actions.githubusercontent.example']));

        self::assertFalse($result->ok);
        self::assertStringContainsString('not issued by', $result->error);
    }

    public function testAnExpiredTokenIsRefused(): void
    {
        $result = $this->verifier()->verify($this->token(['iat' => time() - 7200, 'exp' => time() - 3600]));

        self::assertFalse($result->ok);
        self::assertStringContainsString('Token rejected', $result->error);
    }

    /**
     * Valid, but useless: nothing here identifies a repository, so no trusted
     * publisher could ever be matched against it.
     */
    public function testATokenWithoutARepositoryIsRefused(): void
    {
        $result = $this->verifier()->verify($this->token(['repository' => '', 'repository_owner_id' => '']));

        self::assertFalse($result->ok);
        self::assertStringContainsString('no repository identity', $result->error);
    }

    public function testNoTokenAtAllIsRefusedWithoutFetchingAnything(): void
    {
        $result = $this->verifier()->verify('   ');

        self::assertFalse($result->ok);
        self::assertStringContainsString('No identity token', $result->error);
    }

    public function testUnreachableSigningKeysRefuseRatherThanThrow(): void
    {
        $verifier = new Verifier(new GithubActions(), self::AUDIENCE, new class () implements \Forgelabme\TrustedPublishing\Jwks\JwksSource {
            public function fetch(\Forgelabme\TrustedPublishing\Providers\Provider $provider): ?array
            {
                return null;
            }
        });

        $result = $verifier->verify($this->token());

        self::assertFalse($result->ok);
        self::assertStringContainsString('Could not fetch', $result->error);
    }

    public function testGarbageIsRefused(): void
    {
        self::assertFalse($this->verifier()->verify('not-a-jwt')->ok);
        self::assertFalse($this->verifier()->verify(JWT::urlsafeB64Encode('{}'))->ok);
    }

    public function testBearerReadsOnlyAWellFormedHeader(): void
    {
        self::assertSame('abc.def.ghi', Verifier::bearer('Bearer abc.def.ghi'));
        self::assertSame('abc.def.ghi', Verifier::bearer('  bearer   abc.def.ghi  '));
        self::assertSame('', Verifier::bearer('Basic abc'));
        self::assertSame('', Verifier::bearer(''));
    }
}
