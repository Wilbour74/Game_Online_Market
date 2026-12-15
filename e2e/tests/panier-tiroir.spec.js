import { expect, test } from '@playwright/test';

// spec: e2e/specs/panier.md
// seed: e2e/tests/seed.spec.js

test.describe('Panier', () => {
    test('Le tiroir recalcule le total à l’ajout, au retrait et affiche le panier vide', async ({ page }) => {
        const tiroir = page.getByRole('dialog', { name: 'Mon panier' });
        const badge = page.getByLabel('Nombre d’articles');

        // 1. Visiteur : ouvrir le tiroir sur un panier vide.
        await page.goto('/games/1');
        await page.getByRole('button', { name: /Panier/ }).click();
        await expect(tiroir).toBeVisible();
        await expect(tiroir.getByText('0 clés')).toBeVisible();
        await expect(tiroir.getByText('Ton panier est vide')).toBeVisible();
        await expect(tiroir.getByText('Ajoute une clé depuis les offres d’un jeu.')).toBeVisible();
        await expect(tiroir.getByRole('link', { name: 'Voir les jeux' })).toHaveAttribute('href', /\/games$/);
        await expect(tiroir.getByText('Sous-total des offres')).toHaveCount(0);
        await expect(tiroir.getByRole('button', { name: 'Vider le panier' })).toHaveCount(0);

        // 2. Fermer, puis ajouter Portal E2E : le tiroir s'ouvre tout seul.
        await tiroir.getByRole('button', { name: 'Fermer' }).click();
        await expect(tiroir).toBeHidden();
        await page.getByRole('button', { name: 'Ajouter', exact: true }).click();
        await expect(tiroir).toBeVisible();
        await expect(tiroir.getByText('1 clé', { exact: true })).toBeVisible();
        await expect(tiroir.getByRole('link', { name: 'Portal E2E' })).toBeVisible();
        await expect(tiroir.getByText('Vendu par GGDeals')).toBeVisible();
        await expect(tiroir.getByText('10,00 €').first()).toBeVisible();
        await expect(tiroir.getByText('Sous-total des offres').locator('xpath=following-sibling::*')).toHaveText('10,00 €');
        await expect(tiroir.getByText('Frais de service').locator('xpath=following-sibling::*')).toHaveText('0,50 €');
        await expect(tiroir.getByText('Total à payer').locator('xpath=following-sibling::*')).toHaveText('10,50 €');
        await expect(tiroir.getByRole('link', { name: 'Se connecter pour continuer' })).toHaveAttribute('href', /\/cart\/checkout$/);
        await expect(tiroir.getByRole('link', { name: 'Créer un compte' })).toBeVisible();

        // Au rechargement, le tiroir n'annonce pas un panier vide avant la réponse du serveur.
        let repondre;
        const reponse = new Promise((resolve) => { repondre = resolve; });
        await page.route('**/cart/state', async (route) => {
            await reponse;
            await route.continue();
        });
        await page.reload();
        await page.getByRole('button', { name: /Panier/ }).click();
        await expect(tiroir.getByText('Chargement du panier…')).toBeVisible();
        await expect(tiroir.getByText('0 clés')).toHaveCount(0);
        await expect(tiroir.getByText('Ton panier est vide')).toHaveCount(0);
        repondre();
        await expect(tiroir.getByText('1 clé', { exact: true })).toBeVisible();
        await expect(tiroir.getByText('Chargement du panier…')).toHaveCount(0);
        await page.unroute('**/cart/state');

        // Si le chargement échoue, le contenu est inconnu : pas de panier vide, et un nouvel essai possible.
        await page.route('**/cart/state', (route) => route.abort());
        await page.reload();
        await page.getByRole('button', { name: /Panier/ }).click();
        await expect(tiroir.getByRole('alert')).toBeVisible();
        await expect(tiroir.getByText('0 clés')).toHaveCount(0);
        await expect(tiroir.getByText('Ton panier est vide')).toHaveCount(0);
        await page.unroute('**/cart/state');
        await tiroir.getByRole('button', { name: 'Réessayer' }).click();
        await expect(tiroir.getByText('1 clé', { exact: true })).toBeVisible();
        await expect(tiroir.getByRole('alert')).toHaveCount(0);

        // 3. Ajouter Hadès E2E : le panier est conservé côté serveur.
        await page.goto('/games/2');
        await page.getByRole('button', { name: 'Ajouter', exact: true }).click();
        await expect(tiroir.getByText('2 clés')).toBeVisible();
        await expect(tiroir.getByText('Sous-total des offres').locator('xpath=following-sibling::*')).toHaveText('30,00 €');
        await expect(tiroir.getByText('Frais de service').locator('xpath=following-sibling::*')).toHaveText('1,50 €');
        await expect(tiroir.getByText('Total à payer').locator('xpath=following-sibling::*')).toHaveText('31,50 €');
        await expect(badge).toHaveText('2');

        // 4. Retirer Portal E2E.
        await tiroir.getByRole('button', { name: 'Retirer Portal E2E du panier' }).click();
        await expect(tiroir.getByText('1 clé', { exact: true })).toBeVisible();
        await expect(tiroir.getByRole('link', { name: 'Portal E2E' })).toHaveCount(0);
        await expect(tiroir.getByRole('link', { name: 'Hadès E2E' })).toBeVisible();
        await expect(tiroir.getByText('Sous-total des offres').locator('xpath=following-sibling::*')).toHaveText('20,00 €');
        await expect(tiroir.getByText('Frais de service').locator('xpath=following-sibling::*')).toHaveText('1,00 €');
        await expect(tiroir.getByText('Total à payer').locator('xpath=following-sibling::*')).toHaveText('21,00 €');

        // 5. Vider le panier.
        await tiroir.getByRole('button', { name: 'Vider le panier' }).click();
        await expect(tiroir.getByText('0 clés')).toBeVisible();
        await expect(tiroir.getByText('Ton panier est vide')).toBeVisible();
        await expect(badge).toHaveText('0');
    });
});
