<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_and_cannot_self_assign_admin_role(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'name' => 'Sovann',
            'email' => 'sovann@example.com',
            'password' => 'secret1234',
            'password_confirmation' => 'secret1234',
            'role' => 'admin',
        ]);

        $response->assertCreated()
            ->assertJsonPath('user.email', 'sovann@example.com')
            ->assertJsonPath('user.role', 'user')
            ->assertJsonStructure(['token', 'user' => ['id', 'name', 'email', 'role']]);

        $this->assertDatabaseHas('users', [
            'email' => 'sovann@example.com',
            'role' => 'user',
        ]);
    }

    public function test_user_can_login_fetch_me_and_logout(): void
    {
        User::factory()->create([
            'email' => 'dara@example.com',
            'password' => Hash::make('secret1234'),
        ]);

        $login = $this->postJson('/api/auth/login', [
            'email' => 'dara@example.com',
            'password' => 'secret1234',
        ]);

        $login->assertOk()->assertJsonStructure(['token', 'user']);
        $token = $login->json('token');

        $this->withToken($token)->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('user.email', 'dara@example.com');

        $this->withToken($token)->postJson('/api/auth/logout')->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_rejects_wrong_password(): void
    {
        User::factory()->create([
            'email' => 'dara@example.com',
            'password' => Hash::make('secret1234'),
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'dara@example.com',
            'password' => 'wrongpass',
        ])->assertStatus(401);
    }

    public function test_register_rejects_duplicate_email_case_insensitively(): void
    {
        User::factory()->create(['email' => 'alice@example.com']);

        $this->postJson('/api/auth/register', [
            'name' => 'Alice Two',
            'email' => 'Alice@Example.com',
            'password' => 'secret1234',
            'password_confirmation' => 'secret1234',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    public function test_admin_seeder_normalizes_uppercase_email_and_handles_empty_password(): void
    {
        config([
            'translation.admin_email' => 'Admin@Example.com',
            'translation.admin_password' => '',
        ]);

        $this->seed(\Database\Seeders\AdminUserSeeder::class);

        $this->postJson('/api/auth/login', [
            'email' => 'admin@example.com',
            'password' => 'password123',
        ])->assertOk()
            ->assertJsonPath('user.role', 'admin');
    }
}
