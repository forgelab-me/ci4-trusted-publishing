# Integrating it

Everything below is the work of one afternoon, and none of it is guesswork:
each step says what to write, and why it is shaped that way.

The running example is an application that lets a workflow publish a release
for a *project*. Substitute your own noun — a feed, a site, a tenant — or drop
the subject entirely if the whole application is the subject.

---

## 1. Configure the audience

Copy the package config into your app and extend it:

```php
<?php
// app/Config/TrustedPublishing.php

declare(strict_types=1);

namespace Config;

use Forgelabme\TrustedPublishing\Config\TrustedPublishing as BaseConfig;
use Forgelabme\TrustedPublishing\Providers\GithubActions;

class TrustedPublishing extends BaseConfig
{
    // Null means base_url() without its trailing slash, which is normally right.
    public ?string $audience = null;

    public array $providers = [
        GithubActions::class,
    ];
}
```

The audience is what a workflow must ask for, and what you then require. It is
the single reason a token obtained for a *different* service cannot be replayed
against yours, so it is never left empty. Whatever you set here has to appear
verbatim in the workflow — display it on your admin screen, or people will
guess it wrong.

Removing a provider from `$providers` stops every token it signed from being
accepted, immediately. That is the off switch.

---

## 2. Create your trusted publishers table

This is yours, not the package's, so it keeps your foreign key and any column
your authorization needs.

```php
<?php
// app/Database/Migrations/2026-08-18-100000_CreateTrustedPublishersTable.php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateTrustedPublishersTable extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'project_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],

            // Who created the trust. The minted token belongs to this account,
            // so deleting it must revoke what it granted.
            'user_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],

            // 'github', 'gitlab', or 'gitlab:host' for a self-hosted instance.
            'provider'   => ['type' => 'VARCHAR', 'constraint' => 100, 'default' => 'github'],

            // owner/name for GitHub, namespace/path for GitLab.
            'repository' => ['type' => 'VARCHAR', 'constraint' => 255],

            // The numeric account or namespace id — see docs/security.md as to
            // why the name alone will not do.
            'repository_owner_id' => ['type' => 'VARCHAR', 'constraint' => 32],

            // Null accepts any run. Set it and a run outside that environment
            // is refused, which is how a protected environment's approval gets
            // between a push and a publish.
            'environment' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],

            // Null accepts any workflow in the repository. Set it to the
            // workflow's own path — 'owner/repo/.github/workflows/release.yml'
            // — and only that file may mint against this row. See
            // docs/security.md as to why this, unlike the owner id, needs
            // updating if the file is ever renamed.
            'workflow' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],

            'last_used_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at'   => ['type' => 'DATETIME'],
        ]);

        $this->forge->addKey('id', true);
        $this->forge->addKey('project_id');
        $this->forge->addForeignKey('project_id', 'projects', 'id', '', 'CASCADE');
        $this->forge->createTable('trusted_publishers');
    }

    public function down(): void
    {
        $this->forge->dropTable('trusted_publishers');
    }
}
```

`PublisherMatcher` expects `provider`, `repository`, `repository_owner_id`,
`environment` and `workflow`. Different names are fine — pass a map:

```php
new PublisherMatcher(['repository_owner_id' => 'owner_id']);
```

Add whatever else your authorization needs on the same row: a glob of package
ids the workflow may push, whether it may create new ones, which directories a
release may cover. The package never looks at those columns; your controller
does, right after the match.

---

## 3. Decide what a scope means

A scope is a string. Yours. Two rules make it work:

- **Name the subject in it**, so a credential cannot wander: `publish:my-app`,
  not `publish`. A token scoped to one project must be refused by another, and
  that check is a string comparison you write.
- **Grant the least it can be**, since this credential is reachable by anything
  running in that repository.

```php
private function scope(string $slug): string
{
    return 'publish:' . $slug;
}
```

---

## 4. Write the mint endpoint

One route, no filter: the credential presented here is an identity token, not
one of yours, so none of your token filters apply.

```php
// app/Config/Routes.php
$routes->post('api/(:segment)/publish/token', 'PublishController::mintToken/$1');
```

```php
<?php
// app/Controllers/PublishController.php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\ProjectModel;
use App\Models\TrustedPublisherModel;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Shield\Models\UserModel;
use Config\TrustedPublishing;
use Forgelabme\TrustedPublishing\PublisherMatcher;
use Forgelabme\TrustedPublishing\ScopedTokens;
use Forgelabme\TrustedPublishing\Verifier;

class PublishController extends BaseController
{
    private const TTL_MINUTES = 15;

    public function mintToken(string $slug): ResponseInterface
    {
        $project = (new ProjectModel())->findBySlug($slug);

        if (! $project) {
            return $this->fail(404, 'Project not found');
        }

        $verifier = config(TrustedPublishing::class)->verifier('github');
        $presented = Verifier::bearer($this->request->getHeaderLine('Authorization'));

        $result = $verifier->verify($presented);

        if (! $result->ok) {
            return $this->fail(401, $result->error);
        }

        $identity   = $result->identity;
        $publishers = new TrustedPublisherModel();

        $publisher = (new PublisherMatcher())->match(
            $publishers->forProject((int) $project['id']),
            $identity,
        );

        if ($publisher === null) {
            // Verbose on purpose: the caller already knows its own repository,
            // and guessing why a match failed is the most common way to waste
            // an afternoon on this.
            return $this->fail(403, sprintf(
                'No trusted publisher on "%s" matches %s (owner id %s%s).',
                $slug,
                $identity->repository,
                $identity->ownerId,
                $identity->environment !== '' ? ', environment ' . $identity->environment : '',
            ));
        }

        $user = (new UserModel())->find((int) $publisher['user_id']);

        if ($user === null) {
            return $this->fail(403, 'The account that trusted this publisher no longer exists.');
        }

        $scope = $this->scope($slug);

        // One token per run would otherwise pile up forever: Shield stops
        // honouring an expired token but never deletes it.
        ScopedTokens::purgeExpired($scope);

        $token = ScopedTokens::mint($user, $identity->describe(), [$scope], self::TTL_MINUTES);

        $publishers->touch((int) $publisher['id']);

        return $this->response->setJSON([
            'token'      => $token->raw_token,
            'expires_in' => self::TTL_MINUTES * 60,
            'scope'      => $scope,
        ]);
    }
}
```

The status codes are part of the contract, and a pipeline reads them:

| | |
|---|---|
| `401` | the identity token was refused — signature, issuer, audience, expiry |
| `403` | it verified, but no trusted publisher matches it |
| `404` | no such subject |
| `200` | here is a credential, and here is when it dies |

Your model supplies the candidates and nothing more:

```php
public function forProject(int $projectId): array
{
    return $this->where('project_id', $projectId)->orderBy('id', 'ASC')->findAll();
}
```

---

## 5. Accept the minted token later

The token is an ordinary Shield access token, so the endpoint it is used
against changes nothing about how it is checked.

**As a bearer token** — Shield's `tokens` filter, then your own scope check:

```php
$routes->post('api/(:segment)/releases', 'PublishController::upload/$1', ['filter' => 'tokens']);
```

```php
$user = auth()->user();

if ($user === null || ! $user->tokenCan($this->scope($slug))) {
    return $this->fail(403, 'This token is not scoped to publish on "' . $slug . '".');
}
```

**Under another header** — some clients insist on their own. NuGet's `dotnet
nuget push -k <key>` sends `X-NuGet-ApiKey`, so a filter reads it from there
and hands the value to Shield instead. The credential is the same; only its
envelope differs.

**Do not let this endpoint promote, publish-as-latest, or otherwise decide what
your users are served.** Uploading and promoting are different acts. A stolen
credential should be able to add something nobody is served yet, and no more.

---

## 6. The workflow

```yaml
permissions:
  contents: read
  id-token: write     # to mint the identity token, and nothing else

jobs:
  publish:
    runs-on: ubuntu-latest
    environment: release   # matches the trusted publisher, and gates the secrets
    steps:
      - uses: actions/checkout@v5

      - name: Exchange the GitHub identity for a publish token
        id: auth
        run: |
          set -eu
          # The audience is your server's URL. Requesting the default would let
          # a token minted for another service be replayed here.
          OIDC=$(curl -sS -H "Authorization: bearer $ACTIONS_ID_TOKEN_REQUEST_TOKEN" \
            "$ACTIONS_ID_TOKEN_REQUEST_URL&audience=https://updates.example.com" | jq -r .value)

          STATUS=$(curl -sS -X POST \
            -H "Authorization: Bearer $OIDC" \
            -o "$RUNNER_TEMP/mint.json" -w '%{http_code}' \
            https://updates.example.com/api/my-app/publish/token)

          if [ "$STATUS" != 200 ]; then
            echo "::error::the server refused to mint a token (HTTP $STATUS)"
            cat "$RUNNER_TEMP/mint.json"; echo
            exit 1
          fi

          TOKEN=$(jq -r .token < "$RUNNER_TEMP/mint.json")
          echo "::add-mask::$TOKEN"
          echo "token=$TOKEN" >> "$GITHUB_OUTPUT"

      - name: Publish
        run: |
          curl -sS --fail-with-body -X POST \
            -H "Authorization: Bearer ${{ steps.auth.outputs.token }}" \
            -F "zip_file=@release.zip" \
            https://updates.example.com/api/my-app/releases
```

Keep the status and the body apart, as above. Piping `curl` straight into `jq`
turns every refusal into a parse error and throws away the message that
explains it — and these endpoints answer with a message worth reading.

---

## 7. The admin screen

Three things belong on it, and the package supplies the data for all three:

```php
$tokens = ScopedTokens::withScope($scope);       // id, name, expires, expired, last_used_at
ScopedTokens::revoke($identityId, $scope);       // scope-checked: refuses ids from elsewhere
```

- **The audience**, displayed verbatim, because the workflow must repeat it.
- **The trusted publishers**, with the numeric owner id shown as stored —
  people paste the wrong one, and seeing it is how they notice.
- **The live tokens**, each with a revoke button. `withScope()` never returns a
  secret: `auth_identities.secret` holds a SHA-256, and a raw token exists only
  in the response that created it.

---

## 8. Test your integration

The verification path is testable without reaching GitHub: sign a token with a
key of your own and give the verifier a matching key set. `StaticJwks` exists
for that.

```php
use Forgelabme\TrustedPublishing\Jwks\CachedJwks;
use Forgelabme\TrustedPublishing\Jwks\StaticJwks;
use Forgelabme\TrustedPublishing\Providers\GithubActions;
use Forgelabme\TrustedPublishing\Verifier;

$verifier = new Verifier(new GithubActions(), 'https://updates.example.com', new StaticJwks($jwks));
```

To exercise your *endpoint* rather than the verifier, seed the same key set
into the cache the package would have filled, and let the real code path run:

```php
service('cache')->save(CachedJwks::cacheKey(new GithubActions()), $jwks, 60);
```

This package's own `tests/_support/SigningKey.php` builds the pair and the JWKS
in a dozen lines; copy it into your test suite.

Worth covering on your side, since none of it lives in the package:

- a token scoped to one subject is refused by another;
- the endpoint that *uses* the credential cannot promote or publish-as-latest;
- an unknown subject is a 404 before anything is verified.

---

## Checklist

- [ ] `app/Config/TrustedPublishing.php` exists and the audience is displayed somewhere an admin can copy it
- [ ] `trusted_publishers` migrated, with a cascade from whatever it hangs off
- [ ] The mint route carries **no** token filter
- [ ] The scope names its subject
- [ ] `purgeExpired()` is called when minting
- [ ] Rows that publish pin `workflow`, not just `repository` and `environment`
- [ ] The endpoint using the credential re-checks the scope with `tokenCan()`
- [ ] Uploading and promoting are separate acts
- [ ] The workflow requests your audience explicitly, and masks the minted token
