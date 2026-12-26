# CLAUDE.md — BeninLink (monorepo · Option A actée)

> Index du dépôt lu par Claude Code. Le détail vit dans les CLAUDE.md par dossier
> et dans .claude/rules/. Garder < 200 lignes. Aucun secret ici.
> Décision : Option A — socle We Courier (backend seul) + apps React Native neuves.
> Dernière revue : 2026-10-13 (lot 17 et point de chantier ; dernière session Claude : S150 — le back-office est français par défaut jusque dans ses attributs, scripts, bibliothèques, exports et semences ; S149 — les parcours des deux apps rejouables sur un vrai Android (Maestro) ; S148 — une requête abandonnée par l'app ne part pas ; S147 — « mot de passe oublié » ne dit plus quelles adresses ont un compte ; S146 — les deux apps testées de l'écran à la requête ; S145 — un compte désactivé n'obtient plus de jeton, et perd les siens ; S144 — un jeton révoqué ramène les apps à l'écran de connexion ; S143 — le courriel de réinitialisation part en file, en français ; S142 — la page de connexion ne dit rien d'un compte à qui n'a pas son mot de passe ; S141 — réinitialiser son mot de passe sur le site n'ouvre pas de session ; S140 — la connexion Google ou Facebook reste dans sa société ; S139 — « se souvenir de moi » ne garde pas le mot de passe ; S138 — la session d'une inscription ne garde ni mot de passe ni code ; S137 — un code SMS ne sert qu'une fois, et pas longtemps ; S136 — se déconnecter d'un appareil ne déconnecte pas les autres ; S135 — un mot de passe changé ferme les autres accès ; S134 — un mot de passe neuf a huit caractères au moins ; S133 — un numéro béninois se saisit comme on le dit ; S132 — le cookie de session ne part plus en clair ; S131 — la surface publique a une cadence bornée ; S130 — le parcours OTP du site marchand est limité comme l'API ; S129 — le retour Stripe n'active qu'un abonnement, pour le compte qui a payé ; S128 — la partie serveur de S126 est close ; S127 — un texte riche écrit par un autre est nettoyé avant d'être rendu ; S126 — un fichier téléversé ne devient jamais du code serveur ; S125 — l'arriéré des droits du back-office fermé ; S124 — l'installateur de modules fermé, cinq écrans gardés par leur droit ; S123 — l'origine d'un mouvement de portefeuille se lit en français ; S122 — une date affichée parle la langue de son lecteur ; S121 — un montant affiché est en FCFA entiers ; S120 — le registre dit l'état du 2026-10-08 ; S119 — les scripts du back-office parlent français ; S118 — les messages du back-office et de l'API parlent français ; S117 — le back-office parle français, ses comptes sont béninois ; S116 — le panneau marchand parle français et compte en FCFA ; S115 — le parcours d'une PME pilote parle français, du formulaire au courriel ; S114 — les pages d'erreur et les phrases des vues parlent français ; S113 — aucune clé de traduction affichée brute ; S112 — le catalogue français ne garde plus d'anglais ; S111 — aucune marque tierce sur les pages publiques ; S110 — la société renommée, les secrets de recette nommés ; S109 — l'état du serveur corrigé : quatre points sur cinq faits, le renommage attend ; S108 — compte rendu serveur, corrigé par S109 ; S107 — dette technique T2, T3, T9 tranchée (D15) ; S106 — R1, R2 et R8 actés par des défauts réversibles ; S105 — la page des plans ne dépend plus d'un réglage Stripe absent ; S104 — un compte livreur n'entre pas au back-office web ; S103 — les cartes de colis des deux apps rendues en test ; S102 — le registre dit la production vraie ; S101 — les listes de colis signalent le document douanier à collecter ; S100 — la CI des pull requests n'attend plus le déploiement de main ; S99 — le garde du .env refuse le mode debug en production ; S98 — mot de passe oublié dans l'app livreur ; S97 — le garde du .env refuse un cache non partagé ; S96 — les entrées d'authentification de l'API limitées contre la force brute ; S95 — le livreur voit l'alerte douanière de sa course ; S94 — l'alerte douanière sur la fiche colis web ; S93 — la vitrine d'une société neuve parle français ; S92 — les semences parlent du Bénin ; S91 — l'app marchand ne sert plus que le barème par zones ; S90 — l'API négocie sa langue par Accept-Language ; S89 — un déploiement refusé remet l'ancien code ; S88 — l'installateur fermé sur une base installée ; S87 — plus de mot de passe public sur les comptes d'amorçage ; S86 — une installation neuve réussit son premier déploiement ; S85 — le contrat de l'app livreur tenu en PHPUnit ; les dates de ce fichier,
> de web/CARTOGRAPHIE.md et de docs/DECISIONS_METIER.md sont tenues à jour par lot).

## Structure (active)
| Dossier | Techno | Rôle | Financement |
|---|---|---|---|
| `web/` | Laravel / **PHP 8.3** | Backend We Courier : multi-tenant, API, paiements, facturation. **Cœur / contrat.** | Ligne 10 (backend MVP) |
| `mobile/` | React Native / Expo | App **marchand** (PME) : colis, wallet, factures, douane. | **Ligne 11 / TDR-L8 — financé** |
| `mobile-livreur/` | React Native / Expo | App **livreur** : courses, statuts, encaissement COD, gains. | **Fenêtre Création ouverte le 2026-09-05** (v1 à v3 et visuels livrés, hors ligne 11) |

## Déprécié (référence seulement — ne pas développer)
- `courier_merchant_saas-main/` (Flutter) et `courier_delivery_saas-main/` (Flutter) :
  apps mobiles d'origine We Courier. **Conservées pour la licence/le code source de
  référence**, remplacées par `mobile/` et `mobile-livreur/`. Ne rien y coder.

## Règle d'or du projet
- **Appropriation, pas réécriture** : la valeur s'ajoute **par extension** autour de
  We Courier ; ne jamais modifier son cœur de façon invasive.
- **`web/` est le contrat** : on fait évoluer le backend d'abord ; les apps mobiles
  **consomment son API**. Jamais l'inverse. Une app n'invente pas d'endpoint.
- **Ordre** : un changement d'API part de `web/`, puis `mobile/` et `mobile-livreur/` suivent.

## Décisions actées (transverses)
- **Mobile** : **React Native / Expo** (acté Option A). Les apps Flutter sont dépréciées.
- **Mobile Money** : **FedaPay** (MTN MoMo + Moov Money Bénin) — côté `web/` uniquement.
- **Devise** : **XOF (FCFA)** — montants **entiers, sans décimales**, partout.
- **Langue** : **français** par défaut.
- **Statuts colis** (source = backend We Courier) : En attente → Ramassage assigné →
  Entrepôt → Livreur assigné → Livré ; + Livraison partielle, Retour, Annulé.
- Cadre : subvention **NEXT IMPACT**. Taux **1 USD = 577 FCFA**.

## Design system (partagé mobile)
- Vert profond `#12503A` (primaire) · Ocre `#E0A63C` (actions clés) · rouge = incident.
- Typo **Sora** (titres/chiffres) + **DM Sans** (corps). FCFA en entiers.
- `mobile/` et `mobile-livreur/` partagent la même charte.

## Où atterrit chaque chantier
| Chantier | web/ | mobile/ (marchand) | mobile-livreur/ |
|---|---|---|---|
| Francisation + FCFA | oui | oui | oui |
| IFU / RCCM / CNSS | oui | oui (inscription) | — |
| FedaPay | oui (gateway+webhook) | oui (navigateur recharge) | — |
| SYSCOHADA / relevés | oui | oui (factures = relevés) | — |
| Alertes douanières | oui (Module 4) | oui (création + tableau) | — |
| Reporting SaaS (MRR…) | oui | — | — |
| OpenAPI / Swagger | oui (génère) | consomme | consomme |
| Suivi / statuts colis | oui | oui (timeline) | oui (changer statut) |
| Notifications poussées | oui (transport D11) | oui (fil + push) | oui (push seul) |

Le module **FedaPay** vit **entièrement dans `web/`**. Les apps ouvrent seulement
l'`payment_url` renvoyée par le backend ; elles n'accèdent jamais aux clés.

## Travailler avec Claude Code
- Revue complète (2026-12-25) : `docs/REVUE_COMPLETE_2026_12_25.md` ; mouvements d'argent hors colis et retraits rendus atomiques, verrouillés et faits une seule fois (webhook FedaPay, portefeuille, versements d'agence, remises, recettes, salaires, relevés) ; dépendances PHP corrigées dans les contraintes existantes ; `MoneyMovementIntegrityTest` et 12 cas concurrents. Restent : APK, Laravel 12, idempotence de `parcel/store`, réception humaine. D1–D17 inchangées.
- Guides utilisateur (2026-10-14) : `docs/guides/utilisateur/` — trois .docx en français (app livreur, app marchand, back-office web par profil : administrateur, responsable d'agence, panneau marchand, super-administrateur), libellés relevés dans le code, captures réelles du back-office local de recette ; sources et procédure de régénération dans `docs/guides/utilisateur/README.md`.
- Lot 19, français par défaut (2026-10-14) : `docs/LOT_19_BACK_OFFICE_FRANCAIS.md` ; libellés de validation (170), exports en FCFA, six semences et migration de rattrapage (valeurs d'usine seules), modèles d'import béninois, bibliothèques JS en français (`public/backend/libs/js/i18n/`), attributs et pages ; quatre filets (`BackOfficeAttributesSpeakFrenchTest`, `ValidationAttributesSpeakFrenchTest`, `FreshSessionSpeaksFrenchTest`, `SeededLabelsSpeakFrenchTest`).
- Revue backend ↔ apps (2026-10-13) : `docs/REVUE_BACKEND_MOBILE_2026_10_13.md` ; aucun appel d'app sans route. Vingt écarts corrigés par extension, dont trois critiques (livraison rejouée par un retour, COD négatif créditant le portefeuille, colis livré modifiable) et trois fuites de périmètre (`wallet/history?search`, `dashboard/filter`, suivi public) ; `BackendMobileAlignmentTest` (18 cas) les fige. Règle **D17 confirmée le 2026-10-14** : un livreur ne conclut qu'un colis confié ou reprogrammé (`COURIER_OUTCOME_FROM`, serveur et apps). Suite (2026-10-14) : les trois P1 de la revue finale (#254) traités — charge utile livreur limitée (`deliveryManParcelEvents()`), statut relu sous verrou dans la transaction (`lockOutcomeParcel()` dans le code intégré), disponible d'un retrait réservé par `MerchantWithdrawalService` (`InsufficientMerchantBalance` conservée) ; `BackendMobileAlignmentTest` 21 cas, § 9 du rapport. Constats historiques au § 6 : pagination et export traités par #256, suivi au § 10 ; D1–D16 et S149 inchangés.
- **APK courants (2026-12-26, run 51904600362 depuis `main` 4b8444e)** : marchand **ba48bce4**, livreur **f14150cd**, FINISHED ; rapports et preuves Maestro `docs/recette/revue-2026-12-25/`. Ils embarquent la clôture technique (#256), les patches Expo (#259) et le délai réseau de la revue (#263). Maestro sans écriture ni capture : marchand 7/7 avec trois boutons (51983840185), livreur 4/4 en navigation par défaut de l'émulateur (51998817051). Installation sur téléphone et terrain à constater ; les lignes suivantes décrivent les versions précédentes.
- APK historiques d'avant clôture, après la revue backend ↔ apps (2026-10-13, run 38433296094 depuis `main` 334fd3c) : marchand **24a31c53**, livreur **b97b5fce**, FINISHED, rapports `docs/recette/revue-2026-10-13/` (§ 8 du rapport de revue). Ils embarquent `Accept-Language: fr`, l'issue de course limitée aux statuts 7/8 et la boutique nulle ignorée ; aucun passage Maestro ni cas terrain encore rejoué sur eux — les lignes suivantes décrivent les versions précédentes.
- APK marchand historique après correction Profil (PR #246/#247) : 4bd04f43 depuis b1f2f28, FINISHED ; rapport `docs/recette/lot-16/profil-marchand-build.json`. Maestro 38387998670, 7/7 avec trois boutons confirmés ; porteur confirme le Profil accessible sur son téléphone après installation. Preuves `profil-marchand-maestro.json` et `profil-telephone.json` ; premier arrêt du runner conservé. Livreur historique : da6298ae depuis 541d2a4.
- Correction terrain marchand (2026-10-13) : SafeAreaView protège le bas du tableau de bord, Profil accessible au-dessus des boutons Android. PR #246/#247 fusionnées ; anomalie confirmée corrigée par le porteur avec APK 4bd04f43. Autres cas du lot 16 encore ouverts, Claude S149 et D1–D16 inchangés.
- Lot 17, préparation technique (2026-10-13) : `docs/LOT_17_CONTROLE_METIER_VISUEL.md` ; 89 tests comptables/pilote et 450 assertions réussis, PDF/CSV fictifs concordants dans `docs/recette/lot-17/`. Suivi humain C1–C4/V1–V4/L6 à exécuter ; lot 16 terrain ouvert, aucune nouvelle session Claude ni décision D1–D16.
- Contrôle des comptes de recette (lot 15, PR #240) : run 38224560693 tentative 2, READY pour les deux paires après actualisation des secrets confirmée ; preuve `docs/recette/lot-15/comptes-reprise.json`. Tentative 1 refusée conservée. Validation Laravel en lecture seule autorisée, aucun compte modifié ; Claude S149 inchangé.
- Historique recette (lot 15) : `docs/LOT_15_BUILDS_RECETTE.md` ; c1b34ff validé 6/6 marchand et 4/4 livreur. Tentative 1 livreur bloquée avant formulaire, cause non établie ; preuve historique `docs/recette/lot-15/maestro-c1b34ff.json`. Les versions courantes sont celles du lot 16 ci-dessous.
- Plan du lot 16 : `docs/LOT_16_RECETTE_TERRAIN.md` ; inscription/SMS d'abord puis R1–R8 et M/L/A/S, preuves sur deux Android. Aucun cas terrain validé par les seuls passages Maestro ; D1–D16 conservées.
- Lot 16, première tranche (PR #243) : `07-inscription-incomplete`, refus local sans fetch/OTP testé avec vrais modules. Après défilement vers l'aide, nouveau binaire 541d2a4 validé 7/7 marchand et 4/4 livreur (38294342839/38294346471). Preuves `docs/recette/lot-16/`, SMS/inscription complète et terrain encore ouverts.
- Lot 16, première tranche : deux builds FINISHED depuis 541d2a4 (c9d81960 marchand, da6298ae livreur), paquets Expo 57 alignés, doctor 21/21/app, React/RN/moteurs conservés. Rapports source/config/sha256 et APK dans `docs/recette/lot-16/`. Installation sur deux Android à confirmer ; ne pas employer les anciens liens pour valider les correctifs natifs.
- Point du chantier actualisé au 2026-10-12 : `docs/POINT_CHANTIER_2026_10_11.md` ; lots livrés, versions APK, validation automatisée du lot 15 et prochaines étapes 16–18 ; installation et recette terrain ouvertes.
- Liste des boutiques (lot 14, 2026-10-11) : `docs/LOT_14_LISTE_BOUTIQUES.md` ; chargement distinct du vide, reprise GET et réponses anciennes ignorées après retour du formulaire.
- Formulaire boutique marchand (lot 13, 2026-10-11) : `docs/LOT_13_FORMULAIRE_BOUTIQUE.md` ; lecture confirmée avant modification/suppression, reprise GET et formulaire propre à chaque route.
- Preuves de recette Android (lot 12, 2026-10-11) : `docs/LOT_12_RECETTE_MAESTRO.md` ; orchestration S149 et captures, compte de recette à distinguer d'un défaut d'app.
- Chargement des comptes de retrait (lot 11, 2026-10-10) : `docs/LOT_11_COMPTES_RETRAIT.md`.
- Refus de validation du compte (lot 10, 2026-10-09) : `docs/LOT_10_VALIDATION_COMPTE.md`.
- Profil enregistré et relecture (lot 9, 2026-10-09) : `docs/LOT_9_PROFIL_ENREGISTRE.md`.
- Preuves de livraison (lot 8, 2026-10-09) : `docs/LOT_8_PREUVES_LIVRAISON.md`.
- Profil et session réseau des apps (lot 7, 2026-10-09) : `docs/LOT_7_SESSION_RESEAU.md`.
- Renvoi SMS marchand (lot 6, 2026-10-09) : `docs/LOT_6_RENVOI_SMS.md`.
- Saisie inscription marchand (lot 5, 2026-10-09) : `docs/LOT_5_SAISIE_INSCRIPTION.md`.
- Recette intégrée (lot 4, 2026-10-09) : `docs/LOT_4_RECETTE_INTEGREE.md` ; preuves terrain à compléter, versions serveur/APK à identifier.
- Corrections d'alignement (lot 3, 2026-10-09) : `docs/LOT_3_CORRECTIONS.md`.
- Revue d'alignement des trois applications (lots 1–2, référence S145) :
  `docs/REVUE_ALIGNEMENT_LOTS_1_2.md` ; écarts et critères de correction, sans changement des décisions historiques.
- `claude` à la racine pour la vue d'ensemble ; `cd web` / `cd mobile` / `cd mobile-livreur`
  pour un contexte ciblé (le CLAUDE.md local se charge).
- Gros changement → **plan mode** d'abord.
- **Étape 0 (cartographie)** avant de coder dans `web/` : voir web/CLAUDE.md.

## Déploiement (rappel)
- Seul **`web/`** part sur le VPS (racine nginx = `web/public`).
- Les apps RN se **compilent** (EAS build : APK/AAB, IPA) et se distribuent via stores /
  Expo ; leur seul lien serveur est l'URL d'API.

## Lot 18 — dossier de réception préparé (2026-10-13)
Plan : `docs/LOT_18_CLOTURE_PILOTE.md` ; dossier : `docs/DOSSIER_CLOTURE.md`.
DAT existant resynchronisé S149/D1–D16 ; prompts initiaux explicitement archivés.
Suivi cinq PME : `docs/guides/recette-pilote/lot-18-pme-suivi.csv`.
Disponibilités à organiser (porteur) ; installation livreur non confirmée.
Huit cas terrain, neuf contrôles humains et cinq PME restent ouverts ;
aucune réception finale prononcée. Profil marchand confirmé et clos.

Suite lot 18 : `docs/guides/recette-pilote/SEANCE.md` organise les parcours
et les preuves. Plan préalable `docs/LOT_18_SEANCE_PLAN.md`. Date et
disponibilités à convenir ; aucun résultat terrain ajouté.

Relecture après PR #251–253 : `docs/REVUE_FINALE_CLAUDE_2026_10_13.md`.
18 tests/95 assertions backend et 35/38 tests ciblés apps verts. Données
internes et concurrence étaient ouverts à cette revue ; traités ensuite par
#255/#256 et vérifiés sous concurrence MariaDB / lectures MySQL. APK antérieurs
24a31c53/b97b5fce à remplacer ; D17 explicitement confirmée par le porteur.

## Clôture technique après revue finale
Plan : `docs/PLAN_CLOTURE_TECHNIQUE.md`. Sérialisation, transitions/retraits
verrouillés, OTP par société, pagination imbriquée, export et dates corrigés.
Main bd3805d / #256 conserve Claude #255 et S150/#257. CI38594876361 verte :
1 543 tests / 54 492 assertions, 252 / 247 Jest, Doctor 21/21,
8 essais concurrents / 140 assertions ;
VPS et recette déployés. Synthèse `docs/recette/cloture-technique/ci-main.json`. Nouveaux APK requis : 24a31c53/b97b5fce sont antérieurs à ce chantier.
D1–D16 conservées ; D17 confirmée le 2026-10-14, réception terrain ouverte.

Intégration de Claude PR #255 : contrat d’événements sans comptes utilisateurs,
`User::$hidden`, statuts de départ explicites et exception de solde conservés.
Contrôles intégrés réussis. Reprise livraison : `docs/PLAN_CLOTURE_LIVRAISON.md` ;
Première tentative EAS38599497717 échouée ; PR #259 fusionnée c6b6611 après
CI38603217900 verte. Nouvelle tentative EAS38604867641 : **EAS_QUOTA** deux apps,
Jest / Doctor21/21 réussis. Quota Expo à rétablir avant builds et Maestro ;
preuve `docs/recette/cloture-technique/eas-quota.json`.
Depuis (2026-12-03, run 47182206482, après #261/#262) : plus de refus de quota,
mais job coupé à 50 minutes, builds en attente ; aucun APK consigné.
Levé le 2026-12-26 (run 51904600362) : APK ba48bce4 / f14150cd, voir « APK courants ».
Huit cas terrain, neuf contrôles humains et cinq PME restent à réceptionner.

Preuve CI de PR conservée (#258) : `docs/recette/cloture-technique/ci.json`,
complétée par la preuve de main. `lockOutcomeParcel` et
`MerchantWithdrawalService` portent les transactions communes.

Patches Expo requis après CI38601714136 : six dépendances directes et six
transitives SDK alignées dans les deux lockfiles ; React / RN et autres
bibliothèques natives conservés. npm ci, typage / lint et Jest 252 / 247 verts.
Doctor : 21/21 par app en CI38603217900 et pendant la nouvelle tentative EAS.
