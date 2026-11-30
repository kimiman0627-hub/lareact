<?php

namespace App\Http\Controllers\Service\File;

use App\Lib\Common\FileStorage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class FileProxyController extends Controller
{
    /**
     * 원격 비공개 버킷(R2 / NCP)의 파일을 프록시로 서빙.
     *
     * 보안 레이어:
     *  1. Referer 체크  — 우리 도메인 외 요청 차단 (핫링킹 방지)
     *  2. Rate limiting — throttle:file-proxy 미들웨어 (route에서 지정)
     *  3. Cache-Control — 브라우저 1일 캐시로 반복 요청 최소화
     *
     * path 파라미터는 "uploads/post/123/uuid.jpg" 형태 (슬래시 포함).
     */
    public function serve(Request $request, string $path): \Symfony\Component\HttpFoundation\StreamedResponse|\Illuminate\Http\Response
    {
        // ── 1. Referer 체크 ──────────────────────────────────────────────
        // 브라우저가 페이지에서 이미지를 요청할 때는 반드시 Referer를 전송함.
        // Referer가 없거나 우리 도메인이 아니면 403.
        $referer = $request->header('Referer', '');
        $appUrl  = rtrim(config('app.url'), '/');

        if (!$this->isAllowedReferer($referer, $appUrl)) {
            abort(403, 'Forbidden');
        }

        // ── 2. 경로 보안 검증 ────────────────────────────────────────────
        // 디렉터리 트래버설 방지: ".." 포함 경로 차단
        if (str_contains($path, '..') || str_contains($path, "\0")) {
            abort(400, 'Invalid path');
        }

        // ── 3. 원격 버킷(R2 / NCP)에서 파일 조회 ─────────────────────────
        $disk = FileStorage::findProxyDisk($path);

        if (!$disk) {
            abort(404);
        }

        $mimeType = $disk->mimeType($path) ?: 'application/octet-stream';
        $fileSize = $disk->size($path);

        // ── 4. 스트리밍 응답 ────────────────────────────────────────────
        // Content-Disposition: inline — 브라우저에서 바로 표시
        // Cache-Control: public, max-age=86400 — 브라우저 1일 캐시
        //   (재방문 시 서버 요청 없음 → 서버 부하 최소화)
        // Accept-Ranges/206 — 동영상 탐색(seek)·iOS Safari 재생에 필요
        $headers = [
            'Content-Type'           => $mimeType,
            'Content-Disposition'    => 'inline; filename="' . basename($path) . '"',
            'Cache-Control'          => 'public, max-age=86400',
            'Accept-Ranges'          => 'bytes',
            'X-Content-Type-Options' => 'nosniff',
        ];

        $range = $this->parseRange($request->header('Range'), $fileSize);

        if ($range === false) {
            return response('', 416, ['Content-Range' => "bytes */{$fileSize}"]);
        }

        if ($range !== null) {
            [$start, $end] = $range;
            $length = $end - $start + 1;
            $stream = $this->openRange($disk, $path, $start, $length);

            return response()->stream(
                fn () => $this->output($stream, $length),
                206,
                $headers + [
                    'Content-Length' => $length,
                    'Content-Range'  => "bytes {$start}-{$end}/{$fileSize}",
                ]
            );
        }

        $stream = $disk->readStream($path);

        return response()->stream(
            fn () => $this->output($stream, $fileSize),
            200,
            $headers + ['Content-Length' => $fileSize]
        );
    }

    /**
     * Range 헤더 파싱 (단일 구간만 지원: bytes=0-1023, bytes=500-, bytes=-500).
     * 반환: [start, end] | null(Range 없음/여러 구간 → 전체 전송) | false(범위 밖 → 416)
     */
    private function parseRange(?string $header, int $size): array|null|false
    {
        if (!$header || !preg_match('/^bytes=(\d*)-(\d*)$/', trim($header), $m) || ($m[1] === '' && $m[2] === '')) {
            return null;
        }

        if ($m[1] === '') {
            // 마지막 N 바이트
            $start = max(0, $size - (int) $m[2]);
            $end   = $size - 1;
        } else {
            $start = (int) $m[1];
            $end   = $m[2] === '' ? $size - 1 : min((int) $m[2], $size - 1);
        }

        if ($size === 0 || $start >= $size || $start > $end) {
            return false;
        }

        return [$start, $end];
    }

    /**
     * 지정 구간 스트림 열기.
     * S3 호환(R2/NCP) 디스크는 GetObject Range 로 필요한 부분만 받아옴, 그 외는 앞부분을 건너뜀.
     *
     * @return resource
     */
    private function openRange(Filesystem $disk, string $path, int $start, int $length)
    {
        if ($disk instanceof AwsS3V3Adapter) {
            $result = $disk->getClient()->getObject([
                'Bucket' => $disk->getConfig()['bucket'],
                'Key'    => $disk->path($path),
                'Range'  => 'bytes=' . $start . '-' . ($start + $length - 1),
            ]);
            return $result['Body']->detach();
        }

        $stream = $disk->readStream($path);
        $meta   = stream_get_meta_data($stream);
        if ($meta['seekable']) {
            fseek($stream, $start);
        } else {
            for ($skip = $start; $skip > 0; $skip -= strlen($chunk)) {
                $chunk = fread($stream, min(1048576, $skip));
                if ($chunk === '' || $chunk === false) break;
            }
        }
        return $stream;
    }

    /** 스트림에서 최대 $length 바이트를 출력하고 닫기 */
    private function output($stream, int $length): void
    {
        $remaining = $length;
        while ($remaining > 0 && !feof($stream)) {
            $chunk = fread($stream, min(262144, $remaining));
            if ($chunk === '' || $chunk === false) break;
            echo $chunk;
            $remaining -= strlen($chunk);
            flush();
        }
        if (is_resource($stream)) {
            fclose($stream);
        }
    }

    /**
     * Referer 허용 여부 확인.
     *
     * 허용 조건:
     *  - Referer 없음: 직접 URL 접근 시도로 간주해 거부
     *    (브라우저는 같은 도메인 페이지에서 이미지 로딩 시 항상 Referer 전송)
     *  - Referer가 우리 앱 URL로 시작: 허용
     */
    private function isAllowedReferer(string $referer, string $appUrl): bool
    {
        if ($referer === '') {
            return false;
        }

        // 앱 URL로 시작하는 referer만 허용
        return str_starts_with($referer, $appUrl);
    }
}
