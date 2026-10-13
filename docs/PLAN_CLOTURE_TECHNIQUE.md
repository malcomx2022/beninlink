# Plan de clôture technique — 2026-10-13

Avant implémentation, base main ab703e7 après les PR Claude #251–253 et revue #254.
Option A, D1–D16 et règle réversible D17 conservées. Backend contrat d'abord.

1. Réduire les données utilisateur sérialisées par les routes de colis authentifiées,
   sans enlever les noms/téléphones utiles aux courses ; tester l'absence des champs internes.
2. Sérialiser les issues livreur et les demandes de retrait : vérification sous verrou,
   transaction commune, périmètre et refus métier inchangés. Vérifier séquentiel et
   concurrence réelle MySQL lorsque l'environnement le permet.
3. Compléter pagination S78 des comptes/retraits et des listes imbriquées concernées,
   puis consommateurs Expo ; plus de perte au-delà de dix lignes.
4. Préserver les numéros internationaux CEDEAO ; français, XOF et règles S133 conservés.
5. Traiter les autres défauts reproductibles du §6 Claude selon priorité, sans inventer
   de décision produit : dates, filtres, enveloppes, cadence ; documenter choix ouverts.
6. Tests ciblés puis suites obligatoires ; mémoire Claude et contrat OpenAPI actualisés.
   PR, fusion après contrôles, builds identifiés et Maestro sur ces nouveaux APK.

Les huit cas terrain, neuf avis humains et cinq PME restent ouverts tant que leurs
résultats ne sont pas observés. La livraison technique ne prononce pas la réception.
