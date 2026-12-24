# Rapport de réalisation — Tâche 03

## Fonctionnalités

- Gestion des comptes journalistes (création, mise à jour, désactivation, réactivation et retrait par soft delete).
- Middleware vérifiant le statut actif sur toutes les routes API Sanctum privées et révocation des tokens lors d'une désactivation ou d'un retrait.
- Policies séparant le rédacteur en chef des journalistes; les opérations de revue et d'approbation sont réservées au rédacteur en chef.
- Création d'article avec auteur imposé depuis l'utilisateur authentifié et liste de rédaction paginée, filtrée par propriétaire pour un journaliste.
- Délégations de publication explicites, datées, révocables et limitées à une portée globale déclarée ou à des rubriques/catégories.
- Audit des mutations avec états précédents/résultants capturés autour de l'opération et secret fields filtrés.

## Provisionnement

`EditorialAccessSeeder` crée les rôles `journalist` et `editor-in-chief` ainsi que leurs permissions. Le rôle journaliste obtient `articles.create`, `articles.update`, `articles.submit` et les permissions média existantes. Les permissions `articles.publish`, `articles.review`, `journalists.manage`, `delegations.manage` et `audit.view` sont retirées du rôle journaliste et ne lui sont jamais attribuées par le provisionneur. Un compte rédacteur en chef doit être affecté au rôle par le processus administratif contrôlé du déploiement; aucun compte ou mot de passe par défaut n'est créé.

Commande dédiée: `php artisan db:seed --class=EditorialAccessSeeder`.

## Base de données et migrations

- `2026_12_24_150113_add_editorial_account_fields_to_users_table`: statut actif, date de retrait et soft delete.
- `2026_12_24_150114_create_publication_delegations_table`: bénéficiaire, accordeur, révocateur, portée et dates.
- `2026_12_24_150115_create_audit_logs_table`: acteur historique, action, objet, détails et valeurs avant/après.
- `2026_12_24_161000_protect_audit_logs_from_mutation`: triggers empêchant UPDATE/DELETE sur les pilotes SQLite, MySQL/MariaDB, PostgreSQL et SQL Server.

Les articles gardent leur `author_id` avec une contrainte `restrictOnDelete`; les comptes sont retirés par soft delete et la relation `Article::author()` inclut les comptes retirés afin de conserver la signature. Les triggers ne sont pas une garantie contre un administrateur capable de modifier le schéma ou les privilèges. MySQL et SQL Server ne permettent pas aux triggers DML présentés d'intercepter un TRUNCATE; l'application bloque le truncate via son builder Eloquent, mais le compte DB de runtime doit ne pas avoir de privilèges DDL/TRUNCATE pour une garantie contre du SQL brut privilégié.

## Routes API principales ajoutées

- `GET /api/v1/editorial/articles`
- `GET /api/v1/articles/{article}/management`
- Gestion `/api/v1/journalists`, dont actions `deactivate` et `reactivate`
- `GET|POST /api/v1/publication-delegations`, et action `revoke`
- `GET /api/v1/audit-logs` et `GET /api/v1/audit-logs/{auditLog}`

Voir [la référence API v1](../api/v1.md) et [la matrice des droits](matrice-des-droits.md) pour les filtres et schémas.

## Contrôles de sécurité

- Un rôle secondaire ayant `articles.publish` ne contourne pas l'exigence de délégation; seul le rédacteur en chef publie librement.
- Un journaliste actif doit être journaliste, propriétaire de l'article et avoir une délégation active correspondante. Une délégation globale doit déclarer `global: true`; une portée restreinte exige au moins une liste non vide de rubriques/catégories. Si les deux filtres sont définis, les deux s'appliquent.
- L'approbation, le rejet et les demandes de correction sont réservés au rédacteur en chef. La publication déléguée ne permet pas de publier un article encore soumis sans approbation.
- Le journal masque récursivement les clés de mots de passe, tokens, secrets, clés API et en-têtes d'autorisation. Les mutations métier et leurs écritures d'audit sont dans la même transaction; une erreur d'audit annule la mutation.
- Les modèles, le builder Eloquent spécifique et les triggers de base bloquent les mutations courantes des journaux. Les DBA et le SQL brut avec privilèges permettant de neutraliser les protections restent une limite documentée.

## Résultats de validation

- `php artisan test --compact`: 35 tests réussis, 155 assertions, aucun échec.
- `vendor/bin/pint --test`: réussi.
- `php artisan route:list --path=api`: 37 routes API.
- La suite utilise SQLite en mémoire via `phpunit.xml`; les migrations et le seeder éditorial ont été exercés dans cet environnement isolé.
- Aucun `migrate:fresh` ni migration n'a été exécuté sur la base de développement.
- Le test de régression de cache T02 utilise maintenant le rôle rédacteur en chef; un test distinct confirme qu'un rôle secondaire `articles.publish` est refusé sans délégation.

## Limites restantes

- Aucun compte rédacteur en chef n'est créé automatiquement; son attribution doit suivre un processus opérationnel sécurisé.
- Les migrations de triggers ont été exécutées dans le contexte de test SQLite; les branches MySQL/MariaDB, PostgreSQL et SQL Server doivent être validées sur leurs moteurs avant déploiement sur ces moteurs.
- La protection des journaux ne peut empêcher une action d'un administrateur de base de données ou du SQL brut privilégié. En MySQL/MariaDB et SQL Server, TRUNCATE contourne les triggers DML; le compte runtime doit donc ne pas avoir de privilèges DDL/TRUNCATE. Le builder Eloquent bloque aussi `truncate()`.
