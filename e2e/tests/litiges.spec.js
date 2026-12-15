import { expect, test } from '@playwright/test';
import { seConnecter } from './comptes.js';

// spec: e2e/specs/litiges.md
// seed: e2e/tests/seed.spec.js
// Contestation par le vendeur et arbitrage par l'admin. Aucun scénario ne clique sur
// « Rembourser », « Remplacer la clé » ni « Demander un remplacement ».

test.describe('Litiges', () => {
    // Ces scénarios modifient le statut des litiges du seeder : un rejeu échouerait.
    test.describe('Scénarios non rejouables', () => {
        test.describe.configure({ retries: 0 });

        test('Le vendeur conteste le signalement ouvert de la commande #2', async ({ page }) => {
            // 1. Se connecter en vendeur puis ouvrir « Litiges » dans le menu.
            await seConnecter(page, 'vendeur@e2e.test');
            await page.getByRole('navigation', { name: 'Espace personnel' }).getByRole('link', { name: /Litiges/ }).click();
            await expect(page).toHaveURL(/\/seller\/disputes$/);
            await expect(page).toHaveTitle('Litiges - ggdeals');
            await expect(page.getByRole('heading', { level: 1, name: 'Litiges' })).toBeVisible();
            await expect(page.getByText('Les signalements sur tes clés. Tu as 72 h pour répondre, sinon l’acheteur est remboursé.')).toBeVisible();
            await expect(page.getByRole('status').filter({ hasText: 'Stripe n’est pas configuré' })).toBeVisible();

            const carte2 = page.getByRole('article').filter({ hasText: 'Commande #2' });
            const carte3 = page.getByRole('article').filter({ hasText: 'Commande #3' });
            await expect(carte2.getByRole('heading', { name: 'Celeste E2E' })).toBeVisible();
            await expect(carte2).toContainText('Steam · Vendu par VendeurE2E · Commande #2');
            await expect(carte2).toContainText('Ouvert');
            await expect(carte2).toContainText('Clé invalide');
            await expect(carte2).toContainText('Échéance des 72 h');
            await expect(carte2).toContainText('31,50 €');
            await expect(carte2).toContainText('Le code est refusé par Steam.');
            await expect(carte2).toContainText('Historique (1)');
            await expect(carte2.getByRole('button', { name: 'Remplacer la clé de Celeste E2E' })).toBeVisible();
            await expect(carte2.getByRole('button', { name: 'Rembourser l’acheteur de Celeste E2E' })).toBeVisible();
            await expect(carte2.getByRole('button', { name: 'Contester le signalement de Celeste E2E' })).toBeVisible();
            await expect(carte3).toContainText('Réponse du vendeur');
            await expect(carte3.getByRole('button')).toHaveCount(0);

            // 2. Contester sans rien saisir : le dialogue reste ouvert avec une erreur.
            await carte2.getByRole('button', { name: 'Contester le signalement de Celeste E2E' }).click();
            const dialogue = page.getByRole('dialog', { name: 'Contester le signalement' });
            await expect(dialogue).toContainText('Celeste E2E : explique ton point de vue. Un administrateur tranche, avec l’acheteur et toi dans l’historique.');
            await dialogue.getByRole('button', { name: 'Envoyer ma contestation' }).click();
            await expect(dialogue).toBeVisible();
            await expect(dialogue.getByRole('alert')).toHaveText('Explique pourquoi tu contestes ce signalement.');

            // 3. Saisir le message et envoyer la contestation.
            await dialogue.getByLabel('Ton message').fill('Le code fonctionnait lors de la vente.');
            await dialogue.getByRole('button', { name: 'Envoyer ma contestation' }).click();
            await expect(page.getByRole('status').filter({ hasText: 'Ta contestation est envoyée : un administrateur tranche.' })).toBeVisible();
            await expect(carte2).toContainText('Réponse du vendeur');
            await expect(carte2).toContainText('Historique (2)');
            await expect(carte2.getByRole('button')).toHaveCount(0);
        });

        test('L’admin rejette le signalement contesté de la commande #3, le client lit le motif', async ({ page }) => {
            // 1. Se connecter en admin puis ouvrir /admin/disputes.
            await seConnecter(page, 'admin@e2e.test');
            await expect(page).toHaveURL(/\/admin$/);
            await page.goto('/admin/disputes');
            await expect(page).toHaveTitle('Litiges - ggdeals');
            await expect(page.getByRole('heading', { level: 1, name: 'Litiges' })).toBeVisible();
            await expect(page.getByText('Les signalements contestés par le vendeur, échus sans réponse, ou sur le stock ggdeals.')).toBeVisible();
            await expect(page.getByRole('status').filter({ hasText: 'Stripe n’est pas configuré' })).toBeVisible();

            const vues = page.getByRole('navigation', { name: 'Vue des litiges' });
            await expect(vues.getByRole('link', { name: 'À trancher' })).toBeVisible();
            await expect(vues.getByRole('link', { name: 'Traités' })).toHaveAttribute('href', /\?vue=traites$/);

            const carte3 = page.getByRole('article').filter({ hasText: 'Commande #3' });
            await expect(carte3.getByRole('heading', { name: 'Celeste E2E' })).toBeVisible();
            await expect(page.getByRole('listitem').filter({ has: carte3 }).first()).toContainText('Contesté par le vendeur');
            await expect(carte3).toContainText('Historique (2)');
            await expect(carte3.getByRole('button', { name: 'Rembourser l’acheteur de Celeste E2E' })).toBeVisible();
            await expect(carte3.getByRole('button', { name: 'Demander un remplacement pour Celeste E2E' })).toBeVisible();
            await expect(carte3.getByRole('button', { name: 'Rejeter le signalement de Celeste E2E' })).toBeVisible();

            // 2. Rejeter sans motif : le dialogue reste ouvert avec une erreur.
            await carte3.getByRole('button', { name: 'Rejeter le signalement de Celeste E2E' }).click();
            const dialogue = page.getByRole('dialog', { name: 'Rejeter le signalement' });
            await expect(dialogue).toContainText('Celeste E2E : le motif est lu par l’acheteur et par le vendeur.');
            await dialogue.getByRole('button', { name: 'Rejeter le signalement' }).click();
            await expect(dialogue).toBeVisible();
            await expect(dialogue.getByRole('alert')).toHaveText('Indique le motif du rejet : l’acheteur et le vendeur le liront.');

            // 3. Saisir le motif et confirmer le rejet.
            await dialogue.getByLabel('Motif du rejet').fill('Le code a été activé avant le signalement.');
            await dialogue.getByRole('button', { name: 'Rejeter le signalement' }).click();
            await expect(page.getByRole('status').filter({ hasText: 'Signalement rejeté.' })).toBeVisible();
            await expect(carte3).toHaveCount(0);

            // 4. Onglet « Traités » : la carte est rejetée avec 3 messages.
            await vues.getByRole('link', { name: 'Traités' }).click();
            await expect(page).toHaveURL(/\/admin\/disputes\?vue=traites$/);
            await expect(carte3).toContainText('Rejeté');
            await expect(carte3).toContainText('Traité le');
            await expect(carte3).toContainText('31,50 €');
            await expect(carte3).toContainText('Historique (3)');

            // 5. Le client lit le motif dans le suivi du signalement rejeté.
            await page.context().clearCookies();
            await seConnecter(page, 'client@e2e.test');
            await page.goto('/profile/reports');
            await page.getByRole('row').filter({ hasText: 'Rejeté' }).getByRole('link', { name: 'Suivre le signalement de Celeste E2E' }).click();
            await expect(page).toHaveURL(/\/profile\/reports\/\d+$/);
            await expect(page).toHaveTitle('Signalement : Celeste E2E - ggdeals');
            await expect(page.getByText('Rejeté', { exact: true })).toBeVisible();
            await expect(page.getByText('Traité le')).toBeVisible();
            await expect(page.getByRole('link', { name: 'Commande #3' })).toBeVisible();

            const messages = page.getByRole('list').filter({ hasText: 'Le code est refusé par Steam.' }).getByRole('listitem');
            await expect(messages).toHaveCount(3);
            await expect(messages.nth(0)).toContainText('Toi');
            await expect(messages.nth(0)).toContainText('Le code est refusé par Steam.');
            await expect(messages.nth(1)).toContainText('Le vendeur');
            await expect(messages.nth(1)).toContainText('La clé fonctionnait avant la vente.');
            await expect(messages.nth(2)).toContainText('ggdeals');
            await expect(messages.nth(2)).toContainText('Signalement rejeté : Le code a été activé avant le signalement.');
        });
    });
});
