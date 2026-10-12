# Parcours Maestro — rejouer les apps sur un vrai Android (S149)

> Les tests Jest prouvent la logique des apps contre un serveur simulé (S146). Ils ne disent
> rien de l'APK construit par EAS, du serveur de recette réel, ni des modules du téléphone.
> Maestro rejoue des parcours sur l'APK installé, contre le serveur qu'il vise. Il **ne
> remplace pas** la recette humaine du `README.md` (SMS, USSD, photo, réseau terrain) : il
> évite de la commencer sur un build cassé.

## Ce qui est écrit

| App | Parcours `lecture` (par défaut) | Parcours `ecriture` (sur demande) |
|---|---|---|
| `mobile/.maestro/` (`app.beninlink.marchand`) | 01 connexion refusée · 02 tableau de bord · 03 colis (onglets, fiche) · 04 portefeuille (sans payer) · 05 relevés · 06 déconnexion · 07 inscription incomplète (refus local, formulaire vide) | 10 créer un colis « Client Maestro » |
| `mobile-livreur/.maestro/` (`app.beninlink.livreur`) | 01 connexion refusée · 02 courses (fiche, écran de statut, **sans enregistrer**) · 03 gains · 04 profil et déconnexion | 10 livrer la première course en cours (sans photo ni signature) |

- `subflows/connexion.yaml` ouvre l'app données effacées, permissions accordées, et se
  connecte avec `${MAESTRO_IDENTIFIANT}` / `${MAESTRO_MOT_DE_PASSE}`. **Aucun identifiant
  n'est écrit dans le dépôt** ; seul le mot de passe volontairement faux du parcours 01 l'est.
- `config.yaml` exclut le tag `ecriture` : un `maestro test .maestro` ne modifie rien sur le
  serveur de recette.
- Les parcours visent les écrans par leur **texte français** (celui de `src/i18n/fr.ts`) et par
  quelques `testID` (champs de connexion, champs du formulaire de colis, onglets livreur).
  `src/maestro.test.ts`, dans chaque app, échoue si un texte visé n'existe plus dans `fr.ts`
  ou si un `id:` ne correspond à aucun `testID` : renommer une phrase casse Jest, pas le
  parcours en silence.

## Pré-requis des comptes de recette

Lot 16 : le parcours 07 démarre avec données d'app effacées, ne saisit rien et
vérifie l'aide à la correction sans navigation vers le code SMS. La garde de
`signup.tsx` est exercée avec ses vrais modules API par `SignUpReadOnlyScreen` :
aucun fetch ne part. Le filet S149 interdit remplissage, scripts et sous-flux
dans ce parcours de lecture. La réception et la validation du SMS, ainsi que
l'inscription complète M9, restent des essais terrain.

- **Connexion des deux apps** : `MAESTRO_*_IDENTIFIANT` doit contenir
  `users.unique_id`, l'identifiant marchand ou livreur prévu par son contrat,
  et le secret de mot de passe doit correspondre à ce même compte actif.
  Le backend cherche cet identifiant ; saisir son courriel ne lance pas une
  connexion par courriel. Pour le marchand, son tableau de bord affiche
  également cet identifiant. Le précontrôle CI détecte un secret absent,
  mais seul le passage authentifié valide réellement le compte.
- **Marchand** : au moins une boutique, une catégorie, un type de livraison actif, une première
  zone non export, et un solde de portefeuille suffisant pour le parcours 10.
- **Livreur** : au moins une course « En cours » pour la fiche du parcours 02 (sinon la fiche est
  sautée) ; le parcours 10 **consomme** cette course.
- Sur le téléphone de test : désactiver la saisie automatique Android (sa proposition
  d'enregistrer le mot de passe couvre l'écran).

## En local (un poste avec Android et `adb`)

Lot 15 : avant installation, identifier la source/configuration et collecter
le rapport EAS/sha256 avec `docs/LOT_15_BUILDS_RECETTE.md`. Les vieux APK
identifiés ne contiennent pas tous les correctifs de main.

```bash
curl -fsSL https://get.maestro.mobile.dev | bash          # une fois
# Depuis la racine du dépôt, avec l'APK contrôlé de recette :
(
  set -e
  read -r -p 'Identifiant marchand de recette : ' MAESTRO_IDENTIFIANT
  read -r -s -p 'Mot de passe de recette : ' MAESTRO_MOT_DE_PASSE
  export MAESTRO_IDENTIFIANT MAESTRO_MOT_DE_PASSE
  adb install -r beninlink-marchand.apk
  bash ci/maestro.sh run mobile /tmp/beninlink-maestro-marchand false
)
```

Pour le livreur, utiliser son APK, son compte et `run mobile-livreur` avec un
dossier de rapports distinct. Les variables vivent dans le sous-shell ; ni
identifiant ni mot de passe dans les arguments de Maestro, un fichier versionné
ou un message. Le dernier argument `true` n'est utilisé que si les écritures
sont explicitement demandées ; elles suivent une lecture réussie.

## Sur GitHub (émulateur)

Workflow **« Parcours Maestro (APK de recette) »** (`.github/workflows/maestro.yml`),
déclenchement **manuel seulement** (onglet Actions → Run workflow) : app, lien `https` de
l'APK EAS, cases « écriture » et « captures » (toutes deux décochées par défaut).
Il demande quatre secrets du dépôt, à poser par le porteur :
`MAESTRO_MARCHAND_IDENTIFIANT`, `MAESTRO_MARCHAND_MOT_DE_PASSE`, `MAESTRO_LIVREUR_IDENTIFIANT`,
`MAESTRO_LIVREUR_MOT_DE_PASSE`. Leur présence est vérifiée **pour l'app sélectionnée**,
avant de démarrer Android ; un secret marchand absent ne prend jamais celui du livreur.
Ils sont transmis par environnement, sans arguments `-e` affichés dans la commande.
Le rapport JUnit est joint au run, avec un rapport distinct par parcours d'écriture.
Les captures ne sont jointes que si la case est cochée, dans une archive séparée :
ce dépôt est **public**, il faut des comptes **et des données fictifs** avant de la cocher
(identifiants, boutiques, destinataires, adresses, colis). Un compte pilote réel se rejoue
sans publication des images ; sur un poste privé, Maestro permet d'examiner ses captures
localement. Les fichiers JSON de commandes et `maestro.log`, qui contiennent les valeurs
saisies, ne sont jamais archivés. Compter
une quinzaine de minutes de runner par app (quota Actions).

L'orchestration commune est `ci/maestro.sh`. Ses protections se vérifient sans Android ni
compte réel : `node --test ci/tests/maestro.test.mjs` (aussi en CI des PR). Un échec des
parcours de lecture arrête le run avant tout parcours `ecriture`, même si la case est cochée.

## Limites connues

- Premier passage marchand sur émulateur : [run 38132500760](https://github.com/malcomx2022/beninlink/actions/runs/38132500760),
  2026-10-11 : un succès (connexion volontairement refusée), cinq refus au passage vers
  « Tableau de bord ». L'archive ne contenait que JUnit : `--debug-output` créait un dossier
  caché ignoré par GitHub. Le lot 12 remplace cette option par `--test-output-dir` et ne
  considère pas la connexion valide tant que le passage authentifié n'est pas prouvé.
- [Second passage marchand](https://github.com/malcomx2022/beninlink/actions/runs/38134732366)
  (lot 12) : même résultat fonctionnel, **dix captures et JUnit collectés puis examinés**.
  L'écran montre un courriel dans « Identifiant marchand » et un refus des
  informations d'identification. Remplacer la configuration du compte par son
  `users.unique_id`, vérifier son mot de passe et son état, puis rejouer.
  L'archive de ce passage a été retirée parce que la capture affichait une adresse
  personnelle. La publication d'images est désormais désactivée par défaut.
  Suivi détaillé : `docs/LOT_12_RECETTE_MAESTRO.md`. Le passage livreur reste
  à exécuter ; aucun parcours d'écriture ni cas humain validé par ces runs.
- APK marchand de ces deux passages, identifié par le porteur : build EAS
  `ae2bdd72-eb76-45c8-a487-48ada4171ac4`, SHA source déclaré `f38e35d` (PR #229,
  lots 7–10). Le lot 11 des comptes de retrait est absent : sa recette demande
  un nouvel APK marchand construit depuis main qui l'inclut. Le lot 12 seul
  ne demande pas de rebuild. La version sur le téléphone reste non vérifiée.
- Hors de portée de Maestro : la réception d'un SMS, le paiement USSD, une vraie photo. Ces
  cases restent humaines (`README.md`, §4).
