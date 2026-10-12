# Lot 15 — versions et builds de recette (2026-10-11)

Base : `d0c807a5192230adf02ebfdbbba4f49a6c97f9e2` (PR #234), dernière
session Claude S149 et lots 3–14 inclus. Déploiements SSH recette et VPS
confirmés sur le run 38148385659. Ces déploiements ne distribuent aucun APK.

## Plan avant implémentation

1. Vérifier les accès réels, le dernier main et la configuration EAS tracée.
   Ne pas assimiler présence de secrets, build annoncé et version installée.
2. Préparer sur une VM Expo un checkout depuis un SHA source complet, sans
   modifier le checkout de travail. Réutiliser uniquement owner et
   extra.eas.projectId de la configuration tracée, avec environment preview.
   Garder les plugins, permissions et locks du code source courant.
3. Conserver une preuve des fichiers de configuration réellement utilisés et
   de leurs différences autorisées. Refuser tout autre changement avant
   collecte des métadonnées EAS ; lier app, projet, SHA, profil, build fini et
   URL de l'APK dans un rapport minimal sans secrets.
4. Tester les refus et la collecte avec données fictives et les vraies
   opérations Git/fichiers ; intégrer ces protections au contrôle CI de recette.
5. Ajouter une voie GitHub Actions manuelle, sur main seulement, avec contrôle
   préalable du secret EXPO_TOKEN sans l'afficher ; arrêter avant tout build
   s'il manque. Pas de builds sur chaque PR ni de nouvel init/keystore.
6. Documenter les commandes VM, mettre la mémoire Claude à jour, PR/fusion
   après CI. Essayer la voie GitHub après fusion ; produire les APK et reprendre
   Maestro lorsque les accès Expo et les comptes de recette sont disponibles.

## Accès vérifiés et limites

L'environnement de cette session n'a aucun secret ni identité Expo configuré,
et aucun EXPO_TOKEN injecté. Les domaines Expo ne figurent pas dans sa
politique réseau. Le listing des noms de secrets GitHub est refusé à
l'intégration (HTTP 403) : on ne peut pas en déduire leur absence ni leur valeur.
Pas d'Android/adb/Maestro disponible ici. Les exécutions distantes Actions
sont consignées ci-dessous ; aucun succès Android n'est déduit des tests locaux.

La branche `eas/recette-config` reste une trace, sans fusion de ses quatre
fichiers. Son commit 361572a part d'une ancienne base. Il ajoute aussi des
permissions Android livreur et un projectId au niveau expo : la préparation
ne les copie pas. Le lien EAS canonique est extra.eas.projectId ; la
configuration native reste celle de la source choisie.

Le dernier APK marchand identifié (`f38e35d`) n'inclut pas les lots 11/13/14.
Le dernier APK livreur identifié (`54b1955f`) précède les derniers correctifs.
Maestro attend les identifiants users.unique_id des comptes actifs, pas leur
courriel. Le porteur confirme le 2026-10-11 que les secrets des deux comptes
utilisent désormais users.unique_id ; leur authentification reste à tester.

## Procédure et validation

Outillage : `ci/recette-builds.mjs`, sans dépendance npm ni accès réseau.
Il prépare les deux apps dans un worktree détaché, exige le main récupéré
et deux SHA complets, copie uniquement les liens EAS canoniques, garde les
locks, écrit une preuve et un diff hors du checkout. `verify` refuse un HEAD
différent, une modification hors configuration, une configuration/dépendance
altérée, un `.env` ignoré ou un dossier natif local qui changerait le build.

`.github/workflows/eas-recette.yml` propose la même préparation sur GitHub :
**manuel seulement**, main et sélection d'app contrôlés, EXPO_TOKEN exigé
avant les jobs de build, projets/keystores/variables preview déjà en place.
Deux runners distincts peuvent compiler les deux apps sans écraser leurs
preuves ; les rapports minimaux et le diff seuls sont archivés. Aucun
Maestro ni parcours d'écriture lancé automatiquement.

Après fusion, une tentative de ce workflow doit vérifier la disponibilité
de l'accès GitHub réel. La présence du secret ne prouve pas sa validité ni
ses droits Expo ; seul le CLI peut les vérifier. Un refus est consigné avec
son étape, sans publication des journaux EAS bruts.

Le format JSON a été vérifié dans **eas-cli 24.12.1** (paquet npm officiel,
fragment Build et commandes build/build:view). `url` et `record` exigent
FINISHED, ANDROID, INTERNAL, profil recette, projet/propriétaire/identifiant
natif et SHA attendus, date valide et lien public APK EAS. `record` calcule
le SHA-256 du fichier téléchargé et n'exporte ni initiatingActor, ni logFiles,
ni environnement. Les JSON EAS bruts restent privés.

Ces contrôles portent sur les fichiers et les métadonnées fournis par la VM :
ils ne certifient pas l'authenticité d'un JSON arbitraire, la signature Android,
le contenu interne d'un ZIP, ni l'installation sur un appareil. Télécharger
l'APK depuis l'URL contrôlée et garder son checksum ; comparer l'APK installé
extrait par adb lors de la recette. Un rapport cohérent n'est pas un passage
Maestro ni un succès terrain.

Validation locale : **25 nouveaux cas Git/fichiers/métadonnées** réussis,
les **9 protections Maestro** existantes réussies, contrôle de syntaxe Node
réussi. Préparation et verify exécutés sur le vrai main `d0c807a5` et la trace
`361572a5`, dans un worktree distinct ; plugins/permissions/locks courants
conservés. Aucun API/client d'app, paramètre métier ni dépendance modifié.
CI et fusion de l'outillage consignées dans la PR associée ; elles ne ferment
pas les étapes EAS/Android du lot.

Précontrôle du workflow également exécuté localement avec données fictives :
main+token réussit, token absent/source différente/app inconnue refusent sans
afficher le token ; syntaxe des commandes workflow/VM validée. Le build utilise
`--freeze-credentials` (option vérifiée dans eas-cli 24.12.1) : aucune création
ou modification de credentials n'est autorisée par ce lancement.

## Résultat réel de la voie GitHub

Outillage fusionné en **PR #235**, main
`ddaa6ee114ac18b2ea0e83e70ade96859069b625`. CI de PR 38155014670 réussie :
34 tests d'outillage, deux apps, 1 457 tests Laravel / 52 038 assertions,
répétition de déploiement. Les déploiements SSH ne tournent pas dans une PR.

Tentative manuelle des deux builds le **2026-10-11 à 17 h 30 (Africa/Lagos)** :
[run 38155757639](https://github.com/malcomx2022/beninlink/actions/runs/38155757639),
sur ce main exact. Job « Accès Expo » refusé à « Source et compte Expo » :
**EXPO_TOKEN n'est pas fourni au job**. Le job de builds est sauté : ni doctor
sur runner de build, ni compilation EAS, ni APK, ni artefact de version produit.
Ce résultat prouve l'indisponibilité de ce secret dans le contexte du workflow,
pas un token invalide ni l'absence de toute session Expo sur la VM du porteur.

Ce premier arrêt ne clôt pas le lot 15. L'accès Actions a été rétabli lors
de la reprise ci-dessous. Les versions installées et les parcours Android
restent à attester. Aucun passage ancien ni test simulé ne clôt ce lot.

### Reprise après configuration Actions — 2026-10-11

Le porteur indique que la configuration GitHub Actions est effectuée. Relance
des deux apps sur `30324e86684cefde5a84b29883edef0b599304d6` à 20 h 10
(Africa/Lagos) : [run 38166856556](https://github.com/malcomx2022/beninlink/actions/runs/38166856556).
Le précontrôle EXPO_TOKEN réussit désormais. Typage, lint et tests réussissent
pour les deux apps (240 marchand, 242 livreur). `expo-doctor` réussit 20/21
contrôles et arrête avant EAS : cinq paquets nécessitent un correctif de version.
La validité du token auprès d'Expo reste à établir par le CLI ; aucun APK
n'est produit par cette tentative.

Plan de correction : aligner seulement expo, expo-constants, expo-linking,
expo-notifications et expo-router sur les correctifs SDK 57 demandés par
doctor ; examiner les locks, rejouer typage/lint/tests, PR et fusion après CI,
puis relancer les deux builds avec tous les contrôles doctor actifs.
Les cinq versions demandées sont expo ~57.0.27, expo-constants ~57.0.21,
expo-linking ~57.0.12, expo-notifications ~57.0.22 et expo-router ~57.0.25.
Les locks gardent React/React Native et les versions des animations ; leurs
changements indirects requis par Expo/router sont vérifiés par npm ci.
Installation propre, typage, lint et 240/242 tests réussis localement. Le contrôle
bundlé hors ligne signale les dépendances à jour, sans prouver les contrôles
distants. Doctor est ajouté au job apps de PR pour vérifier les 21 contrôles
sur runner avant fusion ; aucun contrôle exclu. La configuration native, les
signatures et les décisions Claude restent inchangées. Le porteur confirme désormais les identifiants
Maestro users.unique_id des deux comptes ; aucun secret partagé.

Correctifs fusionnés en **PR #237**, main
`c1b34ff85bfed39137f5d5a736cde64786729ce5`. CI 38167273595 réussie : doctor
**21/21 par app**, 240/242 tests mobiles, outillage, 1 457 tests Laravel /
52 038 assertions et répétition de déploiement. Les jobs SSH sont sautés sur PR.

Relance des deux apps à 20 h 26 (Africa/Lagos) :
[run 38168030936](https://github.com/malcomx2022/beninlink/actions/runs/38168030936)
sur ce main exact ; précontrôle, préparation, deux builds et collectes réussis.
Le push de ce main a réussi CI et SSH recette/VPS (run 38168014387).
Les deux rapports minimaux sont archivés dans `docs/recette/lot-15/` ; ils
identifient source, configuration, projets, build et checksum des APK téléchargés.

| App | Build EAS FINISHED | Fin (Africa/Lagos) | Rapport |
|---|---|---|---|
| Marchand | 9f802477-cbf9-444e-97f6-462b17856104 | 20 h 47 | [marchand-build.json](recette/lot-15/marchand-build.json) |
| Livreur | b0584860-fc26-430b-ab6d-0329339633d6 | 20 h 49 | [livreur-build.json](recette/lot-15/livreur-build.json) |

Source commune `c1b34ff85bfed39137f5d5a736cde64786729ce5` ; configuration
canonique reprise de `361572a5`, avec les locks du source corrigé. Deux projets
et deux identifiants Android distincts ; CLI --freeze-credentials, aucun
changement de credentials demandé.

Maestro lancé sur ces APK identifiés, en lecture seule et sans captures :
[marchand 38169578346](https://github.com/malcomx2022/beninlink/actions/runs/38169578346),
[livreur 38169717385](https://github.com/malcomx2022/beninlink/actions/runs/38169717385).
SHA des workflows identique à celui des builds. Résultats : **1/6 marchand et 1/4 livreur**, refus de connexion seulement.
Les autres scénarios échouent dans la connexion commune, en attendant
« Tableau de bord » / « Mes courses ». Les JUnit ne donnent pas le message
de l'écran : ni clé API incorrecte, ni compte refusé, ni bug de navigation
ne sont encore prouvés. L'installation sur les téléphones n'est pas présumée.

Plan de diagnostic après ces échecs : sur échec de Maestro seulement, lire
la hiérarchie Android privée et viser uniquement le testID login-erreur.
Classer le message dans une liste fermée de codes, sans exporter aucun texte
ni champ de compte. Archiver uniquement ce rapport minimal ; conserver
l'échec initial et interdire les écritures. Tester le parsing des deux formes
d'écran, les textes inconnus, absences/erreurs et l'absence de fuite. PR/CI,
fusion puis reprise des mêmes APK pour observer la cause.

## Sur la VM Expo après fusion de ce lot

Alternative GitHub : Actions → **Builds EAS de recette** → Run workflow sur
main, choix `les-deux`. Si EXPO_TOKEN manque, le porteur peut le poser dans
Settings → Secrets and variables → Actions depuis son gestionnaire de
secrets, ou utiliser la VM ci-dessous. Ne transmettre aucun token dans le chat.

Utiliser le dépôt existant. Aucun reset de ses modifications locales, aucun
nouveau `eas init`, aucun changement de keystore, aucune régénération de lock.
Les preuves/données brutes restent hors du checkout et privées.

```bash
set -e
umask 077
git fetch origin
BL_SOURCE=$(git rev-parse origin/main)
BL_CONFIG=361572a5c19be2a651c26de0a2a0195178787308
BL_DIR=$(mktemp -d /tmp/beninlink-recette.XXXXXX)
# Extraire l'outil de la source sans modifier le checkout de la VM.
git show "$BL_SOURCE:ci/recette-builds.mjs" > "$BL_DIR/recette-builds.mjs"
BL_TOOL="$BL_DIR/recette-builds.mjs"
node "$BL_TOOL" prepare "$BL_SOURCE" "$BL_CONFIG" "$BL_DIR/source" "$BL_DIR/preparation.json"

for BL_APP in mobile mobile-livreur; do
  (
    cd "$BL_DIR/source/$BL_APP"
    npm ci
    npm run typecheck
    npx expo lint
    npm test -- --runInBand
    npx expo-doctor
    node "$BL_TOOL" verify "$BL_DIR/source" "$BL_DIR/preparation.json"
    # Utilise la session Expo déjà ouverte ou EXPO_TOKEN injecté sur la VM.
    # preview doit contenir EXPO_PUBLIC_API_KEY pour chacun des deux projets.
    npx eas-cli@24.12.1 build -p android --profile recette --non-interactive --freeze-credentials --no-wait --json > "$BL_DIR/$BL_APP-pending.json"
  )
done
```

Un échec de doctor ou de verify arrête avant l'envoi. Les deux contrôles
distants inaccessibles dans cette session doivent passer sur la VM ; ne pas
les désactiver pour annoncer un build prêt. Si EAS modifie un fichier après
préparation, arrêter et examiner le diff au lieu d'accepter le changement
comme du churn sans impact.

Quand **les deux pages EAS indiquent FINISHED**, dans le même terminal :

```bash
for BL_APP in mobile mobile-livreur; do
  BL_ID=$(node -e 'const fs=require("node:fs"); const j=JSON.parse(fs.readFileSync(process.argv[1],"utf8")); if(!Array.isArray(j)||j.length!==1||!/^[a-f0-9-]{36}$/.test(j[0].id)) throw Error("Identifiant EAS inexploitable"); process.stdout.write(j[0].id);' "$BL_DIR/$BL_APP-pending.json")
  (
    cd "$BL_DIR/source/$BL_APP"
    npx eas-cli@24.12.1 build:view "$BL_ID" --json > "$BL_DIR/$BL_APP-eas-prive.json"
  )
  BL_URL=$(node "$BL_TOOL" url "$BL_DIR/source" "$BL_DIR/preparation.json" "$BL_APP" "$BL_DIR/$BL_APP-eas-prive.json")
  curl --fail --location --proto '=https' --proto-redir '=https' --output "$BL_DIR/$BL_APP.apk" "$BL_URL"
  node "$BL_TOOL" record "$BL_DIR/source" "$BL_DIR/preparation.json" "$BL_APP" "$BL_DIR/$BL_APP-eas-prive.json" "$BL_DIR/$BL_APP.apk" "$BL_DIR/$BL_APP-rapport.json"
done
```

Conserver le dossier hors de /tmp dans un emplacement privé durable après
collecte. Seuls les rapports minimaux et le diff de configuration sont à
partager pour revue ; pas de `.env`, token, JSON EAS brut ou journaux complets.

Installer chaque APK contrôlé avec adb sur l'appareil choisi. `adb shell pm
path app.beninlink.marchand` (ou `app.beninlink.livreur`) donne le chemin de
l'APK installé ; `adb pull CHEMIN_BASE_APK FICHIER_PRIVE` puis `sha256sum`
permettent la comparaison avec le rapport. Avec plusieurs appareils, utiliser
`adb -s SERIAL` pour sélectionner le bon. Une comparaison non exécutée ou
refusée reste à faire, jamais une installation présumée.

Puis reprendre `MAESTRO.md` : comptes users.unique_id actifs, deux rôles
séparés, parcours lecture d'abord, écritures seulement sur demande, captures
désactivées par défaut. Consigner le SHA du workflow, le rapport de build et
les résultats pour chaque app ; ils ne sont pas interchangeables.

Le lot 15 reste ouvert jusqu'aux deux builds FINISHED identifiés et aux
passages Maestro authentifiés. Les huit cas terrain du lot 4 restent ouverts.

Diagnostic ajouté : `ci/maestro-login-diagnostic.py` (bibliothèque Python
standard, présente sur runner Ubuntu), appelé après échec par `ci/maestro.sh`.
Le XML Android est dans un dossier privé hors des rapports, puis supprimé ;
seul `connexion-diagnostic.json` est archivé avec app/version de schéma/code.
Aucun message inconnu, champ de saisie ou identifiant n'est exporté. L'absence
de message ne prouve pas une connexion ; CREDENTIALS_REJECTED regroupe
mot de passe/identifiant/rôle/statut, sans distinguer l'existence d'un compte.
22 cas de parsing/classification et deux cas ADB/orchestration supplémentaires
exécutés ; 58 cas d'outillage au total. Typage/lint/tests des apps inchangés,
aucun nouveau rebuild requis : seuls les outils du runner évoluent.

## Observation du diagnostic après PR #238

CI de PR #238 réussie (38170795168) : 58 tests d'outillage, apps/doctor,
1 457 tests Laravel / 52 038 assertions et répétition de déploiement. Fusion
`450baadc50857ca591dae3d6d4493cd9bc6120ee`, sans changement des APK c1b34ff.

Reprises avec diagnostics terminées : marchand 38171572905, **tentative 2**,
**1/6** (2026-10-12, 00 h 06–00 h 12 Africa/Lagos) ; livreur 38171578407,
tentative 1, **1/4** (2026-10-11). Les deux donnent **CREDENTIALS_REJECTED**
sur l'état final. Preuve minimale : [maestro-resultats.json](recette/lot-15/maestro-resultats.json).
Le message du serveur refuse l'identification ; il ne permet pas de choisir
entre identifiant, mot de passe, rôle ou statut. Aucun écran métier authentifié
validé dans les deux apps ; une correction d'app n'est pas déduite de ce refus.

Le porteur indique ne pas encore avoir testé manuellement ces nouveaux APK.
Cette comparaison reste requise pour isoler compte/secret de test et saisie
Maestro. Aucun changement de mot de passe, rôle ou statut forcé.

Les commandes ADB du diagnostic optionnel sont désormais bornées (20 s pour
le dump, 10 s pour le transfert, 5 s pour le nettoyage, kill après 2 s). Une
indisponibilité produit UI_UNREADABLE et conserve l'échec initial. Cette borne
ne corrige pas la durée du parcours marchand : la tentative 1 rapporte
8 min 28 s dans 01-connexion-refusee, puis un diagnostic rendu en 4 s. La
borne protège seulement la collecte optionnelle contre un ADB indisponible.

Actualisation du 2026-10-12 : main et mémoire Claude relus, toujours S149 ;
D1–D16 inchangées. Lot 15 ouvert sur les connexions authentifiées et essais
manuels. Les lots 16 (R1–R8), 17 (contrôle métier/visuel) et 18 (pilote/dossier)
restent les trois étapes proposées après stabilisation de cette connexion.

## Plan du contrôle serveur des comptes — 2026-10-12

1. Utiliser uniquement les bindings SSH de recette déjà employés au déploiement
   et les deux paires MAESTRO du dépôt ; lancement manuel sur main seulement.
2. Charger Laravel déployé et refuser un APP_URL hors recette. Valider les paires
   avec le guard Laravel normal, puis lire rôle/statut uniquement après validation.
   Ne modifier aucun compte, ne créer aucun jeton, ne chercher aucun autre identifiant.
3. Transmettre les données au SDK SSH comme données protégées du shell ; publier
   seulement les codes INVALID_CREDENTIALS, ROLE_MISMATCH, ACCOUNT_INACTIVE,
   READY ou UNAVAILABLE. Aucun mot de passe, UID, hash ou sortie brute archivé.
4. Tester la protection de la transmission et les états du guard ; CI, PR/fusion,
   puis exécution sur recette pour comparer aux refus Android déjà observés.

### Contrôle préparé

Le workflow `recette-comptes.yml` est manuel et réservé à main ; il partage
la sérialisation du déploiement recette et utilise ses bindings SSH existants.
Le SDK SSH normal (drone-ssh 1.8.4, debug désactivé) protège ses valeurs par
apostrophes shell. Les représentations JSON/shell des deux paires sont masquées
en plus des secrets Actions ; seule la source PHP de confiance est encodée pour
le transport. La collecte refuse tout champ supplémentaire ou acteur libre.

Le Laravel déjà déployé doit déclarer `https://recette.beninlink.app` comme
APP_URL. `Auth::guard()->validate` vérifie chaque paire `unique_id/password`,
sans `attempt`, connexion, jeton, réinitialisation ou activation. Le rôle et le
statut ne sont consultés qu'après un mot de passe validé. Le rapport fermé
`recette-comptes.json` ne contient que version de schéma, labels d'apps et codes :

| Code | Portée du constat |
|---|---|
| INVALID_CREDENTIALS | Paire déclarée refusée, sans distinguer l'existence du compte. |
| ROLE_MISMATCH | Mot de passe validé ; type incompatible avec l'app. |
| ACCOUNT_INACTIVE | Paire et type validés ; statut non actif. |
| READY | Paire, type et statut validés par ce Laravel ; ne prouve pas le parcours Android. |
| UNAVAILABLE | Contrôle impossible ou contexte hors recette ; aucune conclusion sur le compte. |

Vérification locale : Node (transmission réelle par shell, données spéciales,
rapport fermé) et PHP 8.3 dans un conteneur sans réseau ni écriture du dépôt (ordre de
validation, rôles/statut, erreurs et sortie d'un bootstrap interrompu absorbées). Aucun fichier de l'API ou des apps
modifié ; aucun nouveau build nécessaire. Exécution distante encore à consigner.

### Résultat du contrôle serveur — 2026-10-12

PR #240 fusionnée sur main `7ad6c193b126bfbe4c5993b9f2b95a0b0d5eab7c`.
CI 38222322028 réussie sur e0f117b : 62 tests d'outillage et contrôle PHP,
240/242 tests d'apps, doctor 21/21 chacune, 1 457 tests Laravel / 52 038
assertions, répétition de déploiement réussie. Déploiements main du run
38223391363 réussis. L'accord explicite du porteur pour transmettre les deux
paires MAESTRO via SSH à recette en lecture seule a été reçu avant exécution.

Contrôle [38224560693](https://github.com/malcomx2022/beninlink/actions/runs/38224560693),
tentative 1, de 09 h 36 min 09 s à 09 h 36 min 22 s (Africa/Lagos).
Préparation et validation Laravel par SSH réussies ; la collecte rend l'échec
prévu parce qu'aucune paire n'est READY. Artefact recette-comptes 11735518982
vérifié : un seul JSON, schéma fermé et codes seuls. Preuve minimale dans
`docs/recette/lot-15/comptes-resultats.json`.

| App | Résultat du guard Laravel |
|---|---|
| Marchand | INVALID_CREDENTIALS |
| Livreur | INVALID_CREDENTIALS |

Les deux paires déclarées sont refusées aussi sans la saisie Android/Maestro.
Ce constat ne distingue ni identifiant absent ni mot de passe incorrect.
Rôle et statut n'ont pas été consultés : aucune conclusion sur eux. Aucun
compte modifié, aucune session ni jeton créé, aucune valeur publiée.

Vérification des paires sur recette et actualisation éventuelle des quatre
secrets MAESTRO demandées au porteur, sans valeurs dans le chat. Après
confirmation, rejouer ce contrôle, puis Maestro si les deux résultats sont
READY. Le lot 15 et les validations terrain des lots 16–18 restent ouverts.

## Reprise après actualisation des comptes — 2026-10-12

Le porteur confirme les deux paires vérifiées et les secrets à jour. Le run
38224560693 a été rejoué : **tentative 2 réussie**, de 10 h 31 min 37 s à
10 h 31 min 52 s (Africa/Lagos), deux codes READY. Artefact 11738595230
vérifié et preuve `recette/lot-15/comptes-reprise.json` ; paire, rôle et statut
validés par le guard Laravel. La tentative 1 INVALID_CREDENTIALS reste
historique ; elle ne décrit plus l'état courant des paires.

Deux passages Maestro verts ont également été vérifiés par leurs JUnit :

| App / passage | Résultat | APK et source déclarés par le porteur |
|---|---|---|
| Marchand 38228312029 | 6/6 | M8MafQc… ; build 14222101-1c6c-4bcb-bef2-b083bb409ba0, source 791115e80ee2e16d4174597d23e48f1d4badedff (PR #232, lot 12). |
| Livreur 38228338885 | 4/4 | hyF9O6AD… ; build 43cca19f-9e73-44f0-853b-05858268caef, source f38e35d17565ebb1e4c9020d18d18321a83271bd (PR #229, lot 10). |

Workflow source `6336108` dans les deux ; écriture métier et captures désactivées.
Les URL testées sont relevées dans les logs ; pages EAS et SHA déclarés par le
porteur, avec seules différences locales de config EAS. Preuve fermée dans
`recette/lot-15/maestro-reussites.json`. Ces réussites valident l'accès et les
parcours de ces APK anciens ; elles ne valident pas les corrections suivantes.

Reprises lancées sur les APK vérifiés c1b34ff (builds 9f802477… et b0584860…) :
marchand 38231137847, livreur 38231141645, écriture/captures désactivées.
Comparaison Git entre c1b34ff et main 6336108 : seules les mémoires CLAUDE
diffèrent dans les apps, aucun code applicatif/native ou lock modifié.
Les résultats sont à consigner avant clôture de cette validation automatisée.
Les branches de détail conditionnelles peuvent être sautées si les listes sont
vides ; aucun des huit cas terrain n'est coché sur cette seule base.

Plan du lot 16 dans `LOT_16_RECETTE_TERRAIN.md`, préparé avant toute correction
supplémentaire. Installation des versions retenues et disponibilité des deux
Android encore à attester ; suivi R1–R8 inchangé, tous à exécuter.

### Première reprise des APK c1b34ff

Marchand 38231137847 : 6/6, JUnit vérifié. Livreur 38231141645 tentative 1 :
0/4 ; les quatre parcours échouent en attendant `login-identifiant`, avant
saisie des paires. Diagnostic fermé NO_LOGIN_ERROR_VISIBLE. Ce résultat ne
constitue pas un nouveau refus Laravel ; les comptes sont READY dans le
contrôle serveur et ont ouvert les apps anciennes. Une tentative 2 du même
build/parcours a été lancée sur un nouvel émulateur avant toute correction.

Plan si l'échec se reproduit : classer le démarrage depuis les données ADB
privées (activité/app, erreurs natives/JS et sélecteurs attendus), n'exporter
que des codes fermés ; couvrir la confidentialité et les états avant PR/fusion,
puis rejouer le même APK. Une correction applicative ne partira que d'une
cause démontrée ; elle nécessitera un nouveau build identifié pour la recette.

### Résultats finaux automatisés des APK c1b34ff

Marchand 38231137847 tentative 1 : **6/6**, terminé à 10 h 42 min 39 s.
Livreur 38231141645 tentative 2 : **4/4**, terminé à 10 h 52 min 15 s
(Africa/Lagos). Même build et mêmes parcours que la tentative 1 ; aucune correction
de code apportée par cette session entre les deux passages. URL des APK relevées dans
les logs, JUnit vérifiés ; écriture métier et captures désactivées dans les deux.
Preuve `recette/lot-15/maestro-c1b34ff.json`, avec références aux rapports de
build vérifiés, artefacts et tentative 1 conservée. Le champ `latest` identifie
les passages actuels pour éviter de confondre l'échec ancien et la reprise.

La cause du blocage initial livreur avant formulaire n'est pas établie : la
reprise verte ne constitue pas une correction de ce démarrage. Vérifier à
froid sur téléphone au début du lot 16 ; diagnostiquer si le défaut réapparaît.

La validation automatisée sur les versions récentes est acquise pour ces
parcours. L'installation sur les deux téléphones et la recette intégrée restent
à attester ; les huit cas R1–R8 sont toujours à exécuter. Le lot 16 dispose de
son plan préalable, puis restent le contrôle métier/visuel (17) et le pilote/
dossier de livraison (18). Aucun cas métier terrain n'est déduit d'une liste
vide ou d'une branche facultative Maestro.
