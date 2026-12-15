import { test } from '@playwright/test';

// Point de départ des agents Playwright (planner et generator) : l'accueil, en visiteur.
test('seed', async ({ page }) => {
    await page.goto('/');
});
