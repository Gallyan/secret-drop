import { execFileSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';

/** Owner of the secrets shown on the admin dashboard; its rows are removed after the run. */
export const OWNER_EMAIL = 'a11y-owner@example.test';

function tinker(php) {
    execFileSync('php', ['artisan', 'tinker', '--execute', php], { stdio: 'pipe' });
}

/**
 * Seeds, through the factories, the database the test server reads (the one of `.env`),
 * and returns a fresh magic link token. Admin: six secrets in different states, one more than a page holds.
 */
export function issueMagicLink(area) {
    const token = randomBytes(32).toString('hex');

    if (area === 'superadmin') {
        tinker(`App\\Models\\MagicLink::factory()->superAdmin()->withToken('${token}')->valid()->create();`);

        return token;
    }

    tinker([
        `App\\Models\\Secret::factory()->count(4)->text()->withCreatorEmail('${OWNER_EMAIL}')->create();`,
        `App\\Models\\Secret::factory()->text()->withCreatorEmail('${OWNER_EMAIL}')->read(1)->create();`,
        `App\\Models\\Secret::factory()->file()->withCreatorEmail('${OWNER_EMAIL}')->revoked()->create();`,
        `App\\Models\\MagicLink::factory()->forEmail('${OWNER_EMAIL}')->withToken('${token}')->valid()->create();`,
    ].join(' '));

    return token;
}

/** Removes what issueMagicLink() created, so a run leaves the development database as it found it. */
export function removeSeededRows(tokens) {
    const hashes = tokens.map((token) => `app(App\\Services\\TokenService::class)->hashToken('${token}')`).join(', ');

    tinker([
        `App\\Models\\Secret::where('creator_email_hash', App\\Models\\MagicLink::hashEmail('${OWNER_EMAIL}'))->delete();`,
        `App\\Models\\MagicLink::whereIn('token_hash', [${hashes}])->delete();`,
    ].join(' '));
}
