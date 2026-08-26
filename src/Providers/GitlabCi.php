<?php

declare(strict_types=1);

namespace Forgelabme\TrustedPublishing\Providers;

use Forgelabme\TrustedPublishing\Identity;

/**
 * GitLab CI/CD.
 *
 * A job requests its token by declaring `id_tokens: MY_TOKEN: {aud: …}` in
 * `.gitlab-ci.yml`; GitLab exposes it under whatever variable name is chosen
 * there.
 *
 * Self-hosted instances issue tokens under their own hostname, so both the
 * issuer and the JWKS URL are per-installation rather than constants — that
 * is the one thing this provider takes as a constructor argument, where
 * `GithubActions` takes nothing.
 *
 * The identity is pinned on `namespace_id`, the numeric id of the top-level
 * group or user namespace, and not on `project_path`: a group or project can
 * be renamed, or a path released and claimed by somebody else, while the id
 * is never reassigned.
 */
final class GitlabCi implements Provider
{
    public function __construct(private readonly string $instanceUrl = 'https://gitlab.com')
    {
    }

    public function name(): string
    {
        return 'gitlab';
    }

    public function issuer(): string
    {
        return rtrim($this->instanceUrl, '/');
    }

    public function jwksUrl(): string
    {
        return $this->issuer() . '/oauth/discovery/keys';
    }

    public function identityFrom(array $claims): ?Identity
    {
        $repository = trim((string) ($claims['project_path'] ?? ''));
        $ownerId    = trim((string) ($claims['namespace_id'] ?? ''));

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
     * `ci_config_ref_uri` names the pipeline configuration file that defined
     * this job, qualified with the ref that resolved it —
     * `gitlab.example.com/group/project//.gitlab-ci.yml@refs/heads/main`. The
     * ref half is dropped for the same reason `GithubActions` drops it from
     * `job_workflow_ref`: which file ran is worth pinning, which branch
     * triggered it is not — `Identity::$ref` already carries that separately.
     */
    private static function workflowFrom(array $claims): string
    {
        $configRef = trim((string) ($claims['ci_config_ref_uri'] ?? ''));

        if ($configRef === '') {
            return '';
        }

        $stripped = strstr($configRef, '@', true);

        return $stripped === false ? $configRef : $stripped;
    }
}
