# Changelog

All notable changes to this package are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/).

## [1.0.0]

### Added

- First cut, extracted from two applications that had each grown their own copy
  of it: `ci4-update-server` and `pepite`.

  - **`Verifier`** — checks a CI identity token: signature against the
    provider's published keys with each key pinned to its declared algorithm,
    issuer, audience, and the claims that identify a repository.
  - **`Providers\GithubActions`**, behind a `Provider` interface, so GitLab CI
    and anything else publishing a JWKS can follow without touching the
    verification path.
  - **`Identity`** — the normalised result, identical whatever signed the
    token, with the verified claims kept verbatim alongside.
  - **`PublisherMatcher`** — compares an identity against candidate rows the
    host application supplies from its own table: owner id exactly, repository
    without regard to case, environment required when configured, provider
    checked when the row names one.
  - **`ScopedTokens`** — mint, list, revoke and purge Shield access tokens by
    scope, including the purge of expired ones that Shield does not do.
  - **`Jwks\CachedJwks`** and **`Jwks\StaticJwks`** — fetch-and-cache for
    production, a fixed key set for tests and pinned installs.

  The package owns identity; the host application owns authorization, its own
  table, and what a scope permits. See [docs/integration.md](docs/integration.md).
