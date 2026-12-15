# Plan de test : demande vendeur (/profile/seller-request)

## Application Overview

Parcours « Devenir vendeur » en 4 étapes (Type de compte, Identité, Paiement, Engagements), brouillon enregistré à chaque étape. Hors périmètre : règles serveur (tests/Feature/SellerOnboardingTest.php) et validation par un administrateur (administration.md). Isolation : le scénario crée son propre compte par /register (adresse unique `vendeur-${Date.now()}@e2e.test`, mot de passe « Explo-Pass-2026! ») et ne touche JAMAIS acheteur@e2e.test, qui ne doit pas recevoir de demande vendeur. LIMITE D'ENVIRONNEMENT : l'étape 2 exige un justificatif d'identité (PDF/JPG/PNG, 5 Mo max). Sur cette machine, le PHP n'a pas l'extension fileinfo : l'envoi d'un fichier valide produit une erreur 500 (« Unable to guess the MIME type as no guessers are available ») dans les journaux, et la page « Une erreur est survenue ». Ce n'est pas un bug de l'application. Les scénarios ci-dessous s'arrêtent donc AVANT l'envoi d'un fichier valide ; les étapes 3 (Paiement, IBAN) et 4 (Engagements : cases « Je ne vends que des clés obtenues légalement. » et une seconde case de conditions vendeur) n'ont pas pu être ouvertes et ne sont pas planifiées ; elles pourront l'être une fois fileinfo activé (php.ini : extension=fileinfo) ou avec un vendeur en brouillon créé par le seeder (SellerProfile::factory()->draft() ou profil complet sans demande). Libellés en double : sur l'étape 2, « Prénom » et « Nom » (utiliser exact: true pour « Nom »), « Adresse » (exact: true, sinon « Adresse e-mail » n'existe pas ici mais le nom est ambigu avec le fil) ; le bouton « Pièce d'identité » est un sélecteur de fichier (`input[type=file]`, un seul). La date de naissance est un champ `type=date` : saisir au format AAAA-MM-JJ.

## Test Scenarios

### 1. Demande vendeur

**Seed:** `e2e/tests/seed.spec.js`

#### 1.1. Un acheteur neuf choisit son type de compte et passe à l'étape Identité

**File:** `e2e/tests/demande-vendeur.spec.js`

**Steps:**
  1. Créer un compte via http://127.0.0.1:8100/register (adresse unique) puis, sur /profile, cliquer sur le lien « Devenir vendeur » de la section du même nom.
    - expect: URL /profile/seller-request, titre d'onglet « Devenir vendeur - ggdeals », h1 « Devenir vendeur », texte « Quatre étapes pour vendre tes clés. Ton brouillon est enregistré à chaque étape. »
    - expect: Navigation « Progression de l'inscription vendeur » : « Étape 1 sur 4 : Type de compte » et la liste Type de compte, Identité, Paiement, Engagements
    - expect: Deux boutons radio : « Particulier » (« Les acheteurs ne voient que ton pseudo. ») et « Professionnel »
  2. Cliquer sur « Continuer » sans rien choisir.
    - expect: Message « Choisis un type de compte. », on reste à l'étape 1
  3. Choisir le radio « Particulier » puis cliquer sur « Continuer ».
    - expect: L'URL devient /profile/seller-request?etape=2, texte « Étape 2 sur 4 : Identité »
    - expect: L'étape 1 est un lien « Type de compte (terminée) » vers ?etape=1
    - expect: Champs requis : « Pseudo public » (aide : « C'est le seul nom que verront les acheteurs, jamais ton identité. Évite ton vrai nom. »), « Prénom », « Nom », « Date de naissance », « Adresse », « Code postal », « Ville », « Téléphone » et « Pièce d'identité » (« PDF, JPG ou PNG, 5 Mo au plus. Elle n'est lisible que par l'équipe ggdeals. »)
    - expect: Lien « Retour » vers ?etape=1 et bouton « Continuer »

#### 1.2. Cas limite : l'étape Identité exige la pièce d'identité et on ne peut pas sauter d'étape

**File:** `e2e/tests/demande-vendeur.spec.js`

**Steps:**
  1. Avec un compte neuf (/register), faire l'étape 1 (Particulier, « Continuer »), puis remplir l'étape 2 : Pseudo public « AlicePlan42 », Prénom « Alice », Nom « Plan », Date de naissance « 1990-05-17 », Adresse « 1 rue des Tests », Code postal « 75001 », Ville « Paris », Téléphone « 0612345678 », sans choisir de fichier. Cliquer sur « Continuer ».
    - expect: Message « Ajoute ta pièce d'identité. » sous le champ « Pièce d'identité »
    - expect: On reste sur ?etape=2 (aucune erreur 500 : la validation refuse avant tout envoi de fichier)
  2. Ne PAS envoyer de fichier (limite fileinfo). Aller sur http://127.0.0.1:8100/profile/seller-request?etape=3.
    - expect: La page affiche « Étape 2 sur 4 : Identité » : l'étape demandée est ramenée à la plus avancée permise, l'étape 3 n'est pas accessible
  3. Aller sur http://127.0.0.1:8100/profile puis revenir sur http://127.0.0.1:8100/profile/seller-request.
    - expect: Le parcours reprend à l'étape 2 (type de compte conservé). Les champs texte de l'étape 2 ne sont pas conservés car l'étape n'a pas été enregistrée (observé : pseudo vide au retour)
