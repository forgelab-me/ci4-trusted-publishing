<?php

declare(strict_types=1);

namespace Forgelabme\TrustedPublishing;

use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Authentication\Authenticators\AccessTokens;
use CodeIgniter\Shield\Entities\AccessToken;
use CodeIgniter\Shield\Entities\User;

/**
 * Shield access tokens, seen through the lens of one scope.
 *
 * Nothing here reimplements Shield: it already stores tokens hashed, scopes
 * them, and expires them per token. What it does not offer is the question an
 * admin screen asks — "who can publish here?" — because scopes live serialised
 * in `auth_identities.extra` and no Shield query reaches into them.
 *
 * Listing every access token and filtering in PHP is fine at this scale: an
 * app has a handful of them, not thousands.
 *
 * Requires codeigniter4/shield.
 */
final class ScopedTokens
{
    /**
     * Mints a token carrying $scopes, valid for $minutes.
     *
     * Short-lived on purpose: a credential minted for one workflow run should
     * not outlive it by much. The raw token is readable only here, on
     * $token->raw_token — afterwards only its SHA-256 exists.
     *
     * @param list<string> $scopes
     */
    public static function mint(User $user, string $name, array $scopes, int $minutes = 15): AccessToken
    {
        return $user->generateAccessToken($name, $scopes, Time::now()->addMinutes($minutes));
    }

    /**
     * Tokens carrying $scope, newest first, without their secret.
     *
     * Each row gains `expired`, since a screen listing them has to say which
     * are already dead.
     *
     * @return list<array<string, mixed>>
     */
    public static function withScope(string $scope): array
    {
        $rows = db_connect()->table('auth_identities')
            ->select('id, user_id, name, expires, last_used_at, created_at, extra')
            ->where('type', AccessTokens::ID_TYPE_ACCESS_TOKEN)
            ->orderBy('created_at', 'DESC')
            ->get()
            ->getResultArray();

        $matching = [];

        foreach ($rows as $row) {
            if (! in_array($scope, self::scopesOf($row), true)) {
                continue;
            }

            $row['expired'] = $row['expires'] !== null && strtotime((string) $row['expires']) < time();
            unset($row['extra']);

            $matching[] = $row;
        }

        return $matching;
    }

    /**
     * Deletes a token, but only if it really carries $scope.
     *
     * The id usually arrives from a form post, and without this check a
     * crafted one could revoke any access token in the system from a screen
     * that has no business touching it.
     */
    public static function revoke(int $identityId, string $scope): bool
    {
        $db  = db_connect();
        $row = $db->table('auth_identities')
            ->where('id', $identityId)
            ->where('type', AccessTokens::ID_TYPE_ACCESS_TOKEN)
            ->get()
            ->getRowArray();

        if ($row === null || ! in_array($scope, self::scopesOf($row), true)) {
            return false;
        }

        $db->table('auth_identities')->where('id', $identityId)->delete();

        return true;
    }

    /**
     * Deletes the already-expired tokens carrying $scope, and says how many.
     *
     * Shield refuses an expired token but never removes it, and trusted
     * publishing mints one per workflow run — so without this an admin screen
     * fills with dead entries and the long-lived tokens worth revoking get
     * lost among them. Call it when minting: that is where the growth happens,
     * so nothing has to be scheduled.
     *
     * Scoped on purpose: it must never reach a token belonging elsewhere.
     */
    public static function purgeExpired(string $scope): int
    {
        $db = db_connect();

        $rows = $db->table('auth_identities')
            ->select('id, extra')
            ->where('type', AccessTokens::ID_TYPE_ACCESS_TOKEN)
            ->where('expires <', date('Y-m-d H:i:s'))
            ->get()
            ->getResultArray();

        $ids = [];

        foreach ($rows as $row) {
            if (in_array($scope, self::scopesOf($row), true)) {
                $ids[] = (int) $row['id'];
            }
        }

        if ($ids === []) {
            return 0;
        }

        $db->table('auth_identities')->whereIn('id', $ids)->delete();

        return count($ids);
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return list<string>
     */
    private static function scopesOf(array $row): array
    {
        $extra = $row['extra'] ?? null;

        if (! is_string($extra) || $extra === '') {
            return [];
        }

        // Shield writes these itself, but unserialize() on stored data is
        // still told to accept no objects.
        $scopes = @unserialize($extra, ['allowed_classes' => false]);

        return is_array($scopes) ? array_values(array_filter($scopes, 'is_string')) : [];
    }
}
