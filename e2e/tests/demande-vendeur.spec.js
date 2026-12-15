import { expect, test } from '@playwright/test';
import { inscrire } from './comptes.js';

// spec: e2e/specs/demande-vendeur.md
// seed: e2e/tests/seed.spec.js
// Le scénario crée son propre compte ; aucun fichier n'est envoyé (limite fileinfo de l'environnement).

test.describe('Demande vendeur', () => {
    test('Un acheteur neuf choisit son type de compte et passe à l’étape Identité', async ({ page }) => {
        // 1. Créer un compte puis ouvrir « Devenir vendeur » depuis /profile.
        await inscrire(page, 'vendeur');
        await page.getByRole('link', { name: 'Devenir vendeur' }).click();
        await expect(page).toHaveURL(/\/profile\/seller-request$/);
        await expect(page).toHaveTitle('Devenir vendeur - ggdeals');
        await expect(page.getByRole('heading', { level: 1, name: 'Devenir vendeur' })).toBeVisible();
        await expect(page.getByText('Quatre étapes pour vendre tes clés. Ton brouillon est enregistré à chaque étape.')).toBeVisible();

        const progression = page.getByRole('navigation', { name: 'Progression de l\'inscription vendeur' });
        await expect(progression).toContainText('Étape 1 sur 4');
        await expect(progression).toContainText('Type de compte');
        await expect(progression.getByRole('listitem')).toHaveText([/Type de compte/, /Identité/, /Paiement/, /Engagements/]);
        await expect(page.getByRole('radio', { name: /Particulier.*Les acheteurs ne voient que ton pseudo\./ })).toBeVisible();
        await expect(page.getByRole('radio', { name: /Professionnel/ })).toBeVisible();

        // 2. Cliquer sur « Continuer » sans rien choisir.
        await page.getByRole('button', { name: 'Continuer' }).click();
        await expect(page.getByText('Choisis un type de compte.')).toBeVisible();
        await expect(page).toHaveURL(/\/profile\/seller-request$/);

        // 3. Choisir « Particulier » puis « Continuer ».
        await page.getByRole('radio', { name: /Particulier/ }).check();
        await page.getByRole('button', { name: 'Continuer' }).click();
        await expect(page).toHaveURL(/\/profile\/seller-request\?etape=2$/);
        await expect(progression).toContainText('Étape 2 sur 4');
        await expect(progression.getByRole('link', { name: 'Type de compte (terminée)' })).toHaveAttribute('href', /\?etape=1$/);

        await expect(page.getByLabel('Pseudo public')).toHaveJSProperty('required', true);
        await expect(page.getByText('C\'est le seul nom que verront les acheteurs, jamais ton identité. Évite ton vrai nom.')).toBeVisible();
        for (const name of ['Prénom', 'Date de naissance', 'Code postal', 'Ville', 'Téléphone']) {
            await expect(page.getByLabel(name)).toHaveJSProperty('required', true);
        }
        await expect(page.getByLabel('Nom', { exact: true })).toHaveJSProperty('required', true);
        await expect(page.getByLabel('Adresse', { exact: true })).toHaveJSProperty('required', true);
        await expect(page.getByText('PDF, JPG ou PNG, 5 Mo au plus. Elle n\'est lisible que par l\'équipe ggdeals.')).toBeVisible();
        await expect(page.getByRole('link', { name: 'Retour' })).toHaveAttribute('href', /\?etape=1$/);
        await expect(page.getByRole('button', { name: 'Continuer' })).toBeVisible();
    });

    test('Cas limite : l’étape Identité exige la pièce d’identité et on ne peut pas sauter d’étape', async ({ page }) => {
        // 1. Compte neuf, étape 1 (Particulier), puis étape 2 remplie sans fichier.
        await inscrire(page, 'vendeur');
        await page.goto('/profile/seller-request');
        await page.getByRole('radio', { name: /Particulier/ }).check();
        await page.getByRole('button', { name: 'Continuer' }).click();
        await expect(page).toHaveURL(/\?etape=2$/);

        await page.getByLabel('Pseudo public').fill('AlicePlan42');
        await page.getByLabel('Prénom').fill('Alice');
        await page.getByLabel('Nom', { exact: true }).fill('Plan');
        await page.getByLabel('Date de naissance').fill('1990-05-17');
        await page.getByLabel('Adresse', { exact: true }).fill('1 rue des Tests');
        await page.getByLabel('Code postal').fill('75001');
        await page.getByLabel('Ville').fill('Paris');
        await page.getByLabel('Téléphone').fill('0612345678');
        await page.getByRole('button', { name: 'Continuer' }).click();
        await expect(page.getByText('Ajoute ta pièce d\'identité.')).toBeVisible();
        await expect(page).toHaveURL(/\/profile\/seller-request\?etape=2$/);

        // 2. Aller directement sur ?etape=3 : l'étape 3 n'est pas accessible.
        await page.goto('/profile/seller-request?etape=3');
        const progression = page.getByRole('navigation', { name: 'Progression de l\'inscription vendeur' });
        await expect(progression).toContainText('Étape 2 sur 4');
        await expect(progression).toContainText('Identité');

        // 3. Quitter puis revenir : le parcours reprend à l'étape 2, champs texte non conservés.
        await page.goto('/profile');
        await page.goto('/profile/seller-request');
        await expect(progression).toContainText('Étape 2 sur 4');
        await expect(page.getByLabel('Pseudo public')).toHaveValue('');
    });
});
