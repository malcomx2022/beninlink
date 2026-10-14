# Clôture technique après corrections Claude

Date : 2026-10-13. Base ab703e7, après PR Claude #251–253 et revue #254.
Plan préalable : [PLAN_CLOTURE_TECHNIQUE.md](PLAN_CLOTURE_TECHNIQUE.md).
Option A et D1–D16 conservées ; règle réversible D17 implémentée sans décision
métier nouvelle. Ce chantier ne prononce pas la réception terrain.

## Corrections

- API colis : Resources explicites pour les courses, événements et paramètres
  marchands. Noms/téléphones/adresses/preuves utiles conservés ; OTP, échéance,
  jetons d'appareil et salaire des collègues exclus. Suivi public déjà corrigé
  par Claude conservé.
- Issues livreur et annulations : statut et propriété relus sous verrou colis,
  puis soldes marchand/livreurs. Dernière affectation utilisée, y compris après
  reprogrammations et réaffectations ; annulation inverse les frais réellement
  inscrits, même si le tarif livreur a changé. Affectations, reprogrammations,
  annulations et opérations groupées utilisent aussi le verrou de course.
  Notifications d'affectation après commit ; reprises limitées en cas de deadlock.
- Retraits : réservation et règlement partagent le verrou marchand. Solde,
  cumul des demandes, statut, compte et propriétaire relus dans la transaction.
  API, panneau et administration protégés ; règlement/annulation non rejouables.
  Fractions héritées refusées au règlement sans migration DECIMAL ; une annulation
  historique restitue exactement le montant original (D8/D15).
- OTP : consommation atomique par société et marchand actif ; échéance réévaluée
  après attente du verrou, authentification du compte exact retourné.
- Pagination S78 : détection récursive des dépôts imbriqués ; cinq omissions
  corrigées, quatorze routes paginées couvertes. Comptes et retraits marchand
  parcourent leurs pages ; le choix du onzième compte est testé sur l'écran réel.
- Export : numéros internationaux préservés et indicatif exigé avec aide française ;
  les formats `+…`/`00…` restent valides aussi hors middleware. S133 national conservé.
- Dates invalides : refus 422 sur filtres portefeuille, tableau de bord et transactions ;
  date seule ou période valide acceptée. Dates livreur affichées en français au Bénin.
- FedaPay : cadence partagée API/web (5 initiations/minute/compte, 30/société) ;
  webhook signé/idempotent inchangé, replays testés. Réponses 429 API en français.
- Profil livreur : compteurs basés sur les courses 7/8, 9/32 et 24 ; libellés
  « Livrés ou partiels » et « À retourner » cohérents avec les onglets existants.

## Preuves

- Concurrence : **8 tests / 140 assertions** sur MariaDB 11.8.9 jetable, deux
  processus PHP/deux connexions avec attentes de verrou réellement observées.
  Voir [concurrence.json](recette/cloture-technique/concurrence.json).
  Mode `innodb_snapshot_isolation=OFF` reproduisant les lectures courantes MySQL ;
  mode MariaDB `ON` non validé. Aucune configuration de serveur réel déduite ou modifiée.
- Jest complets : **252 tests marchand**, **247 tests livreur**, typage et lint réussis.
- Ciblés : sérialisation/OTP/profil, réservations/comptabilité, affectations,
  pagination, dates et FedaPay réussis ; nouvelles assertions sur les défauts reproduits.
- Suites définitives : **1543 tests / 54492 assertions Laravel**, typage/lint,
  Jest 252/247 et **Expo Doctor 21/21/app**, répétition de déploiement réussis
  sur la version intégrée. Le premier Doctor local 19/21 (réseau externe)
  est dépassé par les deux contrôles CI complets ; aucun contournement ajouté.

## Livraison et réception

Le code de cette tranche nécessite de nouveaux APK : 24a31c53/b97b5fce, depuis
334fd3c, ne contiennent pas ces corrections. Compiler depuis le main fusionné,
identifier les rapports/checksums et rejouer Maestro avant diffusion.
Ne pas réutiliser les anciennes réussites comme preuves de la nouvelle version.

Restent humains : huit cas terrain du lot 16, neuf contrôles du lot 17, chaque
PME avec colis réel complet et recharge sandbox, puis décision du porteur.
Disponibilités encore à organiser. D17 reste proposée à confirmer. La configuration
exacte du moteur SQL servi doit être identifiée pendant la recette.

Les autres remarques Claude §6 de nature produit/performance (suppression de
colis dans l'app, volume des listes, choix explicite du second transporteur)
restent des observations à mesurer/décider ; aucun défaut reproduit n'est réputé
résolu par une déclaration générale. L'inscription actuelle reste cohérente avec
la société déterminée par le mécanisme tenant existant, sans nouveau champ API.

## Intégration de la PR Claude #255

La branche reprend main 044be4f et conserve les nouveaux tests P1 de Claude.
Les événements livreur exposent les noms et preuves, sans `user`, `mobile` ni
`email` ; les coordonnées utiles restent sur la fiche colis. Les trois issues
acceptent les statuts de départ explicites du contrat Claude, revérifiés sous
verrou. L'exception `InsufficientMerchantBalance` garde ses propriétés et
s'intègre aux erreurs de validation 422. `User::$hidden` est conservé.

Les preuves locales ci-dessus précèdent cette intégration. La CI de la PR
revérifie l'ensemble, dont les huit essais concurrents, avant fusion. Le
terminal cloud est indisponible ; aucun contrôle distant n'est réputé passé
sans lecture de son résultat.

L'intégration conserve aussi la PR Claude #257, session S150 : français du
back-office par défaut, attributs, bibliothèques et semences, et les trois
guides utilisateur. Les tests S150 restent présents et sont rejoués par la CI.

## Validation finale

PR [#256](https://github.com/malcomx2022/beninlink/pull/256) fusionnée après
[CI 38592851179](https://github.com/malcomx2022/beninlink/actions/runs/38592851179)
entièrement verte sur bdfcd4e. Preuves dans [ci.json](recette/cloture-technique/ci.json).
Le décor S53 d'annulation porte désormais les frais inscrits ; un cas protège
l'absence de cette écriture (refus sans changement), sans masquer le contrôle
de périmètre. Les réussites incluent les tests Claude #255 et les filets S150.

Le code corrigé est livré ; sa validation native et la réception terrain
restent ouvertes. Les anciens APK ne contiennent pas la clôture technique.
