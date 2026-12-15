import { expect, test } from '@playwright/test';
import { seConnecter } from './comptes.js';

// spec: e2e/specs/panier.md
// seed: e2e/tests/seed.spec.js

test.describe('Panier', () => {
    test('Cas limite : un acheteur connecté avec un panier vide est renvoyé au catalogue', async ({ page }) => {
        const tiroir = page.getByRole('dialog', { name: 'Mon panier' });

        // 1. Se connecter sans rien ajouter en visiteur.
        await seConnecter(page, 'acheteur@e2e.test');
        await expect(page).toHaveURL(/\/profile$/);

        // Vider le panier du compte s'il reste un jeu d'un autre test. On interroge le serveur :
        // le tiroir affiche « Ton panier est vide » avant la fin du chargement.
        await page.goto('/games');
        const { items } = await (await page.request.get('/cart/state')).json();
        if (items.length > 0) {
            await page.getByRole('button', { name: /Panier/ }).click();
            await tiroir.getByRole('button', { name: 'Vider le panier' }).click();
            await expect(tiroir.getByText('Ton panier est vide')).toBeVisible();
        }

        // Aller sur le récapitulatif avec un panier vide.
        await page.goto('/cart/checkout');
        await expect(page).toHaveURL(/\/games$/);
        await expect(page).toHaveTitle('Catalogue des jeux - ggdeals');
        await expect(page.getByRole('heading', { level: 1, name: 'Catalogue des jeux' })).toBeVisible();
        await expect(page.getByRole('alert').filter({ hasText: 'Ton panier est vide.' })).toBeVisible();
        await expect(page.getByRole('heading', { name: 'Confirmer le panier' })).toHaveCount(0);
        await expect(page.getByRole('button', { name: 'Payer avec Stripe' })).toHaveCount(0);

        // 2. Ouvrir le tiroir « Mon panier » depuis le catalogue.
        await page.getByRole('button', { name: /Panier/ }).click();
        await expect(tiroir).toBeVisible();
        await expect(tiroir.getByText('0 clés')).toBeVisible();
        await expect(tiroir.getByText('Ton panier est vide')).toBeVisible();
        await expect(tiroir.getByRole('link', { name: 'Voir les jeux' })).toBeVisible();
    });
});
