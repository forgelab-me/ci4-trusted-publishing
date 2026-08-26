<?php

declare(strict_types=1);

namespace Forgelabme\TrustedPublishing\Providers;

use Forgelabme\TrustedPublishing\Identity;

/**
 * GitHub Actions.
 *
 * A workflow gets its token from $ACTIONS_ID_TOKEN_REQUEST_URL after declaring
 * `permissions: id-token: write`, and must request this app as the audience.
 *
 * The identity is pinned on `repository_owner_id`, the numeric account id, and
 * not on the owner name: a name can be changed, or released and claimed by
 * somebody else, while the id is never reassigned.
 */
final class GithubActions implements Provider
{
    public const ISSUER = 'https://token.actions.githubusercontent.com';

    public function name(): string
    {
        return 'github';
    }

    public function issuer(): string
    {
        return self::ISSUER;
    }

    public function jwksUrl(): string
    {
        return self::ISSUER . '/.well-known/jwks';
    }

    public function identityFrom(array $claims): ?Identity
    {
        $repository = trim((string) ($claims['repository'] ?? ''));
        $ownerId    = trim((string) ($claims['repository_owner_id'] ?? ''));

        if ($repository === '' || $ownerId === '') {
            return null;
        }

        return new Identity(
            $this->name(),
            $repository,
            $ownerId,
            trim((string) ($claims['environment'] ?? '')),
            trim((string) ($claims['ref'] ?? '')),
            self::workflowFrom($claims),
            $claims,
        );
    }

    /**
     * `job_workflow_ref` names the reusable workflow that defines this job,
     * qualified with the ref that triggered it —
     * `owner/repo/.github/workflows/release.yml@refs/heads/main`. The ref half
     * is dropped: which workflow *file* ran is the thing worth pinning, not
     * which branch happened to trigger it, and `Identity::$ref` already
     * carries that separately.
     */
    private static function workflowFrom(array $claims): string
    {
        $workflowRef = trim((string) ($claims['job_workflow_ref'] ?? ''));

        if ($workflowRef === '') {
            return '';
        }

        $stripped = strstr($workflowRef, '@', true);

        return $stripped === false ? $workflowRef : $stripped;
    }
}
