<?php

namespace App\Services\Translation;

class DemoTranslationProvider implements TranslationProviderInterface
{
    private const PHRASES = [
        'hello' => [
            'km' => ['formal' => 'ជម្រាបសួរ', 'casual' => 'សួស្តី', 'business' => 'ជម្រាបសួរ សូមស្វាគមន៍'],
            'es' => ['formal' => 'Buenos días', 'casual' => 'Hola', 'business' => 'Estimado/a, saludos cordiales'],
            'fr' => ['formal' => 'Bonjour', 'casual' => 'Salut', 'business' => 'Bonjour, ravi de vous contacter'],
            'zh' => ['formal' => '您好', 'casual' => '你好', 'business' => '您好，很高兴与您联系'],
            'ja' => ['formal' => 'こんにちは', 'casual' => 'やあ', 'business' => 'お世話になっております'],
            'en' => ['formal' => 'Hello', 'casual' => 'Hey', 'business' => 'Good day'],
        ],
        'hello, how are you?' => [
            'km' => ['formal' => 'ជម្រាបសួរ តើលោកអ្នកសុខសប្បាយជាទេ?', 'casual' => 'សួស្តី សុខសប្បាយអត់?', 'business' => 'ជម្រាបសួរ សង្ឃឹមថាលោកអ្នកមានសុខភាពល្អ។'],
            'es' => ['formal' => 'Buenos días, ¿cómo está usted?', 'casual' => '¡Hola! ¿Cómo estás?', 'business' => 'Saludos cordiales, espero que se encuentre muy bien.'],
            'fr' => ['formal' => 'Bonjour, comment allez-vous ?', 'casual' => 'Salut, ça va ?', 'business' => 'Bonjour, j’espère que vous allez bien.'],
            'zh' => ['formal' => '您好，请问您近来可好？', 'casual' => '你好，最近怎么样？', 'business' => '您好，祝您工作顺利。'],
            'ja' => ['formal' => 'こんにちは、お元気でいらっしゃいますか。', 'casual' => 'やあ、元気？', 'business' => 'お世話になっております。いかがお過ごしでしょうか。'],
            'en' => ['formal' => 'Hello, how do you do?', 'casual' => 'Hey, how are you?', 'business' => 'Good day, I hope you are doing well.'],
        ],
        'good morning' => [
            'km' => ['formal' => 'អរុណសួស្តី លោកអ្នក', 'casual' => 'អរុណសួស្តី!', 'business' => 'អរុណសួស្តី សូមជូនពរថ្ងៃការងារល្អ'],
            'es' => ['formal' => 'Muy buenos días', 'casual' => '¡Buenos días!', 'business' => 'Buenos días, le deseo una excelente jornada'],
            'fr' => ['formal' => 'Bonjour à vous', 'casual' => 'Coucou, bon matin !', 'business' => 'Bonjour, je vous souhaite une excellente journée'],
            'zh' => ['formal' => '早上好，祝您安好', 'casual' => '早安！', 'business' => '早上好，祝您工作愉快'],
            'ja' => ['formal' => 'おはようございます', 'casual' => 'おはよう！', 'business' => 'おはようございます。本日もよろしくお願いいたします'],
            'en' => ['formal' => 'Good morning', 'casual' => 'Morning!', 'business' => 'Good morning, wishing you a productive day'],
        ],
        'thank you' => [
            'km' => ['formal' => 'សូមអរគុណយ៉ាងជ្រាលជ្រៅ', 'casual' => 'អរគុណណាស់!', 'business' => 'សូមថ្លែងអំណរគុណចំពោះកិច្ចសហការរបស់លោកអ្នក'],
            'es' => ['formal' => 'Muchas gracias', 'casual' => '¡Gracias!', 'business' => 'Le agradecemos sinceramente su colaboración'],
            'fr' => ['formal' => 'Je vous remercie vivement', 'casual' => 'Merci beaucoup !', 'business' => 'Nous vous remercions pour votre collaboration'],
            'zh' => ['formal' => '非常感谢您', 'casual' => '谢谢！', 'business' => '感谢您的支持与配合'],
            'ja' => ['formal' => '誠にありがとうございます', 'casual' => 'ありがとう！', 'business' => 'ご協力いただき誠にありがとうございます'],
            'en' => ['formal' => 'Thank you very much', 'casual' => 'Thanks!', 'business' => 'Thank you for your cooperation'],
        ],
    ];

    public function name(): string
    {
        return 'demo';
    }

    public function isDemo(): bool
    {
        return true;
    }

    public function translate(string $text, string $sourceLang, string $targetLang, string $tone): string
    {
        $trimmed = trim($text);
        if ($trimmed === '' || $sourceLang === $targetLang) {
            return $text;
        }

        $normalized = mb_strtolower($trimmed);
        if (isset(self::PHRASES[$normalized][$targetLang][$tone])) {
            return self::PHRASES[$normalized][$targetLang][$tone];
        }

        $langLabel = config("translation.languages.{$targetLang}", strtoupper($targetLang));
        $toneLabel = ucfirst($tone);

        return "[Demo · {$langLabel} · {$toneLabel}] {$trimmed}";
    }

    public function translateBatch(array $texts, string $sourceLang, string $targetLang, string $tone): array
    {
        return array_map(
            fn (string $item) => $this->translate($item, $sourceLang, $targetLang, $tone),
            $texts
        );
    }
}
