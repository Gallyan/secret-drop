# Security Policy

## Supported versions

Secret Drop has no versioned releases. I fix security issues on `main`, so check that yours is still there before you report it.

## Reporting a vulnerability

**Do not open a public issue, discussion or pull request for a security problem.**

[Report it privately on GitHub](https://github.com/Gallyan/secret-drop/security/advisories/new). Without a GitHub account, write to the contact address in [security.txt](https://secret.orsal.fr/.well-known/security.txt).

Write in English or French, and include:

- what an attacker could do, and under which conditions
- the steps to reproduce the issue, or a proof of concept
- the commit you tested, and your browser for a client-side issue

Use a test secret in your report, never a real one or a link that opens it.

## Scope

Secret Drop encrypts secrets in the browser so that the server cannot read them. The most serious issues break that guarantee:

- the encryption key, the passphrase or the plaintext reaches the server, its logs or a third party
- an attacker runs a script in the page (XSS) or gets around the Content Security Policy
- the encryption, the key derivation or the random values have a flaw

I also want to hear about ways to:

- read a secret after its owner revoked it, or past its expiration date or read limit
- guess a secret link or a magic link, or open an admin page without access
- find tokens, magic links or ciphertext in the logs
- get around the rate limits or the storage quotas

Out of scope:

- a link sent to the wrong person, or a compromised browser or device
- volumetric denial of service, spam and social engineering
- scanner reports that show no impact
- a vulnerable dependency whose flaw cannot be reached through Secret Drop (report it upstream)

## Testing

Test on a local copy, which you can set up with the [quick start](README.md#quick-start). Keep automated scans, load tests and attempts to read other people's secrets away from the public site.
