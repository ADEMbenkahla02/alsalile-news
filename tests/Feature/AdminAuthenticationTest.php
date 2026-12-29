<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\EditorialAccessProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Test-Access-Password-123!';

    public function test_admin_login_uses_its_own_guard_and_opens_the_admin_dashboard(): void
    {
        $admin = $this->createAccount('admin', 'admin.demo@example.test');

        $this->get('/admin/connect')->assertOk();
        $this->post('/admin/connect', [
            'email' => $admin->email,
            'password' => self::PASSWORD,
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($admin, 'admin');
        $this->assertGuest('web');
        $this->assertNotNull($admin->fresh()->last_login_at);
        $this->get('/admin')->assertOk();
        $this->get('/editorial')->assertRedirect(route('editorial.login'));
    }

    public function test_editorial_users_cannot_log_in_to_the_admin_space(): void
    {
        $journalist = $this->createAccount('journalist', 'journalist@example.test');
        $editor = $this->createAccount('editor-in-chief', 'editor@example.test');

        foreach ([$journalist, $editor] as $user) {
            $this->post('/admin/connect', [
                'email' => $user->email,
                'password' => self::PASSWORD,
            ])->assertSessionHasErrors('email');
            $this->assertGuest('admin');
        }

        $this->assertDatabaseHas('users', ['id' => $journalist->id]);
        $this->assertDatabaseHas('users', ['id' => $editor->id]);
    }

    public function test_journalist_and_editor_can_use_the_editorial_login_but_admin_cannot(): void
    {
        $journalist = $this->createAccount('journalist', 'journalist@example.test');
        $editor = $this->createAccount('editor-in-chief', 'editor@example.test');
        $admin = $this->createAccount('admin', 'admin.demo@example.test');

        $this->get('/redacteur/connect')->assertOk();
        foreach ([$journalist, $editor] as $user) {
            $this->post('/redacteur/connect', [
                'email' => $user->email,
                'password' => self::PASSWORD,
            ])->assertRedirect(route('editorial.dashboard'));
            $this->assertAuthenticatedAs($user, 'web');
            $this->post(route('editorial.logout'))->assertRedirect(route('editorial.login'));
            $this->assertGuest('web');
        }

        $this->post('/redacteur/connect', [
            'email' => $admin->email,
            'password' => self::PASSWORD,
        ])->assertSessionHasErrors('email');
        $this->assertGuest('web');
    }

    public function test_admin_creates_users_with_allowed_roles_and_forces_temporary_password_change(): void
    {
        $admin = $this->createAccount('admin', 'admin.demo@example.test');
        $this->actingAs($admin, 'admin');

        $this->post(route('admin.users.store'), [
            'name' => 'Nouveau journaliste',
            'email' => 'new-journalist@example.test',
            'password' => 'Temporary-Password-123!',
            'password_confirmation' => 'Temporary-Password-123!',
            'role' => 'journalist',
            'is_active' => '1',
        ])->assertRedirect();

        $user = User::query()->where('email', 'new-journalist@example.test')->firstOrFail();
        $this->assertTrue(Hash::check('Temporary-Password-123!', $user->password));
        $this->assertTrue($user->password_change_required);
        $this->assertSame(['journalist'], $user->roles()->pluck('name')->all());
        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'Temporary-Password-123!',
        ])->assertUnprocessable();

        $this->post('/redacteur/connect', [
            'email' => $user->email,
            'password' => 'Temporary-Password-123!',
        ])->assertRedirect(route('editorial.password.edit'));
        $this->get(route('editorial.articles.index'))->assertRedirect(route('editorial.password.edit'));
        $this->get(route('editorial.password.edit'))->assertOk();

        $this->put(route('editorial.password.update'), [
            'current_password' => 'Temporary-Password-123!',
            'password' => 'Changed-Password-123!New',
            'password_confirmation' => 'Changed-Password-123!New',
        ])->assertRedirect(route('editorial.dashboard'));
        $this->assertFalse($user->fresh()->password_change_required);
        $this->assertTrue(Hash::check('Changed-Password-123!New', $user->fresh()->password));
    }

    public function test_editorial_users_cannot_access_admin_routes_or_create_users(): void
    {
        $journalist = $this->createAccount('journalist', 'journalist@example.test');
        $this->actingAs($journalist, 'web');

        $this->get('/admin')->assertRedirect(route('admin.connect'));
        $this->get('/admin/users/create')->assertRedirect(route('admin.connect'));
        $this->post('/admin/users', [
            'name' => 'Unauthorized',
            'email' => 'unauthorized@example.test',
            'password' => 'Temporary-Password-123!',
            'password_confirmation' => 'Temporary-Password-123!',
            'role' => 'editor-in-chief',
            'is_active' => '1',
        ])->assertRedirect(route('admin.connect'));

        $this->assertDatabaseMissing('users', ['email' => 'unauthorized@example.test']);
    }

    public function test_admin_cannot_assign_admin_role_and_can_deactivate_editorial_account(): void
    {
        $admin = $this->createAccount('admin', 'admin.demo@example.test');
        $journalist = $this->createAccount('journalist', 'journalist@example.test');
        $this->actingAs($admin, 'admin');

        $this->post(route('admin.users.store'), [
            'name' => 'Second admin',
            'email' => 'second-admin@example.test',
            'password' => 'Temporary-Password-123!',
            'password_confirmation' => 'Temporary-Password-123!',
            'role' => 'admin',
            'is_active' => '1',
        ])->assertSessionHasErrors('role');
        $this->assertDatabaseMissing('users', ['email' => 'second-admin@example.test']);

        $this->put(route('admin.users.update', $journalist), [
            'name' => $journalist->name,
            'email' => $journalist->email,
            'role' => 'editor-in-chief',
            'is_active' => '0',
        ])->assertRedirect(route('admin.users.edit', $journalist));
        $this->assertFalse($journalist->fresh()->is_active);
        $this->assertSame(['editor-in-chief'], $journalist->fresh()->roles()->pluck('name')->all());

        $this->post('/redacteur/connect', [
            'email' => $journalist->email,
            'password' => self::PASSWORD,
        ])->assertSessionHasErrors('email');
    }

    public function test_inactive_accounts_are_blocked_and_logout_invalidates_admin_session(): void
    {
        $admin = $this->createAccount('admin', 'admin.demo@example.test');
        $admin->update(['is_active' => false]);
        $this->post('/admin/connect', [
            'email' => $admin->email,
            'password' => self::PASSWORD,
        ])->assertSessionHasErrors('email');
        $this->assertGuest('admin');

        $admin->update(['is_active' => true]);
        $this->actingAs($admin, 'admin');
        $this->post(route('admin.logout'))->assertRedirect(route('admin.connect'));
        $this->assertGuest('admin');
    }

    public function test_admin_password_reset_revokes_api_tokens_and_requires_a_new_web_password(): void
    {
        $admin = $this->createAccount('admin', 'admin.demo@example.test');
        $editor = $this->createAccount('editor-in-chief', 'editor@example.test');
        $token = $editor->createToken('test')->accessToken;
        $this->actingAs($admin, 'admin');

        $this->post(route('admin.users.password', $editor), [
            'password' => 'Reset-Temporary-Password-123!',
            'password_confirmation' => 'Reset-Temporary-Password-123!',
        ])->assertRedirect(route('admin.users.edit', $editor));

        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $token->id]);
        $this->assertTrue($editor->fresh()->password_change_required);
        $this->post('/redacteur/connect', [
            'email' => $editor->email,
            'password' => 'Reset-Temporary-Password-123!',
        ])->assertRedirect(route('editorial.password.edit'));

        $this->put(route('editorial.password.update'), [
            'current_password' => 'Reset-Temporary-Password-123!',
            'password' => 'New-Editor-Password-123!Now',
            'password_confirmation' => 'New-Editor-Password-123!Now',
        ])->assertRedirect(route('editorial.dashboard'));
        $this->assertFalse($editor->fresh()->password_change_required);
    }

    public function test_public_registration_is_not_available_and_bootstrap_refuses_non_demo_environment(): void
    {
        $this->get('/register')->assertNotFound();
        $this->artisan('admin:bootstrap')->assertExitCode(1);
        $this->assertDatabaseMissing('roles', ['name' => 'admin']);
    }

    private function createAccount(string $roleName, string $email): User
    {
        $provisioner = app(EditorialAccessProvisioner::class);
        $provisioner->provision();
        $user = User::factory()->create([
            'email' => $email,
            'password' => self::PASSWORD,
            'is_active' => true,
        ]);
        $role = Role::query()->where('name', $roleName)->firstOrFail();
        $user->roles()->sync([$role->id]);

        return $user;
    }
}
