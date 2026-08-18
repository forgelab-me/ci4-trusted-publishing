<?php

declare(strict_types=1);

namespace Tests;

use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Forgelabme\TrustedPublishing\ScopedTokens;

/**
 * The credential side: Shield's own access tokens, seen through one scope.
 *
 * @internal
 */
final class ScopedTokensTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    /** Null so Shield's own migrations run — this is where auth_identities comes from. */
    protected $namespace;

    private function user(): User
    {
        $users = new UserModel();
        $users->save(new User([
            'username' => 'ci' . bin2hex(random_bytes(3)),
            'email'    => bin2hex(random_bytes(4)) . '@example.com',
            'password' => 'sup3r-s3cret-pass',
        ]));

        return $users->findById($users->getInsertID());
    }

    public function testAMintedTokenCarriesItsScopeAndExpires(): void
    {
        $token = ScopedTokens::mint($this->user(), 'ci: forgelab-me/my-app', ['publish:my-app'], 15);

        self::assertNotEmpty($token->raw_token);
        self::assertTrue($token->can('publish:my-app'));
        self::assertFalse($token->can('publish:another-app'));
        self::assertNotNull($token->expires);
        self::assertLessThanOrEqual(15 * 60 + 5, $token->expires->getTimestamp() - time());
    }

    public function testListingReturnsOnlyTheTokensOfThatScopeAndNoSecret(): void
    {
        $user = $this->user();
        ScopedTokens::mint($user, 'mine', ['publish:my-app'], 15);
        ScopedTokens::mint($user, 'theirs', ['publish:other-app'], 15);

        $listed = ScopedTokens::withScope('publish:my-app');

        self::assertCount(1, $listed);
        self::assertSame('mine', $listed[0]['name']);
        self::assertArrayNotHasKey('secret', $listed[0]);
        self::assertArrayNotHasKey('extra', $listed[0]);
        self::assertFalse($listed[0]['expired']);
    }

    public function testAnExpiredTokenIsListedAsSuch(): void
    {
        $user = $this->user();
        $user->generateAccessToken('yesterday', ['publish:my-app'], Time::now()->subDays(1));

        self::assertTrue(ScopedTokens::withScope('publish:my-app')[0]['expired']);
    }

    /**
     * Shield refuses an expired token but never removes it, and trusted
     * publishing mints one per workflow run. Left alone they bury the
     * long-lived tokens an admin actually needs to find and revoke.
     */
    public function testPurgingRemovesTheExpiredTokensOfThatScopeOnly(): void
    {
        $user = $this->user();

        $user->generateAccessToken('run 41', ['publish:my-app'], Time::now()->subMinutes(30));
        $user->generateAccessToken('run 42', ['publish:my-app'], Time::now()->subMinutes(5));
        $user->generateAccessToken('laptop', ['publish:my-app']);
        $user->generateAccessToken('other project', ['publish:other-app'], Time::now()->subMinutes(5));

        self::assertSame(2, ScopedTokens::purgeExpired('publish:my-app'));

        // The one without an expiry stays: expired is not the same as unused.
        self::assertSame(['laptop'], array_column(ScopedTokens::withScope('publish:my-app'), 'name'));

        // And another scope's expired token is none of our business.
        self::assertCount(1, ScopedTokens::withScope('publish:other-app'));
    }

    public function testPurgingLeavesTokensThatHaveNotExpiredYet(): void
    {
        ScopedTokens::mint($this->user(), 'long run', ['publish:my-app'], 15);

        self::assertSame(0, ScopedTokens::purgeExpired('publish:my-app'));
        self::assertCount(1, ScopedTokens::withScope('publish:my-app'));
    }

    public function testRevokingDeletesTheToken(): void
    {
        $token = ScopedTokens::mint($this->user(), 'mine', ['publish:my-app'], 15);

        self::assertTrue(ScopedTokens::revoke((int) $token->id, 'publish:my-app'));
        self::assertSame([], ScopedTokens::withScope('publish:my-app'));
    }

    /**
     * The id arrives from a form post. Without the scope check, a crafted one
     * would revoke any access token in the system from a screen that has no
     * business touching it.
     */
    public function testRevokingRefusesATokenOfAnotherScope(): void
    {
        $token = ScopedTokens::mint($this->user(), 'theirs', ['publish:other-app'], 15);

        self::assertFalse(ScopedTokens::revoke((int) $token->id, 'publish:my-app'));
        self::assertCount(1, ScopedTokens::withScope('publish:other-app'));
    }

    public function testRevokingAnUnknownTokenIsSimplyFalse(): void
    {
        self::assertFalse(ScopedTokens::revoke(999_999, 'publish:my-app'));
    }
}
