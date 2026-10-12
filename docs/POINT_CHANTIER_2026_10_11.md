# Point du chantier — 2026-10-11

État établi depuis main `a2d9e8483ba9069937f74b18760970346f9df7b7`, les
fichiers Claude (dernière session S149), les décisions D1–D16 et les preuves
des lots. Ce point complète les bilans historiques sans les transformer en
preuves de recette. Aucune nouvelle session S150 n'est attribuée à Claude.

Actualisation au lancement du lot 15 : main `d0c807a5192230adf02ebfdbbba4f49a6c97f9e2`
(PR #234), sans nouvelle session Claude. Le lot 14 est fusionné et ses
déploiements SSH recette/VPS ont réussi (run 38148385659).

Actualisation du 2026-10-12 : main `450baad`, toujours dernière session
Claude S149. Les deux diagnostics de connexion sont terminés et archivés ;
les tests manuels des nouveaux APK n'ont pas encore été effectués par le porteur.
Après PR #239 (main `4f2801f`), contrôle des deux paires de test préparé via le
guard Laravel de recette en lecture seule ; résultat distant encore à consigner.
Après PR #240 (main `7ad6c19`) et accord explicite du porteur : contrôle
38224560693 terminé, INVALID_CREDENTIALS pour les deux paires MAESTRO.
Rôle/statut non consultés ; vérifier les paires et secrets avant reprise.

## Lots réalisés et validation encore ouverte

| Lots | État du code / des livrables | Ce qui reste à valider |
|---|---|---|
| 0–2 | Cartographie et revue d'alignement des trois applications réalisées. | Les constats F01–F08 sont corrigés au lot 3, pas un arriéré à rouvrir. |
| 3 | F01–F08 corrigés : relevés figés, arrondis/partiel/retrait, devis courant, recharge persistée, couleurs douanières et gains livreur. PR #214 fusionnée. | R1–R8 du lot 4, dont paiement sandbox et concordance des relevés. |
| 4 | Préparation et corrections d'inscription/OTP livrées. | **Recette intégrée ouverte** : huit cas sans preuve terrain de réussite. |
| 5–6 | Inscription, aide à la saisie/insets et renvoi SMS corrigés (PR #220/#221). | Réception/validation SMS et nouvelle tentative sur Android. |
| 7–10 | Session/réseau, preuves photo/signature, profil enregistré et validation corrigés (PR #226–#229). | Parcours réels dans les deux apps. |
| 11 | Comptes de retrait : lecture confirmée, erreurs et reprise GET (PR #230). | APK marchand récent et test de retrait avec compte propriétaire. |
| 12 | Orchestration Maestro S149, prérequis et collecte corrigés (PR #231) ; identification APK consignée (PR #232). | Authentification des parcours non validée : compte mal identifié lors du dernier passage. |
| 13 | Formulaire boutique : lecture confirmée, routes, confirmation exclusive et écritures protégées (PR #233). | Nouveau build et recette boutique. |
| 14 | Liste des boutiques corrigée ; PR #234 fusionnée, 240/242 tests mobiles et 1 457 tests Laravel réussis, déploiements SSH réussis. | Rebuild et recette boutique ouverts. Voir `LOT_14_LISTE_BOUTIQUES.md`. |
| 15 | PR #235/#237/#240 fusionnées ; doctor 21/21/app et CI ; deux builds FINISHED sur c1b34ff (38168030936), rapports/checksums archivés. Contrôle Laravel en lecture seule 38224560693 : INVALID_CREDENTIALS pour les deux paires. | **Ouvert** : vérifier paires et secrets MAESTRO, puis rejouer contrôle et parcours authentifiés. Maestro actuel 1/6 marchand, 1/4 livreur ; rôle/statut inconnus, installation/terrain à attester. Voir `LOT_15_BUILDS_RECETTE.md`. |

## Séquence restante proposée

Les lots 15–18 ci-dessous sont des étapes de clôture proposées, pas des
anomalies déjà reproduites ni quatre promesses de PR de code. Un défaut
terrain confirmé donne lieu à une correction ciblée avant de clore l'étape.

| Lot proposé | Livrable attendu | Condition de clôture / dépendance |
|---|---|---|
| 15 — Versions et recette automatisée Android | Deux APK depuis le main corrigé ; SHA exact, pages EAS, config/diff de lock et installation identifiés. Maestro sur les deux apps, résultats consultables sans données personnelles. | Accès EAS sur la VM de build, `expo-doctor` avant build ; secrets Maestro configurés avec `users.unique_id`, jamais une adresse e-mail. Rejouer les contrôles distants inaccessibles lors du lot 11. |
| 16 — Recette intégrée des trois applications | R1–R8 du lot 4 puis parcours M/L/A/S du guide pilote : devis/création, SMS, suivi, photo/signature, partiel/retour, paiements, retraits, factures, notifications/GPS et droits croisés. | Deux Android réellement disponibles, recette séparée de la production, FedaPay sandbox/USSD, SMS et push configurés. Résultats observés, versions et anomalies consignés. Les tests serveur ne valident pas les écrans. |
| 17 — Contrôle métier et visuel | Relevés/PDF/journaux concordants ; contrôle du plan de comptes et opposabilité PDF par l'expert-comptable ; comptes du transporteur relus (D16) ; écran web/mobile contrôlé humainement (E5) ; retour PME sur signature facultative (L6). | Aucun écart bloquant non traité. Lecture des constats de reprise seulement ; aucune réécriture automatique des anciennes factures ou sommes (D8/D9/D15). |
| 18 — Clôture pilote et dossier de livraison | Recette avec les cinq PME et un colis réel de bout en bout, critères de sortie du guide remplis ; APK identifiés, preuves, anomalies résolues et document maître DAT resynchronisé (E6). | Décision de clôture fondée sur preuves ; cohérence du dossier avec Claude, exploitation et versions livrées. |

## Ce qui bloque actuellement la validation

- Au lot 15 : aucun accès Expo/EXPO_TOKEN configuré dans cette session,
  domaines Expo hors politique réseau, aucun adb/Maestro. Le listing des
  noms des secrets GitHub est refusé à l'intégration (HTTP 403), ce qui ne
  prouve pas leur absence. La voie Actions est désormais configurée : les
  builds et parcours Android peuvent tourner sur runners GitHub ; cette
  session locale ne fournit toujours aucun Android ni accès Expo direct.
- La tentative GitHub après fusion a désormais vérifié le contexte réel :
  run 38155757639 sur `ddaa6ee1`, EXPO_TOKEN non fourni au précontrôle, builds
  sautés. Après configuration annoncée par le porteur, run 38166856556 sur
  `30324e8` : précontrôle réussi, typage/lint/240 et 242 tests réussis ; doctor
  20/21 arrête avant EAS sur cinq versions de paquets SDK 57. Alignement ciblé
  fusionné en PR #237 après CI réussie et doctor 21/21 par app. Relance
  38168030936 sur `c1b34ff` : deux builds FINISHED et collectes réussis.
  Rapports minimaux dans `docs/recette/lot-15/`. Maestro terminé sur les deux
  APK : 1/6 marchand et 1/4 livreur, seuls les refus de connexion passent.
  Aucun parcours authentifié réussi ; classification du message login-erreur
  CREDENTIALS_REJECTED dans les deux : le serveur refuse l'identification,
  sans distinguer identifiant, mot de passe, rôle ou statut. Preuves dans
  `docs/recette/lot-15/maestro-resultats.json`, sans hiérarchie ni champs saisis.
  Contrôle Laravel 38224560693 : les deux paires déclarées sont également
  INVALID_CREDENTIALS sans saisie Maestro. Vérification des paires et secrets
  demandée ; résultats dans `docs/recette/lot-15/comptes-resultats.json`.

- Nouveaux APK identifiés depuis `c1b34ff` : marchand
  `9f802477-cbf9-444e-97f6-462b17856104`, livreur
  `b0584860-fc26-430b-ab6d-0329339633d6`, tous deux FINISHED au run
  38168030936. Configurations/projets/SHA et checksums vérifiés et archivés ;
  ils incluent les derniers correctifs. Les anciens `f38e35d`/`54b1955f`
  restent des références historiques, pas les APK à rejouer. L'installation
  sur les téléphones du porteur n'est toujours pas attestée pour ces versions.
- Ancien Maestro marchand (run 38134732366) : un parcours sur six réussi,
  cinq arrêtés avant le tableau de bord. Les captures montrent une adresse
  e-mail à la place de l'identifiant marchand. La correction du secret GitHub
  est désormais confirmée pour les deux comptes : users.unique_id. Leur
  authentification reste non validée : les reprises récentes sont refusées. Ce résultat ne prouve pas une panne avec
  le bon identifiant. L'artefact contenant une donnée personnelle a été retiré.
  Les captures sont désormais désactivées par défaut ; si activées, elles
  exigent des comptes et données visibles fictifs.
- Les huit lignes du suivi `lot-4-suivi.csv` ne portent pas de validation
  terrain acquise. La disponibilité des appareils pour les exécuter reste
  à confirmer au moment de la recette.

## Décisions Claude à préserver

L'architecture reste Option A : Laravel contrat, deux apps React Native/Expo,
FedaPay côté serveur seulement, français et FCFA entiers. S133/S134/S144 et
S146–S149 restent acquis ; tests d'écran avec API/client/session réels.

R1/R2 du registre de cartographie sont **clos côté code** (barème ajustable et
plan de travail SYSCOHADA), R8 signature de retour facultative est livré.
Ces codes R1/R2/R8 ne sont pas les cas R1/R2/R8 de la recette lot 4.
D16 utilise déjà les défauts réversibles MTN/Moov/Autre Mobile Money ; vérifier
les anciens comptes, sans imposer une décision nouvelle. D15 écarte migration
DECIMAL, refonte globale Bootstrap et montée We Courier. PHP 8.4 reste une
attente de dépendances, pas un prérequis du pilote. Aucun constat de sécurité
historique fermé n'est présenté comme encore ouvert.

Le serveur de recette et la production sont déjà en service selon Claude
S109/S110 ; le run **38146815497** de la base PR #233 a réussi, avec étapes
SSH recette et VPS effectivement exécutées et réussies le 2026-10-11.
Un déploiement web ne distribue aucun APK. Worker, planificateur et sauvegarde ont été déclarés opérationnels,
pas à réimplémenter. D11 demande toujours les identifiants push propres aux
builds distribués ; leur fonctionnement sur ces appareils reste à éprouver.

Il reste **quatre étapes de clôture proposées après le lot 14**, sous réserve
des défauts que la recette révélera. Ce point ne prétend pas que tout le
projet est validé parce que les suites automatisées passent.
