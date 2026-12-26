<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TranslationLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AdminStatsController extends Controller
{
    public function index(): JsonResponse
    {
        $registeredUsers = User::count();
        $activeRegisteredUsers = TranslationLog::whereNotNull('user_id')
            ->distinct('user_id')
            ->count('user_id');
        $uniqueGuestVisitors = TranslationLog::whereNull('user_id')
            ->distinct('visitor_id')
            ->count('visitor_id');

        $totalTranslations = TranslationLog::count();
        $textTranslations = TranslationLog::where('type', 'text')->count();
        $documentTranslations = TranslationLog::where('type', 'document')->count();
        $todayTranslations = TranslationLog::where('created_at', '>=', Carbon::today())->count();

        $byLanguagePair = TranslationLog::select('source_lang', 'target_lang', DB::raw('COUNT(*) as count'))
            ->groupBy('source_lang', 'target_lang')
            ->orderByDesc('count')
            ->limit(10)
            ->get()
            ->map(fn ($row) => [
                'source_lang' => $row->source_lang,
                'target_lang' => $row->target_lang,
                'count' => (int) $row->count,
            ])
            ->values();

        $byTone = TranslationLog::select('tone', DB::raw('COUNT(*) as count'))
            ->groupBy('tone')
            ->orderByDesc('count')
            ->get()
            ->map(fn ($row) => [
                'tone' => $row->tone,
                'count' => (int) $row->count,
            ])
            ->values();

        $startDate = Carbon::today()->subDays(6);
        $recentTimestamps = TranslationLog::where('created_at', '>=', $startDate)
            ->pluck('created_at');

        $countsByDate = [];
        foreach ($recentTimestamps as $ts) {
            $day = Carbon::parse($ts)->format('Y-m-d');
            $countsByDate[$day] = ($countsByDate[$day] ?? 0) + 1;
        }

        $dailyLast7Days = [];
        for ($i = 6; $i >= 0; $i--) {
            $day = Carbon::today()->subDays($i)->format('Y-m-d');
            $dailyLast7Days[] = [
                'date' => $day,
                'count' => (int) ($countsByDate[$day] ?? 0),
            ];
        }

        $recentLogs = TranslationLog::with('user:id,name,email')
            ->latest('id')
            ->limit(20)
            ->get()
            ->map(fn (TranslationLog $log) => [
                'id' => $log->id,
                'user_name' => $log->user?->name,
                'user_email' => $log->user?->email,
                'visitor_id' => $log->visitor_id,
                'type' => $log->type,
                'source_lang' => $log->source_lang,
                'target_lang' => $log->target_lang,
                'tone' => $log->tone,
                'char_count' => $log->char_count,
                'provider' => $log->provider,
                'file_extension' => $log->file_extension,
                'created_at' => $log->created_at?->toIso8601String(),
            ])
            ->values();

        $users = User::withCount('translations')
            ->latest('id')
            ->get()
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'translations_count' => (int) $user->translations_count,
                'created_at' => $user->created_at?->toIso8601String(),
            ])
            ->values();

        return response()->json([
            'summary' => [
                'total_unique_people' => $registeredUsers + $uniqueGuestVisitors,
                'registered_users' => $registeredUsers,
                'active_registered_users' => $activeRegisteredUsers,
                'unique_guest_visitors' => $uniqueGuestVisitors,
                'total_translations' => $totalTranslations,
                'text_translations' => $textTranslations,
                'document_translations' => $documentTranslations,
                'today_translations' => $todayTranslations,
            ],
            'by_language_pair' => $byLanguagePair,
            'by_tone' => $byTone,
            'daily_last_7_days' => $dailyLast7Days,
            'recent_logs' => $recentLogs,
            'users' => $users,
        ]);
    }
}
