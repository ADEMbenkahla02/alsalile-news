<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class BootstrapAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_bootstrap_creates_admin_with_a_six_character_password_in_memory(): void
    {
        $originalConfiguration = $this->configureIsolatedDemoGuard();

        try {
            $this->artisan('admin:bootstrap')
                ->expectsQuestion('Nom complet', 'Administrateur Test')
                ->expectsQuestion('Adresse e-mail', 'bootstrap-admin@example.test')
                ->expectsQuestion('Mot de passe administrateur (6 caractères ou plus)', 'Aa1!bc')
                ->expectsQuestion('Confirmer le mot de passe', 'Aa1!bc')
                ->doesntExpectOutputToContain('Aa1!bc')
                ->assertExitCode(0);

            $admin = User::query()->where('email', 'bootstrap-admin@example.test')->firstOrFail();

            $this->assertModelExists($admin);
            $this->assertTrue(Hash::check('Aa1!bc', $admin->password));
            $this->assertSame(['admin'], $admin->roles()->pluck('name')->all());
            $this->assertDatabaseHas('audit_logs', ['action' => 'admin.bootstrapped']);
            $this->assertSame(':memory:', DB::connection('sqlite')->getDatabaseName());
        } finally {
            $this->restoreConfiguration($originalConfiguration);
        }
    }

    public function test_bootstrap_rejects_password_shorter_than_six_characters_without_creating_an_account(): void
    {
        $originalConfiguration = $this->configureIsolatedDemoGuard();

        try {
            $this->artisan('admin:bootstrap')
                ->expectsQuestion('Nom complet', 'Administrateur Test')
                ->expectsQuestion('Adresse e-mail', 'short-password-admin@example.test')
                ->expectsQuestion('Mot de passe administrateur (6 caractères ou plus)', 'Aa1!b')
                ->expectsQuestion('Confirmer le mot de passe', 'Aa1!b')
                ->doesntExpectOutputToContain('Aa1!b')
                ->assertExitCode(1);

            $this->assertDatabaseMissing('users', ['email' => 'short-password-admin@example.test']);
            $this->assertSame(':memory:', DB::connection('sqlite')->getDatabaseName());
        } finally {
            $this->restoreConfiguration($originalConfiguration);
        }
    }

    /**
     * @return array{application_environment: string, app_env: string, database_default: string, sqlite_database: string, database_path: string}
     */
    private function configureIsolatedDemoGuard(): array
    {
        $this->assertSame(':memory:', DB::connection('sqlite')->getDatabaseName());
        $originalConfiguration = [
            'application_environment' => $this->app['env'],
            'app_env' => config('app.env'),
            'database_default' => config('database.default'),
            'sqlite_database' => config('database.connections.sqlite.database'),
            'database_path' => database_path(),
        ];
        $temporaryDatabaseDirectory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'alsalile-news-bootstrap-'.Str::uuid();
        app()->useDatabasePath($temporaryDatabaseDirectory);
        $this->app['env'] = 'editorial-demo';
        config([
            'app.env' => 'editorial-demo',
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => database_path('editorial-demo.sqlite'),
        ]);

        return $originalConfiguration;
    }

    /**
     * @param  array{application_environment: string, app_env: string, database_default: string, sqlite_database: string, database_path: string}  $configuration
     */
    private function restoreConfiguration(array $configuration): void
    {
        app()->useDatabasePath($configuration['database_path']);
        $this->app['env'] = $configuration['application_environment'];
        config([
            'app.env' => $configuration['app_env'],
            'database.default' => $configuration['database_default'],
            'database.connections.sqlite.database' => $configuration['sqlite_database'],
        ]);
    }
}
