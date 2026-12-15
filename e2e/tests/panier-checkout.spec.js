import { expect, test } from '@playwright/test';

// spec: e2e/specs/panier.md
// seed: e2e/tests/seed.spec.js

test.describe('Panier', () => {
    test('Le panier visiteur est transféré à la connexion et le récapitulatif reste verrouillé sans la renonciation', async ({ page }) => {
        const tiroir = page.getByRole('dialog', { name: 'Mon panier' });
        const main = page.getByRole('main');

        // 1. Visiteur : ajouter Hadès E2E puis, dans le tiroir, « Se connecter pour continuer ».
        await page.goto('/games/2');
        await page.getByRole('button', { name: 'Ajouter', exact: true }).click();
        await expect(tiroir.getByRole('link', { name: 'Hadès E2E' })).toBeVisible();
        await tiroir.getByRole('link', { name: 'Se connecter pour continuer' }).click();
        await expect(page).toHaveURL(/\/login$/);
        await expect(page.getByText('Connecte-toi pour continuer vers le paiement.')).toBeVisible();

        // 2. Se connecter depuis ce formulaire (sans le helper, qui naviguerait vers /login).
        await page.getByLabel('Adresse e-mail').fill('acheteur@e2e.test');
        await page.getByLabel('Mot de passe', { exact: true }).fill('password');
        await page.getByRole('button', { name: 'Se connecter' }).click();
        await expect(page).toHaveURL(/\/cart\/checkout$/);
        await expect(page).toHaveTitle('Choisir quoi faire du panier invité - ggdeals');
        await expect(page.getByRole('heading', { level: 1, name: 'Que faire de ton panier hors connexion ?' })).toBeVisible();
        await expect(main.getByRole('button', { name: /^Vider le panier hors connexion/ })).toContainText('Supprimer son offre et garder le panier de ton compte.');
        await expect(main.getByRole('button', { name: /^Transférer le panier hors connexion/ })).toBeVisible();
        await expect(main.getByRole('link', { name: 'Annuler et revenir aux jeux' })).toBeVisible();

        // 3. Transférer le panier hors connexion.
        await main.getByRole('button', { name: /^Transférer le panier hors connexion/ }).click();
        await expect(page.getByRole('heading', { level: 1, name: 'Confirmer le panier' })).toBeVisible();
        await expect(page).toHaveTitle('Récapitulatif de commande - ggdeals');
        await expect(main.getByText('Hadès E2E')).toBeVisible();
        await expect(main.getByText('Launcher : Steam · Vendu par GGDeals')).toBeVisible();
        await expect(main.getByText('20,00 €').first()).toBeVisible();
        await expect(main.getByText('Sous-total', { exact: true }).locator('xpath=following-sibling::*')).toHaveText('20,00 €');
        await expect(main.getByText('Économie sur le prix officiel').locator('xpath=following-sibling::*')).toHaveText(/−20,00\s€/);
        await expect(main.getByText('Frais de service').locator('xpath=following-sibling::*')).toHaveText('1,00 €');
        await expect(main.getByText('Total à payer').locator('xpath=following-sibling::*')).toHaveText('21,00 €');
        await expect(main.getByText('Aucune commande ne sera créée avant la confirmation du paiement par Stripe.')).toBeVisible();

        const payer = main.getByRole('button', { name: 'Payer avec Stripe' });
        await expect(payer).toHaveAttribute('aria-disabled', 'true');
        await expect(payer).not.toHaveAttribute('disabled', /.*/);
        await expect(main.getByText('Coche la case ci-dessus pour activer le paiement.')).toBeVisible();

        // 4. Cocher puis décocher la renonciation (sans jamais payer).
        const renonciation = main.getByRole('checkbox', {
            name: 'Je demande la livraison immédiate de mes clés et je renonce à mon droit de rétractation de 14 jours. La garantie ggdeals reste valable.',
        });
        await renonciation.check();
        await expect(payer).not.toHaveAttribute('aria-disabled', 'true');
        await expect(main.getByText('Coche la case ci-dessus pour activer le paiement.')).toHaveCount(0);
        await renonciation.uncheck();
        await expect(payer).toHaveAttribute('aria-disabled', 'true');
        await expect(main.getByText('Coche la case ci-dessus pour activer le paiement.')).toBeVisible();

        // 5. Ouvrir le tiroir puis vider le panier du compte (nettoyage).
        await page.getByRole('button', { name: /Panier/ }).click();
        await expect(tiroir.getByRole('link', { name: 'Hadès E2E' })).toBeVisible();
        await expect(tiroir.getByText('Total à payer').locator('xpath=following-sibling::*')).toHaveText('21,00 €');
        await expect(tiroir.getByRole('link', { name: 'Continuer vers le paiement' })).toBeVisible();
        await expect(tiroir.getByRole('link', { name: 'Se connecter pour continuer' })).toHaveCount(0);
        await tiroir.getByRole('button', { name: 'Vider le panier' }).click();
        await expect(page).toHaveURL(/\/games$/);
        await expect(page.getByRole('alert').filter({ hasText: 'Ton panier est vide.' })).toBeVisible();
        await expect(tiroir).toBeHidden();
    });
});
