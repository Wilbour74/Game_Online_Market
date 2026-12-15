import { expect, test } from '@playwright/test';

// spec: e2e/specs/surprise.md
// seed: e2e/tests/seed.spec.js

test.describe('Surprends-moi', () => {
    test('Un tirage filtré affiche un jeu, la relance indique qu’il n’y a plus de nouveau jeu', async ({ page }) => {
        // 1. Visiteur. Aller sur /surprise.
        await page.goto('/surprise');
        await expect(page).toHaveTitle('Surprends-moi - ggdeals');
        await expect(page.getByRole('heading', { level: 1, name: 'Surprends-moi' })).toBeVisible();

        const form = page.getByRole('form', { name: 'Filtres du tirage' });
        await expect(form.getByLabel('Genre').getByRole('option')).toHaveText(['Tous les genres']);
        await expect(form.getByLabel('Budget').getByRole('option')).toHaveText([
            'Aucun budget',
            '10 € maximum',
            '20 € maximum',
            '30 € maximum',
        ]);
        await expect(form.getByLabel('Launcher').getByRole('option')).toHaveText([
            'Tous',
            'Steam',
            'Epic Games',
            'GOG',
            'EA app',
            'Ubisoft Connect',
        ]);
        await expect(form.getByLabel('En promotion uniquement')).not.toBeChecked();
        await expect(form.getByRole('button', { name: 'Lancer le dé' })).toBeVisible();

        const result = page.getByRole('region', { name: 'Résultat du tirage' });
        await expect(result).toContainText('Ton prochain jeu t’attend.');
        await expect(result).toContainText('Appuie sur « Lancer le dé » pour en tirer un au hasard.');

        // 2. Choisir Steam et 10 € maximum, puis lancer le dé.
        await form.getByLabel('Launcher').selectOption('Steam');
        await form.getByLabel('Budget').selectOption('10 € maximum');
        await form.getByRole('button', { name: 'Lancer le dé' }).click();

        const article = result.getByRole('article');
        await expect(article.getByRole('heading', { level: 2, name: 'Portal E2E' })).toBeVisible();
        await expect(article).toContainText('Jeu vidéo · Steam');
        await expect(article).toContainText('À partir de 10,00 €');
        await expect(article).toContainText('Prix du marché : 20,00 €');
        await expect(article).toContainText('-50 %');
        await expect(article).toContainText('1 offre');
        await expect(article.getByRole('button', { name: 'Ajouter au panier' })).toBeVisible();
        await expect(article.getByRole('button', { name: 'Relancer' })).toBeVisible();
        await expect(article.getByRole('link', { name: 'Voir la fiche' })).toHaveAttribute('href', /\/games\/1$/);
        const status = page.getByRole('status');
        await expect(status).toContainText('Jeu tiré : Portal E2E, à partir de 10,00 €, réduction de 50 %.');

        // 3. Cliquer sur « Relancer ».
        await article.getByRole('button', { name: 'Relancer' }).click();
        await expect(status).toContainText('Tu as tout vu ! On repart de zéro.');
        await expect(article.getByRole('heading', { level: 2, name: 'Portal E2E' })).toBeVisible();

        // 4. Cliquer sur le lien « Voir la fiche ».
        await article.getByRole('link', { name: 'Voir la fiche' }).click();
        await expect(page).toHaveURL(/\/games\/1$/);
        await expect(page.getByRole('heading', { level: 1, name: 'Portal E2E' })).toBeVisible();
    });

    test('Cas limite : des filtres sans jeu correspondant affichent un message et aucun jeu', async ({ page }) => {
        // 1. Aller sur /surprise, choisir GOG et lancer le dé.
        await page.goto('/surprise');
        const form = page.getByRole('form', { name: 'Filtres du tirage' });
        const result = page.getByRole('region', { name: 'Résultat du tirage' });
        await form.getByLabel('Launcher').selectOption('GOG');
        await form.getByRole('button', { name: 'Lancer le dé' }).click();
        await expect(result).toContainText('Aucun jeu ne correspond, élargis tes filtres.');
        await expect(page.getByRole('status')).toContainText('Aucun jeu ne correspond, élargis tes filtres.');
        await expect(page.getByRole('article')).toHaveCount(0);
        await expect(page.getByRole('button', { name: 'Ajouter au panier' })).toHaveCount(0);

        // 2. Remettre « Tous » et relancer le dé.
        await form.getByLabel('Launcher').selectOption('Tous');
        await form.getByRole('button', { name: 'Lancer le dé' }).click();
        await expect(result.getByRole('heading', { level: 2, name: /^(Portal E2E|Hadès E2E|Celeste E2E)$/ })).toBeVisible();
        await expect(result).not.toContainText('Aucun jeu ne correspond');
    });
});
