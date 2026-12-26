# Revue complète du projet — 2026-12-25

Base revue : main `d34d94f` (PR #261 et #262 comprises). Périmètre : `web/`, `mobile/`,
`mobile-livreur/`, intégration continue, livraison et documents. Décisions D1–D17 inchangées,
aucune décision nouvelle, aucune réception terrain prononcée.

## Verdict

Le socle est sain : isolation entre sociétés, contrat backend ↔ apps, signature FedaPay,
issues de course et retraits tiennent, et tout est vert sur la base revue. La revue a trouvé
des défauts d'argent **hors des chemins déjà verrouillés par #255/#256** : versements d'agence,
portefeuille prépayé, webhook, remises d'espèces, recettes, salaires et relevés. Ils sont
corrigés ici, chacun avec un test. Restent ouverts la livraison des APK, la réception humaine
et la montée de version de Laravel.

## Corrigé dans cette revue

| Priorité | Défaut | Conséquence | Correctif |
|---|---|---|---|
| P1 | `FedaPayController::approve()` validait « approuvé » **avant** de créditer. | Un incident pendant le crédit laissait le client débité et jamais crédité ; le renvoi répondait « already processed ». Même défaut pour l'abonnement. | Statut et crédit dans une seule transaction ; échec → rien n'est écrit, réponse 500, FedaPay renvoie. |
| P1 | `HubPaymentRepository` ne vérifiait ni statut ni verrou. | Un versement d'agence déjà décaissé pouvait l'être de nouveau (double-clic, page restée ouverte), ou être modifié, rejeté, supprimé. | Relecture sous verrou dans l'état attendu, comme les retraits marchands. |
| P1 | `WalletRepository::delete()` retranchait toujours le montant. | Supprimer un **débit** le prélevait une seconde fois. | Un débit supprimé est rendu, une recharge supprimée est reprise, une seule fois. |
| P1 | Solde prépayé relu sans verrou. | Deux recharges simultanées : une seule comptée (11 000 au lieu de 12 000, reproduit). | Verrou marchand, le même que `WalletDebit`. |
| P1 | Remise d'espèces corrigée ou supprimée depuis une autre agence. | La remise était défaite sur la caisse de l'agence **connectée** : deux caisses fausses. | Agence qui a reçu la remise seulement ; soldes sous verrou. |
| P1 | Recettes et salaires sans transaction. | Un incident laissait la moitié des écritures. | Tout ou rien, soldes sous verrou. |
| P1 | Relevés : marchand non verrouillé. | Tâche de minuit et bouton « Générer » au même instant : deux relevés pour les mêmes colis (reproduit). | Marchand verrouillé en première lecture. |
| P1 | Dépendances PHP : 165 avis de sécurité sur 26 paquets, dont 3 critiques. | L'import Excel des colis passe par PhpSpreadsheet (2 critiques). | Mise à jour des seuls paquets touchés et de leurs dépendances, `composer.json` inchangé : 44 avis sur 4 paquets, aucun critique. |
| P2 | Une recharge créditée pouvait être « rejetée » en gardant son crédit. | État et solde contradictoires. | Seule une demande en attente se rejette. |
| P2 | SMS en échec → « Erreur » affichée après un crédit réussi. | L'administrateur recommence. | Le SMS part après la transaction, son échec est journalisé. |
| P2 | « Modifier » une demande de versement d'agence rendait l'écran du panneau marchand. | Erreur 500 à chaque clic ; et une agence pouvait réécrire la demande d'une voisine. | Bon écran, bouton « Annuler » corrigé, périmètre de l'agence. |
| P2 | `POST /register` de l'API : 60 SMS par minute et par adresse. | Le site est borné à 20 depuis S131. | Même borne. |
| P2 | Limiteur `connexion` : un champ inutile ajouté à la requête changeait de compteur. | La borne de 5 essais par compte ne jouait plus sur les codes SMS ; restait 30 par adresse. | Le champ compté est celui que la route lit. |
| P3 | Virements et dépenses : refus « solde insuffisant » sans annuler la transaction ouverte. | Écritures en suspens ; soldes relus sans verrou. | Annulation explicite, verrous. |
| P3 | Apps : le délai de 20 s s'arrêtait aux en-têtes. | Réseau figé pendant le corps : chargement sans fin. | Le délai couvre la lecture du corps ; S144, S147 et S148 conservés. |

## Preuves

| Contrôle | Résultat |
|---|---|
| Laravel, avant | 1 544 tests / 54 493 assertions, verts |
| Laravel, après correctifs **et** dépendances | 1 558 tests / 54 557 assertions, verts |
| Concurrence (deux connexions MariaDB 10.11) | 12 cas / 187 assertions, verts ; les quatre nouveaux échouent sur l'ancien code |
| Jest | marchand 253, livreur 248, verts ; typage et lint sans erreur |
| Tests ajoutés | `MoneyMovementIntegrityTest` (11 cas, dont 9 rouges avant correction), `HubPaymentRequestScreenTest`, quatre cas dans `tests/MySql`, un cas de délai par app, un cas de limiteur |

Un premier passage Jest, lancé en même temps que les autres suites, a dépassé le délai de 5 s
sur trois tests ; les trois passages suivants, seuls, sont verts. Expo Doctor n'a pas été rejoué
ici (hôte Expo hors du réseau autorisé) : la CI le fait.

## Reste ouvert

1. **APK — fait le 2026-12-26** : ba48bce4 (marchand, Maestro 7/7) et f14150cd (livreur, Maestro en cours),
   run 51904600362 depuis 4b8444e, preuves `recette/revue-2026-12-25/` ; installation et terrain restent à
   constater. Constat d'origine : les versions 24a31c53 / b97b5fce sont antérieures à la clôture technique et à cette
   revue. Le dernier essai (run 47182206482, 2026-12-03) ne montre plus `EAS_QUOTA` : il a été
   coupé par la limite de 50 minutes du job alors que les deux builds attendaient encore. Vérifier
   d'abord sur le tableau de bord Expo si ces builds ont abouti ; ils ne contiennent de toute
   façon pas le correctif de délai ci-dessus. Relancer après fusion, au besoin avec une limite plus longue.
2. **Laravel 10 n'est plus corrigé.** Les 44 avis restants (dont 4 élevés : validation numérique,
   corps JSON, règle courriel, `serializable-closure`) demandent Laravel 12 et dompdf 3. C'est un
   chantier à part, à planifier après la réception du pilote.
3. **Création de colis non idempotente.** Si l'app perd la réponse de `parcel/store` et que le
   marchand recommence, le colis et son débit sont doublés. Correctif proposé : une clé d'idempotence
   envoyée par l'app et retenue par `web/`. C'est une évolution du contrat, non faite ici.
4. **Choix à faire par le porteur** : l'administrateur peut rejeter une recharge FedaPay en attente
   que le client paie ensuite. Le paiement est alors journalisé « à rapprocher », sans crédit
   automatique. Garder ce rapprochement manuel, ou interdire ce rejet.
5. **npm** : 13 avis (marchand) et 17 (livreur), presque tous dans l'outillage de compilation ;
   à reprendre avec la prochaine version d'Expo.
6. **Données déjà écrites** : ces correctifs n'ajustent aucun solde passé. Rechercher en production les
   versements d'agence décaissés deux fois, les débits de portefeuille supprimés et les paiements
   FedaPay approuvés dont la recharge est restée en attente.
   `php artisan beninlink:soldes-passes` les liste en lecture seule
   (`docs/guides/comptabilite/soldes-passes.md`) ; à exécuter sur le serveur.
7. **Réception humaine** inchangée : huit cas terrain, neuf contrôles, cinq PME, installation livreur.
