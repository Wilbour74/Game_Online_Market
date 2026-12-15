# Plan de test : authentification (inscription, déconnexion, mot de passe oublié, page protégée)

## Application Overview

Parcours d'authentification de ggdeals. La connexion avec mauvais puis bon mot de passe est déjà couverte par parcours.spec.js, les règles serveur par tests/Feature/Auth/*. Isolation : la base est partagée. Aucun scénario ne modifie ni ne supprime acheteur@e2e.test. Chaque inscription crée son propre compte avec une adresse unique, par exemple `auth-${Date.now()}@e2e.test`, et le mot de passe de test « Explo-Pass-2026! » (8 caractères minimum ; aucun contrôle de mot de passe compromis ni appel externe n'a été observé : Password::defaults() n'est pas personnalisé dans le code). Le compte créé reste en base (pas de nettoyage : adresse unique). Le scénario du mot de passe oublié n'utilise PAS acheteur@e2e.test : adresse inconnue uniquement (aucun e-mail réel envoyé ; le lien de réinitialisation n'est pas testable sans lecture du courrier). Libellés en double : sur /register, utiliser `getByLabel('Mot de passe', { exact: true })` (sinon « Confirmer le mot de passe » correspond aussi) et `getByLabel('Nom', { exact: true })` (sinon « Prénom » correspond, la recherche est insensible à la casse). Le message « Cette valeur du champ adresse e-mail est déjà utilisée. » sert de cas d'erreur car acheteur@e2e.test existe (on ne s'y connecte pas).

## Test Scenarios

### 1. Authentification

**Seed:** `e2e/tests/seed.spec.js`

#### 1.1. Un visiteur s'inscrit avec une adresse neuve puis se déconnecte

**File:** `e2e/tests/authentification.spec.js`

**Steps:**
  1. Visiteur. Aller sur http://127.0.0.1:8100/register.
    - expect: Titre d'onglet « Créer un compte - ggdeals », h1 « Créer un compte »
    - expect: Champs « Prénom », « Nom », « Adresse e-mail », « Mot de passe », « Confirmer le mot de passe », tous requis
    - expect: Lien « conditions générales de vente » vers /cgv, bouton « Créer mon compte », lien « Se connecter » vers /login
  2. Remplir Prénom « Alice », Nom « Plan », une adresse unique en @e2e.test, mot de passe et confirmation « Explo-Pass-2026! », puis cliquer sur « Créer mon compte ».
    - expect: Redirection vers http://127.0.0.1:8100/profile (seulement si aucune page protégée n'a été visitée avant dans la même session : sinon l'inscription renvoie vers cette page)
    - expect: Titre d'onglet « Mon profil - ggdeals », nom « Alice Plan » dans l'en-tête et un bouton « Se déconnecter »
  3. Cliquer sur « Se déconnecter ».
    - expect: Redirection vers l'accueil http://127.0.0.1:8100/, l'en-tête affiche le lien « Connexion »
  4. Aller sur http://127.0.0.1:8100/profile.
    - expect: Redirection vers http://127.0.0.1:8100/login (titre « Connexion - ggdeals »)

#### 1.2. Cas limite : l'inscription refuse une adresse déjà utilisée et une confirmation différente

**File:** `e2e/tests/authentification.spec.js`

**Steps:**
  1. Aller sur http://127.0.0.1:8100/register, saisir Prénom « Test », Nom « Explo », adresse « acheteur@e2e.test », mot de passe « abc », confirmation « abd », puis cliquer sur « Créer mon compte ».
    - expect: La page reste sur /register (aucun compte créé, pas de redirection)
    - expect: Message sous l'adresse : « Cette valeur du champ adresse e-mail est déjà utilisée. »
    - expect: Message sous le mot de passe : « La confirmation du champ mot de passe ne correspond pas. »
    - expect: Les deux champs de mot de passe sont vidés

#### 1.3. Mot de passe oublié : message neutre, et page protégée renvoyée vers la connexion

**File:** `e2e/tests/authentification.spec.js`

**Steps:**
  1. Visiteur. Aller sur http://127.0.0.1:8100/profile/orders.
    - expect: Redirection vers http://127.0.0.1:8100/login, titre « Connexion - ggdeals », h1 « Connexion »
    - expect: Aucun message d'alerte n'est affiché (contrairement au parcours panier)
    - expect: Présence de la case « Rester connecté », du lien « Mot de passe oublié ? » (/forgot-password) et du lien « Créer un compte »
  2. Cliquer sur « Mot de passe oublié ? ».
    - expect: Titre d'onglet « Mot de passe oublié - ggdeals », texte « Indique ton adresse e-mail : nous t’enverrons un lien pour en choisir un nouveau. », bouton « Envoyer le lien », lien « Retour à la connexion »
  3. Saisir une adresse inconnue (par exemple inconnu-plan@e2e.test, JAMAIS acheteur@e2e.test) et cliquer sur « Envoyer le lien ».
    - expect: Message « Si un compte correspond à cette adresse, un lien de réinitialisation vient de lui être envoyé. » (identique pour une adresse inconnue : pas de fuite d'existence de compte)
    - expect: L'URL reste /forgot-password
  4. Saisir « pas-un-email » et cliquer sur « Envoyer le lien ».
    - expect: Le champ est de type email : la validation native du navigateur bloque l'envoi (aucune nouvelle requête)
