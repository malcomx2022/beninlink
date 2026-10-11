# Lot 12 — preuves de recette Android (2026-10-11)

Base : `43af66d68873176dde66ce8756feb656b1ab5517`, Claude S149 et lots 7–11
inclus. Le déploiement du lot 11 a réussi sur recette et VPS (run 38071486055).

## Plan avant implémentation

1. Examiner le run Maestro 38132500760 et son rapport : un parcours réussi,
   cinq refus au tableau de bord ; aucune capture dans l'artefact.
2. Corriger la destination des preuves, conserver les rapports distincts et
   n'archiver que JUnit et captures, sans journaux ou commandes contenant les
   paramètres d'authentification. Après examen du premier rapport, protéger
   aussi les informations visibles dans les images d'un dépôt public.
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

CI initiale de la [PR #231](https://github.com/malcomx2022/beninlink/pull/231) :
orchestration, deux apps, suite Laravel et répétition de déploiement réussies
([run 38134728315](https://github.com/malcomx2022/beninlink/actions/runs/38134728315)).

Le [nouveau passage marchand](https://github.com/malcomx2022/beninlink/actions/runs/38134732366)
sur le **même APK**, sans parcours d'écriture, conserve un succès et cinq
échecs. Cette fois l'archive contient **un JUnit et dix captures**, aucun
fichier de commandes ni journal brut. La collecte corrigée est donc prouvée
sur Android, indépendamment du résultat fonctionnel. **L'archive de captures
a ensuite été retirée** : le compte montrait une adresse personnelle dans ce
dépôt public. Les preuves ont été examinées sans recopier cette adresse.

La version finale ne publie que JUnit par défaut. La case manuelle `captures`
joint une archive distincte d'images, réservée aux comptes **et données fictifs**
(boutiques, destinataires, colis…). Sans cette case, les captures restent sur
le runner temporaire et ne sont pas publiées. Le compte réel ne doit pas être
rejoué avec publication des captures.

La capture de connexion montre une **adresse e-mail** dans « Identifiant
marchand » et le refus « Les informations d'identification ne correspondent
pas ». `POST /signin` cherche `users.unique_id` dans `merchant_id`, sans
connexion par courriel. Configurer `MAESTRO_MARCHAND_IDENTIFIANT` avec
l'identifiant du compte marchand de recette, à retrouver dans son tableau
de bord ou son contrat, puis rejouer les parcours en lecture. Aucun mot de
passe ni valeur du secret n'est recopié dans ce suivi. Le message neutre ne
prouve pas que le mot de passe est correct : le compte reste à vérifier.

### Identification de l'APK marchand (précision du porteur, 2026-10-11)

| Élément | Valeur |
|---|---|
| Artefact des deux runs Maestro | `tf8WLCEg8b5qPppeMCUhVDUNgyuOELzBjzMxAPq7ItY.apk` |
| Build EAS communiqué | `ae2bdd72-eb76-45c8-a487-48ada4171ac4` |
| SHA source déclaré | `f38e35d17565ebb1e4c9020d18d18321a83271bd` (main, PR #229) |
| Statut et date communiqués | FINISHED ; 10/10/2026 à 18h07 (Africa/Lagos), soit 17h07 UTC |
| Owner retrouvé dans `eas/recette-config` | `ulrichseglas-team` |
| Page de build reconstituée | [Build marchand](https://expo.dev/accounts/ulrichseglas-team/projects/beninlink-marchand/builds/ae2bdd72-eb76-45c8-a487-48ada4171ac4) |

Le SHA complet et sa filiation ont été vérifiés dans GitHub ; l'owner est
versionné dans la branche de traçabilité EAS. Les métadonnées de compilation
sont déclarées par le porteur, sans vérification indépendante de la page EAS.
Cette branche de configuration reste une référence, sans fusion.

Ce build contient Claude S147–S149 et les lots 7–10, mais **pas le lot 11**
(`752ace8`, comptes de retrait). Il peut servir à rejouer le diagnostic de
connexion après correction du compte ; la recette des comptes de retrait
exige un **nouvel APK marchand construit depuis main incluant le lot 11**.
Le lot 12 modifie l'outillage, sans changer le code de l'app.

La version réellement installée sur le téléphone reste non vérifiée. Réinstaller
cet APK historique ne suffit pas à valider les corrections mobiles du lot 11.

Ce lot ne valide ni une connexion authentifiée, ni SMS, ni USSD, ni une
livraison terrain. La configuration du compte et le nouveau passage restent
des actions de recette ouvertes ; aucun nouvel APK requis pour ce lot
d'outillage, qui ne modifie pas les apps.

Le lot 12 est fusionné par la PR #231 ; son déploiement main a réussi sur
recette et VPS ([run 38136045490](https://github.com/malcomx2022/beninlink/actions/runs/38136045490)).
