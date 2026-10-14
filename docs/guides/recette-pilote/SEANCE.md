# Fiche de séance — recette finale des trois applications

Actualisée le 2026-10-14 après Claude S150 et clôture #256. Date de séance : **à convenir**.
Disponibilités : **encore à organiser**, selon le porteur. Cette fiche organise
les essais des lots 16–18 ; elle ne constitue pas leur résultat.

## Avant la séance

Le porteur mobilise les cinq PME, le livreur et le transporteur ; il réserve
les avis comptables et visuels aux responsables du suivi lot 17. Prévoir deux
Android différents en réseau mobile. Garder les coordonnées et identifiants
réels dans l'espace de recette autorisé ; utiliser PME-01 à PME-05 dans le dépôt.

Versions disponibles **avant clôture technique** :

Les deux APK ci-dessous précèdent #256 : ils ne servent pas à valider les
correctifs de clôture. Nouveaux builds puis Maestro à établir avant séance ;
consulter [le dossier de clôture](../../DOSSIER_CLOTURE.md) pour leur identification.

- [APK marchand 24a31c53](https://expo.dev/artifacts/eas/hSMsM6mPFo9EdXH36dJLUkZHHZTzHqcOS2YPU7b7eQg.apk), source 334fd3c.
  Version antérieure : installation et parcours non confirmés. La confirmation
  Profil sur l’ancien APK 4bd04f43 reste historique.
- [APK livreur b97b5fce](https://expo.dev/artifacts/eas/Om0vQAUe3e2V9pSdrYQt6vsEg-nCeLhXs37OvB-dhxs.apk), source 334fd3c.
  Installation physique à confirmer avant ses parcours.
- Web : https://recette.beninlink.app ; API : https://recette.beninlink.app/api/v10.
  La CI38594876361 a déployé bd3805d sur recette ; le transporteur relève aussi
  le SHA réellement servi au moment de la séance, par le processus existant.
  Un HTTP 200 ne suffit pas à identifier cette version.

Rapports complets et checksums : [marchand](../../recette/revue-2026-10-13/marchand-build.json)
et [livreur](../../recette/revue-2026-10-13/livreur-build.json).
Les comptes Maestro ont été vérifiés ; leurs identifiants sont users.unique_id.
Ne pas recopier leurs secrets dans cette fiche. Identifier les comptes réellement
utilisés pour chaque parcours ; les comptes d'amorçage fictifs du guide ne sont
pas les cinq PME réelles. Ne pas réinstaller ni réensemencer le serveur existant.

## Déroulement

| Passage | Opérations et observations | Où consigner |
|---|---|---|
| Accès et inscription | Connexions des rôles ; formulaire marchand, refus par champ et inscription complète avec réception/validation SMS ; récupération de mot de passe selon le guide | Cas du [lot 4](lot-4-suivi.csv) et parcours M1/M9/M10 du [guide](README.md) |
| Un colis par PME | Devis et création, affectation dans le back-office, course livreur, livraison et encaissement, suivi côté marchand ; relever attendu/observé sur la même référence de colis | [Cinq PME](lot-18-pme-suivi.csv), cas lot 4 et M2/M4/L2–L5 |
| Périphériques et autres issues | Photo, signature et effacement, position avec autorisation/refus, notifications ; livraison partielle, retour, export et droits selon les cas existants | Guide M/L/A/S et lot 4 ; V4/L6 du [lot 17](lot-17-suivi.csv) |
| Une recharge par PME | FedaPay sandbox, retour dans l'app et crédit serveur ; vérifier l'absence de double crédit selon le scénario existant | Colonne recharge du suivi PME et M5 ; aucun paiement réel requis |
| Relevé et avis | Émettre le relevé via le back-office ; comparer app/web/PDF/CSV/journal et ouvrir le PDF sur téléphone ; recueillir avis comptable, comptes D16 et retours visuels | M7/A2, C1–C4 et V1–V4 du lot 17 |
| Bilan | Renseigner tous les résultats, regrouper les défauts et décider de la reprise ou de la réception | [Dossier de clôture](../../DOSSIER_CLOTURE.md) |

Le guide contient les scénarios détaillés et les critères de sortie ; cette
séquence ne les remplace pas. Tous les cas restent à couvrir, même si une seule
observation sert à plusieurs contrôles. L'accès Profil déjà confirmé n'établit
pas la réussite des autres fonctions du profil ni du contrôle V3 complet.

## Preuves et défauts

À chaque résultat : date de séance, versions serveur/builds, appareils/réseau,
cas, attendu, observé et référence de preuve. Conserver les pièces contenant des
données réelles dans l'espace autorisé, avec référence sans secret dans les CSV.

Un essai non réalisé reste `a_executer`. Une réussite exige son observation ;
un échec conserve le résultat observé et la référence du défaut. Utiliser
[retours-modele.csv](retours-modele.csv) pour écran, étapes, attendu/observé et
versions. Sa ligne d'exemple n'est pas un défaut du pilote.

Pour un défaut bloquant : arrêter le parcours concerné, conserver la preuve,
reproduire et corriger par PR, produire un APK identifié si le code mobile
change, puis reprendre le cas. Ne pas effacer l'historique de l'échec.

## Fin de séance

Le porteur vérifie les huit cas terrain, les neuf contrôles humains et les cinq
lignes PME. Chaque PME doit avoir son colis réel création → livraison → relevé
et sa recharge sandbox créditée une seule fois. Les parcours marchand/livreur
sont observés sur deux Android différents en réseau mobile ; les autres critères
du guide sont remplis et aucune anomalie bloquante n'est ouverte.

La décision de réception et sa date sont renseignées par le porteur dans le
dossier. Si un avis, une disponibilité ou une preuve manque, la réception reste
ouverte et la prochaine action est attribuée, sans inventer une clôture.

## Dépendance actuelle de la séance

PR #259 livrée sur c6b6611 avec contrôles verts. Les deux nouveaux builds
EAS38604867641 sont refusés par **EAS_QUOTA** : aucun nouvel APK ni Maestro.
Le propriétaire rétablit le quota ou attend son renouvellement avant reprise.
Identifier les prochains builds dans le dossier avant installation / essais ;
les versions historiques ci-dessus ne valident pas la clôture #256.
