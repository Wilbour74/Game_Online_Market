import { expect, test } from '@playwright/test';
import { MOT_DE_PASSE, inscrire, seConnecter } from './comptes.js';

// spec: e2e/specs/administration.md
// seed: e2e/tests/seed.spec.js
// Administration : tableau de bord, commandes, offres, demandes vendeur et suspension.

test.describe('Administration', () => {
    test('L’admin consulte le tableau de bord, les commandes et les offres sans rien modifier', async ({ page }) => {
        // 1. Se connecter avec admin@e2e.test / password.
        await seConnecter(page, 'admin@e2e.test');
        await expect(page).toHaveURL(/\/admin$/);
        await expect(page).toHaveTitle('Administration - ggdeals');
        await expect(page.getByRole('heading', { level: 1, name: 'Tableau de bord' })).toBeVisible();

        // 2. Lire le tableau de bord (libellés fixes, valeurs non figées).
        const periode = page.getByRole('group', { name: 'Période' });
        for (const name of ['7 jours', '30 jours', '90 jours']) {
            await expect(periode.getByRole('button', { name })).toBeVisible();
        }

        const main = page.getByRole('main');
        for (const libelle of ['Volume de ventes', 'Frais de service encaissés', 'Commandes', 'Utilisateurs', 'Vendeurs', 'Clés disponibles', 'Clés vendues']) {
            await expect(main.getByRole('term').filter({ hasText: libelle }).first()).toBeVisible();
        }

        for (const name of ['Volume de ventes par jour', 'Commandes par statut', 'Ventes par genre', 'Top 5 des vendeurs', 'Top 5 des jeux']) {
            await expect(main.getByRole('heading', { level: 2, name })).toBeVisible();
        }
        const statuts = main.getByRole('list', { name: 'Répartition des commandes par statut' });
        for (const statut of ['Payée', 'En attente de paiement', 'Expirée']) {
            await expect(statuts).toContainText(statut);
        }
        await expect(main.getByRole('region', { name: 'Jeux les plus vendus' }).getByRole('row').nth(1)).toContainText('Celeste E2E');

        // 3. Cliquer sur le lien « Commandes » du menu.
        const menu = page.getByRole('navigation', { name: 'Espace personnel' });
        await menu.getByRole('link', { name: 'Commandes', exact: true }).click();
        await expect(page).toHaveURL(/\/admin\/orders$/);
        await expect(page).toHaveTitle('Commandes - ggdeals');
        await expect(page.getByRole('heading', { level: 1, name: 'Toutes les commandes' })).toBeVisible();

        const commandes = page.getByRole('region', { name: 'Liste des commandes' });
        for (const colonne of ['Numéro', 'Acheteur', 'Passée le', 'Payée le', 'Articles', 'Total', 'Statut']) {
            await expect(commandes.getByRole('columnheader', { name: colonne })).toBeVisible();
        }
        for (const numero of ['#3', '#2', '#1']) {
            const ligne = commandes.getByRole('row').filter({ has: page.getByRole('cell', { name: numero, exact: true }) });
            await expect(ligne).toContainText('Test Client');
            await expect(ligne).toContainText('31,50');
            await expect(ligne).toContainText('Payée');
        }

        // 4. Choisir « Expirée » dans « Filtrer par statut ».
        await page.getByLabel('Filtrer par statut').selectOption('Expirée');
        await expect(page).toHaveURL(/\/admin\/orders\?status=expired$/);
        await expect(page.getByText('Aucune commande', { exact: true })).toBeVisible();
        await expect(page.getByText('Aucune commande ne correspond à ce statut.')).toBeVisible();

        // 5. Cliquer sur « Offres », rechercher « Portal ».
        await menu.getByRole('link', { name: 'Offres' }).click();
        await expect(page.getByRole('heading', { level: 1, name: 'Offres' })).toBeVisible();
        await page.getByLabel('Rechercher une offre').fill('Portal');
        await page.getByRole('button', { name: 'Rechercher', exact: true }).click();
        await expect(page).toHaveURL(/\/admin\/keys\?search=Portal$/);
        await expect(page).toHaveTitle('Offres - ggdeals');

        const offres = page.getByRole('region', { name: 'Liste des offres' });
        const lignes = offres.getByRole('row');
        await expect(lignes).toHaveCount(2); // en-tête + une seule offre
        const portal = lignes.filter({ hasText: 'Portal E2E' });
        await expect(portal).toHaveCount(1);
        await expect(portal).toContainText('ggdeals');
        await expect(portal).toContainText('Steam');
        await expect(portal).toContainText('10,00 €');
        await expect(portal).toContainText('Disponible');
        // Le bouton « Retirer » est présent mais on ne clique JAMAIS dessus.
        await expect(portal.getByRole('button', { name: 'Retirer Portal E2E' })).toBeVisible();
        await expect(page.getByRole('button', { name: 'Effacer' })).toBeVisible();

        // 6. Remplacer la recherche par « zzzz ».
        await page.getByLabel('Rechercher une offre').fill('zzzz');
        await page.getByRole('button', { name: 'Rechercher', exact: true }).click();
        await expect(page).toHaveURL(/\/admin\/keys\?search=zzzz$/);
        await expect(page.getByText('Aucune offre', { exact: true })).toBeVisible();
        await expect(page.getByText('Aucune offre ne correspond à la recherche.')).toBeVisible();
    });

    test.describe('Demande vendeur', () => {
        // La demande de candidat@e2e.test est consommée (elle passe à « Vendeur ») : pas de rejeu automatique.
        test.describe.configure({ retries: 0 });

        test('L’admin approuve la demande vendeur de candidat@e2e.test', async ({ page }) => {
            // 1. Se connecter en admin puis cliquer sur « Utilisateurs ».
            await seConnecter(page, 'admin@e2e.test');
            await page.getByRole('navigation', { name: 'Espace personnel' }).getByRole('link', { name: 'Utilisateurs' }).click();
            await expect(page).toHaveURL(/\/admin\/users$/);
            await expect(page).toHaveTitle('Utilisateurs - ggdeals');
            await expect(page.getByRole('heading', { level: 1, name: 'Utilisateurs' })).toBeVisible();
            await expect(page.getByRole('status').filter({ hasText: 'Demandes vendeur en attente : 1' })).toBeVisible();
            await expect(page.getByLabel('Rechercher un utilisateur')).toBeVisible();

            const ligneDe = (email) => page.getByRole('listitem').filter({ hasText: email });

            const candidat = ligneDe('candidat@e2e.test');
            await expect(candidat).toContainText('Acheteur');
            await expect(candidat).toContainText('Demande en attente');
            for (const name of ['Approuver', 'Refuser', 'Changer le rôle', 'Suspendre']) {
                await expect(candidat.getByRole('button', { name })).toBeVisible();
            }

            const suspendu = ligneDe('suspendu@e2e.test');
            await expect(suspendu).toContainText('Suspendu');
            await expect(suspendu.getByRole('button', { name: 'Changer le rôle' })).toBeVisible();
            await expect(suspendu.getByRole('button', { name: 'Réactiver' })).toBeVisible();

            await expect(ligneDe('admin@e2e.test').getByRole('button')).toHaveCount(0);

            // 2. Rechercher candidat@e2e.test et déplier le dossier vendeur.
            await page.getByLabel('Rechercher un utilisateur').fill('candidat@e2e.test');
            await page.getByRole('button', { name: 'Rechercher', exact: true }).click();
            await expect(page).toHaveURL(/\/admin\/users\?search=candidat%40e2e\.test$/);
            await expect(candidat).toHaveCount(1);

            await candidat.getByText('Voir le dossier vendeur').click();
            await expect(candidat.getByRole('term').filter({ hasText: 'Type de compte' })).toBeVisible();
            await expect(candidat.getByRole('definition').filter({ hasText: 'Particulier' })).toBeVisible();
            await expect(candidat.getByRole('definition').filter({ hasText: '12 rue des Lilas, 75011 Paris' })).toBeVisible();
            await expect(candidat.getByRole('definition').filter({ hasText: '0612345678' })).toBeVisible();
            await expect(candidat.getByRole('definition').filter({ hasText: 'FR14 •••• •••• 2606' })).toBeVisible();
            for (const libelle of ['Pseudo public', 'Nom et prénom', 'Date de naissance']) {
                await expect(candidat.getByRole('term').filter({ hasText: libelle })).toBeVisible();
            }
            // Le lien vers la pièce d'identité existe mais on ne le suit pas.
            await expect(candidat.getByRole('link', { name: /Ouvrir la pièce d.identité/ }))
                .toHaveAttribute('href', /\/admin\/users\/\d+\/identity-document$/);

            // 3. Refuser sans motif : le dialogue reste ouvert avec une erreur.
            await candidat.getByRole('button', { name: 'Refuser' }).click();
            const refus = page.getByRole('dialog', { name: 'Refuser la demande vendeur ?' });
            await expect(refus).toContainText('La demande de Test Candidat sera refusée.');
            await expect(refus.getByLabel('Motif du refus (affiché au demandeur)')).toBeVisible();
            await refus.getByRole('button', { name: 'Refuser', exact: true }).click();
            await expect(refus).toBeVisible();
            await expect(refus.getByRole('alert')).toHaveText('Indique le motif du refus : le demandeur le verra.');

            // 4. Annuler, puis approuver la demande.
            await refus.getByRole('button', { name: 'Annuler' }).click();
            await expect(refus).toBeHidden();

            await candidat.getByRole('button', { name: 'Approuver' }).click();
            const approbation = page.getByRole('dialog', { name: 'Approuver la demande vendeur ?' });
            await expect(approbation).toContainText('Test Candidat obtiendra le rôle vendeur.');
            await approbation.getByRole('button', { name: 'Approuver', exact: true }).click();

            await expect(page.getByRole('status').filter({ hasText: 'Demande approuvée.' })).toBeVisible();
            await expect(candidat).toContainText('Vendeur');
            await expect(candidat).not.toContainText('Demande en attente');
            await expect(candidat.getByRole('button')).toHaveText(['Changer le rôle', 'Suspendre']);

            // 5. Ouvrir « Changer le rôle » puis annuler.
            await candidat.getByRole('button', { name: 'Changer le rôle' }).click();
            const role = page.getByRole('dialog', { name: 'Changer le rôle' });
            await expect(role).toContainText('Retirer le rôle vendeur n\'efface pas ses clés.');
            await expect(role.getByLabel('Nouveau rôle').getByRole('option')).toHaveText(['Acheteur', 'Vendeur', 'Administrateur']);
            await expect(role.getByRole('button', { name: 'Confirmer le rôle' })).toBeVisible();
            await role.getByRole('button', { name: 'Annuler' }).click();
            await expect(role).toBeHidden();
            await expect(candidat).toContainText('Vendeur');
        });
    });

    test('L’admin suspend un compte créé par le test, qui ne peut plus se connecter', async ({ page }) => {
        // 1. Créer un compte par /register, arriver sur /profile puis vider les cookies.
        const email = await inscrire(page, 'susp');
        await page.context().clearCookies();

        // 2. Se connecter en admin, rechercher le compte.
        await seConnecter(page, 'admin@e2e.test');
        await page.goto('/admin/users');
        await page.getByLabel('Rechercher un utilisateur').fill(email);
        await page.getByRole('button', { name: 'Rechercher', exact: true }).click();
        await expect(page).toHaveURL(/\/admin\/users\?search=/);

        const ligne = page.getByRole('listitem').filter({ hasText: email });
        await expect(ligne).toHaveCount(1);
        await expect(ligne).toContainText('Acheteur');
        await expect(ligne.getByRole('button', { name: 'Changer le rôle' })).toBeVisible();
        await expect(ligne.getByRole('button', { name: 'Suspendre' })).toBeVisible();

        // 3. Suspendre puis confirmer.
        await ligne.getByRole('button', { name: 'Suspendre' }).click();
        const dialogue = page.getByRole('dialog', { name: 'Suspendre ce compte ?' });
        await expect(dialogue).toContainText('sera déconnecté et ne pourra plus se connecter.');
        await dialogue.getByRole('button', { name: 'Suspendre', exact: true }).click();

        await expect(page.getByRole('status').filter({ hasText: 'Compte suspendu.' })).toBeVisible();
        await expect(ligne).toContainText('Suspendu');
        await expect(ligne.getByRole('button')).toHaveText(['Changer le rôle', 'Réactiver']);

        // 4. Vider les cookies et tenter de se connecter avec le compte suspendu.
        await page.context().clearCookies();
        await page.goto('/login');
        await page.getByLabel('Adresse e-mail').fill(email);
        await page.getByLabel('Mot de passe', { exact: true }).fill(MOT_DE_PASSE);
        await page.getByRole('button', { name: 'Se connecter' }).click();

        await expect(page.getByRole('alert').filter({ hasText: 'Ce compte est suspendu.' })).toBeVisible();
        await expect(page).toHaveURL(/\/login$/);
        await expect(page.locator('#email')).toHaveAttribute('aria-invalid', 'true');
    });
});
