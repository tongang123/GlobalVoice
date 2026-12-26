# Translate Web App Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build a full-stack, learning-friendly single-page translation web app with React (Vite) for Vercel and Laravel 11 API for Render, featuring 6 languages, tone control, browser voice-to-text, `.txt`/`.docx` document translation, pluggable API drivers, user accounts, and an admin-only usage analytics dashboard.

**Architecture:** Monorepo with `frontend/` (React + Vite SPA using `VITE_API_BASE_URL` and Bearer tokens) and `backend/` (Laravel 11 REST API using Sanctum Personal Access Tokens, SQLite locally, PostgreSQL in production via `DATABASE_URL`). All translation provider keys live solely on the Laravel backend behind a `TranslationProviderInterface` driver manager, and `.docx` files are translated in-place via PHP `ZipArchive` + `DOMDocument` to preserve formatting.

**Tech Stack:** React 18+, Vite, Lucide Icons, Vitest + React Testing Library; PHP 8.2, Laravel 11, Laravel Sanctum, PHPUnit, SQLite (dev) / PostgreSQL (prod); Vercel (`vercel.json`) + Render (`Dockerfile`, `render.yaml`).

**Spec:** `docs/superpowers/specs/2026-12-26-translate-app-design.md`

## Global Constraints

- Supported languages (exact codes): `en` (English), `km` (Khmer), `es` (Spanish), `fr` (French), `zh` (Chinese), `ja` (Japanese).
- Supported tones (exact values): `formal`, `casual`, `business`.
- Local runtime: Windows with Node `v26.15.0`, PHP `8.2.12` (XAMPP, extensions `pdo_sqlite`, `zip`, `dom`, `mbstring`, `openssl`, `curl`, `fileinfo` verified present), Git. `composer.bat` currently points to a missing `composer.phar`, so Task 1 installs a local `composer.phar` before scaffolding Laravel.
- Cross-domain auth: Must use Sanctum Bearer tokens (`Authorization: Bearer <token>`) and `config/cors.php` reading `FRONTEND_URL` with exposed headers `Content-Disposition`, `X-Translation-Provider`, `X-Demo-Mode` — never cross-site session cookies.
- Security: Translation API keys must never appear in `frontend/`; `/api/admin/*` must enforce `auth:sanctum` + `admin` middleware (`403` for non-admin).
- Document limits: Accept `.txt` and `.docx` up to 5 MB (`5120` KB); temp files must be deleted after streaming download.
- Database: SQLite for local dev, PostgreSQL compatible (`DATABASE_URL`) for Render production.

## Review Focus

1. **Privilege escalation on signup:** Submitting `role: "admin"` to `POST /api/auth/register` must ignore `role`, create a `'user'` account, and receive `403` on `GET /api/admin/stats` (tested in Tasks 2 & 5).
2. **Corrupt or spoofed `.docx` upload:** Uploading a non-ZIP file or ZIP without `word/document.xml` renamed to `.docx` must return HTTP `422` JSON without crashing or leaking temp files (tested in Task 4).
3. **Missing API key with real provider configured:** Setting `TRANSLATION_PROVIDER=gemini` with empty `TRANSLATION_API_KEY` (when `TRANSLATION_STRICT=false`) must cleanly fall back to `demo` mode with `demo_mode: true` instead of throwing HTTP `500` (tested in Task 3).
4. **Identical source/target language or empty swap:** Submitting `source_lang === target_lang` to text translation or clicking Swap with empty text must behave cleanly without crashing (tested in Tasks 3 & 6).
5. **Unsupported `SpeechRecognition` browser:** Rendering `TextTranslator` when `window.SpeechRecognition` and `window.webkitSpeechRecognition` are undefined must show a disabled mic button with a clear tooltip instead of throwing (tested in Task 6).

---

### Task 1: Repo Init, Laravel 11 API Scaffold, Database Schema & Health Endpoint

**Files:**
- Create: `.gitignore`
- Create: `backend/` (Laravel 11 scaffold via Composer + `laravel/sanctum`)
- Create: `backend/database/migrations/2026_12_26_000001_add_role_to_users_table.php`
- Create: `backend/database/migrations/2026_12_26_000002_create_translation_logs_table.php`
- Create: `backend/app/Models/TranslationLog.php`
- Create: `backend/database/seeders/AdminUserSeeder.php`
- Modify: `backend/app/Models/User.php`
- Modify: `backend/database/seeders/DatabaseSeeder.php`
- Modify: `backend/config/cors.php`
- Modify: `backend/routes/api.php`
- Modify: `backend/.env.example`
- Test: `backend/tests/Feature/HealthAndSchemaTest.php`

**Interfaces:**
- Produces:
  - `User` model with `$fillable = ['name', 'email', 'password']` (note: `role` intentionally NOT mass-assignable via public request; set explicitly or via helper `isAdmin(): bool`), `HasApiTokens`, and `translations(): HasMany` relation to `TranslationLog`.
  - `TranslationLog` model with fillable fields `['user_id', 'visitor_id', 'type', 'source_lang', 'target_lang', 'tone', 'char_count', 'provider', 'file_extension']` and `user(): BelongsTo`.
  - `AdminUserSeeder` reading `env('ADMIN_EMAIL', 'admin@example.com')` and `env('ADMIN_PASSWORD', 'password123')` idempotently.
  - `GET /api/health` returning `200` JSON: `{ "status": "ok", "provider": string, "demo_mode": bool }`.

- [ ] **Step 1: Initialize git repo and ensure working Composer**
  - Run `git init` in `d:\Translate` and create root `.gitignore` ignoring `node_modules`, `vendor`, `.env`, `*.sqlite`, `composer.phar`, `frontend/dist`.
  - Download `composer.phar` into `d:\Translate\composer.phar` (using PHP `copy('https://getcomposer.org/installer', ...)` or direct phar download) and verify `php d:\Translate\composer.phar --version`.

- [ ] **Step 2: Scaffold Laravel 11 in `backend/` and install Sanctum**
  - Run `php ..\composer.phar create-project laravel/laravel:^11.0 backend --no-interaction`.
  - Run `php artisan install:api --no-interaction` inside `backend/` so `laravel/sanctum`, `routes/api.php`, and `config/cors.php` are configured.
  - Configure `backend/.env` and `backend/.env.example` with SQLite default, `FRONTEND_URL=http://localhost:5173`, `ADMIN_EMAIL=admin@example.com`, `ADMIN_PASSWORD=password123`, `TRANSLATION_PROVIDER=demo`, `TRANSLATION_API_KEY=`, `TRANSLATION_MODEL=`, `TRANSLATION_STRICT=false`.
  - Configure `backend/config/cors.php`: allow `paths => ['api/*', 'sanctum/csrf-cookie']`, `allowed_origins` parsed from `FRONTEND_URL` (supporting comma-separated origins plus `http://localhost:5173`), `allowed_methods => ['*']`, `allowed_headers => ['*']`, `exposed_headers => ['Content-Disposition', 'X-Translation-Provider', 'X-Demo-Mode']`.

- [ ] **Step 3: Write the failing test `backend/tests/Feature/HealthAndSchemaTest.php`**

```php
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
```

- [ ] **Step 4: Run test to verify it fails**
  - Run: `php artisan test --filter=HealthAndSchemaTest` in `backend/`
  - Expected: FAIL (missing route `/api/health`, missing `role` column / `isAdmin()`, missing `TranslationLog`).

- [ ] **Step 5: Create migrations, `TranslationLog` model, `User` updates, `AdminUserSeeder`, and `/api/health` route**
  - Migration `add_role_to_users_table`: adds `$table->string('role', 20)->default('user')->after('password');`.
  - Migration `create_translation_logs_table`: creates columns `id`, `user_id` (nullable FK -> `users.id` `nullOnDelete()`), `visitor_id` (string 64, indexed), `type` (string 16), `source_lang` (string 10), `target_lang` (string 10), `tone` (string 16), `char_count` (unsignedInteger), `provider` (string 32), `file_extension` (string 10, nullable), `timestamps`.
  - Update `User`: add `HasApiTokens`, `isAdmin(): bool`, `translations(): HasMany`.
  - Create `TranslationLog` model with `$fillable` and `user(): BelongsTo`.
  - Create `AdminUserSeeder` using `User::firstOrCreate(['email' => ...])` and setting `role = 'admin'`; call it from `DatabaseSeeder`.
  - Add `GET /api/health` in `routes/api.php`.

- [ ] **Step 6: Run tests to verify they pass and commit**
  - Run: `php artisan test --filter=HealthAndSchemaTest`
  - Expected: PASS (3 tests).
  - Commit: `git add . && git commit -m "feat: scaffold Laravel 11 API, schema, CORS, and health check"`

---

### Task 2: Sanctum Bearer Token Auth & Admin Middleware

**Files:**
- Create: `backend/app/Http/Controllers/Api/AuthController.php`
- Create: `backend/app/Http/Middleware/EnsureUserIsAdmin.php`
- Modify: `backend/bootstrap/app.php` (register `'admin'` middleware alias)
- Modify: `backend/routes/api.php`
- Test: `backend/tests/Feature/AuthTest.php`

**Interfaces:**
- Consumes: `User` model (`HasApiTokens`, `isAdmin()`) from Task 1.
- Produces:
  - `POST /api/auth/register` -> `201` `{ token: string, user: { id, name, email, role } }`
  - `POST /api/auth/login` -> `200` `{ token: string, user: { id, name, email, role } }` (`401` on invalid credentials)
  - `POST /api/auth/logout` (`auth:sanctum`) -> `200` `{ message: "Logged out" }`
  - `GET /api/auth/me` (`auth:sanctum`) -> `200` `{ user: { id, name, email, role } }`
  - Middleware alias `'admin'` (`EnsureUserIsAdmin`) returning `403` JSON `{ message: "Admin access required." }` for non-admins.

- [ ] **Step 1: Write the failing test `backend/tests/Feature/AuthTest.php`**

```php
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
}
```

- [ ] **Step 2: Run test to verify it fails**
  - Run: `php artisan test --filter=AuthTest`
  - Expected: FAIL (`404` on `/api/auth/register`).

- [ ] **Step 3: Implement `AuthController`, `EnsureUserIsAdmin`, and API routes**
  - `AuthController::register(Request $request)`: validates `name`, `email` (unique), `password` (`min:8`, `confirmed`), creates `User` explicitly with `role = 'user'` (never reading `role` from request), creates Sanctum token `'auth-token'`, returns `201`.
  - `AuthController::login(Request $request)`: validates `email`, `password`; verifies `Hash::check`, returns `401` on failure or `200` with token + user payload.
  - `AuthController::me(Request $request)`: returns `['user' => ...]` with `id`, `name`, `email`, `role`.
  - `AuthController::logout(Request $request)`: deletes `$request->user()->currentAccessToken()`, returns `200`.
  - `EnsureUserIsAdmin::handle(Request $request, Closure $next)`: aborts `403` JSON if `!$request->user() || !$request->user()->isAdmin()`.
  - Register `'admin' => EnsureUserIsAdmin::class` in `backend/bootstrap/app.php`.

- [ ] **Step 4: Run tests to verify they pass and commit**
  - Run: `php artisan test --filter=AuthTest`
  - Expected: PASS (3 tests).
  - Commit: `git add backend && git commit -m "feat: add Sanctum bearer auth endpoints and admin middleware"`

---

### Task 3: Pluggable Translation Service Layer & Text Translation Endpoint

**Files:**
- Create: `backend/config/translation.php`
- Create: `backend/app/Services/Translation/TranslationProviderInterface.php`
- Create: `backend/app/Services/Translation/DemoTranslationProvider.php`
- Create: `backend/app/Services/Translation/GeminiTranslationProvider.php`
- Create: `backend/app/Services/Translation/OpenAiTranslationProvider.php`
- Create: `backend/app/Services/Translation/GoogleTranslateProvider.php`
- Create: `backend/app/Services/Translation/TranslationManager.php`
- Create: `backend/app/Http/Controllers/Api/TranslateController.php`
- Modify: `backend/routes/api.php`
- Test: `backend/tests/Feature/TextTranslationTest.php`

**Interfaces:**
- Consumes: `TranslationLog`, `User` from Task 1.
- Produces:
  - `TranslationProviderInterface`:
    - `name(): string`
    - `isDemo(): bool`
    - `translate(string $text, string $sourceLang, string $targetLang, string $tone): string`
    - `translateBatch(array $texts, string $sourceLang, string $targetLang, string $tone): array`
  - `TranslationManager::driver(): TranslationProviderInterface` (resolves `gemini`, `openai`, `google`, or `demo`; falls back to `demo` when key is missing and `strict` is `false`).
  - `POST /api/translate/text` accepting `{ text: string (max 10000), source_lang: en|km|es|fr|zh|ja, target_lang: en|km|es|fr|zh|ja, tone: formal|casual|business }` + optional `Authorization: Bearer` + optional `X-Visitor-Id` header -> `200` `{ translated_text, provider, demo_mode }`.

- [ ] **Step 1: Write the failing test `backend/tests/Feature/TextTranslationTest.php`**

```php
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
    }
}
```

- [ ] **Step 2: Run test to verify it fails**
  - Run: `php artisan test --filter=TextTranslationTest`
  - Expected: FAIL (`404` on `/api/translate/text`).

- [ ] **Step 3: Implement `config/translation.php`, `TranslationManager`, all 4 providers, and `TranslateController::translateText`**
  - `config/translation.php`: defines `provider`, `api_key`, `model`, `strict`, `languages` (`en`, `km`, `es`, `fr`, `zh`, `ja` with display names), and `tones` (`formal`, `casual`, `business` with style instructions).
  - `DemoTranslationProvider`: includes curated phrase translations across all 6 languages + 3 tones (e.g., greetings/common sentences) and a clean readable fallback `[Demo · TargetLang · Tone] <text>` for arbitrary text so users can verify tone & language changes immediately without an API key.
  - `GeminiTranslationProvider`: calls Gemini `generateContent` REST endpoint (`https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent`) with a clear system prompt enforcing target language + tone; `translateBatch` sends numbered/JSON array prompt and parses JSON array response cleanly.
  - `OpenAiTranslationProvider`: calls `https://api.openai.com/v1/chat/completions` (configurable base URL via `TRANSLATION_BASE_URL` for OpenAI-compatible APIs) with JSON batching for `translateBatch`.
  - `GoogleTranslateProvider`: calls `https://translation.googleapis.com/language/translate/v2` supporting array `q` natively for `translateBatch`.
  - `TranslationManager`: resolves active driver; updates `/api/health` to also report `driver()->name()` and `driver()->isDemo()`.
  - `TranslateController::translateText`: validates inputs, short-circuits `source_lang === target_lang` returning original text (still logging usage), reads optional user via `$request->user('sanctum')`, logs to `translation_logs`.

- [ ] **Step 4: Run tests to verify they pass and commit**
  - Run: `php artisan test --filter=TextTranslationTest`
  - Expected: PASS (6 tests).
  - Commit: `git add backend && git commit -m "feat: add pluggable translation providers and text translation API"`

---

### Task 4: Document Translation Service (`.txt` & `.docx`) & Endpoint

**Files:**
- Create: `backend/app/Services/DocumentTranslationService.php`
- Modify: `backend/app/Http/Controllers/Api/TranslateController.php` (add `translateDocument`)
- Modify: `backend/routes/api.php`
- Test: `backend/tests/Feature/DocumentTranslationTest.php`

**Interfaces:**
- Consumes: `TranslationManager` / `TranslationProviderInterface::translateBatch` from Task 3; `TranslationLog` from Task 1.
- Produces:
  - `DocumentTranslationService::translateFile(UploadedFile $file, string $sourceLang, string $targetLang, string $tone): array` returning `['path' => string, 'download_name' => string, 'mime' => string, 'char_count' => int, 'provider' => string, 'demo_mode' => bool]`.
  - `POST /api/translate/document` accepting `multipart/form-data` (`file` `.txt`|`.docx` max 5120 KB, `source_lang`, `target_lang`, `tone`) -> `200` binary file download with `Content-Disposition: attachment; filename="translated_<name>.<ext>"`, `X-Translation-Provider`, `X-Demo-Mode`, deleting temp file after send (`deleteFileAfterSend(true)`).

- [ ] **Step 1: Write the failing test `backend/tests/Feature/DocumentTranslationTest.php`**

```php
<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;
use ZipArchive;

class DocumentTranslationTest extends TestCase
{
    use RefreshDatabase;

    private function createSampleDocx(string $paragraphText): UploadedFile
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'test_docx_') . '.docx';
        $zip = new ZipArchive();
        $zip->open($tmpPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
        $zip->addFromString('word/document.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:pPr><w:pStyle w:val="Heading1"/></w:pPr><w:r><w:t>' . htmlspecialchars($paragraphText, ENT_XML1) . '</w:t></w:r></w:p></w:body></w:document>');
        $zip->close();

        return new UploadedFile($tmpPath, 'sample.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true);
    }

    public function test_txt_document_can_be_translated_and_logged(): void
    {
        $file = UploadedFile::fake()->createWithContent('notes.txt', "Hello\n\nThank you");

        $response = $this->withHeader('X-Visitor-Id', 'doc-visitor-1')
            ->post('/api/translate/document', [
                'file' => $file,
                'source_lang' => 'en',
                'target_lang' => 'fr',
                'tone' => 'business',
            ]);

        $response->assertOk()
            ->assertHeader('X-Translation-Provider', 'demo')
            ->assertHeader('X-Demo-Mode', 'true');

        $this->assertStringContainsString('translated_notes.txt', (string) $response->headers->get('Content-Disposition'));
        $this->assertNotEmpty($response->streamedContent());

        $this->assertDatabaseHas('translation_logs', [
            'visitor_id' => 'doc-visitor-1',
            'type' => 'document',
            'file_extension' => 'txt',
            'target_lang' => 'fr',
            'tone' => 'business',
        ]);
    }

    public function test_docx_document_preserves_xml_styles_and_translates_paragraphs(): void
    {
        $file = $this->createSampleDocx('Hello');

        $response = $this->post('/api/translate/document', [
            'file' => $file,
            'source_lang' => 'en',
            'target_lang' => 'es',
            'tone' => 'formal',
        ]);

        $response->assertOk();
        $outTmp = tempnam(sys_get_temp_dir(), 'out_docx_') . '.docx';
        file_put_contents($outTmp, $response->streamedContent());

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($outTmp) === true);
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        @unlink($outTmp);

        $this->assertIsString($xml);
        $this->assertStringContainsString('Heading1', $xml);
        $this->assertStringNotContainsString('>Hello<', $xml);

        $this->assertDatabaseHas('translation_logs', [
            'type' => 'document',
            'file_extension' => 'docx',
            'target_lang' => 'es',
        ]);
    }

    public function test_rejects_unsupported_file_extension(): void
    {
        $file = UploadedFile::fake()->create('report.pdf', 10, 'application/pdf');

        $this->postJson('/api/translate/document', [
            'file' => $file,
            'source_lang' => 'en',
            'target_lang' => 'km',
            'tone' => 'formal',
        ])->assertStatus(422);
    }

    public function test_rejects_corrupt_docx_archive_cleanly(): void
    {
        $file = UploadedFile::fake()->createWithContent('broken.docx', 'not a real zip file');

        $this->postJson('/api/translate/document', [
            'file' => $file,
            'source_lang' => 'en',
            'target_lang' => 'km',
            'tone' => 'formal',
        ])->assertStatus(422)
            ->assertJsonStructure(['message']);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**
  - Run: `php artisan test --filter=DocumentTranslationTest`
  - Expected: FAIL (`404` on `/api/translate/document`).

- [ ] **Step 3: Implement `DocumentTranslationService` and `TranslateController::translateDocument`**
  - `.txt`: read contents, split paragraphs (`/\R{2,}/`), batch up to ~3,000 chars per call to `translateBatch`, join back with `\n\n`, write to temp file.
  - `.docx`: copy upload to temp file, open with `ZipArchive`, validate `word/document.xml` exists (throw `ValidationException` on invalid archive/XML and unlink temp file immediately in `catch`), parse with `DOMDocument` (`LIBXML_NONET` to block XXE), find all `<w:p>` paragraphs with non-empty concatenated `<w:t>` text, translate via `translateBatch`, replace first `<w:t>` node's `nodeValue` (setting `xml:space="preserve"`) and clear sibling `<w:t>` nodes in the same paragraph, save XML back into archive, close zip.
  - `TranslateController::translateDocument`: validate `file` (required, file, max:5120, extension in `txt,docx`), `source_lang`, `target_lang`, `tone`; log to `translation_logs`; return `response()->download($result['path'], $result['download_name'], [...])->deleteFileAfterSend(true)`.

- [ ] **Step 4: Run tests to verify they pass and commit**
  - Run: `php artisan test --filter=DocumentTranslationTest`
  - Expected: PASS (4 tests).
  - Commit: `git add backend && git commit -m "feat: add .txt and .docx document translation service and endpoint"`

---

### Task 5: Admin-Only Analytics Endpoint (`GET /api/admin/stats`)

**Files:**
- Create: `backend/app/Http/Controllers/Api/AdminStatsController.php`
- Modify: `backend/routes/api.php`
- Test: `backend/tests/Feature/AdminStatsTest.php`

**Interfaces:**
- Consumes: `User`, `TranslationLog` from Task 1; `EnsureUserIsAdmin` (`'admin'`) middleware from Task 2.
- Produces:
  - `GET /api/admin/stats` (`['auth:sanctum', 'admin']`) -> `200` JSON:
    - `summary`: `{ total_unique_people, registered_users, active_registered_users, unique_guest_visitors, total_translations, text_translations, document_translations, today_translations }`
    - `by_language_pair`: `[{ source_lang, target_lang, count }]` (top 10)
    - `by_tone`: `[{ tone, count }]`
    - `daily_last_7_days`: `[{ date: "YYYY-MM-DD", count }]` (always 7 consecutive days ending today)
    - `recent_logs`: latest 20 logs with `id, user_name, user_email, visitor_id, type, source_lang, target_lang, tone, char_count, provider, file_extension, created_at`
    - `users`: all users with `id, name, email, role, translations_count, created_at`

- [ ] **Step 1: Write the failing test `backend/tests/Feature/AdminStatsTest.php`**

```php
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
            'visitor_id' => 'user:' . $user->id,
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
```

- [ ] **Step 2: Run test to verify it fails**
  - Run: `php artisan test --filter=AdminStatsTest`
  - Expected: FAIL (`404` on `/api/admin/stats`).

- [ ] **Step 3: Implement `AdminStatsController::index` and wire route**
  - Ensure all SQL queries are portable across both SQLite and PostgreSQL (use PHP Carbon date loop for `daily_last_7_days` instead of dialect-specific SQL date functions).
  - Register `Route::middleware(['auth:sanctum', 'admin'])->get('/admin/stats', [AdminStatsController::class, 'index']);`.

- [ ] **Step 4: Run full Laravel test suite and commit**
  - Run: `php artisan test`
  - Expected: ALL backend tests PASS.
  - Commit: `git add backend && git commit -m "feat: add admin-only usage analytics endpoint"`

---

### Task 6: React (Vite) Frontend — Core Translator, Tone, Voice Input & Document Upload

**Files:**
- Create: `frontend/` (Vite React scaffold + `lucide-react`, `vitest`, `@testing-library/react`, `@testing-library/jest-dom`, `jsdom`)
- Create: `frontend/.env.example`
- Create: `frontend/src/constants/translation.js`
- Create: `frontend/src/api/client.js`
- Create: `frontend/src/hooks/useSpeechRecognition.js`
- Create: `frontend/src/components/Navbar.jsx`
- Create: `frontend/src/components/TextTranslator.jsx`
- Create: `frontend/src/components/DocumentTranslator.jsx`
- Modify: `frontend/index.html` (load `Inter` + `Noto Sans Khmer` Google Fonts, page title)
- Modify: `frontend/src/index.css` (clean modern UI design system, light slate/indigo theme, responsive layout)
- Modify: `frontend/src/App.jsx`
- Test: `frontend/src/components/__tests__/Translator.test.jsx`

**Interfaces:**
- Consumes: Backend endpoints `/api/health`, `/api/translate/text`, `/api/translate/document` from Tasks 1, 3, 4.
- Produces:
  - `apiClient` (`translateText`, `translateDocument`, `getHealth`, plus auth/admin helpers for Task 7) storing/reading `auth_token` and `visitor_id` in `localStorage`.
  - `useSpeechRecognition({ lang, onTranscript }) -> { isSupported, isListening, error, start, stop, toggle }`.
  - `TextTranslator` and `DocumentTranslator` sharing `{ sourceLang, setSourceLang, targetLang, setTargetLang, tone, setTone }`.

- [ ] **Step 1: Scaffold Vite React app in `frontend/` and install dependencies**
  - Run `npm create vite@latest frontend -- --template react` in `d:\Translate`.
  - Install `lucide-react` and dev deps `vitest`, `@testing-library/react`, `@testing-library/jest-dom`, `jsdom`.
  - Configure `vitest` in `frontend/vite.config.js` (`environment: 'jsdom'`, `setupFiles: './src/test/setup.js'`).

- [ ] **Step 2: Write the failing test `frontend/src/components/__tests__/Translator.test.jsx`**

```jsx
import { render, screen, fireEvent, waitFor } from '@testing-library/react';
import { describe, it, expect, vi, beforeEach } from 'vitest';
import TextTranslator from '../TextTranslator';
import DocumentTranslator from '../DocumentTranslator';
import * as api from '../../api/client';

vi.mock('../../api/client', () => ({
  translateText: vi.fn(),
  translateDocument: vi.fn(),
}));

describe('TextTranslator', () => {
  beforeEach(() => {
    vi.clearAllMocks();
    delete window.SpeechRecognition;
    delete window.webkitSpeechRecognition;
  });

  it('swaps source and target languages and text cleanly even when empty', () => {
    const setSourceLang = vi.fn();
    const setTargetLang = vi.fn();
    render(
      <TextTranslator
        sourceLang="en"
        setSourceLang={setSourceLang}
        targetLang="km"
        setTargetLang={setTargetLang}
        tone="formal"
        setTone={vi.fn()}
      />
    );

    fireEvent.click(screen.getByRole('button', { name: /swap languages/i }));
    expect(setSourceLang).toHaveBeenCalledWith('km');
    expect(setTargetLang).toHaveBeenCalledWith('en');
  });

  it('sends selected tone and languages to translateText API and copies result', async () => {
    api.translateText.mockResolvedValue({
      translated_text: 'សួស្តី',
      provider: 'demo',
      demo_mode: true,
    });

    render(
      <TextTranslator
        sourceLang="en"
        setSourceLang={vi.fn()}
        targetLang="km"
        setTargetLang={vi.fn()}
        tone="business"
        setTone={vi.fn()}
      />
    );

    fireEvent.change(screen.getByPlaceholderText(/enter text to translate/i), {
      target: { value: 'Hello' },
    });
    fireEvent.click(screen.getByRole('button', { name: /^translate$/i }));

    await waitFor(() => {
      expect(api.translateText).toHaveBeenCalledWith({
        text: 'Hello',
        source_lang: 'en',
        target_lang: 'km',
        tone: 'business',
      });
      expect(screen.getByDisplayValue('សួស្តី')).toBeInTheDocument();
    });
  });

  it('disables microphone button gracefully when SpeechRecognition is unsupported', () => {
    render(
      <TextTranslator
        sourceLang="en"
        setSourceLang={vi.fn()}
        targetLang="km"
        setTargetLang={vi.fn()}
        tone="formal"
        setTone={vi.fn()}
      />
    );

    const micBtn = screen.getByRole('button', { name: /voice input/i });
    expect(micBtn).toBeDisabled();
  });
});

describe('DocumentTranslator', () => {
  it('shows validation error when a non-txt/docx file is chosen', () => {
    render(
      <DocumentTranslator
        sourceLang="en"
        setSourceLang={vi.fn()}
        targetLang="km"
        setTargetLang={vi.fn()}
        tone="formal"
        setTone={vi.fn()}
      />
    );

    const input = screen.getByLabelText(/upload document/i);
    const badFile = new File(['abc'], 'bad.pdf', { type: 'application/pdf' });
    fireEvent.change(input, { target: { files: [badFile] } });

    expect(screen.getByText(/only \.txt and \.docx/i)).toBeInTheDocument();
  });
});
```

- [ ] **Step 3: Run test to verify it fails**
  - Run: `npm test -- --run` in `frontend/`
  - Expected: FAIL (components/modules do not exist yet).

- [ ] **Step 4: Implement constants, API client, `useSpeechRecognition`, `Navbar`, `TextTranslator`, `DocumentTranslator`, CSS, and `App.jsx`**
  - `src/constants/translation.js`: defines `LANGUAGES` (`en`/`en-US`, `km`/`km-KH`, `es`/`es-ES`, `fr`/`fr-FR`, `zh`/`zh-CN`, `ja`/`ja-JP`) and `TONES` (`formal`, `casual`, `business`).
  - `src/api/client.js`: manages `X-Visitor-Id` UUID in `localStorage` and `Authorization: Bearer` token; implements `translateText`, `translateDocument` (parses `Content-Disposition` filename and returns `{ blob, filename, provider, demoMode }`), `getHealth`, plus auth & admin endpoints.
  - `src/hooks/useSpeechRecognition.js`: checks `window.SpeechRecognition || window.webkitSpeechRecognition`; toggles listening, appends finalized transcript into source text, updates `recognition.lang` when `sourceLang` changes, cleans up on unmount.
  - `TextTranslator.jsx`: language dropdowns, Swap button, Tone segmented selector (`Formal`, `Casual`, `Business`), Source textarea with char counter, Clear, and Voice Input mic button (pulsing red when listening, disabled with tooltip if unsupported), Target textarea with Translate button, loading spinner, Copy button with "Copied!" feedback, and Demo Mode info pill when `demo_mode` is true.
  - `DocumentTranslator.jsx`: drag-and-drop & file input accepting `.txt` / `.docx` (validates extension and <= 5 MB client-side), shared language & tone controls, Translate & Download button triggering automatic browser file download.

- [ ] **Step 5: Run tests & build to verify and commit**
  - Run: `npm test -- --run` and `npm run build` in `frontend/`
  - Expected: PASS (4 tests) and clean Vite production build.
  - Commit: `git add frontend && git commit -m "feat: build React translator UI with tone, voice input, and document upload"`

---

### Task 7: React Frontend — Auth Modal, Session Persistence & Admin-Only Analytics Dashboard

**Files:**
- Create: `frontend/src/context/AuthContext.jsx`
- Create: `frontend/src/components/AuthModal.jsx`
- Create: `frontend/src/components/AdminDashboard.jsx`
- Modify: `frontend/src/components/Navbar.jsx`
- Modify: `frontend/src/App.jsx`
- Modify: `frontend/src/main.jsx`
- Test: `frontend/src/components/__tests__/AdminAccess.test.jsx`

**Interfaces:**
- Consumes: Auth endpoints (`/api/auth/*`) from Task 2, Admin endpoint (`/api/admin/stats`) from Task 5, `apiClient` from Task 6.
- Produces:
  - `AuthProvider` & `useAuth()` -> `{ user, loading, isAdmin, login, register, logout }`.
  - Admin tab in `Navbar` rendered ONLY when `user?.role === 'admin'`.
  - `AdminDashboard` showing KPI cards (`Total Unique People`, `Registered Users`, `Guest Visitors`, `Total Translations`, `Documents Translated`, `Today`), 7-day usage bar chart, Language Pairs breakdown, Tone breakdown, Registered Users table, and Recent Translations table.

- [ ] **Step 1: Write the failing test `frontend/src/components/__tests__/AdminAccess.test.jsx`**

```jsx
import { render, screen, waitFor } from '@testing-library/react';
import { describe, it, expect, vi, beforeEach } from 'vitest';
import App from '../../App';
import { AuthProvider } from '../../context/AuthContext';
import * as api from '../../api/client';

vi.mock('../../api/client', () => ({
  getToken: vi.fn(),
  setToken: vi.fn(),
  clearToken: vi.fn(),
  getMe: vi.fn(),
  getHealth: vi.fn().mockResolvedValue({ status: 'ok', provider: 'demo', demo_mode: true }),
  getAdminStats: vi.fn(),
  loginUser: vi.fn(),
  registerUser: vi.fn(),
  logoutUser: vi.fn(),
  translateText: vi.fn(),
  translateDocument: vi.fn(),
}));

describe('Admin-only visibility', () => {
  beforeEach(() => vi.clearAllMocks());

  it('hides Admin tab for guests and regular users', async () => {
    api.getToken.mockReturnValue('user-token');
    api.getMe.mockResolvedValue({ user: { id: 2, name: 'Vanna', email: 'v@example.com', role: 'user' } });

    render(<AuthProvider><App /></AuthProvider>);

    await waitFor(() => expect(screen.getByText('Vanna')).toBeInTheDocument());
    expect(screen.queryByRole('button', { name: /admin/i })).not.toBeInTheDocument();
  });

  it('shows Admin tab only when logged-in user has admin role', async () => {
    api.getToken.mockReturnValue('admin-token');
    api.getMe.mockResolvedValue({ user: { id: 1, name: 'Admin', email: 'admin@example.com', role: 'admin' } });
    api.getAdminStats.mockResolvedValue({
      summary: {
        total_unique_people: 12,
        registered_users: 5,
        active_registered_users: 4,
        unique_guest_visitors: 7,
        total_translations: 42,
        text_translations: 35,
        document_translations: 7,
        today_translations: 8,
      },
      by_language_pair: [{ source_lang: 'en', target_lang: 'km', count: 20 }],
      by_tone: [{ tone: 'formal', count: 25 }],
      daily_last_7_days: [{ date: '2026-12-26', count: 8 }],
      recent_logs: [],
      users: [{ id: 1, name: 'Admin', email: 'admin@example.com', role: 'admin', translations_count: 3, created_at: '2026-12-26T00:00:00Z' }],
    });

    render(<AuthProvider><App /></AuthProvider>);

    await waitFor(() => expect(screen.getByRole('button', { name: /admin/i })).toBeInTheDocument());
  });
});
```

- [ ] **Step 2: Run test to verify it fails**
  - Run: `npm test -- --run` in `frontend/`
  - Expected: FAIL (`AuthContext` / `AdminDashboard` not created yet).

- [ ] **Step 3: Implement `AuthContext`, `AuthModal`, `AdminDashboard`, and integrate into `Navbar` & `App.jsx`**
  - `AuthModal`: tabbed Sign In / Create Account dialog with validation error display and loading states.
  - `AdminDashboard`: fetches `getAdminStats()`, renders KPI cards, clean responsive bar charts (pure CSS/SVG — no heavy charting library needed), Users table, Recent Activity table, and Refresh button.
  - Guard `activeTab`: if a user logs out while on `admin` tab, immediately reset `activeTab` to `'text'`.

- [ ] **Step 4: Run tests & build to verify and commit**
  - Run: `npm test -- --run` and `npm run build` in `frontend/`
  - Expected: ALL frontend tests PASS and Vite build succeeds.
  - Commit: `git add frontend && git commit -m "feat: add user authentication modal and admin-only analytics dashboard"`

---

### Task 8: Vercel & Render Deployment Configs + Learning-Friendly README

**Files:**
- Create: `frontend/vercel.json`
- Create: `backend/Dockerfile`
- Create: `backend/docker/entrypoint.sh`
- Create: `backend/.dockerignore`
- Create: `render.yaml`
- Create: `README.md`

**Interfaces:**
- Consumes: Completed `frontend/` (Tasks 6–7) and `backend/` (Tasks 1–5).
- Produces:
  - `frontend/vercel.json` rewriting all routes to `/index.html`.
  - `backend/Dockerfile` (`php:8.2-apache`, installs `pdo_pgsql`, `pdo_sqlite`, `zip`, `mbstring`, `libpq-dev`, `libzip-dev`, enables `mod_rewrite`, points Apache `DocumentRoot` to `/var/www/html/public`, binds dynamically to Render's `$PORT`).
  - `backend/docker/entrypoint.sh`: adjusts Apache port to `${PORT:-8080}`, caches Laravel config/routes, runs `php artisan migrate --force`, runs `php artisan db:seed --class=AdminUserSeeder --force`, starts `apache2-foreground`.
  - `render.yaml`: Render Blueprint defining the Docker web service (`rootDir: backend`, `healthCheckPath: /api/health`) and a Render PostgreSQL database wired via `DATABASE_URL` + `DB_CONNECTION=pgsql`, plus env placeholders (`APP_KEY`, `FRONTEND_URL`, `TRANSLATION_PROVIDER`, `TRANSLATION_API_KEY`, `ADMIN_EMAIL`, `ADMIN_PASSWORD`).
  - `README.md`: Step-by-step guide for running locally on Windows, plugging in a Gemini / OpenAI / Google Translate API key, signing in as Admin, and deploying `frontend/` to Vercel + `backend/` to Render.

- [ ] **Step 1: Create `frontend/vercel.json`, `backend/Dockerfile`, `backend/docker/entrypoint.sh`, `backend/.dockerignore`, `render.yaml`, and `README.md`**
- [ ] **Step 2: Run full end-to-end verification across backend and frontend**
  - Run `php artisan test` in `backend/` -> verify 100% pass.
  - Run `npm test -- --run` and `npm run build` in `frontend/` -> verify 100% pass & clean build.
  - Smoke-test live API server locally in a single command (start `php artisan serve`, probe `/api/health`, `/api/translate/text`, and `/api/admin/stats`, then stop).
- [ ] **Step 3: Commit**
  - Commit: `git add . && git commit -m "chore: add Vercel, Render Docker/Blueprint configs, and setup guide"`
