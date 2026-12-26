# Point du chantier — actualisation du 2026-10-14

État établi depuis main `a2d9e8483ba9069937f74b18760970346f9df7b7`, les
fichiers Claude (dernière session S149), les décisions D1–D16 et les preuves
des lots. Ce point complète les bilans historiques sans les transformer en
preuves de recette. Cette introduction décrit l’état historique ; l’actualisation
finale ci-dessous tient compte de Claude S150 / #257 et de la clôture #256.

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
Reprise après actualisation confirmée : contrôle 38224560693 tentative 2,
deux READY ; passages Maestro anciens 6/6 marchand (source 791115e) et 4/4
livreur (source f38e35d). Reprises sur les deux APK c1b34ff terminées :
marchand 38231137847, 6/6 ; livreur 38231141645 tentative 2, 4/4. Tentative
1 livreur 0/4 avant formulaire, cause non établie, à surveiller sur téléphone.
Preuves actuelles distinctes des anciens refus ; plan du lot 16 prêt.

## Lots réalisés et validation encore ouverte

Actualisation lot 17 depuis main 1963f2b (2026-10-13), dernière session Claude
S149 : 89 tests comptables/pilote et 450 assertions réussis localement, exemple
PDF/CSV fictif concordant. Aucun service/API ni décision modifié. Plan et
preuves dans `LOT_17_CONTROLE_METIER_VISUEL.md` et `recette/lot-17/` ; les neuf
contrôles humains restent à exécuter dans `guides/recette-pilote/lot-17-suivi.csv`.

| Lots | État du code / des livrables | Ce qui reste à valider |
|---|---|---|
| 0–2 | Cartographie et revue d'alignement des trois applications réalisées. | Les constats F01–F08 sont corrigés au lot 3, pas un arriéré à rouvrir. |
| 3 | F01–F08 corrigés : relevés figés, arrondis/partiel/retrait, devis courant, recharge persistée, couleurs douanières et gains livreur. PR #214 fusionnée. | R1–R8 du lot 4, dont paiement sandbox et concordance des relevés. |
| 4 | Préparation et corrections d'inscription/OTP livrées. | **Recette intégrée ouverte** : huit cas sans preuve terrain de réussite. |
| 5–6 | Inscription, aide à la saisie/insets et renvoi SMS corrigés (PR #220/#221). | Réception/validation SMS et nouvelle tentative sur Android. |
| 7–10 | Session/réseau, preuves photo/signature, profil enregistré et validation corrigés (PR #226–#229). | Parcours réels dans les deux apps. |
| 11 | Comptes de retrait : lecture confirmée, erreurs et reprise GET (PR #230). | APK marchand récent et test de retrait avec compte propriétaire. |
| 12 | Orchestration Maestro S149, prérequis et collecte corrigés (PR #231) ; identification APK consignée (PR #232). | Reprises désormais vertes au lot 15 ; parcours métier terrain restent à observer. |
| 13 | Formulaire boutique : lecture confirmée, routes, confirmation exclusive et écritures protégées (PR #233), inclus dans le build c1b34ff. | Recette boutique sur téléphone à consigner. |
| 14 | Liste des boutiques corrigée ; PR #234 fusionnée, tests et déploiements SSH réussis, build c1b34ff disponible. | Recette boutique sur téléphone ouverte. Voir `LOT_14_LISTE_BOUTIQUES.md`. |
| 15 | PR #235/#237/#240 fusionnées ; deux builds c1b34ff vérifiés, comptes READY. Maestro récent 6/6 marchand et 4/4 livreur (tentative 2), preuves archivées. | **Partie automatisée validée** ; installation à attester, démarrage livreur à surveiller (tentative 1 bloquée, cause inconnue). Terrain au lot 16. |
| 16 | Première tranche PR #243 : refus d’inscription vide et SDK aligné, 7/7 marchand et 4/4 livreur. Correction Profil PR #246/#247 : APK marchand 4bd04f43 depuis b1f2f28, 7/7 avec trois boutons et accès confirmé par le porteur sur son téléphone. Preuves archivées. | **Anomalie Profil close** ; installation livreur, inscription/SMS complète, caméra/signature/GPS/push et huit cas terrain encore à observer. |
| 17 | Revue technique comptable réalisée : 89 tests / 450 assertions, exemple PDF/CSV officiel fictif, journal équilibré ; source et checksums archivés. | **Préparation technique livrée** ; avis expert-comptable C1–C3, comptes D16 C4, écrans V1–V4 et retour PME L6 ouverts. Aucun avis humain déduit des tests. |
| 18 | Dossier de réception, DAT et séance pilote préparés. | Cinq PME, disponibilités et décision du porteur encore à organiser. |
| 19 | Claude S150 / #257 : back-office français par défaut et trois guides utilisateur. Quatre filets conservés ; CI intégrée verte sur bd3805d. | **Livraison technique vérifiée** ; observation humaine des écrans incluse dans les contrôles du lot 17. |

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

## Ce qui reste à valider

Capture terrain du 2026-10-13 : le lien Profil du tableau de bord marchand est
recouvert par les trois boutons Android. Correction ciblée SafeAreaView sur
le bord inférieur, plan avant code dans `LOT_16_RECETTE_TERRAIN.md` ; APK
marchand 4bd04f43 livré, Maestro 7/7 en mode trois boutons et confirmation
du porteur sur ce téléphone consignés. Cette anomalie est close. Aucun changement
de l'API, de l'app livreur ou des décisions Claude.

- Installer les deux nouveaux APK de clôture sur les Android disponibles, après
  builds identifiés et Maestro ; leurs versions seront consignées dans
  `DOSSIER_CLOTURE.md`. Les APK 4bd04f43 / da6298ae et 24a31c53 / b97b5fce
  sont historiques. La confirmation Profil sur 4bd04f43 reste valide pour
  ce défaut seulement ; installation et disponibilité livreur à confirmer.
- Contrôler le démarrage livreur à froid : première tentative 0/4 avant
  formulaire, seconde 4/4 sur le même APK. Cause non établie ; consigner et
  diagnostiquer si le défaut réapparaît. Ancienne preuve `maestro-c1b34ff.json` ;
  nouveau build 541d2a4 validé 4/4 dès sa première tentative, cause ancienne
  toujours non établie.
- Exécuter les huit lignes du suivi `lot-4-suivi.csv` et les parcours M/L/A/S
  sur les trois applications. Ces lignes restent à exécuter. L'inscription/
  SMS, caméra/signature, réseau mobile, paiements sandbox, push et GPS
  demandent leurs preuves terrain ; les branches facultatives des listes
  Maestro peuvent être sautées lorsque les données sont vides.
- Lots 17–18 : contrôle métier/visuel puis cinq PME et dossier de livraison.
  Le plan du lot 16 détaille l'ordre et les conditions de clôture.

## Historique technique du lot 15

Les refus initiaux de secrets/EAS et les cinq versions SDK 57 ont été traités
par la voie Actions et la PR #237 ; deux builds c1b34ff ont été produits.
Les anciens refus Maestro et Laravel sont conservés dans
`recette/lot-15/maestro-resultats.json` et `comptes-resultats.json`.
Après actualisation des secrets : deux READY (`comptes-reprise.json`),
premiers passages verts sur anciens APK (`maestro-reussites.json`), puis
6/6 et 4/4 sur les versions récentes (`maestro-c1b34ff.json`). Les captures
publiques sont désactivées ; l'ancienne pièce contenant une donnée personnelle
avait été retirée. Le détail chronologique reste dans `LOT_15_BUILDS_RECETTE.md`.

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

La partie automatisée du lot 15 est validée ; prochaines étapes : **16, 17
et 18**, avec l'installation des APK à attester avant la recette terrain.
La clôture reste fondée sur les résultats observés et les défauts effectivement
traités, pas sur les seules suites automatisées.

## Lot 18 — préparation documentaire livrée, réception ouverte

DAT resynchronisé avec S149/D1–D16 ; anciens prompts identifiés comme archives.
Dossier : `DOSSIER_CLOTURE.md` ; plan : `LOT_18_CLOTURE_PILOTE.md`.
Suivi ajouté pour les cinq PME, chacune avec colis réel complet et recharge
sandbox créditée une seule fois. Le porteur indique le 2026-10-13 :
« Disponibilité encore à organiser ». Installation livreur non confirmée.
Restent les huit cas terrain du lot 16, neuf contrôles humains du lot 17,
les cinq PME et la réception du lot 18. Les preuves peuvent se recouper.
E6 resynchronisation du DAT traitée pour cet état du code ; ni le pilote
ni la réception globale ne sont clos par cette préparation.

## Clôture technique après dernière revue Claude

Plan `PLAN_CLOTURE_TECHNIQUE.md`, bilan `CLOTURE_TECHNIQUE.md`. Défauts techniques
prioritaires traités : données internes, concurrence, affectation/frais de course,
réservations, OTP tenant, pagination, export et robustesse. Concurrence MariaDB
jetable : huit tests / 140 assertions. Les APK doivent être recompilés ; les
preuves finales CI/builds/Maestro seront rattachées à leurs versions exactes.
D1–D16 inchangées, D17 confirmée le 2026-10-14 ; réception terrain ouverte.

## Actualisation après Claude S150 et fusion #256 (2026-10-14)

La mention S149 en tête est le point de départ historique. S150 / #257 a livré
le français du back-office et les trois guides utilisateur ; ces corrections
et Claude #255 sont conservés dans main `bd3805d` après #256.
CI `38594876361` : 1 543 tests Laravel / 54 492 assertions, 252 / 247 Jest,
Doctor 21/21 et 8 essais concurrents / 140 assertions ; déploiements VPS et
recette verts. D17 est confirmée par le porteur, sans nouvelle session Claude.

À livrer : nouveaux APK de clôture puis Maestro sur ces versions (première
tentative EAS `38599497717` échouée, diagnostic en cours). À réceptionner :
huit cas terrain, neuf contrôles humains, cinq PME avec cycle complet et recharge
sandbox, puis décision du porteur. Disponibilités toujours à organiser.

## Livraison #259 — état après diagnostic EAS

Main c6b6611, CI38603217900 verte : Laravel 1 543 / 54 492 assertions, Jest
252 / 247, Doctor 21/21 par app, concurrence 8 / 140 et répétition réussis.
Deux tentatives distinctes : première 38599497717 sans cause identifiée ;
nouvelle 38604867641 **EAS_QUOTA pour les deux apps**. Quota Expo à rétablir
ou renouvellement à attendre ; nouveaux APK puis Maestro encore requis.
D17 confirmée, guides S150 et DAT synchronisés. Terrain et réception ouverts.

## 2026-12-26 — APK de clôture disponibles

Run EAS 51904600362 depuis main 4b8444e : marchand ba48bce4 (Maestro 7/7) et livreur
f14150cd (Maestro en cours). Preuves `recette/revue-2026-12-25/`. Le quota Expo n'est plus
un blocage. Restent l'installation sur deux Android, le terrain et la réception.
