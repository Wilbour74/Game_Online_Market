import { expect, test } from '@playwright/test';

// spec: e2e/specs/catalogue.md
// seed: e2e/tests/seed.spec.js
// Catalogue public en lecture seule : Portal, Hadès (GGDeals) et Celeste (VendeurE2E).

test.describe('Catalogue', () => {
    test('Le visiteur parcourt l’accueil puis le catalogue, trie et filtre par prix', async ({ page }) => {
        // 1. Visiteur. Aller sur / et lire la page.
        await page.goto('/');
        await expect(page).toHaveTitle('Clés de jeux garanties - ggdeals');
        await expect(page.getByRole('heading', { level: 1, name: 'Trouve ton prochain jeu. Moins cher, et garanti.' })).toBeVisible();

        const aLaUne = page.getByRole('link', { name: /À la une.*Portal E2E/ });
        await expect(aLaUne).toHaveAttribute('href', /\/games\/1$/);
        await expect(aLaUne).toContainText('-50 %');
        await expect(aLaUne).toContainText(/À partir de\s*10,00\s€/);

        const offres = page.getByRole('region', { name: 'Meilleures offres du moment' });
        const hades = offres.getByRole('link', { name: /Hadès E2E/ });
        await expect(hades).toHaveAttribute('href', /\/games\/2$/);
        await expect(hades).toContainText(/À partir de\s*20,00\s€/);

        // 2. Cliquer sur le lien « Parcourir le catalogue ».
        await page.getByRole('link', { name: 'Parcourir le catalogue' }).click();
        await expect(page).toHaveURL(/\/games$/);
        await expect(page).toHaveTitle('Catalogue des jeux - ggdeals');
        await expect(page.getByRole('heading', { level: 1, name: 'Catalogue des jeux' })).toBeVisible();

        const resultats = page.getByRole('region', { name: 'Résultats' });
        const filtres = page.getByRole('region', { name: 'Filtres' });
        const titres = resultats.getByRole('heading', { level: 2 });
        await expect(resultats.getByText('3 jeux')).toBeVisible();
        await expect(titres).toHaveText(['Portal E2E', 'Hadès E2E', 'Celeste E2E']);

        // 3. Dans la région « Résultats », choisir « Prix décroissant » dans « Trier par ».
        await resultats.getByLabel('Trier par').selectOption('Prix décroissant');
        await expect(page).toHaveURL(/sort=price_desc/);
        await expect(titres).toHaveText(['Celeste E2E', 'Hadès E2E', 'Portal E2E']);

        // 4. Saisir 15 dans « Prix max (€) » puis Tab (le filtre s'applique à la sortie du champ).
        const prixMax = filtres.getByRole('spinbutton', { name: 'Prix max (€)' });
        await prixMax.fill('15');
        await prixMax.press('Tab');
        await expect(page).toHaveURL(/price_max=15/);
        await expect(page).toHaveURL(/sort=price_desc/);
        await expect(titres).toHaveText(['Portal E2E']);

        // 5. Vider « Prix max (€) » puis Tab, et cocher « Epic Games ».
        await prixMax.fill('');
        await prixMax.press('Tab');
        await expect(page).not.toHaveURL(/price_max/);
        await expect(titres).toHaveCount(3);

        await filtres.getByRole('group', { name: 'Launcher d\'activation' }).getByRole('checkbox', { name: 'Epic Games' }).check();
        await expect(resultats.getByText('Aucun jeu', { exact: true })).toBeVisible();
        await expect(resultats.getByText('Aucun jeu ne correspond à ces filtres.')).toBeVisible();
        await expect(filtres.getByRole('button', { name: 'Réinitialiser les filtres' })).toBeVisible();
        await expect(resultats.getByRole('button', { name: 'Réinitialiser les filtres' })).toBeVisible();

        // 6. Cliquer sur « Réinitialiser les filtres » de la région « Résultats ».
        await resultats.getByRole('button', { name: 'Réinitialiser les filtres' }).click();
        await expect(resultats.getByText('3 jeux')).toBeVisible();
        await expect(titres).toHaveText(['Portal E2E', 'Hadès E2E', 'Celeste E2E']);
        await expect(filtres.getByRole('checkbox', { name: 'Epic Games' })).not.toBeChecked();
    });

    test('Cas limite : une recherche sans résultat affiche l’état vide et se réinitialise', async ({ page }) => {
        // 1. Aller sur /games et saisir « zzzz » dans le champ de recherche de la région « Filtres ».
        await page.goto('/games');
        const filtres = page.getByRole('region', { name: 'Filtres' });
        const resultats = page.getByRole('region', { name: 'Résultats' });
        const recherche = filtres.getByLabel('Rechercher un jeu');
        const titres = resultats.getByRole('heading', { level: 2 });

        await recherche.fill('zzzz');
        await expect(page).toHaveURL(/\/games\?search=zzzz$/);
        await expect(resultats.getByText('Aucun jeu', { exact: true })).toBeVisible();
        await expect(resultats.getByText('Aucun jeu ne correspond à ces filtres.')).toBeVisible();
        await expect(filtres.getByRole('button', { name: 'Effacer la recherche' })).toBeVisible();
        await expect(titres).toHaveCount(0);

        // 2. Cliquer sur « Effacer la recherche ».
        await filtres.getByRole('button', { name: 'Effacer la recherche' }).click();
        await expect(recherche).toHaveValue('');
        await expect(page).not.toHaveURL(/search=/);
        await expect(resultats.getByText('3 jeux')).toBeVisible();
        await expect(titres).toHaveCount(3);

        // 3. Saisir « portal » (minuscules) : la recherche ignore la casse.
        await recherche.fill('portal');
        await expect(page).toHaveURL(/search=portal/);
        await expect(titres).toHaveText(['Portal E2E']);
    });

    test('La fiche de jeu affiche le prix final, l’offre et gère un jeu inexistant', async ({ page }) => {
        // 1. Aller sur /games/1.
        await page.goto('/games/1');
        await expect(page).toHaveTitle('Portal E2E - ggdeals');
        await expect(page.getByRole('heading', { level: 1, name: 'Portal E2E' })).toBeVisible();

        const main = page.getByRole('main');
        const ariane = main.getByRole('navigation', { name: 'Fil d’Ariane' });
        await expect(ariane.getByRole('link', { name: 'Accueil' })).toHaveAttribute('href', /\/$/);
        await expect(ariane.getByRole('link', { name: 'Catalogue' })).toHaveAttribute('href', /\/games$/);
        await expect(main.getByText('Clé PC · Steam — à activer sur ton compte Steam')).toBeVisible();
        await expect(main.getByRole('link', { name: 'Comment activer ?' })).toHaveAttribute('href', /\/activation\/steam$/);
        await expect(main.getByText('Meilleure offre')).toBeVisible();
        await expect(main.getByText('-50 %').first()).toBeVisible();
        await expect(main.getByText('0,50 € de frais').first()).toBeVisible();
        await expect(main.getByText('10,50 €').first()).toBeVisible();
        await expect(main.getByText('Prix de référence : 20,00 €')).toBeVisible();
        await expect(main.getByText('1 clé disponible auprès des vendeurs')).toBeVisible();
        await expect(main.getByText('Le code de la clé n’est pas affiché avant l’achat.')).toBeVisible();

        // 2. Lire le tableau « Offres des vendeurs ».
        const tableau = main.getByRole('table');
        for (const name of ['Vendeur', 'Launcher', 'Type d’offre', 'Promotion', 'Prix final', 'Action']) {
            await expect(tableau.getByRole('columnheader', { name })).toBeVisible();
        }

        const lignes = tableau.getByRole('row');
        await expect(lignes).toHaveCount(2);
        const ligne = lignes.nth(1);
        await expect(ligne.getByRole('rowheader')).toContainText('GGDeals');
        await expect(ligne.getByRole('rowheader')).toContainText('Stock plateforme');
        await expect(ligne.getByRole('cell', { name: 'Steam' })).toBeVisible();
        await expect(ligne.getByRole('cell', { name: 'Clé standard' })).toBeVisible();
        await expect(ligne.getByRole('cell', { name: '—' })).toBeVisible();
        await expect(ligne.getByRole('cell', { name: /10,00\s€.*0,50\s€ de frais.*10,50\s€/ })).toBeVisible();
        // Le bouton est désactivé quelques instants avant l'hydratation.
        await expect(ligne.getByRole('button', { name: 'Ajouter', exact: true })).toBeEnabled();
        await expect(main.getByRole('link', { name: 'Garantie ggdeals incluse' })).toHaveAttribute('href', /\/garantie$/);
        await expect(main.getByRole('link', { name: 'Retour au catalogue' })).toHaveAttribute('href', /\/games$/);

        // 3. Cliquer sur « Retour au catalogue », puis aller sur /games/999.
        await main.getByRole('link', { name: 'Retour au catalogue' }).click();
        await expect(page).toHaveURL(/\/games$/);
        await expect(page.getByRole('heading', { level: 1, name: 'Catalogue des jeux' })).toBeVisible();

        const response = await page.goto('/games/999');
        expect(response.status()).toBe(404);
        await expect(page).toHaveTitle('Page introuvable - ggdeals');
        await expect(page.getByText('Erreur 404')).toBeVisible();
        await expect(page.getByRole('heading', { level: 1, name: 'Page introuvable' })).toBeVisible();
        await expect(page.getByRole('link', { name: 'Retour à l\'accueil' })).toBeVisible();
        await expect(page.getByRole('link', { name: 'Se connecter' })).toBeVisible();
    });
});
