# Dossier de clôture — actualisation du 2026-10-14

Référence de livraison : main `c6b6611` / PR #259 ; clôture technique #256,
Claude #255 et S150 / #257 conservés.
D1–D16 conservées, D17 confirmée par le porteur le 2026-10-14. **Réception finale
non prononcée**. Ce dossier rassemble les livrables et les preuves disponibles ;
les résultats terrain manquants restent à obtenir.

## Versions et preuves disponibles

| Élément | Référence vérifiable |
|---|---|
| **Marchand courant** | Build ba48bce4-32e2-42d4-bf27-d0a3fb9aa0eb, source 4b8444e (2026-12-26) ; `recette/revue-2026-12-25/marchand-build.json` contient URL et SHA-256 ; Maestro 7/7 (`marchand-maestro.json`) ; installation à constater |
| **Livreur courant** | Build f14150cd-6981-471c-aa8f-721294b22c74, source 4b8444e (2026-12-26) ; `recette/revue-2026-12-25/livreur-build.json` ; Maestro en cours (`livreur-maestro.json`) ; installation à constater |
| Marchand historique avant clôture | Build 24a31c53-618c-4de8-b97f-08d185cadd2c, source 334fd3c ; `recette/revue-2026-10-13/marchand-build.json` contient URL et SHA-256 ; Maestro et installation à confirmer |
| Marchand Android historique | 7/7 sur l’APK 4bd04f43 avec trois boutons ; `recette/lot-16/profil-marchand-maestro.json` |
| Confirmation physique marchand historique | Sur 4bd04f43, installation et accès au Profil confirmés par le porteur ; `recette/lot-16/profil-telephone.json` — accès Profil uniquement |
| Livreur historique avant clôture | Build b97b5fce-71c9-471b-b879-942c68ef4460, source 334fd3c ; `recette/revue-2026-10-13/livreur-build.json` ; Maestro et installation à confirmer |
| Livreur Android historique | 4/4 sur da6298ae ; historique et résultats dans `recette/lot-16/maestro-resultats.json` ; installation physique à confirmer |
| Contrôles de code intégrés | CI main `38594876361` verte : 1 543 tests Laravel / 54 492 assertions, 252 / 247 Jest, Doctor 21/21 par app, 8 essais concurrents / 140 assertions ; `recette/cloture-technique/ci-main.json` |
| Serveurs | Déploiements VPS et recette réussis dans le même run, source `bd3805d` |
| CI de livraison | PR #259, run `38603217900` vert : mêmes 1 543 tests / 54 492 assertions, Jest 252 / 247, Doctor 21/21 et 8 essais concurrents / 140 assertions après patches Expo ; `recette/cloture-technique/ci-livraison.json` |
| Tentative du 2026-10-14 (historique) | Run `38604867641` depuis c6b6611 : **EAS_QUOTA pour les deux apps** après contrôles verts ; aucun APK produit, Maestro non exécuté. `recette/cloture-technique/eas-quota.json` |
| Comptabilité technique | 89 tests / 450 assertions ; PDF/CSV fictifs concordants ; `recette/lot-17/README.md` et `controles.json` |
| DAT | `BeninLink_Documentation_maitre_DAT.docx`, version documentaire actualisée au 2026-10-14 ; décisions et état du pilote resynchronisés |
| Exploitation | Guides `guides/infra/` : déploiement, file, supervision, sauvegarde et reprise ; infrastructure déclarée opérationnelle dans Claude S109/S110 |

Un commit ultérieur qui ne change que CI/documentation ne change pas le code
embarqué dans ces APK. Toujours identifier séparément le source APK, le source
du workflow et le SHA réellement servi par le serveur pendant la recette.

## Ce qui reste pour clore le projet

| Bloc | Reste observable | Suivi / responsable |
|---|---|---|
| Lot 16 — recette intégrée | Huit cas R1–R8 ; inscription/SMS complète, cycle entre les trois apps, photo/signature, réseau mobile, paiements sandbox, GPS/push et droits ; installation livreur et deux Android différents | `guides/recette-pilote/lot-4-suivi.csv`, parcours M/L/A/S du guide ; porteur, transporteur, PME et livreur |
| Lot 17 — métier et visuel | Neuf lignes C1–C4/V1–V4/L6 : concordance réelle, avis comptable/PDF, comptes D16, écrans et besoin de signature facultative sur retour | `guides/recette-pilote/lot-17-suivi.csv` ; expert-comptable, transporteur, porteur et PME |
| Lot 18 — pilote et réception | Chaque PME réalise un colis création → livraison → relevé et une recharge sandbox créditée une seule fois ; retours traités, absence de blocage confirmée et réception décidée | `guides/recette-pilote/lot-18-pme-suivi.csv`, `retours-modele.csv` ; cinq PME et porteur |

Les observations peuvent servir à plusieurs contrôles : un même colis pilote
peut documenter R8, M2/M4/M7, L4/L5 et C1. Il ne s'agit pas de 22 essais
indépendants ni d'un nombre fixé de nouvelles PR de code. Corriger uniquement
les défauts effectivement reproduits, puis rejouer le cas corrigé.

## Réception à renseigner après les essais

Date de décision : **à renseigner**. Responsable de réception : **porteur**.
Versions serveur/APK : **à identifier dans les preuves de recette**.
Résultats des cinq PME : **à recueillir**. Anomalies bloquantes : **à évaluer
sur les retours réels**. Avis comptable et contrôles visuels : **à recueillir**.
Décision : **en attente**.

Le guide impose deux téléphones Android différents en réseau mobile, un colis
réel de bout en bout et une recharge FedaPay sandbox créditée pour **chacune
des cinq PME**, ainsi qu'aucune anomalie bloquante ouverte. Les identifiants de
comptes, coordonnées et pièces contenant des données réelles restent dans
l'espace de recette autorisé ; le dépôt contient des alias et références sans
secret. Le modèle de retours existant contient une ligne d'exemple, qui n'est
pas une anomalie terrain observée.

La mise à jour du DAT ferme la dette documentaire de resynchronisation E6
pour cet état du code ; le dossier de réception reste à compléter avec les
observations finales. Le programme pilote et les lots 16–18 ne sont pas clos
par la seule publication de ce dossier.

Disponibilité au 2026-10-13 : le porteur répond « Disponibilité encore à organiser ».
Les cinq PME et le téléphone livreur restent à mobiliser ; installation livreur
non confirmée. Cette réponse ne vaut pas exécution des essais.

Organisation pratique : [fiche de séance](guides/recette-pilote/SEANCE.md).
Date à convenir ; versions, ordre des opérations et preuves à relever y sont
regroupés. Les suivis existants restent la source des résultats observés.

Revue historique : `REVUE_FINALE_CLAUDE_2026_10_13.md`. Les trois P1 sont
traités par Claude #255 et la clôture #256 ; la CI intégrée vérifie les
transitions / retraits concurrents sur MariaDB avec lectures courantes MySQL
(`innodb_snapshot_isolation=OFF`). D17 est confirmée. Le DAT est resynchronisé
avec cet état et S150 ; les observations terrain restent à recueillir.

Correctifs après revue finale : [CLOTURE_TECHNIQUE.md](CLOTURE_TECHNIQUE.md).
Les P1 de la revue sont traités dans le code ; preuves de concurrence dédiées.
CI finale consignée ; nouveaux APK et Maestro à établir avant réception. Versions 24a31c53/b97b5fce
antérieures à ce chantier. Ne pas appliquer les observations anciennes aux
nouveaux builds sans les rejouer. Les suivis humains restent inchangés.

## Clôture technique validée

PR #256 fusionnée, Claude #255 et S150/#257 intégrés. CI 38592851179 verte :
1543 tests / 54492 assertions Laravel, Jest 252/247, typage/lint et Doctor
21/21/app ; huit cas concurrents / 140 assertions et répétition de déploiement.
Référence : `recette/cloture-technique/ci.json` et `CLOTURE_TECHNIQUE.md`.

Les helpers historiques #255 sont relayés par les transactions communes de
`lockOutcomeParcel` et `MerchantWithdrawalService` ; son contrat public et
ses tests sont conservés. Nouveaux APK et Maestro requis : 24a31c53/b97b5fce
précèdent ces corrections. Les huit cas terrain, neuf contrôles humains,
cinq PME et la décision de réception restent ouverts ; D17 confirmée le 2026-10-14.

## Blocage de livraison identifié

Le propriétaire du compte Expo `ulrichseglas-team` rétablit le quota de builds
ou indique son renouvellement. Une éventuelle modification de formule relève
de ce propriétaire. Nouvelle exécution de « Builds EAS de recette » depuis
main avec `les-deux` après disponibilité du quota ; conserver projets,
identifiants natifs et clés de signature existants. Publier alors rapports
et checksums, rejouer Maestro puis identifier les versions installées.
Les comptes Maestro restent vérifiés ; aucun nouveau secret demandé dans le chat.

## Mise à jour du 2026-12-25

Le refus de quota n'est plus observé : le run EAS 47182206482 (2026-12-03, main) a été
coupé par la limite de 50 minutes du job, les deux builds encore en attente chez Expo.
Aucun APK ni rapport consigné. [Revue complète](REVUE_COMPLETE_2026_12_25.md) :
correctifs d'argent, dépendances PHP et points ouverts. Réception humaine inchangée.

## Mise à jour du 2026-12-26 — APK de clôture produits

Run EAS 51904600362 depuis main 4b8444e : marchand ba48bce4 et livreur f14150cd, FINISHED.
Maestro sans écriture ni capture : marchand 7/7 (51983840185), livreur en cours (51998817051).
Le blocage de livraison décrit plus haut est levé. Preuves : `recette/revue-2026-12-25/`.
Ces passages sur émulateur ne valent ni installation sur téléphone, ni recette terrain :
huit cas terrain, neuf contrôles humains et cinq PME restent ouverts, réception non prononcée.
