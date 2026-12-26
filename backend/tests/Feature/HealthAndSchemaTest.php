<?php

namespace Tests\Feature;

use App\Models\TranslationLog;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HealthAndSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_endpoint_returns_ok_and_provider_status(): void
    {
        $response = $this->getJson('/api/health');

        $response->assertOk()
            ->assertJsonStructure(['status', 'provider', 'demo_mode'])
            ->assertJson(['status' => 'ok']);
    }

    public function test_user_defaults_to_user_role_and_admin_seeder_is_idempotent(): void
    {
        $user = User::factory()->create();
        $this->assertSame('user', $user->fresh()->role);
        $this->assertFalse($user->fresh()->isAdmin());

        $this->seed(AdminUserSeeder::class);
        $this->seed(AdminUserSeeder::class);

        $admins = User::where('email', 'admin@example.com')->get();
        $this->assertCount(1, $admins);
        $this->assertTrue($admins->first()->isAdmin());
    }

    public function test_translation_log_links_to_optional_user(): void
    {
        $log = TranslationLog::create([
            'user_id' => null,
            'visitor_id' => 'visitor-uuid-1',
            'type' => 'text',
            'source_lang' => 'en',
            'target_lang' => 'km',
            'tone' => 'formal',
            'char_count' => 12,
            'provider' => 'demo',
            'file_extension' => null,
        ]);

        $this->assertDatabaseHas('translation_logs', [
            'id' => $log->id,
            'visitor_id' => 'visitor-uuid-1',
            'type' => 'text',
        ]);
    }
}
