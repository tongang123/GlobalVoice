<?php

namespace App\Services\Translation;

interface TranslationProviderInterface
{
    public function name(): string;

    public function isDemo(): bool;

    public function translate(string $text, string $sourceLang, string $targetLang, string $tone): string;

    /**
     * Translate multiple text segments in order (used for .txt/.docx paragraphs).
     *
     * @param  list<string>  $texts
     * @return list<string>
     */
    public function translateBatch(array $texts, string $sourceLang, string $targetLang, string $tone): array;
}
