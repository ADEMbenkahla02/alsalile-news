# AL SALIL NEWS

Laravel 13 API and editorial foundation for the multilingual AL SALIL NEWS platform.

## Windows setup

Prerequisites: PHP 8.3+ with `pdo_sqlite`, Composer 2, Node.js LTS and npm. From PowerShell:

```powershell
cd C:\LaravelProjects\alsalile-news
composer install
if (!(Test-Path .env)) { Copy-Item .env.example .env }
php artisan key:generate
New-Item -ItemType File -Force database\database.sqlite
New-Item -ItemType Directory -Force storage\app\public,storage\framework\cache\data,storage\framework\sessions,storage\framework\views,storage\logs,bootstrap\cache | Out-Null
```

Set `DB_CONNECTION=sqlite` in the local, untracked `.env`. Keep `DB_DATABASE` empty so Laravel uses `database/database.sqlite`. Then run:

```powershell
php artisan migrate
php artisan db:seed --class=EditorialAccessSeeder
php artisan storage:link
npm ci
npm run build
php artisan serve
```

Open `http://127.0.0.1:8000`. Never commit `.env`; it is ignored by Git. Do not use `migrate:fresh` on a database containing data.

### XAMPP editorial demo

For the isolated MySQL/MariaDB editorial environment, start Apache and MySQL in XAMPP, then run:

```powershell
php artisan serve --env=editorial-demo --host=127.0.0.1 --port=8001
```

Open `http://127.0.0.1:8001` for the public Arabic RTL news homepage, `http://127.0.0.1:8001/redacteur/connect` for the protected editorial workspace, or `http://127.0.0.1:8001/admin/connect` for the administrator account panel. The public homepage only lists published articles; drafts and review previews remain private. Setup details and the database safety boundary are documented in [the MySQL editorial demo guide](docs/architecture/guide-mysql-editorial-demo.md).

## Development services

Run the database queue worker in a separate terminal with `php artisan queue:work`. Local public media is stored under `storage/app/public` and exposed through `public/storage`. Configure `FILESYSTEM_DISK`, `QUEUE_CONNECTION`, `CACHE_STORE` and `LOG_*` in `.env`; never place provider secrets in source control.

## Tests

`php artisan test` runs against SQLite `:memory:` as configured in `phpunit.xml`; it does not use the development database. API route and schema notes are in `docs/api/v1.md` and `docs/architecture/schema-bdd.md`.

## Editorial security (Task 03)

The API includes active/inactive journalist account management, ownership-scoped newsroom listing, publication delegations, version-bound editorial approval, and transactionally audited editorial actions. Editorial roles and permissions are provisioned with `php artisan db:seed --class=EditorialAccessSeeder`; assign the editor-in-chief role to an authorized account through a controlled administrative process. Audit mutation guards include database triggers, but a database administrator can still disable or drop them. See `docs/api/v1.md`, `docs/architecture/matrice-des-droits.md`, `docs/architecture/rapport-tache-03.md` and the [final Task 03 audit report](docs/architecture/rapport-final-audit-tache-03.md).

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

In addition, [Laracasts](https://laracasts.com) contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

You can also watch bite-sized lessons with real-world projects on [Laravel Learn](https://laravel.com/learn), where you will be guided through building a Laravel application from scratch while learning PHP fundamentals.

## Agentic Development

Laravel's predictable structure and conventions make it ideal for AI coding agents like Claude Code, Cursor, and GitHub Copilot. Install [Laravel Boost](https://laravel.com/docs/ai) to supercharge your AI workflow:

```bash
composer require laravel/boost --dev

php artisan boost:install
```

Boost provides your agent 15+ tools and skills that help agents build Laravel applications while following best practices.

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
