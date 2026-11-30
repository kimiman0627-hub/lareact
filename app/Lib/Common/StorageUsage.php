<?php

namespace App\Lib\Common;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 관리자 대시보드용 저장소 사용량.
 *
 * - 저장소별(LOCAL/R2/NCP) 용량은 files.file_size 합계 기준 (R2 버킷을 매번 목록 조회하면 느리고 요청 요금 발생)
 * - 미니PC 디스크는 storage/ 가 있는 파티션의 실제 사용량
 * - R2 예상 요금: Standard 저장 $0.015/GB·월, 월 10GB 무료 (요청·작업 요금 제외)
 */
class StorageUsage
{
    private const CACHE_KEY = 'admin.storage_usage';
    private const CACHE_TTL = 600; // 10분

    private const R2_FREE_GB      = 10;
    private const R2_USD_PER_GB   = 0.015;

    public static function summary(bool $fresh = false): array
    {
        if ($fresh) {
            self::forget();
        }

        try {
            return Cache::remember(self::CACHE_KEY, self::CACHE_TTL, fn () => self::compute());
        } catch (\Throwable $e) {
            // 캐시 저장소(Redis 등) 장애 시 직접 계산
            Log::warning('StorageUsage cache 실패: ' . $e->getMessage());
            return self::compute();
        }
    }

    public static function forget(): void
    {
        try {
            Cache::forget(self::CACHE_KEY);
        } catch (\Throwable) {
        }
    }

    private static function compute(): array
    {
        $byStorage = DB::table('files')
            ->selectRaw("
                COALESCE(storage, 'LOCAL') AS storage,
                COUNT(*) AS files,
                COALESCE(SUM(file_size), 0) AS bytes,
                COALESCE(SUM(CASE WHEN mime_type LIKE 'image/%' THEN file_size ELSE 0 END), 0) AS image_bytes,
                COALESCE(SUM(CASE WHEN mime_type LIKE 'video/%' THEN file_size ELSE 0 END), 0) AS video_bytes,
                COUNT(*) FILTER (WHERE mime_type LIKE 'video/%') AS video_files
            ")
            ->groupByRaw("COALESCE(storage, 'LOCAL')")
            ->orderByDesc('bytes')
            ->get()
            ->map(fn ($r) => [
                'storage'     => $r->storage,
                'files'       => (int) $r->files,
                'bytes'       => (int) $r->bytes,
                'image_bytes' => (int) $r->image_bytes,
                'video_bytes' => (int) $r->video_bytes,
                'video_files' => (int) $r->video_files,
            ])
            ->values()
            ->all();

        $growth = DB::table('files')
            ->selectRaw("
                COALESCE(SUM(file_size) FILTER (WHERE created_at >= ?), 0) AS today,
                COALESCE(SUM(file_size) FILTER (WHERE created_at >= ?), 0) AS week,
                COALESCE(SUM(file_size) FILTER (WHERE created_at >= ?), 0) AS month
            ", [now()->startOfDay(), now()->subDays(7), now()->subDays(30)])
            ->first();

        $r2Bytes = collect($byStorage)->firstWhere('storage', FileStorage::R2)['bytes'] ?? 0;
        $r2Gb    = $r2Bytes / 1024 ** 3;

        return [
            'by_storage'  => $byStorage,
            'growth'      => [
                'today' => (int) $growth->today,
                'week'  => (int) $growth->week,
                'month' => (int) $growth->month,
            ],
            'disk'        => self::disk(),
            'r2_cost_usd' => round(max(0, $r2Gb - self::R2_FREE_GB) * self::R2_USD_PER_GB, 2),
            'r2_free_gb'  => self::R2_FREE_GB,
            'current'     => FileStorage::type(),
            'updated_at'  => now()->toDateTimeString(),
        ];
    }

    /** storage/ 가 있는 파티션 사용량 (미니PC 디스크) */
    private static function disk(): ?array
    {
        $path  = storage_path();
        $total = @disk_total_space($path);
        $free  = @disk_free_space($path);

        if (!$total || $free === false) {
            return null;
        }

        return [
            'total' => (int) $total,
            'free'  => (int) $free,
            'used'  => (int) ($total - $free),
        ];
    }
}
