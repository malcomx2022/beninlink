# Contrôler les soldes passés (revue du 2026-12-25)

Les défauts d'argent corrigés par `docs/REVUE_COMPLETE_2026_12_25.md` ne se reproduisent plus,
mais ils ont pu laisser des écarts en base. Cette commande les liste. **Elle n'écrit rien** : la
lecture se fait dans une transaction que MySQL / MariaDB ouvre en lecture seule.

```bash
cd /var/www/beninlink/web
php artisan beninlink:soldes-passes                 # toutes les sociétés
php artisan beninlink:soldes-passes --societe=2     # une seule
```

La sortie contient des noms de marchands et des montants : ne pas la publier (dépôt, ticket public).

## Lire le résultat

| Contrôle | Ce qu'une ligne veut dire | Pièce à rapprocher |
|---|---|---|
| 1. Portefeuilles prépayés | Solde différent des recharges et débits approuvés. Écart négatif : le marchand a moins que son dû ; positif : il a plus. | Historique du portefeuille |
| 2. Paiements FedaPay | « Jamais crédité » : le client a payé sans rien recevoir. À traiter en premier. « Paiement non confirmé » : crédité à la main, l'argent n'est peut-être pas arrivé. | Tableau de bord FedaPay, par référence |
| 3. Versements d'agence | « Sorti n fois de trop » : plus de sorties que de versements décaissés, pour ce compte et ce montant. | Relevé bancaire ou Mobile Money |
| 4. Comptes de trésorerie | Solde différent de ses écritures. | Relevé du compte |
| 5. Remises d'espèces | La caisse d'une agence ne répond pas à ses remises. Deux écarts opposés : remise défaite depuis l'autre agence. | Cahier de caisse des deux agences |
| 6. Colis sur deux relevés | Le même colis a été facturé deux fois. | Les deux relevés, avec l'expert-comptable |

Un écart est une question, pas une preuve : le contrôle 3 reconnaît les sorties à leur libellé, et
un versement modifié après coup peut y apparaître à tort. Un même défaut peut apparaître dans deux
contrôles.

## Ce que la commande ne voit pas

- Une double saisie **complète** (deux salaires identiques) : solde et écritures restent d'accord.
- `merchants.current_balance` : `php artisan beninlink:ecarts-marchands`.
- Les colis jamais débités : `php artisan beninlink:colis-non-debites`. À lancer aussi : un débit
  supprimé par l'ancien code y réapparaît comme colis non débité.

## Et ensuite

Aucune correction automatique : la régularisation se décide ligne par ligne, pièce en main. Un
relevé émis ne se modifie pas (D8, D9).
