<?php

namespace Tests\Feature;

use App\Models\TranslationLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminStatsTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_gets_401_and_regular_user_gets_403(): void
    {
        $this->getJson('/api/admin/stats')->assertStatus(401);

        $user = User::factory()->create();
        $token = $user->createToken('u')->plainTextToken;

        $this->withToken($token)->getJson('/api/admin/stats')->assertStatus(403);
    }

    public function test_admin_receives_accurate_usage_and_people_counts(): void
    {
        $admin = User::factory()->create(['email' => 'admin@example.com']);
        $admin->role = 'admin';
        $admin->save();

        $user = User::factory()->create(['name' => 'Vanna']);

        TranslationLog::create([
            'user_id' => $user->id,
            'visitor_id' => 'user:'.$user->id,
            'type' => 'text',
            'source_lang' => 'en',
            'target_lang' => 'km',
            'tone' => 'formal',
            'char_count' => 25,
            'provider' => 'demo',
        ]);
        TranslationLog::create([
            'user_id' => null,
            'visitor_id' => 'guest-1',
            'type' => 'document',
            'source_lang' => 'en',
            'target_lang' => 'ja',
            'tone' => 'business',
            'char_count' => 120,
            'provider' => 'demo',
            'file_extension' => 'docx',
        ]);
        TranslationLog::create([
            'user_id' => null,
            'visitor_id' => 'guest-1',
            'type' => 'text',
            'source_lang' => 'en',
            'target_lang' => 'km',
            'tone' => 'formal',
            'char_count' => 10,
            'provider' => 'demo',
        ]);

        $token = $admin->createToken('a')->plainTextToken;
        $response = $this->withToken($token)->getJson('/api/admin/stats');

        $response->assertOk()
            ->assertJsonPath('summary.registered_users', 2)
            ->assertJsonPath('summary.active_registered_users', 1)
            ->assertJsonPath('summary.unique_guest_visitors', 1)
            ->assertJsonPath('summary.total_unique_people', 3)
            ->assertJsonPath('summary.total_translations', 3)
            ->assertJsonPath('summary.text_translations', 2)
            ->assertJsonPath('summary.document_translations', 1)
            ->assertJsonCount(7, 'daily_last_7_days')
            ->assertJsonCount(2, 'users');
    }
}
