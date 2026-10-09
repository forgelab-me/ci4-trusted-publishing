# Security

Each check below exists because of a specific way this goes wrong. They are
cheap to keep and expensive to rediscover.

## The signature, pinned per key

Tokens are decoded with `JWK::parseKeySet()`, which pins every key to the
algorithm its own JWKS entry declares. The algorithm named in the token's
header is never trusted. That single choice closes off `alg: none` and the
RSA/HMAC confusion family, where a token asking to be verified as HMAC gets
checked against a public key that anybody can read.

## The issuer

A valid signature from the wrong authority is not a valid token. `iss` must
equal the provider's issuer exactly. For self-hosted forges the issuer is the
instance's own URL, which is why a provider that supports them takes the
instance as a parameter rather than a constant.

## The audience — replay

CI systems will mint an identity token for whatever audience a workflow asks
for, including their default. If your application accepted the default, then
**any** workflow that obtained a token for *any* other service could present it
here. So the workflow must request your URL, and the verifier requires it.

This is the check people are most tempted to relax when a pipeline fails. It is
the one that must not be relaxed.

## The owner id, not the name

Trust is pinned on the numeric account or namespace id, and the repository name
is only a second condition. A name can be renamed, or released and then claimed
by somebody else; a numeric id is never reassigned. Pinning on the name alone
means losing the name loses the project — to whoever picked it up.

Names are compared case-insensitively, because both GitHub and GitLab treat
them that way. Ids are compared exactly, with `hash_equals`.

## The environment

An `environment` on a trusted publisher row is a requirement, not a hint: a run
that declares a different one, or none, is refused. This is what lets a
*protected* environment's approval stand between pushing a commit and
publishing — and it is the only thing that helps when the release signing key
also lives in CI, since trusted publishing secures the upload credential, not
your signing key.

Pair it with a deployment restriction on tags, or the protection only applies
to whoever remembers to use it.

## The workflow

An `environment` narrows *where* a run is allowed to come from; `workflow`
narrows *which file* is allowed to run there. Without it, trusting a repository
and an environment trusts every workflow file in that repository that can
target it — including one added later, by a contributor with write access but
no business minting a publish credential.

What it does **not** do is vouch for that file's contents. The ref is stripped
from the pin on purpose, so anyone who can push a branch editing `release.yml`
still matches it. On its own it is a convenience; it becomes a control when
paired with a protected environment (so the edited file cannot reach the
secrets without approval) and rules that restrict who may change the file. On
GitLab, where a project has one top-level pipeline file, it adds little more
than a guard against a renamed config.

Pinning it is optional and, unlike the owner id, not free: a workflow's path
changes when the file is renamed or moved, so a row pinning one has to be
updated alongside it. The cut between file and ref is at the last `@`, so a
file named `release.yml@x.yml` cannot pass for `release.yml`.

## Rows with no provider

A row with an empty `provider` is taken to mean GitHub (configurable through
`legacyProvider`), never "any". It once matched everything, which was harmless
while only one provider existed; with a second, whoever controls it — notably
a self-hosted instance and its signing keys — could mint a numeric owner id and
repository name that satisfy every old row. Fill the column in when you add a
provider.

## Short lives, and what that is worth

Minted tokens are meant to last minutes. A pipeline log, a cached artefact or a
shoulder-surfed screen then yields something already dead. It does not help
against an attacker who is *in* the pipeline while it runs — nothing does, at
that point, which is why the endpoint using the credential should be able to
add and not to promote.

## Expired is not revoked

Shield refuses an expired token but never deletes the row. With trusted
publishing minting one per run, an admin screen fills with dead entries and the
long-lived tokens worth revoking get lost among them. `ScopedTokens::purgeExpired()`
is meant to be called when minting — that is where the growth happens.

Revocation is a delete, and `revoke()` refuses an id that does not carry the
scope you passed. Without that check, an id from a form post could revoke any
access token in the system from a screen with no business touching it.

## What is stored, and what is not

`auth_identities.secret` holds a SHA-256 of the token. The raw token exists
exactly once, in the response that created it — `withScope()` never returns it,
and nothing can recover it. Scopes live serialised in `extra`; this package
unserialises them with `allowed_classes => false`, even though Shield wrote
them itself.

## Error messages

Refusals say what was presented and what was expected. That is deliberate: the
caller already knows its own repository, its own environment and the audience
it asked for, so naming them tells an attacker nothing while saving an honest
maintainer an afternoon. Nothing in these messages reveals a stored secret, an
owner id they did not send, or whether a given subject exists — check the last
one in your own controller, where the 404 is decided.
