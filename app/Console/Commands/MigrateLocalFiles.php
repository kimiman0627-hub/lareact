<?php

namespace App\Console\Commands;

use App\Lib\Common\FileStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * 로컬(public 디스크)에 저장된 첨부파일을 원격 저장소(R2/NCP)로 이전.
 *
 * 파일 단위로: 업로드 → 원격 크기 검증 → DB(files)·게시글 본문 URL 갱신 → 로컬 삭제.
 * 실패한 파일은 건너뛰고 로컬 원본을 그대로 둔다 (게시글은 삭제하지 않음). 다시 실행하면 남은 것만 이어서 처리.
 */
class MigrateLocalFiles extends Command
{
    protected $signature = 'migrate:local-files
                            {--to=R2 : 이전할 원격 저장소 (R2 | NCP)}
                            {--source= : 특정 크롤링 소스 게시물만 (예: DOGDRIP)}
                            {--limit=0 : 최대 처리 파일 수 (0 = 전체)}
                            {--keep-local : 이전 후 로컬 파일을 지우지 않음}
                            {--dry-run : 실제 변경 없이 대상만 확인}';

    protected $description = '로컬 첨부파일을 R2(또는 NCP)로 이전하고 DB·본문 URL을 갱신합니다';

    public function handle(): int
    {
        $to = strtoupper((string) $this->option('to'));
        if (!in_array($to, [FileStorage::R2, FileStorage::NCP], true)) {
            $this->error("--to 는 R2 또는 NCP 만 가능합니다: {$to}");
            return self::FAILURE;
        }
        if (!config('filesystems.disks.' . FileStorage::diskName($to) . '.bucket')) {
            $this->error("{$to} 버킷 설정(.env)이 없습니다.");
            return self::FAILURE;
        }

        $dryRun    = (bool) $this->option('dry-run');
        $keepLocal = (bool) $this->option('keep-local');
        $limit     = (int) $this->option('limit');
        $source    = $this->option('source') ? strtoupper($this->option('source')) : null;

        $query = DB::table('files as f')
            ->where(fn ($q) => $q->where('f.storage', FileStorage::LOCAL)->orWhereNull('f.storage'))
            ->orderBy('f.file_id')
            ->select('f.file_id', 'f.file_kind', 'f.ref_id', 'f.file_url', 'f.file_size');

        if ($source) {
            $query->join('posts as p', fn ($j) => $j->on('p.post_id', '=', 'f.ref_id')->where('f.file_kind', 'POST'))
                ->where('p.source', $source);
        }
        if ($limit > 0) {
            $query->limit($limit);
        }

        $files = $query->get();
        $total = $files->count();
        $bytes = $files->sum('file_size');

        $this->info(sprintf('대상: 파일 %d개 (%.1f MB) → %s%s', $total, $bytes / 1048576, $to, $dryRun ? '  [DRY-RUN]' : ''));
        if ($total === 0 || $dryRun) {
            return self::SUCCESS;
        }

        $local  = Storage::disk('public');
        $remote = FileStorage::disk($to);
        $result = ['moved' => 0, 'missing' => 0, 'failed' => 0, 'posts' => 0];

        $bar = $this->output->createProgressBar($total);
        $bar->start();

        foreach ($files as $file) {
            $rel = $this->toRelPath($file->file_url);

            try {
                if (!$local->exists($rel)) {
                    $result['missing']++;
                    $this->newLine();
                    $this->warn("  로컬 파일 없음, 건너뜀: file_id={$file->file_id} {$rel}");
                    continue;
                }

                $localSize = $local->size($rel);
                $stream    = $local->readStream($rel);
                $ok        = $remote->writeStream($rel, $stream);
                if (is_resource($stream)) {
                    fclose($stream);
                }

                if (!$ok || !$remote->exists($rel) || $remote->size($rel) !== $localSize) {
                    throw new \RuntimeException('원격 업로드 검증 실패 (크기 불일치 또는 업로드 실패)');
                }

                $postUpdated = DB::transaction(function () use ($file, $rel, $to) {
                    DB::table('files')->where('file_id', $file->file_id)->update([
                        'storage'    => $to,
                        'file_url'   => $rel,
                        'file_path'  => $rel,
                        'updated_at' => now(),
                    ]);

                    if ($file->file_kind !== 'POST' || !$file->ref_id) {
                        return false;
                    }

                    $content = DB::table('posts')->where('post_id', $file->ref_id)->value('content');
                    if ($content === null) {
                        return false;
                    }

                    $new = $this->replaceContentUrl($content, $rel, FileStorage::publicUrl($rel, $to));
                    if ($new === $content) {
                        return false;
                    }

                    DB::table('posts')->where('post_id', $file->ref_id)->update(['content' => $new]);
                    return true;
                });

                if ($postUpdated) {
                    $result['posts']++;
                }
                if (!$keepLocal) {
                    $local->delete($rel);
                }
                $result['moved']++;
            } catch (\Throwable $e) {
                $result['failed']++;
                $this->newLine();
                $this->error("  실패, 로컬 원본 유지: file_id={$file->file_id} {$rel} — {$e->getMessage()}");
            } finally {
                $bar->advance();
            }
        }

        $bar->finish();
        $this->newLine(2);
        $this->table(
            ['이전 완료', '본문 갱신 게시글', '로컬 파일 없음', '실패(로컬 유지)'],
            [[$result['moved'], $result['posts'], $result['missing'], $result['failed']]],
        );

        return $result['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    /** /storage/uploads/..., /file/uploads/..., http://host/storage/..., uploads/... → uploads/... */
    private function toRelPath(string $fileUrl): string
    {
        $path = preg_replace('#^https?://[^/]+#', '', $fileUrl);
        return ltrim(preg_replace('#^/(storage|file)/#', '', $path), '/');
    }

    /** 본문의 로컬 URL(/storage/rel, http(s)://host/storage/rel) → 새 URL */
    private function replaceContentUrl(string $content, string $rel, string $newUrl): string
    {
        $content = preg_replace('#https?://[^/"\'\s]+/storage/' . preg_quote($rel, '#') . '#', $newUrl, $content);
        return str_replace('/storage/' . $rel, $newUrl, $content);
    }
}
