# Lot 19 — Le back-office parle français par défaut (2026-10-14)

Session Claude **S150**. Demande du porteur : « que le front de la partie web backend soit revu
complètement pour que tout soit en français par défaut ». Les lots S112 à S123 avaient traduit les
catalogues, les vues, les messages du code, les scripts du back-office, les montants et les dates.
Ce lot lit ce que ces filets ne lisaient pas, le corrige par extension, et pose quatre filets de plus.
Aucune décision D1–D17 touchée ; aucun endpoint ni contrat d'app modifié.

## 1. Relevé (ce qu'un utilisateur lisait encore en anglais)

| Surface | Constat du 2026-10-14 |
|---|---|
| Refus de validation | 163 champs validés par `app/`, 27 libellés : « Le champ **cash_collection** est obligatoire. » Quatre « libellés » étaient des phrases (« L'utilisateur est déjà assigné. »), affichées comme messages par deux écrans. |
| Exports Excel / CSV | `MerchantParcelExport` : douze en-têtes anglais, « Cash Collection (TK) ». `InvoiceExport` : en-têtes, « Amount/$ », « Merchant Name: », « Accounting Signature: », violet de l'éditeur. |
| Semences | 33 libellés anglais dans six semences : chapitres comptables (« Payment received from Merchant »), catégories (« Gaming Kybord »), emballages (« Bubble Poly »), départements, fonctions (« Chief Executive Officer (CEO) »), rôles (« Super Admin »). Ils remplissent les listes déroulantes du back-office. |
| Modèles d'import | Les deux `import-parcel.xlsx` portaient un exemple de Dhaka (adresse en bengali, « Nurul Islam ») et des invites anglaises. |
| Bibliothèques | moment, Select2, datepicker et Summernote en anglais d'usine (mois, « No results found », « Bold ») ; onze cartes Google chargées sans langue. |
| Attributs | 34 `aria-label="Close"`, 17 info-bulles (« Add », « Print », « Parcel Map »), 5 titres de fenêtre modale (« Recharge your Wallet », « Salary Reports »), 2 `aria-label="Basic example"`. |
| Langue des pages | 7 pages servies déclarées `<html lang="en">` (bulletin de paie, impressions, carte du livreur, courriel de contact, page d'erreur minimale). |
| Scripts de vue | `confirm("Are you sure to delete this record?")`, sélecteur de période de la fiche agence (« Last 7 Days »), marqueur « Delivery », titre d'agenda « News & Offer ». |
| Catalogue anglais | `levels.franch => 'Franch'`. |

## 2. Corrections

1. **Validation** — `lang/fr/validation.php` et `lang/en/` : 170 libellés d'attributs (tout champ validé par
   `app/`, jokers compris : `countries.*.code`, `rows.*.weight`). Les trois phrases du socle deviennent des
   messages nommés (`validation.user_already_assigned`, `user_already_exists`, `delivery_category_taken`),
   lus par `HubInChargeRequest`, `HubInChargeController` et `MerchantDeliveryChargeRequest`.
2. **Exports** — en-têtes et libellés par `__()` (`parcel.*`, `levels.cod_charge`, `parcel.total_charge`,
   `invoice.export_*`), FCFA à la place de « (TK) » et « /$ », date par `dateFormat()`, vert de la charte à la
   place du violet. `ParcelSampleExport` (non routé, S69 : code mort rendu juste) suit.
3. **Semences** — les six semences écrivent le français ; `RoleSeeder` garde les **slugs** du socle
   (`super-admin`, `admin`, `user`), que le code compare. Migration
   `2026_10_14_120000_translate_seeded_labels_to_french` : une base amorcée avant ce lot est rattrapée au
   déploiement (`deploy.sh` migre) — **seules les valeurs d'usine, mot pour mot**, sont renommées ; un libellé
   renommé par le transporteur lui appartient ; la migration se rejoue sans dégât et se défait.
4. **Modèles d'import** — exemple béninois (Cadjèhoun, Fidjrossè, numéros à dix chiffres gardés en texte),
   invites en français ; colonnes, validations et mille lignes de `zone_code` inchangées.
5. **Bibliothèques** — `public/backend/libs/js/i18n/` : `moment-fr.js` (moment 2.30.1, MIT),
   `summernote-fr-FR.js` (summernote 0.8.18, gardé par `if (jQuery.summernote)`), et `langue.js`, qui lit
   `trad` (`lang/*/js.php`, S119) et pose les défauts de Select2, du datepicker (jours, mois, semaine du
   lundi — jamais le **format**, lu côté serveur) et de Summernote, puis `moment.locale()`. Le pied de page
   l'appelle avant `@stack('scripts')` et le **rejoue après** : des vues rechargent Select2 ou chargent
   Summernote dans leurs scripts empilés. Google Maps : `&language={{ app()->getLocale() }}&region=BJ`.
6. **Attributs et pages** — `aria-label="{{ __('Close') }}"`, info-bulles et titres de modale par `__()`,
   `<html lang="{{ … app()->getLocale() }}">` sur les sept pages, scripts de vue par `trad.*` ou
   `@json(__())` ; `levels.download` ajouté ; `levels.franch` corrigé.
7. **Libellés hérités** — « Tromperies » devient « Fraudes », « Paiement de Centre » « Paiement d'agence »,
   « Ordinaire » « Régulier », « Têtes de compte » « Rubriques de compte » (menu et liste alignés) ; trois pages
   titrées par la mauvaise clé (revenus titrés « Responsable », désignations « Département », envoi de SMS
   « Paramètres SMS ») reprennent leur titre.

## 3. Filets (tests)

| Filet | Ce qu'il mesure |
|---|---|
| `BackOfficeAttributesSpeakFrenchTest` | Aucun `title` / `data-title` / `aria-label` / `placeholder` / `alt` écrit en dur dans une vue servie (hors `breadcrumb`, `TG`) ; aucune page servie en `lang="en"` ; aucun littéral affiché dans un script de vue ; chaque carte Google chargée dans la langue de la page ; le pied de page fait parler les bibliothèques, avant et après les scripts empilés ; `langue.js` ne lit que des clés de `trad` existantes. |
| `ValidationAttributesSpeakFrenchTest` | Tout champ validé par `app/` a son libellé en `fr` **et** `en` ; un libellé ne fait pas de phrase ; « Le champ Montant à encaisser est obligatoire. » |
| `FreshSessionSpeaksFrenchTest` | Une session neuve lit la connexion en français, même avec un navigateur anglais ; une locale non servie en session retombe sur le français et est oubliée ; `en` choisi par l'utilisateur est respecté. |
| `SeededLabelsSpeakFrenchTest` | Les semences n'écrivent aucun libellé d'usine anglais ; les slugs des rôles sont ceux du code ; la migration rattrape une base anglaise, épargne un libellé renommé, se rejoue à l'identique et se défait. |

Les filets antérieurs (S112–S123) restent verts : `FrenchCatalogueTest`, `BackOfficeSpeaksFrenchTest`,
`FlashMessagesSpeakFrenchTest`, `BackOfficeScriptsSpeakFrenchTest`, `SeedsSpeakBeninTest`…

## 4. Ce qui reste hors de ce lot

- `database/database.sql` (dump de l'installateur, fermé depuis S88) garde ses libellés anglais : il n'est
  plus joué sur une base installée, et la migration rattrape une base qui en viendrait.
- Le format de la période de la fiche agence (`MM/DD/YYYY To MM/DD/YYYY`) est lu côté serveur : il n'est pas
  traduit (règle S119 du sélecteur du tableau de bord).
- Les vues exemptées avec motif (installateur, SSLCommerz, module « payout », modules retirés) gardent leur
  anglais : aucune route ne les sert.
- `moment` reste chargé depuis le CDN (`momentjs/latest`) comme avant ; seule sa locale est vendue.

## 5. Vérification

Filets ci-dessus et suite complète Laravel rejouée sur SQLite : **1496 tests, 52 285 assertions** réussis
(1478 avant le lot : 18 tests ajoutés, dont les quatre filets). Captures du back-office rejouées après
migration de la base locale de recette (menus et listes en français) pour les guides utilisateur
(`docs/guides/utilisateur/`, trois .docx : app livreur, app marchand, back-office par profil).
