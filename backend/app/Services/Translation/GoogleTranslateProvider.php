<?php

namespace App\Services\Translation;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class GoogleTranslateProvider implements TranslationProviderInterface
{
    public function __construct(
        private readonly string $apiKey,
    ) {}

    public function name(): string
    {
        return 'google';
    }

    public function isDemo(): bool
    {
        return false;
    }

    public function translate(string $text, string $sourceLang, string $targetLang, string $tone): string
    {
        if (trim($text) === '' || $sourceLang === $targetLang) {
            return $text;
        }

        return $this->translateBatch([$text], $sourceLang, $targetLang, $tone)[0] ?? $text;
    }

    public function translateBatch(array $texts, string $sourceLang, string $targetLang, string $tone): array
    {
        if ($texts === [] || $sourceLang === $targetLang) {
            return $texts;
        }

        $response = Http::withHeaders(['x-goog-api-key' => $this->apiKey])
            ->timeout(45)
            ->post(
                'https://translation.googleapis.com/language/translate/v2',
                [
                'q' => array_values($texts),
                'source' => $sourceLang,
                'target' => $targetLang,
                'format' => 'text',
            ]
        );

        if (! $response->successful()) {
            throw new RuntimeException('Google Translate API request failed: '.$response->status());
        }

        $items = data_get($response->json(), 'data.translations', []);
        if (! is_array($items) || count($items) !== count($texts)) {
            throw new RuntimeException('Google Translate API returned an unexpected response.');
        }

        return array_values(array_map(
            static fn ($item) => html_entity_decode((string) ($item['translatedText'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            $items
        ));
    }
}
