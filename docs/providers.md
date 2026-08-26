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

```php
use Forgelabme\TrustedPublishing\Providers\GitlabCi;

public array $providers = [
    new GitlabCi(),                                    // gitlab.com
    new GitlabCi('https://gitlab.example.com'),        // a self-hosted instance
];
```

- Issuer and keys are per-installation: `{instance}` and
  `{instance}/oauth/discovery/keys`. That is why `GitlabCi` takes the instance
  URL as a constructor argument where `GithubActions` takes nothing.
- The job requests its token by declaring
  `id_tokens: MY_TOKEN: {aud: https://updates.example.com}` in
  `.gitlab-ci.yml`, then reads it from the variable named there — there is no
  equivalent of GitHub's `$ACTIONS_ID_TOKEN_REQUEST_URL` dance.
- The identity is pinned on `namespace_id`, the numeric id of the top-level
  group or user namespace, for the same reason `GithubActions` pins on
  `repository_owner_id`: see [security.md](security.md).

Rows in your table already carry a `provider` column, and `PublisherMatcher`
compares it, so a GitLab run cannot satisfy a row that trusts a GitHub
repository. Rows written before the column meant anything are treated as
matching any provider — they could only ever have meant the one provider that
existed then.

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
