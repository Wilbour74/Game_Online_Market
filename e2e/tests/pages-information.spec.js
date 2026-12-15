import { expect, test } from '@playwright/test';

// spec: e2e/specs/pages-information.md
// seed: e2e/tests/seed.spec.js
// Pages statiques publiques, sans donnée du seeder.

test.describe('Pages d’information', () => {
    test('Les guides d’activation changent de launcher et un launcher inconnu donne une 404', async ({ page }) => {
        // 1. Visiteur. Aller sur /activation/steam.
        await page.goto('/activation/steam');
        await expect(page).toHaveTitle('Activer une clé sur Steam - ggdeals');
        await expect(page.getByRole('heading', { level: 1, name: 'Activer une clé sur Steam' })).toBeVisible();

        const main = page.getByRole('main');
        const launchers = main.getByRole('navigation', { name: 'Guides par launcher' });
        for (const name of ['Steam', 'Epic Games', 'GOG', 'EA app', 'Ubisoft Connect']) {
            await expect(launchers.getByRole('link', { name })).toBeVisible();
        }

        const steps = main.getByRole('list', { name: 'Étapes d’activation sur Steam' }).getByRole('listitem');
        await expect(steps).toHaveCount(5);
        await expect(steps.first()).toContainText('Étape 1 : Ouvre Steam');
        await expect(steps.last()).toContainText('Étape 5 : Installe le jeu');
        await expect(main.getByRole('link', { name: 'Retour au catalogue' })).toBeVisible();

        // 2. Dans la zone principale, cliquer sur le lien « Epic Games ».
        await main.getByRole('link', { name: 'Epic Games' }).click();
        await expect(page).toHaveURL(/\/activation\/epic$/);
        await expect(page).toHaveTitle('Activer une clé sur Epic Games - ggdeals');

        // 3. Aller sur /activation/xyz.
        const response = await page.goto('/activation/xyz');
        expect(response.status()).toBe(404);
        await expect(page).toHaveTitle('Page introuvable - ggdeals');
        await expect(page.getByRole('heading', { level: 1, name: 'Page introuvable' })).toBeVisible();
    });

    test('Les pages Garantie et CGV sont accessibles depuis le pied de page', async ({ page }) => {
        const footer = page.getByRole('navigation', { name: 'Pied de page' });

        // 1. Aller sur / puis cliquer sur « Garantie ggdeals » du pied de page.
        await page.goto('/');
        await footer.getByRole('link', { name: 'Garantie ggdeals' }).click();
        await expect(page).toHaveURL(/\/garantie$/);
        await expect(page).toHaveTitle('Garantie ggdeals - ggdeals');
        await expect(page.getByRole('heading', { level: 1, name: 'La garantie ggdeals' })).toBeVisible();

        for (const name of ['Ce qui est couvert', 'Ce qui n’est pas couvert', 'Les délais', 'Comment signaler une clé']) {
            await expect(page.getByRole('heading', { level: 2, name })).toBeVisible();
        }

        const main = page.getByRole('main');
        await expect(main.getByRole('link', { name: 'Se connecter' })).toHaveAttribute('href', /\/login$/);
        await expect(main.getByRole('link', { name: 'Guides d’activation' })).toHaveAttribute('href', /\/activation\/steam$/);

        // 2. Cliquer sur le lien « CGV » du pied de page.
        await footer.getByRole('link', { name: 'CGV' }).click();
        await expect(page).toHaveURL(/\/cgv$/);
        await expect(page).toHaveTitle('Conditions générales de vente - ggdeals');
        await expect(page.getByRole('heading', { level: 1, name: 'Conditions générales de vente' })).toBeVisible();

        const sections = [
            'Sommaire',
            '1. Objet et éditeur',
            '2. Le rôle de ggdeals',
            '3. Ton compte',
            '4. Prix et frais de service',
            '5. Commande et paiement',
            '6. Livraison des clés',
            '15. Droit applicable et modifications',
        ];
        for (const name of sections) {
            await expect(page.getByRole('heading', { level: 2, name })).toBeVisible();
        }
    });
});
