# Reste à planifier

- **Demande vendeur, étapes 3 et 4** : activer l'extension PHP `fileinfo` sur la machine qui lance les tests. Sans elle, l'envoi de la pièce d'identité échoue.
- **Panier, offre indisponible** : ajouter à `E2eSeeder` un jeu dédié dont la clé peut devenir indisponible.
- **Lien de réinitialisation du mot de passe** : l'e-mail n'est pas lisible pendant les tests (`MAIL_MAILER=array`).
- **Hors périmètre, services externes** : paiement et remboursement Stripe, assistant de jeux, recommandations intelligentes.

## Scénarios non rejouables

Six scénarios sont marqués « NON REJOUABLE » : ils consomment une donnée (clé signalée, litige tranché, demande approuvée…).
En CI, Playwright relance une fois un test en échec (`retries: 1`) sur la même base : la relance échouerait pour une autre raison et masquerait la vraie erreur. La relance est donc désactivée pour ces six tests (`test.describe.configure({ retries: 0 })`).
