import { defineConfig, devices } from '@playwright/test';

const port = Number(process.env.A11Y_PORT ?? 8765);
const baseURL = `http://127.0.0.1:${port}`;

export default defineConfig({
    testDir: 'tests/a11y',
    fullyParallel: true,
    forbidOnly: !!process.env.CI,
    reporter: process.env.CI ? 'github' : 'list',
    use: {
        baseURL,
        ...devices['Desktop Chrome'],
    },
    webServer: {
        command: `php artisan serve --host=127.0.0.1 --port=${port} --no-reload`,
        url: `${baseURL}/up`,
        reuseExistingServer: !process.env.CI,
        timeout: 60_000,
        env: { APP_URL: baseURL },
    },
});
