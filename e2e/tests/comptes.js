import { expect } from '@playwright/test';

export const MOT_DE_PASSE = 'Explo-Pass-2026!';

/** Connecte un compte de database/seeders/E2eSeeder.php. La session doit être vierge. */
export async function seConnecter(page, email, motDePasse = 'password') {
    await page.goto('/login');
    await page.getByLabel('Adresse e-mail').fill(email);
    await page.getByLabel('Mot de passe', { exact: true }).fill(motDePasse);
    await page.getByRole('button', { name: 'Se connecter' }).click();
    await expect(page).not.toHaveURL(/\/login$/);
}

/** Inscrit un acheteur neuf (« Alice Plan ») et renvoie son adresse. La session doit être vierge. */
export async function inscrire(page, prefixe) {
    const email = `${prefixe}-${Date.now()}@e2e.test`;

    await page.goto('/register');
    await page.getByLabel('Prénom').fill('Alice');
    await page.getByLabel('Nom', { exact: true }).fill('Plan');
    await page.getByLabel('Adresse e-mail').fill(email);
    await page.getByLabel('Mot de passe', { exact: true }).fill(MOT_DE_PASSE);
    await page.getByLabel('Confirmer le mot de passe').fill(MOT_DE_PASSE);
    await page.getByRole('button', { name: 'Créer mon compte' }).click();
    await expect(page).toHaveURL(/\/profile$/);

    return email;
}
