# Guide MySQL — environnement éditorial de démonstration

## Périmètre et isolation

L'environnement `editorial-demo` utilise MySQL/MariaDB sur `127.0.0.1:3306`, dans la base dédiée `alsalile_news_editorial`. Le fichier local `.env.editorial-demo` configure cette connexion; il est ignoré par Git. Le `.env` principal continue d'utiliser SQLite, et les tests PHPUnit restent configurés avec SQLite `:memory:`.

La base SQLite existante `database/editorial-demo.sqlite` est conservée mais n'est plus la base active de l'environnement éditorial. `database/database.sqlite` n'est pas ciblée. Le seeder T04 accepte uniquement l'environnement `editorial-demo` avec la base SQLite historique isolée ou la nouvelle connexion MySQL de démonstration (base, hôte, port et utilisateur applicatif exacts).

Sur cette installation, le serveur XAMPP est MariaDB 10.11.20, `pdo_mysql` est chargé, et le schéma utilise InnoDB et `utf8mb4_unicode_ci`. Le compte Laravel `alsalile_news_editorial_app` est limité à `alsalile_news_editorial.*` et à l'hôte `127.0.0.1`. Son mot de passe est conservé uniquement dans `.env.editorial-demo`.

**Avertissement XAMPP :** lors de cette configuration, MariaDB écoutait sur `0.0.0.0` et `::`, et le compte administrateur local `root` acceptait une connexion sans mot de passe. Le compte applicatif limité ne corrige pas ce risque global. Pour un poste connecté à un réseau, configurez un mot de passe root et limitez l'écoute MySQL à l'interface locale dans la configuration XAMPP, puis redémarrez MySQL. Ces réglages XAMPP n'ont pas été modifiés par cette tâche. Ne réutilisez pas cette configuration pour la production.

## Démarrer XAMPP et ouvrir phpMyAdmin

1. Ouvrir le panneau de contrôle XAMPP.
2. Démarrer **Apache** et **MySQL**.
3. Cliquer sur **Admin** à côté de MySQL pour ouvrir phpMyAdmin. Avec Apache sur son port par défaut, phpMyAdmin est généralement accessible à `http://127.0.0.1/phpmyadmin`.
4. Vérifier que le port MySQL est `3306`. Dans un terminal CMD :

```cmd
C:\xampp\mysql\bin\mysql.exe --protocol=TCP --host=127.0.0.1 --port=3306 --user=root --execute="SELECT VERSION();"
```

Cette commande de diagnostic ne crée ni ne modifie de données. Le compte `root` ne devrait pas rester sans mot de passe sur une machine exposée à un réseau.

Vérifier la présence de l'extension PDO MySQL utilisée par PHP :

```cmd
php -m | findstr /I "PDO pdo_mysql"
```

## Vérifier ou créer la base

Dans phpMyAdmin, rechercher `alsalile_news_editorial`. Pour une installation neuve où cette base est absente, la créer avec le jeu de caractères `utf8mb4` et l'interclassement `utf8mb4_unicode_ci`. Exemple dans l'onglet SQL :

```sql
CREATE DATABASE alsalile_news_editorial
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;
```

Ne pas supprimer, vider ou réinitialiser une base existante. Si le nom est déjà présent, inspecter ses tables et son contenu avant toute action; ce guide ne fournit aucune commande destructive.

Créer un utilisateur applicatif distinct du compte administrateur, si celui-ci n'existe pas. Générer localement un mot de passe aléatoire et le saisir directement dans l'outil d'administration, sans le mettre dans Git ni le transmettre dans un ticket ou une conversation :

```sql
CREATE USER 'alsalile_news_editorial_app'@'127.0.0.1'
    IDENTIFIED BY '<mot-de-passe-fort-généré-localement>';
GRANT ALL PRIVILEGES ON alsalile_news_editorial.*
    TO 'alsalile_news_editorial_app'@'127.0.0.1';
```

Le marqueur entre chevrons est un exemple à remplacer; ce n'est pas un mot de passe à utiliser. Les privilèges sont accordés à cette seule base, pas globalement. Sur ce poste, la base et cet utilisateur à accès local ont déjà été créés. Le secret actuellement valide est stocké dans le fichier local ignoré.

## Configuration Laravel

Le `.env` principal n'est pas utilisé pour ces commandes et reste inchangé. Le fichier `.env.editorial-demo` doit garder les identifiants éditoriaux existants et contenir les paramètres suivants :

```dotenv
APP_ENV=editorial-demo
APP_URL=http://127.0.0.1:8001
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=alsalile_news_editorial
DB_USERNAME=alsalile_news_editorial_app
DB_PASSWORD=<secret-local-non-versionné>
DB_URL=
DB_CHARSET=utf8mb4
DB_COLLATION=utf8mb4_unicode_ci
```

Remplacer `DB_PASSWORD` par le secret généré localement. Ne pas copier ces secrets dans `.env`, `.env.example` ou un fichier suivi par Git. `.env.editorial-demo` est ignoré par Git.

Pour vérifier la configuration effective sans afficher le mot de passe :

```cmd
php artisan config:show database.default --env=editorial-demo
php artisan db:show --database=mysql --env=editorial-demo
```

Sur le PHP XAMPP vérifié, `php_intl.dll` existe mais l'extension `intl` n'est pas chargée par défaut. Si `db:show` ou `db:table` signale qu'`intl` manque, le diagnostic peut être exécuté ponctuellement sans éditer `php.ini` :

```cmd
php -d extension=php_intl.dll artisan db:show --database=mysql --env=editorial-demo
```

## Migrations et comptes de démonstration

`migrate` applique les migrations en attente et ne réinitialise pas le schéma. Les 26 migrations du dépôt créent le schéma complet du projet (T02/T03/T04), et non uniquement les tables éditoriales. Ne jamais utiliser `migrate:fresh`, `db:wipe`, un rollback ou `DatabaseSeeder` pour préparer cet environnement.

```cmd
php artisan migrate:status --env=editorial-demo --database=mysql
php artisan migrate --env=editorial-demo --force
php artisan db:seed --class="Database\Seeders\EditorialDemoSeeder" --env=editorial-demo --force
```

`EditorialDemoSeeder` utilise `EditorialAccessProvisioner`, puis crée ou met à jour uniquement les deux comptes démo et synchronise leur rôle unique. Il lit leurs mots de passe dans `.env.editorial-demo`, les hache via Laravel et est relançable sans doublons. Les mots de passe de démonstration de ce poste sont déjà présents dans le fichier local; ils n'ont pas été affichés ni renouvelés durant le passage à MySQL.

Pour récupérer les identifiants **localement** dans une fenêtre CMD, sans les copier dans un fichier versionné :

```cmd
findstr EDITORIAL_DEMO_JOURNALIST_PASSWORD .env.editorial-demo
findstr EDITORIAL_DEMO_EDITOR_PASSWORD .env.editorial-demo
```

Les comptes sont `journalist.demo@example.com` (`journalist`) et `editor.demo@example.com` (`editor-in-chief`). Les permissions proviennent du provisionneur existant :

- Journaliste : `articles.create`, `articles.update`, `articles.submit`, `media.read`, `media.create`, `media.update`.
- Rédacteur en chef : permissions éditoriales, dont `articles.review`, `articles.publish`, `catalog.manage`, `delegations.manage` et `audit.view`.
- Administrateur : `users.manage` et `journalists.manage`, sans permission d'article, de revue ou de publication.

Le journaliste reste limité à ses articles et médias; les fonctions de revue et de catalogue lui sont refusées. La publication par délégation reste soumise aux règles T03. Les brouillons et aperçus privés demeurent protégés par les autorisations existantes.

## Démarrer l'espace éditorial

Depuis la racine du dépôt, démarrer Laravel sur l'interface locale :

```cmd
php artisan serve --env=editorial-demo --host=127.0.0.1 --port=8001
```

La page d'accueil publique est `http://127.0.0.1:8001`; elle présente uniquement les articles publiés et propose des filtres par rubrique. Les connexions sont séparées : `http://127.0.0.1:8001/redacteur/connect` pour les rôles éditoriaux et `http://127.0.0.1:8001/admin/connect` pour l'administrateur. Pour créer le premier administrateur, utiliser `php artisan admin:bootstrap --env=editorial-demo`; la commande ne fonctionne que sur la base de démo dédiée et demande le mot de passe sans l'afficher. Pour le rechargement à chaud des ressources frontend, démarrer Vite dans une autre fenêtre :

```cmd
npm.cmd run dev -- --mode editorial-demo --host 127.0.0.1 --port 5174 --strictPort
```

Ne pas arrêter ni réutiliser un processus déjà actif sur le port 8000. Le fichier `.env` principal continue de déclarer ce port pour l'environnement local; l'environnement démo garde son URL et ses ports séparés.

## État vérifié sur ce poste

- Les mesures ci-dessous décrivent la vérification MySQL antérieure à l'ajout de l'administration. La migration additive `2026_12_29_154738_add_admin_access_fields_to_users_table` n'a pas encore été exécutée sur cette base; elle doit l'être avant le bootstrap administrateur.
- La base était absente avant l'opération; elle a été créée sans toucher aux bases SQLite.
- Les **26 migrations** sont enregistrées. `db:show` a confirmé **35 tables**, InnoDB et `utf8mb4_unicode_ci`; l'inspection a relevé 35 clés étrangères, 101 index et les 2 déclencheurs d'immutabilité des journaux d'audit.
- Le catalogue démo contient 12 rubriques et 24 sous-rubriques. Les deux comptes étaient actifs, avec respectivement les rôles `journalist` et `editor-in-chief`, lors du contrôle précédent. Le provisionneur mis à jour transfère `journalists.manage` au rôle `admin`; exécuter la migration puis `admin:bootstrap` pour appliquer cette évolution.
- Parcours HTTP sur un serveur temporaire lié à `127.0.0.1:8004` : les deux comptes ont atteint le tableau de bord, la création et la médiathèque (`200`); le journaliste a reçu `403` pour le catalogue et le rédacteur en chef `200`. Le serveur temporaire a ensuite été arrêté. Le processus préexistant sur 8001 n'a pas été utilisé pendant ce contrôle.
- Les Feature tests utilisent SQLite `:memory:` et couvrent notamment les rôles, autorisations, délégations et confidentialité des brouillons.

