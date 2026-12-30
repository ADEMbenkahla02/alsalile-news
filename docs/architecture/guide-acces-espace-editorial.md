# Guide d'accès à l'espace éditorial de démonstration

## Environnement isolé

La démo utilise un fichier d'environnement distinct, `.env.editorial-demo`, et la base MySQL dédiée `alsalile_news_editorial` sur `127.0.0.1:3306`. Les médias, sessions et cache utilisent des chemins séparés sous `storage/`, les journaux ont un fichier dédié, et le cookie de session possède un nom propre à la démo. La configuration `.env` et `database/database.sqlite` ne sont pas remplacées ni ciblées par les commandes ci-dessous. Le fichier SQLite `database/editorial-demo.sqlite` existant reste préservé mais n'est plus utilisé par la démo.

Les nouveaux médias sont enregistrés sur le disque privé configuré par `EDITORIAL_MEDIA_DISK`; le disque doit rester privé. L'espace éditorial sert ses fichiers après vérification des permissions, tandis que l'API ne sert un média qu'à travers un article publié auquel il est lié. Les anciens fichiers éventuellement présents sur un disque public ne sont pas déplacés automatiquement.

La génération WebP et AVIF est prise en charge par GD. Le fichier `php_gd.dll` existe dans l'installation XAMPP vérifiée et les deux encodeurs ont été testés sur un upload isolé. GD n'est toutefois pas chargé par défaut par le `php.ini` courant. Pour activer les variantes automatiquement, configurez le runtime PHP utilisé pour Laravel avec `extension=gd`, redémarrez ses processus, puis vérifiez :

```cmd
php -r "var_export([extension_loaded('gd'), function_exists('imagewebp'), function_exists('imageavif')]);"
```

Les variantes ne sont enregistrées que si l'encodeur correspondant réussit; l'original est conservé. Aucune configuration globale PHP n'a été modifiée pendant cette tâche.

`.env.editorial-demo` et les fichiers SQLite sont ignorés par Git. Le fichier d'environnement contient la clé d'application, le mot de passe MySQL local et les deux mots de passe démo; ne le partagez pas et ne le commitez pas. Les mots de passe ne sont volontairement pas écrits dans ce guide versionné. Pour les consulter localement dans CMD :

```cmd
findstr EDITORIAL_DEMO_ .env.editorial-demo
```

Le seeder `EditorialDemoSeeder` refuse de s'exécuter hors de l'environnement `editorial-demo` ou si la connexion ne pointe pas vers le SQLite démo historique ou la base MySQL dédiée avec l'hôte, le port et l'utilisateur applicatif prévus. Il provisionne les rôles existants, le catalogue, puis crée/met à jour uniquement les deux comptes démo. Les mots de passe viennent du fichier d'environnement et sont enregistrés avec le hash Laravel. Le seeder synchronise un rôle unique par compte et active/restaure ces comptes de démonstration.

## Installation ou reprovisionnement

Après avoir démarré MySQL dans XAMPP et vérifié la base dédiée comme décrit dans le [guide MySQL de l'environnement éditorial](./guide-mysql-editorial-demo.md), exécuter depuis la racine du dépôt dans CMD :

La migration additive `2026_12_29_154738_add_admin_access_fields_to_users_table` ajoute les champs requis par l'administration. Elle doit être appliquée à l'environnement de démonstration avant le premier bootstrap; elle n'a pas été exécutée sur une base persistante lors de l'implémentation.

```cmd
if not exist storage\framework\editorial-demo\sessions mkdir storage\framework\editorial-demo\sessions
if not exist storage\framework\editorial-demo\cache\data mkdir storage\framework\editorial-demo\cache\data
if not exist storage\framework\editorial-demo\cache\locks mkdir storage\framework\editorial-demo\cache\locks
php artisan migrate:status --env=editorial-demo --database=mysql
php artisan migrate --env=editorial-demo --force
php artisan db:seed --env=editorial-demo --class="Database\Seeders\EditorialDemoSeeder" --force
php artisan admin:bootstrap --env=editorial-demo
php artisan storage:link --env=editorial-demo
```

Le seeder peut être relancé sans créer de comptes ou de rubriques en double. `admin:bootstrap` demande le nom, l'adresse e-mail et un mot de passe d'au moins 6 caractères (avec majuscule, minuscule, chiffre et symbole) sans afficher ce dernier; il refuse l'environnement ou la base non dédiée, une adresse déjà utilisée et toute seconde création d'administrateur. Les mots de passe temporaires créés ou réinitialisés dans le panneau utilisateur conservent leurs propres règles plus strictes. Pour réinitialiser le mot de passe d'un compte existant, passer par le panneau admin. `storage:link` crée le lien `public/editorial-demo-storage` vers le répertoire média de démonstration; il ne faut pas utiliser `--force`. Ne pas utiliser `migrate:fresh`, `db:wipe`, un rollback ni `DatabaseSeeder` pour préparer cette démo.

## Démarrage

L'environnement de démonstration utilise exclusivement les ports 8001 et 5174. Ne pas arrêter ni réutiliser un processus déjà actif sur les ports 8000 ou 5173; la démo possède son fichier hot Vite dédié.

**Fenêtre CMD 1 — Laravel :**

```cmd
php artisan serve --env=editorial-demo --host=127.0.0.1 --port=8001
```

**Fenêtre CMD 2 — Vite :**

```cmd
npm.cmd run dev -- --mode editorial-demo --host 127.0.0.1 --port 5174 --strictPort
```

Ouvrir ensuite `http://127.0.0.1:8001/redacteur/connect` pour les comptes éditoriaux ou `http://127.0.0.1:8001/admin/connect` pour l'administrateur.

## Interfaces

| Écran | URL |
| --- | --- |
| Connexion administrateur | `http://127.0.0.1:8001/admin/connect` |
| Tableau de bord administrateur | `http://127.0.0.1:8001/admin` |
| Gestion des utilisateurs | `http://127.0.0.1:8001/admin/users` |
| Connexion éditoriale | `http://127.0.0.1:8001/redacteur/connect` |
| Tableau de bord éditorial | `http://127.0.0.1:8001/editorial` |
| Liste, recherche et filtres d'articles | `http://127.0.0.1:8001/editorial/articles` |
| Création d'article | `http://127.0.0.1:8001/editorial/articles/create` |
| Modification, historique et restauration | `http://127.0.0.1:8001/editorial/articles/{id}/edit` |
| Aperçu privé avant soumission | `http://127.0.0.1:8001/editorial/articles/{id}/preview` |
| Médiathèque | `http://127.0.0.1:8001/editorial/media` |
| Rubriques et sous-rubriques | `http://127.0.0.1:8001/editorial/sections` |

## Comptes de démonstration

| Adresse e-mail | Rôle | État |
| --- | --- | --- |
| `journalist.demo@example.com` | `journalist` | Actif |
| `editor.demo@example.com` | `editor-in-chief` | Actif |
| `admin.demo@example.com` | `admin` | À créer avec `admin:bootstrap` |

Les mots de passe forts et distincts sont générés par l'environnement local et restent uniquement dans `.env.editorial-demo`, ignoré par Git. Les afficher localement avec la commande `findstr` ci-dessus.

## Permissions

Le rôle `journalist` reçoit :

- `articles.create`, `articles.update`, `articles.submit`
- `media.read`, `media.create`, `media.update`

Il ne reçoit pas les permissions de revue, publication, administration du catalogue, gestion des journalistes, délégations ou consultation des audits. Les règles T03 continuent de limiter le journaliste à ses articles et à ses médias; les articles publiés ne sont pas modifiables par leur propriétaire, et la publication par délégation reste soumise à une délégation active et à l'approbation.

Le rôle `editor-in-chief` reçoit :

- `articles.create`, `articles.update`, `articles.delete`, `articles.submit`
- `articles.publish`, `articles.review`
- `delegations.manage`, `audit.view`, `catalog.manage`
- `media.read`, `media.create`, `media.update`

Une modification éditoriale d'un article publié invalide son approbation et le renvoie à la revue; il redevient public uniquement après approbation puis publication selon les permissions T03. L'application utilise une seule ligne courante par article : l'ancienne version publique n'est pas conservée en parallèle pendant cette revue.

Le rôle `admin` reçoit uniquement `journalists.manage` et `users.manage` pour le panneau de comptes et les routes API de gestion des journalistes. Il n'obtient pas les permissions d'article, de revue, de publication, de délégation ou de catalogue. Les mots de passe temporaires créés ou réinitialisés dans le panneau sont changés obligatoirement avant l'accès éditorial; l'API refuse aussi ces mots de passe tant qu'ils sont temporaires.

Le catalogue actuel contient 12 rubriques et 24 sous-rubriques traduites en français, arabe et anglais. Ces intitulés proviennent du seeder du projet et ne sont pas certifiés comme nomenclature officielle par le cahier des charges.

## Vérifications réalisées

- Les 26 migrations ont été appliquées à `alsalile_news_editorial` sur MariaDB 10.11.20; aucun seeder général n'a créé un compte supplémentaire. Les anciennes bases SQLite n'ont pas été ciblées.
- Le seeder démo a été exécuté sur la nouvelle base MySQL : les deux comptes sont uniques et actifs, chacun avec son rôle et les permissions attendues. La mise à jour est idempotente via `updateOrCreate` et `sync`.
- Schéma vérifié sur MariaDB 10.11.20 : 26 migrations, 35 tables InnoDB en `utf8mb4_unicode_ci`, 35 clés étrangères, 101 index et deux déclencheurs d'immutabilité d'audit.
- Vérification HTTP réelle sur un serveur temporaire lié à `127.0.0.1:8004` et connecté à MySQL : les deux comptes atteignent le tableau de bord, la création d'article et la médiathèque (`200`); le journaliste reçoit `403` pour le catalogue et le rédacteur en chef `200`. Les sessions de test ont été déconnectées; le serveur temporaire a été arrêté. Le processus qui était déjà présent sur 8001 n'a pas été utilisé pendant cette vérification.
- Tests Feature : permissions exactes des deux rôles, refus d'un utilisateur sans rôle éditorial et refus d'un compte désactivé. La suite existante couvre également les frontières d'autorisation T02/T03/T04.
- `php artisan test --compact` : 83 tests et 625 assertions réussis sur SQLite `:memory:`.
- Test HTTP d'upload avec GD chargé explicitement (`php -d extension=php_gd.dll vendor/bin/phpunit --filter=test_media_upload_requires_permission_and_stores_file tests/Feature/CatalogAndMediaApiTest.php`) : 1 test, 13 assertions. Original, WebP et AVIF vérifiés.
- `vendor/bin/pint --test` et `git diff --check` : réussis.
- `npm.cmd run build` : réussi; Vite signale seulement l'absence du paquet optionnel `fontaine` pour l'optimisation des replis de polices.
- Vérification graphique authentifiée antérieure sur un serveur temporaire, une SQLite sous `%TEMP%` et un disque d'essai indépendant : l'asset vidéo source n'a pas été modifié. Ce parcours n'a pas utilisé la nouvelle base MySQL.
- Les commandes `db:show`/`db:table` ont été exécutées avec `php -d extension=php_intl.dll` car l'extension `intl` existe mais n'est pas chargée par défaut par le PHP CLI. Aucune configuration globale PHP n'a été modifiée.
- `php_gd.dll` est présent. Avec GD chargé explicitement, `imagewebp` et `imageavif` ont été détectées; un upload HTTP isolé a conservé l'original et créé les deux variantes. Le `php.ini` courant ne charge toutefois pas GD par défaut : activer `extension=gd` dans le runtime de production si la génération automatique est souhaitée, puis contrôler les fonctions avec la commande ci-dessus. Sans GD ou sans encodeur, l'application conserve l'original et n'annonce pas de dérivé absent.
- **Incident de session anonyme documenté :** l'audit précédent a confirmé qu'une requête `HEAD /` vers l'instance préexistante sur le port 8000 a correspondu à une nouvelle entrée dans `database/database.sqlite` (agent `curl/8.23.0`, adresse locale `127.0.0.1`, `user_id` nul, activité à 17:06:08 UTC). Aucune sauvegarde antérieure comparable n'a été trouvée; l'origine au-delà de cette correspondance n'est pas démontrable. Aucune ligne n'a été supprimée, aucune restauration n'a été effectuée et la session reste en place. Ne pas modifier la base pour cet incident sans preuve et décision explicite.
