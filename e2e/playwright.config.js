import { defineConfig, devices } from '@playwright/test';
import path from 'node:path';

const root = path.resolve(import.meta.dirname, '..');
const port = 8100;
const baseURL = `http://127.0.0.1:${port}`;

export default defineConfig({
    testDir: './tests',
    forbidOnly: Boolean(process.env.CI),
    retries: process.env.CI ? 1 : 0,
    // `artisan serve` et SQLite : une requête à la fois.
    workers: 1,
    reporter: [['list'], ['html', { open: 'never' }]],
    use: {
        baseURL,
        locale: 'fr-FR',
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
    },
    projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'] } }],
    // L'app tourne sur sa propre base SQLite, recréée à chaque lancement : ni
    // Docker, ni la base de développement. `--no-reload` est indispensable, sans
    // lui `artisan serve` ignore les variables ci-dessous et relit `.env`.
    webServer: {
        command: [
            `php -r "touch('database/e2e.sqlite');"`,
            'php artisan migrate:fresh --force --seed --seeder=E2eSeeder',
            `php artisan serve --host=127.0.0.1 --port=${port} --no-reload`,
        ].join(' && '),
        cwd: root,
        url: `${baseURL}/up`,
        timeout: 120_000,
        // Jamais un serveur déjà lancé : il pourrait servir une autre base.
        reuseExistingServer: false,
        env: {
            // Une config en cache ferait ignorer DB_* et viderait la vraie base.
            APP_CONFIG_CACHE: path.join(root, 'storage/framework/e2e-config.php'),
            APP_ENV: 'testing',
            APP_URL: baseURL,
            DB_CONNECTION: 'sqlite',
            DB_DATABASE: path.join(root, 'database/e2e.sqlite'),
            DB_URL: '',
            CACHE_STORE: 'database',
            SESSION_DRIVER: 'database',
            QUEUE_CONNECTION: 'sync',
            MAIL_MAILER: 'array',
            SENTRY_LARAVEL_DSN: '',
            UMAMI_WEBSITE_ID: '',
        },
    },
});
