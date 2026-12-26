<?php

namespace App\Services\Translation;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class GeminiTranslationProvider implements TranslationProviderInterface
{
    public function __construct(
        private readonly string $apiKey,
        private readonly string $model = 'gemini-2.5-flash',
    ) {}

    public function name(): string
    {
        return 'gemini';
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

        $sourceName = config("translation.languages.{$sourceLang}", $sourceLang);
        $targetName = config("translation.languages.{$targetLang}", $targetLang);
        $toneGuide = config("translation.tones.{$tone}", '');

        $prompt = "Translate the following text from {$sourceName} to {$targetName}.\n"
            ."Tone requirement ({$tone}): {$toneGuide}\n"
            ."Return ONLY the translated text with no quotes, markdown, or explanations.\n\n"
            .$text;

        return trim($this->callGemini($prompt));
    }

    public function translateBatch(array $texts, string $sourceLang, string $targetLang, string $tone): array
    {
        if ($texts === []) {
            return [];
        }

        if ($sourceLang === $targetLang) {
            return $texts;
        }

        $sourceName = config("translation.languages.{$sourceLang}", $sourceLang);
        $targetName = config("translation.languages.{$targetLang}", $targetLang);
        $toneGuide = config("translation.tones.{$tone}", '');

        $payload = json_encode(array_values($texts), JSON_UNESCAPED_UNICODE);
        $prompt = "Translate every string in this JSON array from {$sourceName} to {$targetName}.\n"
            ."Tone requirement ({$tone}): {$toneGuide}\n"
            ."Return ONLY a valid JSON array of translated strings with the exact same length and order. Do not wrap in markdown fences.\n\n"
            .$payload;

        $raw = trim($this->callGemini($prompt));
        $cleaned = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $raw) ?? $raw;
        $decoded = json_decode($cleaned, true);

        if (is_array($decoded) && count($decoded) === count($texts)) {
            return array_values(array_map(static fn ($v) => (string) $v, $decoded));
        }

        return array_map(
            fn (string $item) => $this->translate($item, $sourceLang, $targetLang, $tone),
            $texts
        );
    }

    private function callGemini(string $prompt): string
    {
        $model = $this->model !== '' ? $this->model : 'gemini-2.5-flash';
        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent";

        $response = Http::withHeaders(['x-goog-api-key' => $this->apiKey])
            ->timeout(45)
            ->post($url, [
            'contents' => [
                ['parts' => [['text' => $prompt]]],
            ],
            'generationConfig' => [
                'temperature' => 0.2,
            ],
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('Gemini translation API request failed: '.$response->status());
        }

        $text = data_get($response->json(), 'candidates.0.content.parts.0.text');
        if (! is_string($text)) {
            throw new RuntimeException('Gemini translation API returned an unexpected response.');
        }

        return $text;
    }
}
