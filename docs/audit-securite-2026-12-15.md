# Audit de sécurité — Game_Online_Market (ggdeals)

- **Date** : 2026-12-15
- **Périmètre** : audit statique du code Laravel (lecture seule) + reconnaissance passive de la production `ggdeals.store`.
- **Autorisation** : le propriétaire confirme contrôler le dépôt et le site de prod et autorise ce test.
- **Branche auditée** : `task/chat-rawg-tags` (commit `dddcd8e`).
- **Nature des tests prod** : exclusivement passifs (GET de pages publiques, en-têtes, TLS, cookies, fichiers sensibles — 1 GET chacun, débit faible). Aucune charge d'attaque, aucun accès à des données d'autrui.

> **Confidentialité** : aucun secret, jeton, clé, mot de passe, DSN ni donnée personnelle n'est recopié dans ce rapport. Les secrets sont référencés par emplacement et par nature.

---

## 1. Résumé exécutif

Le code applicatif présente une **posture de sécurité remarquablement solide** : contrôle d'accès par policies cohérent, intégrité du paiement vérifiée côté serveur, webhook Stripe signé, protections anti-escalade de privilège, uploads validés, stockage PII sur disques privés, production durcie (conteneur non-root, secrets Docker, Nginx bloquant les fichiers cachés).

**Le risque dominant n'est pas dans le code métier mais dans l'obsolescence des dépendances** : la pile PHP et JS embarque de nombreuses vulnérabilités connues, dont une **critique** côté framework.

### Décompte des constats

| Sévérité | Nombre |
|----------|--------|
| Critique | 1 |
| Élevé    | 3 |
| Moyen    | 3 |
| Faible   | 4 |
| Info     | 5 |

### 3 à 5 risques majeurs

1. **[Critique]** `laravel/framework` v13.11.2 porte une advisory critique « Token-based API guard Auth Bypass » (contournement d'authentification du guard par jeton). Pile de dépendances non mise à jour.
2. **[Élevé]** 14 advisories de sévérité élevée côté Composer (DoS `league/commonmark`, DoS validation numérique et corps JSON de `laravel/framework`, ReDoS `symfony/http-foundation`, confusion d'hôte Guzzle…).
3. **[Élevé]** 8 advisories de sévérité élevée côté npm (`nanoid`, `postcss`, `source-map-js`).
4. **[Moyen]** 63 advisories moyennes Composer, dont plusieurs classes offensives (XSS composants Blade, bypass du garde de mass-assignment, confusion d'hôte / injection d'URL dans les e-mails de reset).
5. **[Moyen]** CSP de production incomplète (seul `frame-ancestors 'none'`), et `APP_KEY` réelle commitée dans `.env.example`.

---

## 2. Constats détaillés

### CRITIQUE

#### C1 — Dépendance `laravel/framework` affectée par un contournement d'authentification (confirmé via `composer audit`)
- **Sévérité** : Critique
- **Emplacement** : `composer.lock` → `laravel/framework` **v13.11.2**
- **Description** : `composer audit` remonte une advisory **critique** : « Token-based API guard Auth Bypass ». Le projet installe `laravel/sanctum` et expose des routes d'authentification ; bien que l'interface publique repose sur l'auth de session (Inertia), le guard par jeton reste présent dans le framework.
- **Scénario d'exploitation** : selon les conditions de l'advisory, un attaquant pourrait contourner l'authentification sur un garde par jeton. Impact potentiel : accès non autorisé.
- **Recommandation** : exécuter `composer update laravel/framework` vers la dernière version corrective de la branche 13.x, puis rejouer `composer audit` jusqu'à disparition de l'entrée critique. À faire en priorité absolue.

---

### ÉLEVÉ

#### H1 — Pile de dépendances PHP obsolète (14 advisories élevées, confirmé via `composer audit`)
- **Sévérité** : Élevé (agrégat)
- **Emplacement** : `composer.lock`
- **Description** : 90 advisories au total sur 13 paquets (1 critique, 14 élevées, 63 moyennes, 12 faibles). Versions installées notables : `laravel/framework v13.11.2`, `league/commonmark 2.8.2`, `guzzlehttp/guzzle 7.10.4`, `symfony/http-foundation v8.0.8`, `symfony/http-kernel v8.0.12`. Advisories élevées marquantes :
  - `league/commonmark` : multiples DoS en temps quadratique (tables GFM, attributs, code fences, slugs, footnotes) et un **XSS** (filtre `on*` contourné via U+000C).
  - `laravel/framework` : DoS par validation numérique à exposant extrême, DoS par corps JSON forgé.
  - `symfony/http-foundation` : ReDoS dans `HeaderUtils::split()` via `Cache-Control`.
  - `symfony/http-kernel`, `guzzlehttp/guzzle` : confusion d'hôte / en-têtes transférés.
- **Scénario d'exploitation** : déni de service à distance par entrée forgée ; XSS stocké si du Markdown utilisateur est rendu via CommonMark (à vérifier : usage de CommonMark dans l'app).
- **Recommandation** : `composer update` global (ou ciblé sur les paquets listés), redéployer, et intégrer `composer audit` à la CI (échec du build si advisory >= élevée).

#### H2 — Dépendances npm vulnérables (8 advisories élevées, confirmé via `npm audit`)
- **Sévérité** : Élevé
- **Emplacement** : `package-lock.json` → `nanoid` (<=3.3.17), `postcss` (<=8.5.22), `source-map-js` (1.0.0–1.2.1)
- **Description** : `npm audit --omit=dev` remonte 8 vulnérabilités élevées. `postcss` et `source-map-js` sont surtout des outils de build (impact prod moindre), `nanoid` peut être runtime (boucle infinie sur taille négative/zéro).
- **Scénario d'exploitation** : DoS côté build ou runtime ; divulgation de fichiers `.map` arbitraires (postcss) lors de la compilation.
- **Recommandation** : `npm audit fix` puis rebuild et vérification de non-régression du bundle.

#### H3 — Absence de verrouillage automatisé des dépendances (processus)
- **Sévérité** : Élevé (organisationnel)
- **Emplacement** : `.github/` (pas de job d'audit), `composer.json` / `package.json`
- **Description** : rien n'empêche aujourd'hui un déploiement avec dépendances vulnérables (cf. C1/H1/H2). Aucun garde-fou CI constaté.
- **Recommandation** : ajouter à la CI `composer audit` et `npm audit --omit=dev` bloquants, plus Dependabot/renovate pour les mises à jour régulières.

---

### MOYEN

#### M1 — Nombreuses advisories moyennes Composer, dont classes offensives (confirmé via `composer audit`)
- **Sévérité** : Moyen
- **Emplacement** : `composer.lock`
- **Description** : 63 advisories moyennes. Les plus pertinentes pour cette app :
  - `laravel/framework` : « XSS via unescaped Stringable values in Blade component attribute bag », « Unescaped bound attributes on Blade dynamic components », « Eloquent mass-assignment guard bypass via attribute-name normalization mismatch », « File validation bypass via empty input colliding with an upload in `Request::all()` », « Open redirect bypass dans `enforceSameOrigin()` », « Unvalidated X-Forwarded-Prefix → injection d'URL dans les mails de reset ».
  - « SQL Injection in Laravel PostgreSQL Query Grammar » — **non applicable** ici (l'app est en MySQL), mais corrigée par la même mise à jour.
- **Scénario d'exploitation** : le bypass de mass-assignment et les XSS Blade sont théoriquement exploitables si les versions restent figées ; l'injection X-Forwarded-Prefix est pertinente car la prod tourne derrière un proxy de confiance (`TRUSTED_PROXIES=*`).
- **Recommandation** : couverte par la mise à jour de H1. Vérifier la configuration `TRUSTED_PROXIES` en prod (voir aussi I-config).

#### M2 — Politique CSP incomplète en production (confirmé en passif)
- **Sévérité** : Moyen
- **Emplacement** : `app/Http/Middleware/SecurityHeaders.php:19-23` ; en-tête observé sur `https://ggdeals.store` : `Content-Security-Policy: frame-ancestors 'none'`
- **Description** : la CSP ne contient que `frame-ancestors 'none'` (anti-clickjacking). Il n'y a pas de `default-src` / `script-src` / `object-src` / `base-uri`. En cas d'XSS (p. ex. via une future advisory CommonMark ou un composant mal échappé), aucune défense en profondeur ne limite l'exécution de script.
- **Scénario d'exploitation** : un vecteur XSS introduit n'importe où serait pleinement exploitable (exfiltration de session, actions au nom de l'utilisateur).
- **Recommandation** : définir une CSP restrictive (`default-src 'self'`, `script-src` limité aux bundles Vite, `object-src 'none'`, `base-uri 'self'`, `frame-ancestors 'none'`). Tester en `Content-Security-Policy-Report-Only` d'abord pour éviter de casser Vite/Inertia.

#### M3 — Clé applicative réelle commitée dans `.env.example`
- **Sévérité** : Moyen
- **Emplacement** : `.env.example:3` (`APP_KEY=base64:…`, secret présent et réel), également `DB_PASSWORD=root:27`
- **Description** : `.env.example` contient une `APP_KEY` base64 valide (pas un placeholder). La prod utilise bien un secret Docker distinct (`docker-stack.yml` → secret `app_key`), donc l'impact direct en prod est limité — mais toute instance (worktrees `.worktrees/`, dev, démo) qui copie `.env.example` hérite d'une clé publiquement connue, compromettant chiffrement de session, cookies et URLs signées de cette instance.
- **Scénario d'exploitation** : sur un environnement réutilisant cette clé, forge de cookies/sessions chiffrés et de signatures d'URL.
- **Recommandation** : remplacer la valeur de `.env.example` par `APP_KEY=` (vide) et laisser `php artisan key:generate` la produire. Faire de même pour `DB_PASSWORD`. Considérer la clé exposée comme brûlée et ne jamais la réutiliser.

---

### FAIBLE

#### F1 — Divulgation de versions technologiques (confirmé en passif)
- **Sévérité** : Faible
- **Emplacement** : réponse `https://ggdeals.store` → `X-Powered-By: PHP/8.4.28`, `Server: Caddy` + `Server: nginx`
- **Description** : la version exacte de PHP et la pile serveur sont annoncées, facilitant le ciblage de CVE.
- **Recommandation** : désactiver `expose_php` (php.ini `expose_php = Off`) pour supprimer `X-Powered-By` ; réduire les bannières `Server` au niveau Caddy/Nginx.

#### F2 — En-têtes de sécurité HTTP manquants (confirmé en passif)
- **Sévérité** : Faible
- **Emplacement** : réponses de `https://ggdeals.store` ; `app/Http/Middleware/SecurityHeaders.php`
- **Description** : sur les réponses HTML : pas de `X-Content-Type-Options: nosniff` (il n'est posé que sur les téléchargements de fichiers), pas de `Permissions-Policy`. `Strict-Transport-Security: max-age=31536000` présent mais sans `includeSubDomains` ni `preload`.
- **Recommandation** : ajouter `X-Content-Type-Options: nosniff` globalement dans `SecurityHeaders`, une `Permissions-Policy` minimale, et renforcer HSTS (`includeSubDomains; preload`) une fois les sous-domaines vérifiés en HTTPS.

#### F3 — Secrets faibles en dur dans `docker-compose.yml` (dev local)
- **Sévérité** : Faible
- **Emplacement** : `docker-compose.yml:97,99` (`MYSQL_ROOT_PASSWORD: root`, `MYSQL_PASSWORD: root`), `:203,259` (placeholders `local-dev-…-change-me`), `:234,288` (`POSTGRES_PASSWORD: glitchtip`/`umami`)
- **Description** : identifiants triviaux en clair pour le stack de développement. La **prod** (`docker-stack.yml`) utilise correctement des secrets Docker versionnés — pas d'exposition en prod.
- **Recommandation** : documenter que ce fichier est réservé au local ; s'assurer qu'aucun port base/dev n'est publié sur une interface publique. Ne jamais réutiliser ces valeurs ailleurs.

#### F4 — Advisories faibles des dépendances (confirmé via audits)
- **Sévérité** : Faible
- **Emplacement** : `composer.lock` (12 advisories faibles : XSS debug page, task output injection, markdown encoding…), `package-lock.json`
- **Description** : vulnérabilités à faible impact, couvertes par les mises à jour de H1/H2.
- **Recommandation** : traiter avec le même cycle de mise à jour.

---

### INFO

#### I1 — Répertoire parasite `C:/` versionnable dans le projet
- **Emplacement** : `C:/Users/khaln/AppData/Local/Temp/.composer/…/.htaccess` (chemin créé par erreur sous la racine du projet, `git status` : `?? C:/`)
- **Description** : un chemin Windows absolu a été matérialisé en arborescence dans le projet (cache Composer égaré). Non suivi par git aujourd'hui, mais risque de commit accidentel (fuite de chemins locaux).
- **Recommandation** : supprimer ce répertoire et l'ajouter à `.gitignore`.

#### I2 — `APP_DEBUG=true` / `APP_ENV=local` dans `.env` et `.env.example`
- **Emplacement** : `.env:4`, `.env.example:4`
- **Description** : normal en local. **À confirmer en test actif** que la prod a `APP_DEBUG=false` et `APP_ENV=production`. En passif : aucune page d'erreur détaillée (Ignition) observée, les probes renvoient des 404 propres — indice fort que debug est bien désactivé en prod, sans certitude (aucun 500 provoqué, conformément aux règles).
- **Recommandation** : vérifier la valeur du secret/variable d'environnement de prod.

#### I3 — `SESSION_SECURE_COOKIE` non documenté dans `.env.example`
- **Emplacement** : `config/session.php:172` (`'secure' => env('SESSION_SECURE_COOKIE')`), absent de `.env.example`
- **Description** : en passif, les cookies de prod portent bien `secure` (et `httponly` pour `ggdeals-session`), donc la prod est correctement configurée. Mais l'absence dans `.env.example` peut amener une instance à servir des cookies non-`Secure`.
- **Recommandation** : documenter `SESSION_SECURE_COOKIE=true` dans `.env.example` (pour les environnements HTTPS).

#### I4 — Assistant de chat public : charge catalogue et prompt injection
- **Emplacement** : `routes/web.php:112` (`/games/chat`, `throttle:10,1`), `app/Http/Controllers/GameAssistantController.php:42-61`
- **Description** : la route publique charge l'intégralité du catalogue `Games` à chaque requête (`::query()->with('types')->get()`), puis peut transmettre du texte utilisateur au modèle Ollama. Entrée bien bornée (max 12 messages, 1000 car.), réponse contrainte au catalogue. Prompt injection possible mais impact limité (le modèle ne peut que formuler une phrase ; les recommandations sont filtrées sur le catalogue réel). Léger coût de performance/DoS atténué par le throttle.
- **Recommandation** : mettre en cache le catalogue compact (déjà amorcé selon l'historique git) ; conserver le throttle.

#### I5 — `robots.txt` autorise toute indexation
- **Emplacement** : `https://ggdeals.store/robots.txt` (`Disallow:` vide)
- **Description** : choix fonctionnel (site marchand). Les routes sensibles sont protégées par authentification/policies et les documents PII par `X-Robots-Tag: noindex`.
- **Recommandation** : aucune action requise ; vérifier que les pages de compte ne sont pas indexables si souhaité.

---

## 3. Dépendances (CVE / advisories)

### Composer (`composer audit`) — 90 advisories / 13 paquets
| Sévérité | Nombre |
|----------|--------|
| Critique | 1 |
| Élevé    | 14 |
| Moyen    | 63 |
| Faible   | 12 |

Répartition par paquet (nb d'advisories) : `laravel/framework` 35, `league/commonmark` 15, `guzzlehttp/guzzle` 14, `symfony/http-foundation` 7, `guzzlehttp/psr7` 5, `symfony/routing` 4, `nesbot/carbon` 2, `symfony/http-kernel` 2, `symfony/mailer` 2, `laravel/pint` 1, `league/flysystem` 1, `symfony/mime` 1, `symfony/polyfill-intl-idn` 1.

Versions installées clés : `laravel/framework v13.11.2`, `league/commonmark 2.8.2`, `guzzlehttp/guzzle 7.10.4`, `guzzlehttp/psr7 2.10.1`, `symfony/http-foundation v8.0.8`, `symfony/http-kernel v8.0.12`, `symfony/routing v8.0.12`, `nesbot/carbon 3.11.4`.

**Advisory critique** : `laravel/framework` — « Token-based API guard Auth Bypass ».

### npm (`npm audit --omit=dev`) — 8 advisories élevées
- `nanoid` (<=3.3.17) — boucle infinie (taille négative/zéro).
- `postcss` (<=8.5.22) — path traversal / divulgation de fichiers `.map` via `sourceMappingURL`.
- `source-map-js` (1.0.0–1.2.1) — DoS de la boucle d'événements.

**Action** : `composer update` + `npm audit fix`, puis re-audit, puis intégration en CI.

---

## 4. Production — reconnaissance passive de `ggdeals.store`

### En-têtes et transport (confirmé)
- **TLS/HTTP** : HTTP/1.1 200, `Alt-Svc: h3` (HTTP/3 dispo), chaîne derrière `Caddy` puis `nginx`.
- **HSTS** : `Strict-Transport-Security: max-age=31536000` présent (sans `includeSubDomains`/`preload` — cf. F2).
- **Anti-clickjacking** : `X-Frame-Options: DENY` + `Content-Security-Policy: frame-ancestors 'none'` présents.
- **CSP** : limitée à `frame-ancestors` (cf. M2).
- **Referrer-Policy** : `strict-origin-when-cross-origin` présent.
- **Manquants** : `X-Content-Type-Options`, `Permissions-Policy` (cf. F2).
- **Divulgation** : `X-Powered-By: PHP/8.4.28` (cf. F1).

### Cookies (confirmé)
- `ggdeals-session` : `secure`, `httponly`, `samesite=lax`, `Max-Age=7200` — correct.
- `XSRF-TOKEN` : `secure`, `samesite=lax`, **sans** `httponly` — attendu (lu par le JS pour le CSRF Inertia/Axios).

### Fichiers sensibles (1 GET chacun, confirmé)
| Chemin | Statut |
|--------|--------|
| `/.env` | 403 (bloqué) |
| `/.git/HEAD`, `/.git/config` | 403 (bloqué) |
| `/storage/logs/laravel.log` | 404 |
| `/telescope` | 404 (non installé) |
| `/horizon` | 404 (non installé) |
| `/phpinfo.php` | 404 |
| `/composer.json` | 404 |
| `/vendor/autoload.php` | 404 |

→ Nginx bloque bien les fichiers cachés (`location ~ /\.(?!well-known) { deny all; }`, `docker/nginx/prod.conf:32`). Ni Telescope ni Horizon ne sont présents (absents de `composer.json`).

### Bundles JS (confirmé)
- **Pas de source map exposée** : `/build/assets/app-*.js.map` → 404.
- **Pas de secret fuité** : le SDK Sentry/GlitchTip est bundlé (code SDK), mais aucune clé `sk_live`/`pk_live`/`pk_test` ni DSN réel détecté. Le DSN frontend éventuel (`VITE_SENTRY_DSN`) est public par conception.
- `robots.txt` autorise tout (cf. I5).

### Durcissement de déploiement observé (code, positif)
- Conteneur PHP de prod en **utilisateur non-root** (`docker/php/Dockerfile.prod:63` → `USER www-data`).
- Secrets de prod via **Docker secrets** (`docker-stack.yml`, `docker/php/entrypoint.sh`), jamais en clair dans l'image.
- `APP_KEY` / `STRIPE_*` / `DB_*` / `MAIL_PASSWORD` gérés comme secrets versionnés.

---

## 5. Points forts confirmés (défense en place)

Ces éléments ont été audités et jugés corrects — à préserver lors des mises à jour :

- **Paiement Stripe** : webhook à signature vérifiée (`StripePaymentService::verifyWebhook`), prix **recalculés côté serveur** depuis la base (`PaymentCheckoutService::reserveCart`), montant total et devise **revérifiés** avant création de commande (`complete()`), **idempotence** par `lockForUpdate` + contrôle de statut, CSRF désactivé uniquement pour `stripe/webhook` (`bootstrap/app.php:45`).
- **Contrôle d'accès / IDOR** : policies systématiques par propriété (`OrderPolicy`, `KeyReportPolicy`, `GamesKeysPolicy`, `UserPolicy`) ; routes admin derrière `role:admin` ; documents d'identité et captures servis depuis des **disques privés** via `Gate::authorize`, avec `Cache-Control: private, no-store` et CSP `sandbox` pour les captures.
- **Anti-escalade de privilège** : `UserAccountService` interdit de changer son propre rôle, de se suspendre, et protège le dernier administrateur ; verrouillage transactionnel contre les courses.
- **Mass-assignment** : modèles en `$fillable` explicite ; `forceFill` toujours alimenté par des données validées (FormRequest).
- **Injection SQL** : tous les `whereRaw`/`orderByRaw`/`selectRaw` utilisent des liaisons paramétrées ou des constantes/colonnes figées (aucune concaténation d'entrée utilisateur).
- **XSS** : aucun `{!! !!}` Blade, aucun `v-html` côté Vue ; échappement par défaut d'Inertia/Vue.
- **Uploads** : pièce d'identité et capture validées par `mimes` **et** `mimetypes`, SVG exclu, taille bornée, stockage hors webroot.
- **Auth** : throttle login (5 essais, clé e-mail+IP hachée HMAC), reset de mot de passe standard Laravel (invalidation des jetons sur changement d'e-mail), `EncryptHistoryMiddleware` activé.
- **Fuite de secrets** : clé RAWG **scrubée** des exceptions (`ImportGamesJob`, exception non chaînée) ; Sentry `send_default_pii=false` + `before_send` scrubber.
- **SSRF** : aucun appel HTTP piloté par une URL fournie par l'utilisateur (RAWG, CheapShark, Steam, Ollama = URLs de configuration).

---

## 6. À tester en ACTIF ultérieurement (avec accord, non exécuté ici)

Par ordre de priorité :

1. **Confirmer l'exploitabilité réelle de l'advisory critique C1** (guard par jeton) après inventaire des usages Sanctum/token — puis valider la correction par mise à jour.
2. **Vérifier `APP_DEBUG=false` et `APP_ENV=production` en prod** en provoquant de façon contrôlée une erreur 500 (page Ignition ?) — non tenté en passif.
3. **Tester la CSP** en conditions réelles après durcissement (mode report-only), pour s'assurer qu'aucune XSS n'est exploitable (en lien avec l'advisory XSS CommonMark/Blade).
4. **Injection X-Forwarded-Prefix / confusion d'hôte** (advisories symfony/laravel) contre la prod derrière Caddy (`TRUSTED_PROXIES=*`) : vérifier que les URLs de reset de mot de passe ne peuvent pas être détournées vers un hôte attaquant.
5. **Contrôle d'accès authentifié (IDOR) en conditions réelles** : avec deux comptes de test autorisés, tenter d'accéder aux commandes, signalements, captures et documents d'identité d'autrui (confirmer que les policies tiennent côté runtime).
6. **Intégrité du paiement de bout en bout** en mode test Stripe : rejeu de webhook, montant falsifié, double finalisation (idempotence).
7. **Abus du chat / rate limiting** : vérifier le comportement sous charge et les tentatives de prompt injection.
8. **Upload malveillant** : fichiers polyglottes, double extension, dépassement MIME réel sur la pièce d'identité et la capture.

---

*Fin du rapport.*
