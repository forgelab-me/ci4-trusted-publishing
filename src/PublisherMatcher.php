<?php

declare(strict_types=1);

namespace Forgelabme\TrustedPublishing;

/**
 * Decides whether a verified identity is one this application already trusts.
 *
 * The candidate rows come from the host application's own table: it owns what
 * a publisher is attached to (a project, a feed, the whole install) and what
 * it may then do. This class only compares identities, which is the part that
 * must behave the same everywhere.
 *
 * Each candidate is a row carrying at least:
 *
 *   provider              'github', 'gitlab', … — empty means $legacyProvider ('github'), not "any"
 *   repository            owner/name, compared case-insensitively
 *   repository_owner_id   the numeric id, compared exactly
 *   environment           null or '' to accept any; otherwise required
 *   workflow              null or '' to accept any; otherwise required
 *
 * Column names can be remapped if your schema calls them something else.
 */
final class PublisherMatcher
{
    /** @var array<string, string> */
    private array $columns;

    /**
     * @param array<string, string> $columns        overrides, e.g. ['repository_owner_id' => 'owner_id']
     * @param string                $legacyProvider what a row that names no provider is taken to mean
     */
    public function __construct(array $columns = [], private readonly string $legacyProvider = 'github')
    {
        $this->columns = array_merge([
            'provider'            => 'provider',
            'repository'          => 'repository',
            'repository_owner_id' => 'repository_owner_id',
            'environment'         => 'environment',
            'workflow'            => 'workflow',
        ], $columns);
    }

    /**
     * The first candidate this identity satisfies, or null.
     *
     * @param iterable<array<string, mixed>> $candidates
     *
     * @return array<string, mixed>|null
     */
    public function match(iterable $candidates, Identity $identity): ?array
    {
        if ($identity->repository === '' || $identity->ownerId === '') {
            return null;
        }

        foreach ($candidates as $row) {
            if ($this->satisfies($row, $identity)) {
                return $row;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $row */
    public function satisfies(array $row, Identity $identity): bool
    {
        $provider = trim((string) ($row[$this->columns['provider']] ?? ''));

        // A row that names no provider predates multi-provider support; it can
        // only have meant the one the application supported at the time. It is
        // not a wildcard: with a second provider enabled, an empty column that
        // matched anything would let that provider satisfy rows written for the
        // first.
        if ($provider === '') {
            $provider = $this->legacyProvider;
        }

        if (! hash_equals($provider, $identity->provider)) {
            return false;
        }

        $ownerId = trim((string) ($row[$this->columns['repository_owner_id']] ?? ''));

        if ($ownerId === '' || ! hash_equals($ownerId, $identity->ownerId)) {
            return false;
        }

        $repository = trim((string) ($row[$this->columns['repository']] ?? ''));

        // Repository names are case-insensitive at both GitHub and GitLab.
        if ($repository === '' || ! hash_equals(strtolower($repository), strtolower($identity->repository))) {
            return false;
        }

        $environment = trim((string) ($row[$this->columns['environment']] ?? ''));

        // A configured environment is a requirement, not a hint: it is what
        // lets a protected environment's approval stand between a push and a
        // publish.
        if ($environment !== '' && ! hash_equals($environment, $identity->environment)) {
            return false;
        }

        $workflow = trim((string) ($row[$this->columns['workflow']] ?? ''));

        // Same idea, pinned one level lower: not just which repository and
        // environment, but which pipeline file is trusted to run in them.
        return $workflow === '' || hash_equals($workflow, $identity->workflow);
    }
}
