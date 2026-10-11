# Lot 13 — formulaire boutique marchand (2026-10-11)

Base : `791115e80ee2e16d4174597d23e48f1d4badedff`, Claude S149 et lots 7–12
inclus. Les déploiements recette et VPS de cette base ont réussi (run 38144312618).

## Plan avant implémentation

1. Reproduire la lecture lente ou refusée, le changement de route et les
   doubles envois avec écran, vraie session, modules d'API et client (S146).
2. Garder les champs et écritures bloqués avant une lecture réussie ; afficher
   le chargement, le refus et une reprise par GET uniquement. Traiter aussi
   une route invalide, sans requête ni chargement permanent.
3. Remettre le formulaire à zéro lorsque la boutique change et ignorer la
   réponse tardive de la boutique quittée.
4. Préserver la confirmation de suppression dans l'écran ; suspendre la
   modification pendant cette confirmation et empêcher les envois concurrents.
5. Aligner l'exemple de téléphone sur S133, sans déplacer la normalisation
   serveur ; conserver la validation 422 par champ et la déconnexion 401.
6. Vérifier les deux suites mobiles, typages, lints et export Android marchand,
   mettre les fichiers Claude à jour, puis PR et fusion après CI.

Aucun endpoint ni contrat serveur modifié. Les droits de propriété des
boutiques et la normalisation du téléphone restent contrôlés par `web/`.
La création conserve son formulaire sans lecture de boutique existante.

## Constat

Après un GET refusé, `loading` passe à `false` et les valeurs restent vides :
le formulaire autorise une modification ou une suppression sans avoir chargé
la boutique. Il n'offre pas de nouvelle tentative. Une route non numérique
reste en chargement. Une autre boutique chargée réutilise les valeurs et la
confirmation de l'écran précédent jusqu'à sa réponse. Les boutons de
modification et suppression partagent aussi une confirmation ouverte.

## Validation et recette

La correction distingue lecture en cours et lecture confirmée. Une lecture
refusée laisse les champs, la modification et la suppression bloqués ;
« Réessayer » ne fait qu'un GET. Une route invalide affiche une indisponibilité
sans requête boutique. Chaque route monte un formulaire neuf ; une réponse
ancienne ne remplit plus celui-ci, et une modification terminée après avoir
quitté l'écran ne ferme pas la boutique ouverte ensuite.

Pendant la confirmation de suppression, seule la confirmation ou son
annulation est disponible. Un verrou immédiat empêche deux écritures avant
même que React ne désactive le bouton. Le téléphone illustré commence par
`01`, conformément à S133 ; le backend conserve sa normalisation.

Quinze cas avec vraie session et vrai client : attente de lecture, refus
réseau/503/404 et reprise GET, routes invalides, réponse tardive, changement
de boutique avec saisie/confirmation, confirmation puis annulation,
suppression refusée puis confirmée de nouveau, 422, 401, création, modification
terminée après navigation et deux activations simultanées du bouton.
Seuls `fetch`, stockage natif, navigation et push sont simulés.

Les cas d'envoi simultané et de navigation après une ancienne modification
ont aussi été rejoués sur l'écran original de cette base : tous deux échouent
(deux PUT et retour indésirable). Ils passent sur l'écran corrigé.

Validation locale : **228 tests marchand et 242 tests livreur réussis** ;
typages et lints des deux apps réussis ; export Android marchand Hermes réussi
avec clé factice, non distribuable. Aucun changement de configuration EAS ni
de dépendance. Les contrôles distants `expo-doctor` inaccessibles lors du lot 11
restent à reprendre sur la VM de build avant EAS.

Recette à exécuter sur un APK marchand depuis main incluant les lots 11 et 13 :
ouvrir une boutique avec réseau lent puis refusé, réessayer, changer de boutique
et confirmer/annuler une suppression sur des données fictives ; vérifier
l'enregistrement dans le back-office. L'APK `tf8WLCEg…` identifié au lot 12,
issu de `f38e35d`, ne contient pas ces corrections. Le compte Maestro reste à
configurer avec l'identifiant marchand réel. Aucun succès de connexion ni cas
terrain n'est déduit des tests simulés.
