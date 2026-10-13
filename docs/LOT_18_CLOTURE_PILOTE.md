# Lot 18 — préparation de la clôture pilote et du dossier de livraison

Plan du 2026-10-13, avant modification, depuis main
`c14aede4e5af0b81d6007b0f8dfba6b24e66c6e3`. Dernière session Claude S149.
Option A et décisions D1–D16 conservées.

## Plan de cette tranche

1. Relire les critères de sortie du guide pilote et les suivis des lots 16/17.
   Distinguer code livré, preuves automatisées et résultats terrain.
2. Préparer un suivi pour les cinq PME : chacune doit avoir créé un colis réel
   de bout en bout (création → livraison → relevé) et reçu le crédit d'une
   recharge FedaPay sandbox. Employer des alias ; conserver les données réelles
   et pièces détaillées dans l'espace de recette autorisé.
3. Resynchroniser le DAT existant avec le code et les décisions Claude :
   architecture, chemins actifs, barème par zones, D6–D16, exploitation,
   versions et état des validations. Identifier la bibliothèque de prompts
   comme historique, sans réamorcer un projet déjà implémenté.
4. Constituer le dossier de clôture : références de versions et de preuves,
   responsabilités, critères de réception et liste explicite des points ouverts.
   Vérifier DOCX/JSON/CSV, mémoire Claude, puis ouvrir et fusionner la PR.

## Critères de réception

| Critère | Preuve attendue | État au lancement |
|---|---|---|
| Versions livrées | Rapports EAS, SHA source, checksum ; installation identifiée | Marchand 4bd04f43 installé, Profil confirmé ; livreur da6298ae, installation à confirmer |
| Deux Android en réseau mobile | Parcours marchand/livreur observés sur deux appareils différents | À consigner ; les émulateurs ne remplacent pas ces essais |
| Recette intégrée | Huit cas R1–R8 du lot 4 renseignés et réussis | 8/8 à exécuter |
| Inscription et périphériques | SMS, caméra/signature, GPS/push et parcours M/L/A/S observés | À consigner ; accès Profil seul confirmé |
| Contrôle métier/visuel | Avis comptable, comptes D16, écrans E5, retour L6 | 9 lignes du lot 17 à exécuter |
| Cinq PME | Un colis réel création → livraison → relevé et une recharge sandbox créditée par PME | 5 lignes à exécuter |
| Anomalies | Aucun défaut bloquant ouvert ; défauts mineurs identifiés et décidés | Défaut Profil clos ; autres résultats à recueillir |
| Dossier de livraison | DAT actualisé, guides, versions, preuves, décision de réception | Préparation de cette tranche |

Les comptes/rôles et sociétés doivent rester ceux de la recette prévue par
le guide. Aucune création automatique de compte ou de colis réel, aucun SMS,
paiement ou envoi aux PME n'est exécuté par cette préparation documentaire.
La recette utilise FedaPay sandbox ; le webhook signé doit créditer chaque
recharge une seule fois. Le transporteur organise les colis réels du pilote.

## Suivi et responsabilités

- Porteur / transporteur : mobiliser les cinq PME, confirmer les deux Android,
  organiser les essais et recueillir les résultats observés.
- PME / livreur : exécuter les parcours et signaler les écarts avec versions,
  écran, attendu/observé et référence de preuve sans secret.
- Expert-comptable : renseigner C1–C3 ; transporteur : C4/D16 ; porteur et PME :
  V1–V4/L6. Une validation technique ne constitue pas leur avis.
- Développement : corriger chaque défaut reproduit, PR et vérifications,
  build identifié si le code d'app change, puis reprise du cas.
- Porteur : prononcer la réception après satisfaction de tous les critères.

Suivis de référence : `guides/recette-pilote/lot-4-suivi.csv`,
`lot-17-suivi.csv`, `lot-18-pme-suivi.csv` et `retours-modele.csv`.
Ne remplir une réussite qu'après observation. Un avis ou un résultat absent
reste `a_executer`, sans inventer de date de clôture.

## Condition de clôture

Les critères ci-dessus sont tous satisfaits, les preuves sont référencées,
les anomalies bloquantes sont closes, et le porteur consigne sa décision de
réception. La préparation du dossier et l'actualisation du DAT ne ferment
pas le pilote à elles seules.

Disponibilité au 2026-10-13 : le porteur répond « Disponibilité encore à organiser ».
Les cinq PME et le téléphone livreur restent à mobiliser ; installation livreur
non confirmée. Cette réponse ne vaut pas exécution des essais.
