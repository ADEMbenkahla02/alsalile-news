# Rapport de réalisation — Tâche 04

## Verdict

Quatre exigences sont terminées et prouvées. **T04 ne peut pas être déclarée 5/5 ni terminée officiellement** tant que la liste normative des 12 rubriques n'est pas fournie ou retrouvée; la conformité ne peut pas être déduite des noms proposés par le seeder. Aucun commit ni push n'a été effectué.

La route publique `GET /` rend maintenant une page d'accueil arabe RTL responsive, alimentée uniquement par des articles au statut `published`. Cette correction ne change ni les routes éditoriales ni leurs protections.

## Matrice officielle T04

| Exigence | Fonctionnalité et fichiers | Tests / preuves de fonctionnement | Statut |
|---|---|---|---|
| **1. Rubriques et sous-rubriques** | Catalogue traduisible et CRUD protégé : `database/seeders/EditorialCatalogSeeder.php`, `app/Http/Controllers/Api/V1/SectionManagementController.php`, `app/Http/Controllers/Api/V1/CategoryManagementController.php`, `app/Http/Controllers/EditorialWorkspaceController.php`, `resources/views/editorial/sections/index.blade.php`. | `SectionManagementApiTest::test_catalog_seeder_creates_twelve_rubrics_and_is_repeatable` vérifie 12 rubriques, 24 sous-rubriques, traductions fr/ar/en et rattachements. Les tests de gestion vérifient création/modification, droits, relations, suppression refusée si utilisée ou parente. Le seeder définit les libellés actuels mais aucune source officielle de référence n'est trouvée dans `docs/`, `docs/conception/`, T02/T03 ou le dépôt. | **INCOMPLÈTE** — conformité des noms officiels non prouvable. |
| **2. Métadonnées des articles** | Champs, validation, persistance, édition, API et snapshots : `app/Services/ArticleDataValidator.php`, `app/Services/ArticleEditor.php`, `app/Services/ArticleVersionManager.php`, `resources/views/editorial/articles/edit.blade.php`, `app/Http/Resources/PublicArticleResource.php`. | `ArticleEditingApiTest::test_journalist_can_create_complete_draft_and_server_removes_unsafe_html` vérifie les métadonnées à la création. `ArticleEditingApiTest::test_editor_can_update_article_and_restore_its_first_version` modifie puis restaure métadonnées, sources, SEO, dates, catégorie et relation; l'interface d'édition a également été parcourue avec enregistrement en base temporaire. | **TERMINÉE** |
| **3. Éditeur riche, HTML et XSS** | Barre d'outils réellement reliée au `contenteditable` et synchronisée avant soumission : `resources/views/editorial/articles/edit.blade.php`, `resources/js/editorial.js`; allowlist et validation de l'URL côté serveur : `app/Services/ArticleContentSanitizer.php`. L'outil fournit titres, paragraphes, listes, citations, tableaux, liens, images, fichiers vidéo et intégrations YouTube/Vimeo HTTPS. Les iframes non fiables sont retirées et les iframes admises reçoivent un sandbox limité. | Les tests API couvrent éléments admis, script/event handler, protocole JavaScript, chemins `/storage` et domaine d'intégration trompeur. En navigateur, le bouton de titre, l'insertion de tableau et l'intégration Vimeo ont été utilisés, enregistrés puis prévisualisés; la barre de mise en forme RTL a été chargée sur téléphone. | **TERMINÉE** |
| **4. Médiathèque et dérivés d'image** | Upload privé avec contrôle d'extension, MIME détecté, taille/dimensions; originaux conservés : `app/Services/MediaEditor.php`, `app/Jobs/ProcessMediaUpload.php`, `config/filesystems.php`. Les métadonnées, l'affichage image/vidéo et les accès média restent contrôlés. | Feature HTTP : `CatalogAndMediaApiTest::test_media_upload_requires_permission_and_stores_file` exécuté avec `php -d extension=php_gd.dll vendor/bin/phpunit ...`; **1 test, 13 assertions réussis**. Il vérifie l'upload et les fichiers dérivés présents. Un upload d'image dans l'interface temporaire a produit un original, un WebP et un AVIF, vérifiés sur le disque isolé. Dans l'interface, le fichier MP4 local `assets/images/tunis.mp4` a été téléversé vers le disque de test temporaire, joué dans la médiathèque puis dans l'aperçu privé d'un article; la durée média rapportée était de 10 secondes et la lecture a avancé. Le fichier source n'a pas été modifié. | **TERMINÉE** — activer GD dans PHP en production; détails au guide. |
| **5. Versions, restauration et confidentialité** | Snapshots par sauvegarde et nouvelle entrée après restauration : `app/Services/ArticleVersionManager.php`, `app/Http/Controllers/EditorialWorkspaceController.php`, `resources/views/editorial/articles/edit.blade.php`. Les brouillons et aperçus privés restent sous contrôle d'autorisation. | `ArticleEditingApiTest::test_editor_can_update_article_and_restore_its_first_version` vérifie versions 1/2, contenu et métadonnées restaurés, version 3, puis `404` public. `ArticleEditorWebTest::test_journalist_cannot_open_another_authors_private_editorial_preview` vérifie le refus d'un autre journaliste. Parcours navigateur isolé : sauvegarde v1, édition v2, restauration v1 créant v3; détail public `404`, visiteur non connecté redirigé vers `/login`. | **TERMINÉE** |

## Fonctionnalités et correctifs vérifiés

- **Rubriques :** le seeder définit 12 rubriques et 24 sous-rubriques, avec libellés français, arabes et anglais et relations parent/enfant. Les libellés sont ceux du catalogue actuel; aucun cahier des charges normatif confirmant leurs intitulés officiels n'a été retrouvé. La gestion CRUD est autorisée par rôle; une rubrique utilisée, une sous-rubrique référencée ou un parent ne peut pas être supprimé silencieusement.
- **Articles :** les formulaires/API couvrent titre arabe, sous-titre, résumé, signature, sources, mots-clés, URL canonique, SEO, dates, rubriques, relations et médias. Création, modification, aperçu privé, versions et restauration sont accessibles dans l'espace éditorial.
- **Éditeur et workflow :** le HTML est nettoyé côté serveur; balises, attributs et URL sont filtrés, ainsi que les intégrations YouTube/Vimeo. Le contenu arabe est présenté en RTL. Seuls les articles soumis peuvent être approuvés, rejetés ou renvoyés pour corrections. Ces transitions sont auditées; les changements de statut sont validés avant l'invalidation du cache public.
- **Éditeur graphique :** l'insertion YouTube/Vimeo HTTPS a été ajoutée à la barre d'outils; les URL sont normalisées vers les lecteurs officiels et les iframes non fiables sont supprimées côté serveur. Un défaut découvert en navigation réelle a aussi été corrigé : le formulaire de création du rédacteur en chef ne poste plus le champ `published_at` que le serveur refuse à la création.
- **Cache public :** l'invalidation couvre publication et transitions de retrait (rejet/corrections), ainsi que modification, suppression et restauration. La durée existante des caches d'articles reste de cinq minutes.
- **Modification après approbation :** le hash de l'approbation est invalidé à chaque changement éditorial concerné; une modification d'un article publié le renvoie à `submitted` et efface `published_at`. Le modèle actuel stocke une seule version courante de l'article : le contenu publié n'est donc pas conservé parallèlement comme copie publique pendant la nouvelle revue. Le rapport T03 exige la réapprobation après modification mais ne spécifie pas une copie publiée immuable.
- **Médias :** upload serveur avec contrôle d'extension, MIME détecté, taille maximale de 20 MiB et dimensions d'image (maximum 10 000 × 10 000 et 40 millions de pixels). Les médias sont stockés sur un disque privé; leur lecture éditoriale vérifie permission et propriétaire. La livraison publique expose le fichier uniquement si celui-ci est lié à un article publié. La ressource API publique ne divulgue pas `uploaded_by`, `disk` ou `path`; elle expose uniquement les métadonnées nécessaires et une URL contrôlée. Les métadonnées modifiables incluent légende, crédit et texte alternatif. Une image test a conservé son original et reçu des variantes WebP et AVIF réellement vérifiées.
- **Versions :** chaque création/sauvegarde enregistre un snapshot. Une restauration écrit une nouvelle version; restaurer un article publié le renvoie en revue et ne le republie pas automatiquement.
- **Interfaces :** connexion, tableau de bord, liste, création/modification, aperçu, médiathèque et rubriques sont disponibles en français. Un compte éphémère au rôle de rédacteur en chef a servi sur une base SQLite temporaire. Connexion, tableau de bord, liste, création, modification, éditeur riche, aperçu, historique/restauration, upload et modification des métadonnées média, affichage image et lecture d'une vidéo MP4 dans l'article, et rubriques ont été parcourus. À 390 px et 1440 px, la largeur du document n'a pas dépassé la largeur utilisable des écrans authentifiés; l'aperçu téléphone privé a également été vérifié.
- **Accueil publique :** `GET /` affiche `resources/views/public/home.blade.php` au lieu de la vue Laravel `welcome`. `PublicHomeController` ne sélectionne que les articles publiés, filtre les rubriques actives, et charge les médias liés afin que leurs images utilisent la route de livraison publique contrôlée. Les Feature tests vérifient l'absence de brouillons et le filtre de rubrique. Avant toute requête sur le listener local de 8001, son environnement `editorial-demo` a été confirmé par les logs récents associés à ce port. La page d'accueil et `/editorial/login` ont ensuite été ouvertes; les largeurs 390 px et 1440 px n'ont montré aucun débordement horizontal. La base démo ne contient actuellement aucun article publié; le rendu observé était donc l'état vide attendu. Le processus existant n'a pas été redémarré ni arrêté.
- **Démonstration MySQL :** `.env.editorial-demo` pointe désormais vers MariaDB 10.11.20 sur `127.0.0.1:3306`, base `alsalile_news_editorial`, utilisateur dédié à cette seule base et limité à `127.0.0.1`. Les deux mots de passe éditoriaux existants sont restés dans le fichier local ignoré. Les identifiants MySQL ne sont pas dans les fichiers suivis.

## Résultats réellement exécutés

| Contrôle | Résultat |
|---|---|
| `php artisan test --compact` | Réussi : **85 tests, 639 assertions**. PHPUnit utilise SQLite `:memory:`. Le test racine confirme la vue publique et le test dédié vérifie la confidentialité des brouillons et le filtre de rubrique. |
| Test HTTP upload + dérivés avec GD | Réussi : `php -d extension=php_gd.dll vendor/bin/phpunit --filter=test_media_upload_requires_permission_and_stores_file tests/Feature/CatalogAndMediaApiTest.php` — **1 test, 13 assertions**. |
| `vendor/bin/pint --test` | Réussi globalement. |
| `npm.cmd run build` | Réussi. Avertissement non bloquant : le paquet optionnel `fontaine` n'est pas installé. |
| `git diff --check` | Réussi. |
| `php artisan route:list` | Réussi : **83 routes**; `/` pointe vers `PublicHomeController@index`, `/editorial/login` et le groupe éditorial sont conservés. Une première invocation exploratoire avec l'option non prise en charge `--compact` a été remplacée par la commande demandée sans option supplémentaire. |
| Migrations MySQL | Réussi : les **26 migrations** appliquées à la base neuve `alsalile_news_editorial`; `migrate:status` confirme les 26 au statut `Ran`. |
| Contrôle du schéma MySQL | Réussi : 35 tables InnoDB en `utf8mb4_unicode_ci`, 35 clés étrangères, 101 index, deux déclencheurs d'immutabilité d'audit; 12 rubriques et 24 sous-rubriques. |
| Seed et rôles MySQL | Réussi : deux comptes actifs, un rôle par compte; le journaliste a 6 permissions et le rédacteur en chef 13. Le seeder ciblé n'a pas créé le compte générique `test@example.com`. |
| Routes avec MySQL | Réussi sur serveur temporaire `127.0.0.1:8004` : connexion des deux comptes, dashboard/création/médiathèque `200`; catalogue journaliste `403`, catalogue rédacteur en chef `200`. Sessions déconnectées, serveur arrêté. Le processus existant sur 8001 n'a pas été utilisé. |
| Accueil et login navigateur | Réussi sur `127.0.0.1:8001` après confirmation de l'environnement `editorial-demo` dans les logs récents : `/` et `/editorial/login` chargent. Contrôle également sur le serveur temporaire `127.0.0.1:8005`; aucun formulaire de connexion ni mutation MySQL n'a été effectué. À 390 px et 1440 px, la page racine ne déborde pas horizontalement. |
| Vérification graphique authentifiée | Connexion et parcours éditorial complet sur `127.0.0.1:8003`, SQLite sous `%TEMP%`, disque média propre à l'environnement temporaire; écrans testés aux largeurs 390 px et 1440 px sans débordement horizontal. Upload UI, image affichée, modifications de légende/crédit/alt, versions et confidentialité vérifiés. Serveur/base/disque temporaires distincts de la démo et du port 8000. |

## Limites et prérequis

- `C:\xampp\php\ext\php_gd.dll` est présent. GD expose effectivement `imagewebp` et `imageavif` lorsqu'il est chargé; le traitement HTTP isolé et le stockage des deux sorties ont été testés avec `php -d extension=php_gd.dll`. La configuration PHP courante ne charge pas GD par défaut : en production (et pour le serveur local), activer `extension=gd` dans le `php.ini` du runtime et vérifier les deux fonctions. Aucune configuration globale PHP n'a été modifiée.
- La route de média public utilise `Cache-Control: public, max-age=300`; la route éditoriale privée utilise `private, no-store`. L'invalidation du cache applicatif ne purge pas un cache navigateur/CDN déjà rempli pour la durée HTTP annoncée.
- Les fichiers historiques éventuellement présents sur un ancien disque public ne sont pas déplacés automatiquement; leur exposition doit être inventoriée avant toute migration de stockage. Aucun lien symbolique ou fichier existant n'a été supprimé.
- Laravel Dusk n'est pas installé. La vérification visuelle a parcouru les pages authentifiées et les interactions indiquées, mais n'est pas une suite navigateur automatisée persistante.
- Les tests vérifient les opérations média et la livraison autorisée, mais l'environnement ne contient pas de corpus réel d'images/vidéos représentatif de la production.
- La lecture d'un MP4 existant a été vérifiée dans la médiathèque et l'aperçu privé. Une fixture WebM fabriquée pendant l'essai navigateur n'a pas été décodable (`DEMUXER_ERROR_COULD_NOT_OPEN`); comme cette fixture n'était pas valide, cela ne démontre ni un défaut du lecteur ni une lecture WebM réussie. De même, l'iframe Vimeo de test a été générée/sanitisée, mais l'identifiant fictif utilisé ne démontre pas la lecture d'une vidéo tierce réelle.
- Les intitulés des 12 rubriques ne sont pas certifiés par un cahier des charges normatif.

## Protection des données et incident antérieur

Les Feature tests ont utilisé SQLite `:memory:` et l'inspection graphique antérieure une base SQLite temporaire. Cette mission MySQL a créé la seule base neuve `alsalile_news_editorial`; les migrations et le seeder ont utilisé explicitement `--env=editorial-demo` et cette connexion. Ni `database/database.sqlite` ni `database/editorial-demo.sqlite` n'ont été ciblées ou modifiées. Le `.env` principal n'a pas été modifié; `.env.editorial-demo`, ignoré par Git, a été volontairement mis à jour avec la connexion MySQL et le secret de l'utilisateur limité. Le serveur sur le port 8000 n'a pas été contacté.

Le compte `root` XAMPP, qui accepte actuellement une connexion locale sans mot de passe, reste un risque d'administration; MariaDB écoutait également sur `0.0.0.0` et `::`. Le compte applicatif créé pour Laravel est limité au schéma démo et à l'hôte `127.0.0.1`, mais le compte root et le bind global ne sont pas corrigés par cette tâche. Sécuriser le compte root et restreindre le bind réseau.

Lors d'un contrôle des privilèges, la sortie de `SHOW GRANTS` a inclus le vérificateur d'authentification MySQL. Le mot de passe applicatif a été renouvelé immédiatement et la connexion avec le nouveau secret local a été validée; l'ancien vérificateur n'est plus valide. Aucun mot de passe en clair n'a été affiché.

L'incident d'une session anonyme associée lors de l'audit précédent à `HEAD /` vers le serveur du port 8000 reste documenté : l'entrée de `database/database.sqlite` n'a pas été supprimée ni modifiée, et aucune restauration n'a été réalisée. L'absence de sauvegarde antérieure comparable ne permet pas de prouver davantage l'origine de cette ligne.

## Interfaces et démarrage

Les URLs de démonstration démarrée avec `.env.editorial-demo` sont prévues sur `http://127.0.0.1:8001` : `/`, `/editorial/login`, `/editorial`, `/editorial/articles`, `/editorial/articles/create`, `/editorial/articles/{id}/edit`, `/editorial/articles/{id}/preview`, `/editorial/media` et `/editorial/sections`. Le listener local sur 8001 a été identifié et son environnement `editorial-demo` confirmé par les logs récents avant les requêtes GET de vérification; le processus n'a pas été redémarré ni arrêté. Les vérifications MySQL antérieures ont aussi utilisé un serveur temporaire sur 8004, et une instance temporaire sur 8005 a servi à la validation isolée. Les instructions sont dans [le guide d'accès](./guide-acces-espace-editorial.md), le [guide MySQL](./guide-mysql-editorial-demo.md) et le [README](../../README.md).

## Inventaire Git présent dans le worktree

Cette liste décrit l'ensemble des fichiers modifiés ou non suivis constatés pendant la finalisation; elle inclut les travaux T02/T03/T04 préexistants et n'affirme pas que chaque changement a été créé durant cette dernière passe. Aucun travail préexistant n'a été supprimé ou écrasé.

```text
.gitignore
README.md
app/Http/Controllers/Api/V1/ArticleController.php
app/Http/Controllers/Api/V1/ArticleVersionController.php
app/Http/Controllers/Api/V1/CatalogController.php
app/Http/Controllers/Api/V1/CategoryManagementController.php
app/Http/Controllers/Api/V1/MediaController.php
app/Http/Controllers/Api/V1/MediaDeliveryController.php
app/Http/Controllers/Api/V1/SectionManagementController.php
app/Http/Controllers/EditorialSessionController.php
app/Http/Controllers/EditorialWorkspaceController.php
app/Http/Controllers/PublicHomeController.php
app/Http/Resources/PublicArticleMediaResource.php
app/Http/Resources/PublicArticleResource.php
app/Jobs/ProcessMediaUpload.php
app/Models/Article.php
app/Models/Media.php
app/Providers/AppServiceProvider.php
app/Services/ArticleContentSanitizer.php
app/Services/ArticleDataValidator.php
app/Services/ArticleEditor.php
app/Services/ArticleReviewService.php
app/Services/ArticleVersionManager.php
app/Services/EditorialAccessProvisioner.php
app/Services/MediaEditor.php
app/Services/PublicArticleCacheInvalidator.php
config/cache.php
config/filesystems.php
config/logging.php
config/session.php
database/migrations/2026_12_23_152414_create_categories_table.php
database/migrations/2026_12_23_152416_create_article_versions_table.php
database/migrations/2026_12_23_152420_create_edition_pages_table.php
database/migrations/2026_12_25_154509_add_article_editorial_metadata_and_relationships.php
database/seeders/DatabaseSeeder.php
database/seeders/EditorialCatalogSeeder.php
database/seeders/EditorialDemoSeeder.php
docs/api/v1.md
docs/architecture/guide-acces-espace-editorial.md
docs/architecture/guide-mysql-editorial-demo.md
docs/architecture/matrice-des-droits.md
docs/architecture/rapport-tache-04.md
docs/architecture/schema-bdd.md
package-lock.json
resources/css/app.css
resources/js/app.js
resources/js/editorial.js
resources/views/editorial/articles/edit.blade.php
resources/views/editorial/articles/index.blade.php
resources/views/editorial/articles/preview.blade.php
resources/views/editorial/dashboard.blade.php
resources/views/editorial/login.blade.php
resources/views/editorial/media/index.blade.php
resources/views/editorial/sections/index.blade.php
resources/views/layouts/editorial.blade.php
resources/views/public/home.blade.php
routes/api.php
routes/web.php
tests/Feature/ExampleTest.php
tests/Feature/ArticleApiTest.php
tests/Feature/ArticleEditingApiTest.php
tests/Feature/ArticleEditorWebTest.php
tests/Feature/CatalogAndMediaApiTest.php
tests/Feature/EditorialDemoAccessTest.php
tests/Feature/EditorialSecurityApiTest.php
tests/Feature/PublicHomeTest.php
tests/Feature/SectionManagementApiTest.php
vite.config.js
```
