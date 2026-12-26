<?php

namespace App\Services\Translation;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Zero-API-key free translation driver backed by MyMemory public REST API.
 * Supports English, Khmer, Spanish, French, Chinese, and Japanese out of the box.
 * For AI-powered Formal / Casual / Business tone rewriting, set
 * TRANSLATION_PROVIDER=gemini (or openai) + TRANSLATION_API_KEY in .env.
 */
class FreeTranslationProvider implements TranslationProviderInterface
{
    private const MAX_CHUNK_BYTES = 450;

    private const LANG_MAP = [
        'en' => 'en',
        'km' => 'km',
        'es' => 'es',
        'fr' => 'fr',
        'zh' => 'zh-CN',
        'ja' => 'ja',
    ];

    public function name(): string
    {
        return 'free';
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

        $chunks = $this->splitIntoChunks($text);
        $translatedChunks = [];

        foreach ($chunks as $chunk) {
            if (trim($chunk) === '') {
                $translatedChunks[] = $chunk;
                continue;
            }
            $translatedChunks[] = $this->callMyMemory($chunk, $sourceLang, $targetLang);
        }

        return implode(' ', $translatedChunks);
    }

    public function translateBatch(array $texts, string $sourceLang, string $targetLang, string $tone): array
    {
        return array_map(
            fn (string $item) => $this->translate($item, $sourceLang, $targetLang, $tone),
            $texts
        );
    }

    private function callMyMemory(string $chunk, string $sourceLang, string $targetLang): string
    {
        $src = self::LANG_MAP[$sourceLang] ?? $sourceLang;
        $dst = self::LANG_MAP[$targetLang] ?? $targetLang;

        $response = Http::timeout(20)->get('https://api.mymemory.translated.net/get', [
            'q' => $chunk,
            'langpair' => "{$src}|{$dst}",
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('Free translation service request failed: '.$response->status());
        }

        $translated = data_get($response->json(), 'responseData.translatedText');
        if (! is_string($translated) || $translated === '') {
            throw new RuntimeException('Free translation service returned an empty translation.');
        }

        return html_entity_decode($translated, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * Split long text into <= MAX_CHUNK_BYTES UTF-8 chunks along sentence/word boundaries.
     *
     * @return list<string>
     */
    private function splitIntoChunks(string $text): array
    {
        if (strlen($text) <= self::MAX_CHUNK_BYTES) {
            return [$text];
        }

        $sentences = preg_split('/(?<=[.!?។。！？\n])\s+/u', trim($text)) ?: [$text];
        $chunks = [];
        $current = '';

        foreach ($sentences as $sentence) {
            if (strlen($sentence) > self::MAX_CHUNK_BYTES) {
                if ($current !== '') {
                    $chunks[] = $current;
                    $current = '';
                }
                foreach ($this->hardSplitUtf8($sentence) as $part) {
                    $chunks[] = $part;
                }
                continue;
            }

            $candidate = $current === '' ? $sentence : "{$current} {$sentence}";
            if (strlen($candidate) > self::MAX_CHUNK_BYTES) {
                $chunks[] = $current;
                $current = $sentence;
            } else {
                $current = $candidate;
            }
        }

        if ($current !== '') {
            $chunks[] = $current;
        }

        return $chunks;
    }

    /**
     * @return list<string>
     */
    private function hardSplitUtf8(string $text): array
    {
        $parts = [];
        $remaining = $text;

        while (strlen($remaining) > self::MAX_CHUNK_BYTES) {
            $slice = mb_strcut($remaining, 0, self::MAX_CHUNK_BYTES, 'UTF-8');
            $lastSpace = strrpos($slice, ' ');
            if ($lastSpace !== false && $lastSpace > 100) {
                $slice = substr($slice, 0, $lastSpace);
            }
            $parts[] = trim($slice);
            $remaining = ltrim(substr($remaining, strlen($slice)));
        }

        if ($remaining !== '') {
            $parts[] = $remaining;
        }

        return $parts;
    }
}
