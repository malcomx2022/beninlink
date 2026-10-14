# Revue complète du backend et de son alignement avec les applications mobiles

Date : 2026-10-13. Base : `main` à `ff18f2e` (S149, lots 17 et 18 préparés), branche de travail
`claude/trusting-turing-ut9wbz`. Périmètre : `web/` (Laravel, le contrat), `mobile/` (app marchand),
`mobile-livreur/` (app livreur). Cette revue complète la [revue d'alignement des lots 1–2](REVUE_ALIGNEMENT_LOTS_1_2.md)
et les [corrections du lot 3](LOT_3_CORRECTIONS.md) ; elle ne modifie aucune décision D1–D16 et ne
remplace ni la recette terrain (lot 16) ni la réception (lot 18).

## 1. Méthode

1. **État initial mesuré avant de toucher au code** : suite Laravel complète sur SQLite en mémoire,
   typage, lint et Jest des deux apps (§ 5).
2. **Trois lectures croisées, indépendantes**, chacune confrontée ensuite au code par moi avant
   d'être retenue : (a) chaque appel de `mobile/src/api/*.ts` contre `routes/api.php`, les
   contrôleurs `Api/V10`, les FormRequests, les Resources et `public/openapi/v10.json` ; (b) la même
   chose pour `mobile-livreur/src/api/*.ts` ; (c) une revue de correction et de sécurité des routes
   consommées par les apps (périmètre `company_id`/marchand/livreur, montants XOF, FedaPay, transitions
   d'état, enveloppes). Les écarts « exécutés » l'ont été par des tests jetables sur SQLite, hors
   dépôt ; ceux retenus ici sont **tous figés par un test versionné**
   (`web/tests/Feature/BackendMobileAlignmentTest.php`, 18 cas).
3. **Corrections dans le cadre** : par extension, côté `web/` d'abord puis les apps ; aucune route
   inventée, aucune colonne migrée, aucun état du cycle de vie redéfini.

## 2. Alignement des appels — constat

| Point | Marchand (`mobile/`) | Livreur (`mobile-livreur/`) |
|---|---|---|
| Appels sans route serveur | **aucun** (37 chemins, `MISSING = {}`) | **aucun** (14 appels) |
| Verbe et groupe de middleware (`CheckApiKey`, `auth:sanctum`, `userType`) | conformes | conformes |
| Charges utiles ↔ validation | conformes, sauf § 3 (C2, 2.3) | conformes (`parcel_id` + `status_action`, `cash_collection` entier ≥ 0, multipart `image`/`signatureImage`) |
| Forme des réponses lue par l'app | conforme (enveloppe `success`/`message`/`data`, bloc `page` S78) | conforme ; aucune route livreur ne pagine |
| 401 (jeton révoqué) / 403 (mauvais type) / 422 / 429 | lus et traités par `client.ts` | idem |
| Issues de course | — | les trois (`9`, `32`, `24`) identiques app / `ApiParcelStatus` / `switch` serveur |
| En-tête `Accept-Language` | absent → corrigé (§ 3) | absent → corrigé |
| Routes servies mais non appelées | `dashboard/filter`, `analytics`, `parcel/filter|edit|update|delete`, `status-wise/parcel/list`, `statements/*`, `account-transaction/*`, `fraud/*`, `support/*`, `news-offer`, `payment-account/edit|update|delete`, `payment-request/create|edit|update|delete`, `refresh`, `fcm-*`, `hub`, `general-settings`, `all-currencies` | `deliveryman/parcel/index`, `parcel/partial-delivered/{id}`, `payment-logs`, `parcel-status`, `refresh`, `GET /profile`, `profile/update` |

Les routes non appelées restent dans le contrat (documentées dans `OpenApiSpecTest` et
`DeliverymanAppContractTest`) : elles ne sont pas des écarts, mais une surface à garder bornée — c'est
là que plusieurs écarts ci-dessous vivaient (`dashboard/filter`, `parcel/update`,
`payment-request/update`).

## 3. Écarts corrigés dans ce lot

Gravité : **critique** = argent ou données d'autrui ; **majeur** = parcours cassé ou contrat trompeur ;
**mineur** = enveloppe ou robustesse. Tous sont vérifiés sur le code courant et figés par un test.

| N° | Gravité | Constat (avant) | Correction | Fichiers |
|---|---|---|---|---|
| C1 | critique | Un livreur rejouait « livré → retour → livré » : `returntoQourier()` n'avait aucun garde de statut, `parcelDelivered()` ne refusait qu'un colis déjà livré. Mesuré : solde marchand et livreur, relevés et écritures **doublés**. | Les trois issues (livré, partiel, retour) ne s'écrivent que depuis **confié (7)** ou **reprogrammé (8)** — `ParcelRepository::COURIER_OUTCOME_FROM`, garde `deliveryManMayConclude()` posé **après** le contrôle de propriété S7 ; 422 `parcel.courier_outcome_refused`, rien d'écrit. | `ParcelRepository`, `DeliveryManParcelController`, `DeliverymanController`, `lang/*/parcel.php` |
| B | majeur | L'app livreur proposait « changer le statut » sur tout colis « en cours » (ramassage assigné, entrepôt…) : un livreur aussi ramasseur, ouvert sur la fiche par le push d'affectation, pouvait retourner un colis jamais confié (écrit tel quel) ou le livrer (500). | `courierCanConclude()` dans `src/domain/parcelStatus.ts` des **deux** apps (même liste que le serveur) ; la fiche livreur ne propose l'issue que sur 7 et 8. | `mobile-livreur/app/(app)/parcel/[id]/index.tsx`, `src/domain/parcelStatus.ts` (+ tests) des deux apps |
| A | majeur | `deliveryman/parcel/details/{id}` passait par `details()`, qui filtre `hub_id` sur l'agence du livreur : un colis créé depuis une autre agence, visible sur son tableau de bord, rendait une fiche vide (500 sur `null`). | `deliveryManDetails()` : la fiche suit la course confiée (périmètre S7), pas l'agence. | `ParcelRepository`, `DeliveryManParcelController` |
| C2 | critique | `parcel/store` ne validait pas `cash_collection` : un COD **négatif** traversait `ChargeCalculator` et `WalletDebit` et **créditait** le portefeuille prépayé (mesuré : solde 0 → +99 940). | `cash_collection` : `nullable|integer|min:0` dans `MerchantPanel/Parcel/StoreRequest` (création et modification, API et panneau). | `StoreRequest` |
| C3 | critique | `parcel/update/{id}` (et le panneau marchand, même dépôt) modifiait un colis **déjà livré** : `cash_collection` et `current_payable` réécrits, le relevé suivant payait le montant inventé. `edit()` et `destroy()` refusaient déjà hors « En attente ». | Garde `PENDING` dans `MerchantParcelRepository::update()` (web et API) ; l'API répond 422 `parcel.update_error_message`. | `MerchantParcelRepository`, `ParcelController`, `lang/*/parcel.php` |
| M1 | critique | `wallet/history?search=` : le `orWhere` de recherche vivait au niveau de `user_id` → `(moi AND tx LIKE s) OR (marchand|utilisateur LIKE s)` : un marchand lisait les mouvements des autres marchands de la société (famille S57/S60). | Groupe de `OR` dans sa fermeture, sous le périmètre (les deux occurrences du dépôt). | `WalletRepository` |
| M2 | majeur | `dashboard/filter` : `->where(9)->orwhere(32)` au premier niveau → les colis **partiels de tous les marchands** entraient dans `t_sale` et `t_delivery_fee`. | Fermeture `livreOuPartiel`. | `DashboardController` |
| M3 | majeur | `parcel/tracking/{id}` (public) rendait les évènements bruts avec leurs relations `users` entières : courriel, mobile, **salaire, code OTP, jetons d'appareil** du personnel, solde du livreur ; et 500 sur un numéro inconnu. | Charge utile dédiée : étape, libellé, note, date, et un **nom** (agence, livreur, ramasseur, auteur) ; `merchant_name` seul côté colis ; 404 sur un numéro inconnu. | `MerchantParcelRepository::parcelTrack()`, `ParcelController` |
| M4 | majeur | `payment-request/update/{id}` vérifiait « en attente » sur l'`id` d'URL puis écrivait sur `$request->id` : une demande déjà réglée se réécrivait. | Forme S83 : la ressource est celle de l'URL (`$request->merge(['id' => $payment->id])`). | `PaymentRequestController` (API) |
| M5 | majeur | Chaque retrait était comparé **seul** au solde : trois demandes de 100 000 sur 100 000 passaient toutes, et chacune se réglait. | `montantEnAttente()` dans le dépôt : `amount + demandes en attente ≤ solde`, API et panneau marchand. | `PaymentRequestRepository` (+ interface), les deux `PaymentRequestController` |
| F1 | majeur | Le bouton « Approuver » des demandes de recharge créditait une ligne **FedaPay en attente**, donc jamais payée — alors que le webhook signé est la seule source de vérité. | `approve()` refuse une ligne `source = FedaPay` (message `parcel.wallet_fedapay_manual_approval_refused`) ; le chemin du webhook est inchangé. | `Backend/MerchantPanel/WalletController` |
| 2.1 | majeur | `parcel/create` servait `shops: [null, …]` quand la boutique par défaut avait été supprimée (`shops/delete/{id}` l'autorise) : l'écran de création de l'app plantait. | `getShops()` ignore une boutique par défaut absente ; l'app filtre aussi le trou (serveur antérieur). | `MerchantParcelRepository`, `mobile/app/(app)/parcel/new.tsx` |
| 2.3 | majeur | `profile/update` (API) ne validait que `name`/`address` mais le dépôt réécrivait `mobile`, `email`, `business_name` tels que reçus : un téléphone vidé devenait `null` (plus de SMS ni de code). | `mobile` (forme rangée S133, unique hors soi), `email` (valide, unique hors soi) et `business_name` exigés dans l'API ; `Profile\UpdateRequest` du back-office inchangé. | `AuthController::profileUpdate` |
| 2.6 | mineur | `resend-otp` répondait 500 sur un numéro sans inscription (déréférencement de `null`). | `mobile` requis ; 422 `auth.otp_unknown_mobile` sans compte. | `AuthController`, `lang/*/auth.php` |
| 2.7 | mineur | `otp-verification` répondait `success: true` avec un **401** sur un code faux. | `responseWithError`. | `AuthController` |
| 2.8 | mineur | `push/register` et `push/forget` mettaient le `MessageBag` directement dans `data`, forme que `client.ts` ne lit pas comme erreurs par champ. | `['message' => $errors]`, comme les autres 422. | `PushNotificationController` |
| 2.10 | mineur | `payment-request/index` tombait en 500 si un compte de versement référencé avait été supprimé. | Champs du compte rendus `null`, la demande reste lisible. | `PaymentResource` |
| 2.11 | mineur | Les apps n'envoyaient pas `Accept-Language` : sur iOS, la langue de l'appareil partait à sa place (messages anglais sous des écrans français). | `Accept-Language: fr` dans les deux `client.ts` (+ tests). | `mobile*/src/api/client.ts` |
| — | mineur | `DeliveryManParcelController::deliveryIncomeExpense()` : méthode morte (sans route) qui livrait un colis sans contrôle de propriété. | Retirée (règle S69). | `DeliveryManParcelController` |
| — | mineur | `/subscribe` (public) : courriel non validé, dépôt appelé deux fois. | `email` validé, un seul appel. | `ParcelController` |

Toutes les clés de langue ajoutées existent en `fr` et en `en` (filets S112/S118).

## 4. D17 confirmée — issue d'une course par le livreur

> **D17 (confirmée par le porteur le 2026-10-14 : « Confirmer cette règle »)** — Un livreur ne déclare l'issue d'un colis (livré, livraison partielle, retour)
> que depuis **« Livreur assigné » (7)** ou **« Livraison reprogrammée » (8)**. Un colis au ramassage,
> à l'entrepôt, déjà livré, partiellement livré ou retourné est refusé (422) sans rien écrire. Le
> retour est **final pour le livreur** : la suite (retour à l'entrepôt, au marchand) appartient à
> l'agence. Une annulation de livraison par l'administration (`DELIVERED_CANCEL`) ramène le colis
> à 7 et rouvre l'issue.

Le code tient cette règle dans une **constante réversible** (`ParcelRepository::COURIER_OUTCOME_FROM`,
recopiée dans `COURIER_OUTCOME_FROM` des deux apps) : l'étendre, c'est une ligne de chaque côté et un
test. Elle n'ajoute ni ne retire aucun état ; elle dit depuis lesquels le livreur franchit. La
confirmation acte la règle déjà en vigueur ; elle ne vaut pas recette terrain.

## 5. Vérifications

| Contrôle | Avant corrections | Après corrections |
|---|---|---|
| `php artisan test` (suite complète, SQLite, `memory_limit=1G`) | **1 457 tests, 52 038 assertions, 0 échec** (970 s) | **1 475 tests, 52 133 assertions, 0 échec** (960 s) |
| `BackendMobileAlignmentTest` (nouveau) | — | **18 tests, 95 assertions**, verts |
| `mobile/` : `tsc --noEmit`, `expo lint`, `jest` | verts ; 242 tests (1 échec de délai au premier passage à froid, `ShopFormScreen.test.tsx`, non reproduit sur 2 passages) | verts ; **244 tests** |
| `mobile-livreur/` : `tsc --noEmit`, `expo lint`, `jest` | verts ; 242 tests (1 échec au premier passage à froid, non reproduit sur 3 passages) | verts ; **244 tests** |
| `git diff --check` | — | propre |

La suite complète après corrections a aussi été jouée par l'intégration continue sur la pull request
[#251](https://github.com/malcomx2022/beninlink/pull/251) (run `38429776098` : « Suite de tests »,
« Apps Expo » ×2, « Répétition de déploiement » et « Orchestration Maestro » verts) avant sa fusion
dans `main` (`ef06279`).

Les deux échecs « à froid » tiennent au premier rendu d'un écran après installation (17–25 s de
passage contre 7 s à chaud) et au délai Jest par défaut (5 s) ; ils ne se reproduisent pas et ne
touchent pas au code. Une marge (`testTimeout`) dans la configuration Jest des deux apps éviterait
qu'un runner CI lent les voie ; non changée ici, hors périmètre.

## 6. Constats non corrigés — à trancher ou lot suivant

| Réf. | Nature | Constat | Suite proposée |
|---|---|---|---|
| 2.2 | métier | `customer_phone` est dans `NormalizePhoneNumbers::CHAMPS` : un numéro **à 8 chiffres** d'un colis CEDEAO (Togo, Burkina…) saisi sans indicatif devient `22901…`. Sans effet si le marchand tape l'indicatif. | Décider : ne ranger en béninois que si `destination_country` est vide ou `BJ` (une ligne dans le middleware + test S133), ou exiger l'indicatif dans l'app pour un export. |
| 2.5 | contrat | `payment-accounts/index` et `payment-request/index` paginent **par leur dépôt** (10 lignes) sans bloc `page` ; l'app les lit comme des listes entières. `ApiPaginationContractTest` ne les voit pas : son `glob` s'arrête à `app/Repositories/*/*.php`, ces dépôts sont à deux niveaux (`MerchantPanel/PaymentAccount/`, `MerchantManage/Payment/`). | Élargir le `glob` du filet puis traiter **chaque** route qu'il révèle par `responseWithPage()` + overlay + `api.getPaged()` côté app (S78). Les dépôts à deux niveaux qui paginent et que l'API appelle : `MerchantManage/Payment`, `MerchantPanel/{Fraud, MerchantParcel, PaymentAccount, Shops, Support}` — donc aussi `parcel/filter`. Lot à part. |
| D | sémantique | Profil livreur : `canceled_delivered` (colis distincts ayant un revenu COD, donc partiels et annulations) est affiché « Retours » ; `completed_delivered` compte aussi les partiels. | Décider ce que le profil doit compter, puis renommer ou recalculer. |
| E | affichage | Le détail livreur est un modèle nu : `parcelEvents[].created_at` en ISO UTC, `pickup_date`/`delivery_date` au format base — S122 ne s'applique pas à l'API nue. | Formater dans l'app (`src/domain`) ou servir par une Resource. |
| F | données | `parcel/details`, `parcel/logs`, `deliveryman/parcel/details` embarquent les relations `users` complètes des évènements (courriel, mobile, salaire, OTP, jetons des collègues) à un compte authentifié de la société ; l'app ne les lit pas. | Même traitement que M3 (charge utile dédiée) ou `$hidden` sur `otp`, `otp_expires_at`, `device_token`, `web_token`. Changement de contrat : à documenter dans l'overlay. |
| — | performance | Listes non bornées : `parcel/index`, `statements/index`, `account-transaction/index`, `deliveryman/parcel/index`, `deliveryman/income-expense`, `deliveryman/dashboard` (tout en mémoire, N+1 `merchant.user`/`zone`/`delay` dans `ParcelResource`). | Pagination S78 et `with()` ; à mesurer sur le jeu pilote avant de trancher. |
| — | robustesse | Filtres `date` lus par `explode('To')` : une date simple → index indéfini → 500 (`WalletRepository::get`, `AccountTransactionController::filter`, `DashboardController::filter`). Les apps n'envoient pas `date`. | Valider la forme `AAAA-MM-JJ To AAAA-MM-JJ` ou accepter une date seule. |
| — | robustesse | `fedapay/initiate` sans plafond ni cadence : chaque appel ouvre une ligne `wallets` en attente et une transaction. | `throttle:` dédié et plafond par société ; l'approbation manuelle d'une telle ligne est désormais refusée (F1). |
| — | enveloppe | Le limiteur générique `throttle:api` (60/min) répond `Too Many Attempts.` en anglais ; `parcel/filter`, `status-wise/parcel/list`, `dashboard/available-parcels`, `parcel/all/status`, `balance-details` sortent nus ou en paginateur brut ; `PaymentAccountController::update` sans `payment_method` répond 200 vide. | Même traitement que `throttle:connexion` (S96) ; Resources dédiées au fil de l'eau. |
| — | périmètre | `otpVerification` connecte `User::where('mobile')->first()` sans société ; `register`/`resend-otp` scopent par `companywise()` qui, hors locataire, retombe sur la société 1 (bloc I de la cartographie). Sans conséquence tant que l'API ne sert qu'une société. | Décider la société d'une inscription API (sous-domaine, ou champ explicite) avant un second transporteur. |
| — | produit | `parcel/delete/{id}` existe (colis « En attente »), l'app marchand n'offre pas la suppression. | Choix produit. |

## 7. Limites

Revue par lecture et tests sur SQLite ; aucune exécution contre MySQL ni sur appareil. Les trois
lectures croisées ont été produites par des agents indépendants, puis chaque écart retenu a été relu et
rejoué par un test versionné ; les constats « plausibles » non rejoués sont listés au § 6, pas au § 3.
OpenAPI (`public/openapi/v10.json`) est inchangé : aucune route ni paramètre n'a bougé ; les nouveaux
422 suivent la forme générique déjà documentée. Rien n'est fusionné ni déployé par ce lot.

## 8. Builds de recette avec les corrections (2026-10-13)

Les deux PR fusionnées (`main` à `334fd3c`), le workflow **« Builds EAS de recette »** a été lancé
pour les deux apps : run [38433296094](https://github.com/malcomx2022/beninlink/actions/runs/38433296094).
Chaque job a d'abord rejoué typage, lint, tests et `expo-doctor` sur une copie propre de `main`, puis
compilé l'APK (profil `recette`, API `https://recette.beninlink.app/api/v10`, projets EAS distincts,
configuration tracée `361572a`). Rapports de version dans `docs/recette/revue-2026-10-13/`
(`preparation.json` commun aux deux apps).

| App | Build EAS | Terminé (UTC) | APK | SHA-256 | Rapport |
|---|---|---|---|---|---|
| Marchand | `24a31c53-618c-4de8-b97f-08d185cadd2c` | 17:27 | [Télécharger](https://expo.dev/artifacts/eas/hSMsM6mPFo9EdXH36dJLUkZHHZTzHqcOS2YPU7b7eQg.apk) (99 858 541 octets) | `bee2e3e5…2214374` | [marchand-build.json](recette/revue-2026-10-13/marchand-build.json) |
| Livreur | `b97b5fce-71c9-471b-b879-942c68ef4460` | 17:32 | [Télécharger](https://expo.dev/artifacts/eas/Om0vQAUe3e2V9pSdrYQt6vsEg-nCeLhXs37OvB-dhxs.apk) (109 058 985 octets) | `7e804ec6…119558` | [livreur-build.json](recette/revue-2026-10-13/livreur-build.json) |

Ces APK embarquent les corrections d'app de la revue (`Accept-Language: fr`, issue d'une course
limitée aux statuts 7 et 8, boutique nulle ignorée) et remplacent `4bd04f43` (marchand) et
`da6298ae` (livreur) comme versions courantes de recette. **Aucun parcours Maestro ni aucun cas
terrain n'a encore été rejoué sur eux** : la recette du lot 16 et la séance du lot 18 se font sur ces
versions, en identifiant séparément le source de l'APK (`334fd3c`) et celui du serveur de recette.

## 9. Suite de la revue finale (2026-10-14) — les trois P1 traités

La revue finale ([REVUE_FINALE_CLAUDE_2026_10_13.md](REVUE_FINALE_CLAUDE_2026_10_13.md), PR #254) a retenu trois
constats P1 sur les corrections de ce rapport. Chacun est traité **par extension**, avec son test dans
`BackendMobileAlignmentTest` (18 → 21 cas) :

| P1 | Correction | Test |
|---|---|---|
| La fiche livreur (`deliveryman/parcel/details/{id}`) renvoyait les `ParcelEvent` Eloquent bruts, relations `user` comprises : OTP, échéance et jetons du personnel pouvaient partir à l'app. | `ParcelRepository::deliveryManParcelEvents()` sert une charge utile **explicitement limitée** (statut, note, date, preuves, noms) ; `User::$hidden` masque en plus `otp`, `otp_expires_at`, `device_token`, `web_token` pour toute sérialisation. | `test_l_historique_d_une_course_ne_porte_aucune_ligne_users` |
| La garde `notConcludable()` lisait le statut **avant** `DB::transaction()` : deux requêtes simultanées pouvaient toutes deux passer le contrôle. | Les trois issues (`returntoQourier`, `parcelDelivered`, `parcelPartialDelivered`) relisent le colis **sous verrou** dans la transaction (`colisVerrouille()`, `lockForUpdate()`, `companywise()`, statuts interdits et statuts de départ `COURIER_OUTCOME_FROM` passés par les deux contrôleurs livreur). La garde du contrôleur reste : c'est elle qui parle à l'app (422) ; le verrou est le filet. | `test_la_transition_relit_le_statut_sous_verrou_dans_la_transaction` |
| Les deux contrôleurs de retrait (API, panneau marchand) comparaient `montant + en attente` au solde **avant** la transaction du dépôt, sans verrou commun. | `PaymentRequestRepository::reserverLeDisponible()` verrouille la ligne du marchand, recalcule le disponible (solde − demandes en attente, hors celle qu'on modifie) et refuse par `InsufficientMerchantBalance` ; chaque appelant répond dans sa langue (422 `merchantmanage.not_enough_balance`, message Toastr). | `test_le_retrait_reserve_le_disponible_sous_verrou` |

Vérification : suite complète Laravel **1478 tests / 52 164 assertions** réussis sur SQLite. Limite inchangée :
SQLite ignore `lockForUpdate()`, MySQL le tient ; la sérialisation est relue par le test (statut relu sous
verrou, disponible recalculé), pas reproduite sous deux connexions concurrentes. Les P2 (pagination des
dépôts imbriqués, numéro CEDEAO à huit chiffres) restent au § 6, à trancher par le porteur.

## 10. État vérifié après intégration S150 et clôture #256 (2026-10-14)

Les constats techniques 2.2 / 2.5 / D / E / F et ceux portant sur dates,
cadence FedaPay et OTP sont traités dans [CLOTURE_TECHNIQUE.md](CLOTURE_TECHNIQUE.md).
Les paragraphes précédents décrivent leurs versions historiques. Le volume des
listes, la suppression de colis dans l'app et la sélection explicite d'un second
transporteur restent des observations produit / performance à mesurer ou décider.

Main `bd3805d`, conservant Claude #255 et S150 / #257 : CI `38594876361` réussie,
1 543 tests Laravel / 54 492 assertions, 252 tests Jest marchand, 247 livreur,
Expo Doctor 21/21 pour chaque app, 8 essais concurrents / 140 assertions.
Déploiements VPS et recette réussis. D17 est désormais confirmée.
Les APK `24a31c53` / `b97b5fce` précèdent cette clôture ; les nouveaux builds et
Maestro restent à établir. Réception terrain toujours ouverte.

## 11. Livraison #259 et quota Expo (2026-10-14)

Après patches Expo et diagnostic fermé, PR #259 fusionnée c6b6611 ; CI38603217900
entièrement verte. Nouveau run EAS38604867641 : Jest 252 / 247 et Doctor 21/21,
puis **EAS_QUOTA** dans les deux apps. Aucun nouvel APK produit ni nouveau
Maestro exécuté. Le quota doit être disponible avant reprise ; preuve
[ci-livraison.json](recette/cloture-technique/ci-livraison.json) et
[eas-quota.json](recette/cloture-technique/eas-quota.json). D17 confirmée,
constats techniques de clôture traités ; réception terrain toujours ouverte.
