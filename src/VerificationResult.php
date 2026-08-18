<?php

declare(strict_types=1);

namespace Forgelabme\TrustedPublishing;

/**
 * The outcome of verifying an identity token.
 *
 * A failure carries a message meant to be shown to whoever runs the pipeline:
 * they are entitled to know why they were refused, and none of these messages
 * tells an attacker anything it did not already send.
 */
final class VerificationResult
{
    private function __construct(
        public readonly bool $ok,
        public readonly ?Identity $identity = null,
        public readonly string $error = '',
    ) {
    }

    public static function accepted(Identity $identity): self
    {
        return new self(true, $identity);
    }

    public static function refused(string $error): self
    {
        return new self(false, null, $error);
    }
}
