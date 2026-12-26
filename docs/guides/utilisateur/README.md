# Guides utilisateur BeninLink

Trois guides en français, au format Word (.docx), produits le 14 octobre 2026 (lot 19) :

| Guide | Public | Illustrations |
|---|---|---|
| `Guide_utilisateur_livreur_BeninLink.docx` | Livreurs (application **BeninLink Livreur**, APK historique b97b5fce) | Maquettes de l'application (`maquettes/2_app_livreur.html`) |
| `Guide_utilisateur_marchand_BeninLink.docx` | PME marchandes (application **BeninLink Marchand**, APK historique 24a31c53) | Maquettes de l'application (`maquettes/1_app_marchand.html`) |
| `Guide_utilisateur_back_office_BeninLink.docx` | Utilisateurs du back-office web : administrateur du transporteur, responsable d'agence, PME sur le panneau marchand, super-administrateur | Captures réelles d'une installation locale de recette (jeu `beninlink:pilote`) |

Le contenu des guides est relevé dans le code (libellés exacts des écrans, messages du serveur, règles
de validation), pas rédigé de mémoire. Les écarts constatés entre les applications et leur description
attendue sont consignés dans `docs/REVUE_BACKEND_MOBILE_2026_10_13.md` (§ 6) et ne sont pas présentés
dans les guides comme des fonctions.

Actualisation après la clôture technique #256 : les compteurs du profil livreur sont
« En cours », « Livrés ou partiels » et « À retourner ». Les onglets des listes gardent
« En cours », « Livrés » et « Retours ». Les illustrations restent les maquettes de S150 ;
leurs détails peuvent différer des écrans, notamment les anciens libellés du profil.

Les APK 24a31c53 et b97b5fce, compilés depuis main 334fd3c le 13 octobre 2026, sont
des versions historiques antérieures aux corrections de clôture #256. La validation
de ces corrections passe par les APK du 26 décembre 2026, ba48bce4 (marchand) et
f14150cd (livreur), identifiés dans `docs/recette/revue-2026-12-25/`.
Leur installation sur les téléphones et la réception terrain restent à constater.

## Régénérer les guides

Les sources vivent dans `sources/` (scripts Node, bibliothèque `docx`) :

1. **Captures des applications mobiles** — `node sources/render-maquettes.js` rend chaque écran des
   maquettes HTML en PNG dans `sources/captures/` (Playwright et Chromium nécessaires ;
   `PLAYWRIGHT_MODULE` pointe vers le module si Playwright n'est pas résolu localement).
2. **Captures du back-office** — `sources/preparer-backoffice-local.sh` monte un back-office local
   (SQLite, semences, jeu pilote, locataire `pme.test`, serveur sur le port 8089), puis
   `node sources/capturer-backoffice-2.js` parcourt les écrans des quatre profils et écrit
   `sources/captures/bo-*.png`. Lancer le serveur avec `APP_DEBUG=false DEBUGBAR_ENABLED=false`
   pour des captures sans barre de débogage ; le compte « responsable d'agence » est créé à la main
   (voir le script de capture pour l'adresse et le mot de passe locaux).
3. **Documents** — `node sources/guide-livreur.js`, `node sources/guide-marchand.js`,
   `node sources/guide-backoffice.js` écrivent les trois `.docx` dans ce dossier. Le paquet `docx`
   doit être installé (`npm install docx` dans `sources/`). La variable `CAPTURES` peut désigner un
   autre dossier de captures.

Les captures ne sont pas versionnées : elles se régénèrent à chaque lot pour suivre les écrans.
Vérification visuelle : convertir en PDF (LibreOffice) et feuilleter les pages.
