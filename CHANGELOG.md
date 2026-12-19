# Changelog

All notable changes to this package are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/).

## [Unreleased]

## [1.2.0]

### Changed

- **A trusted-publisher row with an empty `provider` now means GitHub, not any
  provider.** Configurable with `new PublisherMatcher(legacyProvider: '…')`.
  Once a second provider exists, the wildcard let it satisfy rows written for
  the first.
- `GitlabCi` instances are told apart by name — `gitlab` for gitlab.com,
  `gitlab:{host}` otherwise — and the constructor throws unless the URL is
  `https://`. `Config\TrustedPublishing` throws on two providers with the same
  name. The migration's `provider` column in the docs is widened to 100.
- `CachedJwks` no longer follows redirects when fetching keys.

### Fixed

- A workflow file name containing `@` (`release.yml@x.yml`) could pass for the
  shorter name once the ref was stripped; the cut is now at the last `@`.

## [1.1.0]

### Added

- **`Providers\GitlabCi`** — GitLab CI/CD, including self-hosted instances
  (the instance URL is a constructor argument, since issuer and JWKS are
  per-installation). `Config\TrustedPublishing::$providers` now accepts an
  already-built instance alongside a class name, which is what a provider
  taking a constructor argument requires.
- **`Identity::$workflow`**, normalised from `job_workflow_ref` (GitHub) or
  `ci_config_ref_uri` (GitLab) with the triggering ref stripped off, and a
  matching `workflow` column in `PublisherMatcher`. Optional, like
  `environment`: a row that sets it is refused by any other workflow file in
  the same repository; a row that leaves it empty accepts any. See
  [docs/security.md](docs/security.md#the-workflow).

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
