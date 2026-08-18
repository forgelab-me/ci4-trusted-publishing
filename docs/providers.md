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
| `claims` | the verified token, verbatim | idem |

`claims` is kept so an application can pin something the normalised fields do
not carry — a tag pattern, a workflow file, a runner id — without the package
having to anticipate it.

## GitHub Actions

Enabled by default.

- Issuer: `https://token.actions.githubusercontent.com`
- Keys: `https://token.actions.githubusercontent.com/.well-known/jwks`
- The workflow needs `permissions: id-token: write`, and must request your
  audience explicitly.

## Adding GitLab CI

Not implemented yet — deliberately, since implementing it half-right is worse
than not implementing it. What it takes:

1. **Confirm the claim names and the issuer against GitLab's own documentation
   for the version you run.** Self-hosted instances issue tokens under their
   own hostname, so both the issuer and the JWKS URL are per-installation, not
   constants. That alone means `GitlabCi` takes the instance URL as a
   constructor argument where `GithubActions` takes nothing.

2. Write the class:

```php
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
        // Map GitLab's claims onto the same three fields, then return null when
        // the ones that identify a repository are missing.
    }
}
```

3. Add it to `$providers` in your config. Rows in your table already carry a
   `provider` column, and `PublisherMatcher` compares it, so a GitLab run
   cannot satisfy a row that trusts a GitHub repository. Rows written before
   the column meant anything are treated as matching any provider — they could
   only ever have meant the one provider that existed then.

4. Two things to get right, both of which the tests here already cover for
   GitHub and should be repeated:
   - the audience must be one **you** required, not GitLab's default;
   - the identifier pinned on must be numeric and not the path, for the reason
     in [security.md](security.md).

## Anything else

Any issuer publishing a JWKS works the same way — another forge, an internal
runner, a partner's CI. The only question worth answering before you add one is
whether its tokens name something that cannot be renamed away from you.
