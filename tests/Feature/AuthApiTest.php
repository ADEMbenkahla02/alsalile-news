<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_login_retrieve_identity_and_logout(): void
    {
        $user = User::factory()->create(['password' => 'correct-password']);
        $login = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'correct-password']);
        $login->assertOk()->assertJsonStructure(['token', 'user' => ['id', 'email']]);
        $token = $login->json('token');
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.id', $user->id);
        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_invalid_credentials_are_rejected(): void
    {
        $user = User::factory()->create();
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong-password'])->assertUnprocessable();
    }

    public function test_private_identity_route_rejects_invalid_token(): void
    {
        $this->withToken('invalid-token')->getJson('/api/v1/auth/me')->assertUnauthorized();
    }
}
