import { expect, test } from '@playwright/test';

// Données : database/seeders/E2eSeeder.php.

test('un visiteur cherche un jeu et l’ajoute au panier', async ({ page }) => {
    await page.goto('/games');
    await expect(page.getByRole('heading', { name: 'Hadès E2E' })).toBeVisible();

    await page.getByRole('region', { name: 'Filtres' }).getByLabel('Rechercher un jeu').fill('Portal');
    await expect(page.getByRole('heading', { name: 'Hadès E2E' })).toBeHidden();

    await page.getByRole('link', { name: 'Portal E2E' }).click();
    await expect(page.getByRole('heading', { level: 1, name: 'Portal E2E' })).toBeVisible();

    await page.getByRole('button', { name: 'Ajouter', exact: true }).click();
    const cart = page.getByRole('dialog', { name: 'Mon panier' });
    await expect(cart.getByRole('link', { name: 'Portal E2E' })).toBeVisible();
    await expect(cart).toContainText('1 clé');
});

test('un acheteur se connecte, un mauvais mot de passe est refusé', async ({ page }) => {
    await page.goto('/login');
    await page.getByLabel('Adresse e-mail').fill('acheteur@e2e.test');
    await page.getByLabel('Mot de passe', { exact: true }).fill('mauvais');
    await page.getByRole('button', { name: 'Se connecter' }).click();
    await expect(page.locator('#email')).toHaveAttribute('aria-invalid', 'true');

    await page.getByLabel('Mot de passe', { exact: true }).fill('password');
    await page.getByRole('button', { name: 'Se connecter' }).click();
    await expect(page).toHaveURL(/\/profile$/);
});
