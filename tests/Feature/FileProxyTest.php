<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * /file/{path} 프록시: Referer 체크, 전체 전송, Range(206) 부분 전송.
 * R2 디스크를 로컬 임시 디스크로 바꿔서 테스트 (bucket 값만 있으면 프록시 대상이 됨).
 */
class FileProxyTest extends TestCase
{
    private string $path = 'uploads/post/1/video.mp4';
    private string $body;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'filesystems.file_storage'      => 'R2',
            'filesystems.disks.r2'          => ['driver' => 'local', 'root' => storage_path('framework/testing/r2'), 'bucket' => 'test'],
            'filesystems.disks.ncp.bucket'  => null,
        ]);
        Storage::forgetDisk('r2');

        $this->body = implode('', range('a', 'z')) . str_repeat('0123456789', 10); // 126 bytes
        Storage::disk('r2')->put($this->path, $this->body);
    }

    protected function tearDown(): void
    {
        Storage::disk('r2')->deleteDirectory('uploads');
        parent::tearDown();
    }

    private function fetch(array $headers = [])
    {
        return $this->withHeaders(['Referer' => rtrim(config('app.url'), '/') . '/post/1'] + $headers)
            ->get('/file/' . $this->path);
    }

    public function test_다른_사이트_referer_차단(): void
    {
        $this->withHeaders(['Referer' => 'https://evil.example/'])->get('/file/' . $this->path)->assertForbidden();
    }

    public function test_전체_전송(): void
    {
        $res = $this->fetch();
        $res->assertOk();
        $res->assertHeader('Accept-Ranges', 'bytes');
        $this->assertSame($this->body, $res->streamedContent());
    }

    public function test_range_부분_전송(): void
    {
        $res = $this->fetch(['Range' => 'bytes=2-5']);
        $res->assertStatus(206);
        $res->assertHeader('Content-Range', 'bytes 2-5/126');
        $res->assertHeader('Content-Length', '4');
        $this->assertSame('cdef', $res->streamedContent());
    }

    public function test_range_끝까지_와_마지막_N바이트(): void
    {
        $this->assertSame(substr($this->body, 120), $this->fetch(['Range' => 'bytes=120-'])->streamedContent());
        $this->assertSame(substr($this->body, -3), $this->fetch(['Range' => 'bytes=-3'])->streamedContent());
    }

    public function test_range_범위_밖_416(): void
    {
        $this->fetch(['Range' => 'bytes=500-600'])->assertStatus(416);
    }
}
