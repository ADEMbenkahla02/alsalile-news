# Rapport d’implémentation — Tâche 02

## Vérifications exécutées
- Sanctum installé : v4.5.0; la migration fournie par `vendor/laravel/sanctum` a été copiée vers `database/migrations/2026_12_24_160000_create_personal_access_tokens_table.php` et migrée sur `database/task02_test.sqlite`.
- Les tests utilisent SQLite en mémoire (`phpunit.xml`), jamais `database/database.sqlite`.
- Tests d’authentification : 3 tests, 11 assertions réussis.
- Tests articles : 3 tests, 12 assertions réussis.
- Suite après corrections : 8 tests, 25 assertions réussis.
- `php artisan route:list --path=api` expose 22 routes API v1.
- `php artisan storage:link` a créé le lien public vers `storage/app/public`.
- Pint a terminé avec résultat `fixed` sur les fichiers ciblés.
- Suite finale relancée après les derniers tests : **13 tests réussis, 47 assertions**, aucun échec.
- Tests ajoutés couvrent le cycle Sanctum, articles publics/drafts, création/soumission journaliste, refus de publication sans droit, demande de corrections/rejet, publication par rôle autorisé, invalidation ciblée du cache, upload sur `Storage::fake`, éditions et catalogues sport/compétitions/matchs/classements.
- L’entrée `unrelated:sentinel` est conservée après l’invalidation d’articles; la version `articles:cache-version` est incrémentée.
- Un test vérifie `PRAGMA foreign_keys = 1` et confirme qu’une catégorie orpheline est rejetée par SQLite.
- `php artisan route:list --path=api` affiche 23 routes après ajout de `request-corrections`.
- `public/storage` existe après `storage:link`. `.env` figure dans `.gitignore`; `git check-ignore` n’a pas pu être exécuté car le dossier n’est pas un dépôt Git.
- Le Job `ProcessMediaUpload` a été exécuté réellement avec `dispatchSync` dans le test upload et a recalculé la taille depuis `Storage::fake`.
- Les tests média refusent le type `text/plain` et un PDF de 20 481 Ko (limite 20 480 Ko), puis acceptent le PNG valide et vérifient sa présence sur le disque fake.
- Simulation d’installation propre réussie dans `.tmp/clean-install-check` : `composer install`, `.env` copié, `key:generate`, nouvelle SQLite, migrations, `storage:link`, `npm ci`, `npm run build`, 23 routes API et serveur local `/up` répondant HTTP 200 après création des répertoires runtime.

## Endpoints présents
Authentification login/logout/me; articles CRUD, submit/approve/reject/publish; sections; médias; éditions; sports, compétitions, matchs et standings. La documentation de base est dans `docs/api/v1.md`.

## Limites restantes
Il n’y a pas eu de deuxième machine physique; la simulation isolée dans un répertoire neuf a validé installation, build, migrations et démarrage HTTP. L’endpoint de récupération publique du fichier média n’est pas implémenté; les chemins sont fournis à l’interface via le disque public. Les pages d’édition sont vérifiées dans la réponse de catalogue avec pages eager-loaded, sans scénario de page introuvable dédié. Le dossier ne contient pas `.git`; `.env` est explicitement dans `.gitignore` et aucun secret n’a été ajouté.

## Reproduction locale Windows
Prérequis : PHP 8.3+, Composer, Node.js/npm. Depuis PowerShell à la racine : `composer install`, `Copy-Item .env.example .env` si absent, `php artisan key:generate`, définir `DB_CONNECTION=sqlite` et créer `database/database.sqlite`, `php artisan migrate`, `php artisan storage:link`, `npm ci`, `npm run build`, `php artisan serve`. Pour les jobs : `php artisan queue:work`. Pour tests isolés : `php artisan test` (SQLite mémoire défini dans `phpunit.xml`). Ne pas exécuter `migrate:fresh` sur la base de développement.
