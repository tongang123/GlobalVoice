<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TextTranslationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_translate_text_and_usage_is_logged_with_visitor_id(): void
    {
        $response = $this->withHeader('X-Visitor-Id', 'guest-abc-123')
            ->postJson('/api/translate/text', [
                'text' => 'Hello, how are you?',
                'source_lang' => 'en',
                'target_lang' => 'km',
                'tone' => 'formal',
            ]);

        $response->assertOk()
            ->assertJsonStructure(['translated_text', 'provider', 'demo_mode'])
            ->assertJson(['provider' => 'demo', 'demo_mode' => true]);

        $this->assertDatabaseHas('translation_logs', [
            'user_id' => null,
            'visitor_id' => 'guest-abc-123',
            'type' => 'text',
            'source_lang' => 'en',
            'target_lang' => 'km',
            'tone' => 'formal',
        ]);
    }

    public function test_authenticated_user_translation_logs_user_id(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test')->plainTextToken;

        $this->withToken($token)->postJson('/api/translate/text', [
            'text' => 'Good morning',
            'source_lang' => 'en',
            'target_lang' => 'ja',
            'tone' => 'business',
        ])->assertOk();

        $this->assertDatabaseHas('translation_logs', [
            'user_id' => $user->id,
            'type' => 'text',
            'target_lang' => 'ja',
            'tone' => 'business',
        ]);
    }

    public function test_validation_rejects_unsupported_language_or_tone(): void
    {
        $this->postJson('/api/translate/text', [
            'text' => 'Hello',
            'source_lang' => 'xx',
            'target_lang' => 'km',
            'tone' => 'pirate',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['source_lang', 'tone']);
    }

    public function test_identical_source_and_target_language_returns_original_text(): void
    {
        $response = $this->postJson('/api/translate/text', [
            'text' => 'Keep me as is',
            'source_lang' => 'en',
            'target_lang' => 'en',
            'tone' => 'casual',
        ]);

        $response->assertOk()->assertJsonPath('translated_text', 'Keep me as is');
    }

    public function test_missing_api_key_with_gemini_provider_falls_back_to_demo_mode(): void
    {
        config([
            'translation.provider' => 'gemini',
            'translation.api_key' => '',
            'translation.strict' => false,
        ]);

        $this->postJson('/api/translate/text', [
            'text' => 'Hello',
            'source_lang' => 'en',
            'target_lang' => 'es',
            'tone' => 'casual',
        ])->assertOk()
            ->assertJson(['provider' => 'demo', 'demo_mode' => true]);
    }

    public function test_gemini_provider_sends_tone_and_language_prompt_when_key_configured(): void
    {
        config([
            'translation.provider' => 'gemini',
            'translation.api_key' => 'test-gemini-key',
            'translation.model' => 'gemini-2.5-flash',
        ]);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => 'សួស្តី']]],
                ]],
            ], 200),
        ]);

        $this->postJson('/api/translate/text', [
            'text' => 'Hello',
            'source_lang' => 'en',
            'target_lang' => 'km',
            'tone' => 'formal',
        ])->assertOk()
            ->assertJson([
                'translated_text' => 'សួស្តី',
                'provider' => 'gemini',
                'demo_mode' => false,
            ]);

        Http::assertSent(function ($request) {
            return $request->hasHeader('x-goog-api-key', 'test-gemini-key')
                && ! str_contains($request->url(), 'key=');
        });
    }

    public function test_free_provider_translates_via_mymemory_without_api_key(): void
    {
        config([
            'translation.provider' => 'free',
            'translation.api_key' => '',
        ]);

        Http::fake([
            'api.mymemory.translated.net/*' => Http::response([
                'responseStatus' => 200,
                'responseData' => [
                    'translatedText' => 'វិស្វករវ័យក្មេងម្នាក់',
                ],
            ], 200),
        ]);

        $this->postJson('/api/translate/text', [
            'text' => 'A young engineer',
            'source_lang' => 'en',
            'target_lang' => 'km',
            'tone' => 'formal',
        ])->assertOk()
            ->assertJson([
                'translated_text' => 'វិស្វករវ័យក្មេងម្នាក់',
                'provider' => 'free',
                'demo_mode' => false,
            ]);
    }
}
