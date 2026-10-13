# Dossier technique de revue comptable — lot 17

Source applicative : `1963f2be9a62d87be9f8f522a960cdc3f63bcf45` (main du
2026-10-13). Dernière session Claude S149. Ce dossier prépare les contrôles
humains décrits dans `../../LOT_17_CONTROLE_METIER_VISUEL.md`.

## Pièces

| Pièce | Utilisation |
|---|---|
| `controles.json` | Source, runtime, suites ciblées, résultats et checksums. |
| `comptabilite.junit.xml` | Résultat local des 89 tests existants ; sans données de recette. |
| `exemple.json` | Montants des deux livraisons et du retour de la fixture comptable. |
| `releve-fictif.pdf` | Rendu A4 par le PDF officiel, à présenter comme exemple fictif. |
| `journal-fictif.csv` | Export officiel UTF-8 BOM / point-virgule, sept lignes VE/OD/BQ. |
| `generer-exemple.php` | Reproduction documentaire avec la fixture existante, dépendances de dev nécessaires. |

Tous les noms, identifiants légaux et adresses de l'exemple sont fictifs. Les
domaines sont `example.test`, les téléphones sont vides ; aucun compte du serveur
de recette n'a été lu ou modifié. Aucun courriel ni SMS externe n'est envoyé.
La base SQLite est créée en mémoire puis détruite.

## Rapprochement

COD **80 000**, frais HT **1 760**, TVA **317**, TTC **2 077**, net **77 923 FCFA**.
Les montants sont identiques dans `exemple.json`, le texte extrait du PDF et
les imputations du CSV. Débit = crédit = **82 077** sur l'ensemble des sept
lignes ; chaque pièce/journal est équilibré. Ce total journal additionne
ventes, compensation et reversement : il ne représente pas un second COD.

Le relevé fictif est émis le **13/10/2026** ; le virement est daté du
**14/10/2026**. VE et OD restent au 13, BQ au 14 (D2). L'auxiliaire DEMO017
suffixe les comptes de tiers, pas les produits, la TVA ni la banque.
Le PDF présente le relevé comme payé ; cette modification est limitée à la
fixture en mémoire, sans exécuter de paiement réel.

Le retour porte le libellé comptable « Retour au coursier » : le repository
classe les frais de retour sous ce statut dans `invoice_parcels`, même si le
colis a ensuite été reçu par le marchand. Il s'agit de la ligne figée du
relevé, pas de la dernière étape logistique du colis.

Le rendu de cette page fictive a été inspecté : titres, colonnes et totaux sont
lisibles. Cette inspection ne valide ni les relevés longs, ni les écrans web,
ni l'ouverture du PDF sur Android, ni son opposabilité juridique.

## Reproduction dans un environnement jetable

Employer PHP 8.3 avec GD (JPEG/FreeType), les dépendances de développement du
lock Composer et un dossier de sortie vide. Le dépôt est monté en lecture
seule, sauf les caches et téléversements remplacés par des répertoires
éphémères. Monter un `.env` vide sur `web/.env` ; réseau désactivé. Déclarer :

```text
APP_ENV=testing
APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=
APP_LOCALE=fr
DB_CONNECTION=sqlite
DB_DATABASE=:memory:
CACHE_DRIVER=array
QUEUE_CONNECTION=sync
MAIL_MAILER=array
SESSION_DRIVER=array
```

La clé ci-dessus est un paramètre public du test jetable, à ne pas utiliser
sur une installation. Le générateur refuse tout environnement autre que
testing/SQLite en mémoire et toute configuration Laravel en cache. La
configuration effective est contrôlée avant providers et migration ; toute
DATABASE_URL est refusée.

Depuis `web/`, créer les dossiers éphémères `storage/framework/cache/data`,
`storage/framework/sessions`, `storage/framework/views`, `storage/logs`,
`storage/app`, `bootstrap/cache`, `public/uploads/parcel/image` et
`public/uploads/parcel/signature`, puis :

```bash
php ../docs/recette/lot-17/generer-exemple.php /sortie
php artisan test --filter='SettlementStatementTest|PlanDeComptesSigneTest|StatementEmailTest|InvoiceSettlementAccountingTest|MerchantInvoiceScopeTest|InvoiceScopeTest|VatRoundingTest|ReturnVatTest|MerchantVatStatusTest|MerchantStatementBackfillTest|RecettePiloteRepetitionTest' --log-junit=/sortie/comptabilite.junit.xml
pdftotext -layout /sortie/releve-fictif.pdf /sortie/releve-fictif.txt
```

Le générateur réutilise par réflexion le décor privé de
`SettlementStatementTest::genererReleve`, sans recopier les calculs ni changer
les services. Si ce décor change, revoir le générateur documentaire. Les
métadonnées internes du PDF peuvent modifier son hash à une nouvelle génération.

Premier contrôle local : 88/89, le cas de livraison avec photo/signature
refusait le téléversement sur le montage en lecture seule. Après remplacement
de `public/uploads` par un répertoire éphémère accessible en écriture :
**89/89, 450 assertions**. Aucun correctif applicatif n'a été nécessaire.

Le plan de travail comptable reste celui de S73/S106 ; l'avis de
l'expert-comptable, D16, E5 et L6 restent `a_executer` dans le suivi.
