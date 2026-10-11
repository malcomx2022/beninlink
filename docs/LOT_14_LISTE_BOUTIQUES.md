# Lot 14 — liste des boutiques marchand (2026-10-11)

Base : `a2d9e8483ba9069937f74b18760970346f9df7b7` (PR #233), Claude S149
et lots 3–13 inclus. Ce lot prolonge le formulaire boutique du lot 13.

## Plan avant implémentation

1. Distinguer une liste inconnue d'une liste confirmée vide : chargement
   visible, erreur sans faux message vide et reprise explicite par GET.
2. Recharger au retour du formulaire comme aujourd'hui, conserver les données
   déjà confirmées pendant l'actualisation, puis les remplacer après réussite.
3. Ignorer toute lecture terminée après perte de focus ou dépassée par une
   lecture plus récente ; son erreur ne doit pas remplacer un succès récent.
4. Prouver ces comportements depuis l'écran avec SessionProvider, modules
   d'API et client réels (S146), pagination S78 et déconnexion 401 conservées.
5. Vérifier suites, typages et lints des deux apps et export Android marchand ;
   mettre les fichiers Claude à jour, ouvrir une PR et fusionner après CI.

La création reste accessible pendant la lecture. Aucun endpoint, règle métier,
paramètre EAS, dépendance ni code Flutter modifié. Le backend garde les droits
sur les boutiques et la normalisation du téléphone S133.

## Constat avant correction

`shops.tsx` part de `[]` et rend immédiatement « Aucune boutique enregistrée. ».
Ce message reste visible même après un refus de lecture. Le retour à l'écran
déclenche bien un GET, mais aucune garde n'empêche la réponse d'une lecture
précédente de remplacer les données obtenues au retour. Une erreur propose
seulement le geste de rafraîchissement, sans bouton de reprise.

## Validation

Douze cas d'intégration avec la vraie session, API et client : lecture lente,
succès vide, refus réseau/503 et reprise GET, liste conservée pendant
actualisation puis remplacée même par un succès vide, refus après succès,
ancienne réponse/erreur au retour du formulaire, actualisation dépassée,
deux pages S78, seconde page refusée sans liste partielle trompeuse et 401.
Seuls fetch, navigation, stockage natif et push sont simulés.

Cette suite a été rejouée sur l'écran original de la base : **8 échecs, 4
réussites**. Les douze passent après correction. Les lectures invalidées ne
modifient plus l'état affiché ; aucune annulation réseau nouvelle n'est ajoutée
au contrat API. La liste confirmée reste consultable pendant une panne et la
reprise ne fait que des GET.

Validation locale : **240 tests marchand, 242 tests livreur**, typages réussis
et export Android marchand Hermes réussi avec clé factice non distribuable.
Les lints des deux apps sont réussis sans avertissement. Aucune validation terrain
déduite de ces tests. Les contrôles distants expo-doctor restent à rejouer sur
la VM de build avant EAS.

Recette : APK marchand incluant les lots 11, 13 et 14 ; lecture lente/refusée,
reprise, création/modification/suppression puis retour à la liste, comparaison
avec le back-office. Le rebuild et la recette restent à exécuter.
