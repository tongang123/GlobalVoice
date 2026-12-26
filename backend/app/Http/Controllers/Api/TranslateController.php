<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TranslationLog;
use App\Services\DocumentTranslationService;
use App\Services\Translation\TranslationManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class TranslateController extends Controller
{
    public function __construct(
        private readonly TranslationManager $translationManager,
        private readonly DocumentTranslationService $documentService,
    ) {}

    public function translateText(Request $request): JsonResponse
    {
        $languages = array_keys(config('translation.languages', []));
        $tones = array_keys(config('translation.tones', []));

        $validated = $request->validate([
            'text' => ['required', 'string', 'max:10000'],
            'source_lang' => ['required', 'string', Rule::in($languages)],
            'target_lang' => ['required', 'string', Rule::in($languages)],
            'tone' => ['required', 'string', Rule::in($tones)],
        ]);

        $driver = $this->translationManager->driver();

        $translatedText = $validated['source_lang'] === $validated['target_lang']
            ? $validated['text']
            : $driver->translate(
                $validated['text'],
                $validated['source_lang'],
                $validated['target_lang'],
                $validated['tone']
            );

        $user = $request->user('sanctum');
        $visitorId = $this->resolveVisitorId($request, $user?->id);

        TranslationLog::create([
            'user_id' => $user?->id,
            'visitor_id' => $visitorId,
            'type' => 'text',
            'source_lang' => $validated['source_lang'],
            'target_lang' => $validated['target_lang'],
            'tone' => $validated['tone'],
            'char_count' => mb_strlen($validated['text']),
            'provider' => $driver->name(),
            'file_extension' => null,
        ]);

        return response()->json([
            'translated_text' => $translatedText,
            'provider' => $driver->name(),
            'demo_mode' => $driver->isDemo(),
        ]);
    }

    public function translateDocument(Request $request): BinaryFileResponse
    {
        $languages = array_keys(config('translation.languages', []));
        $tones = array_keys(config('translation.tones', []));

        $validated = $request->validate([
            'file' => ['required', 'file', 'max:5120', 'extensions:txt,docx'],
            'source_lang' => ['required', 'string', Rule::in($languages)],
            'target_lang' => ['required', 'string', Rule::in($languages)],
            'tone' => ['required', 'string', Rule::in($tones)],
        ]);

        $result = $this->documentService->translateFile(
            $request->file('file'),
            $validated['source_lang'],
            $validated['target_lang'],
            $validated['tone']
        );

        $user = $request->user('sanctum');
        $visitorId = $this->resolveVisitorId($request, $user?->id);

        TranslationLog::create([
            'user_id' => $user?->id,
            'visitor_id' => $visitorId,
            'type' => 'document',
            'source_lang' => $validated['source_lang'],
            'target_lang' => $validated['target_lang'],
            'tone' => $validated['tone'],
            'char_count' => $result['char_count'],
            'provider' => $result['provider'],
            'file_extension' => $result['extension'],
        ]);

        return response()->download(
            $result['path'],
            $result['download_name'],
            [
                'Content-Type' => $result['mime'],
                'X-Translation-Provider' => $result['provider'],
                'X-Demo-Mode' => $result['demo_mode'] ? 'true' : 'false',
            ]
        )->deleteFileAfterSend(true);
    }

    protected function resolveVisitorId(Request $request, ?int $userId): string
    {
        $header = trim((string) $request->header('X-Visitor-Id', ''));
        if ($header !== '') {
            return Str::limit($header, 64, '');
        }

        if ($userId !== null) {
            return 'user:'.$userId;
        }

        return 'ip:'.substr(hash('sha256', (string) $request->ip()), 0, 24);
    }
}
