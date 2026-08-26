<?php

declare(strict_types=1);

namespace Forgelabme\TrustedPublishing;

/**
 * Who is calling, once the provider's claims have been normalised.
 *
 * The point of this object is that everything past verification — matching,
 * logging, naming a token — works the same whether the run came from GitHub
 * Actions or GitLab CI.
 */
final class Identity
{
    /**
     * @param string               $provider    'github', 'gitlab', …
     * @param string               $repository  owner/name, or namespace/path
     * @param string               $ownerId     numeric account or namespace id
     * @param string               $environment '' when the run declared none
     * @param string               $ref         refs/tags/v1.2.0, refs/heads/main, …
     * @param string               $workflow    the pipeline definition that ran, ref stripped
     *                                          off — '' when the provider does not name one
     * @param array<string, mixed> $claims      the verified token, verbatim
     */
    public function __construct(
        public readonly string $provider,
        public readonly string $repository,
        public readonly string $ownerId,
        public readonly string $environment = '',
        public readonly string $ref = '',
        public readonly string $workflow = '',
        public readonly array $claims = [],
    ) {
    }

    /** A name worth storing on the token it is about to be exchanged for. */
    public function describe(): string
    {
        return sprintf('ci: %s (%s)', $this->repository, $this->provider);
    }
}
