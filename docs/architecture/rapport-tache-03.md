# Rapport de réalisation — Tâche 03

## Fonctionnalités

- Gestion des comptes journalistes (création, mise à jour, désactivation, réactivation et retrait par soft delete) par l'administrateur principal uniquement.
- Middleware vérifiant le statut actif sur toutes les routes API Sanctum privées et révocation des tokens lors d'une désactivation ou d'un retrait.
- Policies séparant le rédacteur en chef des journalistes; les opérations de revue et d'approbation sont réservées au rédacteur en chef.
- Création d'article avec auteur imposé depuis l'utilisateur authentifié et liste de rédaction paginée, filtrée par propriétaire pour un journaliste.
- Délégations de publication explicites, datées, révocables et limitées à une portée globale déclarée ou à des rubriques/catégories.
- Audit des mutations avec états précédents/résultants capturés autour de l'opération et secret fields filtrés.

## Provisionnement

`EditorialAccessSeeder` crée les rôles `journalist`, `editor-in-chief` et `admin` ainsi que leurs permissions. Le rôle journaliste obtient `articles.create`, `articles.update`, `articles.submit` et les permissions média existantes. Le rédacteur en chef conserve les pouvoirs éditoriaux de revue, publication, délégation, audit et catalogue. Seul le rôle `admin` reçoit `journalists.manage` et `users.manage`; les comptes administrateur ne sont pas créés par un seeder.

Commande dédiée: `php artisan db:seed --class=EditorialAccessSeeder`.

## Base de données et migrations

- `2026_12_24_150113_add_editorial_account_fields_to_users_table`: statut actif, date de retrait et soft delete.
- `2026_12_29_154738_add_admin_access_fields_to_users_table`: date de dernière connexion et indicateur de changement obligatoire du mot de passe.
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
- Les espaces `/admin/connect` et `/redacteur/connect` utilisent des guards de session distincts et un throttling par adresse e-mail et IP. Les comptes éditoriaux sont refusés à la connexion admin.
- La commande `admin:bootstrap` initialise au plus un administrateur et refuse toute base autre que le SQLite démo dédié ou la base MySQL éditoriale dédiée. Le mot de passe est demandé sans écho.
- La création et la réinitialisation d'un mot de passe utilisateur imposent son changement à la prochaine connexion web; les mots de passe temporaires ne peuvent pas obtenir de jeton API.
- Le journal masque récursivement les clés de mots de passe, tokens, secrets, clés API et en-têtes d'autorisation. Les mutations métier et leurs écritures d'audit sont dans la même transaction; une erreur d'audit annule la mutation.
- Les modèles, le builder Eloquent spécifique et les triggers de base bloquent les mutations courantes des journaux. Les DBA et le SQL brut avec privilèges permettant de neutraliser les protections restent une limite documentée.

## Résultats de validation

- `php artisan test --compact`: 95 tests réussis, 732 assertions, aucun échec après l'ajout des parcours d'administration.
- `vendor/bin/pint --test`: réussi.
- `php artisan route:list`: 94 routes au total; les routes API existantes sont conservées et les routes `/admin/*` et `/redacteur/connect` sont enregistrées.
- La suite utilise SQLite en mémoire via `phpunit.xml`; les migrations et le seeder éditorial ont été exercés dans cet environnement isolé.
- Aucun `migrate:fresh` ni migration n'a été exécuté sur une base persistante pour cette évolution; les tests utilisent SQLite `:memory:`.
- Vérification graphique des deux pages de connexion sur un serveur temporaire lié à `127.0.0.1:8006`, configuré avec SQLite `:memory:` : réponses HTTP 200 et aucune largeur excédentaire à 390 px ou 1440 px. Aucun formulaire n'a été soumis.
- La migration additive et la commande `admin:bootstrap` n'ont pas été appliquées à MySQL pendant cette session. Le bootstrap attend la saisie masquée du mot de passe opérateur; aucune donnée ni aucun mot de passe des comptes de démonstration existants n'a été modifié.
- Le test de régression de cache T02 utilise maintenant le rôle rédacteur en chef; un test distinct confirme qu'un rôle secondaire `articles.publish` est refusé sans délégation.

## Limites restantes

- Aucun compte rédacteur en chef n'est créé automatiquement; son attribution doit suivre un processus opérationnel sécurisé.
- Les migrations de triggers ont été exécutées dans le contexte de test SQLite; les branches MySQL/MariaDB, PostgreSQL et SQL Server doivent être validées sur leurs moteurs avant déploiement sur ces moteurs.
- La protection des journaux ne peut empêcher une action d'un administrateur de base de données ou du SQL brut privilégié. En MySQL/MariaDB et SQL Server, TRUNCATE contourne les triggers DML; le compte runtime doit donc ne pas avoir de privilèges DDL/TRUNCATE. Le builder Eloquent bloque aussi `truncate()`.
