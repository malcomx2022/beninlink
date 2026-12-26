# CLAUDE.md — mobile/ (app marchand · React Native / Expo)

> Chargé quand Claude Code travaille dans mobile/. Complète le CLAUDE.md racine.
> Garder < 200 lignes. Aucun secret ici.

## Rôle & financement
- Revue backend ↔ apps (2026-10-13, `../docs/REVUE_BACKEND_MOBILE_2026_10_13.md`) : `client.ts` envoie `Accept-Language: fr` (S90) ; l'écran de création ignore une boutique nulle (serveur antérieur) ; `parcelStatus.ts` gagne `courierCanConclude()` (copie identique dans `mobile-livreur/`). Côté serveur, `profile/update` exige désormais téléphone, courriel et raison sociale — l'écran les envoie déjà.
- Correction terrain (2026-10-13) : tableau de bord SafeAreaView sur le bord inférieur uniquement, flex: 1 ; le Stack gère le haut. Livrée en PR #246, APK 4bd04f43 installé et Profil confirmé accessible par le porteur ; plan et preuves dans `../docs/LOT_16_RECETTE_TERRAIN.md`.
- Lot 17 (2026-10-13) : exemple comptable PDF/CSV validé côté serveur ; ouverture du PDF sur Android, rendu des écrans et avis métier encore à exécuter. `../docs/LOT_17_CONTROLE_METIER_VISUEL.md`. Aucun code d'app changé, builds lot 16 conservés.
Application **marchand (PME)**, React Native / Expo. **Financée — ligne 11 / TDR-L8**
(livrable : app mobile-first React Native + APK Android pour les tests des 5 PME pilotes).
Elle **consomme l'API de `web/`** ; aucune logique de paiement propre.

## Décisions actées
- **React Native / Expo** (acté Option A ; ne pas repartir sur Flutter).
- Devise **XOF** : affichage **entier**, sans décimales. Locale **FR** par défaut.
- **Ne jamais inventer d'endpoint** : toute évolution d'API vient d'abord de `web/`.
  Le contrat est la spec OpenAPI servie par `GET /api/v10/openapi.json` (lisible sur
  `/api/docs`) ; `src/api/endpoints.ts` est vérifié contre elle par `OpenApiSpecTest`.
- URL d'API en **variable d'environnement** (sandbox vs prod). Ne pas coder en dur.

## FedaPay côté marchand
- L'app **n'accède jamais** aux clés FedaPay.
- Recharge wallet = `POST /fedapay/initiate` → récupérer `payment_url` → **navigateur sécurisé (`expo-web-browser`)**
  (le client choisit MTN/Moov, valide par USSD).
- Le solde n'est à jour **qu'après confirmation serveur** (webhook) : rafraîchir via
  l'endpoint de solde, pas sur le retour de WebView.

## Où vivent les écrans
⚠️ **expo-router** (`"main": "expo-router/entry"`) : un écran est un fichier de
**`app/`**, et son chemin est sa route — `app/(app)/customs.tsx` → `/(app)/customs`.
Il n'y a **pas** de `src/screens/`, et il n'y en aura pas. `src/` tient ce qui n'est
pas un écran : `api/`, `domain/`, `components/`, `theme/`, `i18n/`, `push/`, `session/`.
Chercher un écran dans `src/` ne trouve rien — et ne prouve rien (S68).

## Écrans (référence maquette validée)
- Auth : connexion, **inscription PME (IFU/RCCM/CNSS)**, récupération mot de passe (SMS).
- Tableau de bord (KPIs, solde wallet, alerte douane, colis récents).
- Colis : liste (En cours/Livrés/Retours), **détail + timeline de suivi + alertes douanières du colis** (S82), **création**
  (Boutique, destinataire, Catégorie, Type Jour même/Lendemain/Sous-ville/Hors-ville,
  **Cash Collection/COD**, Prix de vente, N° facture).
- Portefeuille : solde, **Recharger** (FedaPay), **Retrait** (payout), historique.
- **Factures = relevés de règlement** (Encaissé COD − Frais − TVA = Net à reverser · PDF/CSV).
- **Alerte douanière** (déclenchée à la création export · 3 niveaux Info/Avertissement/Bloquant).
  Depuis **S82 (M1)** elle se lit aussi **sur le colis** : `parcel/logs/{id}` porte
  `customs_alerts`, les alertes **de ce colis**, et le détail les rend par la même table de
  couleurs (`customsLevelColorName`) avec « Marquer traitée ». Ne jamais filtrer côté app la
  liste paginée de `customs/alerts` pour retrouver celles d'un colis : elle ment dès la page 2.
- Boutiques (multi-shop), Tarifs (poids × zone), Notifications, Profil.
  L'écran **Tarifs** ne sert plus que le **barème par zones** (**D4**, **S91 / M4**) : la
  seconde forme (quatre colonnes héritées) est tombée avec l'étape 6, et depuis S86 aucune
  société ne se déploie sans zones — un `zones` vide est dit comme une anomalie du
  transporteur (`rates.noZone`). À la **création**, les choix de zone viennent de
  `src/domain/zoneChoices.ts` : une entrée par zone, **plus de « barème hérité »** (la valeur 0
  ne menait qu'à un refus, `zone_id` est obligatoire). Une zone d'export sans pays est signalée
  **avant** l'envoi — le serveur refuserait. `MerchantAppPricingContractTest` (web) lit ces sources.

## Statuts colis (alignés backend)
**Lot 3 (2026-10-09)** : confirmation seulement avec un devis courant ; TVA/autres frais figés dans le relevé.
Référence de recharge pending persistée par compte (stockage de session), bouton « Vérifier le paiement » après
réouverture ; « Reprendre le paiement » rouvre la même URL, sans nouvelle transaction ; refus et annulation distincts de l'attente. Voir `../docs/LOT_3_CORRECTIONS.md`.

En attente → Ramassage assigné → Entrepôt → Livreur assigné → Livré ; + Livraison partielle, Retour.

## Design system
Vert `#12503A` · Ocre `#E0A63C` · rouge = incident. Sora (titres/chiffres) + DM Sans (corps).

### Visuels d'app
- Motif **« la boutique qui expédie »** : auvent ocre à festons, devanture crème, et sur le
  comptoir le **colis du livreur** (carré ocre barré de vert). Les deux apps se lisent comme
  une famille — le livreur, c'est le colis en mouvement ; le marchand, c'est là où il part.
- Source unique : `assets/source/generate.py` (SVG rendu par Chromium **headless**, Sora
  depuis `node_modules`). **Régénérer les PNG plutôt que les retoucher à la main** :
  `CHROME=/chemin/vers/headless_shell python3 assets/source/generate.py`.
- ⚠️ Un Chromium avec interface réserve ~87 px de fenêtre : la capture sort **tronquée en
  bas sans aucune erreur**. Le script refuse désormais ce résultat (contrôle `opaque=True`) ;
  même garde-fou dans `mobile-livreur/`.

## Notifications poussées (D11)
- Transport **Expo** ; l'app envoie son jeton à `POST push/register` une fois connectée,
  et appelle `push/forget` **avant** la déconnexion (`src/push`). Aucun secret côté app.
- La permission est demandée **après** connexion seulement, et un refus ne bloque rien :
  le fil (`notifications/*`) reste consultable.
- Le texte affiché est celui rédigé par le serveur ; le toucher ouvre l'écran nommé par
  `data.kind` (colis, portefeuille, relevés, douane).
- Un build Android/iOS de production a besoin des identifiants de push via
  `eas credentials` ; en Expo Go, seul l'appareil physique reçoit.

## Commandes
- **APK courant (2026-12-26)** : **ba48bce4** depuis `main` 4b8444e, FINISHED (run 51904600362), rapport `../docs/recette/revue-2026-12-25/marchand-build.json` ; clôture technique et délai réseau inclus. Maestro 51983840185 : 7/7, navigation à trois boutons, sans écriture ; preuve `marchand-maestro.json` au même endroit. Installation et terrain à constater.
- APK historique après la revue backend ↔ apps (2026-10-13) : **24a31c53** depuis `main` 334fd3c, FINISHED (run 38433296094), rapport `../docs/recette/revue-2026-10-13/marchand-build.json` ; embarque `Accept-Language: fr` et la boutique nulle ignorée. Maestro et terrain à rejouer dessus ; la ligne suivante décrit la version précédente.
- APK historique après correction Profil (PR #246/#247) : 4bd04f43 depuis b1f2f28, rapport `../docs/recette/lot-16/profil-marchand-build.json`. Maestro 38387998670 7/7, navigation trois boutons confirmée ; porteur confirme le Profil accessible après installation. Anomalie close ; preuves `profil-marchand-maestro.json` et `profil-telephone.json`.
- Lot 16 (PR #243) : parcours 07 d'inscription vide, vrai auth/client sans fetch/OTP, défilement après erreurs. Build c9d81960 depuis 541d2a4 FINISHED, Maestro 38294342839 7/7 ; correctifs Expo validés, moteurs conservés. Preuves `../docs/recette/lot-16/` ; M9 SMS et terrain ouverts.
- Lot 15 : deux comptes READY (38224560693 tentative 2) ; Maestro marchand c1b34ff 6/6 au run 38231137847. Preuves sans valeurs dans `../docs/recette/lot-15/`, sources anciennes distinctes. Installation et terrain ouverts ; inscription/SMS d'abord au plan `../docs/LOT_16_RECETTE_TERRAIN.md`.
- Lot 15, reprise Actions : cinq correctifs SDK 57 demandés par doctor (expo, constants, linking, notifications, router) ; locks actualisés ensemble. Aucun contrôle doctor exclu. Résultats et builds dans `../docs/LOT_15_BUILDS_RECETTE.md`.
- `npm install` · `npx expo start` · `npx expo lint`
- **`npx expo-doctor` avant tout build** : il attrape les erreurs de configuration qui,
  sinon, font échouer EAS après dix minutes de file d'attente. 21/21 au 2026-09-06.
- Build : `eas build -p android` (APK/AAB) · `eas build -p ios`

### Ce qu'un build EAS demande, et qui n'est pas dans le dépôt
Rien de tout ceci ne peut être versionné — ce sont des secrets et des liens de compte :

1. **un compte Expo** et `eas login` (ou `EXPO_TOKEN` dans l'environnement) ;
2. **`eas init`**, qui écrit `expo.extra.eas.projectId` et `expo.owner` dans `app.json` —
   ces deux clés sont **absentes à dessein** : elles rattachent le dépôt à un compte, et
   le choix du compte appartient au porteur ;
3. **`eas credentials`** : keystore Android et certificats iOS. ⚠️ Un keystore Android ne
   se change plus une fois l'app publiée — le générer, c'est un engagement définitif ;
4. pour le **push** (D11) : la clé de compte de service Google (FCM v1) côté Android et
   la clé APNs côté iOS, déposées elles aussi par `eas credentials`. Le backend n'en
   porte aucune.

## Conventions
- Lot 15 : préparer depuis main identifié, conserver locks/plugins/permissions courants et importer uniquement le lien EAS canonique ; rapport de build distinct de l'installation et de la recette. Voir `../docs/LOT_15_BUILDS_RECETTE.md`.
- Lot 14 : liste boutique vide après succès seulement ; données conservées pendant actualisation, reprise GET explicite, réponses dépassées ou terminées après perte de focus ignorées. Voir `../docs/LOT_14_LISTE_BOUTIQUES.md` et le point chantier du 2026-10-11.
- Lot 13 : boutique modifiable après lecture réussie seulement ; reprise = GET, état remis à zéro par route, confirmation de suppression exclusive et envoi unique. Voir `../docs/LOT_13_FORMULAIRE_BOUTIQUE.md`.
- Lot 11 : comptes de retrait inconnus ≠ liste vide ; formulaires après lecture réussie, erreur et nouvelle tentative visibles ; ajout confirmé conservé si relecture échoue, GET seul à la reprise. Voir `../docs/LOT_11_COMPTES_RETRAIT.md`.
- Lot 9 : écriture du profil confirmée distincte de sa relecture ; après confirmation, champs figés et nouvelle tentative = GET seul. Voir `../docs/LOT_9_PROFIL_ENREGISTRE.md`.
- Lot 8 : `ChoiceGroup` accepte `disabled` dans les deux apps ; les `testID` Maestro restent inchangés. Voir `../docs/LOT_8_PREUVES_LIVRAISON.md`.
- Lot 7 : profil lu sous `data.user` ; actualisation d'une session ouverte distincte de la restauration, panne réseau propagée sans effacer le compte ; réponse ignorée si le jeton a changé. Voir `../docs/LOT_7_SESSION_RESEAU.md`.
- Lot 6 : pendant le renvoi SMS, saisie et actions bloquées ; ancien code vidé après réussite seulement, erreur réessayable. Voir `../docs/LOT_6_RENVOI_SMS.md`.
- Lot 5 : champs obligatoires contrôlés avant inscription, aide téléphone/RCCM, bouton au-dessus de la zone système ; la validation des formats reste côté serveur. Voir `../docs/LOT_5_SAISIE_INSCRIPTION.md`.
- Recette terrain lot 4 : vérification SMS = `mobile` + `otp` (5 chiffres), transmis de la route d'inscription via `SessionProvider` à `src/api/auth.ts`. Ne pas envoyer le code seul ; voir `../docs/LOT_4_RECETTE_INTEGREE.md`.
- Réutiliser les patterns de l'app (navigation, services d'API, i18n) ; repérer un écran
  existant avant d'en créer un. Toute chaîne visible passe par l'i18n FR.
- **Un jeton qui tombe déconnecte l'écran** (**S144** ; **S147** : même quand le 401 arrive en page HTML d'un proxy, `client.ts` efface le jeton avant de lire le corps ; **S148** : un `signal` déjà abandonné, ou abandonné pendant la lecture du jeton, n'envoie rien — l'erreur dit « Requête annulée. », jamais « expirée », et l'écouteur posé sur le signal est retiré après la réponse) : le client d'API efface le jeton sur un 401, et `clearToken()`
  prévient `SessionProvider` (`onTokenCleared`), qui revient à la connexion. Depuis S135/S136 le serveur révoque des jetons
  en cours de session ; un écran ne garde jamais un compte dont le jeton n'existe plus (`SessionProvider.test.tsx`).
- Chaînes **natives** (nom d'app, demandes de permission iOS/Android) : `src/i18n/expo-fr.json`,
  déclaré par `expo.locales` dans `app.json`. Sans ce fichier, Expo ne fait qu'avertir au
  `prebuild` et les textes natifs restent en anglais.
- **Une liste servie paginée se parcourt.** Depuis **S78** l'enveloppe porte un bloc
  `page` à la racine (`current`, `per_page`, `last`, `total`) : le module d'API l'obtient
  par `api.getPaged()`, rend `{items, hasMore}` (`src/api/pagination.ts`), et l'écran ne
  lit que `hasMore` pour demander la suite sur `onEndReached` — idiome de
  `app/(app)/invoices.tsx`. Les constantes `*_PER_PAGE` restent le **repli** quand `page`
  manque (serveur d'avant S78) ; « une page pleine, donc il en reste » était avant S78 la
  seule déduction possible, et une constante fausse faisait perdre des lignes **en
  silence** (S68 : l'écran douane en lisait 20 sur N). `MerchantAppCustomsContractTest`
  compare ces constantes aux `paginate()` du serveur et vérifie que les modules lisent
  `page`. Un écran ne compare plus lui-même une longueur à une constante.
- **`src/domain/` n'importe rien.** Les tables de correspondance y sont pures : elles
  rendent un code ou un **nom** de couleur, jamais une valeur de thème. L'écran résout le
  nom dans `colors`. C'est ce qui les garde lisibles depuis les tests de `web/`.
- ⚠️ **Une couleur de gravité vient de la charte, pas du goût.** `colors.ts` nomme
  `danger` (BLOQUANT), `warning` (AVERTISSEMENT) et `info` (INFO) pour la douane. L'ocre
  est réservé aux **actions clés**, et le vert primaire se lit « tout va bien » : les
  employer pour une alerte ment sur sa gravité (S68).
- **Deux niveaux de tests, deux rôles** (**S84 / M2**). `npm test` (Jest, préréglage
  `jest-expo`, `@testing-library/react-native` 14 — `await render`, `await fireEvent`) **exécute**
  ce qui est à l'app : les modules purs de `src/domain/` et `src/api/pagination.ts`, et les
  composants extraits pour être rendus (`CustomsAlertCard`). **S101** : la liste des colis lit
  `customs_pending` (optionnel, serveur d'avant S101 toléré) et pose une pastille « Douane » sur la carte.
  **S103** : cette carte est un composant extrait, `ParcelCard` (`src/components/`), rendu en test
  (pastille, montant FCFA entiers, statut du backend, toucher) ; l'écran `parcels.tsx` ne fait que la poser. Le **contrat** avec `web/` reste
  tenu en PHPUnit dans `web/tests/` — `OpenApiSpecTest` (endpoints), `ParcelStageTest`
  (statuts), `MerchantAppCustomsContractTest` (tailles de page, valeurs des enums, la carte
  bien branchée) — parce qu'un test d'app ne peut pas lire `web/`. Un écran `expo-router`
  ne se rend pas en test : on en **extrait** le morceau à prouver en composant. Avant tout
  commit : `npx tsc --noEmit`, `npx expo lint`, `npm test` ; le job `apps` du workflow les
  rejoue sur la pull request (sans conditionner le déploiement serveur).
- **Tests d'intégration : l'écran, le module d'API et le vrai client, seul `fetch` simulé** (**S146**).
  `src/testing/fetchMock.ts` fabrique les réponses et décode les appels ; `src/testing/fields.ts` trouve
  un `Field` par son libellé. Connexion (avec le vrai `SessionProvider`), mot de passe oublié /
  réinitialisé, changement de mot de passe et liste des colis se rendent ainsi ; le client, le jeton,
  les modules d'API et `t()` ont leurs tests unitaires. Chaque `beforeEach` fait `jest.resetAllMocks()`
  et `clearToken()` : une réponse `mockResolvedValueOnce` ou un jeton d'un test ne passe pas au suivant.
- **Parcours Maestro** (**S149**) : `.maestro/` rejoue les écrans sur l'APK de recette installé
  (`docs/guides/recette-pilote/MAESTRO.md`). Les parcours visent le texte de `src/i18n/fr.ts` et
  quelques `testID` ; `src/maestro.test.ts` échoue si un texte visé disparaît de `fr.ts` ou si un
  `id:` ne correspond à aucun `testID`. Renommer une phrase ou retirer un `testID` utilisé par un
  parcours, c'est mettre le parcours à jour dans le même commit. Aucun identifiant dans les
  parcours : `${MAESTRO_IDENTIFIANT}` / `${MAESTRO_MOT_DE_PASSE}`. Le tag `ecriture` (création de
  colis, livraison) est exclu par `config.yaml`.

## Clôture technique après revue Claude (2026-10-13)
Comptes/retraits : toutes les pages servies S78 sont parcourues (pas seulement
les dix premiers). Numéro export : indicatif requis, jamais préfixé en béninois.
Plan et preuves : `../docs/PLAN_CLOTURE_TECHNIQUE.md`. Nouveau build requis ;
24a31c53 est antérieur à ces corrections, preuves terrain toujours ouvertes.

CI main bd3805d / #256 réussie : 252 tests Jest, typage / lint, Doctor 21/21.
Première tentative EAS38599497717 échouée. Reprise38604867641 depuis c6b6611 :
EAS_QUOTA confirmé ; quota Expo à rétablir. Aucun nouveau
APK / Maestro validé ; 24a31c53 reste une version antérieure.
Remplacée le 2026-12-26 par ba48bce4 (Maestro 7/7).

Patches Expo requis après CI38601714136 : six dépendances directes et six
transitives SDK alignées dans les deux lockfiles ; React / RN et autres
bibliothèques natives conservés. npm ci, typage / lint et Jest 252 / 247 verts.
Doctor : 21/21 en CI38603217900 et pendant la nouvelle tentative EAS.
