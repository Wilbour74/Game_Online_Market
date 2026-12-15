import { expect, test } from '@playwright/test';
import { MOT_DE_PASSE, inscrire } from './comptes.js';

// spec: e2e/specs/profil.md
// seed: e2e/tests/seed.spec.js
// Chaque test crée son propre compte : l'acheteur du seeder n'est jamais utilisé.

test.describe('Profil', () => {
    test('Le logo renvoie à l’accueil depuis le profil', async ({ page }) => {
        await inscrire(page, 'logo');
        await expect(page).toHaveTitle('Mon profil - ggdeals');

        await page.getByRole('banner').getByRole('link', { name: 'ggdeals', exact: true }).click();
        await expect(page).toHaveURL('/');
        await expect(page).toHaveTitle('Clés de jeux garanties - ggdeals');
    });

    test('Modifier ses informations puis son mot de passe', async ({ page }) => {
        // 1. Créer un compte via /register ; on arrive sur /profile.
        const email = await inscrire(page, 'profil');
        await expect(page).toHaveTitle('Mon profil - ggdeals');
        await expect(page.getByRole('heading', { level: 1, name: 'Mon profil' })).toBeVisible();

        const menu = page.getByRole('navigation', { name: 'Espace personnel' });
        for (const name of ['Mon profil', 'Mes commandes', 'Mes signalements']) {
            await expect(menu.getByRole('link', { name })).toBeVisible();
        }

        const main = page.getByRole('main');
        for (const name of ['Informations personnelles', 'Devenir vendeur', 'Modifier le mot de passe', 'Supprimer le compte']) {
            await expect(main.getByRole('heading', { level: 2, name })).toBeVisible();
        }
        await expect(page.getByLabel('Prénom', { exact: true })).toHaveValue('Alice');
        await expect(page.getByLabel('Nom', { exact: true })).toHaveValue('Plan');
        await expect(page.getByLabel('Adresse e-mail')).toHaveValue(email);

        // 2. Remplacer le Prénom par « Alicia » puis cliquer sur le premier « Enregistrer ».
        await page.getByLabel('Prénom', { exact: true }).fill('Alicia');
        await page.getByRole('button', { name: 'Enregistrer' }).first().click();
        const statut = page.getByRole('status');
        await expect(statut).toContainText('Profil mis à jour.');
        await expect(statut.getByRole('button', { name: 'Fermer' })).toBeVisible();
        await expect(page.getByRole('banner')).toContainText('Alicia Plan');

        // 3. Mot de passe actuel erroné : message d'erreur, pas de succès.
        const actuel = page.getByLabel('Mot de passe actuel');
        const nouveau = page.getByLabel('Nouveau mot de passe');
        const confirmation = page.getByLabel('Confirmer le mot de passe');
        await actuel.fill('mauvais');
        await nouveau.fill('Nouveau-Pass-2026!');
        await confirmation.fill('Nouveau-Pass-2026!');
        await page.getByRole('button', { name: 'Enregistrer' }).nth(1).click();
        await expect(page.getByRole('alert').filter({ hasText: 'Le mot de passe est incorrect.' })).toBeVisible();
        await expect(page.getByText('Mot de passe mis à jour.')).toHaveCount(0);

        // 4. Bon mot de passe actuel : succès et champs vidés.
        await actuel.fill(MOT_DE_PASSE);
        await page.getByRole('button', { name: 'Enregistrer' }).nth(1).click();
        await expect(page.getByRole('status')).toContainText('Mot de passe mis à jour.');
        await expect(actuel).toHaveValue('');
        await expect(nouveau).toHaveValue('');
        await expect(confirmation).toHaveValue('');
    });

    test('Fermer son compte : mauvais mot de passe refusé, bon mot de passe supprime le compte', async ({ page }) => {
        // 1. Créer un compte neuf et ouvrir le dialogue de suppression.
        const email = await inscrire(page, 'profil');
        await page.getByRole('main').getByRole('button', { name: 'Supprimer le compte' }).click();

        const dialogue = page.getByRole('dialog', { name: 'Veux-tu vraiment supprimer ton compte ?' });
        await expect(dialogue).toBeVisible();
        await expect(dialogue).toContainText('Cette action est irréversible. Saisis ton mot de passe pour la confirmer.');
        await expect(dialogue.getByLabel('Mot de passe')).toBeVisible();
        await expect(dialogue.getByRole('button', { name: 'Annuler' })).toBeVisible();
        await expect(dialogue.getByRole('button', { name: 'Supprimer le compte' })).toBeVisible();

        // 2. Mauvais mot de passe : le dialogue reste ouvert.
        await dialogue.getByLabel('Mot de passe').fill('mauvais');
        await dialogue.getByRole('button', { name: 'Supprimer le compte' }).click();
        await expect(dialogue.getByRole('alert')).toHaveText('Le mot de passe est incorrect.');
        await expect(dialogue).toBeVisible();
        await expect(page).toHaveURL(/\/profile$/);

        // 3. Bon mot de passe : compte supprimé, retour à l'accueil.
        await dialogue.getByLabel('Mot de passe').fill(MOT_DE_PASSE);
        await dialogue.getByRole('button', { name: 'Supprimer le compte' }).click();
        await expect(page).toHaveURL('/');
        await expect(page.getByRole('status')).toContainText('Ton compte a été supprimé.');
        await expect(page.getByRole('link', { name: 'Connexion' })).toBeVisible();

        // 4. Reconnexion impossible avec l'adresse supprimée.
        await page.goto('/login');
        await page.getByLabel('Adresse e-mail').fill(email);
        await page.getByLabel('Mot de passe', { exact: true }).fill(MOT_DE_PASSE);
        await page.getByRole('button', { name: 'Se connecter' }).click();
        await expect(page.locator('#email')).toHaveAttribute('aria-invalid', 'true');
        await expect(page.getByRole('alert').filter({ hasText: 'Ces identifiants ne correspondent à aucun compte.' })).toBeVisible();
        await expect(page).toHaveURL(/\/login$/);
    });
});
