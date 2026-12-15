import { expect, test } from '@playwright/test';
import { MOT_DE_PASSE } from './comptes.js';

// spec: e2e/specs/authentification.md
// seed: e2e/tests/seed.spec.js

test.describe('Authentification', () => {
    test('Un visiteur s’inscrit avec une adresse neuve puis se déconnecte', async ({ page }) => {
        const email = `auth-${Date.now()}@e2e.test`;

        // 1. Visiteur. Aller sur /register.
        await page.goto('/register');
        await expect(page).toHaveTitle('Créer un compte - ggdeals');
        await expect(page.getByRole('heading', { level: 1, name: 'Créer un compte' })).toBeVisible();

        const prenom = page.getByLabel('Prénom');
        const nom = page.getByLabel('Nom', { exact: true });
        const adresse = page.getByLabel('Adresse e-mail');
        const motDePasse = page.getByLabel('Mot de passe', { exact: true });
        const confirmation = page.getByLabel('Confirmer le mot de passe');
        for (const champ of [prenom, nom, adresse, motDePasse, confirmation]) {
            await expect(champ).toBeVisible();
            await expect(champ).toHaveJSProperty('required', true);
        }
        const main = page.getByRole('main');
        await expect(main.getByRole('link', { name: 'conditions générales de vente' })).toHaveAttribute('href', /\/cgv$/);
        await expect(main.getByRole('button', { name: 'Créer mon compte' })).toBeVisible();
        await expect(main.getByRole('link', { name: 'Se connecter' })).toHaveAttribute('href', /\/login$/);

        // 2. Remplir le formulaire puis cliquer sur « Créer mon compte ».
        await prenom.fill('Alice');
        await nom.fill('Plan');
        await adresse.fill(email);
        await motDePasse.fill(MOT_DE_PASSE);
        await confirmation.fill(MOT_DE_PASSE);
        await main.getByRole('button', { name: 'Créer mon compte' }).click();
        await expect(page).toHaveURL(/\/profile$/);
        await expect(page).toHaveTitle('Mon profil - ggdeals');
        const entete = page.getByRole('banner');
        await expect(entete.getByText('Alice Plan')).toBeVisible();

        // 3. Cliquer sur « Se déconnecter ».
        await entete.getByRole('button', { name: 'Se déconnecter' }).click();
        await expect(page).toHaveURL('/');
        await expect(page.getByRole('banner').getByRole('link', { name: 'Connexion' })).toBeVisible();

        // 4. Aller sur /profile.
        await page.goto('/profile');
        await expect(page).toHaveURL(/\/login$/);
        await expect(page).toHaveTitle('Connexion - ggdeals');
    });

    test('Cas limite : l’inscription refuse une adresse déjà utilisée et une confirmation différente', async ({ page }) => {
        // 1. Saisir une adresse existante et deux mots de passe différents.
        await page.goto('/register');
        const motDePasse = page.getByLabel('Mot de passe', { exact: true });
        const confirmation = page.getByLabel('Confirmer le mot de passe');
        await page.getByLabel('Prénom').fill('Test');
        await page.getByLabel('Nom', { exact: true }).fill('Explo');
        await page.getByLabel('Adresse e-mail').fill('acheteur@e2e.test');
        await motDePasse.fill('abc');
        await confirmation.fill('abd');
        await page.getByRole('button', { name: 'Créer mon compte' }).click();

        const main = page.getByRole('main');
        await expect(main.getByText('Cette valeur du champ adresse e-mail est déjà utilisée.')).toBeVisible();
        await expect(main.getByText('La confirmation du champ mot de passe ne correspond pas.')).toBeVisible();
        await expect(page).toHaveURL(/\/register$/);
        await expect(motDePasse).toHaveValue('');
        await expect(confirmation).toHaveValue('');
    });

    test('Mot de passe oublié : message neutre, et page protégée renvoyée vers la connexion', async ({ page }) => {
        // 1. Visiteur. Aller sur /profile/orders.
        await page.goto('/profile/orders');
        await expect(page).toHaveURL(/\/login$/);
        await expect(page).toHaveTitle('Connexion - ggdeals');
        const main = page.getByRole('main');
        await expect(main.getByRole('heading', { level: 1, name: 'Connexion' })).toBeVisible();
        await expect(page.getByRole('alert')).toHaveCount(0);
        await expect(main.getByRole('checkbox', { name: 'Rester connecté' })).toBeVisible();
        await expect(main.getByRole('link', { name: 'Mot de passe oublié ?' })).toHaveAttribute('href', /\/forgot-password$/);
        await expect(main.getByRole('link', { name: 'Créer un compte' })).toHaveAttribute('href', /\/register$/);

        // 2. Cliquer sur « Mot de passe oublié ? ».
        await main.getByRole('link', { name: 'Mot de passe oublié ?' }).click();
        await expect(page).toHaveURL(/\/forgot-password$/);
        await expect(page).toHaveTitle('Mot de passe oublié - ggdeals');
        await expect(main.getByText('Indique ton adresse e-mail : nous t’enverrons un lien pour en choisir un nouveau.')).toBeVisible();
        await expect(main.getByRole('button', { name: 'Envoyer le lien' })).toBeVisible();
        await expect(main.getByRole('link', { name: 'Retour à la connexion' })).toHaveAttribute('href', /\/login$/);

        // 3. Adresse inconnue : message neutre.
        const adresse = main.getByLabel('Adresse e-mail');
        await adresse.fill('inconnu-plan@e2e.test');
        await main.getByRole('button', { name: 'Envoyer le lien' }).click();
        await expect(main.getByText('Si un compte correspond à cette adresse, un lien de réinitialisation vient de lui être envoyé.')).toBeVisible();
        await expect(page).toHaveURL(/\/forgot-password$/);

        // 4. Adresse invalide : la validation native bloque l'envoi.
        const envois = [];
        page.on('request', (request) => {
            if (request.method() === 'POST') {
                envois.push(request.url());
            }
        });
        await adresse.fill('pas-un-email');
        await main.getByRole('button', { name: 'Envoyer le lien' }).click();
        await expect(adresse).toHaveAttribute('type', 'email');
        await expect(main.locator('input:invalid')).toHaveCount(1);
        expect(envois).toHaveLength(0);
    });
});
