<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use App\Services\EditorialAccessProvisioner;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class EditorialDemoSeeder extends Seeder
{
    public function run(EditorialAccessProvisioner $provisioner): void
    {
        $this->assertIsolatedDemoEnvironment();

        $journalistPassword = env('EDITORIAL_DEMO_JOURNALIST_PASSWORD');
        $editorPassword = env('EDITORIAL_DEMO_EDITOR_PASSWORD');

        if (! is_string($journalistPassword) || strlen($journalistPassword) < 20) {
            throw new RuntimeException('EDITORIAL_DEMO_JOURNALIST_PASSWORD must contain at least 20 characters.');
        }

        if (! is_string($editorPassword) || strlen($editorPassword) < 20) {
            throw new RuntimeException('EDITORIAL_DEMO_EDITOR_PASSWORD must contain at least 20 characters.');
        }

        $provisioner->provision();
        $this->call(EditorialCatalogSeeder::class);

        $this->createAccount(
            'Journaliste Démo',
            'journalist.demo@example.com',
            $journalistPassword,
            'journalist',
        );
        $this->createAccount(
            'Rédacteur en chef Démo',
            'editor.demo@example.com',
            $editorPassword,
            'editor-in-chief',
        );
    }

    private function assertIsolatedDemoEnvironment(): void
    {
        $expectedPath = strtolower(str_replace('\\', '/', database_path('editorial-demo.sqlite')));
        $configuredPath = config('database.connections.sqlite.database');
        $isIsolatedSqlite =
            config('database.default') === 'sqlite' &&
            is_string($configuredPath) &&
            strtolower(str_replace('\\', '/', $configuredPath)) === $expectedPath;
        $isDedicatedMysql =
            config('database.default') === 'mysql' &&
            in_array(config('database.connections.mysql.url'), [null, ''], true) &&
            config('database.connections.mysql.database') === 'alsalile_news_editorial' &&
            config('database.connections.mysql.host') === '127.0.0.1' &&
            (string) config('database.connections.mysql.port') === '3306' &&
            config('database.connections.mysql.username') === 'alsalile_news_editorial_app';

        if (
            ! app()->environment('editorial-demo') ||
            (! $isIsolatedSqlite && ! $isDedicatedMysql)
        ) {
            throw new RuntimeException('Editorial demo seeding is restricted to database/editorial-demo.sqlite or its dedicated local MySQL database in the editorial-demo environment.');
        }
    }

    private function createAccount(string $name, string $email, string $password, string $roleName): void
    {
        $user = User::withTrashed()->updateOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'email_verified_at' => now(),
                'password' => Hash::make($password),
                'is_active' => true,
                'removed_at' => null,
            ],
        );

        if ($user->trashed()) {
            $user->restore();
        }

        $role = Role::query()->where('name', $roleName)->firstOrFail();
        $user->roles()->sync([$role->id]);
    }
}
