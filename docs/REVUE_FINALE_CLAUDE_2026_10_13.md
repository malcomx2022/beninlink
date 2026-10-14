# Revue finale après corrections Claude — 2026-10-13

Base revue : main `70dd0ede30b0aea8147e25d4075cac09cefd7185`, PR #251–253.
Dernière session numérotée S149 ; revue Claude du 13 octobre ajoutée ensuite.
Option A/D1–D16 conservées ; D17 reste proposée, non actée par cette revue.

## Plan de revue et actualisation

1. Lire les corrections Claude et leurs tests contre le code courant.
2. Relire transitions, retraits, sérialisation et appels des deux apps.
3. Rejouer les tests ciblés et vérifier la CI main.
4. Consigner les limites et actualiser les références de recette devenues anciennes.
Aucune correction de logique métier ni nouvelle décision dans cette tranche.

## Verdict

Les corrections Claude protègent les scénarios séquentiels testés et les appels
restent alignés avec le backend. La revue ne permet pas de déclarer le projet
clos : des risques financiers de concurrence et une exposition de données
internes subsistent. Les preuves terrain restent ouvertes.

## Constats prioritaires

| Priorité | Constat vérifié dans le code | Conséquence et suite |
|---|---|---|
| P1 | `DeliveryManParcelController.php:65–70` renvoie les événements Eloquent bruts ; `ParcelRepository.php:340–341` charge `user`. `User.php:129–133` ne masque que password/remember_token. | Un livreur autorisé sur la course peut recevoir OTP, échéance et jetons du personnel associés aux événements. Constat F de Claude confirmé pour cette route. Servir une charge utile explicitement limitée ; tester l’absence des champs internes sur les routes authentifiées concernées. Le suivi public corrigé n’est pas rouvert. |
| P1 | Garde `notConcludable()` dans le contrôleur avant l’écriture ; `parcelDelivered()` lit le statut avant `DB::transaction()` (`ParcelRepository.php:2363–2377`), sans verrou ni relecture verrouillée. | Deux requêtes peuvent toutes deux passer le contrôle avant la première écriture. La protection séquentielle de Claude ne démontre pas l’unicité des écritures concurrentes. Sérialiser la transition sur le colis, revérifier propriété/statut sous verrou et tester deux connexions MySQL. Risque déduit du code, non reproduit ici sous concurrence. |
| P1 | `PaymentRequestController.php:store/update` compare montant + demandes en attente avant `repo->store/update`. Le dépôt `MerchantPanel/PaymentRequest` ouvre sa transaction après cette comparaison, sans verrou marchand commun. | Deux demandes simultanées peuvent chacune voir le même disponible et dépasser ensemble le solde. Réserver le disponible dans une transaction avec verrou commun et revalidation, pour API et panneau. Risque déduit du code, non reproduit ici sous concurrence ; test séquentiel vert ne l’exclut pas. |
| P2 | Pagination des comptes/retraits limitée à 10 au dépôt, sans métadonnées attendues par l’app (constat 2.5 Claude). | Comptes ou historique au-delà de la première page invisibles ; étendre le filet S78 aux dépôts imbriqués, puis adapter contrat et apps. |
| P2 | `NormalizePhoneNumbers` normalise customer_phone béninois sans distinguer la destination (constat 2.2 Claude). | Numéro CEDEAO local à huit chiffres transformé en numéro béninois. Choix de saisie/normalisation à arrêter et tester ; indicatif complet requis provisoirement pour l’essai export. |
| P2 | Dossier et fiche de séance issus du lot 18 citent encore les APK 4bd04f43/da6298ae comme courants. | Actualisés dans cette tranche vers les nouveaux APK Claude ; les validations des anciens APK restent historiques et limitées à ces versions. |

Autres constats Claude non annulés : statistiques et dates du profil livreur,
filtres de date invalides, cadence FedaPay, périmètre d’inscription avant un
second transporteur, listes non bornées et enveloppes. Voir §6 du
[rapport Claude](REVUE_BACKEND_MOBILE_2026_10_13.md). Ils ne sont pas présentés
comme tous résolus par une CI verte.

## Vérifications exécutées

- Laravel PHP 8.3, SQLite en mémoire : `BackendMobileAlignmentTest`, **18 tests,
  95 assertions**, réussis. Aucune donnée réelle ni appel SMS/paiement.
- Jest `src/api/client.test.ts` et `src/domain/parcelStatus.test.ts` :
  **35 tests marchand**, **38 tests livreur**, réussis.
- CI main [38441555401](https://github.com/malcomx2022/beninlink/actions/runs/38441555401) :
  suites backend, Expo ×2, orchestration Maestro, répétition et déploiements
  VPS/recette tous réussis. Le job d’orchestration teste les scripts ; il ne
  signifie pas un passage des APK sur Android.
- Suite complète rapportée et consignée par Claude : 1475 tests / 52133
  assertions Laravel et 244 tests par app. Non rejouée intégralement localement
  dans cette revue ; CI main complète verte vérifiée directement.

## Versions et réception

Nouveaux APK depuis `334fd3cbbde697198f4fd62e0cc7d6ed5460df62` :
**marchand 24a31c53**, **livreur b97b5fce**, rapports dans
`recette/revue-2026-10-13/`. Ils embarquent les dernières corrections d’app.
Aucun nouveau passage Maestro ni installation physique confirmé à ce stade.
La confirmation Profil sur l’ancien APK reste une preuve historique valide,
pas une validation des nouvelles versions.

Avant réception : traiter les P1 et vérifier leur correction ; rejouer Maestro
sur ces APK (ou leurs remplaçants si corrigés), puis huit cas terrain, neuf
contrôles humains et chaque parcours des cinq PME. Disponibilités encore à
organiser. D17 est une règle réversible actuellement implémentée, à confirmer
par le porteur ; la revue ne vaut pas cet accord.

## Suivi des constats — 2026-10-14

L'état de cette revue demeure historique. Les P1 et les corrections techniques
suivantes sont livrés dans PR #255 / #256, intégrés avec Claude S150 / #257.
Main `bd3805d` : CI `38594876361` verte, 1 543 tests / 54 492 assertions,
252 / 247 Jest, Doctor 21/21 et 8 essais concurrents / 140 assertions ; VPS
et recette déployés. Voir [CLOTURE_TECHNIQUE.md](CLOTURE_TECHNIQUE.md).
D17 confirmée explicitement par le porteur : « Confirmer cette règle ».
Les APK antérieurs ne prouvent pas la nouvelle clôture ; builds EAS / Maestro
à reprendre. Huit cas terrain, neuf contrôles humains et cinq PME ouverts.
