# Plan de test : profil (informations, mot de passe, fermeture du compte)

## Application Overview

Page /profile d'un acheteur. Hors périmètre : règles serveur (tests/Feature/ProfileTest.php, Auth/PasswordUpdateTest.php, AccountClosureTest.php, AccountSecurityTest.php). Isolation obligatoire : l'acheteur acheteur@e2e.test n'est JAMAIS utilisé ici (ni connexion, ni changement de mot de passe, ni suppression). Chaque scénario crée son propre compte par /register avec une adresse unique `profil-${Date.now()}@e2e.test` et le mot de passe « Explo-Pass-2026! ». Un compte créé par inscription n'a ni commande ni vente : la fermeture le supprime définitivement (message « Ton compte a été supprimé. »). Après l'inscription, la redirection arrive sur /profile (vérifié) ; vérifier l'URL plutôt que d'attendre une adresse supposée. Libellés en double sur /profile : deux boutons « Enregistrer » (informations personnelles en premier, mot de passe en second : cibler par région/formulaire ou `.nth()`) ; « Mot de passe actuel », « Nouveau mot de passe », « Confirmer le mot de passe » (utiliser `exact: true` sur « Mot de passe ») ; « Prénom » / « Nom » (`exact: true`) ; « Supprimer le compte » est à la fois un titre, un bouton de la page et un bouton du dialogue : cibler `getByRole('dialog')` pour la confirmation. La section « Devenir vendeur » (lien vers /profile/seller-request) est traitée dans demande-vendeur.md. Aucun contrôle de mot de passe compromis n'a été observé.

## Test Scenarios

### 1. Profil

**Seed:** `e2e/tests/seed.spec.js`

#### 1.1. Modifier ses informations puis son mot de passe

**File:** `e2e/tests/profil.spec.js`

**Steps:**
  1. Créer un compte via http://127.0.0.1:8100/register (Prénom « Alice », Nom « Plan », adresse unique, mot de passe « Explo-Pass-2026! ») ; on arrive sur /profile.
    - expect: Titre d'onglet « Mon profil - ggdeals », h1 « Mon profil »
    - expect: Menu « Espace personnel » : liens « Mon profil », « Mes commandes », « Mes signalements »
    - expect: Sections : « Informations personnelles » (champs préremplis Alice, Plan, adresse), « Devenir vendeur », « Modifier le mot de passe », « Supprimer le compte »
  2. Remplacer le Prénom par « Alicia » puis cliquer sur le premier bouton « Enregistrer ».
    - expect: Un message « Profil mis à jour. » (`role=status`, avec bouton « Fermer ») s'affiche
    - expect: Le nom dans l'en-tête devient « Alicia Plan »
  3. Dans « Modifier le mot de passe », saisir « mauvais » en mot de passe actuel, « Nouveau-Pass-2026! » en nouveau mot de passe et en confirmation, puis cliquer sur le second « Enregistrer ».
    - expect: Message d'erreur « Le mot de passe est incorrect. » sous « Mot de passe actuel »
    - expect: Aucun message de succès
  4. Saisir le bon mot de passe actuel « Explo-Pass-2026! » avec le même nouveau mot de passe et cliquer sur le second « Enregistrer ».
    - expect: Message « Mot de passe mis à jour. »
    - expect: Les trois champs de mot de passe sont vidés

#### 1.2. Fermer son compte : mauvais mot de passe refusé, bon mot de passe supprime le compte

**File:** `e2e/tests/profil.spec.js`

**Steps:**
  1. Créer un compte neuf via /register (adresse unique), arriver sur /profile et cliquer sur le bouton « Supprimer le compte » de la page.
    - expect: Dialogue « Veux-tu vraiment supprimer ton compte ? » avec « Cette action est irréversible. Saisis ton mot de passe pour la confirmer. », champ « Mot de passe », boutons « Annuler » et « Supprimer le compte »
  2. Dans le dialogue, saisir « mauvais » et cliquer sur « Supprimer le compte ».
    - expect: Le dialogue reste ouvert avec « Le mot de passe est incorrect. »
    - expect: Le compte existe toujours (on est toujours sur /profile)
  3. Saisir le vrai mot de passe « Explo-Pass-2026! » et cliquer sur « Supprimer le compte » du dialogue.
    - expect: Redirection vers http://127.0.0.1:8100/ avec le message « Ton compte a été supprimé. » (`role=status`, pas `alert`)
    - expect: L'en-tête affiche le lien « Connexion » (session fermée)
  4. Aller sur http://127.0.0.1:8100/login et essayer de se reconnecter avec l'adresse supprimée et le même mot de passe.
    - expect: Connexion refusée : le champ #email est marqué aria-invalid="true" (comme dans parcours.spec.js), message « Ces identifiants ne correspondent à aucun compte. », l'URL reste /login
