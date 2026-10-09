<?php

declare(strict_types=1);

namespace Forgelabme\TrustedPublishing\Providers;

use Forgelabme\TrustedPublishing\Identity;
use InvalidArgumentException;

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
 * The identity is pinned on `namespace_id`, the numeric id of the project's
 * own namespace (its group or subgroup, or the user), and not on
 * `project_path`: a group or project can be renamed, or a path released and
 * claimed by somebody else, while the id is never reassigned. Because it is
 * the immediate namespace, moving a project to another group changes it.
 *
 * Each instance is its own provider: `name()` carries the host for anything
 * but gitlab.com, so two instances can be enabled side by side and a stored
 * row says which of them it trusts.
 */
final class GitlabCi implements Provider
{
    private readonly string $instanceUrl;

    /** @throws InvalidArgumentException when the URL is not an https URL with a host */
    public function __construct(string $instanceUrl = 'https://gitlab.com')
    {
        $url = rtrim(trim($instanceUrl), '/');

        // The keys are fetched from this URL: over plain http, anyone on the
        // path could swap them and forge any GitLab identity.
        if (! str_starts_with(strtolower($url), 'https://') || ! is_string(parse_url($url, PHP_URL_HOST))) {
            throw new InvalidArgumentException(sprintf('GitLab instance URL must be an https URL, got "%s".', $instanceUrl));
        }

        $this->instanceUrl = $url;
    }

    public function name(): string
    {
        $host = strtolower((string) parse_url($this->instanceUrl, PHP_URL_HOST));
        $port = parse_url($this->instanceUrl, PHP_URL_PORT);

        if ($host === 'gitlab.com' && $port === null) {
            return 'gitlab';
        }

        return 'gitlab:' . $host . ($port !== null ? ':' . $port : '');
    }

    public function issuer(): string
    {
        return $this->instanceUrl;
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
     * The cut is at the last `@`, as there.
     */
    private static function workflowFrom(array $claims): string
    {
        $configRef = trim((string) ($claims['ci_config_ref_uri'] ?? ''));
        $at        = strrpos($configRef, '@');

        return $at === false ? $configRef : substr($configRef, 0, $at);
    }
}
