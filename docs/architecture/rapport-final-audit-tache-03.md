# Rapport final — Audit et finalisation de la Tâche 03

## Résumé exécutif

Les deux défauts prioritaires identifiés ont été corrigés. Un journaliste ne peut pas modifier un article déjà approuvé; une modification éditoriale invalide l'empreinte d'approbation et replace un article soumis, approuvé ou rejeté à `submitted`. Toute publication vérifie le statut et l'empreinte de la version courante. Les réponses publiques des articles ne retournent pour l'auteur que son identifiant de signature et son nom.

Les tests HTTP essentiels sur les délégations, l'approbation, la confidentialité publique, l'audit et la réexécution du seeder passent. Les migrations et triggers ont été testés sur SQLite en mémoire, avec rollback et réapplication. Les autres moteurs n'ont pas été validés localement; aucune compatibilité n'est affirmée pour eux.

## Problèmes précédemment détectés et corrections

### Modification après approbation

- `ArticlePolicy` refuse à un journaliste la modification d'un article approuvé.
- `Article` calcule une empreinte sur les champs éditoriaux et les associations de tags et médias. Les modifications Eloquent invalident cette empreinte; les changements faits par requête directe sont détectés au moment de publier par comparaison avec le contenu courant.
- La publication exige le statut `approved` et une empreinte identique à la version approuvée. Le rédacteur en chef peut publier sans délégation, mais pas sans approbation courante.
- La mise à jour et l'approbation relisent la ligne sous verrou transactionnel. Une approbation ne peut pas être créée directement par `Article::create()` et la création directe au statut `published` est refusée.
- Les articles déjà approuvés avant l'ajout de l'empreinte ont une empreinte nulle et doivent être réapprouvés avant publication.

### Données personnelles de l'auteur

Les routes publiques `GET /api/v1/articles` et `GET /api/v1/articles/{article}` utilisent des ressources publiques dédiées. Elles exposent uniquement `author.id` et `author.name`; `email`, `is_active`, `removed_at` et `deleted_at` ne sont pas inclus. Le nom de signature reste accessible même si le compte auteur est retiré.

## Fichiers modifiés et ajoutés

### Contrôleurs, modèles et autorisation

- `app/Http/Controllers/Api/V1/ArticleController.php`
- `app/Http/Controllers/Api/V1/AuthController.php`
- `app/Http/Controllers/Api/V1/AuditLogController.php`
- `app/Http/Controllers/Api/V1/JournalistController.php`
- `app/Http/Controllers/Api/V1/PublicationDelegationController.php`
- `app/Http/Middleware/EnsureUserIsActive.php`
- `app/Http/Resources/PublicArticleAuthorResource.php`
- `app/Http/Resources/PublicArticleResource.php`
- `app/Models/Article.php`
- `app/Models/AuditLog.php`
- `app/Models/Builders/ImmutableAuditLogBuilder.php`
- `app/Models/PublicationDelegation.php`
- `app/Models/User.php`
- `app/Policies/ArticlePolicy.php`
- `app/Providers/AppServiceProvider.php`
- `bootstrap/app.php`
- `app/Services/AuditLogger.php`
- `app/Services/EditorialAccessProvisioner.php`
- `app/Services/PublicationDelegationService.php`

### Routes, données et migrations

- `routes/api.php`
- `database/factories/UserFactory.php`
- `database/seeders/DatabaseSeeder.php`
- `database/seeders/EditorialAccessSeeder.php`
- `database/migrations/2026_12_24_150113_add_editorial_account_fields_to_users_table.php`
- `database/migrations/2026_12_24_150114_create_publication_delegations_table.php`
- `database/migrations/2026_12_24_150115_create_audit_logs_table.php`
- `database/migrations/2026_12_24_161000_protect_audit_logs_from_mutation.php`
- `database/migrations/2026_12_24_172127_add_approved_content_hash_to_articles_table.php`

### Tests et documentation

- `tests/Feature/ArticleApiTest.php`
- `tests/Feature/EditorialSecurityApiTest.php`
- `README.md`
- `docs/api/v1.md`
- `docs/architecture/matrice-des-droits.md`
- `docs/architecture/schema-bdd.md`
- `docs/architecture/rapport-tache-03.md` (rapport de réalisation antérieur conservé)
- `docs/architecture/rapport-final-audit-tache-03.md`

## Tests ajoutés ou renforcés

- Blocage HTTP de la modification d'un article approuvé par son journaliste.
- Modification par le rédacteur en chef, invalidation de l'approbation et refus de publication avant une nouvelle revue; publication permise après réapprobation et délégation active du journaliste.
- Refus des écritures Eloquent directes qui tentent de créer ou publier un article sans passer par le flux éditorial.
- Délégations limitées à une catégorie, à une rubrique et à la combinaison des deux; refus hors périmètre.
- Dates exactes de début et d'expiration, tentative de révocation par un journaliste et refus d'une délégation révoquée.
- Confidentialité de l'auteur dans les réponses publiques de liste et de détail, y compris pour un auteur retiré.
- Filtres de dates, dates invalides et inversées, pagination et valeurs de pagination invalides sur les vrais endpoints HTTP.
- Immutabilité des journaux par modèle, Eloquent Builder, Query Builder, `truncate`, routes HTTP et suppression de l'acteur; valeurs d'audit et atomicité également vérifiées.
- Réexécution du seeder sans doublons, sans effacer des données métier ni des permissions personnalisées, et avec les permissions attendues.

## Résultats réellement exécutés

| Vérification | Résultat |
|---|---|
| Tests ciblés `ArticleApiTest.php` et `EditorialSecurityApiTest.php` | 38 réussis, 245 assertions |
| Suite complète `php artisan test --compact` | 47 réussis, 280 assertions, aucun échec |
| `vendor/bin/pint --dirty --format agent` | Exécuté |
| `vendor/bin/pint --test --format agent` | Réussi |
| `git diff --check` | Réussi |
| `php artisan route:list --path=api` | 37 routes API lors de la vérification |
| Migrations fraîches SQLite `:memory:` | Réussies; colonne d'empreinte présente et 2 triggers d'audit créés |
| Rollback de 2 migrations puis réapplication SQLite `:memory:` | Réussis; colonne et triggers absents après rollback, restaurés après réapplication |
| Tests de base de données | `phpunit.xml` configure SQLite `:memory:`; aucune migration ni modification n'a visé la base de développement |

Un run ciblé intermédiaire a échoué sur 19 des 38 tests, car le builder Eloquent d'essai bloquait également les sauvegardes de modèles normales. Cette implémentation a été retirée; le run ciblé final (38/38) et la suite complète ci-dessus passent.

## Compatibilité des moteurs et limites restantes

- **SQLite :** migrations, création/rollback/réapplication des triggers et tests exécutés avec une base mémoire.
- **MySQL/MariaDB :** le pilote PDO MySQL est disponible, mais aucune connexion de test isolée n'était configurée; la branche de migration n'a pas été exécutée.
- **PostgreSQL et SQL Server :** pilotes PDO absents dans l'environnement; les branches correspondantes n'ont pas été exécutées.
- Le résultat de compatibilité ci-dessus ne vaut donc que pour SQLite. Avant un déploiement sur un autre moteur, exécuter les migrations et tests d'immutabilité sur une instance isolée de ce moteur.
- Les triggers d'audit ne protègent pas contre un administrateur capable de modifier les privilèges ou le schéma.
- Les articles préexistants au statut `approved` doivent repasser par la revue éditoriale avant publication, car aucune empreinte rétroactive n'est générée par la migration.

## Verdict

**PRÊT POUR LIVRAISON sur SQLite, moteur effectivement testé.** Les correctifs prioritaires, les tests HTTP ciblés, la suite complète, Pint, les migrations et les triggers SQLite sont validés. Ce verdict ne confirme pas la compatibilité des branches MySQL/MariaDB, PostgreSQL ou SQL Server; si l'un de ces moteurs est la cible de déploiement, sa validation isolée reste un préalable.
