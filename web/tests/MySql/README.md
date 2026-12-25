# Concurrence réelle MySQL / MariaDB

Cette suite utilise deux processus PHP et deux connexions InnoDB distinctes.
Le parent garde un verrou jusqu'à observer les deux attentes dans
`SHOW ENGINE INNODB STATUS`, puis les libère. Les identifiants des connexions
observées sont comparés à ceux des ouvriers. Les assertions portent
sur les issues acceptées/refusées, les soldes et les écritures finales.

Elle est volontairement séparée des suites SQLite `Unit`/`Feature`.
PHP doit disposer de `pdo_mysql` et de `proc_open`. La base doit être jetable,
avec un nom commençant par `beninlink_concurrency` et un utilisateur pouvant
migrer/tronquer ses tables et consulter les attentes InnoDB (`PROCESS`).
Les migrations détruisent les tables de cette base ; aucune base de recette
ou de production ne convient. Aucun fichier `.env` du serveur n'est chargé.

Dans `web/`, après provisionnement d'une base locale isolée et export des
paramètres `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` et
d'une `APP_KEY` factice valide :

```sh
export CONCURRENCY_TESTS_ALLOWED=1 DB_CONNECTION=mysql APP_ENV=testing
# Sur le service jetable MariaDB 11.8 seulement ; MySQL n'est pas modifié.
php tests/MySql/configure-mariadb.php
APP_CONFIG_CACHE=/tmp/beninlink-concurrency-no-config.php \
vendor/bin/phpunit --configuration phpunit.mysql.xml
```

Les ouvriers neutralisent HTTP, courrier et jobs. Les douze parcours couvrent
les livraisons complètes/partielles doublées, livraison contre retour, règlement
doublé d'un retrait, demandes concurrentes au-delà du solde disponible,
modifications concurrentes des demandes en attente, deux colis distincts
partageant les soldes et le code d'inscription consommé
une seule fois malgré deux validations simultanées. Revue 2026-12-25 : deux
recharges d'un même portefeuille, une recharge supprimée deux fois, un versement
d'agence décaissé deux fois et deux générations simultanées d'un même relevé.
Les fixtures sont fictives ; cette preuve ne valide pas une recette terrain.

La CI utilise MariaDB 11.8 avec `innodb_snapshot_isolation=OFF` pour reproduire
la relecture courante de MySQL après attente d'un verrou. Cette option est
activée par défaut dans MariaDB 11.8 : son mode `ON` peut refuser avec SQL 1020
une opération dont la ligne a changé depuis le snapshot. Un refus conserve
les comptes, mais ce mode n'est pas la configuration validée par cette suite.
Le test vérifie explicitement `OFF`. Aucun paramètre de recette/production
n'est modifié et leur configuration exacte n'est pas déduite de ces tests.
