import { expect, test } from '@playwright/test';
import { seConnecter } from './comptes.js';

// spec: e2e/specs/espace-vendeur.md
// seed: e2e/tests/seed.spec.js

test.describe('Espace vendeur', () => {
    test('Le vendeur ajoute, modifie puis retire sa propre clé sans toucher à celle du seeder', async ({ page }) => {
        // 1. Se connecter avec vendeur@e2e.test / password, puis aller sur /seller/keys.
        await seConnecter(page, 'vendeur@e2e.test');
        await page.goto('/seller/keys');
        await expect(page).toHaveTitle('Mes clés - ggdeals');
        await expect(page.getByRole('heading', { level: 1, name: 'Mes clés' })).toBeVisible();

        const liste = page.getByRole('region', { name: 'Liste de mes clés' });
        const lignes = liste.getByRole('row');
        await expect(liste).toBeVisible();

        // Nettoyage : retire une clé laissée par un essai précédent (45 ou 50 €), jamais celle à 30 €.
        const restes = lignes.filter({ hasText: /\b(45|50),00/ });
        while (await restes.count() > 0) {
            await restes.first().getByRole('button', { name: 'Retirer Celeste E2E' }).click();
            await page.getByRole('button', { name: 'Retirer la clé' }).click();
            await expect(page.getByRole('status').filter({ hasText: 'Clé retirée de la vente.' })).toBeVisible();
            await page.reload();
            await expect(liste).toBeVisible();
        }

        await expect(page.getByRole('heading', { level: 2, name: 'Ajouter une clé' })).toBeVisible();
        await expect(page.getByLabel('Jeu du catalogue')).toBeVisible();
        const launcher = page.getByLabel('Launcher d\'activation');
        for (const name of ['Choisis un launcher', 'Steam', 'Epic Games', 'GOG', 'EA app', 'Ubisoft Connect']) {
            await expect(launcher.getByRole('option', { name })).toHaveCount(1);
        }
        await expect(page.getByLabel('Code de la clé')).toBeVisible();
        await expect(page.getByLabel('Prix (EUR)')).toBeVisible();
        await expect(page.getByLabel('Promotion en % (facultatif)')).toBeVisible();
        await expect(page.getByRole('button', { name: 'Mettre en vente' })).toBeVisible();

        for (const name of ['Jeu', 'Launcher', 'Prix', 'Promotion', 'Position', 'Statut', 'Mise en vente', 'Actions']) {
            await expect(liste.getByRole('columnheader', { name })).toBeVisible();
        }
        const filtre = page.getByLabel('Filtrer par statut');
        for (const name of ['Tous les statuts', 'Disponible', 'Réservée', 'Vendue']) {
            await expect(filtre.getByRole('option', { name })).toHaveCount(1);
        }

        // Trois lignes vendues et la clé du seeder disponible, en 1re position.
        await expect(lignes.filter({ hasText: 'Vendue' })).toHaveCount(3);
        const cleSeeder = lignes.filter({ hasText: 'Disponible' });
        await expect(cleSeeder).toHaveCount(1);
        await expect(cleSeeder).toContainText('30,00 €');
        await expect(cleSeeder).toContainText('1re / 1');

        // 2. Cliquer sur « Mettre en vente » sans rien remplir.
        await page.getByRole('button', { name: 'Mettre en vente' }).click();
        await expect(page.getByRole('alert').filter({ hasText: 'Le code de la clé est obligatoire.' })).toBeVisible();
        await expect(page.getByRole('alert').filter({ hasText: 'Le prix est obligatoire.' })).toBeVisible();
        await expect(lignes).toHaveCount(5);

        // 3. Choisir « Celeste E2E » et le launcher « Steam ».
        await page.getByRole('combobox', { name: 'Jeu du catalogue' }).pressSequentially('Cele');
        await page.getByRole('option', { name: 'Celeste E2E' }).click();
        await expect(page.getByRole('button', { name: 'Changer' })).toBeVisible();
        await launcher.selectOption('Steam');
        await expect(page.getByText('Pas de prix suggéré : aucune offre ni prix initial pour ce jeu.')).toBeVisible();

        // 4. Saisir le code et le prix, puis mettre en vente.
        await page.getByLabel('Code de la clé').fill('E2E-EXPLO-VENDEUR-001');
        await page.getByLabel('Prix (EUR)').fill('45');
        await page.getByRole('button', { name: 'Mettre en vente' }).click();
        await expect(page.getByRole('status').filter({ hasText: 'Clé ajoutée.' })).toBeVisible();

        const ligneAjoutee = lignes.filter({ hasText: '45,00' });
        await expect(ligneAjoutee).toHaveCount(1);
        await expect(ligneAjoutee).toContainText('Celeste E2E');
        await expect(ligneAjoutee).toContainText('Steam');
        await expect(ligneAjoutee).toContainText('Disponible');
        await expect(ligneAjoutee).toContainText('2e / 2');
        await expect(lignes.filter({ hasText: '30,00' }).filter({ hasText: 'Disponible' })).toContainText('1re / 2');

        // 5. Modifier la clé : prix 50, promotion 10.
        await ligneAjoutee.getByRole('button', { name: 'Modifier Celeste E2E' }).click();
        const dialogue = page.getByRole('dialog', { name: 'Modifier la clé' });
        await expect(dialogue).toBeVisible();
        await dialogue.getByLabel('Prix (EUR)').fill('50');
        await dialogue.getByLabel('Promotion en % (facultatif)').fill('10');
        await dialogue.getByRole('button', { name: 'Enregistrer' }).click();
        await expect(page.getByRole('status').filter({ hasText: 'Clé modifiée.' })).toBeVisible();
        await expect(dialogue).toBeHidden();

        const ligneModifiee = lignes.filter({ hasText: '50,00' });
        await expect(ligneModifiee).toHaveCount(1);
        await expect(ligneModifiee).toContainText('-10 %');
        await expect(ligneModifiee).toContainText('2e / 2');

        // 6. Retirer la clé et confirmer.
        await ligneModifiee.getByRole('button', { name: 'Retirer Celeste E2E' }).click();
        const confirmation = page.getByRole('dialog', { name: 'Retirer cette clé de la vente ?' });
        await expect(confirmation).toContainText('La clé de Celeste E2E ne sera plus proposée à la vente.');
        await confirmation.getByRole('button', { name: 'Retirer la clé' }).click();
        await expect(page.getByRole('status').filter({ hasText: 'Clé retirée de la vente.' })).toBeVisible();
        await expect(lignes.filter({ hasText: '50,00' })).toHaveCount(0);
        await expect(lignes).toHaveCount(5);
        const cleSeederFinale = lignes.filter({ hasText: 'Disponible' });
        await expect(cleSeederFinale).toContainText('30,00 €');
        await expect(cleSeederFinale).toContainText('1re / 1');
    });

    test('Les statistiques reflètent les trois ventes du seeder et changent de période', async ({ page }) => {
        // 1. Se connecter en vendeur et cliquer sur « Statistiques » du menu « Espace personnel ».
        await seConnecter(page, 'vendeur@e2e.test');
        await page.getByRole('navigation', { name: 'Espace personnel' }).getByRole('link', { name: 'Statistiques' }).click();
        await expect(page).toHaveURL(/\/seller\/stats$/);
        await expect(page).toHaveTitle('Statistiques - ggdeals');
        await expect(page.getByRole('heading', { level: 1, name: 'Statistiques' })).toBeVisible();
        for (const name of ['7 jours', '30 jours', '90 jours']) {
            await expect(page.getByRole('button', { name })).toBeVisible();
        }

        const main = page.getByRole('main');
        // Valeur affichée sous le libellé d'un indicateur.
        const indicateur = (libelle) =>
            main.getByRole('term').filter({ hasText: libelle }).locator('xpath=following-sibling::dd[1]');

        await expect(page.getByRole('region', { name: 'Mes gains' })).toContainText('Ventes de 14 jours ou plus, sans litige');
        await expect(indicateur('Solde disponible')).toHaveText('0,00 €');
        await expect(indicateur('Bloqué (délai de garantie)')).toHaveText('90,00 €');
        await expect(indicateur('Revenus')).toHaveText('90,00 €');
        await expect(indicateur('Clés vendues')).toHaveText('3');
        await expect(indicateur('Panier moyen')).toHaveText('30,00 €');
        await expect(main.getByText('Sur 30 jours').first()).toBeVisible();

        await expect(main.getByRole('heading', { level: 2, name: 'Avis des acheteurs' })).toBeVisible();
        await expect(main.getByText('3 ventes')).toBeVisible();
        await expect(main.getByText('Les acheteurs te voient comme « Nouveau vendeur » jusqu’à 3 notes.')).toBeVisible();

        const top = main.getByRole('region', { name: 'Jeux les plus vendus' });
        const ligneTop = top.getByRole('row').filter({ hasText: '1. Celeste E2E' });
        await expect(ligneTop.getByRole('cell', { name: '3', exact: true })).toBeVisible();
        await expect(ligneTop.getByRole('cell', { name: '90,00 €' })).toBeVisible();

        const statuts = main.getByRole('list', { name: 'Répartition des clés par statut' });
        await expect(statuts).toContainText('Vendue : 3 (75 %)');
        await expect(statuts).toContainText('Disponible : 1 (25 %)');

        // 2. Cliquer sur le bouton « 7 jours ».
        await page.getByRole('button', { name: '7 jours' }).click();
        await expect(page).toHaveURL(/\/seller\/stats\?period=7$/);
        await expect(page.getByText('Sur 7 jours : revenus 90,00 €, 3 clés vendues.')).toBeVisible();
        await expect(main.getByText('Sur 7 jours').first()).toBeVisible();
    });

    test.describe('Notifications de vente', () => {
        // Consomme l'état « non lue » des notifications du seeder : inutile de rejouer sur la même base.
        test.describe.configure({ retries: 0 });

        test('Les notifications de vente sont lues puis marquées comme lues', async ({ page }) => {
            // 1. Se connecter en vendeur (arrivée sur /profile) et lire le bouton de cloche.
            await seConnecter(page, 'vendeur@e2e.test');
            await expect(page).toHaveURL(/\/profile$/);
            const cloche = page.getByRole('button', { name: 'Notifications, 3 non lues' });
            await expect(cloche).toBeVisible();
            await expect(cloche).toContainText('3');

            // 2. Cliquer sur la cloche.
            await cloche.click();
            await expect(page.getByRole('heading', { level: 2, name: 'Notifications', exact: true })).toBeVisible();
            await expect(page.getByRole('button', { name: 'Tout marquer comme lu' })).toBeVisible();
            const entrees = page.getByRole('button', { name: /Clé vendue : Celeste E2E \(Steam\)/ });
            await expect(entrees).toHaveCount(3);
            await expect(page.getByRole('button', { name: /^Non lue\. Clé vendue : Celeste E2E \(Steam\)/ })).toHaveCount(3);
            await expect(entrees.first()).toContainText(/Gains\s:\s30,00\s€/);

            // 3. Cliquer sur « Tout marquer comme lu ».
            await page.getByRole('button', { name: 'Tout marquer comme lu' }).click();
            await expect(page.getByRole('button', { name: 'Notifications, aucune non lue' })).toBeVisible();
            await expect(entrees).toHaveCount(3);
            await expect(page.getByRole('button', { name: /^Non lue\./ })).toHaveCount(0);
            await expect(page.getByRole('status')).toHaveCount(0);

            // 4. Aller sur /seller/stats puis revenir sur /profile.
            await page.goto('/seller/stats');
            await expect(page).toHaveURL(/\/seller\/stats$/);
            await page.goto('/profile');
            await expect(page.getByRole('button', { name: 'Notifications, aucune non lue' })).toBeVisible();
        });
    });
});
