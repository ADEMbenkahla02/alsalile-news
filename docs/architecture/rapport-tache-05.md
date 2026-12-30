# Rapport T05 — validation et programmation des publications

## Résultat

Le workflow éditorial couvre les états `draft`, `submitted`, `in_review`, `corrections_requested`, `approved`, `scheduled`, `published`, `archived` et `rejected`. Les transitions passent par les policies, les services métier et des transactions avec verrouillage pour les décisions concurrentes.

| Transition | Autorisation | Résultat |
|---|---|---|
| `draft` / `corrections_requested` → `submitted` | Auteur journaliste, `articles.submit` | Nouvelle soumission auditée |
| `submitted` → `in_review` | Rédacteur en chef | Prise en charge depuis la file de validation |
| `submitted` / `in_review` → `approved` | Rédacteur en chef | Empreinte de la version approuvée enregistrée |
| `submitted` / `in_review` → `corrections_requested` / `rejected` | Rédacteur en chef, motif obligatoire | Motif conservé dans l’historique append-only |
| `approved` → `published` | Rédacteur en chef ou auteur avec délégation de publication T03 active | Publication immédiate auditée |
| `approved` → `scheduled` | Même règle de publication que T03 | Heure de saisie interprétée en `Africa/Tunis`, stockage UTC |
| `scheduled` → `published` | Job Laravel exécuté à échéance | Publication atomique et idempotente |
| `published` → `archived` | Rédacteur en chef avec `articles.delete` | Retrait des routes publiques, historique conservé |

Un article refusé ou en attente de corrections ne peut pas être publié. La modification d’un article programmé invalide son empreinte et le remet en revue. Si un changement externe rend l’empreinte obsolète avant l’exécution, le job annule la programmation, efface sa date et replace l’article en `submitted`.

## File, historique et exposition publique

- Le rédacteur en chef dispose de la file `/editorial/articles/review-queue` et de l’équivalent API `GET /api/v1/editorial/review-queue`.
- L’auteur journaliste peut consulter les actions et commentaires de ses articles dans `/editorial/articles/{article}/history` ou `GET /api/v1/articles/{article}/history`. Les articles d’un autre journaliste restent interdits.
- Les versions de contenu continuent d’utiliser `article_versions`; les soumissions, décisions, programmations, publications, archivages et corrections sont enregistrés dans `audit_logs`.
- Les routes publiques exigent le statut `published` ainsi qu’une date `published_at` non nulle et atteinte.
- La version du cache public est invalidée après correction, approbation, publication, programmation et archivage. Une publication planifiée obsolète invalide aussi le cache lorsqu’elle revient en revue.

## Queue et exploitation

Le scheduler Laravel exécute `articles:dispatch-scheduled` chaque minute dans `Africa/Tunis`. Cette commande ne publie pas elle-même: elle dispatch `App\Jobs\PublishScheduledArticle` sur la connexion configurée, `database` dans le projet. Le job implémente `ShouldQueue` et `ShouldBeUnique`, verrouille la ligne article et ne publie que si la date est échue et l’empreinte d’approbation toujours valide. Il dispose de cinq tentatives, avec reprise progressive `[30, 60, 120, 300]` secondes; l’échec terminal est audité.

En exploitation, exécuter un scheduler (`php artisan schedule:work` en développement, ou `schedule:run` chaque minute via cron) et un worker persistant (`php artisan queue:work database --queue=default --tries=5`). Les migrations existantes fournissent déjà `scheduled_at`, `jobs` et `failed_jobs`; aucune migration ni permission T03/T04 supplémentaire n’a été nécessaire.

## Checklist T05

- [x] Neuf états éditoriaux et transitions protégées.
- [x] File de validation du rédacteur en chef.
- [x] Commentaire obligatoire pour un refus ou une demande de corrections.
- [x] Historique d’actions et commentaires visible par l’auteur et le chef autorisés.
- [x] Reprise de revue après correction ou empreinte devenue obsolète.
- [x] Publication immédiate et publication planifiée via un vrai job Laravel.
- [x] Fuseau de saisie `Africa/Tunis`, conversion persistée en UTC.
- [x] Rejeu idempotent, unicité du job, verrou de base, tentatives et backoff.
- [x] Archivage soumis à `articles.delete`; refus et corrections non publiables.
- [x] Visibilité publique cohérente avec le statut et la date atteinte.
- [x] Invalidation du cache public sur les décisions et changements de visibilité.
- [x] Tests Feature ciblés exécutés: `ArticlePublicationWorkflowTest`, `ArticleApiTest`, `ArticleEditorWebTest`.
- [x] Suite complète: `php artisan test --compact` — 103 tests et 849 assertions réussis.
- [x] Pint: `vendor/bin/pint --dirty --format agent` — réussi.
- [x] `git diff --check` — réussi.
- [x] Build frontend: `npm.cmd run build` — réussi; Vite a signalé uniquement l’absence du paquet optionnel `fontaine` pour optimiser les replis de polices.
