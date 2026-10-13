# Dossier de clôture — préparation du 2026-10-13

Référence de départ : main c14aede, Claude S149, D1–D16. **Réception finale
non prononcée**. Ce dossier rassemble les livrables et les preuves disponibles ;
les résultats terrain manquants restent à obtenir.

## Versions et preuves disponibles

| Élément | Référence vérifiable |
|---|---|
| Marchand courant | Build 4bd04f43-81f3-4cbf-b289-79f16c99a25b, source b1f2f28 ; `recette/lot-16/profil-marchand-build.json` contient URL et SHA-256 |
| Marchand Android | 7/7 sur l'APK courant avec trois boutons ; `recette/lot-16/profil-marchand-maestro.json` |
| Confirmation physique marchand | Installation et accès au Profil confirmés par le porteur ; `recette/lot-16/profil-telephone.json` — accès Profil uniquement |
| Livreur courant | Build da6298ae-cbf7-4e25-ade7-937ee798e6eb, source 541d2a4 ; `recette/lot-16/livreur-build.json` |
| Livreur Android | 4/4 sur cet APK ; historique et résultats dans `recette/lot-16/maestro-resultats.json` ; installation physique à confirmer |
| Contrôles de code | CI de la correction Profil et de l'orchestration vertes ; `recette/lot-16/profil-ci.json` et PR #246/#247 |
| Comptabilité technique | 89 tests / 450 assertions ; PDF/CSV fictifs concordants ; `recette/lot-17/README.md` et `controles.json` |
| DAT | `BeninLink_Documentation_maitre_DAT.docx`, version documentaire actualisée au 2026-10-13 ; décisions et état du pilote resynchronisés |
| Exploitation | Guides `guides/infra/` : déploiement, file, supervision, sauvegarde et reprise ; infrastructure déclarée opérationnelle dans Claude S109/S110 |

Un commit ultérieur qui ne change que CI/documentation ne change pas le code
embarqué dans ces APK. Toujours identifier séparément le source APK, le source
du workflow et le SHA réellement servi par le serveur pendant la recette.

## Ce qui reste pour clore le projet

| Bloc | Reste observable | Suivi / responsable |
|---|---|---|
| Lot 16 — recette intégrée | Huit cas R1–R8 ; inscription/SMS complète, cycle entre les trois apps, photo/signature, réseau mobile, paiements sandbox, GPS/push et droits ; installation livreur et deux Android différents | `guides/recette-pilote/lot-4-suivi.csv`, parcours M/L/A/S du guide ; porteur, transporteur, PME et livreur |
| Lot 17 — métier et visuel | Neuf lignes C1–C4/V1–V4/L6 : concordance réelle, avis comptable/PDF, comptes D16, écrans et besoin de signature facultative sur retour | `guides/recette-pilote/lot-17-suivi.csv` ; expert-comptable, transporteur, porteur et PME |
| Lot 18 — pilote et réception | Chaque PME réalise un colis création → livraison → relevé et une recharge sandbox créditée une seule fois ; retours traités, absence de blocage confirmée et réception décidée | `guides/recette-pilote/lot-18-pme-suivi.csv`, `retours-modele.csv` ; cinq PME et porteur |

Les observations peuvent servir à plusieurs contrôles : un même colis pilote
peut documenter R8, M2/M4/M7, L4/L5 et C1. Il ne s'agit pas de 22 essais
indépendants ni d'un nombre fixé de nouvelles PR de code. Corriger uniquement
les défauts effectivement reproduits, puis rejouer le cas corrigé.

## Réception à renseigner après les essais

Date de décision : **à renseigner**. Responsable de réception : **porteur**.
Versions serveur/APK : **à identifier dans les preuves de recette**.
Résultats des cinq PME : **à recueillir**. Anomalies bloquantes : **à évaluer
sur les retours réels**. Avis comptable et contrôles visuels : **à recueillir**.
Décision : **en attente**.

Le guide impose deux téléphones Android différents en réseau mobile, un colis
réel de bout en bout et une recharge FedaPay sandbox créditée pour **chacune
des cinq PME**, ainsi qu'aucune anomalie bloquante ouverte. Les identifiants de
comptes, coordonnées et pièces contenant des données réelles restent dans
l'espace de recette autorisé ; le dépôt contient des alias et références sans
secret. Le modèle de retours existant contient une ligne d'exemple, qui n'est
pas une anomalie terrain observée.

La mise à jour du DAT ferme la dette documentaire de resynchronisation E6
pour cet état du code ; le dossier de réception reste à compléter avec les
observations finales. Le programme pilote et les lots 16–18 ne sont pas clos
par la seule publication de ce dossier.

Disponibilité au 2026-10-13 : le porteur répond « Disponibilité encore à organiser ».
Les cinq PME et le téléphone livreur restent à mobiliser ; installation livreur
non confirmée. Cette réponse ne vaut pas exécution des essais.

Organisation pratique : [fiche de séance](guides/recette-pilote/SEANCE.md).
Date à convenir ; versions, ordre des opérations et preuves à relever y sont
regroupés. Les suivis existants restent la source des résultats observés.
