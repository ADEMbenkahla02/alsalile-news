<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\EditorialAccessProvisioner;
use Database\Seeders\EditorialDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class EditorialDemoAccessTest extends TestCase
{
    use RefreshDatabase;

    private const JOURNALIST_PERMISSIONS = [
        'articles.create',
        'articles.submit',
        'articles.update',
        'media.create',
        'media.read',
        'media.update',
    ];

    private const EDITOR_PERMISSIONS = [
        'articles.create',
        'articles.delete',
        'articles.publish',
        'articles.review',
        'articles.submit',
        'articles.update',
        'audit.view',
        'catalog.manage',
        'delegations.manage',
        'media.create',
        'media.read',
        'media.update',
    ];

    private const ADMIN_PERMISSIONS = [
        'journalists.manage',
        'users.manage',
    ];

    public function test_editorial_demo_roles_have_only_the_expected_permissions(): void
    {
        $this->provisionRoles();

        $this->assertSame(
            self::JOURNALIST_PERMISSIONS,
            Role::query()->where('name', 'journalist')->firstOrFail()->permissions()->orderBy('name')->pluck('name')->all(),
        );
        $this->assertSame(
            self::EDITOR_PERMISSIONS,
            Role::query()->where('name', 'editor-in-chief')->firstOrFail()->permissions()->orderBy('name')->pluck('name')->all(),
        );
        $this->assertSame(
            self::ADMIN_PERMISSIONS,
            Role::query()->where('name', 'admin')->firstOrFail()->permissions()->orderBy('name')->pluck('name')->all(),
        );
    }

    public function test_journalist_can_log_in_use_allowed_pages_and_is_denied_catalog_management(): void
    {
        $this->provisionRoles();
        $journalist = $this->createAccount('journalist.demo@example.com', 'journalist');

        $this->get('/editorial/login')->assertOk();
        $this->post('/editorial/login', [
            'email' => $journalist->email,
            'password' => 'password',
        ])->assertRedirect(route('editorial.dashboard'));

        $this->assertAuthenticatedAs($journalist);
        $this->get(route('editorial.articles.create'))->assertOk();
        $this->get(route('editorial.media.index'))->assertOk();
        $this->get(route('editorial.sections.index'))->assertForbidden();

        $this->post(route('editorial.logout'))->assertRedirect(route('editorial.login'));
        $this->assertGuest();
    }

    public function test_editor_in_chief_can_log_in_manage_catalog_and_log_out(): void
    {
        $this->provisionRoles();
        $editor = $this->createAccount('editor.demo@example.com', 'editor-in-chief');

        $this->post('/editorial/login', [
            'email' => $editor->email,
            'password' => 'password',
        ])->assertRedirect(route('editorial.dashboard'));

        $this->assertAuthenticatedAs($editor);
        $this->get(route('editorial.articles.create'))->assertOk();
        $this->get(route('editorial.media.index'))->assertOk();
        $this->get(route('editorial.sections.index'))->assertOk();

        $this->post(route('editorial.logout'))->assertRedirect(route('editorial.login'));
        $this->assertGuest();
    }

    public function test_accounts_without_editorial_role_or_with_inactive_status_are_refused(): void
    {
        $this->provisionRoles();
        $withoutRole = User::factory()->create([
            'email' => 'no-role@example.test',
        ]);
        $inactiveJournalist = $this->createAccount('inactive@example.test', 'journalist');
        $inactiveJournalist->update(['is_active' => false]);

        foreach ([
            [$withoutRole, 'password'],
            [$inactiveJournalist, 'password'],
        ] as [$user, $password]) {
            $this->post('/editorial/login', [
                'email' => $user->email,
                'password' => $password,
            ])->assertRedirect()->assertSessionHasErrors('email');
            $this->assertGuest();
        }
    }

    public function test_demo_seeder_refuses_to_run_outside_its_isolated_environment(): void
    {
        $this->expectException(RuntimeException::class);

        $this->seed(EditorialDemoSeeder::class);
    }

    public function test_demo_seeder_refuses_a_mysql_database_outside_its_dedicated_target(): void
    {
        $originalEnvironment = config('app.env');
        $originalDefaultConnection = config('database.default');
        $originalMysqlConnection = config('database.connections.mysql');
        config([
            'app.env' => 'editorial-demo',
            'database.default' => 'mysql',
            'database.connections.mysql' => array_merge($originalMysqlConnection, [
                'url' => null,
                'database' => 'alsalile_news_other',
                'host' => '127.0.0.1',
                'port' => '3306',
                'username' => 'alsalile_news_editorial_app',
            ]),
        ]);

        try {
            try {
                app(EditorialDemoSeeder::class)->run(app(EditorialAccessProvisioner::class));
                $this->fail('The demo seeder must reject a different MySQL database.');
            } catch (RuntimeException $exception) {
                $this->assertSame(
                    'Editorial demo seeding is restricted to database/editorial-demo.sqlite or its dedicated local MySQL database in the editorial-demo environment.',
                    $exception->getMessage(),
                );
            }
        } finally {
            config([
                'app.env' => $originalEnvironment,
                'database.default' => $originalDefaultConnection,
                'database.connections.mysql' => $originalMysqlConnection,
            ]);
        }
    }

    private function provisionRoles(): void
    {
        app(EditorialAccessProvisioner::class)->provision();
    }

    private function createAccount(string $email, string $roleName): User
    {
        $user = User::factory()->create([
            'email' => $email,
            'is_active' => true,
        ]);
        $role = Role::query()->where('name', $roleName)->firstOrFail();
        $user->roles()->sync([$role->id]);

        return $user;
    }
}
