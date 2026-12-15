import { expect, test } from '@playwright/test';
import { seConnecter } from './comptes.js';

// spec: e2e/specs/commande-payee.md
// seed: e2e/tests/seed.spec.js

test.describe('Commande payée', () => {
    test('Le client consulte sa liste de commandes puis le détail avec la clé révélée', async ({ page }) => {
        // 1. Se connecter puis aller sur la liste des commandes
        await seConnecter(page, 'client@e2e.test');
        await page.goto('/profile/orders');
        await expect(page).toHaveTitle('Mes commandes - ggdeals');
        await expect(page.getByRole('heading', { name: 'Mes commandes', level: 1 })).toBeVisible();

        const lignes = page.getByRole('row');
        for (const [index, numero] of ['#3', '#2', '#1'].entries()) {
            const ligne = lignes.nth(index + 1);
            await expect(ligne.getByRole('cell').nth(0)).toHaveText(numero);
            await expect(ligne.getByRole('cell').nth(2)).toHaveText('1');
            await expect(ligne.getByRole('cell').nth(3)).toHaveText('31,50 €');
            await expect(ligne.getByRole('cell').nth(4)).toHaveText('Payée');
            await expect(ligne.getByRole('link', { name: `Voir la commande ${numero.slice(1)}` })).toBeVisible();
        }

        // 2. Ouvrir la commande #1
        await page.getByRole('link', { name: 'Voir la commande 1' }).click();
        await expect(page).toHaveURL(/\/profile\/orders\/1$/);
        await expect(page).toHaveTitle('Commande 1 - ggdeals');
        await expect(page.getByRole('heading', { name: 'Commande #1', level: 1 })).toBeVisible();
        await expect(page.getByRole('link', { name: 'Retour aux commandes' })).toBeVisible();
        await expect(page.getByText('Payée', { exact: true }).first()).toBeVisible();
        await expect(page.getByText('Dont frais de service')).toBeVisible();
        await expect(page.getByText('1,50 €', { exact: true })).toBeVisible();
        await expect(page.getByText('31,50 €', { exact: true })).toBeVisible();
        await expect(page.getByText(/Garantie ggdeals : tu peux signaler une clé qui ne marche pas jusqu’au/)).toBeVisible();
        await expect(page.getByRole('link', { name: 'Ce qui est couvert' })).toHaveAttribute('href', /\/garantie$/);
        await expect(page.getByText('Celeste E2E', { exact: true }).first()).toBeVisible();
        await expect(page.getByText('À activer sur Steam · Vendu par VendeurE2E')).toBeVisible();
        await expect(page.getByText('30,00 €')).toBeVisible();
        await expect(page.locator('code')).toHaveText('E2E-CLE-SANS-LITIGE');
        await expect(page.getByRole('button', { name: 'Copier la clé de Celeste E2E' })).toBeVisible();

        // 3. Ouvrir le guide d'activation
        await page.getByRole('button', { name: 'Comment activer ? Celeste E2E sur Steam' }).click();
        const guide = page.getByRole('dialog', { name: 'Activer Celeste E2E sur Steam' });
        await expect(guide).toBeVisible();
        for (const etape of [
            'Étape 1 : Ouvre Steam',
            'Étape 2 : Lance l’activation',
            'Étape 3 : Suis les fenêtres',
            'Étape 4 : Colle ta clé',
            'Étape 5 : Installe le jeu',
        ]) {
            await expect(guide.getByText(etape)).toBeVisible();
        }
        await expect(guide.locator('code')).toHaveText('E2E-CLE-SANS-LITIGE');
        await expect(guide.getByRole('link', { name: 'Voir le guide Steam en page complète' })).toHaveAttribute('href', /\/activation\/steam$/);

        // 4. Fermer le guide
        await guide.getByRole('button', { name: 'Fermer' }).click();
        await expect(guide).toBeHidden();
        await expect(page.getByRole('heading', { name: 'Noter les vendeurs' })).toBeVisible();

        // 5. Commande inexistante
        await page.goto('/profile/orders/999');
        await expect(page.getByRole('heading', { name: 'Page introuvable', level: 1 })).toBeVisible();
    });

    // Données consommées (note enregistrée, clé signalée) : ces scénarios ne se rejouent pas sur la même base.
    test.describe('Scénarios non rejouables', () => {
        test.describe.configure({ retries: 0 });

        test('Le client note le vendeur de la commande #1', async ({ page }) => {
            // 1. Envoyer la note sans choisir d'étoile
            await seConnecter(page, 'client@e2e.test');
            await page.goto('/profile/orders/1');
            const vendeur = page.getByRole('region', { name: 'VendeurE2E' });
            await vendeur.getByRole('button', { name: 'Envoyer ma note' }).click();
            await expect(vendeur.getByRole('alert')).toHaveText('Choisis une note de 1 à 5 étoiles.');
            await expect(vendeur.getByText('Aucune étoile choisie')).toBeVisible();

            // 2. Choisir 4 étoiles, commenter et envoyer
            await vendeur.getByRole('radio', { name: '4 étoiles sur 5' }).check({ force: true });
            await vendeur.getByLabel('Commentaire (facultatif)').fill('Clé reçue tout de suite.');
            await vendeur.getByRole('button', { name: 'Envoyer ma note' }).click();
            await expect(page.getByRole('status').filter({ hasText: 'Merci, ta note est enregistrée.' })).toBeVisible();
            await expect(vendeur.getByText('4 étoiles sur 5 choisies')).toBeVisible();
            await expect(vendeur.getByRole('button', { name: 'Modifier ma note' })).toBeVisible();

            // 3. Recharger la page
            await page.reload();
            const vendeurRecharge = page.getByRole('region', { name: 'VendeurE2E' });
            await expect(vendeurRecharge.getByRole('radio', { name: '4 étoiles sur 5' })).toBeChecked();
            await expect(vendeurRecharge.getByLabel('Commentaire (facultatif)')).toHaveValue('Clé reçue tout de suite.');
        });

        test('Le client signale la clé de la commande #1 (validation puis envoi)', async ({ page }) => {
            // 1. Ouvrir la page de signalement depuis la commande
            await seConnecter(page, 'client@e2e.test');
            await page.goto('/profile/orders/1');
            await page.getByRole('link', { name: 'Signaler un problème avec Celeste E2E' }).click();
            await expect(page).toHaveURL(/\/profile\/orders\/1\/keys\/4\/report$/);
            await expect(page).toHaveTitle('Signaler un problème - ggdeals');
            await expect(page.getByRole('heading', { name: 'Signaler un problème', level: 1 })).toBeVisible();
            await expect(page.getByText('Commande #1 · garantie ggdeals')).toBeVisible();
            await expect(page.getByRole('link', { name: 'Retour à la commande' })).toBeVisible();
            await expect(page.getByRole('heading', { name: 'Avant de signaler' })).toBeVisible();
            await expect(page.getByRole('link', { name: /Voir le guide d’activation Steam/ })).toHaveAttribute('target', '_blank');
            await expect(page.getByText(/Une clé ne se signale qu’une seule fois\./)).toBeVisible();
            for (const motif of ['Clé déjà utilisée', 'Clé invalide', 'Clé non reçue', 'Mauvais launcher ou mauvaise région', 'Clé révoquée']) {
                await expect(page.getByRole('radio', { name: motif })).toBeAttached();
            }
            await expect(page.getByRole('textbox', { name: 'Décris le problème' })).toBeVisible();
            await expect(page.getByText(/1000 caractères restants/)).toBeVisible();
            await expect(page.getByRole('button', { name: 'Capture du message d’erreur (facultatif)' })).toBeVisible();
            await expect(page.getByRole('button', { name: 'Envoyer mon signalement' })).toBeVisible();
            await expect(page.getByText('Le vendeur a 72 h pour répondre.')).toBeVisible();

            // 2. Envoyer sans rien remplir
            await page.getByRole('button', { name: 'Envoyer mon signalement' }).click();
            await expect(page.getByRole('alert').filter({ hasText: 'Choisis le motif du signalement.' })).toBeVisible();
            await expect(page.getByRole('alert').filter({ hasText: 'Décris le problème rencontré.' })).toBeVisible();
            await expect(page).toHaveURL(/\/profile\/orders\/1\/keys\/4\/report$/);

            // 3. Choisir le motif, décrire et envoyer
            await page.getByRole('radio', { name: 'Clé invalide' }).check({ force: true });
            await page.getByRole('textbox', { name: 'Décris le problème' }).fill('Steam affiche : code déjà activé.');
            await page.getByRole('button', { name: 'Envoyer mon signalement' }).click();
            await expect(page).toHaveURL(/\/profile\/reports\/\d+$/);
            await expect(page).toHaveTitle('Signalement : Celeste E2E - ggdeals');
            await expect(page.getByRole('status').filter({ hasText: 'Ton signalement est envoyé. Le vendeur a 72 h pour répondre.' })).toBeVisible();
            await expect(page.getByText('Ouvert', { exact: true })).toBeVisible();
            await expect(page.getByText('Clé invalide', { exact: true })).toBeVisible();
            await expect(page.getByText('Réponse attendue avant le')).toBeVisible();
            await expect(page.getByText('Commande #1', { exact: true })).toBeVisible();
            await expect(page.getByText('Sans réponse avant cette échéance, tu es remboursé automatiquement.')).toBeVisible();
            await expect(page.getByText('Toi', { exact: true })).toBeVisible();
            await expect(page.getByText('Steam affiche : code déjà activé.')).toBeVisible();

            // 4. Retrouver le signalement dans la liste (le plus récent en premier)
            await page.goto('/profile/reports');
            const ligne = page.getByRole('row').nth(1);
            await expect(ligne).toContainText('Celeste E2E');
            await expect(ligne).toContainText('Clé invalide');
            await expect(ligne).toContainText('VendeurE2E');
            await expect(ligne).toContainText('Ouvert');
            await expect(ligne.getByRole('link', { name: 'Suivre le signalement de Celeste E2E' })).toBeVisible();

            // 5. Une clé ne se signale qu'une fois
            await page.goto('/profile/orders/1/keys/4/report');
            await expect(page).toHaveURL(/\/profile\/reports\/\d+$/);
            await expect(page.getByText('Cette clé a déjà été signalée : voici son suivi.')).toBeVisible();
        });
    });
});
