import { expect, test } from '@playwright/test';
import { inscrire } from './comptes.js';

// spec: e2e/specs/commandes-et-acces.md
// seed: e2e/tests/seed.spec.js
// États vides de l'espace acheteur et refus d'accès par rôle.

test.describe('Commandes et accès', () => {
    test('Un acheteur neuf voit ses commandes et signalements vides', async ({ page }) => {
        // 1. Créer un compte via /register (adresse unique), puis cliquer sur « Mes commandes ».
        await inscrire(page, 'acces');
        const menu = page.getByRole('navigation', { name: 'Espace personnel' });
        await menu.getByRole('link', { name: 'Mes commandes' }).click();
        await expect(page).toHaveURL(/\/profile\/orders$/);
        await expect(page).toHaveTitle('Mes commandes - ggdeals');

        const main = page.getByRole('main');
        await expect(main.getByRole('heading', { level: 1, name: 'Mes commandes' })).toBeVisible();

        const filtre = main.getByLabel('Filtrer par statut');
        await expect(filtre.getByRole('option')).toHaveText(['Tous les statuts', 'Payée', 'En attente de paiement', 'Expirée']);
        await expect(filtre).toHaveValue('');
        await expect(filtre.getByRole('option', { name: 'Tous les statuts' })).toHaveJSProperty('selected', true);
        await expect(main.getByText('Aucune commande', { exact: true })).toBeVisible();
        await expect(main.getByText('Tes commandes apparaîtront ici.')).toBeVisible();

        // 2. Choisir « Payée » dans « Filtrer par statut ».
        await filtre.selectOption({ label: 'Payée' });
        await expect(page).toHaveURL(/status=paid/);
        await expect(main.getByText('Aucune commande', { exact: true })).toBeVisible();
        await expect(main.getByText('Aucune commande ne correspond à ce statut.')).toBeVisible();

        // 3. Cliquer sur « Mes signalements » dans le menu.
        await menu.getByRole('link', { name: 'Mes signalements' }).click();
        await expect(page).toHaveURL(/\/profile\/reports$/);
        await expect(page).toHaveTitle('Mes signalements - ggdeals');
        await expect(main.getByRole('heading', { level: 1, name: 'Mes signalements' })).toBeVisible();
        await expect(main.getByText('Les clés que tu as signalées, avec la réponse du vendeur.')).toBeVisible();
        await expect(main.getByText('Aucun signalement', { exact: true })).toBeVisible();
        await expect(main.getByText('Si une clé ne marche pas, signale-la depuis ta commande, dans le délai de garantie.')).toBeVisible();
        await expect(main.getByRole('link', { name: 'Voir mes commandes' })).toHaveAttribute('href', /\/profile\/orders$/);
        await expect(main.getByRole('link', { name: 'Garantie ggdeals' })).toHaveAttribute('href', /\/garantie$/);

        // 4. Cliquer sur « Voir mes commandes ».
        await main.getByRole('link', { name: 'Voir mes commandes' }).click();
        await expect(page).toHaveURL(/\/profile\/orders$/);
        await expect(main.getByText('Aucune commande', { exact: true })).toBeVisible();
    });

    test('Un acheteur est refusé sur /admin et /seller/keys, un visiteur est renvoyé vers la connexion', async ({ page }) => {
        // 1. Visiteur non connecté : /admin puis /seller/keys.
        await page.goto('/admin');
        await expect(page).toHaveURL(/\/login$/);
        await page.goto('/seller/keys');
        await expect(page).toHaveURL(/\/login$/);

        // 2. Session vierge, création d'un compte acheteur, puis /admin.
        await page.context().clearCookies();
        await inscrire(page, 'acces');
        const reponse = await page.goto('/admin');
        expect(reponse.status()).toBe(403);
        await expect(page).toHaveTitle('Accès refusé - ggdeals');

        const main = page.getByRole('main');
        await expect(main.getByText('Erreur 403')).toBeVisible();
        await expect(main.getByRole('heading', { level: 1, name: 'Accès refusé' })).toBeVisible();
        await expect(main.getByText('Ton compte n\'a pas accès à cette page.')).toBeVisible();
        await expect(main.getByRole('link', { name: 'Retour à l\'accueil' })).toHaveAttribute('href', /\/$/);
        await expect(main.getByRole('link', { name: 'Mon compte' })).toHaveAttribute('href', /\/profile$/);

        // 3. Aller sur /seller/keys.
        await page.goto('/seller/keys');
        await expect(page).toHaveTitle('Accès refusé - ggdeals');
        await expect(main.getByRole('heading', { level: 1, name: 'Accès refusé' })).toBeVisible();

        // 4. Cliquer sur « Mon compte ».
        await main.getByRole('link', { name: 'Mon compte' }).click();
        await expect(page).toHaveURL(/\/profile$/);
        await expect(page).toHaveTitle('Mon profil - ggdeals');
    });

    test('Une adresse inexistante affiche la page 404', async ({ page }) => {
        // 1. Visiteur. Aller sur /page-inexistante.
        const reponse = await page.goto('/page-inexistante');
        expect(reponse.status()).toBe(404);
        await expect(page).toHaveTitle('Page introuvable - ggdeals');

        const main = page.getByRole('main');
        await expect(main.getByText('Erreur 404')).toBeVisible();
        await expect(main.getByRole('heading', { level: 1, name: 'Page introuvable' })).toBeVisible();
        await expect(main.getByText('Cette page n\'existe pas, ou elle a été déplacée.')).toBeVisible();
        await expect(main.getByRole('link', { name: 'Retour à l\'accueil' })).toHaveAttribute('href', /\/$/);
        await expect(main.getByRole('link', { name: 'Se connecter' })).toHaveAttribute('href', /\/login$/);

        // 2. Cliquer sur « Retour à l'accueil ».
        await main.getByRole('link', { name: 'Retour à l\'accueil' }).click();
        await expect(page).toHaveURL('/');
        await expect(page).toHaveTitle('Clés de jeux garanties - ggdeals');
    });
});
