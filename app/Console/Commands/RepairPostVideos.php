<?php

namespace App\Console\Commands;

use App\Lib\Common\FileStorage;
use App\Lib\Common\VideoHtml;
use App\Lib\Common\VideoLinkChecker;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * 기존 게시글의 동영상 점검·수정.
 *
 *  - 디시 동영상 플레이어 iframe(디시 밖에서 재생 불가) / 주소가 깨진 iframe 제거
 *  - "https:/file/..." 형식 오류 → "/file/..."
 *  - data-src(지연 로딩)만 있는 <video>/<source> → src, "//" 주소 → https:
 *  - 우리 저장소 동영상(/file/, /storage/): 파일이 없으면 제거
 *  - 외부 원본 동영상: 게시글 화면과 같은 조건(Referer 없음)으로 재생 검사, 안 되면 제거
 * 변경 전 본문은 storage/app/backups/ 에 JSON 으로 백업. 게시글 자체는 삭제하지 않음.
 */
class RepairPostVideos extends Command
{
    protected $signature = 'repair:post-videos
                            {--post-id= : 특정 게시물만}
                            {--dry-run : 실제 변경 없이 결과만 확인}';

    protected $description = '기존 게시글의 재생 안 되는 동영상을 고치거나 제거합니다';

    private VideoLinkChecker $checker;

    /** 이번 게시글에서 제거·수정한 내역 */
    private array $notes = [];

    public function handle(): int
    {
        $this->checker = new VideoLinkChecker();
        $dryRun = (bool) $this->option('dry-run');

        $query = DB::table('posts')
            ->where(fn ($q) => $q->where('content', 'ilike', '%<video%')
                ->orWhere('content', 'ilike', '%<iframe%')
                ->orWhere('content', 'ilike', '%content-video-wrap%'))
            ->orderBy('post_id');
        if ($this->option('post-id')) {
            $query->where('post_id', (int) $this->option('post-id'));
        }

        $posts   = $query->get(['post_id', 'source', 'content']);
        $changed = [];
        $summary = ['posts' => 0, 'kept' => 0, 'removed' => 0, 'fixed' => 0];

        $this->info("점검 대상 게시글: {$posts->count()}개" . ($dryRun ? '  [DRY-RUN]' : ''));

        foreach ($posts as $post) {
            $this->notes = [];
            $new = $this->repair($post->content, $summary);

            if ($new === $post->content) {
                continue;
            }

            $summary['posts']++;
            $changed[] = ['post_id' => $post->post_id, 'content' => $post->content, 'new' => $new];
            $this->line("  #{$post->post_id} ({$post->source}): " . implode(', ', array_unique($this->notes)));
        }

        if ($changed && !$dryRun) {
            $file = 'backups/post-videos-' . now()->format('YmdHis') . '.json';
            Storage::disk('local')->put($file, json_encode(
                array_map(fn ($r) => ['post_id' => $r['post_id'], 'content' => $r['content']], $changed),
                JSON_UNESCAPED_UNICODE
            ));
            $this->info('백업: storage/app/' . $file);

            DB::transaction(function () use ($changed) {
                foreach ($changed as $row) {
                    DB::table('posts')->where('post_id', $row['post_id'])->update(['content' => $row['new']]);
                }
            });
        }

        $this->newLine();
        $this->table(
            ['수정된 게시글', '재생 확인된 동영상', '제거한 동영상/iframe', '주소 수정'],
            [[$summary['posts'], $summary['kept'], $summary['removed'], $summary['fixed']]],
        );

        return self::SUCCESS;
    }

    /** 본문 하나 수정 (같은 입력이면 같은 결과 — 검사 결과는 VideoLinkChecker 가 캐시) */
    private function repair(string $content, ?array &$summary): string
    {
        $summary ??= ['posts' => 0, 'kept' => 0, 'removed' => 0, 'fixed' => 0];

        // 1. 디시 동영상 플레이어 iframe
        $content = preg_replace_callback('#<iframe\b[^>]*dcinside\.com/board/movie/[^>]*>(\s*</iframe>)?#i', function () use (&$summary) {
            $summary['removed']++;
            $this->notes[] = '디시 플레이어 제거';
            return '';
        }, $content);

        // 1-1. 원본 사이트 플레이어 상자 (이토랜드 content-video-wrapper: 큰 재생 버튼·컨트롤 바 / 보배드림 content-video-wrap: 640x400 고정, 빈 상자 포함)
        $unwrapped = VideoHtml::unwrapPlayers($content);
        if ($unwrapped !== $content) {
            $summary['fixed']++;
            $this->notes[] = '원본 플레이어 UI 제거';
            $content = $unwrapped;
        }

        // 2. 주소가 http(s) 가 아닌 iframe (예: “https://...” 따옴표가 섞인 깨진 주소)
        $content = preg_replace_callback('#<iframe\b[^>]*>(\s*</iframe>)?#i', function (array $m) use (&$summary) {
            if (preg_match('#(?<![\w-])src=(["\'])(https?:)?//#i', $m[0])) {
                return $m[0];
            }
            $summary['removed']++;
            $this->notes[] = '깨진 iframe 제거';
            return '';
        }, $content);

        // 3. "https:/file/..." 형식 오류
        $content = preg_replace_callback('#((?<![\w-])(?:src|poster)=["\'])https?:/(?=(file|storage)/)#i', function (array $m) use (&$summary) {
            $summary['fixed']++;
            $this->notes[] = '주소 형식 수정';
            return $m[1] . '/';
        }, $content);

        // 4. data-src → src, "//" → https:
        $content = preg_replace_callback('#<(video|source)\b([^>]*)>#i', function (array $m) use (&$summary) {
            $attrs = $m[2];
            if (!preg_match('#(?<![\w-])src\s*=#i', $attrs) && preg_match('#(?<![\w-])data-src\s*=#i', $attrs)) {
                $attrs = preg_replace('#(?<![\w-])data-src(\s*=)#i', 'src$1', $attrs, 1);
                $summary['fixed']++;
                $this->notes[] = 'data-src → src';
            }
            $attrs = preg_replace('#((?<![\w-])(?:src|poster)=["\'])//#i', '$1https://', $attrs);
            return '<' . $m[1] . $attrs . '>';
        }, $content);

        // 5. <video> 블록별 재생 검사
        return preg_replace_callback('#<video\b[^>]*>(?:.*?</video>)?#is', function (array $m) use (&$summary) {
            $block = str_ends_with(strtolower($m[0]), '</video>') ? $m[0] : $m[0] . '</video>';
            preg_match_all('#(?<![\w-])src=["\']([^"\']+)["\']#i', $block, $s);
            $srcs = $s[1];

            if (!$srcs) {
                $summary['removed']++;
                $this->notes[] = '주소 없는 동영상 제거';
                return '';
            }

            // 우리 저장소 동영상: 파일 존재 여부만 확인 (Referer 검사 프록시라 HTTP 검사 대신)
            $internal = array_filter($srcs, fn ($u) => preg_match('#^/(file|storage)/#', $u));
            if (count($internal) === count($srcs)) {
                foreach ($internal as $u) {
                    if ($this->internalExists($u)) {
                        $summary['kept']++;
                        return $m[0];
                    }
                }
                $summary['removed']++;
                $this->notes[] = '저장소에 없는 동영상 제거';
                return '';
            }

            // 외부 원본: 화면과 같은 조건으로 재생 검사
            $result = $this->checker->filter($block);
            if ($result['kept'] > 0) {
                $summary['kept']++;
                return $result['html'];
            }
            $summary['removed']++;
            $this->notes[] = '재생 안 되는 외부 동영상 제거';
            return '';
        }, $content);
    }

    private function internalExists(string $url): bool
    {
        $path = urldecode(ltrim(preg_replace('#^/(file|storage)/#', '', parse_url($url, PHP_URL_PATH) ?? ''), '/'));
        if (str_starts_with($url, '/storage/')) {
            return Storage::disk('public')->exists($path);
        }
        return FileStorage::findProxyDisk($path) !== null;
    }
}
