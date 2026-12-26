<?php

namespace App\Services\Translation;

use RuntimeException;

class TranslationManager
{
    public function driver(): TranslationProviderInterface
    {
        $provider = strtolower((string) config('translation.provider', 'demo'));
        $apiKey = trim((string) config('translation.api_key', ''));
        $model = trim((string) config('translation.model', ''));
        $baseUrl = trim((string) config('translation.base_url', ''));
        $strict = (bool) config('translation.strict', false);

        if ($provider === 'demo') {
            return new DemoTranslationProvider();
        }

        if ($provider === 'free') {
            return new FreeTranslationProvider();
        }

        if ($apiKey === '') {
            if ($strict) {
                throw new RuntimeException("TRANSLATION_API_KEY is required for provider '{$provider}'.");
            }

            return new DemoTranslationProvider();
        }

        return match ($provider) {
            'gemini' => new GeminiTranslationProvider($apiKey, $model !== '' ? $model : 'gemini-2.5-flash'),
            'openai' => new OpenAiTranslationProvider(
                $apiKey,
                $model !== '' ? $model : 'gpt-4o-mini',
                $baseUrl !== '' ? $baseUrl : 'https://api.openai.com/v1'
            ),
            'google' => new GoogleTranslateProvider($apiKey),
            default => new DemoTranslationProvider(),
        };
    }
}
