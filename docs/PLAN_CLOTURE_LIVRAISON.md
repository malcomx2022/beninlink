# Clôture de livraison — plan avant modification

Base : main `bd3805d`, PR #256 fusionnée, dernière session Claude S150 / lot 19.
CI main `38594876361` verte : 1 543 tests Laravel, 252 / 247 tests Jest,
Expo Doctor 21/21 par app, 8 essais concurrents / 140 assertions et déploiements
recette / VPS réussis.

1. Consigner la confirmation explicite du porteur sur D17 : issues depuis 7/8,
   agence après retour, annulation administrative pouvant rouvrir la course.
2. Diagnostiquer l'échec EAS par codes fermés sans exposer de journal privé,
   clé, mot de passe ou JSON brut ; vérifier la non-divulgation avant publication.
3. Corriger la cause observée dans le périmètre autorisé ; PR / fusion puis
   reprise des builds depuis main, rapports source / config / checksums.
4. Rejouer Maestro sans écriture ni capture publique sur les deux nouveaux APK,
   puis consigner preuves et versions. Les cas terrain et avis humains restent ouverts.

## Adaptation après contrôle — 2026-10-14

La CI de #259 (`38601714136`) constate une nouvelle publication de patches
Expo : @expo/metro-runtime 57.0.17, Expo 57.0.29, constants 57.0.22, linking 57.0.13,
notifications 57.0.23 et router 57.0.27. Aligner ces six dépendances et les deux
lockfiles avant fusion ; conserver SDK 57, React et React Native, puis rejouer
les contrôles des deux apps. Aucun `expo.install.exclude` ni contrôle désactivé.
La preuve main38594876361 décrit bien le passage vert antérieur à cette publication.

## Resynchronisation minimale des guides S150

La revue trouve une phrase du profil livreur décrivant encore les anciens
compteurs et deux références APK pré-clôture présentées sans contexte historique.
Corriger cette phrase et les références dans les sources de régénération et les
deux DOCX mobiles, préserver styles / illustrations et le guide back-office ;
valider ZIP / XML et réouverture. Les captures restent des maquettes déclarées,
aucune capture terrain ni réception ajoutée.
