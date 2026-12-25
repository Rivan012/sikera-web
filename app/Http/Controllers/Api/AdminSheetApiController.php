<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\GoogleSheetSyncLog;
use App\Models\User;
use App\Services\EvaluationEligibilityService;
use Illuminate\Http\JsonResponse;

class AdminSheetApiController extends Controller
{
    public function index(EvaluationEligibilityService $eligibility): JsonResponse
    {
        $syncLogs = GoogleSheetSyncLog::with('user:id,name,nim,email')
            ->latest()
            ->take(20)
            ->get()
            ->map(fn (GoogleSheetSyncLog $log): array => [
                'id' => $log->id,
                'user_id' => $log->user_id,
                'event_type' => $log->event_type,
                'student_identifier' => $log->student_identifier,
                'fakultas_prodi' => $log->fakultas_prodi,
                'payload_data' => $log->payload_data,
                'sync_status' => $log->sync_status,
                'sheet_range' => $log->sheet_range,
                'synced_at' => $log->synced_at?->toIso8601String(),
                'created_at' => $log->created_at?->toIso8601String(),
                'user' => $log->user ? [
                    'id' => $log->user->id,
                    'name' => $log->user->name,
                    'nim' => $log->user->nim,
                    'email' => $log->user->email,
                ] : null,
            ])
            ->values();

        $totalSyncCount = GoogleSheetSyncLog::count();
        $successSyncCount = GoogleSheetSyncLog::where('sync_status', 'success')->count();

        $mahasiswaUsers = User::where('role', 'mahasiswa')->get();
        $summaries = $eligibility->summarizeUsersEvaluations(
            $mahasiswaUsers->pluck('id')->all()
        );

        $respondenData = $mahasiswaUsers->map(function (User $mhs) use ($summaries): array {
            $summary = $summaries[$mhs->id] ?? null;
            $hasPre = ($summary['pretest_count'] ?? 0) > 0;
            $postScore = $summary['post_score'] ?? null;
            $nGain = $summary['n_gain_score'] ?? null;

            return [
                'user_id' => $mhs->id,
                'nim' => $mhs->nim ?? '-',
                'nama_inisial' => $mhs->initials ?? $mhs->name,
                'usia' => $mhs->usia ?? 18,
                'gender' => $mhs->gender === 'L' ? 'L' : 'P',
                'agama' => $mhs->agama ?? 'Islam',
                'prodi' => $mhs->prodi ?? '-',
                'fakultas' => $mhs->fakultas ?? '-',
                'pendidikan_terakhir' => $mhs->pendidikan_terakhir ?? 'SMA/SMK Sederajat',
                'skor_pretest' => $hasPre ? ($summary['avg_pre_score'] ?? null) : null,
                'skor_posttest' => $postScore,
                'n_gain' => $nGain,
                'status' => $postScore !== null ? 'Lengkap' : ($hasPre ? 'Pre-Test Selesai' : 'Belum Mulai'),
            ];
        })->values();

        return response()->json([
            'success' => true,
            'message' => 'Data lembar sinkronisasi Google Sheets berhasil dimuat.',
            'data' => [
                'summary' => [
                    'total_sync_count' => $totalSyncCount,
                    'success_sync_count' => $successSyncCount,
                ],
                'sync_logs' => $syncLogs,
                'responden_data' => $respondenData,
            ],
        ]);
    }
}
