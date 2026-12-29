<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\EditorialAccessProvisioner;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

#[Signature('admin:bootstrap')]
#[Description('Create the first administrator in the isolated editorial demo database')]
class BootstrapAdminCommand extends Command
{
    public function handle(EditorialAccessProvisioner $provisioner): int
    {
        if (! $this->isDedicatedDemoDatabase()) {
            $this->error('Bootstrap autorisé uniquement dans l’environnement éditorial de démonstration isolé.');

            return self::FAILURE;
        }

        if (User::withTrashed()->whereHas('roles', fn ($query) => $query->where('name', 'admin'))->exists()) {
            $this->error('Un compte administrateur existe déjà; aucun compte n’a été modifié.');

            return self::FAILURE;
        }

        $name = trim($this->ask('Nom complet', 'Administrateur Alsalile News'));
        $email = strtolower(trim($this->ask('Adresse e-mail', 'admin.demo@example.com')));
        $validation = Validator::make(
            ['name' => $name, 'email' => $email],
            ['name' => ['required', 'string', 'max:255'], 'email' => ['required', 'email', 'max:255']],
        );

        if ($validation->fails() || User::withTrashed()->where('email', $email)->exists()) {
            $this->error('Nom ou adresse e-mail invalide, ou adresse déjà utilisée; aucun compte n’a été modifié.');

            return self::FAILURE;
        }

        $password = $this->secret('Mot de passe administrateur (16 caractères ou plus)');
        $confirmation = $this->secret('Confirmer le mot de passe');
        $passwordValidation = Validator::make(
            ['password' => $password],
            ['password' => ['required', Password::min(16)->mixedCase()->numbers()->symbols()]],
        );

        if (
            ! is_string($password) ||
            ! is_string($confirmation) ||
            ! hash_equals($password, $confirmation) ||
            $passwordValidation->fails()
        ) {
            $this->error('Mot de passe invalide ou confirmation différente; aucun compte n’a été créé.');

            return self::FAILURE;
        }

        try {
            DB::transaction(function () use ($email, $name, $password, $provisioner): void {
                $provisioner->provision();
                $role = $provisioner->provisionAdminRole();
                Role::query()->whereKey($role->id)->lockForUpdate()->firstOrFail();

                if (User::withTrashed()->whereHas('roles', fn ($query) => $query->where('name', 'admin'))->exists()) {
                    throw new RuntimeException('Un compte administrateur existe déjà; aucun compte n’a été modifié.');
                }

                $user = User::create([
                    'name' => $name,
                    'email' => $email,
                    'password' => Hash::make($password),
                    'email_verified_at' => now(),
                    'is_active' => true,
                    'password_change_required' => false,
                ]);
                $user->roles()->sync([$role->id]);
                app(AuditLogger::class)->logWithoutModel(
                    'admin.bootstrapped',
                    User::class,
                    $user->id,
                    ['role' => $role->name],
                    null,
                    ['email' => $email, 'is_active' => true],
                );
            });
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Compte administrateur créé. Le mot de passe n’a pas été affiché.');

        return self::SUCCESS;
    }

    private function isDedicatedDemoDatabase(): bool
    {
        if (! app()->environment('editorial-demo')) {
            return false;
        }

        $expectedSqlitePath = strtolower(str_replace('\\', '/', database_path('editorial-demo.sqlite')));
        $sqlitePath = config('database.connections.sqlite.database');
        $isDedicatedSqlite = config('database.default') === 'sqlite'
            && is_string($sqlitePath)
            && strtolower(str_replace('\\', '/', $sqlitePath)) === $expectedSqlitePath;
        $mysql = config('database.connections.mysql', []);
        $isDedicatedMysql = config('database.default') === 'mysql'
            && in_array($mysql['url'] ?? null, [null, ''], true)
            && ($mysql['database'] ?? null) === 'alsalile_news_editorial'
            && ($mysql['host'] ?? null) === '127.0.0.1'
            && (string) ($mysql['port'] ?? '') === '3306'
            && ($mysql['username'] ?? null) === 'alsalile_news_editorial_app';

        return $isDedicatedSqlite || $isDedicatedMysql;
    }
}
