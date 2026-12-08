<?php

namespace Tests\Feature;

use App\Models\Board\Board;
use App\Models\Board\Post;
use App\Models\User\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * repair:post-videos — 외부 HTTP 요청이 필요 없는 경우(형식 수정·디시 iframe·저장소 파일 확인)만 검증.
 * 외부 동영상 재생 검사는 VideoLinkCheckerTest 에서 검증.
 */
class RepairPostVideosTest extends TestCase
{
    use RefreshDatabase;

    private function makePost(string $content): Post
    {
        $board = Board::factory()->create();
        return Post::factory()->create([
            'post_category' => $board->category,
            'user_id'       => User::factory()->create()->id,
            'content'       => $content,
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'filesystems.file_storage'     => 'R2',
            'filesystems.disks.r2'         => ['driver' => 'local', 'root' => storage_path('framework/testing/r2'), 'bucket' => 'test'],
            'filesystems.disks.ncp.bucket' => null,
        ]);
        Storage::forgetDisk('r2');
        Storage::disk('r2')->put('uploads/post/1/ok.mp4', 'x');
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        Storage::disk('r2')->deleteDirectory('uploads');
        parent::tearDown();
    }

    public function test_형식_오류_수정_디시_iframe_제거_없는_파일_제거(): void
    {
        $post = $this->makePost(
            '<p>글</p>'
            . '<iframe id="movieIcon1" src="https://gall.dcinside.com/board/movie/movie_view?no=1" frameborder="0"></iframe>'
            . '<iframe src="%E2%80%9Chttps://osen.mt.co.kr/a%E2%80%9D"></iframe>'
            . '<iframe src="https://www.youtube.com/embed/abc"></iframe>'
            . '<video src="https:/file/uploads/post/1/ok.mp4" controls></video>'
            . '<video src="/file/uploads/post/1/missing.mp4" controls></video>'
        );

        $this->artisan('repair:post-videos')->assertSuccessful();

        $content = $post->fresh()->content;
        $this->assertStringNotContainsString('dcinside.com/board/movie', $content);
        $this->assertStringNotContainsString('osen.mt.co.kr', $content);
        $this->assertStringContainsString('youtube.com/embed/abc', $content);
        $this->assertStringContainsString('<video src="/file/uploads/post/1/ok.mp4" controls></video>', $content);
        $this->assertStringNotContainsString('missing.mp4', $content);
        $this->assertNotEmpty(Storage::disk('local')->files('backups'));
    }

    public function test_dry_run_은_변경하지_않음(): void
    {
        $original = '<video src="https:/file/uploads/post/1/ok.mp4"></video>';
        $post = $this->makePost($original);

        $this->artisan('repair:post-videos', ['--dry-run' => true])->assertSuccessful();

        $this->assertSame($original, $post->fresh()->content);
    }
}
