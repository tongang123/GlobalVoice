<?php

namespace App\Services\Translation;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class OpenAiTranslationProvider implements TranslationProviderInterface
{
    public function __construct(
        private readonly string $apiKey,
        private readonly string $model = 'gpt-4o-mini',
        private readonly string $baseUrl = 'https://api.openai.com/v1',
    ) {}

    public function name(): string
    {
        return 'openai';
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

        $system = "You are a professional translator. Translate from {$sourceName} to {$targetName}. "
            ."Tone ({$tone}): {$toneGuide} Return ONLY the translated text.";

        return trim($this->chat($system, $text));
    }

    public function translateBatch(array $texts, string $sourceLang, string $targetLang, string $tone): array
    {
        if ($texts === [] || $sourceLang === $targetLang) {
            return $texts;
        }

        $sourceName = config("translation.languages.{$sourceLang}", $sourceLang);
        $targetName = config("translation.languages.{$targetLang}", $targetLang);
        $toneGuide = config("translation.tones.{$tone}", '');

        $system = "You are a professional translator. Translate each string in the input JSON array from {$sourceName} to {$targetName}. "
            ."Tone ({$tone}): {$toneGuide} Return ONLY a raw JSON array of strings with identical length and order.";

        $raw = trim($this->chat($system, json_encode(array_values($texts), JSON_UNESCAPED_UNICODE)));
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

    private function chat(string $system, string $user): string
    {
        $base = rtrim($this->baseUrl !== '' ? $this->baseUrl : 'https://api.openai.com/v1', '/');
        $model = $this->model !== '' ? $this->model : 'gpt-4o-mini';

        $response = Http::withToken($this->apiKey)
            ->timeout(45)
            ->post("{$base}/chat/completions", [
                'model' => $model,
                'temperature' => 0.2,
                'messages' => [
                    ['role' => 'system', 'content' => $system],
                    ['role' => 'user', 'content' => $user],
                ],
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('OpenAI translation API request failed: '.$response->status());
        }

        $content = data_get($response->json(), 'choices.0.message.content');
        if (! is_string($content)) {
            throw new RuntimeException('OpenAI translation API returned an unexpected response.');
        }

        return $content;
    }
}
