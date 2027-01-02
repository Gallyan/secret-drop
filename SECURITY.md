# Security Policy

## Supported versions

Secret Drop has no versioned releases. Security fixes land on the `main` branch, so please check that the issue still exists there before reporting it.

## Reporting a vulnerability

**Please do not open a public issue, discussion or pull request for a security problem.**

Report it privately through GitHub: [Report a vulnerability](https://github.com/Gallyan/secret-drop/security/advisories/new).

If you don't have a GitHub account, write to the contact address in [security.txt](https://secret.orsal.fr/.well-known/security.txt).

Reports in English or French are welcome. Please include:

- what an attacker could do, and under which conditions
- the steps to reproduce the issue, or a proof of concept
- the affected commit, and the browser if the issue is on the client side

Never include a real secret or a working link to one: create a test secret instead.

## Scope

The server must never be able to read a secret. Anything that breaks this promise matters most:

- the encryption key, the passphrase or the plaintext reaching the server, its logs or a third party
- cross-site scripting (XSS) or a way around the Content Security Policy
- a flaw in the encryption, the key derivation or the random values they rely on

These are in scope too:

- reading a secret after it was revoked, expired or reached its read limit
- guessing secret links or magic links, or bypassing the access control of the admin pages
- tokens, magic links or ciphertext written to the logs
- getting around the rate limits or the storage quotas

Out of scope:

- a link shared with the wrong person, or a compromised browser or device
- volumetric denial of service, spam and social engineering
- scanner reports without a demonstrated impact
- vulnerabilities in a dependency that Secret Drop does not expose (please report them upstream)

## Testing

Please test on your own local copy: the [README](README.md#quick-start) explains how to start one. Do not run automated scans or load tests against the public site, and do not try to access other people's secrets.
