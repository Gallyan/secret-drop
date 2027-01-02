# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Goal

**Secret-drop** is a zero-knowledge secret/file sharing application. The server NEVER sees plaintext secrets.

### Core Principles (non-negotiable)

- **Client-side encryption**: Browser generates key and encrypts using WebCrypto API
- **Server stores only**: ciphertext + iv + salt + metadata (never the key, never plaintext)
- **Key transmission**: Via URL fragment (`#...`) which is never sent to server
- **Algorithms**: AES-256-GCM for encryption, PBKDF2 for optional passphrase derivation
- **Encoding**: Base64URL for ciphertext, iv, salt

### Features

- Create encrypted secret (text or file) with expiration, single-use option, max views
- Share via link with key in fragment: `https://host/s/{token}#{key_material}`
- Read page fetches ciphertext, JS decrypts locally using key from `location.hash`
- Admin access without accounts: magic link email flow
- Revocation, expiration extension, read tracking (first_read_at, read_count)
- Email sending with responsive templates (DKIM via infra)
- Optional: passphrase protection, split mode (link + key separate), PGP for email

### Data Model

- `secrets` (UUID key): token (unique), type (text|file), cipher_meta (JSON), ciphertext or file_path, max_views, read_count, fetch_count, first_read_at, last_read_at, expire_at, revoked_at, creator_email_hash (nullable), timestamps
- `magic_links` (UUID key): email_hash, token_hash (unique), expire_at, used_at, timestamps. Not tied to a secret.

Admin access works by email, not per secret. The owner enters their email; if secrets exist with that `creator_email_hash`, a magic link is sent. Opening it lists all their secrets. Email hashes are HMAC-SHA256 with a pepper (`MagicLink::hashEmail`). Superadmin links use the `superadmin` marker as email_hash and are sent only to `app.super_admin_email`. A used link opens a session with a sliding expiry (`secrets.admin_session_ttl`, `secrets.super_admin_session_ttl`).

### Security Constraints

- XSS is critical (would compromise secrets) → strict CSP already in place
- Tokens must be >= 128 bits, non-guessable
- Never log: full URLs, tokens, magic link tokens, ciphertext
- Rate limiting on creation and admin access

## Development Commands

```bash
# Initial setup (install deps, generate key, migrate, build assets)
composer setup

# Development server with concurrent processes (Laravel, queue, pail logs, Vite)
composer dev

# Demo data: 28 secrets in every state owned by demo@example.com, magic links, 90 days of stats_daily
php artisan db:seed
# Fuller statistics (pageviews, devices, bots, referrers, errors…) for the superadmin dashboard
php artisan db:seed --class=StatsSeeder

# Run tests
composer test

# Mutation testing of app/Support and app/Logging (Infection, Xdebug loaded on the fly, about 4 min; not in CI)
composer mutation

# Run a single test
php artisan test --filter=TestClassName
php artisan test tests/Feature/ExampleTest.php

# Build frontend assets
npm run build
npm run dev

# Accessibility (axe in Chromium, starts artisan serve on port 8765; seeds and removes its own rows in the .env database)
npm run test:a11y
```

## Architecture

### Stack

- Laravel 13 with PHP 8.5+
- Alpine.js 3.17 (CSP build) + Tailwind CSS 4.3 + Vite
- PostgreSQL 17 (tests on the local `secret_drop_test` database)

### Security Layer

This project has a security-first architecture with custom middleware and logging:

**Middleware** (`app/Http/Middleware/`):

- `ForceHttps` - Redirects to HTTPS and forces scheme in production
- `SecurityHeaders` - Adds CSP, HSTS, X-Frame-Options, and other security headers

**CSP Nonce System**:

- Nonce generated as singleton in `AppServiceProvider`
- Helper function `csp_nonce()` in `app/helpers.php`
- Blade directive `@nonce` for inline scripts/styles
- Vite configured to use CSP nonce automatically

**Log Sanitization** (`app/Logging/SanitizeProcessor.php`):

- Custom Monolog processor that redacts sensitive data (passwords, tokens, API keys, SSN, etc.)
- Applied to all logging channels via `config/logging.php`

### Admin and Stats

- `admin.session:{area},{page|json}` middleware (`EnsureAdminSession`) guards every admin and superadmin route that needs a session. `AdminArea` holds what differs between the two areas.
- `MagicLinkAccessService` runs the magic link flow shared by both controllers (verify, logout). Each controller decides who may receive a link. `HoneypotService` catches bots on the public forms (secret creation, both access forms).
- Stats: `StatsCollectorService` writes the counters; `App\Services\Stats` reads them by domain (`SecretActivityStats`, `AudienceStats`, `ErrorStats`, `SystemHealthStats`, helpers in the `QueriesStatsTables` trait) and `SuperAdminDashboardStats` assembles them for the superadmin dashboard. Metric names live in `App\Support\StatsMetrics`.
- `App\Actions\CreateSecret` stores a new secret (quota, upload budget, storage, creation stats).
- Operator monitoring: `operator:digest` mails the super admin, at 07:00, the previous day's 5xx errors and failed scheduled tasks (recorded by `ScheduledTaskFailures` through `onFailure`), only when there are some. `ServerErrorAlert` also mails them right away on an HTTP 5xx (from `TrackHttpErrors`, at most once an hour, never for the deployment maintenance page). `OPERATOR_ALERTS_ENABLED=false` silences all three, `storage:check` included.

### Stats tables

The ten `stats_*` tables have no Eloquent model on purpose: each row is a daily counter, written by an `upsert` that adds to `count` (`CounterExpression::addTo`), so concurrent requests never lose an increment. Every table has a `date` column and a unique key made of `date` and the columns that identify the counter; `stats:prune` deletes rows older than 400 days (`--days` to change it). No row holds an IP, a token or a URL with its query string.

| Table | Unique key after `date` | Written by | Read by |
|---|---|---|---|
| `stats_daily` | `metric` (names in `StatsMetrics`) | `StatsCollectorService` (also for `TrackHttpErrors`) | `SecretActivityStats`, `ErrorStats` |
| `stats_heatmap` | `day_of_week`, `hour`, `metric` | `StatsCollectorService::incrementHeatmap` | `SecretActivityStats` |
| `stats_pageviews` | `page`, `is_bot`, `hour` (UTC), `country` (from `Accept-Language`), `locale` | `PageviewService` | `AudienceStats` |
| `stats_local_hours` | `local_hour` (visitor's clock, humans only) | `PageviewService` | `AudienceStats` |
| `stats_devices` | `device_type` (humans only) | `PageviewService` | `AudienceStats` |
| `stats_bots` | `bot_name` (`UserAgentClassifier`) | `PageviewService` | `AudienceStats` |
| `stats_referrers` | `referrer_domain` (`(direct)` or an AI app marker), `is_bot` | `PageviewService` | `AudienceStats` |
| `stats_error_routes` | `status`, `route` (`unknown` before routing, e.g. the maintenance page) | `TrackHttpErrors` through `StatsCollectorService` | `ErrorStats`, `operator:digest` |
| `stats_not_found_paths` | `path` (template from `NotFoundPath`, tokens masked) | `TrackHttpErrors` through `StatsCollectorService` | `ErrorStats` |
| `stats_response_times` | `route_group`, `bucket` (upper bound in ms) | `TrackResponseTime` | `ErrorStats` |

### Key Files

- `app/helpers.php` - Global helper functions (autoloaded via composer)
- `app/Providers/AppServiceProvider.php` - CSP nonce registration and Blade/Vite configuration

===

<laravel-boost-guidelines>
=== foundation rules ===

- This is a Laravel application on PHP 8.5. Use the APIs of each package's installed major version.
- Do not add base folders, change dependencies, or create documentation files without approval.

=== boost rules ===

- Use `search-docs` before changes that depend on Laravel ecosystem APIs (not copy-only edits), and reuse results already in context. Use several broad topic queries without package names.
- If `.ai/rules` exists, you MUST read @.ai/rules/index.md, every rule file matching the paths in scope, and `grep -rin` hits in `.ai/rules` before planning or editing.
- Run Artisan commands as `php artisan <command> --no-interaction`.
- Do not create records with tinker without approval.

=== php rules ===

- Use TitleCase for Enum keys: `FavoritePerson`.
- Prefer PHPDoc blocks with array shapes over inline comments.

=== tests rules ===

- Add or update tests for behavior changes (not copy or styling) covering the change and its failure modes, and run them.

=== laravel/core rules ===

- Create files with `php artisan make:` commands.
- To apply or verify a migration, run `php artisan migrate`. Run `migrate:fresh`, `migrate:refresh`, `migrate:reset`, or `db:wipe` only when the user asks, because they drop every table.

- When creating models, create factories and seeders for them too and ask the user what else they need.

- For APIs, use Eloquent API Resources and versioning unless existing routes don't.

=== laravel/v13 rules ===

# Laravel 13

- Use `search-docs` for version-specific Laravel documentation and code examples before changes that depend on Laravel APIs or behavior.
- This project uses the streamlined Laravel 11+ structure: register middleware, exceptions, and routing in `bootstrap/app.php` and service providers in `bootstrap/providers.php`. There is no `app/Http/Kernel.php` or `app/Console/Kernel.php`, and commands in `app/Console/Commands/` auto-register.

## Database

- When modifying a column, the migration must include all of the attributes that were previously defined on the column. Otherwise, they will be dropped and lost.

- Laravel allows limiting eagerly loaded records natively, without external packages: `$query->latest()->limit(10);`.

### Models

- Casts can and likely should be set in a `casts()` method on a model rather than the `$casts` property. Follow existing conventions from other models.

=== pint/core rules ===

- After modifying PHP files, run `vendor/bin/pint --dirty --format agent` to fix formatting.

=== phpunit/core rules ===

- Create tests with `php artisan make:test --phpunit {name}`. Run only the affected tests with `php artisan test --compact` and a path or `--filter`.

</laravel-boost-guidelines>
