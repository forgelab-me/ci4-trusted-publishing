# Providers

A provider knows three things and nothing else: who signs the tokens, where the
signing keys live, and which claims carry the identity. Everything else —
fetching the keys, checking the signature, the issuer, the audience, the expiry
— is common and lives in `Verifier`.

```php
interface Provider
{
    public function name(): string;                        // 'github'
    public function issuer(): string;                      // exact `iss` value
    public function jwksUrl(): string;                     // where the keys are published
    public function identityFrom(array $claims): ?Identity;// claims → normalised identity
}
```

`Identity` is what the rest of the application sees, and it is the same shape
whatever signed the token:

| Field | GitHub Actions | GitLab CI |
|---|---|---|
| `provider` | `github` | `gitlab` |
| `repository` | `repository` — `owner/name` | the project path — `namespace/project` |
| `ownerId` | `repository_owner_id`, numeric | the numeric namespace id |
| `environment` | `environment`, empty when the job declared none | the deployment environment |
| `ref` | `ref` | `ref` |
| `workflow` | `job_workflow_ref`, with the `@ref` suffix stripped | `ci_config_ref_uri`, same stripping |
| `claims` | the verified token, verbatim | idem |

`workflow` names the pipeline definition that ran — not just the repository
and environment, but the specific file — so a trusted publisher row can pin to
`release.yml` and refuse a token minted by any other workflow in the same
repository. It is optional: leave the column empty or unset on a row and any
workflow satisfies it, same as `environment`.

`claims` is kept so an application can pin something neither of the
normalised fields carries — a tag pattern, a runner id, a custom claim a
self-hosted forge adds — without the package having to anticipate it.

## GitHub Actions

Enabled by default.

- Issuer: `https://token.actions.githubusercontent.com`
- Keys: `https://token.actions.githubusercontent.com/.well-known/jwks`
- The workflow needs `permissions: id-token: write`, and must request your
  audience explicitly.

## GitLab CI

PHP does not allow `new` in a property default, so an instance goes in your
config's constructor:

```php
use Forgelabme\TrustedPublishing\Providers\GithubActions;
use Forgelabme\TrustedPublishing\Providers\GitlabCi;

public function __construct()
{
    parent::__construct();

    $this->providers = [
        GithubActions::class,
        new GitlabCi(),                              // gitlab.com  → 'gitlab'
        new GitlabCi('https://gitlab.example.com'),  // self-hosted → 'gitlab:gitlab.example.com'
    ];
}
```

- Issuer and keys are per-installation: `{instance}` and
  `{instance}/oauth/discovery/keys`. That is why `GitlabCi` takes the instance
  URL as a constructor argument where `GithubActions` takes nothing. The URL
  must be `https://` — the keys are fetched from it — and anything else throws.
- Each instance is its own provider. `name()` is `gitlab` for gitlab.com and
  `gitlab:{host}` for any other, and that is what goes in a row's `provider`
  column, so a row says which instance it trusts. Two entries with the same
  name are a configuration error.
- The job requests its token by declaring
  `id_tokens: MY_TOKEN: {aud: https://updates.example.com}` in
  `.gitlab-ci.yml`, then reads it from the variable named there — there is no
  equivalent of GitHub's `$ACTIONS_ID_TOKEN_REQUEST_URL` dance.
- The identity is pinned on `namespace_id`, the numeric id of the project's
  own namespace (its group or subgroup, or the user), for the same reason
  `GithubActions` pins on `repository_owner_id`: see
  [security.md](security.md). It is the *immediate* namespace, so moving a
  project to another group changes it and the row must be updated.
- `workflow` is `ci_config_ref_uri` without its `@ref`, and that value
  **includes the host**: `gitlab.com/group/project//.gitlab-ci.yml`, not
  `.gitlab-ci.yml`. Copy it from a real token's claims.
- Protected environments are a paid GitLab feature. Without one, anybody who
  can push can declare `environment: production` in their own
  `.gitlab-ci.yml`, so on GitLab an `environment` pin only means something if
  that environment is protected. `claims['environment_protected']` carries
  whether it was.

Rows in your table already carry a `provider` column, and `PublisherMatcher`
compares it, so a GitLab run cannot satisfy a row that trusts a GitHub
repository. A row whose column is empty is taken to mean GitHub — it could only
ever have meant the one provider that existed then — and **not** "any": with a
second provider enabled, a wildcard would let it satisfy rows written for the
first. Pass `new PublisherMatcher(legacyProvider: '…')` if your first provider
was a different one, or fill the column in.

## Adding another provider

Any issuer publishing a JWKS works the same way — another forge, an internal
runner, a partner's CI. Two things to get right, both of which the tests here
already cover for GitHub and GitLab and should be repeated:

- the audience must be one **you** required, not the provider's default;
- the identifier pinned on must be numeric and not the path, for the reason in
  [security.md](security.md).

## Anything else

Any issuer publishing a JWKS works the same way — another forge, an internal
runner, a partner's CI. The only question worth answering before you add one is
whether its tokens name something that cannot be renamed away from you.
