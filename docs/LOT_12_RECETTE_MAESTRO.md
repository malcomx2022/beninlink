# Lot 12 — preuves de recette Android (2026-10-11)

Base : `43af66d68873176dde66ce8756feb656b1ab5517`, Claude S149 et lots 7–11
inclus. Le déploiement du lot 11 a réussi sur recette et VPS (run 38071486055).

## Plan avant implémentation

1. Examiner le run Maestro 38132500760 et son rapport : un parcours réussi,
   cinq refus au tableau de bord ; aucune capture dans l'artefact.
2. Corriger la destination des preuves, conserver les rapports distincts et
   n'archiver que JUnit et captures, sans journaux ou commandes contenant les
   paramètres d'authentification.
3. Vérifier la présence des deux secrets du rôle sélectionné avant de lancer
   l'émulateur ; les transmettre par environnement, sans arguments de commande.
4. Tester l'orchestration : lecture seule par défaut, aucun parcours d'écriture
   après une lecture refusée, propagation de chaque échec et rapports séparés.
5. Créer une PR et rejouer les parcours marchand en lecture sur le même APK
   que le premier run. Identifier le refus avec les preuves obtenues ; ne pas
   transformer un échec de recette en succès de validation.
6. Tenir les fichiers Claude et la recette à jour, puis fusionner après CI.

## Constat initial

Le JUnit téléchargé contient six parcours et cinq échecs à « Tableau de bord ».
Le seul succès est la connexion avec un mot de passe volontairement faux :
cela ne prouve pas la validité du compte utilisé pour les cinq autres.

`--debug-output` désigne une racine sous laquelle Maestro crée
`.maestro/tests/...`. `upload-artifact@v4` exclut les fichiers cachés par défaut :
l'archive de 634 octets ne contient donc que `maestro.xml`. Le refus réel de
connexion n'est pas identifiable avec ces seules preuves.

Le workflow utilise aussi `condition && secret_marchand || secret_livreur` :
un secret marchand vide prend celui du livreur au lieu de signaler une
configuration absente. Les sélecteurs, tags et contrats S149 restent la base.

## Résultats

Validation locale : neuf tests du vrai script shell avec seul Maestro simulé
(présence des secrets, transmission par environnement, lecture seule des deux
apps, refus de lecture sans écriture, refus d'écriture avec JUnit distinct,
arguments invalides). Les suites mobiles passent : 213 tests marchand et
242 livreur. Les deux YAML sont valides ; aucun code d'app, contrat serveur,
dépendance ou configuration EAS n'est modifié.

Le passage sur émulateur et la CI de PR restent à consigner. Ce lot ne valide
ni les SMS, ni USSD, ni une livraison terrain, ni les APK des deux téléphones.
