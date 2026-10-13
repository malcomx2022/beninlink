# Lot 17 — contrôle comptable, métier et visuel

Plan établi le 2026-10-13 depuis main
`1963f2be9a62d87be9f8f522a960cdc3f63bcf45`, avant réalisation.
Dernière session Claude : S149 ; architecture Option A et D1–D16 conservées.
Le lot 16 reste ouvert pour l'inscription/SMS et les parcours sur téléphone.

## Plan de cette tranche

1. Relire les points de branchement : `SettlementStatement`, `SettlementPdf`,
   `SyscohadaJournal`, `InvoiceRepository`, les tests de facturation et la fiche
   `guides/comptabilite/plan-de-comptes.md`. D2 est livré côté code ; les
   préférences de l'expert-comptable restent un contrôle.
2. Rejouer les tests existants sur PHP 8.3 / SQLite en mémoire, sans serveur,
   données réelles, SMS ni courriel externe. Produire un exemple fictif avec les
   services officiels : deux livraisons et un retour, puis règlement du relevé.
   Comparer les montants du relevé, du PDF et du journal CSV.
3. Constituer un dossier traçable : source, versions, résultats, PDF/CSV fictifs,
   sommes de contrôle et grille à remplir pour l'expert-comptable, le
   transporteur (D16), les écrans (E5) et les PME (L6).
4. Corriger un écart effectivement reproduit, vérifier la correction et ouvrir
   une PR. Actualiser les fichiers Claude et le point du chantier avant fusion.
   Aucune reprise des anciennes factures ou sommes (D8/D9/D15).

## Contrôles humains à exécuter

Le suivi est `guides/recette-pilote/lot-17-suivi.csv`. Une ligne reste
`a_executer` jusqu'à une observation ou un avis identifié. Conserver les pièces
réelles dans l'espace de recette autorisé ; le dépôt ne contient que l'exemple
fictif et des références sans données personnelles ni secrets.

| ID | Responsable | Contrôle et critère de réussite |
|---|---|---|
| C1 | Expert-comptable / transporteur | Sur le même relevé réel, app, panneau marchand, back-office, PDF et journal concordent ; montants entiers FCFA, aucune variation après modification d'un colis. M7/A2 et R1 du lot 4. |
| C2 | Expert-comptable | Relire 4712 COD, 4191 avances, 4713 transit et VE/OD/BQ/CA dans la fiche existante ; confirmer le plan de travail ou consigner une préférence. D2/S73/S106. |
| C3 | Expert-comptable | Avis sur mentions légales, valeur probante, archivage et opposabilité du PDF officiel envoyé par courriel. Un PDF rendu ne constitue pas cet avis. |
| C4 | Transporteur | Relire chaque compte créé avant S117 : opérateur réel et banque réelle correspondent aux libellés D16. Ne pas déduire l'opérateur du seul code historique. |
| V1 | Porteur | Pages publiques : logo, textes français, boutons, contrastes, menus et mise en page sur bureau et téléphone. E5. |
| V2 | Transporteur | Back-office : tableau de bord, affectation, relevé/PDF, comptes ; dialogues, tableaux et textes sans coupure aux tailles retenues. E5/A2. |
| V3 | PME / porteur | Panneau marchand et app : création/devis, suivi, portefeuille, relevé/PDF ; ouverture du PDF sur l'Android identifié, clavier et défilement. E5/M7. |
| V4 | Livreur / porteur | App livreur : course, montant, preuve photo/signature, gains ; rendu et permissions sur l'Android identifié. |
| L6 | PME pilotes / livreur | Effectuer un retour avec puis sans signature facultative ; recueillir le besoin métier. S106 reste livré tant qu'aucune décision ne change cette règle. |

Pour C1, employer un relevé de recette réellement émis, son numéro et les
versions serveur/builds identifiées. L'exemple fictif sert à préparer le
rapprochement, il ne valide pas les données de recette ni les écrans Android.
La régularisation des retours antérieurs à S73 est sans objet selon S106 ;
ne pas la rouvrir comme un défaut. Un avis modifiant le plan change la
configuration et son test signé ensemble, après décision.

## Condition de clôture

C1–C4, V1–V4 et L6 renseignés avec date, version et référence de preuve ;
avis comptable consigné ; aucun défaut bloquant confirmé non traité.
Les lignes du lot 16 et les retours des cinq PME du lot 18 gardent leur suivi
propre. Le présent lot ne ferme ni la recette terrain ni le dossier DAT (E6).

## Résultats de la tranche technique

Contrôles locaux sur le source applicatif 1963f2b : **89/89 tests, 450
assertions**, PHP 8.3 / SQLite en mémoire, réseau désactivé. PDF officiel et
journal CSV générés depuis la fixture existante, avec parties fictives.

Montants concordants : COD 80 000, frais HT 1 760, TVA 317, TTC 2 077,
net 77 923 FCFA. Sept écritures VE/OD/BQ, débit et crédit 82 077 ; chaque
pièce/journal équilibré. Ventes et compensation au 13/10, banque au 14/10.
Source, suites, résultats et checksums : `recette/lot-17/controles.json`.
Pièces et reproduction : `recette/lot-17/README.md`.

La première exécution locale a refusé le téléversement du test de livraison
sur le montage en lecture seule ; le répertoire d'uploads a été remplacé par
un espace éphémère puis les 89 tests ont réussi. Aucun écart comptable
reproduit dans ce périmètre ; aucun service, API, montant ou plan de comptes
modifié. Le PDF fictif d'une page a été inspecté, sans valider les écrans des
trois applications. C1–C4, V1–V4 et L6 restent `a_executer`.
