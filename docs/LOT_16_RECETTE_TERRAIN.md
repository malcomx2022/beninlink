# Lot 16 — plan de recette intégrée des trois applications

Préparé le 2026-10-12 depuis main `63361085f8fe76e9e74227945a070c33f52b3ece`.
Claude S149 et décisions D1–D16 conservés. Backend Laravel contrat des deux
apps React Native ; français et FCFA entiers. Ce plan précède les corrections
éventuelles, qui partiront d'une anomalie observée.

## Point de départ vérifié

- Marchand : Maestro 38228312029, 6/6 parcours réussis.
- Livreur : Maestro 38228338885, 4/4 parcours réussis.
- Scénarios d'écriture désactivés et captures publiques désactivées dans les deux
  passages. JUnit vérifiés ; preuve `recette/lot-15/maestro-reussites.json`.
- Sources déclarées de ces passages : marchand `791115e` (lot 12), livreur
  `f38e35d` (lot 10), avec config EAS locale uniquement. Elles précèdent les
  derniers correctifs ; pages EAS et SHA archivés dans la preuve. Le SHA du
  workflow n'identifie pas le source de l'APK téléchargé.
- Reprises `c1b34ff` : marchand 38231137847, 6/6 ; livreur 38231141645
  tentative 2, 4/4. Tentative 1 livreur : 0/4 avant formulaire attendu,
  NO_LOGIN_ERROR_VISIBLE ; cause non établie. Historique et derniers résultats
  dans `recette/lot-15/maestro-c1b34ff.json`.
- Secrets vérifiés et à jour selon le porteur ; les connexions authentifiées
  passent maintenant. Les anciens refus restent des preuves historiques.
- Les huit lignes `guides/recette-pilote/lot-4-suivi.csv` sont encore à exécuter.

Un parcours vert peut comporter des branches facultatives lorsque la liste des
colis, courses ou relevés est vide. Ces dix parcours ne prouvent pas encore les
écritures métier, le cycle d'un colis ni le fonctionnement sur les deux téléphones.

## Plan d'exécution

1. **Fixer les versions et appareils.** Identifier les deux builds EAS et leurs
   SHA, les versions effectivement installées, le SHA du serveur de recette et
   les deux Android utilisés. Employer les comptes et colis dédiés à recette,
   avec le processus d'exploitation existant. Aucun amorçage automatique de base.
   Contrôler le démarrage livreur à froid puis après relance ; si le blocage
   réapparaît, consigner heure/appareil/réseau et ne pas valider L1 avant diagnostic.
2. **Reprendre l'inscription marchand (M9), puis M1/L1.** Sur téléphone : saisie
   IFU/RCCM, clavier/défilement, refus de champs invalides ; inscription valide,
   réception du SMS, renvoi après délai, validation du code et affichage du
   `users.unique_id`. Première connexion et déconnexion. Consigner le résultat
   de chaque étape, sans publier de mot de passe ou de code SMS.
3. **Exécuter R8 sur un colis pilote partagé.** Devis et création marchand,
   affectation dans le back-office, consultation livreur, photo/signature et
   livraison ; comparer statuts, preuves, chronologie et montants dans les trois
   applications. Vérifier le refus d'accès de l'autre société avec les comptes
   de recette prévus par le guide.
4. **Exécuter R1–R3.** Comparer relevé, app et PDF après modification du colis ;
   tester les montants partiels vide/zéro/entier, les arrondis au franc et leur
   annulation. Les montants du relevé émis restent figés.
5. **Exécuter R4–R7.** Retraits et compte propriétaire, devis devenu ancien sous
   réseau lent, recharge FedaPay sandbox avec reprise après fermeture, crédit
   unique au webhook signé et actualisation du portefeuille/tableau web.
6. **Compléter M/L/A/S du guide pilote.** Inscription/réinitialisation, export
   CEDEAO, PDF, notifications, GPS, permissions caméra/position, appels et carte,
   gains, retour, droits croisés et isolation entre sociétés. Vérifier SMS,
   push et réseau mobile sur les appareils réels. Les contrôles expert-comptable
   et le retour métier sur la signature restent inscrits au lot 17.
7. **Traiter chaque anomalie confirmée.** Reproduction, attendu/observé et versions
   avant correction ; relire les points de branchement Claude ; test ciblé de
   notre logique, CI adaptée, PR/fusion puis reprise du cas sur le build corrigé.
   Un changement d'app nécessite un APK identifié pour valider la correction.

## Références et preuves

Le détail des huit cas reste dans `LOT_4_RECETTE_INTEGREE.md`. Le guide
`guides/recette-pilote/README.md` reste la référence des 34 scénarios M/L/A/S ;
ses exemples de comptes ne remplacent pas les comptes de recette vérifiés.
Les codes R1–R8 ci-dessous sont les cas du lot 4, distincts des décisions métier
R1–R9 historiques du registre.

| Groupe | Référence de recette | Preuve attendue |
|---|---|---|
| Inscription / accès | M9, M1, L1 | Étapes formulaire/SMS/session observées et versions identifiées. |
| Cycle entre les trois apps | R8, M2/M4, L2–L5 | Même colis, statuts et preuves concordants, accès croisé refusé. |
| Relevés / partiel / arrondis | R1–R3, M7, L7, A2 | Montants FCFA et PDF concordants avant/après opérations. |
| Devis / portefeuille / retrait | R4–R7, M5/M6 | Validation, reprise, crédit unique et affichage actualisé. |
| Appareil / exploitation / droits | M8/M10, L8–L11, A/S | Observations sur Android et back-office, anomalies consignées. |

Remplir le suivi existant `guides/recette-pilote/lot-4-suivi.csv` et le modèle
`guides/recette-pilote/retours-modele.csv` avec résultats observés, version serveur,
builds, appareil, réseau et référence de preuve sans secret. Une préparation ou
un test serveur ne vaut pas réussite terrain ; conserver `a_executer` jusque-là.

## Condition de clôture

Versions et installation identifiées ; huit cas R1–R8 réussis, parcours M/L/A/S
consignés, aucun défaut bloquant ouvert. Chaque correction a été rejouée sur la
version livrée. Les constats comptables existants servent à contrôler, sans
réécriture des anciennes factures ou sommes (D8/D9/D15).

Au 2026-10-12 : **plan prêt, recette terrain non exécutée dans cette session**.
Les derniers passages automatisés `c1b34ff` sont verts ; l'installation de ces
versions sur les deux appareils et leur disponibilité restent à confirmer.

## Première tranche automatisable — inscription incomplète

Plan du 2026-10-12, avant modification :

1. Ajouter un parcours Maestro de lecture qui ouvre l'inscription, conserve
   tous les champs vides et soumet le formulaire. Vérifier l'aide à la correction,
   une erreur de champ et le maintien sur l'inscription, sans navigation OTP.
2. Vérifier avec le vrai écran et ses modules API que ce cas n'appelle pas fetch
   et ne navigue pas vers le code SMS. Seuls transport et adaptateurs natifs
   seront remplacés en Jest, suivant S146 ; ne pas simuler signUp.
3. Garder les libellés et sélecteurs de S149 alignés ; ouvrir la PR et vérifier
   la CI ainsi que le passage Android sur la branche avant fusion.
4. Rejouer les parcours marchand sur l'APK c1b34ff déjà identifié, avec écriture
   métier et captures désactivées. Fusionner après ces vérifications puis
   consigner ce contrôle partiel de M9 sans cocher inscription valide/SMS ni
   aucun cas R1–R8 terrain.

Préparation réalisée : nouveau parcours `07-inscription-incomplete.yaml` et
test `SignUpReadOnlyScreen` avec les vrais modules auth/client. Le filet S149
vérifie un lancement avec données effacées et interdit toute saisie/script/
sous-flux dans ce parcours. Aucun code applicatif, endpoint ou dépendance
modifié ; l'APK c1b34ff contient déjà la garde exercée. Vérification locale
ciblée du refus et des sélecteurs réussie ; CI et passage Android à consigner.

## Ajustement nécessaire après le contrôle CI

CI 38288836681 : tests d'apps 242/242 réussis, mais doctor 20/21 dans les
deux apps. Nouvelles versions correctives recommandées : expo 57.0.28,
router 57.0.26, splash-screen 57.0.10, jest-expo 57.0.6 ; location 57.0.21
pour le livreur. Aucun contrôle doctor ne sera exclu.

Plan avant cet ajustement :

1. Aligner uniquement ces paquets et leurs dépendances nécessaires dans les
   deux manifests/locks ; conserver les versions React/React Native et les
   dépendances natives majeures existantes.
2. Installer depuis les locks puis vérifier typage, lint, tests et doctor ;
   CI sur la version finale de la PR avant fusion.
3. Rebuilder les deux projets EAS existants depuis le SHA fusionné, profil
   recette/preview, sans remplacer projets ou keystores ; collecter les
   rapports de source/config/build et checksum par l'outillage du lot 15.
4. Rejouer Maestro sur ces nouveaux APK, écriture/captures désactivées ;
   distinguer la vérification préalable du nouveau parcours sur c1b34ff des
   résultats après mise à jour native. Conserver l'installation/terrain en attente.

Premier passage du nouveau parcours sur c1b34ff (38288846882) : les six
parcours existants passent ; 07 échoue à trouver l'aide globale après ajout
des erreurs. Le parcours défile désormais vers cette aide après soumission,
car l'ajout des erreurs allonge le formulaire. Ce changement de parcours
n'altère pas le formulaire ni sa garde ; reprise Android à consigner.

Correctifs appliqués aux manifests/locks, dépendances indirectes nécessaires
conservées. React 19.2.3, React Native 0.86.3, Reanimated 4.5.3, Worklets 0.10.4
et Gesture Handler 3.2.1 inchangés. npm ci depuis chaque lock réussi ; tests
locaux 242/242, lint et typage réussis dans les deux apps. Aucun repli de clé,
aucune exclusion doctor. Les nouvelles versions Expo changent le binaire :
builds et reprise Maestro depuis le source fusionné nécessaires avant terrain.

## Première tranche livrée et versions à installer

PR [#243](https://github.com/malcomx2022/beninlink/pull/243) fusionnée ; source
`541d2a4bf97140015f2e9e38fd0fb277d7f74b76`. Claude S149, D1–D16 et le contrat
backend conservés. CI 38290592037 réussie sur c724d45 : tests d'apps 242/242,
doctor 21/21 chacune, outillage 62 et contrôle PHP, Laravel 1 457 tests /
52 038 assertions, répétition de déploiement réussie. CI main 38291866633
réussie avec étapes SSH recette et VPS effectivement exécutées.

Le nouveau parcours corrigé a d'abord été vérifié sur le binaire c1b34ff :
38290756714, 7/7. Preuve `recette/lot-16/validation-reference.json` ; cette
référence ne prouve pas les nouveaux paquets natifs.

Builds EAS [38291983233](https://github.com/malcomx2022/beninlink/actions/runs/38291983233)
réussis depuis le source fusionné, config canonique 361572a. Rapports fermés
source/config/projet/fichiers/sha256 vérifiés et archivés :

| App | Build FINISHED | APK à installer | Rapport |
|---|---|---|---|
| Marchand | c9d81960-cae5-45c3-8ad0-833ca4d1c363 | [Télécharger](https://expo.dev/artifacts/eas/zcWqOc-VF6kRHP1b8d0SUUCquXbpUXjk-92RkmQtBdk.apk) | `recette/lot-16/marchand-build.json` |
| Livreur | da6298ae-cbf7-4e25-ade7-937ee798e6eb | [Télécharger](https://expo.dev/artifacts/eas/YjF_Yc5kZb1_nc7eXhKZxv_yvP-7wrJtBlb6zAUWi-Q.apk) | `recette/lot-16/livreur-build.json` |

Les deux nouveaux binaires ont ensuite été rejoués sur main, avec écriture
métier et captures désactivées. JUnit et URL testées vérifiés :

| App | Run / tentative | Résultat | Fin (Africa/Lagos, 2026-10-12) |
|---|---|---|---|
| Marchand | 38294342839 / 1 | 7/7, dont inscription vide refusée | 20 h 01 min 55 s |
| Livreur | 38294346471 / 1 | 4/4 | 20 h 01 min 32 s |

Preuve `recette/lot-16/maestro-resultats.json`, distincte de la référence avant
rebuild et des échecs initiaux. Aucun compte ni SMS créé par le parcours 07 ;
le vrai écran/API vérifié ne soumet pas de requête lorsque le formulaire est vide.

**Reste terrain** : installer ces versions et confirmer deux Android disponibles,
puis inscription valide/SMS (M9), démarrage à froid, photo/signature, réseau
mobile, paiements sandbox, GPS/push et cycle marchand → livreur → back-office.
Les huit lignes R1–R8 restent `a_executer`, aucun résultat terrain inventé.
Cette tranche automatisée est livrée ; le lot 16 complet reste ouvert.

## Correction terrain — accès au profil sous la barre Android (2026-10-13)

Capture du porteur : le lien « Profil », dernier lien du tableau de bord,
est recouvert par les trois boutons de navigation Android. Le ScrollView du
tableau de bord ne réserve pas la zone de sécurité inférieure du système.

Plan avant correction :

1. Encadrer ce tableau de bord par SafeAreaView, bord inférieur uniquement,
   avec flex: 1 ; le Stack garde la gestion du haut. Le contenu défilant et
   ses zones tactiles restent au-dessus de la barre Android, sans marge fixe.
2. Vérifier typage, lint et suites existantes. Le parcours Maestro
   `06-deconnexion` ouvre déjà le profil depuis le bas du tableau de bord ;
   activer et confirmer la navigation à trois boutons sur l'émulateur marchand
   avant de jouer les parcours, sans changer la navigation de l'app livreur.
   conserver les sélecteurs S149. Aucun test de style ne remplace la mesure
   réelle sur Android.
3. Ouvrir la PR, fusionner après contrôle, compiler l'app marchand depuis le
   SHA fusionné et rejouer Maestro sur cet APK identifié. Ne pas tester le
   correctif avec un ancien binaire.
4. Fournir le nouvel APK ; confirmer ensuite sur le téléphone à trois boutons
   que « Profil » se touche après défilement. L'essai physique reste distinct
   du passage automatisé ; les autres lignes terrain restent ouvertes.

PR #246 fusionnée : source b1f2f2890188be3a2bf8cb515f9f9343ba1fec48.
CI 38381791374 verte (242 tests et doctor 21/21/app, Laravel 1457/52038,
répétition réussie). Build EAS 38384777410 réussi : marchand 4bd04f43 depuis
ce source, rapport `recette/lot-16/profil-marchand-build.json` vérifié.

Premier passage 38386983490 : arrêt avant installation de l'APK et avant
Maestro. L'action émulateur exécute chaque ligne de script séparément ; le
bloc if/case ajouté dans le workflow est donc incomplet à l'exécution.
Plan de reprise avant modification : déplacer ce bloc dans un script Bash
appelé en une seule ligne, vérifier refus/confirmation et isolation livreur,
puis rejouer le même APK sur la branche avant fusion. Aucun rebuild nécessaire
pour cette correction de l'orchestration ; aucun résultat d'app tiré de cet arrêt.

### Correction livrée et confirmée

PR #247 fusionnée, préparation exécutée dans `ci/maestro-navigation.sh` par
un seul appel Bash. Quinze contrôles locaux réussis, puis CI 38387999387
verte sur 6e4f819 et reprise Android 38387998670 réussie sur cette branche :
**7/7**, dont `06-deconnexion` (ouvrir Profil depuis le bas du tableau de bord,
puis se déconnecter). Navigation trois boutons confirmée par la sortie réelle
du script ; JUnit vérifié, écriture métier et captures désactivées.
Preuve `recette/lot-16/profil-marchand-maestro.json`.

APK testé : [marchand 4bd04f43](https://expo.dev/artifacts/eas/yPQ0nocQcffz5PbX5GjnzPUEA1AYGmQbjNP_cRuqg2c.apk),
source b1f2f28, compilé avant la correction du script de recette. Le script
et les preuves ne modifient pas le code embarqué ; ce même APK contient le
SafeAreaView de la PR #246. Source/config/projet/sha256 archivés dans le rapport.

Le **2026-10-13**, le porteur confirme après installation de cet APK :
« Oui, le profil est accessible », en réponse au contrôle du défilement et
du toucher Profil au-dessus des trois boutons Android. Preuve
`recette/lot-16/profil-telephone.json`. **Anomalie Profil close** ; aucune autre
ligne terrain (SMS, R1–R8, photo/signature, paiements, GPS/push) n'est validée
par cette seule confirmation. Claude S149 et D1–D16 conservés.
